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
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Rules\AfterWrecks;
use Bga\Games\Fiftyfirststate\Rules\Wreck;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

/**
 * Stack atom: `picks`, the {@see WreckScope} value of each Wreck still to make, in order, or {@see Wreck::REMOVE} to take
 * a token off; `source`, the card that asks; `then`, {@see AfterWrecks}.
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
        $targets = $picks === [] ? [] : self::targets(Players::getActive(), $picks[0]);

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
        if (self::targets(Players::getActive(), $ctx['picks'][0]) === []) {
            $this->continueWith(array_slice($ctx['picks'], 1), self::then($ctx));
        }
    }

    #[PossibleAction]
    public function actChooseWreckTarget(int $locationId, int $position): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $ctx = Stack::getCtx();
        $picks = $ctx['picks'];
        $then = self::then($ctx);
        $target = self::targets($player, $picks[0])[$locationId] ?? null;
        if ($target === null || !in_array($position, $target['positions'], true)) {
            throw new VisibleSystemException("Cannot wreck icon {$position} of Location {$locationId}");
        }
        $hasCardLine = $then?->hasCardLine() ?? false;
        if ($picks[0] === Wreck::REMOVE) {
            Wreck::remove($player, $target['location'], $position);
        } else {
            Wreck::apply($player, $target['owner'], $target['location'], $position, !$hasCardLine);
        }
        if ($hasCardLine) {
            $then = $then->withPick($target['owner']->getId(), $locationId, $position);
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
        $then = self::then(Stack::getCtx());
        if ($then !== null && $then->wrecked !== []) {
            Notifications::actionUsed(
                Players::get($playerId), $then->activatorId, $then->processed, [], null, null, $then->wrecked,
            );
        }
        Stack::finishState();
    }

    /** @return array<int, array{owner: Player, location: Location, positions: int[]}> by Location id */
    private static function targets(Player $player, string $pick): array
    {
        return $pick === Wreck::REMOVE ? Wreck::removable($player) : Wreck::targets($player, WreckScope::from($pick));
    }

    /** `debug_wreck` has nothing to follow */
    private static function then(array $ctx): ?AfterWrecks
    {
        return isset($ctx['then']) ? AfterWrecks::fromAtom($ctx['then']) : null;
    }

    /** @param string[] $picks */
    private function continueWith(array $picks, ?AfterWrecks $then): void
    {
        $ctx = Stack::getCtx();
        if ($picks !== []) {
            Stack::insertOnTopAndFinish(
                ST_CHOOSE_WRECK_TARGET,
                ['picks' => $picks, 'source' => $ctx['source'] ?? null, 'then' => $then?->toAtom()],
            );
        } elseif ($then !== null) {
            if (!$then->hasCardLine() && $then->bonus !== []) {
                Notifications::gotProductionAndOrBuildingBonuses(
                    Players::getActive(), Locations::get($ctx['source']), [], $then->bonus,
                );
            }
            Stack::insertOnTopAndFinish(ST_CREATE_RESOURCE_SOURCE_MAP, $then->toAtom());
        } else {
            Stack::finishState();
        }
    }
}
