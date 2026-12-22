<?php
namespace Bga\Games\Fiftyfirststate\Core;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\ChoosesType;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Connection;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use Bga\Games\Fiftyfirststate\Rules\SoloResult;

class Notifications
{
    /** The Types that have an icon in the log, by the client's `{...Acon}` names. No Wreckage card has the gas mask */
    private const TYPE_ACONS = [
        ICON_FUEL => 'fuel', ICON_GUN => 'gun', ICON_IRON => 'iron', ICON_BRICK => 'brick', ICON_CARD => 'card',
        ICON_WORKER => 'worker', ICON_VP => 'score', ICON_CHURCH => 'church', ICON_ARROW => 'arrow', ICON_AMMO => 'ammo',
    ];

    /*************************
     **** GENERIC METHODS ****
     *************************/
    private static function notifyAll($name, $msg, $data = [])
    {
        self::updateArgs($data);
        Game::get()->notify->all($name, $msg, $data);
    }

    private static function notify($player, $name, $msg, $data)
    {
        $pId = is_int($player) ? $player : $player->getId();
        self::updateArgs($data);
        Game::get()->notify->player($pId, $name, $msg, $data);
    }

    public static function resourcesChanged(Player $player, array $resources): void
    {
        $resources = ['player' => $player, 'resources' => $resources];
        self::notifyAll('resourcesChanged', '', $resources);
    }

    public static function resourcesLocationChanged(Player $player, int $locationId, string $resourceName): void
    {
        self::notifyAll(
            'resourcesLocationChanged',
            '',
            ['player' => $player, 'locationId' => $locationId, 'resourceName' => $resourceName]
        );
    }

    public static function locationsDrawn(Player $player, ?array $new = null, $disableAnimation = false): void
    {
        if (is_null($new)) {
            $new = $player->getRecentlyDrawnLocations();
        }
        $resources = [
            'player' => $player,
            'new' => $new,
            'disableAnimation' => $disableAnimation,
        ];
        self::notify($player, 'locationsDrawn', '', $resources);
    }

    /** Which card is kept goes to its owner only */
    public static function cardKept(Player $player, Location $kept, Location $source, int $drawn): void
    {
        self::message(unreleased('${player_name} keeps 1 of the ${amount} cards drawn with ${from}'), [
            'player' => $player,
            'amount' => $drawn,
            ...self::fromCard($source),
        ]);
        self::notify($player, 'cardKept', '', [
            'player' => $player,
            'location' => $kept,
            'newPosition' => $player->getPositionOfLocationInHand($kept),
        ]);
    }

    /** The card itself is not named: it lies face down. Which hand card it was goes to its owner only, and first */
    public static function ruinsAdded(Player $player, int $handId, Location $ruins, Location $source, int $points): void
    {
        self::notify($player, 'handCardRuined', '', [
            'player' => $player,
            'handId' => $handId,
            'ruins' => $ruins->getFullData(),
        ]);
        $msg = $points > 0
            ? unreleased('${player_name} adds a card from hand to their State as Ruins with ${from} and gains ${resourcesList}')
            : unreleased('${player_name} adds a card from hand to their State as Ruins with ${from}');
        self::notifyAll('ruinsAdded', $msg, [
            'player' => $player,
            'ruinsId' => $ruins->getId(),
            'resourcesList' => ResourcesHelper::getResourceNames(array_fill(0, $points, RESOURCE_VP)),
            ...self::fromCard($source),
        ]);
    }

    public static function deckChanged()
    {
        self::notifyAll('deckChanged', '', ['deckCount' => Locations::countInLocation(LOCATION_DECK)]);
    }

    public static function locationPicked(Player $player, ?Location $location = null, string $source = ''): void
    {
        $resources = [
            'player' => $player,
            'newPosition' => $player->getPositionOfLocationInHand($location),
            'source' => $source,
            'location' => $location,
            'i18n' => ['locationName'],
        ];
        self::notifyAll('locationPicked', clienttranslate('${player_name} picks a Location ${locationName}'), $resources);
    }

    /** @param string $source 'lookout' or 'deck' */
    public static function virtualPlayerGetsLocation(Location $location, string $source, bool $isRandom = false): void
    {
        $msg = match (true) {
            $source === 'deck' => clienttranslate('${player_name} gets ${locationName} from the deck'),
            $isRandom => clienttranslate('${player_name} gets ${locationName}, picked at random'),
            default => clienttranslate('${player_name} gets ${locationName}, the last Location left'),
        };
        self::notifyAll('virtualPlayerGetsLocation', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'location' => $location,
            'factionRow' => $location->getFactionRow(),
            'source' => $source,
            'deckCount' => Locations::countInLocation(LOCATION_DECK),
            'i18n' => ['player_name', 'locationName'],
        ]);
    }

    public static function virtualPlayerClaimsConnection(int $id, string $deckName, int $points, bool $isRandom): void
    {
        $msg = $isRandom
            ? clienttranslate('${player_name} claims a Connection card from the ${deckName} deck, picked at random, and gets ${resourcesList}')
            : clienttranslate('${player_name} claims a Connection card from the ${deckName} deck and gets ${resourcesList}');
        self::notifyAll('virtualPlayerClaimsConnection', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'id' => $id,
            'deckName' => $deckName,
            'resourcesList' => ResourcesHelper::getResourceNames(array_fill(0, $points, RESOURCE_VP)),
            'score' => VirtualPlayer::getScore(),
            'i18n' => ['player_name', 'deckName'],
        ]);
    }

    /** @param string $pile its key in the client's `virtualPlayer.piles` */
    public static function virtualPlayerRevealsCard(Location $card, string $mode, string $pile, int $attempt, int $maxAttempts): void
    {
        $msg = match ($mode) {
            VP_MODE_REBUILD => clienttranslate('${player_name} tries to rebuild with ${locationName} (attempt ${attempt} of ${maxAttempts})'),
            VP_MODE_RAZE => clienttranslate('${player_name} attacks with ${locationName} (attempt ${attempt} of ${maxAttempts})'),
            VP_MODE_MERCHANT => clienttranslate('${player_name} attacks Deals with ${locationName} (attempt ${attempt} of ${maxAttempts})'),
            default => throw new VisibleSystemException("No card is revealed in the mode {$mode}"),
        };
        self::notifyAll('virtualPlayerRevealsCard', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'location' => $card,
            'pile' => $pile,
            'attempt' => $attempt,
            'maxAttempts' => $maxAttempts,
            'deckCount' => Locations::countInLocation(LOCATION_DECK),
            'i18n' => ['player_name', 'locationName'],
        ]);
    }

    /** The client's `resourcesChanged`, as for a player */
    public static function virtualPlayerRebuilds(Location $match, int $points): void
    {
        $msg = clienttranslate('${player_name} rebuilds: ${locationName} has a matching Type. It gets ${resourcesList}');
        self::notifyAll('resourcesChanged', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'location' => $match,
            'resourcesList' => ResourcesHelper::getResourceNames(array_fill(0, $points, RESOURCE_VP)),
            'resources' => [ResourcesHelper::getResourceName(RESOURCE_VP) => VirtualPlayer::getScore()],
            'i18n' => ['player_name', 'locationName'],
        ]);
    }

    public static function virtualPlayerFailsToRebuild(): void
    {
        self::message(clienttranslate('The rebuild is unsuccessful: ${player_name} has no Location with a matching Type'), [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'i18n' => ['player_name'],
        ]);
    }

    public static function virtualPlayerMissesDeals(Player $player): void
    {
        self::message(clienttranslate('The attack is unsuccessful: ${player_name} has no matching Deal'), [
            'player' => $player,
        ]);
    }

    /** The client's `dealDiscarded`, with a line in the log */
    public static function dealLostToVirtualPlayer(Player $owner, Location $discarded, int $deal): void
    {
        $resource = ResourcesHelper::getResourceName($deal);
        self::notifyAll('dealDiscarded', clienttranslate('${player_name} loses a Deal for ${resourcesList}: ${locationName} is discarded'), [
            'player' => $owner,
            'location' => $discarded,
            'discarded' => $discarded,
            'newDiscardCount' => Locations::countInLocation(LOCATION_DISCARD),
            'resourceRemoved' => $resource,
            'resourcesList' => [$resource],
            'i18n' => ['locationName'],
        ]);
    }

    public static function virtualPlayerMisses(Player $player): void
    {
        self::message(clienttranslate('The attack is unsuccessful: ${player_name} has no Location with a matching Type'), [
            'player' => $player,
        ]);
    }

    public static function attackTargetPickedAtRandom(Location $target): void
    {
        self::message(clienttranslate('Several Locations are tied as the target: ${locationName} is picked at random'), [
            'location' => $target,
            'i18n' => ['locationName'],
        ]);
    }

    public static function virtualPlayerRazes(Player $owner, Location $location, int $points): void
    {
        $msg = clienttranslate(
            '${player_name} razes ${locationName} and gets ${resourcesList}. ${victim_name} gets ${resourcesList2} as a bonus'
        );
        self::notifyAll('virtualPlayerRazes', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'victim' => $owner,
            'location' => $location,
            'resourcesList' => ResourcesHelper::getResourceNames(array_fill(0, $points, RESOURCE_VP)),
            'resourcesList2' => ResourcesHelper::getResourceNames($location->getDeals()),
            'score' => VirtualPlayer::getScore(),
            'i18n' => ['player_name', 'locationName'],
        ]);
    }

    public static function shieldStopsVirtualPlayer(Player $owner, Location $location): void
    {
        $shield = ResourcesHelper::getResourceName(RESOURCE_DEFENCE);
        self::notifyAll('shieldDiscarded', clienttranslate('${player_name} discards ${spendList} from ${locationName} instead of losing it'), [
            'player' => $owner,
            'location' => $location,
            'locationId' => $location->getId(),
            'resourceName' => $shield,
            'spendList' => [$shield],
            'i18n' => ['locationName'],
        ]);
    }

    public static function printedShieldStopsVirtualPlayer(Player $owner, Location $location): void
    {
        self::message(clienttranslate('${player_name} keeps ${locationName}: its printed ${spendList} stops the attack and is not discarded'), [
            'player' => $owner,
            'location' => $location,
            'spendList' => [ResourcesHelper::getResourceName(RESOURCE_DEFENCE)],
            'i18n' => ['locationName'],
        ]);
    }

    /** @param Location $top the last card revealed, now on top of the discard pile */
    public static function virtualPlayerDiscardsPile(Location $top): void
    {
        self::notifyAll('virtualPlayerDiscardsPile', '', [
            'player_id' => VIRTUAL_PLAYER_ID,
            'location' => $top,
            'newDiscardCount' => Locations::countInLocation(LOCATION_DISCARD),
        ]);
    }

    /** The client's `resourcesChanged`, as for a player */
    public static function virtualPlayerScoreChanged(): void
    {
        self::notifyAll('resourcesChanged', '', [
            'player_id' => VIRTUAL_PLAYER_ID,
            'resources' => [ResourcesHelper::getResourceName(RESOURCE_VP) => VirtualPlayer::getScore()],
        ]);
    }

    /** The client's `locationDiscarded`: the card leaves no Ruins */
    public static function virtualPlayerLosesLocation(Player $attacker, Location $location, array $spendList): void
    {
        $msg = clienttranslate(
            '${player_name} razes ${locationName} of ${victim_name}, spending ${spendList}, and gets ${resourcesList}. The card is discarded'
        );
        self::notifyAll('locationDiscarded', $msg, [
            'player' => $attacker,
            'victim_id' => VIRTUAL_PLAYER_ID,
            'victim_name' => VirtualPlayer::getName(),
            'location' => $location,
            'spendList' => ResourcesHelper::getResourceNames($spendList),
            'newDiscardCount' => Locations::countInLocation(LOCATION_DISCARD),
            'resourcesList' => ResourcesHelper::getResourceNames($location->getSpoils()),
            'i18n' => ['locationName', 'victim_name'],
        ]);
    }

    /** The client's `playerPassed`, as for a player */
    public static function virtualPlayerPassed(): void
    {
        self::notifyAll('playerPassed', clienttranslate('${player_name} passes'), [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'i18n' => ['player_name'],
        ]);
    }

    public static function resourcesSpentFaction(Player $player, $resources, $order): void
    {
        self::notifyAll('resourcesSpentFaction', '', [
            'player' => $player,
            'order' => $order,
            'resources' => $resources,
        ]);
    }

    public static function locationBuilt(
        Player $player,
        Location $location,
        array $spendList,
        ?int $resource = null,
        ?Location $oldLocation = null)
    {
        $msg = $oldLocation ? clienttranslate(
            '${player_name} spends ${spendList} to discard ${locationName2} and develop ${locationName} in the ${factionRowName} row, earning 1 ${resourcesList} for developing'
        )
            : clienttranslate('${player_name} spends ${spendList} to build ${locationName} in the ${factionRowName} row');
        self::notifyAll('locationBuilt', $msg, [
            'player' => $player,
            'location' => $location,
            'location2' => $oldLocation,
            'factionRow' => $location->getFactionRow(),
            'factionRowName' => $location->getFactionRowName(),
            'spendList' => is_null($resource) ? ResourcesHelper::getResourceNames($spendList) : [
                ResourcesHelper::getResourceName(
                    $resource
                ),
            ],
            'resourcesList' => is_null($resource) ? null : [ResourcesHelper::getResourceName(RESOURCE_VP)],
            'i18n' => ['locationName', 'locationName2', 'factionRowName'],
        ]);
    }

    public static function locationDealMade(Player $player, Location $location, array $spendList): void
    {
        $msg = clienttranslate(
            '${player_name} makes a deal with ${locationName}, spending ${spendList}, and gets ${resourcesList}'
        );
        $resource = ResourcesHelper::getResourceName($location->getDeals()[0]);
        self::notifyAll('locationDealMade', $msg, [
            'player' => $player,
            'location' => $location,
            'spendList' => ResourcesHelper::getResourceNames($spendList),
            'resource' => $resource,
            'resourcesList' => [$resource],
            'i18n' => ['locationName'],
        ]);
    }

    public static function locationDiscarded(Player $player, Location $location, bool $discardResources = true)
    {
        self::notifyAll('locationDiscarded', '', [
            'player' => $player,
            'location' => $location,
            'newDiscardCount' => Locations::countInLocation(LOCATION_DISCARD),
            'discardResources' => $discardResources,
        ]);
    }

    public static function locationRazed(Player $player, Location $location, array $spendList): void
    {
        $msg = clienttranslate('${player_name} razes ${locationName}, spending ${spendList}, and gets ${resourcesList}');
        self::notifyAll('locationDiscarded', $msg, [
            'player' => $player,
            'location' => $location,
            'spendList' => ResourcesHelper::getResourceNames($spendList),
            'newDiscardCount' => Locations::countInLocation(LOCATION_DISCARD),
            'resourcesList' => ResourcesHelper::getResourceNames($location->getSpoils()),
            'i18n' => ['locationName'],
        ]);
    }

    public static function resourcesPlacedOnLocation(Player $player, int $id, array $resources, $location = null)
    {
        if ($location) {
            $msg = clienttranslate('${player_name} places ${resourcesList} to the ${locationName} as a building bonus');
        } else {
            $msg = '';
        }
        self::notifyAll('resourcesPlacedOnLocation', $msg, [
            'player' => $player,
            'id' => $id,
            'resources' => $resources,
            'resourcesList' => $resources,
            'location' => $location,
            'locationName' => $location ? $location->getName() : null,
            'i18n' => ['locationName'],
        ]);
    }

    public static function locationRuined(Player $owner, Location $location, Player $attacker, int $amountOfRedArrows)
    {
        $msg = clienttranslate(
            '${player_name} razes other player\'s ${locationName} for ${spendList} getting ${resourcesList}. ${victim_name} gets ${resourcesList2} as a bonus'
        );
        $redArrows = array_fill(0, $amountOfRedArrows, RESOURCE_ARROW_RED);
        self::notifyAll('locationRuined', $msg, [
            'player' => $attacker,
            'location' => $location,
            'victim' => $owner,
            'spendList' => ResourcesHelper::getResourceNames($redArrows),
            'resourcesList' => ResourcesHelper::getResourceNames($location->getSpoils()),
            'resourcesList2' => ResourcesHelper::getResourceNames($location->getDeals()),
        ]);
    }

    public static function connectionTaken(Player $player, int $id, string $deckName)
    {
        $msg = clienttranslate('${player_name} spends ${spendList} to take a Connection card from a ${deckName} deck');
        self::notifyAll('connectionTaken', $msg, [
            'player' => $player,
            'id' => $id,
            'deckName' => $deckName,
            'spendList' => ResourcesHelper::getResourceNames([RESOURCE_WORKER, RESOURCE_WORKER]),
            'i18n' => ['deckName'],
        ]);
    }

    public static function connectionPlayed(Player $player, int $id, Connection $connection)
    {
        if (empty($connection->getSpendRequirements())) {
            $msg = clienttranslate('${player_name} plays a Connection card from hand and gets ${resourcesList}');
        } else {
            $msg = clienttranslate(
                '${player_name} plays a Connection card from hand, spends ${spendList} and gets ${resourcesList}'
            );
        }
        self::notifyAll('connectionPlayed', $msg, [
            'player' => $player,
            'id' => $id,
            'spendList' => ResourcesHelper::getResourceNames($connection->getSpendRequirements()),
            'resourcesList' => $connection->getBonusUi(),
        ]);
    }

    /** @param int[] $resources */
    public static function passiveAbilityApplied(Player $player, Location $location, array $resources)
    {
        $msg = clienttranslate('The ability of ${locationName} was activated. ${player_name} gets ${resourcesList}');
        self::message($msg, [
            'player' => $player,
            'location' => $location,
            'resourcesList' => ResourcesHelper::getResourceNames($resources),
        ]);
    }

    public static function connectionDiscarded(Player $player, int $id)
    {
        self::notifyAll('connectionDiscarded', '', [
            'player' => $player,
            'id' => $id,
        ]);
    }

    public static function newConnections(array $connections)
    {
        self::notifyAll(
            'newConnections',
            clienttranslate('New round starts with a phase 1: Lookout. Players should select new Locations'),
            [
                'connections' => $connections,
            ]
        );
    }

    public static function playerPassed($player)
    {
        self::notifyAll('playerPassed', clienttranslate('${player_name} passes'), [
            'player' => $player,
        ]);
    }

    public static function playerGotResourcesFromStorage(Player $player, Location $location, array $resources)
    {
        $msg = clienttranslate('${player_name} gets all resources back from ${locationName}');
        self::notifyAll('playerGotResourcesFromStorage', $msg, [
            'player' => $player,
            'location' => $location,
            'resources' => $resources,
            'i18n' => ['locationName'],
        ]);
    }

    public static function playersResetAllResources()
    {
        self::notifyAll('playersResetAllResources', '');
    }

    public static function lastRound(Player $player)
    {
        self::notifyAll('lastRound', clienttranslate('${player_name} reached 25 ${scoreIcon}! End of game is triggered!'), [
            'player' => $player,
            'scoreIcon' => '',
        ]);
    }

    /** The client's `lastRound`, as for a player */
    public static function virtualPlayerTriggersLastRound(): void
    {
        self::notifyAll('lastRound', clienttranslate('${player_name} reached 25 ${scoreIcon}! End of game is triggered!'), [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'scoreIcon' => '',
            'i18n' => ['player_name'],
        ]);
    }

    public static function roundChanged(int $round): void
    {
        self::notifyAll('roundChanged', '', ['round' => $round]);
    }

    public static function removeLastRound()
    {
        self::notifyAll('removeLastRound', '');
    }

    public static function dealDiscarded(Player $player, Location $discarded, int $newDiscardCount, string $resource)
    {
        self::notifyAll('dealDiscarded', '', [
            'player' => $player,
            'discarded' => $discarded,
            'newDiscardCount' => $newDiscardCount,
            'resourceRemoved' => $resource,
        ]);
    }

    public static function locationsReshuffle()
    {
        self::notifyAll('locationsReshuffle', clienttranslate('Locations deck has been reshuffled'), [
            'deckCount' => Locations::countInLocation(LOCATION_DECK),
            'discardCount' => Locations::countInLocation(LOCATION_DISCARD),
        ]);
    }

    public static function connectionsReshuffle()
    {
        self::message(clienttranslate('Connections decks have been reshuffled'));
    }

    /** Studio only: debug_undo rewrote the table */
    public static function studioReload(): void
    {
        self::notifyAll('studioReload', '');
    }

    public static function message(string $message, array $data = [])
    {
        self::notifyAll('message', $message, $data);
    }

    public static function discardTwoCards(Player $player)
    {
        self::message(clienttranslate('${player_name} discards two locations'), [
            'player' => $player,
        ]);
    }

    public static function gotProductionAndOrBuildingBonuses(
        Player $player,
        Location $location,
        array $product,
        array $buildingBonus)
    {
        if (!empty($product) && !empty($buildingBonus)) {
            $msg = clienttranslate(
                '${locationName} is a Production with a building bonus so ${player_name} gets ${resourcesList}'
            );
            $resourcesList = array_merge($product, $buildingBonus);
        } elseif (!empty($buildingBonus)) {
            $msg = clienttranslate('${locationName} has a building bonus so ${player_name} gets ${resourcesList}');
            $resourcesList = $buildingBonus;
        } elseif (!empty($product)) {
            $msg = clienttranslate('${locationName} is a Production so ${player_name} gets ${resourcesList}');
            $resourcesList = $product;
        } else {
            return;
        }
        $typeIcon = null;
        if ($location instanceof ChoosesType) {
            $msg = unreleased('${locationName} has a building bonus: ${player_name} chooses the ${typeIcon} Type and gets ${resourcesList}');
            $typeIcon = self::TYPE_ACONS[$location->chosenType($player)] ?? '';
        }
        self::message($msg, [
            'typeIcon' => $typeIcon,
            'player' => $player,
            'location' => $location,
            'resourcesList' => ResourcesHelper::getResourceNames($resourcesList),
            'i18n' => ['locationName'],
        ]);
    }

    public static function resourceStolen(Player $activePlayer, Player $victim, int $resource)
    {
        $msg = clienttranslate('${player_name} steals ${resourcesList} from ${victim_name}');
        self::message($msg, [
            'player' => $activePlayer,
            'victim' => $victim,
            'resourcesList' => ResourcesHelper::getResourceNames([$resource]),
        ]);
    }

    public static function actionUsed(
        Player $player,
        int $activatorId,
        array $spend,
        array $bonus,
        Player|null $victim,
        bool|null $isDeal,
        array $wrecked = []): void
    {
        if ($activatorId === 0) {
            throw new VisibleSystemException('$activatorId is 0');
        }
        $location = $activatorId >= FACTION_NEW_YORK && $activatorId <= FACTION_MERCHANTS + 3
            ? null
            : Locations::get($activatorId);
        $ofVirtualPlayer = $location !== null && VirtualPlayer::owns($location->getId());
        $spendList = [];
        $deal = null;
        foreach ($spend as $item) {
            if (is_integer($item)) {
                $spendList[] = $item;
            } else if ($isDeal) {
                $deal = $item;
            }
        }
        if ($victim) {
            $msg = clienttranslate(
                '${player_name} uses ${from} as an Open Production, spends ${spendList} to gain ${resourcesList}. ${victim_name} gains ${spendList} as the owner'
            );
        } else if ($ofVirtualPlayer) {
            $msg = clienttranslate(
                '${player_name} uses ${from} as an Open Production, spends ${spendList} to gain ${resourcesList}. ${victim_name} gains ${resourcesList2} as the owner'
            );
        } else if ($isDeal) {
            if (empty($spendList)) {
                $msg = clienttranslate(
                    '${player_name} uses ${from}, spends a deal giving ${dealResource} to gain ${resourcesList}'
                );
            } else {
                $msg = clienttranslate(
                    '${player_name} uses ${from}, spends ${spendList} and a deal giving ${dealResource} to gain ${resourcesList}'
                );
            }
        } else if ($location instanceof ChoosesType) {
            $msg = unreleased(
                '${player_name} uses ${from}, spends ${spendList}, chooses the ${typeIcon} Type and gains ${resourcesList}'
            );
        } else if (empty($bonus)) {
            $msg = unreleased('${player_name} uses ${from}, spends ${spendList}');
        } else {
            $msg = clienttranslate(
                '${player_name} uses ${from}, spends ${spendList} to gain ${resourcesList}'
            );
        }

        $data = [
            'player' => $player,
            'spendList' => ResourcesHelper::getResourceNames($spendList),
            'resourcesList' => ResourcesHelper::getResourceNames($bonus),
            'victim' => $victim,
            'dealResource' => $isDeal ? ResourcesHelper::getResourceNames($deal->getDeals()) : null,
            ...self::fromCard($location),
        ];
        if ($ofVirtualPlayer) {
            $data['victim_id'] = VIRTUAL_PLAYER_ID;
            $data['victim_name'] = VirtualPlayer::getName();
            $data['resourcesList2'] = [ResourcesHelper::getResourceName(RESOURCE_VP)];
            $data['i18n'][] = 'victim_name';
        }
        if ($location instanceof ChoosesType) {
            $data['typeIcon'] = self::TYPE_ACONS[$location->chosenType($player)] ?? '';
        }
        if ($wrecked !== []) {
            $removes = $location instanceof Action && $location->removesWreckage();
            [$msg, $wreckData] = self::actionWithWrecks($player, $wrecked, !empty($bonus), $removes);
            $data = array_merge($data, $wreckData);
        }
        self::message($msg, $data);
    }

    /**
     * The line of a card that Wrecks or removes a token: one sentence for the payment, the picks and the gain.
     *
     * @param list<array{int, int, int}> $wrecked owner id, Location id and icon position of each pick, in order
     * @return array{string, array} the message and the args it adds
     */
    private static function actionWithWrecks(Player $player, array $wrecked, bool $gains, bool $removes): array
    {
        $data = [];
        foreach ($wrecked as $i => [$ownerId, $locationId, $position]) {
            $location = Locations::get($locationId);
            $suffix = $i === 0 ? '' : $i + 1;
            $data["location{$suffix}"] = $location;
            $data["typeIcon{$suffix}"] = self::typeAcon($location, $position);
            $data["target{$suffix}"] = self::wreckTarget($player, $ownerId, $location);
        }

        $msg = match (true) {
            $removes => unreleased('${player_name} uses ${from}, spends ${spendList} to remove the Wreckage from the ${typeIcon} Type on ${target}'),
            count($wrecked) === 2 => unreleased(
                '${player_name} uses ${from}, spends ${spendList} to Wreck the ${typeIcon} Type on ${target} and the ${typeIcon2} Type on ${target2}'
            ),
            $gains => unreleased('${player_name} uses ${from}, spends ${spendList} to Wreck the ${typeIcon} Type on ${target} and gain ${resourcesList}'),
            default => unreleased('${player_name} uses ${from}, spends ${spendList} to Wreck the ${typeIcon} Type on ${target}'),
        };

        return [$msg, $data];
    }

    /**
     * The args of "with this card". The card goes along whole: the client draws its name in the log bold, with the
     * card as a tooltip.
     *
     * @param ?Location $source null for a faction action
     */
    private static function fromCard(?Location $source): array
    {
        return [
            'from' => $source?->getName() ?? clienttranslate('a faction action'),
            'fromLocation' => $source,
            'i18n' => ['from'],
        ];
    }

    /**
     * A card with a Wreckage token, as a log of its own inside a line: an opponent's comes with their name.
     *
     * @return array{log: string, args: array<string, mixed>}
     */
    private static function wreckTarget(Player $actor, int $ownerId, Location $location): array
    {
        $args = ['location' => $location, 'locationName' => $location->getName(), 'i18n' => ['locationName']];
        if ($ownerId === $actor->getId()) {
            return ['log' => '${locationName}', 'args' => $args];
        }

        $args['victim_id'] = $ownerId;
        if ($ownerId === VIRTUAL_PLAYER_ID) {
            $args['victim_name'] = VirtualPlayer::getName();
            $args['i18n'][] = 'victim_name';
        } else {
            $args['victim_name'] = Players::get($ownerId)->getName();
        }

        return [
            'log' => unreleased('${victim_name}\'s ${locationName}'),
            'args' => $args,
        ];
    }

    private static function typeAcon(Location $location, int $position): string
    {
        return self::TYPE_ACONS[$location->getPrintedIcons()[$position]] ?? '';
    }

    public static function endOfGameVPGained(Player $player, int $amount, int $total)
    {
        $msg = clienttranslate(
            '${player_name} gets ${amount}${resourcesList} for each Location in their State increasing total to ${total}'
        );
        self::notifyAll('endOfGameVPGained', $msg, [
            'player' => $player,
            'amount' => $amount,
            'total' => $total,
            'resourcesList' => ResourcesHelper::getResourceNames([RESOURCE_VP]),
        ]);
    }

    /** The client's `endOfGameVPGained`, as for a player */
    public static function virtualPlayerEndOfGameVPGained(int $amount): void
    {
        $msg = clienttranslate(
            '${player_name} gets ${amount}${resourcesList} for each Location in their State increasing total to ${total}'
        );
        self::notifyAll('endOfGameVPGained', $msg, [
            'player_id' => VIRTUAL_PLAYER_ID,
            'player_name' => VirtualPlayer::getName(),
            'amount' => $amount,
            'total' => VirtualPlayer::getScore(),
            'resourcesList' => ResourcesHelper::getResourceNames([RESOURCE_VP]),
            'i18n' => ['player_name'],
        ]);
    }

    /** @param ?string $title null: the player has lost */
    public static function soloResult(Player $player, ?string $title): void
    {
        $score = $player->getScore();
        $virtualScore = VirtualPlayer::getScore();
        $msg = match (true) {
            $title !== null => clienttranslate(
                '${player_name} wins against ${victim_name}, ${score} to ${virtualScore}, and earns the title of ${title}!'
            ),
            $score === $virtualScore => clienttranslate(
                '${player_name} loses against ${victim_name}: a tie at ${score} is not enough to win'
            ),
            default => clienttranslate('${player_name} loses against ${victim_name}, ${score} to ${virtualScore}'),
        };
        self::notifyAll('soloResult', $msg, [
            'player' => $player,
            'victim_id' => VIRTUAL_PLAYER_ID,
            'victim_name' => VirtualPlayer::getName(),
            'score' => $score,
            'virtualScore' => $virtualScore,
            'title' => $title,
            'result' => SoloResult::getUiData(),
            'i18n' => ['victim_name', 'title'],
        ]);
    }

    public static function playerPhaseTwoProductionFaction($player, $factionProd)
    {
        $msg = clienttranslate('${player_name} gets ${resourcesList} from Faction production');
        self::notifyAll('playerPhaseTwoProduction', $msg, [
            'player' => $player,
            'resourcesList' => ResourcesHelper::getResourceNames($factionProd),
        ]);
    }

    public static function playerPhaseTwoProductionLocations($player, $prodLocations)
    {
        $msg = clienttranslate('Also ${player_name} gets ${resourcesList} from Production Locations');
        self::notifyAll('playerPhaseTwoProduction', $msg, [
            'player' => $player,
            'resourcesList' => ResourcesHelper::getResourceNames($prodLocations),
        ]);
    }

    public static function playerPhaseTwoDeals($player, $dealsProd)
    {
        $msg = clienttranslate('Finally, ${player_name} gets ${resourcesList} from deals');
        self::notifyAll('playerPhaseTwoProduction', $msg, [
            'player' => $player,
            'resourcesList' => ResourcesHelper::getResourceNames($dealsProd),
        ]);
    }

    public static function firstPlayerChanged(Player $player): void
    {
        $msg = clienttranslate('${player_name} is the first player for the next round');
        self::notifyAll('firstPlayerChanged', $msg, [
            'player' => $player,
        ]);
    }

    public static function applyFactions(array $data): void
    {
        self::notifyAll('applyFactions', '', $data);
    }

    public static function locationDefended(Player $player, Location $location)
    {
        $msg = clienttranslate('${player_name} places a ${spendList} on ${locationName}');
        self::notifyAll('locationDefended', $msg, [
            'player' => $player,
            'location' => $location,
            'spendList' => ResourcesHelper::getResourceNames([RESOURCE_DEFENCE]),
        ]);
    }

    public static function locationWrecked(Player $actor, int $ownerId, Location $location, int $position, bool $logged = true): void
    {
        $msg = $logged ? unreleased('${player_name} Wrecks the ${typeIcon} Type on ${target}') : '';
        self::notifyAll('locationWrecked', $msg, [
            'player' => $actor,
            'ownerId' => $ownerId,
            'locationId' => $location->getId(),
            'position' => $position,
            'location' => $location,
            'typeIcon' => self::typeAcon($location, $position),
            'target' => self::wreckTarget($actor, $ownerId, $location),
        ]);
    }

    public static function wreckageRemoved(Player $actor, Location $location): void
    {
        self::notifyAll('wreckageRemoved', '', ['player' => $actor, 'location' => $location]);
    }

    public static function wreckageMoved(
        Player $player,
        Location $source,
        int $ownerId,
        Location $from,
        int $fromPosition,
        Location $to,
        int $toPosition): void
    {
        $msg = unreleased(
            '${player_name} uses ${from} to move Wreckage from the ${typeIcon} Type on ${target} to the ${typeIcon2} Type on ${target2}'
        );
        self::notifyAll('wreckageMoved', $msg, [
            'player' => $player,
            'location' => $from,
            'location2' => $to,
            'typeIcon' => self::typeAcon($from, $fromPosition),
            'typeIcon2' => self::typeAcon($to, $toPosition),
            'target' => self::wreckTarget($player, $ownerId, $from),
            // A token only lands in the player's own State
            'target2' => self::wreckTarget($player, $player->getId(), $to),
            ...self::fromCard($source),
        ]);
    }

    public static function actionPhaseStarted(): void
    {
        self::message(clienttranslate('{highlight}Phase 3: Action'));
    }

    public static function wreckageNotMoved(Player $player, Location $source): void
    {
        self::message(unreleased('${player_name} does not move any Wreckage with ${from}'), [
            'player' => $player,
            ...self::fromCard($source),
        ]);
    }

    public static function passStatusChanged(int $pId, bool $status): void
    {
        self::notify($pId, 'passStatusChanged', '', ['status' => $status]);
    }

    /*********************
     **** UPDATE ARGS ****
     *********************/
    /*
     * Automatically adds some standard field about player and/or card
     */
    protected static function updateArgs(&$data)
    {
        if (isset($data['player'])) {
            $data['player_id'] = $data['player']->getId();
            $data['player_name'] = $data['player']->getName();
            unset($data['player']);
        }

        if (isset($data['victim'])) {
            $data['victim_id'] = $data['victim']->getId();
            $data['victim_name'] = $data['victim']->getName();
            unset($data['victim']);
        }

        if (isset($data['location'])) {
            $data['locationName'] = $data['location']->getName();
        }

        if (isset($data['location2'])) {
            $data['locationName2'] = $data['location2']->getName();
        }

        // After a reload BGA keeps only what the log text names: the client needs these to draw the line
        $needed = array_values(array_filter(
            ['player_id', 'victim_id', 'location', 'location2', 'fromLocation'],
            static fn(string $key): bool => isset($data[$key]),
        ));
        if ($needed !== []) {
            $data['preserve'] = $needed;
        }
    }
}
