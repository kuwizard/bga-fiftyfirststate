<?php

namespace Bga\Games\Fiftyfirststate\StateTraits;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;
use Bga\Games\Fiftyfirststate\Rules\LocationRules;
use Bga\Games\Fiftyfirststate\Rules\WorkersRules;

trait PhaseThreeActionTrait
{
    public function argPhaseThreeAction()
    {
        $player = Players::getActive();
        $allOtherLocations = new Collection();
        /** @var Player $otherPlayer */
        foreach (Players::getAllNonPassed($player->getId()) as $otherPlayer) {
            $allOtherLocations = $allOtherLocations->merge($otherPlayer->getBoard());
        }
        $otherPlayersLocations = $allOtherLocations->filter(function ($location) use ($player) {
            $razeReachable = $location->getDefenceValue() <= $player->getResource(RESOURCE_ARROW_RED, false, true);
            return !$location->isRuined() && (LocationRules::isCouldBeUsedAsOpenProd($location, $player) || $razeReachable);
        });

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
                'develop' => $this->whatCanBeUsedForDevel($player),
            ]],
        ];
    }

    public function stPhaseThreeAction()
    {
        $activePlayerWantsToPlay = Globals::willPlayNextTurn()[Players::getActiveId()] ?? null;
        if (!is_null($activePlayerWantsToPlay) && !$activePlayerWantsToPlay) {
            Globals::updatePassNextTurn(Players::getActiveId(), false);
            $this->passTurn();
        }
    }

    private function whatCanBeUsedForDevel(Player $player): array
    {
        $locationsToDevelopWithBrick = $this->getLocationsAvailableToDevelop(RESOURCE_BRICK);
        return [
            'brick' => !$locationsToDevelopWithBrick->empty() && $player->getResource(RESOURCE_BRICK, false) >= 1,
            'development' => $player->getResource(RESOURCE_DEVELOPMENT, false) >= 1
                && !$this->getLocationsAvailableToDevelop(RESOURCE_DEVELOPMENT)->empty(),
            'ammo' => !$locationsToDevelopWithBrick->empty()
                && $player->getResource(RESOURCE_AMMO, false) >= 1
                && $player->getResource(RESOURCE_BRICK, false) === 0,
        ];
    }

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
        $nonFilledStorageLocations = $this->getAllNonFilledStorageLocations($player);
        if (!empty($this->getPlayersAvailableResources($player, $nonFilledStorageLocations))) {
            Stack::insertOnTop(ST_CHOOSE_RESOURCE_TO_STORE, ['pId' => $player->getId()]);
        }
        if (Players::isAllPassed()) {
            Stack::unsuspendNext(ST_PHASE_THREE_ACTION);
            // A hack to prevent last player passing twice after using Undo and having 2 identical atoms
            Stack::removeSecondStateIfExists(ST_PHASE_THREE_ACTION);
        }
        Stack::finishState();
    }

    public function actSpendWorkers(): void
    {
        Snapshots::take();
        WorkersRules::spendWorkers();
    }

    public function actUndo(): void
    {
        Snapshots::take();
        Stack::removeAllAtomsWithState(ST_ACTIVATE_SECOND_TIME);
        Stack::removeAllAtomsWithState(ST_ACTIVATE_SPEND_WORKERS_AGAIN);
        $nextState = Globals::isActionDone() ? ST_CONFIRM_TURN_END : ST_PHASE_THREE_ACTION;
        Stack::insertOnTopAndFinish($nextState);
    }

    public function actEnableFactionActions(bool $combined): void
    {
        Snapshots::take();
        Stack::insertOnTopAndFinish(ST_FACTION_ACTIONS, ['combined' => $combined]);
    }

    public function actEnablePlaceDefenceState(): void
    {
        Snapshots::take();
        Stack::insertOnTopAndFinish(ST_PLACE_DEFENCE);
    }

    public function actUseLocation(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $playable = array_keys($player->getPlayableLocationsWithCardWarnings());
        $this->checkOffered($id, array_intersect($playable, $player->getHand()->getIds()));
        self::giveExtraTime(Players::getActiveId());
        Stack::insertOnTopAndFinish(ST_LOCATION_ACTIONS, ['locationId' => $id]);
    }

    public function actActivateLocation(int $id): void
    {
        Snapshots::take();
        $locations = $this->argPhaseThreeAction()['_private']['active']['locations'];
        if (!isset($locations[$id])) {
            throw new VisibleSystemException(
                "This location cannot be activated. If you think otherwise - please report a bug referring this location id $id"
            );
        }
        $location = Locations::get($id);
        $player = Players::getActive();
        $location->activate($player);
        self::giveExtraTime($player->getId());
        Stack::finishState();
    }

    public function actUseOtherPlayerLocation(int $id): void
    {
        Snapshots::take();
        $this->checkOffered($id, array_keys($this->argPhaseThreeAction()['otherPlayersLocations']));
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

    public function actDevelop(string $resourceName): void
    {
        Snapshots::take();
        // The names the client's Develop buttons send, by the flag that shows each
        $names = ['brick' => 'brick', 'development' => 'devel', 'ammo' => 'ammo'];
        $shown = array_filter($this->whatCanBeUsedForDevel(Players::getActive()));
        $this->checkOffered($resourceName, array_values(array_intersect_key($names, $shown)));
        Stack::insertOnTop(ST_DEVELOP_CHOOSE_FROM_HAND, ['resource' => $resourceName]);
        self::giveExtraTime(Players::getActiveId());
        Stack::finishState();
    }

    public function actTakeConnection(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->checkOffered($id, $this->argPhaseThreeAction()['connectionsToTake']);
        Connections::move($id, [LOCATION_HAND, $player->getId()]);
        self::giveExtraTime($player->getId());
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

    public function actPlayConnection(int $id): void
    {
        Snapshots::take();
        $this->checkOffered($id, Players::getActive()->getPlayableConnectionsIds());
        $connection = Connections::get($id);
        $connection->activate();
        $player = Players::getActive();
        self::giveExtraTime($player->getId());
        // TODO: Move this logic to postActions() in ChooseResourceTrait to correctly notify what resource was spent
        Notifications::connectionPlayed($player, $id, $connection);
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        Stack::finishState();
    }

    public function actUseOpenProduction(string $resourceName, int $pId): void
    {
        Snapshots::take();
        $offered = $this->argPhaseThreeAction()['otherPlayersResources'];
        $this->checkOffered($pId, array_keys($offered));
        $this->checkOffered($resourceName, $offered[$pId]);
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
        self::giveExtraTime($attacker->getId());
        Stack::finishState();
    }
}
