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
use Bga\Games\Fiftyfirststate\Rules\WreckageMove;

/**
 * Rubble Crew's Production: its owner may move one token, from any State,
 * onto a Location in theirs (`[H8]`).
 * Stack atom: `source`, the card; `inProduction` when asked during the Production phase and not inside
 * a turn; `isLast` on the last one asked there, which announces the Action phase.
 */
class ProductionMoveWreckage extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PRODUCTION_MOVE_WRECKAGE,
            type: StateType::ACTIVE_PLAYER,
            name: 'productionMoveWreckage',
            description: unreleased('${actplayer} may move a Wreckage token'),
            descriptionMyTurn: unreleased('${you} may move a Wreckage token'),
        );
    }

    public function getArgs(): array
    {
        $ctx = Stack::getCtx();

        return WreckageMove::moves(Players::getActive()) + [
            'source' => $ctx['source'] ?? null,
            'inTurn' => !($ctx['inProduction'] ?? false),
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    public function onEnteringState(): void
    {
        $player = Players::getActive();
        if (WreckageMove::moves($player)['from'] === []) {
            $this->finish();

            return;
        }
        $this->game->giveExtraTime($player->getId());
    }

    #[PossibleAction]
    public function actMoveWreckage(int $fromId, int $fromPosition, int $toId, int $toPosition): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $moves = WreckageMove::moves($player);
        if ($fromId === $toId
            || !in_array($fromPosition, $moves['from'][$fromId] ?? [], true)
            || !in_array($toPosition, $moves['to'][$toId] ?? [], true)) {
            throw new VisibleSystemException(
                "Cannot move Wreckage from icon {$fromPosition} of Location {$fromId} to icon {$toPosition} of Location {$toId}"
            );
        }
        $token = Wreck::removable($player)[$fromId];
        WreckageMove::move(
            $player,
            Locations::get(Stack::getCtx()['source']),
            $token['ownerId'],
            $token['location'],
            $fromPosition,
            Locations::get($toId),
            $toPosition,
        );
        $this->finish();
    }

    #[PossibleAction]
    public function actPassMoveWreckage(): void
    {
        Snapshots::take();
        Notifications::wreckageNotMoved(Players::getActive(), Locations::get(Stack::getCtx()['source']));
        $this->finish();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    public function zombie(int $playerId): void
    {
        $this->finish();
    }

    private function finish(): void
    {
        if (Stack::getCtx()['isLast'] ?? false) {
            Notifications::actionPhaseStarted();
        }
        Stack::finishState();
    }
}
