<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

class PhaseOneLookoutChoose extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_ONE_LOOKOUT_CHOOSE,
            type: StateType::ACTIVE_PLAYER,
            name: 'phaseOneLookoutChoose',
            description: clienttranslate('${actplayer} must choose a Location card'),
            descriptionMyTurn: clienttranslate('${you} must choose a Location card'),
            updateGameProgression: true,
        );
    }

    public function getArgs(): array
    {
        return [
            'locations' => Locations::getInLocation(LOCATION_LOOKOUT)->toArray(),
            'deckCount' => Locations::countInLocation(LOCATION_DECK),
        ];
    }

    public function onEnteringState(): void
    {
        if (Locations::countInLocation(LOCATION_LOOKOUT) === 0) {
            Stack::finishState();
            return;
        }
        Snapshots::savepoint();
    }

    #[PossibleAction]
    public function actChooseCardLookout(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        if (!in_array($id, Locations::getInLocation(LOCATION_LOOKOUT)->getIds())) {
            throw new VisibleSystemException(
                'You tried to choose a Location which is not in the list of possible ones to choose. This is probably a bug'
            );
        }
        Locations::move($id, [LOCATION_HAND, $player->getId()]);
        Notifications::locationPicked($player, Locations::get($id), 'lookout');
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        Stack::insertOnTopAndFinish(ST_CONFIRM_TURN_END, ['forceTimer' => 5, 'showPassNextTurn' => false]);
    }

    public function zombie(int $playerId): void
    {
        $lookoutLocations = Locations::getInLocation(LOCATION_LOOKOUT)->toArray();
        shuffle($lookoutLocations);
        $this->actChooseCardLookout($lookoutLocations[0]->getId());
        Stack::finishState();
    }
}
