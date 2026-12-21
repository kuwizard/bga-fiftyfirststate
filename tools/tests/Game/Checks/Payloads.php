<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use BgaTools\Harness\Db;

/**
 * What the client is sent. Nobody is sent a card that sits in the deck or in another player's hand:
 * a card is recognised by the shape the game serialises it in, its id with its sprite or type, and
 * in state args also by a bare id under one of {@see ID_ARGS}.
 */
final class Payloads
{
    /** State args that carry card ids, as a value, a list or the keys of a map. */
    private const ID_ARGS = [
        'locations' => 'location',
        'possibleHandIds' => 'location',
        'possibleDestinations' => 'location',
        'id' => 'location',
        'newLocationId' => 'location',
        'connectionsToPlay' => 'connection',
    ];

    /** A notification's JSON without `datas`, in bytes. */
    public const NOTIFICATION_LIMIT = 8 * 1024;

    /** Every notification of one request together: BGA aborts the request past it. */
    public const REQUEST_LIMIT = 128 * 1024;

    /**
     * @param list<array{player: ?int, type: string, log: string, args: array}> $notifications one request's
     * @param list<int> $viewers every player and spectators
     * @return list<string>
     */
    public static function notificationFailures(array $notifications, array $viewers): array
    {
        $failures = [];
        $total = 0;
        $hidden = self::hiddenCards();
        $reshuffles = array_keys(array_column($notifications, 'type'), 'locationsReshuffle', true);
        $lastReshuffle = $reshuffles === [] ? -1 : max($reshuffles);
        foreach ($notifications as $i => $n) {
            $json = json_encode(
                ['type' => $n['type'], 'log' => $n['log'], 'args' => array_diff_key($n['args'], ['datas' => 1])],
                JSON_THROW_ON_ERROR,
            );
            $total += strlen($json);
            if (strlen($json) > self::NOTIFICATION_LIMIT) {
                $failures[] = sprintf('notification %d (%s): %.1f KB', $i, $n['type'], strlen($json) / 1024);
            }
            $args = json_decode($json, true)['args'];
            // BGA sends each `_private` part to that player alone, `active` to the active one
            foreach ($n['type'] === 'gameStateChange' ? $args['args']['_private'] ?? [] : [] as $to => $private) {
                $viewer = $to === 'active' ? (int) $args['active_player'] : (int) $to;
                foreach (self::leaks(self::cardsNamed($private, "args._private.{$to}"), $hidden, $viewer) as $leak) {
                    $failures[] = "notification {$i} ({$n['type']}): {$leak}";
                }
                unset($args['args']['_private']);
            }
            // The Location developed over was on the board, and may have been reshuffled and drawn since
            if ($n['type'] === 'locationBuilt' && $i < $lastReshuffle) {
                unset($args['location2']);
            }
            // Everybody has seen a Lookout pick, and a discard that the same request went on to reshuffle
            $cards = ($n['type'] === 'locationPicked' && $n['args']['source'] === 'lookout')
            || ($n['type'] === 'locationDiscarded' && $i < $lastReshuffle)
                ? []
                : self::cardsNamed($args, 'args');
            foreach ($n['player'] === null ? $viewers : [$n['player']] as $viewer) {
                foreach (self::leaks($cards, $hidden, $viewer) as $leak) {
                    $failures[] = "notification {$i} ({$n['type']}): {$leak}";
                }
            }
        }
        if ($total > self::REQUEST_LIMIT) {
            $failures[] = sprintf("the request sent %.1f KB, over BGA's %d KB", $total / 1024, self::REQUEST_LIMIT / 1024);
        }

        return array_values(array_unique($failures));
    }

    /**
     * @param array{gamedatas: array, args: ?array} $page through JSON, as `Harness::loadPage()` returns it
     * @return list<string>
     */
    public static function pageFailures(int $viewer, array $page): array
    {
        $failures = [];
        foreach ($page['gamedatas']['players'] ?? [] as $id => $player) {
            foreach ((int) $id === $viewer ? [] : ['hand', 'connections'] as $key) {
                if (($player[$key] ?? []) !== []) {
                    $failures[] = "gamedatas.players.{$id}.{$key} sent to {$viewer}";
                }
            }
        }

        $args = $page['args'] ?? [];
        $cards = [
            ...self::cardsNamed($page, 'page'),
            ...self::idsInArgs($args, 'args'),
            ...self::idsInArgs($args['_private'] ?? [], 'args._private'),
        ];

        return [...$failures, ...self::leaks($cards, self::hiddenCards(), $viewer)];
    }

    /** @return list<array{kind: string, id: int, path: string}> */
    private static function idsInArgs(array $args, string $path): array
    {
        $cards = [];
        foreach (self::ID_ARGS as $key => $kind) {
            $value = $args[$key] ?? [];
            $ids = match (true) {
                is_int($value) => [$value],
                // A map of id => whether to warn about a card
                is_bool(reset($value)) => array_keys($value),
                default => array_filter($value, 'is_int'),
            };
            foreach ($ids as $id) {
                $cards[] = ['kind' => $kind, 'id' => (int) $id, 'path' => "{$path}.{$key}"];
            }
        }

        return $cards;
    }

    /**
     * @return array<string, array<int, string>> per kind of card, id => where it is, for cards not
     *                                           everybody may see
     */
    private static function hiddenCards(): array
    {
        $hidden = ['location' => [], 'connection' => []];
        foreach (array_keys($hidden) as $kind) {
            foreach (Db::rows("SELECT `{$kind}_id` AS `id`, `{$kind}_location` AS `place` FROM `{$kind}s`") as $row) {
                if (preg_match('/^(hand_\d+|keep_\d+|deck|blue_deck|red_deck)$/', $row['place']) === 1) {
                    $hidden[$kind][(int) $row['id']] = $row['place'];
                }
            }
        }

        return $hidden;
    }

    /** @return list<array{kind: string, id: int, path: string}> every card identity in the value */
    private static function cardsNamed(mixed $value, string $path): array
    {
        if (!is_array($value)) {
            return [];
        }
        $cards = [];
        foreach (['location', 'connection'] as $kind) {
            if (isset($value["{$kind}_id"], $value['type'])) {
                $cards[] = ['kind' => $kind, 'id' => (int) $value["{$kind}_id"], 'path' => $path];
            }
        }
        if (isset($value['id'], $value['sprite'])) {
            // Only Locations say which expansion they are from
            $kind = isset($value['expansion']) ? 'location' : 'connection';
            $cards[] = ['kind' => $kind, 'id' => (int) $value['id'], 'path' => $path];
        }
        foreach ($value as $key => $child) {
            array_push($cards, ...self::cardsNamed($child, "{$path}.{$key}"));
        }

        return $cards;
    }

    private static function leaks(array $cards, array $hidden, int $viewer): array
    {
        $leaks = [];
        foreach ($cards as ['kind' => $kind, 'id' => $id, 'path' => $path]) {
            $place = $hidden[$kind][$id] ?? null;
            if ($place !== null && !in_array($place, ["hand_{$viewer}", "keep_{$viewer}"], true)) {
                $leaks[] = "{$path}: {$kind} {$id}, which is in {$place}, shown to {$viewer}";
            }
        }

        return $leaks;
    }
}
