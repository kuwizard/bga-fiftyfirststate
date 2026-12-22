<?php
declare(strict_types=1);

namespace BgaTools\Harness;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\NotificationMessage;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\Table;

/**
 * Runs a game against the fake framework and a real MySQL, one simulated BGA
 * request at a time.
 *
 * A request is what one HTTP call is on BGA: every static in the game's
 * namespace is reset to its default, a new Game is built (its constructor
 * runs, as on every BGA call), the work runs in one transaction, and the
 * notifications go out only if it commits. An exception rolls everything
 * back, notifications included.
 *
 * A player action is a method of Game (autowired, checked against the state's
 * `possibleactions` unless `#[CheckAction(false)]`) or a `#[PossibleAction]`
 * of a `GameState` class.
 */
final class Harness
{
    private static ?self $current = null;

    /** @var array<string, true> namespaces whose autoloader is registered */
    private static array $autoloaded = [];

    /** @var array<string, array> set-up tables by game, players, options and seed: {@see createTable()} */
    private static array $snapshots = [];

    /** Rows per INSERT when a table is restored. */
    private const RESTORE_ROWS_PER_INSERT = 500;

    /** @var array<string, string> schema => the game whose tables it holds */
    private static array $liveTables = [];

    /** @var array<string, string> prefix => the schema this process holds the lock on: {@see claimSchema()} */
    private static array $claimedSchemas = [];

    /** More slots than any run has workers: running out means locks are leaking. */
    private const MAX_SCHEMA_SLOTS = 100;

    /** Prefix of the tables holding the copy {@see restoreSavepoint()} goes back to. */
    public const SAVEPOINT_PREFIX = 'zz_savepoint_';

    private readonly string $schema;

    /** @var list<string> databases {@see saveTable()} copied the table into, dropped with it */
    private array $savedSchemas = [];

    /** The player whose request is running: `getCurrentPlayerId()`. */
    private ?int $currentPlayerId = null;

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $pending = [];

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $notifications = [];

    /** What the game ended with, if a state returned one instead of going to 99. */
    public ?\Bga\GameFramework\GameResult\GameResult $gameResult = null;

    /**
     * Whether {@see notifications()} keeps every committed notification. A
     * long game's run to tens of MB: the bot, which never reads them, turns
     * this off, and a game then stays flat in memory.
     */
    public bool $keepNotifications = true;

    /**
     * Whether {@see createTable()} keeps the set-up table for the next one of
     * the same kind, for the rest of the process. The bot, whose every game
     * is set up once, turns it off: kept, they added ~0.4 MB a game.
     */
    public bool $cacheSetups = true;

    /**
     * What {@see userPreference()} answers over `gamepreferences.jsonc`'s
     * defaults, `[playerId => [prefId => value]]` ({@see setPreference()}).
     * The local BGA client (tools/bga-client/) fills it with its players'
     * saved ones.
     *
     * @var array<int, array<int, int>>
     */
    public array $userPreferences = [];

    /** @var list<array{player: ?int, type: string, log: string, args: array}> */
    private array $lastNotifications = [];

    /** @var list<int> */
    private array $transitions = [];

    private ?array $gameinfos = null;

    private ?array $stats = null;

    private ?array $preferences = null;

    private ?Table $game = null;

    private bool $savepointRequested = false;

    /**
     * When set, every request after table setup seeds `bga_rand()` afresh
     * from this and the table's move number, instead of going on with the
     * generator where the last request left it. A game then replays the same
     * whether its requests run in one process or each in its own, as the
     * local BGA client's do (tools/bga-client/server.php), and reads in
     * between change nothing.
     */
    public ?int $requestSeed = null;

    /** @var list<int> values {@see rand()} hands out before the generator */
    private array $randQueue = [];

    /**
     * Called after every committed request with its label (`actPlacePawn`,
     * `setupNewGame`, …), outside its transaction: a game's test trait runs
     * its own consistency check here, and a failure leaves the table as the
     * request left it, to browse.
     */
    public ?\Closure $afterRequest = null;

    /**
     * Called with what reaches the clients, before {@see $afterRequest}: a
     * committed request's label and its notifications, as `(string, list)`.
     * Apart from {@see $afterRequest}, which tests switch off for speed: a
     * check of the payloads reads no database and costs next to nothing.
     */
    public ?\Closure $afterNotifications = null;

    /** Called with every {@see loadPage()}: the player and the page, as `(int, array)`. */
    public ?\Closure $afterPageLoad = null;

    /**
     * Called inside a request's transaction, once the game is done with it
     * and before its notifications are written: `(Table, list $pending)`
     * returns the list to send. The local BGA client (tools/bga-client/)
     * adds what BGA's own framework sends with a move here: the action's
     * `lock_uuid` on each notification, and the multiactive players.
     * Keys beyond `player`, `type`, `log` and `args` go into the
     * notification as they are.
     */
    public ?\Closure $beforeFlush = null;

    /**
     * How many of the last requests' trace blocks {@see recentTrace()} keeps,
     * whatever `HARNESS_TRACE` says: a failure report can then show them.
     */
    public int $traceKept = 0;

    /** @var list<string> */
    private array $recentTrace = [];

    /** @var array<class-string, array<string, mixed>> statics set again after every reset: {@see pinStatic()} */
    private array $pinnedStatics = [];

    /**
     * @param string $gameDir the repository root
     * @param string $gameNamespace `Bga\Games\Fiftyfirststate`
     * @param string $environment what `getBgaEnvironment()` answers: 'prod' or 'studio'
     * @param string|null $schema the database the tables go in; null: the first free
     *                              slot of `HARNESS_DB_SCHEMA` or `bga_harness_fs` ({@see claimSchema()})
     */
    public function __construct(
        public readonly string $gameDir,
        public readonly string $gameNamespace,
        public readonly string $environment = 'prod',
        ?string $schema = null,
    )
    {
        self::$current = $this;
        // The last test's harness is garbage now, but a cycle (its hooks hold
        // the test, the test holds it), which PHP frees only when the cycle
        // collector happens to run. After a long game that is tens of MB: the
        // bot ran out of 128 MB with two 4-player games' worth in one worker.
        gc_collect_cycles();
        $this->schema = $schema ?? self::claimSchema(getenv('HARNESS_DB_SCHEMA') ?: 'bga_harness_fs');

        // On BGA the framework maps the game's namespace to modules/php/.
        $prefix = $gameNamespace . '\\';
        if (isset(self::$autoloaded[$prefix])) {
            return;
        }
        self::$autoloaded[$prefix] = true;
        spl_autoload_register(function (string $class) use ($prefix, $gameDir): void {
            if (str_starts_with($class, $prefix)) {
                $file = $gameDir . '/modules/php/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
            }
        });
    }

    /**
     * `{$prefix}_1`, `{$prefix}_2`, …: the first one no other process holds.
     * Every table drops and rebuilds its schema, so two processes on one
     * would break each other's games: two bot runs at once, a run beside a
     * Claude session's tests. The MySQL lock lives as long as this process's
     * connection, so a crashed worker frees its slot too.
     */
    private static function claimSchema(string $prefix): string
    {
        if (isset(self::$claimedSchemas[$prefix])) {
            return self::$claimedSchemas[$prefix];
        }
        for ($slot = 1; $slot <= self::MAX_SCHEMA_SLOTS; $slot++) {
            $schema = "{$prefix}_{$slot}";
            if (Db::value('SELECT GET_LOCK(' . Db::quote("bga-harness-schema:{$schema}") . ', 0)') === '1') {
                return self::$claimedSchemas[$prefix] = $schema;
            }
        }
        throw new \RuntimeException("No free schema among {$prefix}_1 to {$prefix}_" . self::MAX_SCHEMA_SLOTS);
    }

    public static function current(): self
    {
        return self::$current ?? throw new \LogicException('No Harness');
    }

    // ── Table life cycle ─────────────────────────────────────────────────────

    /**
     * A fresh schema with BGA's tables and the game's `dbmodel.sql`, then
     * `setupNewGame()` and the first state, in one request.
     *
     * The table it leaves is snapshotted, per game, players, options and
     * seed, for the rest of the PHP process: the next table of the same kind
     * is restored from it instead (no DDL, no setup), with the same rows,
     * auto-increment counters and setup notifications. `HARNESS_SNAPSHOTS=0`
     * builds every table from scratch; {@see $cacheSetups} off keeps none.
     *
     * @param int[] $playerIds in table order
     * @param array<int, int> $options option id => value
     */
    public function createTable(array $playerIds, array $options = [], int $seed = 1): void
    {
        $this->randQueue = [];
        $this->notifications = [];

        // BGA stores every option shown at this player count, its default
        // unless the table chose another
        //. In id order, so an `otheroption` condition sees the
        // value of the option it names.
        $all = Jsonc::gameFile($this->gameDir, 'gameoptions');
        ksort($all);
        foreach ($all as $id => $option) {
            if (self::optionShown($option, count($playerIds), $options, $all)) {
                $options[(int) $id] ??= (int) $option['default'];
            }
        }
        ksort($options);

        $key = json_encode([$this->gameDir, array_values($playerIds), $options, $seed, $this->userPreferences]);
        if (getenv('HARNESS_SNAPSHOTS') !== '0' && isset(self::$snapshots[$key])) {
            $this->restore(self::$snapshots[$key]);
        } else {
            mt_srand($seed);
            $this->buildSchema();
            $this->setUpTable($playerIds, $options);
            if ($this->cacheSetups) {
                self::$snapshots[$key] = $this->snapshot();
            }
        }

        // Seeded again, so play rolls the same whether the table was built or
        // restored.
        mt_srand($seed);
    }

    private function buildSchema(): void
    {
        Db::query("DROP DATABASE IF EXISTS `{$this->schema}`");
        Db::query("CREATE DATABASE `{$this->schema}` CHARACTER SET utf8mb4");
        Db::query("USE `{$this->schema}`");
        DbState::forgetSchema();
        Db::multiQuery(file_get_contents(__DIR__ . '/bga_tables.sql'));
        Db::multiQuery(file_get_contents($this->gameDir . '/dbmodel.sql'));
        foreach (Db::column('SHOW TABLES') as $table) {
            // gamelog is history: an undo does not take it back
            if ($table !== 'gamelog') {
                Db::query('CREATE TABLE `' . self::SAVEPOINT_PREFIX . "{$table}` LIKE `{$table}`");
            }
        }
        self::$liveTables[$this->schema] = $this->gameDir;
    }

    /** @param array<int, int> $options */
    private function setUpTable(array $playerIds, array $options): void
    {
        Db::query('INSERT INTO `global` (`global_id`, `global_value`) VALUES (3, 1)');
        foreach ($options as $id => $value) {
            Db::query('INSERT INTO `global` (`global_id`, `global_value`) VALUES (' . (int) $id . ', ' . (int) $value . ')');
        }

        $players = [];
        foreach (array_values($playerIds) as $i => $id) {
            $players[$id] = [
                'player_name' => 'Player' . ($i + 1),
                'player_canal' => md5((string) $id),
                'player_avatar' => '000000',
                'player_table_order' => $i + 1,
            ];
        }

        // The legacy setupNewGame() returns nothing: BGA then leaves state 1
        // (gameSetup) by its transition, to state 2.
        $this->request('setupNewGame', null, function (Table $game) use ($players, $options): void {
            $game->player_preferences = $this->playerPreferences(array_keys($players));
            $setup = new \ReflectionMethod($game, 'setupNewGame');
            $next = $setup->invoke($game, $players, $options);
            $game->gamestate->goTo($next ?? $game->gamestate->stateFor(1)['transitions']['']);
        });
    }

    /** @return array<string, ?int> every table of the schema, with its auto-increment counter if it has one */
    private function tablesAndCounters(): array
    {
        Db::query('SET SESSION information_schema_stats_expiry = 0');
        $tables = [];
        foreach (Db::rows(
            "SELECT `TABLE_NAME` AS `name`, `AUTO_INCREMENT` AS `counter` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = " . Db::quote(
                $this->schema
            )
        ) as $table) {
            $tables[$table['name']] = $table['counter'] === null ? null : (int) $table['counter'];
        }

        return $tables;
    }

    /** Every row and auto-increment counter of the schema, and what setup sent. */
    private function snapshot(): array
    {
        $tables = [];
        $tablesAndCounters = $this->tablesAndCounters();
        foreach (array_keys($tablesAndCounters) as $table) {
            $tables[$table] = Db::rows("SELECT * FROM `{$table}`");
        }

        return [
            'tables' => $tables,
            'counters' => array_filter($tablesAndCounters, fn(?int $counter) => $counter !== null),
            'notifications' => $this->lastNotifications,
            'transitions' => $this->transitions,
        ];
    }

    /**
     * The table as it stands, mid-game too: every row, the auto-increment
     * counters and the last request's notifications. {@see restoreTable()}
     * puts it back, as often as wanted.
     *
     * The rows are copied into a database of their own, not read into PHP:
     * a late game's undo log and gamelog run to megabytes, and the bot ran
     * out of 128 MB holding them and rebuilding them as INSERTs.
     */
    public function saveTable(): array
    {
        $copy = $this->schema . '_saved' . (count($this->savedSchemas) + 1);
        Db::query("DROP DATABASE IF EXISTS `{$copy}`");
        Db::query("CREATE DATABASE `{$copy}` CHARACTER SET utf8mb4");
        $this->savedSchemas[] = $copy;

        $tablesAndCounters = $this->tablesAndCounters();
        foreach (array_keys($tablesAndCounters) as $table) {
            Db::query("CREATE TABLE `{$copy}`.`{$table}` LIKE `{$this->schema}`.`{$table}`");
            Db::query("INSERT INTO `{$copy}`.`{$table}` SELECT * FROM `{$this->schema}`.`{$table}`");
        }

        return [
            'copiedTo' => $copy,
            'tables' => array_keys($tablesAndCounters),
            'counters' => array_filter($tablesAndCounters, fn(?int $counter) => $counter !== null),
            'notifications' => $this->lastNotifications,
            'transitions' => $this->transitions,
        ];
    }

    /**
     * Back to a {@see saveTable()}, with `bga_rand()` seeded again by `$seed`
     * and nothing queued: play from there is a game of its own. Pinned
     * statics ({@see pinStatic()}) stay as they are.
     */
    public function restoreTable(array $snapshot, int $seed): void
    {
        $this->restore($snapshot, 'restored from a saved table');
        $this->randQueue = [];
        mt_srand($seed);
    }

    private function restore(array $snapshot, string $traced = "setupNewGame: restored from this run's snapshot"): void
    {
        if ((self::$liveTables[$this->schema] ?? null) === $this->gameDir) {
            Db::query("USE `{$this->schema}`");
        } else {
            $this->buildSchema();
        }

        Db::query('SET FOREIGN_KEY_CHECKS = 0');
        Db::conn()->begin_transaction();
        // A saveTable(): the rows wait in a database of their own
        foreach (isset($snapshot['copiedTo']) ? $snapshot['tables'] : [] as $table) {
            Db::query("DELETE FROM `{$table}`");
            Db::query("INSERT INTO `{$table}` SELECT * FROM `{$snapshot['copiedTo']}`.`{$table}`");
        }
        foreach (isset($snapshot['copiedTo']) ? [] : $snapshot['tables'] as $table => $rows) {
            Db::query("DELETE FROM `{$table}`");
            if ($rows === []) {
                continue;
            }
            $columns = '`' . implode('`, `', array_keys($rows[0])) . '`';
            $values = array_map(
                fn(array $row) => '(' . implode(', ', array_map(fn(?string $v
                    ) => $v === null ? 'NULL' : Db::quote($v), $row)) . ')',
                $rows,
            );
            // A mid-game undo log runs to megabytes: kept under max_allowed_packet
            foreach (array_chunk($values, self::RESTORE_ROWS_PER_INSERT) as $chunk) {
                Db::query("INSERT INTO `{$table}` ({$columns}) VALUES " . implode(', ', $chunk));
            }
        }
        Db::conn()->commit();
        Db::query('SET FOREIGN_KEY_CHECKS = 1');
        // As left by setup, not as left by the last test: ids come out the same.
        foreach ($snapshot['counters'] as $table => $counter) {
            Db::query("ALTER TABLE `{$table}` AUTO_INCREMENT = {$counter}");
        }

        $this->notifications = $snapshot['notifications'];
        $this->lastNotifications = $snapshot['notifications'];
        $this->transitions = $snapshot['transitions'];
        if (getenv('HARNESS_TRACE') !== '0') {
            fwrite(STDERR, "\n── {$traced}\n");
        }
    }

    /**
     * By the option's display conditions, joined by `displayconditionoperand`
     * (`and` unless `or`). ASSUMPTION: a list value on `minplayers`/
     * `maxplayers` counts by its lowest/highest entry; on `otheroption`, any
     * listed value matches, and an option not decided yet counts by its default.
     *
     * @param array<int, int> $values the options decided so far
     * @param array<int|string, array> $all every option of `gameoptions`
     */
    public static function optionShown(array $option, int $playerCount, array $values = [], array $all = []): bool
    {
        $conditions = $option['displaycondition'] ?? [];
        if ($conditions === []) {
            return true;
        }
        $results = array_map(fn(array $condition) => match ($condition['type']) {
            'minplayers' => $playerCount >= min((array) $condition['value']),
            'maxplayers' => $playerCount <= max((array) $condition['value']),
            'otheroption' => in_array(
                (int) ($values[(int) $condition['id']] ?? $all[(int) $condition['id']]['default'] ?? 0),
                array_map('intval', (array) $condition['value']),
                true,
            ),
            default => throw new \LogicException("Display condition '{$condition['type']}' is not modelled"),
        }, $conditions);

        return ($option['displayconditionoperand'] ?? 'and') === 'or'
            ? in_array(true, $results, true)
            : !in_array(false, $results, true);
    }

    /**
     * Picks up the table an earlier process left in this schema, for a caller
     * that lives one HTTP request at a time (tools/bga-client/server.php):
     * the rows are all in the database, nothing else is needed.
     */
    public function attachTable(): void
    {
        Db::query("USE `{$this->schema}`");
        self::$liveTables[$this->schema] = $this->gameDir;
    }

    /**
     * Dropped by default, so no test schema outlives its run.
     * `HARNESS_KEEP_DB=1` keeps the last test's table to browse afterwards.
     */
    public function dropTable(): void
    {
        foreach ($this->savedSchemas as $copy) {
            Db::query("DROP DATABASE IF EXISTS `{$copy}`");
        }
        $this->savedSchemas = [];
        if (getenv('HARNESS_KEEP_DB') === '1') {
            return;
        }
        Db::query("DROP DATABASE IF EXISTS `{$this->schema}`");
        unset(self::$liveTables[$this->schema]);
    }

    /**
     * Lets go of this harness, so it can be freed now: after a long game it
     * holds tens of MB. ParaTest builds the next test's whole data-provider
     * suite before that test's setUp, on top of whatever is left.
     */
    public function release(): void
    {
        if (self::$current === $this) {
            self::$current = null;
        }
    }

    /**
     * A player action: what the client's `bgaPerformAction('actFoo', args)`
     * becomes on BGA. Arguments are sent as strings and converted by the
     * method's declared types, as the framework does.
     *
     * @param array<string, mixed> $args
     * @return list<array{player: ?int, type: string, log: string, args: array}> the notifications it sent
     */
    public function act(int $playerId, string $action, array $args = []): array
    {
        $this->request($action, $playerId, function (Table $game) use ($action, $args): void {
            Db::query('UPDATE `global` SET `global_value` = `global_value` + 1 WHERE `global_id` = 3');

            $state = $game->gamestate->current()
                ?? throw new \BgaSystemException('No current state');
            $object = $state['object'];
            if ($object !== null && self::isPossibleAction($object, $action)) {
                $target = $object;
            } elseif (str_starts_with($action, 'act') && method_exists($game, $action) && (new \ReflectionMethod(
                    $game, $action
                ))->isPublic()) {
                $target = $game;
            } else {
                throw new \BgaSystemException(
                    "{$action} is not an action of state {$state['name']} ({$state['id']}) nor of Game"
                );
            }
            // Autowired actions are checked as checkAction() does, unless #[CheckAction(false)].
            $check = (new \ReflectionMethod($target, $action))->getAttributes(CheckAction::class);
            if ($check === [] || $check[0]->newInstance()->enabled) {
                $game->checkAction($action);
            }

            $next = $this->invoke($target, $action, $this->requestArgs($target, $action, $args));
            if ($target !== $game) {
                $game->gamestate->applyResult($next);
            }
        });

        return $this->lastNotifications;
    }

    /**
     * Arguments as the client sends them: strings. An array becomes JSON
     * for a `#[JsonParam]` parameter, a comma list otherwise.
     *
     * @param array<string, mixed> $args
     * @return array<string, string>
     */
    private function requestArgs(object $target, string $method, array $args): array
    {
        $params = [];
        foreach ((new \ReflectionMethod($target, $method))->getParameters() as $param) {
            $params[$param->getName()] = $param;
        }
        $out = [];
        foreach ($args as $name => $v) {
            $json = isset($params[$name]) && $params[$name]->getAttributes(JsonParam::class) !== [];
            $out[$name] = match (true) {
                is_array($v) => $json ? json_encode($v, JSON_THROW_ON_ERROR) : implode(',', $v),
                is_bool($v) => $v ? 'true' : 'false',
                default => (string) $v,
            };
        }

        return $out;
    }

    /**
     * A Studio debug function (`debug_<name>`), run as Studio runs it: one request by `$playerId`, string arguments
     * converted by the method's declared types. The way to arrange a table
     * for a test: the game's own setters, not a copy of their logic.
     *
     * @param list<string> $args in the order the Studio debug box takes them
     */
    public function debug(int $playerId, string $function, array $args = []): array
    {
        $this->request($function, $playerId, function (Table $game) use ($function, $args): void {
            $params = (new \ReflectionMethod($game, $function))->getParameters();
            $named = [];
            foreach (array_values($args) as $i => $value) {
                $named[$params[$i]->getName()] = (string) $value;
            }
            $this->invoke($game, $function, $named);
        });

        return $this->lastNotifications;
    }

    /**
     * Game code run as a committed request, for set-ups no debug function
     * covers. `$fn` gets the Game.
     */
    public function arrange(callable $fn, ?int $playerId = null): void
    {
        $this->request('arrange', $playerId, $fn);
    }

    /** BGA's zombie turn: the current class state's zombie(), with no player logged in. */
    public function zombie(int $playerId): void
    {
        $this->request('zombie', null, function (Table $game) use ($playerId): void {
            $state = $game->gamestate->getCurrentMainStateClass()
                ?? throw new \LogicException('No class state to play a zombie turn in');
            $game->gamestate->runStateClassZombie($state, $playerId);
        });
    }

    /**
     * A static of the game's that keeps `$value` in every request from now
     * on, instead of going back to its default: a test seam the game reads
     * and never sets. `null` unpins it.
     *
     * @param class-string $class
     */
    public function pinStatic(string $class, string $property, mixed $value): void
    {
        if ($value === null) {
            unset($this->pinnedStatics[$class][$property]);

            return;
        }
        $this->pinnedStatics[$class][$property] = $value;
    }

    /**
     * The next `bga_rand()` calls return these, in order, before the seeded
     * generator takes over again. Each must fall in the range that call
     * asks for, or it throws: a test that scripts a die roll learns at once
     * when the game stops rolling that die.
     */
    public function queueRand(int ...$values): void
    {
        array_push($this->randQueue, ...$values);
    }

    public function rand(int $min, int $max): int
    {
        if ($this->randQueue === []) {
            return mt_rand($min, $max);
        }
        $value = array_shift($this->randQueue);
        if ($value < $min || $value > $max) {
            throw new \LogicException("Queued rand value {$value} is outside bga_rand({$min}, {$max})");
        }

        return $value;
    }

    /** @return list<int> queued values not used yet */
    public function unusedRand(): array
    {
        return $this->randQueue;
    }

    /**
     * One simulated BGA request. `$playerId` null: no player is logged in
     * (table creation).
     */
    private function request(string $label, ?int $playerId, callable $work): void
    {
        $this->resetStatics();
        $this->currentPlayerId = $playerId;
        $this->pending = [];
        $this->transitions = [];
        $this->savepointRequested = false;

        Db::conn()->begin_transaction();
        try {
            if ($this->requestSeed !== null) {
                $move = (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3');
                mt_srand(crc32("{$this->requestSeed}/{$move}/{$label}"));
            }
            $class = $this->gameNamespace . '\\Game';
            $this->game = new $class();
            $work($this->game);
            if ($this->beforeFlush !== null) {
                $this->pending = ($this->beforeFlush)($this->game, $this->pending);
            }
            $this->trace($label, $playerId, null);
            $this->flushNotifications();
            if ($this->savepointRequested) {
                $this->writeSavepoint();
            }
            Db::conn()->commit();
        } catch (\Throwable $e) {
            Db::conn()->rollback();
            $this->trace($label, $playerId, $e);
            $this->pending = [];
            throw $e;
        } finally {
            $this->currentPlayerId = null;
        }

        if ($this->afterNotifications !== null) {
            ($this->afterNotifications)($label, $this->lastNotifications);
        }
        if ($this->afterRequest !== null) {
            ($this->afterRequest)($label);
        }
    }

    // ── BGA's undo savepoint ─────────────────────────────────────────────────

    /**
     * `undoSavepoint()` only flags the request: the copy is taken when its notifications are
     * flushed, so it holds what the whole request left, state transitions made after the call
     * included (BGA's "Undo moves" documentation).
     */
    public function requestSavepoint(): void
    {
        if (empty($this->gameinfos()['db_undo_support'])) {
            throw new \LogicException('gameinfos has no db_undo_support: BGA ignores undoSavepoint()');
        }
        $this->savepointRequested = true;
    }

    private function writeSavepoint(): void
    {
        $state = $this->game?->gamestate->current();
        if (($state['type'] ?? null) === StateType::MULTIPLE_ACTIVE_PLAYER) {
            throw new \LogicException("undoSavepoint() in multiactive state {$state['name']}: BGA does not support it");
        }
        foreach ($this->savepointTables() as $table) {
            $this->syncRows($table, self::SAVEPOINT_PREFIX . $table);
        }
    }

    /**
     * Every table but `gamelog` back to the savepoint, which stays for another restore. The move
     * number (`global` row 3) goes on. ASSUMPTION: BGA's exact table list, and what it throws
     * without a savepoint or for another active player, are not documented.
     */
    public function restoreSavepoint(): void
    {
        $saved = Db::value('SELECT `global_value` FROM `' . self::SAVEPOINT_PREFIX . 'global` WHERE `global_id` = 2');
        if ($saved === null) {
            throw new \BgaVisibleSystemException('undoRestorePoint() without a savepoint');
        }
        if ((int) $saved !== $this->activePlayerId()) {
            throw new \BgaVisibleSystemException("undoRestorePoint(): the savepoint belongs to player {$saved}");
        }
        foreach ($this->savepointTables() as $table) {
            $this->syncRows(self::SAVEPOINT_PREFIX . $table, $table, $table === 'global' ? '`global_id` <> 3' : 'TRUE');
        }
        // As BGA does: every client sets its interface up again from the restored table
        $this->recordNotification(null, 'undoRestorePoint', '', [
            'bgaPlayerScores' => array_map('intval', array_column(Db::rows('SELECT `player_id`, `player_score` FROM `player`'), 'player_score', 'player_id')),
        ]);
    }

    /**
     * Makes the rows of `$to` those of `$from`, among the ones matching `$where`. Not by emptying
     * and refilling: MySQL logs nothing for a row left as it was, and most are (the game's undo
     * history alone runs to megabytes, and was written again at every savepoint).
     */
    private function syncRows(string $from, string $to, string $where = 'TRUE'): void
    {
        $columns = Db::rows("SHOW COLUMNS FROM `{$from}`");
        $keys = array_column(array_filter($columns, fn(array $c) => $c['Key'] === 'PRI'), 'Field');
        $match = implode(' AND ', array_map(fn(string $k) => "`f`.`{$k}` = `t`.`{$k}`", $keys));
        // Unqualified in WHERE would be ambiguous between the two, hence the subqueries
        Db::query("DELETE `t` FROM `{$to}` AS `t` LEFT JOIN (SELECT * FROM `{$from}` WHERE {$where}) AS `f`
            ON {$match} WHERE `f`.`{$keys[0]}` IS NULL AND " . str_replace('`global_id`', '`t`.`global_id`', $where));
        $set = implode(', ', array_map(fn(array $c) => "`{$c['Field']}` = `f`.`{$c['Field']}`", $columns));
        Db::query("INSERT INTO `{$to}` SELECT * FROM (SELECT * FROM `{$from}` WHERE {$where}) AS `f`
            ON DUPLICATE KEY UPDATE {$set}");
    }

    /** @return list<string> the tables a savepoint covers */
    private function savepointTables(): array
    {
        $copies = Db::column("SHOW TABLES LIKE '" . str_replace('_', '\\_', self::SAVEPOINT_PREFIX) . "%'");

        return array_map(fn(string $copy) => substr($copy, strlen(self::SAVEPOINT_PREFIX)), $copies);
    }

    /**
     * One block per request, on STDERR. `HARNESS_TRACE=0` turns it off; the
     * last {@see $traceKept} blocks are kept either way.
     */
    private function trace(string $label, ?int $playerId, ?\Throwable $error): void
    {
        $print = getenv('HARNESS_TRACE') !== '0';
        if (!$print && $this->traceKept === 0) {
            return;
        }
        $out = sprintf("\n── %s%s\n", $label, $playerId === null ? '' : " (player {$playerId})");
        $out .= '   states: ' . ($this->transitions === [] ? '(none)' : implode(' → ', array_map([
                $this,
                'stateName',
            ], $this->transitions))) . "\n";
        foreach ($this->pending as $n) {
            $to = $n['player'] === null ? '' : " → {$n['player']}";
            $out .= sprintf("   notif %s%s: %s\n", $n['type'], $to, mb_strimwidth(str_replace("\n", ' ', $n['log']), 0, 90, '…'));
        }
        if ($error !== null) {
            $out .= '   ROLLED BACK: ' . $error::class . ': ' . $error->getMessage() . "\n";
        }
        if ($this->traceKept > 0) {
            $this->recentTrace[] = $out;
            $this->recentTrace = array_slice($this->recentTrace, -$this->traceKept);
        }
        if ($print) {
            fwrite(STDERR, $out);
        }
    }

    private function stateName(int $id): string
    {
        $state = $this->game?->gamestate->stateFor($id);

        return $state === null ? (string) $id : "{$state['name']} ({$id})";
    }

    /**
     * Every static property declared in the game's namespace back to its
     * default: on BGA they die with the request. A typed static without a
     * default (the Game instance) is left for the constructor to set. A
     * pinned one ({@see pinStatic()}) gets its pinned value instead.
     */
    private function resetStatics(): void
    {
        $prefix = $this->gameNamespace . '\\';
        foreach (get_declared_classes() as $class) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }
            $ref = new \ReflectionClass($class);
            foreach ($ref->getProperties(\ReflectionProperty::IS_STATIC) as $prop) {
                if ($prop->getDeclaringClass()->getName() === $class && $prop->hasDefaultValue()) {
                    $prop->setValue(null, $prop->getDefaultValue());
                }
            }
        }
        foreach ($this->pinnedStatics as $class => $values) {
            foreach ($values as $property => $value) {
                (new \ReflectionProperty($class, $property))->setValue(null, $value);
            }
        }
    }

    // ── What the fake framework calls back ───────────────────────────────────

    public function currentPlayerId(): int
    {
        return $this->currentPlayerId ?? throw new \BgaSystemException('No player is logged in for this request');
    }

    public function currentPlayerIdOrNull(): ?int
    {
        return $this->currentPlayerId;
    }

    public function recordNotification(
        ?int $playerId,
        string $type,
        string|NotificationMessage $message,
        array $args
    ): void
    {
        if ($message instanceof NotificationMessage) {
            $args = $message->args + $args;
            $message = $message->message;
        }
        $this->pending[] = ['player' => $playerId, 'type' => $type, 'log' => $message, 'args' => $args];
    }

    public function recordTransition(int $stateId): void
    {
        $this->transitions[] = $stateId;
    }

    /**
     * One `gamelog` packet per recipient, as the game's undo reads them back.
     * Each notification carries a `uid`, as on Studio: undo collects them to
     * strike out the undone log lines. A private one also carries `synchro`,
     * how many public ones were sent before it: BGA's client slots it back
     * among them by that.
     */
    private function flushNotifications(): void
    {
        $moveId = (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3');
        $byRecipient = [];
        $public = 0;
        foreach ($this->pending as $n) {
            $notif = ['uid' => uniqid(), 'type' => $n['type'], 'log' => $n['log'], 'args' => $n['args']]
                + array_diff_key($n, ['player' => true, 'type' => true, 'log' => true, 'args' => true]);
            if ($n['player'] === null) {
                $public++;
            } else {
                $notif['synchro'] = $public;
            }
            $byRecipient[$n['player'] ?? 0][] = $notif;
        }
        foreach ($byRecipient as $player => $packet) {
            Db::query(
                sprintf(
                    'INSERT INTO `gamelog` (`gamelog_move_id`, `gamelog_private`, `gamelog_time`, `gamelog_player`, `gamelog_current_player`, `gamelog_notification`) VALUES (%d, %d, NOW(), %s, %s, %s)',
                    $moveId,
                    $player === 0 ? 0 : 1,
                    $player === 0 ? 'NULL' : (string) $player,
                    $this->currentPlayerId === null ? 'NULL' : (string) $this->currentPlayerId,
                    Db::quote(json_encode($packet, JSON_THROW_ON_ERROR)),
                )
            );
        }
        $this->lastNotifications = $this->pending;
        if ($this->keepNotifications) {
            array_push($this->notifications, ...$this->pending);
        }
        $this->pending = [];
    }

    public function gameinfos(): array
    {
        // The fixture games still have the legacy PHP file
        return $this->gameinfos ??= is_file("{$this->gameDir}/gameinfos.jsonc")
            ? Jsonc::gameFile($this->gameDir, 'gameinfos')
            : (static function (string $file): array {
                // Set by the file
                $gameinfos = [];
                require $file;

                return $gameinfos;
            })("{$this->gameDir}/gameinfos.inc.php");
    }

    public function statId(string $kind, string $name): int
    {
        $this->stats ??= Jsonc::gameFile($this->gameDir, 'stats');

        return (int) ($this->stats[$kind][$name]['id'] ?? throw new \BgaSystemException("Unknown {$kind} stat {$name}"));
    }

    /**
     * A player's preference: what {@see setPreference()} set, or its default in `gamepreferences`.
     * ASSUMPTION: without a `default` key, the first value.
     */
    public function userPreference(int $playerId, int $prefId): ?int
    {
        if (isset($this->userPreferences[$playerId][$prefId])) {
            return $this->userPreferences[$playerId][$prefId];
        }
        $preference = $this->preferences()[$prefId] ?? null;

        return $preference === null ? null : (int) ($preference['default'] ?? array_key_first($preference['values']));
    }

    private function preferences(): array
    {
        return $this->preferences ??= Jsonc::gameFile($this->gameDir, 'gamepreferences');
    }

    /**
     * The legacy `$this->player_preferences` that `setupNewGame()` reads.
     * ASSUMPTION: every preference of every player, `[playerId => [prefId => value]]`.
     *
     * @param int[] $playerIds
     * @return array<int, array<int, int>>
     */
    private function playerPreferences(array $playerIds): array
    {
        $all = [];
        foreach ($playerIds as $playerId) {
            foreach (array_keys($this->preferences()) as $prefId) {
                $all[$playerId][$prefId] = $this->userPreference($playerId, $prefId);
            }
        }

        return $all;
    }

    public function setPreference(int $playerId, int $prefId, int $value): void
    {
        $this->userPreferences[$playerId][$prefId] = $value;
    }

    public static function isPossibleAction(GameState $state, string $method): bool
    {
        return method_exists($state, $method)
            && (new \ReflectionMethod($state, $method))->getAttributes(PossibleAction::class) !== [];
    }

    /**
     * Calls `$method` with its parameters filled by name: `activePlayerId`
     * and `currentPlayerId` from the table, the rest from `$provided`
     * (converted to the declared type), then defaults.
     *
     * @param array<string, mixed> $provided
     */
    public function invoke(object $target, string $method, array $provided): mixed
    {
        $ref = new \ReflectionMethod($target, $method);
        $args = [];
        foreach ($ref->getParameters() as $param) {
            $name = $param->getName();
            if (array_key_exists($name, $provided)) {
                $args[] = $this->convert($param, $provided[$name]);
            } elseif ($name === 'activePlayerId') {
                $args[] = (int) $this->game->getActivePlayerId();
            } elseif ($name === 'currentPlayerId') {
                $args[] = $this->currentPlayerId();
            } elseif ($name === 'args') {
                $args[] = $provided;
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $args[] = null;
            } else {
                throw new \BgaSystemException("Missing argument {$name} for {$method}");
            }
        }

        return $ref->invokeArgs($target, $args);
    }

    /** A request argument, arriving as a string, to the parameter's declared type. */
    private function convert(\ReflectionParameter $param, mixed $value): mixed
    {
        $type = $param->getType();
        if (!$type instanceof \ReflectionNamedType || !is_string($value)) {
            return $value;
        }
        if ($value === '' && $type->allowsNull()) {
            return null;
        }

        return match ($type->getName()) {
            'int' => preg_match('/^-?\d+$/', $value) === 1
                ? (int) $value
                : throw new \BgaSystemException("{$param->getName()}: not an int: {$value}"),
            'float' => is_numeric($value)
                ? (float) $value
                : throw new \BgaSystemException("{$param->getName()}: not a number: {$value}"),
            'bool' => in_array($value, ['true', '1'], true),
            'string' => $this->checkString($param, $value),
            'array' => $this->convertArray($param, $value),
            default => $value,
        };
    }

    private function checkString(\ReflectionParameter $param, string $value): string
    {
        $attr = $param->getAttributes(StringParam::class)[0] ?? null;
        $enum = $attr?->newInstance()->enum;
        if ($enum !== null && !in_array($value, $enum, true)) {
            throw new \BgaSystemException("{$param->getName()}: {$value} is not one of " . implode(', ', $enum));
        }

        return $value;
    }

    private function convertArray(\ReflectionParameter $param, string $value): array
    {
        if ($param->getAttributes(IntArrayParam::class) !== []) {
            return $value === '' ? [] : array_map('intval', explode(',', $value));
        }
        if ($param->getAttributes(JsonParam::class) !== []) {
            return json_decode($value, true, flags: JSON_THROW_ON_ERROR);
        }
        throw new \BgaSystemException("{$param->getName()}: an array parameter needs #[IntArrayParam] or #[JsonParam]");
    }

    // ── What tests read ──────────────────────────────────────────────────────

    /** @return list<array{player: ?int, type: string, log: string, args: array}> every committed notification */
    public function notifications(): array
    {
        if (!$this->keepNotifications) {
            throw new \LogicException('notifications() with $keepNotifications off');
        }

        return $this->notifications;
    }

    /** @return list<string> the last {@see $traceKept} requests' trace blocks, oldest first */
    public function recentTrace(): array
    {
        return $this->recentTrace;
    }

    /** @return list<int> the state ids entered by the last request, in order */
    public function transitions(): array
    {
        return $this->transitions;
    }

    public function stateId(): int
    {
        return (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 1');
    }

    public function activePlayerId(): int
    {
        return (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
    }

    /**
     * What a player's browser gets on (re)loading the table: the game's
     * `getAllDatas()` for them and the current state's args, both through
     * JSON as BGA sends them, so a value JSON cannot carry fails here.
     *
     * `$around` runs the page's computation inside the same rolled-back read, to watch what it does.
     *
     * @param ?\Closure(\Closure(): array): array $around
     * @return array{gamedatas: array, args: ?array}
     */
    public function loadPage(int $playerId, ?\Closure $around = null): array
    {
        $load = function (Table $game) use ($playerId): array {
            $state = $game->gamestate->current();

            return [
                'gamedatas' => $game->getAllDatas(),
                'args' => $state === null ? null : self::argsFor(
                    $game->gamestate->argsOf($state),
                    $playerId,
                    $game->gamestate->isPlayerActive($playerId)
                ),
            ];
        };
        $page = $this->read(
            fn(Table $game) => $around === null ? $load($game) : $around(fn() => $load($game)),
            $playerId,
        );

        $page = json_decode(json_encode($page, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        if ($this->afterPageLoad !== null) {
            ($this->afterPageLoad)($playerId, $page);
        }

        return $page;
    }

    /**
     * State args as one player's client gets them: `_private` holds only
     * that player's part, by their id or, when they are active, `active`.
     */
    public static function argsFor(?array $args, int $playerId, bool $isActive): ?array
    {
        if ($args !== null && isset($args['_private'])) {
            $args['_private'] = $args['_private'][$playerId] ?? ($isActive ? $args['_private']['active'] ?? null : null);
        }

        return $args;
    }

    /**
     * Reads game state through the game's own code, inside a request of its
     * own that is rolled back afterwards: nothing it does can leak into the
     * next action.
     */
    public function read(callable $fn, ?int $playerId = null): mixed
    {
        $result = null;
        $this->resetStatics();
        $this->currentPlayerId = $playerId;
        Db::conn()->begin_transaction();
        try {
            $class = $this->gameNamespace . '\\Game';
            $this->game = new $class();
            $result = $fn($this->game);
        } finally {
            Db::conn()->rollback();
            $this->pending = [];
            $this->currentPlayerId = null;
        }

        return $result;
    }
}
