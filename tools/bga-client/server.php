<?php
/**
 * The local BGA client, as a router for PHP's built-in server:
 *
 *     PHP_CLI_SERVER_WORKERS=8 php -S 127.0.0.1:8096 tools/bga-client/server.php
 *
 * then open http://127.0.0.1:8096/. BGA's own client files come from the
 * newest capture in tools/bga-client/cache/ (capture.mjs; never committed), or
 * the release named in BGA_CLIENT_RELEASE; the game is the
 * harness's table in the `bga_harness_fs_client` schema of the test database
 * (tools/harness/start-db.sh). Nothing is fetched from BGA. See tools/README.md,
 * "The BGA client in a browser".
 *
 * A player's actions run through the harness (`Harness::act()`). Their
 * notifications reach the acting tab in the action's own reply, and every tab
 * through a server-sent event stream (`/local/events`), which holds one of
 * the server's workers per open tab: hence the workers. Calls the game does
 * not need (wakeup, chat) are answered with an empty success and logged.
 *
 * As in the PHP tests, `Validate` and `Payloads` check every request and
 * page load; a failure is logged and kept in `failures.json`.
 *
 * The browser tests run their own server, apart from
 * this one: `BGA_CLIENT_SCHEMA` is its database, `BGA_CLIENT_STATE` the
 * folder of its table.json, prefs.json, failures.json and rand.json, and
 * `BGA_CLIENT_TEST=1` opens the `/harness/*` calls they set tables up with,
 * and `BGA_CLIENT_ENV=prod` makes it a production table, as in the PHP tests
 * (the default is a Studio one, which stops a finished game short of its end).
 */
declare(strict_types=1);

use Bga\GameFramework\StateType;
use Bga\GameFramework\Table;
use Bga\GameFramework\UserException;
use BgaTools\Client\Capture;
use BgaTools\Client\Packets;
use BgaTools\Client\Prefs;
use BgaTools\Client\Shell;
use BgaTools\Client\Tableview;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Arranger;
use BgaTools\Tests\Game\Checks\Payloads;
use BgaTools\Tests\Game\Checks\Validate;
use BgaTools\Tests\Game\Checks\Watch;

$root     = dirname(__DIR__, 2);
$cacheDir = __DIR__ . '/cache';
$stateDir = getenv('BGA_CLIENT_STATE') ?: $cacheDir;
require_once __DIR__ . '/Capture.php';
require_once __DIR__ . '/Prefs.php';
$capture  = Capture::load($cacheDir, getenv('BGA_CLIENT_RELEASE') ?: null);
$game     = 'fiftyfirststate';

/** The local players' ids, as the PHP tests' (PlaysTheGame): 1 to 4 of them. */
const FIRST_PLAYER_ID = 2001;

/** Table options by variant. */
const VARIANTS = ['new' => 1012, 'base' => 1011, 'wreckage' => 1013];

/** The "Solo opponent" option of a 1-player table. */
const OPPONENTS = ['standard' => 1021, 'mutants' => 1022, 'newYork' => 1023, 'merchants' => 1024, 'appalachians' => 1025, 'random' => 1026];
$path     = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

/** A file from one of the allowed folders, with a type the browser accepts for ES modules. */
function serveFile(string $file): void
{
    if (!is_file($file)) {
        http_response_code(404);
        error_log('404 ' . $_SERVER['REQUEST_URI']);

        return;
    }
    $types = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json',
        'html' => 'text/html', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'svg' => 'image/svg+xml',
        'gif' => 'image/gif', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'mp3' => 'audio/mpeg', 'ogg' => 'audio/ogg',
    ];
    header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    readfile($file);
}

/** `$rel` under `$base`, or null when it climbs out. */
function under(string $base, string $rel): ?string
{
    $file = realpath($base . '/' . $rel);

    return $file !== false && str_starts_with($file, realpath($base) . '/') ? $file : null;
}

/**
 * The harness on the table, with the PHP tests' checks after every request
 * ({@see failed()}), and the `bga_rand()` values a test queued
 * (`/harness/queueRand`): each request is its own process, so what one
 * leaves unused is kept for the next.
 */
function harness(string $root, string $stateDir): Harness
{
    require_once $root . '/tools/harness/bootstrap.php';
    require_once __DIR__ . '/Shell.php';
    require_once __DIR__ . '/Tableview.php';
    require_once __DIR__ . '/Packets.php';
    putenv('HARNESS_TRACE=0');

    $h = new Harness($root, 'Bga\\Games\\Fiftyfirststate', getenv('BGA_CLIENT_ENV') ?: 'studio', getenv('BGA_CLIENT_SCHEMA') ?: 'bga_harness_fs_client');
    $h->keepNotifications  = false;
    $h->afterRequest       = fn(string $request) => failed($stateDir, "Validate after {$request}", Validate::failures($h));
    $h->afterNotifications = fn(string $request, array $notifications) => failed($stateDir, "Payloads after {$request}", $h->read(
        fn(Table $game) => Payloads::notificationFailures($notifications, [...array_keys($game->loadPlayersBasicInfos()), Watch::SPECTATOR]),
    ));
    $h->afterPageLoad      = fn(int $playerId, array $page) => failed($stateDir, "Payloads of player {$playerId}'s page", Payloads::pageFailures($playerId, $page));
    // Every request, the table's setup included: what BGA's framework turns the game's notifications into
    $h->beforeFlush        = fn(Table $game, array $pending) => asBgaSends($game, $pending);

    // The same game whatever runs it: each request seeded from the table's seed and move number
    $table          = is_file("{$stateDir}/table.json") ? json_decode((string) file_get_contents("{$stateDir}/table.json"), true) : null;
    $h->requestSeed = isset($table['seed']) ? (int) $table['seed'] : null;

    $randFile = "{$stateDir}/rand.json";
    $queued   = is_file($randFile) ? (json_decode((string) file_get_contents($randFile), true) ?: []) : [];
    if ($queued !== []) {
        $h->queueRand(...$queued);
        register_shutdown_function(fn() => file_put_contents($randFile, json_encode($h->unusedRand())));
    }

    return $h;
}

/** A check's failures: logged, and added to `failures.json`, which the browser tests read. */
function failed(string $stateDir, string $when, array $failures): void
{
    if ($failures === []) {
        return;
    }
    error_log("CHECK {$when}: " . json_encode($failures));
    $file = "{$stateDir}/failures.json";
    $all  = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
    $all[] = ['when' => $when, 'failures' => $failures];
    file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT));
}

function json(array $data): void
{
    header('Content-Type: application/json');
    echo json_encode($data);
}

/** @return list<int> the ids of a table of `$count` players */
function playerIds(int $count): array
{
    return range(FIRST_PLAYER_ID, FIRST_PLAYER_ID - 1 + max(1, min(4, $count)));
}

/**
 * The harness's notifications as BGA's framework sends them (its client code,
 * `ntf_gameStateChange` and friends):
 * - a state's private args never go out in the public `gameStateChange`:
 *   each player's go just before it, in a private `gameStateChangePrivateArg`
 *   whose args are that player's alone (`_private['active']` goes to the
 *   active players);
 * - a multiactive state's `gameStateChange` names its active players
 *   (`multiactive`): the client's `isPlayerActive()` reads them there;
 * - `gameStateMultipleActiveUpdate`'s args are the list of active players,
 *   and one goes out after every move of a multiactive state;
 * - 99, BGA's own end of the game, gets the `gameStateChange` every client
 *   gets, which the harness does not send.
 *
 * @param list<array{player: ?int, type: string, log: string, args: array}> $pending
 * @return list<array{player: ?int, type: string, log: string, args: array}>
 */
function asBgaSends(Table $game, array $pending): array
{
    $out = [];
    // Who is active once the request is done: the state's action has run by then
    $active      = array_values(array_map('strval', $game->gamestate->getActivePlayerList()));
    $multiactive = $game->gamestate->current()['type'] === StateType::MULTIPLE_ACTIVE_PLAYER;
    foreach ($pending as $n) {
        if ($n['type'] === 'gameStateChange' && ($n['args']['type'] ?? '') === 'multipleactiveplayer') {
            $n['args']['multiactive'] = $active;
        }
        if ($n['type'] === 'gameStateMultipleActiveUpdate' && isset($n['args']['active'])) {
            $n['args'] = array_values($n['args']['active']);
        }
        if ($n['type'] === 'gameStateChange' && isset($n['args']['args']['_private'])) {
            $private = $n['args']['args']['_private'];
            unset($n['args']['args']['_private']);
            $recipients = in_array($n['args']['type'] ?? '', ['multipleactiveplayer', 'activeplayer'], true)
                ? array_map('intval', $active)
                : [];
            foreach (array_map('intval', array_keys($game->loadPlayersBasicInfos())) as $pid) {
                $own = $private[$pid] ?? (in_array($pid, $recipients, true) ? $private['active'] ?? null : null);
                if ($own !== null) {
                    $out[] = ['player' => $pid, 'type' => 'gameStateChangePrivateArg', 'log' => '', 'args' => $own];
                }
            }
        }
        $out[] = $n;
    }
    // BGA's framework tells every client who is active after each move of a multiactive state;
    // the harness only when the active set changed
    if ($multiactive) {
        $out[] = ['player' => null, 'type' => 'gameStateMultipleActiveUpdate', 'log' => '', 'args' => $active];
    }
    if ($game->gamestate->getCurrentMainStateId() === 99
        && !in_array(99, array_map(fn(array $n) => $n['type'] === 'gameStateChange' ? (int) $n['args']['id'] : 0, $out), true)) {
        $out[] = ['player' => null, 'type' => 'gameStateChange', 'log' => '', 'args' => ['id' => 99, 'name' => 'gameEnd', 'type' => 'manager', 'args' => [], 'active_player' => '']];
    }

    return $out;
}

// ── Static files ────────────────────────────────────────────────────────────

if (preg_match('#^/bga/([^/]+)/(.+)$#', $path, $m)) {
    serveFile($m[1] === $capture->release ? (under("{$capture->dir}/theme", $m[2]) ?? '') : '');

    return;
}
if (str_starts_with($path, '/game-libs/')) {
    // importEsmLib()'s libraries, at the version the game asks for
    serveFile(under("{$capture->dir}/game-libs", substr($path, strlen('/game-libs/'))) ?? '');

    return;
}
if ($path === '/blank' || $path === '/web/scripterror' || $path === '/favicon.ico') {
    // BGA's main-site frame, its script error reports and the tab icon: nothing the game needs
    http_response_code($path === '/favicon.ico' ? 204 : 200);

    return;
}
if (str_starts_with($path, '/gamemedia/')) {
    // The game's box art on the loading screen
    // A capture borrowed from another game has none of this one's: a blank pixel, not a 404
    $file = under("{$capture->dir}/gamemedia", substr($path, strlen('/gamemedia/')));
    if ($file === null) {
        header('Content-Type: image/gif');
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');

        return;
    }
    serveFile($file);

    return;
}
if (preg_match('#^/data/avatar/.*?(\d+)\.jpg$#', $path, $m)) {
    // Every player has BGA's default avatar
    serveFile("{$capture->dir}/avatar/default_{$m[1]}.jpg");

    return;
}
if ($path === '/local/shim.js') {
    serveFile(__DIR__ . '/shim.js');

    return;
}
if (preg_match('#^/game/+(.+)$#', $path, $m)) {
    $allowed = preg_match('#^(modules/(js|css)/|img/|' . $game . '\.css$)#', $m[1]) === 1;
    serveFile($allowed ? (under($root, $m[1]) ?? '') : '');

    return;
}

// ── Pages ───────────────────────────────────────────────────────────────────

if ($path === '/' || $path === '/index.html') {
    header('Content-Type: text/html');
    echo '<!doctype html><meta charset="utf-8"><title>BGA client (local)</title><h1>Local BGA client</h1>'
        . '<form action="/new"><label>Players <select name="players"><option>1</option><option selected>2</option><option>3</option><option>4</option></select></label> '
        . '<label>Variant <select name="variant"><option value="new">New Era</option><option value="base">Base</option></select></label> '
        . '<label>Solo opponent <select name="opponent"><option value="standard">No faction</option><option value="mutants">Mutants</option><option value="newYork">New York</option><option value="merchants">Merchants</option><option value="appalachians">Appalachians</option><option value="random">Random faction</option></select></label> <button>New table</button></form>';
    if (is_file("{$stateDir}/table.json")) {
        foreach (json_decode(file_get_contents("{$stateDir}/table.json"), true)['players'] as $pid) {
            echo "<p><a href=\"/tableview?as={$pid}\">Open as {$pid}</a></p>";
        }
    }

    return;
}

/**
 * A new table of `$count` players, who keep their saved preferences. Its check failures and
 * queued rand values start empty.
 *
 * @return list<int> the players, in table order
 */
function newTable(string $root, string $stateDir, int $count, string $variant, int $seed, string $opponent = 'standard'): array
{
    @unlink("{$stateDir}/failures.json");
    @unlink("{$stateDir}/rand.json");
    $h       = harness($root, $stateDir);
    $players = playerIds($count);
    $h->cacheSetups     = false;
    $h->requestSeed     = null;
    $h->userPreferences = (new Prefs("{$stateDir}/prefs.json"))->gamePrefs($players);
    $option             = VARIANTS[$variant] ?? throw new \InvalidArgumentException("No variant {$variant}");
    $solo               = OPPONENTS[$opponent] ?? throw new \InvalidArgumentException("No opponent {$opponent}");
    $h->createTable($players, [\OPT_EXPANSION => $option] + ($count === 1 ? [\OPT_SOLO => $solo] : []), $seed);
    file_put_contents("{$stateDir}/table.json", json_encode(['players' => $players, 'seed' => $seed]));

    return $players;
}

if ($path === '/new') {
    $players = newTable($root, $stateDir, (int) ($_GET['players'] ?? 2), (string) ($_GET['variant'] ?? 'new'), random_int(1, PHP_INT_MAX), (string) ($_GET['opponent'] ?? 'standard'));
    header('Location: /tableview?as=' . $players[0]);

    return;
}

// ── Test set-ups: the browser tests' way into the harness ─

if (str_starts_with($path, '/harness/')) {
    if (getenv('BGA_CLIENT_TEST') !== '1') {
        http_response_code(404);

        return;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
    try {
        switch (substr($path, strlen('/harness/'))) {
            case 'new':
                // Preferences first: the game reads some at setup
                $prefs = new Prefs("{$stateDir}/prefs.json");
                foreach (playerIds((int) ($body['players'] ?? 2)) as $pid) {
                    foreach ($body['prefs'] ?? [] as $id => $value) {
                        $prefs->set($pid, ctype_digit((string) $id) ? (int) $id : (string) $id, (int) $value);
                    }
                }
                json(['players' => newTable($root, $stateDir, (int) ($body['players'] ?? 2), (string) ($body['variant'] ?? 'new'), (int) ($body['seed'] ?? 1), (string) ($body['opponent'] ?? 'standard'))]);
                break;
            case 'debug':
                // A Studio debug function, as the PHP tests' `$h->debug()` runs it
                $h = harness($root, $stateDir);
                $h->attachTable();
                $h->debug((int) $body['pid'], (string) $body['function'], array_map('strval', $body['args'] ?? []));
                json(['ok' => true]);
                break;
            case 'arrange':
                // The PHP tests' arrangers, `toActionPhase()` and `build()` among them
                $h = harness($root, $stateDir);
                $h->attachTable();
                json(['result' => (new Arranger($h))->call((string) $body['call'], $body['args'] ?? [])]);
                break;
            case 'queueRand':
                $file = "{$stateDir}/rand.json";
                $queued = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
                file_put_contents($file, json_encode([...$queued, ...array_map('intval', $body['values'] ?? [])]));
                json(['ok' => true]);
                break;
            case 'lastPacket':
                // What a tab of `pid` has once every packet has reached it
                $h = harness($root, $stateDir);
                $h->attachTable();
                json(['packetId' => (new Packets($capture->tableId))->lastFor((int) ($_GET['pid'] ?? 0))]);
                break;
            case 'page':
                // What a page load gets, and the state the table is in: for a test's checks
                $h = harness($root, $stateDir);
                $h->attachTable();
                $pid = (int) ($_GET['pid'] ?? 0);
                // At 99, BGA's own end of the game, there is no state to build a page's args from
                json(['stateId' => $h->stateId()] + ($h->stateId() === 99
                    ? ['gamedatas' => json_decode(json_encode($h->read(fn(Table $game) => $game->getAllDatas(), $pid)), true), 'args' => null]
                    : $h->loadPage($pid)));
                break;
            case 'failures':
                json(['failures' => is_file("{$stateDir}/failures.json") ? json_decode((string) file_get_contents("{$stateDir}/failures.json"), true) : []]);
                break;
            default:
                http_response_code(404);
        }
    } catch (\Throwable $e) {
        http_response_code(500);
        json(['error' => $e::class . ': ' . $e->getMessage()]);
    }

    return;
}

if ($path === '/tableview' || $path === '/table') {
    $h = harness($root, $stateDir);
    $h->attachTable();
    $playerId = (int) ($_GET[$path === '/table' ? 'pid' : 'as'] ?? json_decode((string) file_get_contents("{$stateDir}/table.json"), true)['players'][0]);
    // As Studio: the game frame, opened on its own, goes to the page that frames it
    if ($path === '/table' && ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document') {
        header("Location: /tableview?as={$playerId}");

        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    $shell = new Shell($h, $capture, $game, new Prefs("{$stateDir}/prefs.json"));
    echo $path === '/table' ? $shell->page($playerId) : (new Tableview($h, $shell, $game, $capture))->page($playerId);

    return;
}

// ── Actions and notifications ───────────────────────────────────────────────

/** The player a call is made as: BGA's client adds `testuser` to every call on Studio. */
function caller(): int
{
    return (int) ($_GET['testuser'] ?? $_POST['testuser'] ?? throw new \RuntimeException('No testuser in the call'));
}

if (preg_match("#^/{$game}/{$game}/((?:act|debug_)\\w+)\\.html$#", $path, $m)) {
    $h        = harness($root, $stateDir);
    $playerId = caller();
    $lock     = (string) ($_GET['lock'] ?? '');
    // What BGA's client adds to every call; the rest are the action's own
    $args     = array_diff_key($_GET + $_POST, array_flip(['lock', 'table', 'noerrortracking', 'testuser', 'dojo_preventCache']));
    $packets  = new Packets($capture->tableId);

    $h->attachTable();
    $before         = $packets->last();
    // The acting client unlocks its interface on the first notification with its lock
    $h->beforeFlush = fn(Table $game, array $pending): array => array_map(
        fn(array $n) => $lock === '' ? $n : $n + ['lock_uuid' => $lock],
        asBgaSends($game, $pending),
    );
    try {
        if (str_starts_with($m[1], 'debug_')) {
            // The Debug button sends arguments by name; the harness takes them in order
            $ordered = [];
            foreach ((new \ReflectionMethod("{$h->gameNamespace}\\Game", $m[1]))->getParameters() as $param) {
                if (!isset($args[$param->getName()])) {
                    break;
                }
                $ordered[] = $args[$param->getName()];
            }
            $h->debug($playerId, $m[1], $ordered);
        } else {
            $h->act($playerId, $m[1], $args);
        }
    } catch (\Throwable $e) {
        // As BGA answers: a UserException is the player's mistake, anything else is "Unexpected error"
        error_log("ERROR {$m[1]} by {$playerId}: " . $e::class . ': ' . $e->getMessage());
        json(['status' => 0, 'error' => $e->getMessage(), 'expected' => $e instanceof UserException ? 1 : 0, 'code' => 100]);

        return;
    }
    json(['status' => 1, 'data' => null, 'local_packets' => $packets->after($playerId, $before)]);

    return;
}

if (str_ends_with($path, '/notificationHistory.html')) {
    // On a page load: the log so far (`history` 1, written to the log only); later, packets the client missed
    $h = harness($root, $stateDir);
    $h->attachTable();
    $from = max(1, (int) ($_GET['from'] ?? 1));
    json(['status' => 1, 'data' => ['valid' => 1, 'data' => (new Packets($capture->tableId))->after(
        caller(),
        $from - 1,
        ($_GET['history'] ?? '0') === '1' ? 'history' : 'sequence',
    )]]);

    return;
}

if ($path === '/local/events') {
    // Server-sent events: every packet for `pid` after `after` (or after the
    // last one sent, when the browser reconnects), for 1 s; then the browser
    // reconnects by itself. Short, because a `php -S` worker may have accepted
    // another request before this one, which then waits for the stream to end.
    $h = harness($root, $stateDir);
    $h->attachTable();
    $playerId = (int) $_GET['pid'];
    $after    = (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? $_GET['after'] ?? 0);
    $packets  = new Packets($capture->tableId);
    // php -S buffers 4 KB of output by default: a packet would wait for the next ones
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-store');
    echo "retry: 100\n\n";
    flush();
    $until = microtime(true) + 1;
    while (microtime(true) < $until && !connection_aborted()) {
        foreach ($packets->after($playerId, $after) as $packet) {
            $after = max($after, $packet['packet_id']); // a move's private packets come first, its public one may be older
            echo "id: {$after}\ndata: " . json_encode($packet, JSON_UNESCAPED_SLASHES) . "\n\n";
        }
        echo ":\n\n"; // a closed tab shows only on a write
        flush();
        usleep(50_000);
    }

    return;
}

// ── Preferences ─────────────────────────────────────────────────────────────

if ($path === '/table/table/changePreference.html' || $path === '/table/table/changeGlobalPreference.html') {
    // Kept per player across page loads and tables, as BGA keeps a user's (tools/bga-client/Prefs.php)
    harness($root, $stateDir);
    $id    = (string) ($_GET['id'] ?? $_POST['id'] ?? '');
    $id    = ctype_digit($id) ? (int) $id : $id;
    $value = (int) ($_GET['value'] ?? $_POST['value'] ?? 0);
    (new Prefs("{$stateDir}/prefs.json"))->set(caller(), $id, $value);
    $reload = is_int($id) && Prefs::needsReload($root, $id);
    json(['status' => 1, 'data' => ['status' => $reload ? 'reload' : 'ok', 'pref_id' => $id, 'value' => $value]]);

    return;
}
if ($path === "/{$game}/{$game}/onGameUserPreferenceChanged.html") {
    // The game's own hook: nothing to do on the server
    json(['status' => 1, 'data' => null]);

    return;
}

// ── Everything else the page calls: answered empty, and logged ─────────────
if ($path === '/table/table/chatHistory.html') {
    json(['status' => 1, 'data' => ['type' => $_GET['type'] ?? 'table', 'id' => $_GET['id'] ?? '', 'status' => 'ok', 'history' => []]]);

    return;
}

error_log('STUB ' . $_SERVER['REQUEST_METHOD'] . ' ' . $_SERVER['REQUEST_URI']);
if (str_ends_with($path, '.html')) {
    json(['status' => 1, 'data' => []]);

    return;
}
http_response_code(404);
