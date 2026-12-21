<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

/**
 * Stack atom: `picks`, the scope of each Wreck still to make, in order, or {@see Wreck::REMOVE} to take a token off; `source`, the card that asks;
 * `then`, the {@see CreateResourceSourceMap} atom that gives what the card gains after the last one.
 * When `then` has an `activatorId`, the Wrecks are not logged one by one: they are collected in `then.wrecked`
 * for the card's line. A Building Bonus has none, and `source` is the card just built.
 */
class ChooseWreckTarget extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_WRECK_TARGET,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseWreckTarget',
            description: clienttranslate('${actplayer} must choose a Location Type to Wreck'),
            descriptionMyTurn: clienttranslate('${you} must choose a Location Type to Wreck'),
        );
    }

    public function getArgs(): array
    {
        $ctx = Stack::getCtx();
        $picks = $ctx['picks'] ?? [];
        $targets = $picks === [] ? [] : Wreck::targets(Players::getActive(), $picks[0]);

        return [
            'locations' => array_map(static fn(array $target): array => $target['positions'], $targets),
            'scope' => $picks[0] ?? null,
            'remaining' => count($picks),
            'source' => $ctx['source'] ?? null,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    public function onEnteringState(): void
    {
        $ctx = Stack::getCtx();
        if (Wreck::targets(Players::getActive(), $ctx['picks'][0]) === []) {
            $this->continueWith(array_slice($ctx['picks'], 1), $ctx['then'] ?? null);
        }
    }

    #[PossibleAction]
    public function actChooseWreckTarget(int $locationId, int $position): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $ctx = Stack::getCtx();
        $picks = $ctx['picks'];
        $then = $ctx['then'] ?? null;
        $target = Wreck::targets($player, $picks[0])[$locationId] ?? null;
        if ($target === null || !in_array($position, $target['positions'], true)) {
            throw new VisibleSystemException("Cannot wreck icon {$position} of Location {$locationId}");
        }
        $hasCardLine = isset($then['activatorId']);
        if ($picks[0] === Wreck::REMOVE) {
            Wreck::remove($player, $target['location'], $position);
        } else {
            Wreck::apply($player, $target['owner'], $target['location'], $position, !$hasCardLine);
        }
        if ($hasCardLine) {
            $then['wrecked'][] = [$target['owner']->getId(), $locationId, $position];
        }
        $this->game->giveExtraTime($player->getId());
        $this->continueWith(array_slice($picks, 1), $then);
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    public function zombie(int $playerId): void
    {
        // The gain is lost, a pick already made still gets its line
        $then = Stack::getCtx()['then'] ?? null;
        if (isset($then['wrecked'])) {
            Notifications::actionUsed(
                Players::get($playerId), $then['activatorId'], $then['processed'], [], null, null, $then['wrecked'],
            );
        }
        Stack::finishState();
    }

    /** @param string[] $picks */
    private function continueWith(array $picks, ?array $then): void
    {
        $ctx = Stack::getCtx();
        if ($picks !== []) {
            Stack::insertOnTopAndFinish(
                ST_CHOOSE_WRECK_TARGET,
                ['picks' => $picks, 'source' => $ctx['source'] ?? null, 'then' => $then],
            );
        } elseif ($then !== null) {
            if (!isset($then['activatorId']) && !empty($then['bonus'])) {
                Notifications::gotProductionAndOrBuildingBonuses(
                    Players::getActive(), Locations::get($ctx['source']), [], $then['bonus'],
                );
            }
            Stack::insertOnTopAndFinish(ST_CREATE_RESOURCE_SOURCE_MAP, $then);
        } else {
            Stack::finishState();
        }
    }
}
