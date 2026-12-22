<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\FeatureStorage;
use Bga\Games\Fiftyfirststate\Models\Production;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;

/** What must hold of the table after any committed request. Reads only. */
final class Validate
{
    private const ROOT = __DIR__ . '/../../../..';

    private const CONNECTION_DECKS = [
        LOCATION_CONNECTIONS_BLUE_DECK,
        LOCATION_CONNECTIONS_RED_DECK,
        LOCATION_CONNECTIONS_BLUE_FLIPPED,
        LOCATION_CONNECTIONS_RED_FLIPPED,
        LOCATION_CONNECTIONS_BLUE_DISCARD,
        LOCATION_CONNECTIONS_RED_DISCARD,
    ];

    private const PLAYER_GOODS = [
        'fuel', 'gun', 'iron', 'brick', 'worker', 'arrow_grey', 'arrow_red', 'arrow_blue', 'arrow_uni',
        'ammo', 'defence', 'devel',
    ];

    /** @return list<string> */
    public static function failures(Harness $h): array
    {
        return $h->read(function (): array {
            $players = [];
            foreach (Db::rows('SELECT * FROM `player`') as $row) {
                $players[(int) $row['player_id']] = $row;
            }
            $locations = Db::rows('SELECT * FROM `locations`');

            return [
                ...self::cards($players, $locations),
                ...self::factions($players),
                ...self::goodsAndScore($players),
                ...self::cardState($locations),
                ...self::flow($players),
            ];
        });
    }

    /** Copies declared by the card classes themselves, not through the manager's maps. */
    public static function locationDeckSize(int $option): int
    {
        $count = function (string $folder, string $namespace, \Closure $copies): int {
            $total = 0;
            foreach (glob(self::ROOT . "/modules/php/Data/Locations{$folder}/*.php") as $file) {
                $class = 'Bga\\Games\\Fiftyfirststate\\Data\\Locations\\' . $namespace . basename($file, '.php');
                $total += $copies(new $class());
            }

            return $total;
        };

        $base = $count('', '', fn($card) => $card->getCopies() + ($card->getExpansionCopies()[$option] ?? 0));
        [$folder, $namespace] = match ($option) {
            BASE_GAME => [null, null],
            NEW_ERA => ['/NewEra', 'NewEra\\'],
            WRECKAGE => ['/Wreckage', 'Wreckage\\'],
        };

        return $folder === null ? $base : $base + $count($folder, $namespace, fn($card) => $card->getCopies());
    }

    private static function connectionDeckSize(): int
    {
        $total = 0;
        foreach (glob(self::ROOT . '/modules/php/Data/Connections/*.php') as $file) {
            $class = 'Bga\\Games\\Fiftyfirststate\\Data\\Connections\\' . basename($file, '.php');
            $total += (new $class())->getCopies();
        }

        return $total;
    }

    private static function cards(array $players, array $locations): array
    {
        $failures = [];
        $expected = self::locationDeckSize(GameOptions::getExpansion());
        if (count($locations) !== $expected) {
            $failures[] = sprintf('%d Locations, the deck has %d', count($locations), $expected);
        }
        $connections = Db::rows('SELECT * FROM `connections`');
        $expected = self::connectionDeckSize();
        if (count($connections) !== $expected) {
            $failures[] = sprintf('%d Connections, the decks have %d', count($connections), $expected);
        }

        $held = [LOCATION_HAND, LOCATION_BOARD, LOCATION_DEALS, LOCATION_KEEP];
        $known = [LOCATION_DECK, LOCATION_DISCARD, LOCATION_LOOKOUT];
        $inHand = array_fill_keys(array_keys($players), 0);
        foreach (array_keys($players) as $pId) {
            foreach ($held as $place) {
                $known[] = "{$place}_{$pId}";
            }
        }
        if (count($players) === 1) {
            // No hand, Deals or Goods: only its State and the cards it reveals
            $virtualBoard = LOCATION_BOARD . '_' . VIRTUAL_PLAYER_ID;
            array_push($known, $virtualBoard, LOCATION_VP_ATTACK, LOCATION_VP_MERCHANT, LOCATION_VP_DEVELOPMENT);
            foreach ($locations as $row) {
                // RB p.13: its Razed Locations are discarded
                if ($row['location_location'] === $virtualBoard && (int) $row['is_ruined'] !== 0) {
                    $failures[] = "Location {$row['location_id']} is a Ruins of the Virtual Player";
                }
            }
        }
        foreach ($locations as $row) {
            if (!in_array($row['location_location'], $known, true)) {
                $failures[] = "Location {$row['location_id']} is in unknown '{$row['location_location']}'";
            }
        }
        $connectionPlaces = self::CONNECTION_DECKS;
        foreach (array_keys($players) as $pId) {
            $connectionPlaces[] = LOCATION_HAND . "_{$pId}";
        }
        foreach ($connections as $row) {
            if (!in_array($row['connection_location'], $connectionPlaces, true)) {
                $failures[] = "Connection {$row['connection_id']} is in unknown '{$row['connection_location']}'";
            }
        }

        foreach (array_keys($players) as $pId) {
            $hand = LOCATION_HAND . "_{$pId}";
            $inHand[$pId] = count(array_keys(array_column($locations, 'location_location'), $hand, true))
                + count(array_keys(array_column($connections, 'connection_location'), $hand, true));
            $reported = Players::get($pId)->getHandAmount();
            if ($reported !== $inHand[$pId]) {
                $failures[] = "Player {$pId} holds {$inHand[$pId]} cards, getHandAmount() says {$reported}";
            }
        }

        return $failures;
    }

    /** Boards are handed out after the factions are chosen, before the first round. */
    private static function factions(array $players): array
    {
        $failures = [];
        $started = Globals::getFirstPlayerId() !== 0;
        $rows = Db::rows('SELECT * FROM `factions`');
        $taken = [];
        foreach (array_keys($players) as $pId) {
            $player = Players::get($pId);
            $faction = $player->getFaction();
            $taken[] = $faction;
            $numbers = [];
            foreach ($rows as $row) {
                if ((int) $row['faction'] === $faction) {
                    $numbers[] = (int) $row['action_number'];
                }
            }
            sort($numbers);
            $all = array_keys($player->getFactionActions());
            if ($numbers !== $all && ($started || $numbers !== [])) {
                $failures[] = "Player {$pId}'s faction {$faction} has action rows [" . implode(',', $numbers) . ']';
            }
        }
        if (count(array_unique($taken)) !== count($taken)) {
            $failures[] = 'Two players share a faction';
        }
        if ($started && count($rows) !== array_sum(array_map(
                fn(int $pId) => count(Players::get($pId)->getFactionActions()),
                array_keys($players),
            ))) {
            $failures[] = count($rows) . ' faction action rows, some belong to no player';
        }

        return $failures;
    }

    private static function goodsAndScore(array $players): array
    {
        $failures = [];
        foreach ($players as $pId => $row) {
            foreach (self::PLAYER_GOODS as $goods) {
                if ((int) $row["player_{$goods}"] < 0) {
                    $failures[] = "Player {$pId} has {$row["player_{$goods}"]} {$goods}";
                }
            }
            if ((int) $row['player_score'] < 0) {
                $failures[] = "Player {$pId} has a score of {$row['player_score']}";
            }
        }
        if (count($players) === 1 && Globals::getVpScore() < 0) {
            $failures[] = 'The Virtual Player has a score of ' . Globals::getVpScore();
        }

        return $failures;
    }

    /** Stored Goods, shields, Ruins, Wreckage and activations. */
    private static function cardState(array $locations): array
    {
        $failures = [];
        $cards = Locations::getAll()->toAssoc();
        $byId = [];
        foreach ($locations as $row) {
            $id = (int) $row['location_id'];
            $byId[$id] = $row;
            // `activatorId` is a Location below it and a faction from it on
            if ($id >= FACTION_NEW_YORK) {
                $failures[] = "Location {$id} has the id of a faction";
            }
            $onBoard = str_starts_with($row['location_location'], LOCATION_BOARD . '_');
            foreach (['is_defended', 'is_ruined'] as $flag) {
                $allowed = $flag === 'is_ruined' ? [0, 1, Locations::RUINED_FROM_HAND] : [0, 1];
                if (!in_array((int) $row[$flag], $allowed, true)) {
                    $failures[] = "Location {$id}: {$flag} = {$row[$flag]}";
                }
                if ((int) $row[$flag] !== 0 && !$onBoard) {
                    $failures[] = "Location {$id}: {$flag} in '{$row['location_location']}'";
                }
            }
            if ((int) $row['is_defended'] === 1 && (int) $row['is_ruined'] !== 0) {
                $failures[] = "Location {$id} is a defended Ruin";
            }
            $wrecked = (int) $row['wrecked_icons'];
            if ($wrecked !== 0) {
                if (!$onBoard || (int) $row['is_ruined'] !== 0) {
                    $failures[] = "Location {$id}: Wreckage on a card that is not face up in a State";
                }
                $allowed = 0;
                foreach ($cards[$id]->getPrintedIcons() as $position => $icon) {
                    $allowed |= $icon === ICON_VOID ? 0 : 1 << $position;
                }
                if (($wrecked & ~$allowed) !== 0) {
                    $failures[] = "Location {$id} ({$row['type']}): wrecked_icons = {$wrecked}, no such Type icon";
                }
            }
            $max = match (true) {
                $cards[$id] instanceof Action => (new \ReflectionProperty(Action::class, 'activationsMax'))
                    ->getValue($cards[$id]),
                $cards[$id] instanceof Production => 1,
                default => 0,
            };
            $times = (int) $row['activated_times'];
            if ($times < 0 || $times > $max) {
                $failures[] = "Location {$id} ({$row['type']}) activated {$times} times, at most {$max}";
            }
        }

        foreach (Db::rows('SELECT * FROM `resources`') as $resource) {
            $id = (int) $resource['location_id'];
            $row = $byId[$id] ?? null;
            if ($row === null
                || !str_starts_with($row['location_location'], LOCATION_BOARD . '_')
                || (int) $row['is_ruined'] !== 0
                || !$cards[$id] instanceof FeatureStorage) {
                $failures[] = "Goods {$resource['type']} stored on Location {$id}, which cannot hold them";
            }
        }

        return $failures;
    }

    private static function flow(array $players): array
    {
        $failures = [];
        $stack = Globals::getStack();
        $states = self::stateIds();
        $suspended = 0;
        foreach ($stack as $atom) {
            if (!in_array($atom['state'] ?? null, $states, true)) {
                $failures[] = 'Stack atom with no state: ' . json_encode($atom);
            }
            if (($atom['suspended'] ?? false) && $atom['state'] === ST_PHASE_THREE_ACTION) {
                $suspended++;
            }
        }
        if ($suspended > 1) {
            $failures[] = "{$suspended} suspended Action phases on the Stack";
        }
        $ctx = Globals::getStackCtx();
        $type = Game::get()->gamestate->state()['type'];
        if ($stack !== [] && $type !== 'game'
            && !in_array($ctx['uid'] ?? null, array_column($stack, 'uid'), true)) {
            $failures[] = 'stackCtx is not on the Stack: ' . json_encode($ctx);
        }

        // Production still ahead: the Action phase has not begun, so nobody can have passed
        if (in_array(ST_PHASE_TWO_PRODUCTION, array_column($stack, 'state'), true)) {
            foreach ($players as $pId => $row) {
                if ((int) $row['player_passed'] === 1) {
                    $failures[] = "Player {$pId} has passed before the Action phase";
                }
            }
            if (count($players) === 1 && Globals::isVpPassed()) {
                $failures[] = 'The Virtual Player has passed before the Action phase';
            }
        }
        $scores = [...array_column($players, 'player_score'), ...(count($players) === 1 ? [Globals::getVpScore()] : [])];
        if (Globals::isLastRound() && max($scores) < GLOBAL_END_OF_GAME_VP) {
            $failures[] = 'Last round with nobody at ' . GLOBAL_END_OF_GAME_VP . ' VP';
        }

        return $failures;
    }

    /** @return list<int> */
    private static function stateIds(): array
    {
        return [...array_keys(StateList::all()), ST_END_GAME];
    }
}
