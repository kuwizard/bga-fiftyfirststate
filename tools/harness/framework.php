<?php
/**
 * A fake of the BGA framework classes the game uses, with the class and method names of
 * `_ide_helper.php`. Loaded by the harness bootstrap only, never deployed.
 *
 * A game's states are `GameState` classes in `States/`. The machine also takes BGA's legacy
 * arrays in `states.inc.php` (`args`/`action`/`act*` as methods of Game), beside them or alone.
 *
 * Only what the game calls exists: a missing method fails with "undefined method", which is the
 * signal to add it here. Behaviour follows BGA where it is known; each guess is marked `ASSUMPTION`.
 */
declare(strict_types=1);

/* BGA's legacy exceptions first: the framework's own extend them. */

namespace {
    const FEX_NOCODE = 100;

    class feException extends Exception
    {
        public function __construct(
            $message = '',
            $expected = false,
            $visibility = true,
            $code = FEX_NOCODE,
            $publicMsg = '',
            public ?array $args = null,
        ) {
            parent::__construct((string) $message, (int) $code);
        }
    }

    class BgaSystemException extends feException
    {
        public function __construct($message = '', $code = FEX_NOCODE, ?array $args = null)
        {
            parent::__construct($message, false, true, $code, '', $args);
        }
    }

    class BgaVisibleSystemException extends BgaSystemException {}

    class BgaUserException extends BgaVisibleSystemException {}
}

namespace Bga\GameFramework\Actions {
    #[\Attribute]
    class CheckAction
    {
        public function __construct(public bool $enabled = true) {}
    }
}

namespace Bga\GameFramework\Actions\Types {
    #[\Attribute]
    class IntArrayParam
    {
        public function __construct(?string $name = null, public ?int $min = null, public ?int $max = null) {}
    }

    #[\Attribute]
    class StringParam
    {
        public function __construct(?string $name = null, public ?array $enum = null) {}
    }

    #[\Attribute]
    class JsonParam
    {
        public function __construct(?string $name = null) {}
    }
}

namespace Bga\GameFramework\States {

    use Bga\GameFramework\StateType;
    use Bga\GameFramework\Table;

    #[\Attribute]
    class PossibleAction {}

    abstract class GameState
    {
        public \Bga\GameFramework\Bga $bga;
        public ?\Bga\GameFramework\GamestateMachine $gamestate = null;

        public function __construct(
            Table $game,
            public int $id,
            public StateType $type,
            public ?string $name = null,
            public string $description = '',
            public string $descriptionMyTurn = '',
            public array $transitions = [],
            public bool $updateGameProgression = false,
        ) {
            $this->bga = $game->bga;
            $this->gamestate = $game->gamestate;
        }
    }
}

namespace Bga\GameFramework\GameResult {
    /** Only what a state of the game returns; {@see \Bga\GameFramework\GamestateMachine::applyResult()} ends the game with it. */
    class GameResult
    {
        private function __construct(public readonly int $score, public readonly bool $win) {}

        public static function solo(mixed $player = null, int $score = 0, bool $win = true): self
        {
            return new self($score, $win);
        }
    }
}

namespace Bga\GameFramework {

    use BgaTools\Harness\Db;
    use BgaTools\Harness\Harness;

    enum StateType: string
    {
        case ACTIVE_PLAYER = 'activeplayer';
        case MULTIPLE_ACTIVE_PLAYER = 'multipleactiveplayer';
        case GAME = 'game';
        case MANAGER = 'manager';
    }

    class NotificationMessage
    {
        public function __construct(public string $message = '', public array $args = []) {}
    }

    /** BGA's exceptions keep only the class; the message is kept here to read failures. */
    class UserException extends \BgaUserException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    class SystemException extends \BgaSystemException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    class VisibleSystemException extends \BgaVisibleSystemException
    {
        public function __construct(string|NotificationMessage $message)
        {
            parent::__construct(is_string($message) ? $message : $message->message);
        }
    }

    /** Records instead of sending; {@see Harness} flushes them when the action commits. */
    class Notify
    {
        public function all(string $notifName, string|NotificationMessage $message = '', array $args = []): void
        {
            Harness::current()->recordNotification(null, $notifName, $message, $args);
        }

        public function player(int $playerIdOrNo, string $notifName, string|NotificationMessage $message = '', array $args = []): void
        {
            Harness::current()->recordNotification($playerIdOrNo, $notifName, $message, $args);
        }
    }

    /** Stats rows keyed by the ids in `stats.jsonc`; an unknown name throws, as on BGA. */
    class TableStats
    {
        public function init(string|array $nameOrNames, int|float|bool $value): void
        {
            foreach ((array) $nameOrNames as $name) {
                $type = Harness::current()->statId('table', $name);
                Db::query("INSERT INTO `stats` (`stats_type`, `stats_player_id`, `stats_value`) VALUES ({$type}, NULL, " . (float) $value . ')');
            }
        }

        public function set(string $name, int|float|bool $value): void
        {
            $type = Harness::current()->statId('table', $name);
            Db::query("UPDATE `stats` SET `stats_value` = " . (float) $value . " WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }

        public function inc(string $name, int|float $delta): void
        {
            $type = Harness::current()->statId('table', $name);
            Db::query("UPDATE `stats` SET `stats_value` = `stats_value` + {$delta} WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }

        public function get(string $name): float
        {
            $type = Harness::current()->statId('table', $name);

            return (float) Db::value("SELECT `stats_value` FROM `stats` WHERE `stats_type` = {$type} AND `stats_player_id` IS NULL");
        }
    }

    /** `$updateTableStat` also writes the table stat of the same name. */
    class PlayerStats
    {
        public function __construct(private TableStats $tableStats) {}

        public function init(string|array $nameOrNames, int|float|bool $value, bool $updateTableStat = false): void
        {
            foreach ((array) $nameOrNames as $name) {
                $type = Harness::current()->statId('player', $name);
                foreach (Db::column('SELECT `player_id` FROM `player`') as $playerId) {
                    Db::query("INSERT INTO `stats` (`stats_type`, `stats_player_id`, `stats_value`) VALUES ({$type}, {$playerId}, " . (float) $value . ')');
                }
                if ($updateTableStat) {
                    $this->tableStats->init($name, $value);
                }
            }
        }

        public function set(string $name, int|float|bool $value, int $playerId): void
        {
            $type = Harness::current()->statId('player', $name);
            Db::query("UPDATE `stats` SET `stats_value` = " . (float) $value . " WHERE `stats_type` = {$type} AND `stats_player_id` = {$playerId}");
        }

        public function inc(string $name, int|float $delta, int $playerId, bool $updateTableStat = false): void
        {
            $type = Harness::current()->statId('player', $name);
            Db::query("UPDATE `stats` SET `stats_value` = `stats_value` + {$delta} WHERE `stats_type` = {$type} AND `stats_player_id` = {$playerId}");
            if ($updateTableStat) {
                $this->tableStats->inc($name, $delta);
            }
        }

        public function get(string $name, int $playerId): float
        {
            $type = Harness::current()->statId('player', $name);

            return (float) Db::value("SELECT `stats_value` FROM `stats` WHERE `stats_type` = {$type} AND `stats_player_id` = {$playerId}");
        }
    }

    /** BGA's score counters, kept in their `player` columns. A `$message` is not modelled. */
    class PlayerCounter
    {
        public function __construct(private string $column) {}

        public function initDb(array $playerIds, int $initialValue = 0): void
        {
            foreach ($playerIds as $playerId) {
                $this->set((int) $playerId, $initialValue, null);
            }
        }

        public function get(int $playerId): int
        {
            $value = Db::value("SELECT `{$this->column}` FROM `player` WHERE `player_id` = {$playerId}");

            return (int) ($value ?? throw new \BgaSystemException("Unknown player {$playerId}"));
        }

        public function set(int $playerId, int $value, mixed $message = null): int
        {
            Db::query("UPDATE `player` SET `{$this->column}` = {$value} WHERE `player_id` = {$playerId}");

            return $value;
        }
    }

    class Bga
    {
        public PlayerCounter $playerScore;
        public PlayerCounter $playerScoreAux;
        public Notify $notify;
        public TableStats $tableStats;
        public PlayerStats $playerStats;

        public function __construct()
        {
            $this->playerScore = new PlayerCounter('player_score');
            $this->playerScoreAux = new PlayerCounter('player_score_aux');
            $this->notify = new Notify();
            $this->tableStats = new TableStats();
            $this->playerStats = new PlayerStats($this->tableStats);
        }
    }

    /**
     * The state machine. The current state id is `global` row 1 and the active player row 2, as
     * on BGA, so both roll back with the action.
     *
     * A state is normalised to an array: `id`, `name`, `type` (a StateType), `args`, `action`,
     * `possibleactions`, `transitions`, and `object` for a `GameState` class (its
     * `getArgs()`/`onEnteringState()` and `#[PossibleAction]` methods are used instead).
     *
     * Entering a state sets the id, computes its args (any state that has them, game states
     * included: BGA honours `_no_notify` in them), records `gameStateChange` unless `_no_notify`,
     * then runs its action. `jumpToState()` enters the new state at once, nested in the caller:
     * verified on Studio 2026-11-15 with the new framework; ASSUMPTION that legacy array states
     * do the same.
     */
    class GamestateMachine
    {
        /** @var array<int, array> */
        private array $states = [];

        private int $transitions = 0;

        /** @var array<string, array<int, array>> `$machinestates` of each game's `states.inc.php`, read once per process */
        private static array $machinestates = [];

        public function __construct(private Table $table) {}

        public function loadStates(): void
        {
            $h = Harness::current();
            self::$machinestates[$h->gameDir] ??= (static function (string $file): array {
                // Set by the file
                $machinestates = [];
                if (is_file($file)) {
                    require $file;
                }

                return $machinestates;
            })($h->gameDir . '/states.inc.php');

            foreach (self::$machinestates[$h->gameDir] as $id => $state) {
                $this->states[(int) $id] = self::normalised((int) $id, $state);
            }

            // Every file in States/ is loaded when the table is: an interface there breaks table
            // setup on BGA. Traits and abstract classes are skipped.
            $ns = $h->gameNamespace . '\\States\\';
            foreach (glob($h->gameDir . '/modules/php/States/*.php') as $file) {
                $class = $ns . basename($file, '.php');
                if (interface_exists($class)) {
                    throw new \LogicException("States/ holds an interface ({$class}): BGA fails table setup on it");
                }
                if (trait_exists($class) || !class_exists($class) || (new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                $object = new $class($this->table);
                if (isset($this->states[$object->id])) {
                    throw new \LogicException("State id {$object->id} is both in states.inc.php and {$class}");
                }
                $this->states[$object->id] = self::normalised($object->id, [
                    'name' => $object->name ?? (new \ReflectionClass($object))->getShortName(),
                    'type' => $object->type->value,
                    'transitions' => $object->transitions,
                    'object' => $object,
                    'description' => $object->description,
                    'descriptionmyturn' => $object->descriptionMyTurn,
                    'updateGameProgression' => $object->updateGameProgression,
                ]);
            }

            // BGA's own: the setup state goes to state 2, and the end.
            $this->states[1] ??= self::normalised(1, ['name' => 'gameSetup', 'type' => 'manager', 'transitions' => ['' => 2]]);
            $this->states[99] ??= self::normalised(99, ['name' => 'gameEnd', 'type' => 'manager']);
        }

        private static function normalised(int $id, array $state): array
        {
            return [
                'id' => $id,
                'name' => $state['name'] ?? (string) $id,
                'type' => StateType::from($state['type']),
                'args' => $state['args'] ?? null,
                'action' => $state['action'] ?? null,
                'possibleactions' => $state['possibleactions'] ?? [],
                'transitions' => $state['transitions'] ?? [],
                'object' => $state['object'] ?? null,
                // What BGA sends the client of each state (the local client, tools/bga-client/)
                'description' => $state['description'] ?? '',
                'descriptionmyturn' => $state['descriptionmyturn'] ?? '',
                'updateGameProgression' => (bool) ($state['updateGameProgression'] ?? false),
            ];
        }

        /** @return array<int, array> every state of the game, by id, as {@see loadStates()} keeps them */
        public function states(): array
        {
            return $this->states;
        }

        public function stateFor(int|string $id): array
        {
            return $this->states[(int) $id] ?? throw new \LogicException("No state with id {$id}");
        }

        public function getCurrentMainStateId(): ?int
        {
            $id = Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 1');

            return $id === null ? null : (int) $id;
        }

        /** The current state, as the harness models it. */
        public function current(): ?array
        {
            $id = $this->getCurrentMainStateId();

            return $id === null ? null : $this->stateFor($id);
        }

        /** As BGA: the current state as an object, of which the game reads `name`. */
        public function getCurrentMainState(): ?object
        {
            $state = $this->current();

            return $state === null ? null : (object) ['id' => $state['id'], 'name' => $state['name'], 'type' => $state['type']];
        }

        /** As BGA's legacy API: the state array, its args computed. */
        public function state(): ?array
        {
            $state = $this->current();
            if ($state === null) {
                return null;
            }

            return [
                'id' => $state['id'],
                'name' => $state['name'],
                'type' => $state['type']->value,
                'args' => $this->argsOf($state),
            ];
        }

        public function getCurrentMainStateClass(): ?States\GameState
        {
            return $this->current()['object'] ?? null;
        }

        /** A class state's zombie(): what it returns redirects, as an action's does. */
        public function runStateClassZombie(States\GameState $state, int $playerId): void
        {
            $this->applyResult(Harness::current()->invoke($state, 'zombie', ['playerId' => $playerId]));
        }

        public function jumpToState(int|string $next): void
        {
            $this->goTo($next);
        }

        /** A named transition of the current state. */
        public function nextState(string $transition = ''): void
        {
            $this->goTo($this->resolveTransition($transition));
        }

        /** ASSUMPTION: sends the current state to the clients again, without running its action. */
        public function reloadState(): array
        {
            $state = $this->current() ?? throw new \LogicException('No current state');
            $this->notifyState($state, $this->argsOf($state) ?? []);

            return $this->state();
        }

        private function resolveTransition(int|string $transition): int
        {
            $state = $this->current() ?? throw new \LogicException('No current state');
            if (array_key_exists($transition, $state['transitions'])) {
                return (int) $state['transitions'][$transition];
            }
            throw new \BgaVisibleSystemException("This transition ({$transition}) is impossible from state {$state['name']} ({$state['id']})");
        }

        public function goTo(int|string $next): void
        {
            $this->enter($this->stateFor($next));
        }

        /** The args a state sends: null when it has none. */
        public function argsOf(array $state): ?array
        {
            if ($state['object'] !== null) {
                return method_exists($state['object'], 'getArgs') ? $state['object']->getArgs() : null;
            }
            if ($state['args'] === null) {
                return null;
            }

            return (new \ReflectionMethod($this->table, $state['args']))->invoke($this->table);
        }

        private function enter(array $state): void
        {
            if (++$this->transitions > 1000) {
                throw new \LogicException('More than 1000 state transitions in one request: a loop?');
            }
            Db::query("REPLACE INTO `global` (`global_id`, `global_value`) VALUES (1, {$state['id']})");
            Harness::current()->recordTransition($state['id']);
            if ($state['id'] === 99) {
                return;
            }

            $args = $this->argsOf($state) ?? [];
            if (!($args['_no_notify'] ?? false)) {
                $this->notifyState($state, $args);
            }

            if ($state['object'] !== null) {
                if (method_exists($state['object'], 'onEnteringState')) {
                    $this->applyResult(Harness::current()->invoke($state['object'], 'onEnteringState', $args));
                }
            } elseif ($state['action'] !== null) {
                (new \ReflectionMethod($this->table, $state['action']))->invoke($this->table);
            }
        }

        private function notifyState(array $state, array $args): void
        {
            Harness::current()->recordNotification(null, 'gameStateChange', '', [
                'id' => $state['id'],
                'name' => $state['name'],
                'active_player' => (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2'),
                'args' => $args,
                'type' => $state['type']->value,
            ]);
        }

        /** What a class state's method returned: a state to go to, or nothing. */
        public function applyResult(mixed $next): void
        {
            if ($next instanceof GameResult\GameResult) {
                // ASSUMPTION: also when the state was entered by `jumpToState()`, `[F6]`
                Harness::current()->gameResult = $next;
                $this->goTo(99);
            } elseif (is_string($next) || is_int($next)) {
                $this->goTo($next);
            }
        }

        public function changeActivePlayer(int|string $playerId): void
        {
            Db::query('REPLACE INTO `global` (`global_id`, `global_value`) VALUES (2, ' . (int) $playerId . ')');
        }

        private function isMultiactiveState(): bool
        {
            return $this->current()['type'] === StateType::MULTIPLE_ACTIVE_PLAYER;
        }

        public function isPlayerActive(int $playerId): bool
        {
            return in_array((string) $playerId, $this->getActivePlayerList(), true);
        }

        /** @return string[] */
        public function getActivePlayerList(): array
        {
            if (!$this->isMultiactiveState()) {
                return [$this->table->getActivePlayerId()];
            }

            return Db::column('SELECT `player_id` FROM `player` WHERE `player_is_multiactive` = 1');
        }

        /** ASSUMPTION: entering a multiactive state does not reset the flags. */
        public function setAllPlayersMultiactive(): void
        {
            Db::query('UPDATE `player` SET `player_is_multiactive` = 1 WHERE `player_zombie` = 0 AND `player_eliminated` = 0');
            $this->notifyMultiactive();
        }

        /**
         * BGA's own `gameStateMultipleActiveUpdate`, sent when the active set of a multiactive
         * state changes. ASSUMPTION: not when the flags change outside one.
         */
        private function notifyMultiactive(): void
        {
            if ($this->isMultiactiveState()) {
                Harness::current()->recordNotification(null, 'gameStateMultipleActiveUpdate', '', ['active' => $this->getActivePlayerList()]);
            }
        }

        /** Never transitions, even when it leaves nobody active: on BGA an empty list did not reliably reach `$nextState`. */
        public function setPlayersMultiactive(array $players, string $nextState, bool $bExclusive = false): bool
        {
            if ($bExclusive) {
                Db::query('UPDATE `player` SET `player_is_multiactive` = 0');
            }
            if ($players !== []) {
                Db::query('UPDATE `player` SET `player_is_multiactive` = 1 WHERE `player_id` IN (' . implode(',', array_map('intval', $players)) . ')');
            }
            $this->notifyMultiactive();

            return false;
        }

        /** Takes the transition `$nextState` once nobody is active any more. */
        public function setPlayerNonMultiactive(int $player, string $nextState): bool
        {
            Db::query("UPDATE `player` SET `player_is_multiactive` = 0 WHERE `player_id` = {$player}");
            if (Db::value('SELECT 1 FROM `player` WHERE `player_is_multiactive` = 1 LIMIT 1') !== null) {
                $this->notifyMultiactive();

                return false;
            }
            $this->goTo($this->resolveTransition($nextState));

            return true;
        }

        public function isPossibleAction(string $action): bool
        {
            $state = $this->current();
            if ($state === null) {
                return false;
            }
            if ($state['object'] !== null) {
                return Harness::isPossibleAction($state['object'], $action);
            }

            return in_array($action, $state['possibleactions'], true);
        }

        /** Throws unless the current state lists `$action`. */
        public function checkPossibleAction(string $action): void
        {
            if (!$this->isPossibleAction($action)) {
                throw new \BgaSystemException("Impossible action {$action} in state " . ($this->getCurrentMainStateId() ?? 'none'));
            }
        }
    }

    abstract class Table
    {
        public Bga $bga;
        public GamestateMachine $gamestate;
        public Notify $notify;

        /** @var array<int, array<int, int>> set for `setupNewGame()` */
        public array $player_preferences = [];

        /** @var array<string, int> label => `global` id */
        private array $gameStateLabels = [];

        public function __construct()
        {
            $this->bga = new Bga();
            $this->notify = $this->bga->notify;
            $this->gamestate = new GamestateMachine($this);
            $this->gamestate->loadStates();
        }

        abstract protected function setupNewGame($players, $options = []);

        /** @param array<string, int> $labels */
        final protected function initGameStateLabels(array $labels): void
        {
            $this->gameStateLabels = $labels + $this->gameStateLabels;
        }

        final public function getGameStateValue(string $label, ?int $default = null): int|string
        {
            $id = $this->gameStateLabels[$label] ?? throw new \BgaSystemException("Unknown game state label {$label}");
            $value = Db::value("SELECT `global_value` FROM `global` WHERE `global_id` = {$id}");

            return $value ?? $default ?? throw new \BgaSystemException("No value for game state label {$label}");
        }

        /** ASSUMPTION: a table option (ids 100-199) can be changed like any other value. */
        final public function setGameStateValue(string $label, int $value): void
        {
            $id = $this->gameStateLabels[$label] ?? throw new \BgaSystemException("Unknown game state label {$label}");
            $this->DbQuery("REPLACE INTO `global` (`global_id`, `global_value`) VALUES ({$id}, {$value})");
        }

        // ── Database ─────────────────────────────────────────────────────────

        final public static function DbQuery(string $sql): null|\mysqli_result|bool
        {
            return Db::query($sql);
        }

        final public static function DbAffectedRow(): int
        {
            return Db::affectedRows();
        }

        final public static function DbGetLastId(): int
        {
            return Db::lastId();
        }

        final public static function escapeStringForDB(string $string): string
        {
            return Db::escape($string);
        }

        final public static function getObjectListFromDB(string $sql, bool $bUniqueValue = false): array
        {
            $rows = Db::rows($sql);

            return $bUniqueValue ? array_map(fn(array $row) => reset($row), $rows) : $rows;
        }

        final public static function getUniqueValueFromDB(string $sql): mixed
        {
            $rows = Db::rows($sql);
            if (count($rows) > 1) {
                throw new \BgaSystemException('Too many rows for getUniqueValueFromDB: ' . $sql);
            }

            return $rows === [] ? null : reset($rows[0]);
        }

        /** One database here: BGA also runs it on the replay copies, whose tables carry a prefix. */
        final public function applyDbUpgradeToAllDB(string $sql): void
        {
            Db::query(str_replace('DBPREFIX_', '', $sql));
        }

        // ── Players ──────────────────────────────────────────────────────────

        private ?array $playersBasicInfos = null;

        /**
         * Cached for the request from the first read, as on BGA: a raw `UPDATE player` after it is
         * not seen until {@see reloadPlayersBasicInfos()}.
         */
        final public function loadPlayersBasicInfos(): array
        {
            if ($this->playersBasicInfos === null) {
                $this->playersBasicInfos = [];
                foreach (Db::rows('SELECT `player_id`, `player_no`, `player_name`, `player_color`, `player_zombie`, `player_eliminated` FROM `player` ORDER BY `player_no`') as $row) {
                    $this->playersBasicInfos[(int) $row['player_id']] = $row;
                }
            }

            return $this->playersBasicInfos;
        }

        final public function reloadPlayersBasicInfos(): void
        {
            $this->playersBasicInfos = null;
        }

        /** The player whose request this is ({@see Harness::act()}). A string, as on BGA. */
        final public function getCurrentPlayerId(bool $bReturnNullIfNotLogged = false): ?string
        {
            $id = Harness::current()->currentPlayerIdOrNull();
            if ($id === null) {
                if ($bReturnNullIfNotLogged) {
                    return null;
                }
                throw new \BgaSystemException('Not logged: no player is logged in for this request');
            }

            return (string) $id;
        }

        final public function getActivePlayerId(): string
        {
            return (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
        }

        /** Player id => the next one in table order, and 0 => the first, as on BGA. */
        final public function getNextPlayerTable(): array
        {
            $ids = array_keys($this->loadPlayersBasicInfos());
            $table = [0 => $ids[0]];
            foreach ($ids as $i => $id) {
                $table[$id] = $ids[($i + 1) % count($ids)];
            }

            return $table;
        }

        final public function giveExtraTime(int $playerId, ?int $specificTime = null): void {}

        /** BGA's own `action` for a multiactive state. */
        final public function stMakeEveryoneActive(): void
        {
            $this->gamestate->setAllPlayersMultiactive();
        }

        /** Throws (or returns false) unless the current state lists the action and the current player is active in it. */
        final public function checkAction(string $actionName, bool $bThrowException = true): bool
        {
            $ok = $this->gamestate->isPossibleAction($actionName)
                && $this->gamestate->isPlayerActive((int) $this->getCurrentPlayerId());
            if (!$ok && $bThrowException) {
                throw new \BgaSystemException("checkAction failed: {$actionName} in state " . ($this->gamestate->getCurrentMainStateId() ?? 'none'));
            }

            return $ok;
        }

        // ── Environment ──────────────────────────────────────────────────────

        final public function getGameinfos(): array
        {
            return Harness::current()->gameinfos();
        }

        final public static function getBgaEnvironment(): string
        {
            return Harness::current()->environment;
        }

        /** @see Harness::requestSavepoint() */
        final public function undoSavepoint(): void
        {
            Harness::current()->requestSavepoint();
        }

        /** @see Harness::restoreSavepoint() */
        final public function undoRestorePoint(): void
        {
            Harness::current()->restoreSavepoint();
        }
    }
}

namespace {
    function clienttranslate(string $text): string
    {
        return $text;
    }

    function totranslate(string $text): string
    {
        return $text;
    }

    /** The harness's queued values first ({@see \BgaTools\Harness\Harness::queueRand()}), then its seeded generator. */
    function bga_rand(int $min, int $max): int
    {
        return \BgaTools\Harness\Harness::current()->rand($min, $max);
    }
}
