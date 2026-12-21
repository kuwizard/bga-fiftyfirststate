<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\LocationRules;
use Bga\Games\Fiftyfirststate\Game;

class OpenProductionOrRaze extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_OPEN_PRODUCTION_OR_RAZE,
            type: StateType::ACTIVE_PLAYER,
            name: 'openProductionOrRaze',
            description: clienttranslate('${actplayer} must choose what to do with the chosen location'),
            descriptionMyTurn: clienttranslate('${you} must choose what to do with the chosen location'),
        );
    }

    public function getArgs(): array
    {
        $location = LocationRules::getFromCtx();
        $player = Players::getActive();
        return [
            'locationId' => $location->getId(),
            'raze' => LocationRules::razeReachableCardInSpoils($location, $player, false),
            'openProd' => LocationRules::isOpenProdProducingCards($location, $player),
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actOptionOpenProduction(): void
    {
        Snapshots::take();
        $player = Players::getActive();
        LocationRules::getFromCtx()->activate($player);
        Stats::incPlayer($player, STAT_LOCATIONS_USED_OPEN_PROD);
        $this->game->giveExtraTime($player->getId());
        Stack::finishState();
    }

    #[PossibleAction]
    public function actOptionRaze(): void
    {
        Snapshots::take();
        LocationRules::razeOtherPlayersLocation(LocationRules::getFromCtx());
        Stats::incPlayer(Players::getActiveId(), STAT_LOCATIONS_RAZED_OPPONENTS);
        $this->game->giveExtraTime(Players::getActiveId());
        Stack::finishState();
    }

    /** Undo is valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actUndo(): void
    {
        $this->game->actUndo();
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
