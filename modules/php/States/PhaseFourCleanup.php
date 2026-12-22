<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;

class PhaseFourCleanup extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_FOUR_CLEANUP,
            type: StateType::GAME,
            name: 'phaseFourCleanup',
        );
    }

    public function getArgs(): array
    {
        return ['_no_notify' => true];
    }

    public function onEnteringState(): void
    {
        if (Globals::isLastRound()) {
            Notifications::message(clienttranslate('{highlight}Phase 4: Cleanup is skipped...'));
        } else {
            Notifications::message(clienttranslate('{highlight}Phase 4: Cleanup'));
            /** @var Player $player */
            foreach (Players::getAll() as $player) {
                Players::removeAllResources($player->getId());
                Locations::resetActivatedTimes($player->getBoard(true)->getIds());
                Notifications::playersResetAllResources();
            }
            Connections::discardFlippedEndOfRound();
            Players::resetAllPassed();
            if (Players::isSolo()) {
                VirtualPlayer::resetForNewRound();
            }
            Factions::resetAllUsed();
            Locations::resetAllDefended();
        }
        Stack::finishState();
    }
}
