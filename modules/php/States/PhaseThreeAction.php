<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use Bga\Games\Fiftyfirststate\Rules\DevelopRules;
use Bga\Games\Fiftyfirststate\Rules\LocationRules;
use Bga\Games\Fiftyfirststate\Rules\StorageRules;

class PhaseThreeAction extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_PHASE_THREE_ACTION,
            type: StateType::ACTIVE_PLAYER,
            name: 'phaseThreeAction',
            description: clienttranslate('${actplayer} must choose an action or a Location/Connection card'),
            descriptionMyTurn: clienttranslate('${you} must choose an action or a Location/Connection card'),
            updateGameProgression: true,
        );
    }

    public function getArgs(): array
    {
        $player = Players::getActive();
        $allOtherLocations = new Collection();
        /** @var Player $otherPlayer */
        foreach (Players::getAllNonPassed($player->getId()) as $otherPlayer) {
            $allOtherLocations = $allOtherLocations->merge($otherPlayer->getBoard());
        }
        if (Players::isSolo()) {
            $allOtherLocations = $allOtherLocations->merge(VirtualPlayer::getReachableBoard());
        }
        $otherPlayersLocations = $allOtherLocations->filter(function ($location) use ($player) {
            $razeReachable = $location->getDefenceValue() <= $player->getResource(RESOURCE_ARROW_RED, false, true);
            return !$location->isRuined() && (LocationRules::isCouldBeUsedAsOpenProd($location, $player) || $razeReachable);
        });

        // By the Goods in a player's panel. The Virtual Player's shows none: its Open Production is used on the card
        $otherPlayersResources = [];
        /** @var Player $otherPlayer */
        foreach (Players::getAllNonPassed($player->getId()) as $otherPlayer) {
            $boardLocations = $otherPlayer->getBoard();
            $allOtherLocations = $allOtherLocations->merge($boardLocations);
            $playersOpenResourcesArray = $boardLocations->map(function ($location) use ($player) {
                return LocationRules::isCouldBeUsedAsOpenProd($location, $player)
                    ? $location->getProduct($player) : null;
            });
            $playersOpenResources = [];
            foreach ($playersOpenResourcesArray->toArray() as $resources) {
                if (!is_null($resources)) {
                    $playersOpenResources = array_merge($playersOpenResources, $resources);
                }
            }
            $otherPlayersResources[$otherPlayer->getId()] = ResourcesHelper::getResourceNames(
                array_values(array_unique($playersOpenResources))
            );
        }

        $connectionsToTake = $player->getResource(RESOURCE_WORKER, false) >= 2 ? Connections::getBothAvailable()->getIds() : [];
        return [
            'spendWorkers' => $player->getResource(RESOURCE_WORKER, false) >= 2,
            'factionActions' => !empty($player->getAvailableFactionActions()),
            // Empty: pages loaded before `_private` still read these keys
            'locations' => [],
            'otherPlayersLocations' => LocationRules::mapLocationsWithCardGetting($otherPlayersLocations->toArray(), $player),
            'otherPlayersResources' => $otherPlayersResources,
            'develop' => ['brick' => false, 'development' => false, 'ammo' => false],
            'connectionsToTake' => $connectionsToTake,
            'connectionsToPlay' => [],
            'placeDefence' => $player->getResource(RESOURCE_DEFENCE) >= 1,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
            '_private' => ['active' => [
                'locations' => $player->getPlayableLocationsWithCardWarnings(),
                'connectionsToPlay' => $player->getPlayableConnectionsIds(),
                'develop' => DevelopRules::whatCanBeUsedForDevel($player),
            ]],
        ];
    }

    public function onEnteringState(): void
    {
        $this->queueVirtualPlayerTurn();
        $activePlayerWantsToPlay = Globals::willPlayNextTurn()[Players::getActiveId()] ?? null;
        if (!is_null($activePlayerWantsToPlay) && !$activePlayerWantsToPlay) {
            Globals::updatePassNextTurn(Players::getActiveId(), false);
            $this->passTurn();
        }
    }

    /**
     * Solo: the Virtual Player's turn waits on the Stack below whatever this turn adds and above the suspended
     * Action phase, so it comes when the turn ends, a pass included. Undo comes back here within the same turn.
     */
    private function queueVirtualPlayerTurn(): void
    {
        if (Players::isSolo() && !VirtualPlayer::isPassed() && !Stack::isAtomIn(ST_VIRTUAL_PLAYER_TURN)) {
            Stack::insertOnTop(ST_VIRTUAL_PLAYER_TURN);
        }
    }

    #[PossibleAction]
    public function actActionPass(): void
    {
        Snapshots::take();
        $this->passTurn();
    }

    private function passTurn(): void
    {
        $player = Players::getActive();
        $player->markAsPassed();
        Notifications::playerPassed($player);
        $nonFilledStorageLocations = StorageRules::getAllNonFilledStorageLocations($player);
        if (!empty(StorageRules::getPlayersAvailableResources($player, $nonFilledStorageLocations))) {
            Stack::insertOnTop(ST_CHOOSE_RESOURCE_TO_STORE, ['pId' => $player->getId()]);
        }
        if (Players::isAllPassed()) {
            Stack::unsuspendNext(ST_PHASE_THREE_ACTION);
            // A hack to prevent last player passing twice after using Undo and having 2 identical atoms
            Stack::removeSecondStateIfExists(ST_PHASE_THREE_ACTION);
        }
        Stack::finishState();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actSpendWorkers(): void
    {
        $this->game->actSpendWorkers();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actEnablePlaceDefenceState(): void
    {
        $this->game->actEnablePlaceDefenceState();
    }

    #[PossibleAction]
    public function actEnableFactionActions(bool $combined): void
    {
        Snapshots::take();
        Stack::insertOnTopAndFinish(ST_FACTION_ACTIONS, ['combined' => $combined]);
    }

    #[PossibleAction]
    public function actUseLocation(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $playable = array_keys($player->getPlayableLocationsWithCardWarnings());
        $this->game->checkOffered($id, array_intersect($playable, $player->getHand()->getIds()));
        $this->game->giveExtraTime(Players::getActiveId());
        Stack::insertOnTopAndFinish(ST_LOCATION_ACTIONS, ['locationId' => $id]);
    }

    #[PossibleAction]
    public function actActivateLocation(int $id): void
    {
        Snapshots::take();
        $locations = $this->getArgs()['_private']['active']['locations'];
        if (!isset($locations[$id])) {
            throw new VisibleSystemException(
                "This location cannot be activated. If you think otherwise - please report a bug referring this location id $id"
            );
        }
        $location = Locations::get($id);
        $player = Players::getActive();
        $location->activate($player);
        $this->game->giveExtraTime($player->getId());
        Stack::finishState();
    }

    #[PossibleAction]
    public function actUseOtherPlayerLocation(int $id): void
    {
        Snapshots::take();
        $this->game->checkOffered($id, array_keys($this->getArgs()['otherPlayersLocations']));
        $location = Locations::get($id);
        $player = Players::getActive();
        $locationCouldBeUsedAsOpenProd = LocationRules::isCouldBeUsedAsOpenProd($location, $player);
        $couldBeRazed = $player->getResource(RESOURCE_ARROW_RED, false, true) >= $location->getDefenceValue();
        if ($locationCouldBeUsedAsOpenProd && $couldBeRazed) {
            Stack::insertOnTop(ST_OPEN_PRODUCTION_OR_RAZE, ['locationId' => $id]);
        } elseif ($locationCouldBeUsedAsOpenProd) {
            Stats::incPlayer($player, STAT_LOCATIONS_USED_OPEN_PROD);
            $location->activate($player);
        } elseif ($couldBeRazed) {
            LocationRules::razeOtherPlayersLocation($location);
        } else {
            throw new VisibleSystemException(
                'Something went wrong during activating other player location. Is open production: ' . $locationCouldBeUsedAsOpenProd . ', could be razed: ' . $couldBeRazed
            );
        }
        Stack::finishState();
    }

    #[PossibleAction]
    public function actDevelop(string $resourceName): void
    {
        Snapshots::take();
        // The names the client's Develop buttons send, by the flag that shows each
        $names = ['brick' => 'brick', 'development' => 'devel', 'ammo' => 'ammo'];
        $shown = array_filter(DevelopRules::whatCanBeUsedForDevel(Players::getActive()));
        $this->game->checkOffered($resourceName, array_values(array_intersect_key($names, $shown)));
        Stack::insertOnTop(ST_DEVELOP_CHOOSE_FROM_HAND, ['resource' => $resourceName]);
        $this->game->giveExtraTime(Players::getActiveId());
        Stack::finishState();
    }

    #[PossibleAction]
    public function actTakeConnection(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->game->checkOffered($id, $this->getArgs()['connectionsToTake']);
        Connections::move($id, [LOCATION_HAND, $player->getId()]);
        $this->game->giveExtraTime($player->getId());
        Notifications::connectionTaken($player, $id, Connections::getDeckName($id));
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        Stats::incPlayer($player, STAT_TAKEN_CONNECTIONS);
        // Move all actions above to postActions block
        Stack::insertOnTop(ST_CREATE_RESOURCE_SOURCE_MAP, [
            'spend' => [RESOURCE_WORKER, RESOURCE_WORKER],
            'bonus' => [],
        ]);
        Stack::finishState();
    }

    #[PossibleAction]
    public function actPlayConnection(int $id): void
    {
        Snapshots::take();
        $this->game->checkOffered($id, Players::getActive()->getPlayableConnectionsIds());
        $connection = Connections::get($id);
        $connection->activate();
        $player = Players::getActive();
        $this->game->giveExtraTime($player->getId());
        // TODO: Move this logic to ResourceSourceRules::postActions() to correctly notify what resource was spent
        Notifications::connectionPlayed($player, $id, $connection);
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        Stack::finishState();
    }

    #[PossibleAction]
    public function actUseOpenProduction(string $resourceName, int $pId): void
    {
        Snapshots::take();
        $offered = $this->getArgs()['otherPlayersResources'];
        $this->game->checkOffered($pId, array_keys($offered));
        $this->game->checkOffered($resourceName, $offered[$pId]);
        $attacker = Players::getActive();
        $victim = Players::get($pId);
        $allCards = $victim->getBoard();
        $resource = ResourcesHelper::getResourceType($resourceName);
        $locationToActivate = $allCards->filter(function (Location $location) use ($victim, $attacker, $resource) {
            return $location instanceof Production
                && LocationRules::isCouldBeUsedAsOpenProd($location, $attacker)
                && in_array($resource, $location->getProduct($victim));
        })->first();

        $locationToActivate->activate($attacker);
        Stats::incPlayer($attacker, STAT_LOCATIONS_USED_OPEN_PROD);
        $this->game->giveExtraTime($attacker->getId());
        Stack::finishState();
    }

    public function zombie(int $playerId): void
    {
        $this->actActionPass();
    }
}
