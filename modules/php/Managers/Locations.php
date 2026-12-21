<?php

namespace Bga\Games\Fiftyfirststate\Managers;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Helpers\Collection;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Helpers\Pieces;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Models\FeatureStorage;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

class Locations extends Pieces
{
    /** `is_ruined` of a Ruins made from a hand card; 1 is a Razed Location, which everybody has seen */
    public const RUINED_FROM_HAND = 2;

    protected static $table = 'locations';
    protected static $primary = 'location_id';
    protected static $prefix = 'location_';
    protected static $customFields = ['type', 'activated_times', 'is_ruined', 'is_defended', 'wrecked_icons'];
    protected static $autoreshuffle = true;
    protected static $autoreshuffleCustom = [LOCATION_DECK => LOCATION_DISCARD];
    protected static $autoreshuffleListener = [
        'obj' => 'Bga\Games\Fiftyfirststate\Managers\Locations',
        'method' => 'reshuffle',
    ];

    protected static function cast($row)
    {
        return self::getByType($row);
    }

    private static $baseCardTypes = [
        CARD_ABANDONED_SUBURBS => 'AbandonedSuburbs',
        CARD_ARCHIVE => 'Archive',
        CARD_ARENA => 'Arena',
        CARD_ASSASSIN => 'Assassin',
        CARD_ASSEMBLY_PLANT => 'AssemblyPlant',
        CARD_BIOWEAPONRY => 'Bioweaponry',
        CARD_BOILER_ROOM => 'BoilerRoom',
        CARD_BRICK_STORAGE => 'BrickStorage',
        CARD_BRICK_SUPPLIER => 'BrickSupplier',
        CARD_CAMP => 'Camp',
        CARD_CHURCH => 'Church',
        CARD_CITY_GUARDS => 'CityGuards',
        CARD_CLAY_PIT => 'ClayPit',
        CARD_CONFESSOR => 'Confessor',
        CARD_CONSTRUCTION_VEHICLES => 'ConstructionVehicles',
        CARD_CONVOY => 'Convoy',
        CARD_CORNER_SHOP => 'CornerShop',
        CARD_CROSSROADS => 'Crossroads',
        CARD_DESERTED_COLONY => 'DesertedColony',
        CARD_DOCKS => 'Docks',
        CARD_EXCAVATOR => 'Excavator',
        CARD_FACTORY => 'Factory',
        CARD_FUEL_TANK => 'FuelTank',
        CARD_GASOLINE_CULTIST => 'GasolineCultist',
        CARD_GASOLINE_DEN => 'GasolineDrinkersDen',
        CARD_GUN_SHOP => 'GunShop',
        CARD_GUNSMITH => 'Gunsmith',
        CARD_HIDEOUT => 'Hideout',
        CARD_HUGE_MACHINERY => 'HugeMachinery',
        CARD_MERC_OUTPOST => 'MercOutpost',
        CARD_METHANE_STORAGE => 'MethaneStorage',
        CARD_MOTEL => 'Motel',
        CARD_MURDERERS_PUB => 'MurderersPub',
        CARD_MUSEUM => 'Museum',
        CARD_NEGOTIATOR => 'Negotiator',
        CARD_OILMEN_FORTRESS => 'OilmenFortress',
        CARD_OIL_RIG => 'OilRig',
        CARD_OIL_TRADER => 'OilTrader',
        CARD_OLD_CINEMA => 'OldCinema',
        CARD_PARKING_LOT => 'ParkingLot',
        CARD_PUB => 'Pub',
        CARD_QUARRY => 'Quarry',
        CARD_RADIOACTIVE_FUEL => 'RadioactiveFuel',
        CARD_REFINERY => 'Refinery',
        CARD_RUBBLE => 'Rubble',
        CARD_RUBBLE_TRADER => 'RubbleTrader',
        CARD_RUINED_LIBRARY => 'RuinedLibrary',
        CARD_SCHOOL => 'School',
        CARD_SCRAP_METAL => 'ScrapMetal',
        CARD_SCRAP_TRADER => 'ScrapTrader',
        CARD_SHADOW => 'Shadow',
        CARD_SHARRASH => 'Sharrash',
        CARD_SHELTER => 'Shelter',
        CARD_SHIPWRECK => 'Shipwreck',
        CARD_SKYSCRAPER => 'Skyscraper',
        CARD_THIEVES_CARAVAN => 'ThievesCaravan',
        CARD_THIEVES_DEN => 'ThievesDen',
        CARD_UNDERGROUND_WAREHOUSE => 'UndergroundWarehouse',
        CARD_WEAPON_TRADER => 'WeaponTrader',
        CARD_WRECKED_TANK => 'WreckedTank',
    ];

    private static $eraCardTypes = [
        CARD_BLACK_MARKET_CONTACTS => 'BlackMarketContacts',
        CARD_BRICK_VILLAGE => 'BrickVillage',
        CARD_BUILDERS => 'Builders',
        CARD_BUS_STATION => 'BusStation',
        CARD_CAR_GARAGE => 'CarGarage',
        CARD_COMBAT_ZONE => 'CombatZone',
        CARD_COURTHOUSE => 'Courthouse',
        CARD_DISASSEMBLY_WORKSHOP => 'DisassemblyWorkshop',
        CARD_ESPIONAGE_CENTER => 'EspionageCenter',
        CARD_EXPEDITION_CAMP => 'ExpeditionCamp',
        CARD_FOUNDATION => 'Foundation',
        CARD_GANGERS_DIVE => 'GangersDive',
        CARD_GASOLINE_TOWER => 'GasolineTower',
        CARD_GUILDS_GARAGE => 'GuildsGarage',
        CARD_HANGAR => 'Hangar',
        CARD_HAVEN => 'Haven',
        CARD_HIDDEN_FORGE => 'HiddenForge',
        CARD_HUMAN_TRAFFICER => 'HumanTrafficer',
        CARD_HUNTERS => 'Hunters',
        CARD_LABOR_CAMP => 'LaborCamp',
        CARD_LEMMYS_STORAGE => 'LemmysStorage',
        CARD_MESMERIZERS_DWELLING => 'MesmerizersDwelling',
        CARD_NATURAL_SHELTERS => 'NaturalShelters',
        CARD_OHIO_CAVALRY => 'OhioCavalry',
        CARD_OILFIELD => 'Oilfield',
        CARD_OLD_SETTLEMENTS => 'OldSettlements',
        CARD_PETES_OFFICE => 'PetesOffice',
        CARD_PICKERS => 'Pickers',
        CARD_POST_OFFICE => 'PostOffice',
        CARD_PREACHER_OF_THE_NEW_ERA => 'PreacherOfTheNewEra',
        CARD_PRODUCTION_MANAGER => 'ProductionManager',
        CARD_RADIOACTIVE_COLONY => 'RadioactiveColony',
        CARD_REHABILITATION_CENTER => 'RehabilitationCenter',
        CARD_RICKY_THE_MERCHANT => 'RickyTheMerchant',
        CARD_RIFLE => 'Rifle',
        CARD_SECRET_OUTPOST => 'SecretOutpost',
        CARD_THE_BRONX_GANG => 'TheBronxGang',
        CARD_THE_IRON_GANG => 'TheIronGang',
        CARD_TRAINING_CAMP => 'TrainingCamp',
        CARD_TRUCK => 'Truck',
    ];

    // In the order of the card numbers, which is the order of the sprites ([H11])
    private static $wreckageCardTypes = [
        CARD_RUSTED_RIGS => 'RustedRigs',
        CARD_DEADLAND_WELLS => 'DeadlandWells',
        CARD_WRECKING_GROUNDS => 'WreckingGrounds',
        CARD_RUST_WASTELANDS => 'RustWastelands',
        CARD_DEAD_ZONE_SCOUT => 'DeadZoneScout',
        CARD_RUIN_RAIDER => 'RuinRaider',
        CARD_MAP_TRADER => 'MapTrader',
        CARD_UNDERGROUND_EXPLORERS => 'UndergroundExplorers',
        CARD_JUNK_PEDDLER => 'JunkPeddler',
        CARD_SOLID_DISTRICT => 'SolidDistrict',
        CARD_GATHERING_HUB => 'GatheringHub',
        CARD_STRIP_ZONE => 'StripZone',
        CARD_MILITARY_DISTRICT => 'MilitaryDistrict',
        CARD_OLD_GM_FACILITY => 'OldGmFacility',
        CARD_BLACK_GOLD_TERRITORY => 'BlackGoldTerritory',
        CARD_RUST_ZONE => 'RustZone',
        CARD_BLEEDING_GROUND => 'BleedingGround',
        CARD_WARLORDS_MARKET => 'WarlordsMarket',
        CARD_EXTRACTION_POINT => 'ExtractionPoint',
        CARD_JIMMYS_WELLS => 'JimmysWells',
        CARD_ROBERT_THE_FIXER => 'RobertTheFixer',
        CARD_CHEMICAL_WASTE => 'ChemicalWaste',
        CARD_EMPTY_LOT => 'EmptyLot',
        CARD_THE_CRATER => 'TheCrater',
        CARD_CONCRETE_RATS => 'ConcreteRats',
        CARD_RUBBLE_CREW => 'RubbleCrew',
        CARD_RECRUITMENT_OFFICE => 'RecruitmentOffice',
        CARD_MIKE_THE_SNITCH => 'MikeTheSnitch',
        CARD_NORTH_TRAIN => 'NorthTrain',
        CARD_CLEAN_BURN_SOLUTIONS => 'CleanBurnSolutions',
        CARD_SCORCHED_EARTH_SOLUTIONS => 'ScorchedEarthSolutions',
        CARD_INDUSTRIAL_PURGE_INC => 'IndustrialPurgeInc',
        CARD_ZONE_DECONTAMINATION => 'ZoneDecontaminationPartners',
        CARD_REASSEMBLY_YARDS => 'ReassemblyYards',
        CARD_URBAN_SALVAGE_PROTOCOL => 'UrbanSalvageProtocol',
        CARD_URBAN_ERASURE_PROGRAM => 'UrbanErasureProgram',
        CARD_RUIN_BROKERS => 'RuinBrokers',
        CARD_EXPLOSIVES_STOCK => 'ExplosivesStock',
        CARD_MARGOT_THE_EVICTOR => 'MargotTheEvictor',
        CARD_BURN_PLATOON => 'BurnPlatoon',
        CARD_NUKE_MESSIAH => 'NukeMessiah',
        CARD_TANKBUSTERS => 'Tankbusters',
        CARD_KILL_TEAM => 'KillTeam',
        CARD_RICK_THE_MADMAN_DUDE => 'RickTheMadmanDude',
        CARD_URBAN_BREACHER => 'UrbanBreacher',
        CARD_EMPTY_DISTRICT => 'EmptyDistrict',
        CARD_CULT_OF_MADNESS => 'CultOfMadness',
        CARD_PILE => 'Pile',
        CARD_PROSPERITY_PLANNER => 'ProsperityPlanner',
        CARD_DEMOLISION_HUB => 'DemolisionHubLocation',
    ];

    public static function setupNewGame()
    {
        $expansion = GameOptions::getExpansion();
        $baseCards = self::getCards(BASE_GAME, $expansion);
        $expansionCards = $expansion === BASE_GAME ? [] : self::getCards($expansion);
        $allCards = array_merge($baseCards, $expansionCards);
        shuffle($allCards);
        $statedCards = [];
        for ($i = count($allCards); $i > 0; $i--) {
            $statedCards[] = array_merge(
                array_shift($allCards),
                ['state' => $i, 'activated_times' => 0, 'is_ruined' => 0, 'is_defended' => 0, 'wrecked_icons' => 0]
            );
        }
        self::create($statedCards, LOCATION_DECK);
    }

    private static function getCards(int $expansionOrBase, ?int $alsoGetFromExpansion = null): array
    {
        $cards = [];
        foreach (self::getLocationsBlock($expansionOrBase) as $class) {
            $name = self::getFolder($expansionOrBase) . $class;
            /** @var Location $card */
            $card = new $name();

            for ($i = 0; $i < $card->getCopies(); $i++) {
                $cards[] = [
                    'type' => $card->getType(),
                ];
            }
            if (!is_null($alsoGetFromExpansion) && $alsoGetFromExpansion !== BASE_GAME) {
                for ($i = 0; $i < ($card->getExpansionCopies()[$alsoGetFromExpansion] ?? 0); $i++) {
                    $cards[] = [
                        'type' => $card->getType(),
                    ];
                }
            }
        }
        return $cards;
    }

    private static function getByType(array $params): Location
    {
        $type = $params['type'];
        $expansion = self::getExpansion($type);
        $name = self::getFolder($expansion) . self::getLocationsBlock($expansion)[$type];
        return new $name($params);
    }

    private static function getFolder(int $expansion): string
    {
        return 'Bga\Games\Fiftyfirststate\Data\Locations\\' . [
                BASE_GAME => '',
                NEW_ERA => 'NewEra\\',
                WRECKAGE => 'Wreckage\\',
            ][$expansion];
    }

    public static function getAll()
    {
        return self::DB()->get();
    }

    public static function get(?int $id = null, bool $raiseExceptionIfNotEnough = true): Location
    {
        return self::DB()
            ->where($id)
            ->getSingle();
    }

    public static function getBoard(int $pId): Collection
    {
        return self::getInLocation([LOCATION_BOARD, $pId]);
    }

    public static function getBoardUI(int $pId, bool $isOwner = false)
    {
        $all = self::getBoard($pId);
        $board = $all->filter(fn(Location $location) => !$location->isHiddenRuin());
        $production = $board->filter(function ($location) {
            return $location instanceof Production;
        })->toArray();
        $feature = $board->filter(function ($location) {
            return $location instanceof Feature;
        })->toArray();
        $actions = $board->filter(function ($location) {
            return $location instanceof Action;
        })->toArray();
        // Their own row would tell what they are: hidden Ruins all lie among the Features
        foreach ($all->filter(fn(Location $location) => $location->isHiddenRuin())->toArray() as $location) {
            $feature[] = $isOwner ? $location->getFullData() : $location;
        }
        return [FACTION_ROW_PRODUCTION => $production, FACTION_ROW_FEATURE => $feature, FACTION_ROW_ACTIONS => $actions];
    }

    public static function getHand(int $id): Collection
    {
        return self::getInLocation([LOCATION_HAND, $id])->sort(fn($a, $b) => strcmp($a->getDistance(), $b->getDistance()));
    }

    public static function getSprite(string $type): int
    {
        $expansion = self::getExpansion($type);
        return array_search($type, array_keys(self::getLocationsBlock($expansion)));
    }

    private static function getLocationsBlock(int $expansion): array
    {
        return [
            BASE_GAME => self::$baseCardTypes,
            NEW_ERA => self::$eraCardTypes,
            WRECKAGE => self::$wreckageCardTypes,
        ][$expansion];
    }

    public static function getExpansion(string $type): int
    {
        foreach ([BASE_GAME, NEW_ERA, WRECKAGE] as $expansion) {
            if (array_key_exists($type, self::getLocationsBlock($expansion))) {
                return $expansion;
            }
        }
        throw new VisibleSystemException("getSprite: Unknown location type $type");
    }

    public static function getDealsResources(int $pId): array
    {
        $resources = [];
        $locationsInDeals = self::getInLocation([LOCATION_DEALS, $pId]);
        /** @var Location $location */
        foreach ($locationsInDeals as $location) {
            foreach (array_count_values($location->getDeals()) as $resource => $amount) {
                $resourceName = ResourcesHelper::getResourceName($resource);
                $resources[$resourceName] = isset($resources[$resourceName]) ? $resources[$resourceName] + $amount : $amount;
            }
        }
        return $resources;
    }

    public static function draw(Player $player, int $amount = 1): Collection
    {
        $pId = $player->getId();
        return self::pickForLocation($amount, LOCATION_DECK, [LOCATION_HAND, $pId]);
    }

    /** Studio only: also on a table whose deck has no Wreckage, where the cards are made */
    public static function putWreckageInHand(int $pId, int $from, int $count): void
    {
        foreach (array_slice(array_keys(self::$wreckageCardTypes), max($from, 1) - 1, max($count, 0)) as $type) {
            $card = self::DB()->where('type', $type)->get()->first();
            if ($card === null) {
                self::create(
                    [['type' => $type, 'activated_times' => 0, 'is_ruined' => 0, 'is_defended' => 0, 'wrecked_icons' => 0]],
                    [LOCATION_HAND, $pId]
                );
            } else {
                self::insertOnTop($card->getId(), [LOCATION_HAND, $pId]);
            }
        }
    }

    public static function discard(array $cardIds): void
    {
        foreach ($cardIds as $cardId) {
            self::insertOnTop($cardId, LOCATION_DISCARD);
            self::removeDefence($cardId);
            // WR p.2: a replaced Location returns its Wreckage tokens to the supply
            self::setWreckedIcons($cardId, 0);
        }
    }

    public static function resetActivatedTimes(array $ids): void
    {
        self::DB()
            ->update(['activated_times' => 0])
            ->whereIn('location_id', $ids)
            ->run();
    }

    public static function increaseActivatedTimes(int $id, int $newAmount)
    {
        self::updateWhereLocationId(['activated_times' => $newAmount], $id);
    }

    public static function ruin(Location $location): void
    {
        if ($location instanceof FeatureStorage && $location->getResourcesAmount() > 0) {
            $owner = Players::getOwner($location->getId());
            $resourcesChanged = ResourcesHelper::increaseResourcesAfterAction($owner, $location->getResources());
            Resources::deleteAll($location->getId());
            Notifications::resourcesChanged($owner, $owner->getResourcesWithNames($resourcesChanged));
        }
        // WR p.2: Razing returns the Wreckage tokens to the supply
        self::updateWhereLocationId(['is_ruined' => 1, 'wrecked_icons' => 0], $location->getId());
    }

    /**
     * WR p.3: a hand card put face down into the State. It gets an id nobody has seen: a Lookout pick
     * or an earlier discard has shown everybody the old one with the card's name.
     * @return int the new id
     */
    public static function ruinFromHand(int $locationId, int $pId): int
    {
        self::move($locationId, [LOCATION_BOARD, $pId]);
        $ruinsId = self::DB()->max('location_id') + 1;
        self::updateWhereLocationId(['location_id' => $ruinsId, 'is_ruined' => self::RUINED_FROM_HAND], $locationId);

        return $ruinsId;
    }

    public static function unruin(Location $location): void
    {
        self::updateWhereLocationId(['is_ruined' => 0], $location->getId());
    }

    public static function setWreckedIcons(int $locationId, int $mask): void
    {
        self::updateWhereLocationId(['wrecked_icons' => $mask], $locationId);
    }

    public static function addDefence(int $locationId): void
    {
        self::updateWhereLocationId(['is_defended' => 1], $locationId);
    }

    public static function removeDefence(int $locationId): void
    {
        self::updateWhereLocationId(['is_defended' => 0], $locationId);
    }

    public static function resetAllDefended()
    {
        self::DB()
            ->update(['is_defended' => 0])
            ->run();
    }

    public static function discardByDeal(int $resource, int $playerId)
    {
        $locationsInDeals = self::getInLocation([LOCATION_DEALS, $playerId]);
        $firstWithDeal = $locationsInDeals->filter(function ($location) use ($resource) {
            /** @var Location $location */
            return $location->getDeals()[0] === $resource;
        })->first();
        /** @var Location $firstWithDeal */
        self::discard([$firstWithDeal->getId()]);
        return $firstWithDeal;
    }

    public static function reshuffle()
    {
        // An empty discard pile leaves the deck as empty as it was
        if (self::countInLocation(LOCATION_DECK) > 0) {
            Notifications::locationsReshuffle();
        }
    }

    private static function updateWhereLocationId(array $update, int $locationId)
    {
        self::DB()
            ->update($update)
            ->where('location_id', $locationId)
            ->run();
    }
}
