<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use JsonSerializable;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\DB_Manager;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

/*
 * Player: all utility functions concerning a player
 */

class Player extends DB_Manager implements JsonSerializable
{
    protected static $table = 'player';
    protected static $primary = 'player_id';

    protected int $id;
    protected int $no; // natural order
    protected string $name; // player name
    protected string $color;
    protected int $faction;
    protected int $factionSide;
    protected int $score = 0;
    protected bool $zombie = false;
    protected int $fuel;
    protected int $gun;
    protected int $iron;
    protected int $brick;
    protected int $worker;
    protected int $arrowGrey;
    protected int $arrowRed;
    protected int $arrowBlue;
    protected int $arrowUni;
    protected int $ammo;
    protected int $defence;
    protected int $devel;
    protected bool $passed;
    private array $recentlyDrawnLocations;

    public function __construct($row)
    {
        if ($row != null) {
            $this->id = (int) $row['player_id'];
            $this->no = (int) $row['player_no'];
            $this->name = $row['player_name'];
            $this->color = $row['player_color'];
            $this->faction = $this->getFaction();
            $this->factionSide = $row['player_faction_side'];
            $this->score = Game::get()->bga->playerScore->get($this->id);
            $this->zombie = (int) $row['player_zombie'] === 1;
            $this->fuel = (int) $row['player_fuel'];
            $this->gun = (int) $row['player_gun'];
            $this->iron = (int) $row['player_iron'];
            $this->brick = (int) $row['player_brick'];
            $this->worker = (int) $row['player_worker'];
            $this->arrowGrey = (int) $row['player_arrow_grey'];
            $this->arrowRed = (int) $row['player_arrow_red'];
            $this->arrowBlue = (int) $row['player_arrow_blue'];
            $this->arrowUni = (int) $row['player_arrow_uni'];
            $this->ammo = (int) $row['player_ammo'];
            $this->defence = (int) $row['player_defence'];
            $this->devel = (int) $row['player_devel'];
            $this->passed = (int) $row['player_passed'] === 1;
        }
        $this->recentlyDrawnLocations = [];
    }

    /*
     * Getters
     */
    public function getId()
    {
        return $this->id;
    }

    public function getNo()
    {
        return $this->no;
    }

    public function getName()
    {
        return $this->name;
    }

    public function getColor()
    {
        return $this->color;
    }

    public function getScore()
    {
        return $this->score;
    }

    public function isZombie()
    {
        return $this->zombie;
    }

    public function isPassed(): bool
    {
        return $this->passed;
    }

    public function getPref($prefId)
    {
        return Preferences::get($this->id, $prefId);
    }

    public function getRecentlyDrawnLocations(): array
    {
        // Positions are resolved now, not at draw time: the hand is sorted, so a later draw
        // in the same action (e.g. Pub production + building bonus) shifts earlier cards
        $result = [];
        foreach ($this->recentlyDrawnLocations as $location) {
            $result[$this->getPositionOfLocationInHand($location)] = $location;
        }
        return $result;
    }

    public function getFactionSide()
    {
        return $this->factionSide;
    }

    public function getFaction(): int
    {
        return [
            "bcc6cc" => FACTION_NEW_YORK, // remove this after all games will be created after 18/10/2024
            "869da8" => FACTION_NEW_YORK,
            "ffa500" => FACTION_APPALACHIAN,
            "ff0000" => FACTION_MUTANTS,
            "0000ff" => FACTION_MERCHANTS,
        ][$this->color];
    }

    private function getColorForFaction(int $faction): string
    {
        return [
            FACTION_NEW_YORK => "869da8",
            FACTION_APPALACHIAN => "ffa500",
            FACTION_MUTANTS => "ff0000",
            FACTION_MERCHANTS => "0000ff",
        ][$faction];
    }

    /** @return int[] */
    public function getDeals(): array
    {
        return $this->combineResources(LOCATION_DEALS);
    }

    /** @return int[] */
    public function getProduction(): array
    {
        return $this->combineResources(LOCATION_BOARD);
    }

    /** @return int[] */
    public function getFactionProduction(): array
    {
        $name = 'Bga\Games\Fiftyfirststate\Data\Factions\\' . Factions::getName($this->getFaction());
        /** @var Faction $faction */
        $faction = new $name;
        return $faction->getProduction();
    }

    /** @return Act[] */
    public function getFactionActions(): array
    {
        $name = 'Bga\Games\Fiftyfirststate\Data\Factions\\' . Factions::getName($this->getFaction());
        /** @var Faction $faction */
        $faction = new $name;
        return $faction->getActions();
    }

    private function getUsedFactionActions(): array
    {
        if ($this->isPassed()) {
            return [];
        }
        $actions = $this->getFactionActions();
        $dbActions = Factions::getAllForFaction($this->faction);
        if (empty($dbActions)) {
            return [];
        }
        $used = [];
        foreach ($actions as $id => $action) {
            $key = array_search(strval($id), array_column($dbActions, 'action_number'));
            if ((int) $dbActions[$key]['used'] === 1) {
                $used[$id] = $action->getSpendRequirementsUIRemoveCard();
            }
        }
        return $used;
    }

    /** @param Act[]|null $actions */
    public function getAvailableFactionActions(?array $actions = null): array
    {
        if (!$actions) {
            $actions = $this->getFactionActions();
        }
        $availableActions = [];
        $dbActions = Factions::getAllForFaction($this->faction);
        foreach ($actions as $id => $action) {
            $isAvailable = true;
            $requirements = array_count_values($action->getSpendRequirements());
            foreach ($requirements as $requirement => $amount) {
                if ($this->getResource($requirement, false, true) < $amount) {
                    $isAvailable = false;
                    break;
                }
            }
            if ($isAvailable) {
                $key = array_search(strval($id), array_column($dbActions, 'action_number'));
                if ((int) $dbActions[$key]['used'] === 0) {
                    $availableActions[$id] = $action;
                }
            }
        }
        return $availableActions;
    }

    public function getHandAmount(): int
    {
        return Locations::countInLocation([LOCATION_HAND, $this->id]) + Connections::getInHand($this->id);
    }

    public function getHand(): Collection
    {
        return Locations::getHand($this->id);
    }

    public function getResourcesWithNames(array $resources): array
    {
        $result = [];
        foreach ($resources as $resource) {
            $result[ResourcesHelper::getResourceName($resource)] = $this->getResource($resource);
        }
        return $result;
    }

    public function getResource(int $resource, bool $factionOnly = true, bool $considerJoker = false): int
    {
        $resourceName = ResourcesHelper::getResourceName($resource);
        if ($resource === RESOURCE_CARD) {
            return $this->getHandAmount();
        } else if ($resource === RESOURCE_DEAL) {
            return 0;
        } else if ($resource === RESOURCE_ANY_OF_MAIN) {
            $arrayOfFalses = array_fill(0, count(MAIN_RESOURCES_LIST), false);
            // for each resource it calls $this->getResource(resource, false)
            return array_sum(array_map([$this, 'getResource'], MAIN_RESOURCES_LIST, $arrayOfFalses));
        } else {
            $playerResource = $this->$resourceName;
            if ($factionOnly) {
                $cardResource = 0;
            } else {
                $allCardsResources = array_count_values(Resources::getMultiple(Locations::getBoard($this->id)->getIds()));
                $cardResource = $allCardsResources[$resource] ?? 0;
            }
            if ($considerJoker) {
                $joker = Resources::getJokerFor($resource);
                $jokersAmount = $joker ? $this->getResource($joker, false) : 0;
            } else {
                $jokersAmount = 0;
            }
            return $playerResource + $cardResource + $jokersAmount;
        }
    }

    public function getPlayableLocationsWithCardWarnings(): array
    {
        $hand = $this->getHand()->toArray();
        $result = [];
        foreach ($hand as $location) {
            $availableActions = $this->getAvailableLocationActions($location);
            if (!empty($availableActions)) {
                $result[$location->getId()] = false; // false is showing we don't need a card warning
            }
        }
        foreach ($this->getBoard() as $location) {
            if ($location instanceof Action) {
                $isActivatable = $location->isActivatable();
                if ($isActivatable) {
                    foreach (array_count_values($location->getSpendRequirements()) as $requirement => $amount) {
                        if ($requirement === RESOURCE_DEAL) {
                            $isActivatable = !empty($this->getDeals());
                        } else if ($this->getResource($requirement, false, true) < $amount) {
                            $isActivatable = false;
                            break;
                        }
                    }
                }
                // A card that costs a Wreck needs a target for every one (WR p.3, p.4), and a removal a token
                if ($isActivatable) {
                    $isActivatable = Wreck::canWreck($this, $location->getWrecks())
                        && (!$location->removesWreckage() || Wreck::canRemove($this));
                }
                if ($isActivatable) {
                    $result[$location->getId()] = $location->drawsCardWhenActivated();
                }
            }
        }
        return $result;
    }

    public function getPlayableConnectionsIds(): array
    {
        $connections = Connections::getInLocation([LOCATION_HAND, $this->id]);
        return $connections->filter(function (Connection $connection) {
            $requirements = $connection->getSpendRequirements();
            foreach (array_count_values($requirements) as $requirement => $amount) {
                if ($this->getResource($requirement, false, true) < $amount) {
                    return false;
                }
            }
            return true;
        })->getIds();
    }

    public function getProductionLocations(): Collection
    {
        return $this->getBoard()->filter(function (Location $location) {
            return $location instanceof Production;
        });
    }

    public function getAvailableLocationActions(Location $location): array
    {
        $availableActions = [];
        $passiveAbilitiesLocations = $this->getAllPassiveLocations();
        /** @var Location $location */
        if ($this->getResource(RESOURCE_ARROW_RED, false, true) >= $location->getDistance()) {
            $resourcesForRaze = $passiveAbilitiesLocations->map(function (FeaturePassiveAbility $location) {
                return $location->getBonusFor(LOCATION_ACTION_RAZE);
            })->toArray();
            $availableActions['raze'] = in_array(RESOURCE_CARD, $location->getSpoils())
                || in_array(RESOURCE_CARD, $resourcesForRaze);
        }
        if ($this->getResource(RESOURCE_ARROW_GREY, false, true) >= $location->getDistance()) {
            $availableActions['build'] = $location->drawsCardWhenBuilt($this);
        }
        if ($this->getResource(RESOURCE_ARROW_BLUE, false, true) >= $location->getDistance()) {
            $resourcesForDeal = $passiveAbilitiesLocations->map(function (FeaturePassiveAbility $location) {
                return $location->getBonusFor(LOCATION_ACTION_DEAL);
            })->toArray();
            $availableActions['deal'] = in_array(RESOURCE_CARD, $location->getDeals())
                || in_array(RESOURCE_CARD, $resourcesForDeal);
        }
        return $availableActions;
    }

    /** @return int[] */
    public function getBoardIcons(int $icon): array
    {
        $allIcons = array_merge(
            ...$this->getBoard()->map(function ($location) {
            /** @var Location $location */
            return $location->getIcons();
        })->toArray()
        );
        return array_intersect($allIcons, [$icon]);
    }

    /**
     * @param string|null $row only the Locations of one row, a FACTION_ROW_*
     * @return array<int, int> how many icons of each active Type the State holds
     */
    public function countTypes(?string $row = null): array
    {
        $counts = [];
        foreach ($this->getBoard() as $location) {
            if ($row !== null && $location->getFactionRow() !== $row) {
                continue;
            }
            foreach ($location->getIcons() as $icon) {
                if ($icon !== ICON_VOID) {
                    $counts[$icon] = ($counts[$icon] ?? 0) + 1;
                }
            }
        }
        return $counts;
    }

    /** Whether `$location`, just put into the State, has an active Type no other Location there has (`[H9]`) */
    public function bringsNewType(Location $location): bool
    {
        $others = [ICON_VOID];
        foreach ($this->getBoard() as $other) {
            if ($other->getId() !== $location->getId()) {
                array_push($others, ...$other->getIcons());
            }
        }

        return array_diff($location->getIcons(), $others) !== [];
    }

    /** How many different Types the State holds more than `$threshold` of (WR p.3) */
    public function countTypesAbove(int $threshold): int
    {
        return count(array_filter($this->countTypes(), static fn(int $count): bool => $count > $threshold));
    }

    /** Ruins, cards printed without a Type and cards with every Type Wrecked (WR p.3) */
    public function countTypelessLocations(): int
    {
        return $this->getBoard(true)->filter(function (Location $location) {
            return $location->isRuined() || $location->isTypeless();
        })->count();
    }

    /** Every Wreckage token in the State, whoever placed it (WR p.4) */
    public function countWreckageTokens(): int
    {
        return array_sum($this->getBoard()->map(function (Location $location) {
            return $location->getWreckageCount();
        })->toArray());
    }

    public function getBoard(bool $includeRuins = false): Collection
    {
        $withRuins = Locations::getBoard($this->id);
        if ($includeRuins) {
            return $withRuins;
        } else {
            return $withRuins->filter(function (Location $location) {
                return !$location->isRuined();
            });
        }
    }

    public function getAllPassiveLocations()
    {
        return $this->getBoard()->filter(function ($location) {
            return $location instanceof FeaturePassiveAbility;
        });
    }

    public function getTotalResourcesCount(): int
    {
        return array_sum(array_map(function ($resource) {
            return $this->getResource($resource);
        }, [...ALL_RESOURCES_LIST, RESOURCE_CARD]));
    }

    /** @return int[] */
    public function getResourcesNotZero($requested): array
    {
        return array_filter($requested, function ($resource) {
            return $this->getResource($resource) > 0;
        });
    }

    public function getPositionOfLocationInHand($location)
    {
        $locatedLocation = $this->getHand()->filter(function ($loc) use ($location) {
            return $loc->getId() === $location->getId();
        });
        return array_keys($locatedLocation->toAssoc())[0];
    }

    public function isReceiveNewCardOnRaze()
    {
        $board = $this->getBoard();
        $locationsGivingCardOnRazeAmount = $board->filter(function (Location $location) {
            return $location instanceof FeaturePassiveAbility
                && $location->isTriggeredBy(LOCATION_ACTION_RAZE)
                && $location->getBonusFor(LOCATION_ACTION_RAZE) === RESOURCE_CARD;
        });
        return $locationsGivingCardOnRazeAmount->count() > 0;
    }

    public function increaseResources(array $resources): void
    {
        foreach ($resources as $type => $amount) {
            $this->increaseResource($type, $amount);
        }
    }

    public function increaseResource(int $type, int $amount = 1, bool $endOfGame = false): int
    {
        $name = ResourcesHelper::getResourceName($type);
        if ($type === RESOURCE_CARD) {
            $newLocations = $this->drawCards($amount);
            foreach ($newLocations->toArray() as $location) {
                $this->recentlyDrawnLocations[$location->getId()] = $location;
            }
            return 0; // We don't need it actually
        } else {
            $newAmount = $this->{$name} + $amount;
            $this->{$name} = $newAmount;
            if ($type === RESOURCE_VP) {
                // The client is told by the game's own notifications
                Game::get()->bga->playerScore->set($this->id, $newAmount, null);
            } else {
                $this->updateResource(ResourcesHelper::getDBName($type), $newAmount);
            }
            if ($type === RESOURCE_VP && $newAmount >= GLOBAL_END_OF_GAME_VP) {
                if (!Globals::isLastRound()) {
                    Globals::setLastRound(true);
                    Globals::setLastRoundNotify(true);
                }
            }
            if (!$endOfGame) {
                Stats::getResource($this, $type, $amount);
            }
        }
        return $newAmount;
    }

    public function decreaseResource(int $type, int $amount = 1): void
    {
        $name = ResourcesHelper::getResourceName($type);
        $resourceAmount = $this->{$name};
        $newAmount = $resourceAmount - $amount;
        if ($newAmount < 0) {
            throw new VisibleSystemException(
                "Something's wrong. You try to decrease resource {$name} to a negative value. You have {$resourceAmount}, amount to lose - {$amount}"
            );
        }
        $this->{$name} = $newAmount;
        $this->updateResource(ResourcesHelper::getDBName($type), $newAmount);
    }

    private function updateResource(string $name, int $amount): void
    {
        self::DB()
            ->update([$name => $amount])
            ->wherePlayer($this->id)
            ->run();
    }

    public function discardSingle(int $cardId): void
    {
        $this->discard([$cardId]);
    }

    public function discard(array $cardIds): void
    {
        Locations::discard($cardIds);
    }

    public static function discardConnection(int $cardId): void
    {
        Connections::discard($cardId);
    }

    public function drawCards($amount = 1)
    {
        Stats::incPlayer($this, STAT_TAKEN_LOCATIONS, $amount);
        return Locations::draw($this, $amount);
    }

    private function combineResources($location)
    {
        $locationsCards = Locations::getInLocation([$location, $this->id]);
        if ($location === LOCATION_BOARD) {
            $locationsCards = $locationsCards->filter(function ($locationCard) {
                /** @var Location $locationCard */
                return $locationCard instanceof Production && !$locationCard->isRuined();
            });
        }
        $combined = [];
        /** @var Production $locationCard */
        foreach ($locationsCards->toArray() as $locationCard) {
            if ($location === LOCATION_DEALS) {
                $resources = $locationCard->getDeals();
            } else if ($location === LOCATION_BOARD) {
                $resources = $locationCard->getProduct($this);
            } else {
                throw new VisibleSystemException(
                    'Trying to get resources from unknown location (' . $location . ')'
                );
            }
            $combined = array_merge($combined, $resources);
        }
        return $combined;
    }

    public function markAsPassed()
    {
        Players::markAsPassed($this->id);
    }

    public function setTieBreaker(int $value)
    {
        Players::setScoreAux($this->id, $value);
    }

    public function setFaction(int $faction, int $side)
    {
        $this->color = $this->getColorForFaction($faction);
        $this->factionSide = $side;
        self::DB()->update(['player_color' => $this->color, 'player_faction_side' => $side], $this->id);
    }

    public function jsonSerialize($currentPlayerId = null): mixed
    {
        $current = $this->id === $currentPlayerId;
        $firstPlayer = Globals::getFirstPlayerId();
        if ($firstPlayer === 0) {
            $firstPlayer = Players::getFirstFirstPlayerId();
        }
        $data = [
            'id' => $this->id,
            'no' => $this->no,
            'name' => $this->name,
            'color' => $this->color,
            'score' => $this->score,
            'faction' => Players::getFactionUI($this->getFaction()),
            'factionSide' => $this->getFactionSide(),
            'resources' => [
                'fuel' => $this->fuel,
                'gun' => $this->gun,
                'iron' => $this->iron,
                'brick' => $this->brick,
                'worker' => $this->worker,
                'arrowGrey' => $this->arrowGrey,
                'arrowRed' => $this->arrowRed,
                'arrowBlue' => $this->arrowBlue,
                'arrowUni' => $this->arrowUni,
                'ammo' => $this->ammo,
                'defence' => $this->defence,
                'devel' => $this->devel,
                'card' => $this->getHandAmount(),
            ],
            'passed' => $this->passed,
            'hand' => $current ? $this->getHand()->toArray() : [],
            'locations' => Locations::getBoardUI($this->id, $current),
            'usedFactionActions' => $this->getUsedFactionActions(),
            'dealsResources' => Locations::getDealsResources($this->id),
            'connections' => $current ? Connections::getInLocation([LOCATION_HAND, $this->id])->toArray() : [],
            'isFirst' => $firstPlayer === $this->id,
        ];
        return $data;
    }
}
