<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

/** Stack atom: `picks`, the scope of each Wreck still to make, in order; `source`, the card that asks. */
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
        $picks = Stack::getCtx()['picks'];
        if (Wreck::targets(Players::getActive(), $picks[0]) === []) {
            $this->continueWith(array_slice($picks, 1));
        }
    }

    #[PossibleAction]
    public function actChooseWreckTarget(int $locationId, int $position): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $picks = Stack::getCtx()['picks'];
        $target = Wreck::targets($player, $picks[0])[$locationId] ?? null;
        if ($target === null || !in_array($position, $target['positions'], true)) {
            throw new VisibleSystemException("Cannot wreck icon {$position} of Location {$locationId}");
        }
        Wreck::apply($player, $target['owner'], $target['location'], $position);
        $this->game->giveExtraTime($player->getId());
        $this->continueWith(array_slice($picks, 1));
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }

    /** @param string[] $picks */
    private function continueWith(array $picks): void
    {
        if ($picks === []) {
            Stack::finishState();

            return;
        }
        Stack::insertOnTopAndFinish(
            ST_CHOOSE_WRECK_TARGET,
            ['picks' => $picks, 'source' => Stack::getCtx()['source'] ?? null],
        );
    }
}
