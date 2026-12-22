<?php

namespace Bga\Games\Fiftyfirststate\Core;

/*
 * Globals
 */

use Bga\Games\Fiftyfirststate\Managers\Players;
use InvalidArgumentException;
use Bga\Games\Fiftyfirststate\Helpers\DB_Manager;
use function addslashes;
use function array_key_exists;
use function json_encode;
use function stripslashes;

class Globals extends DB_Manager
{
    protected static $initialized = false;
    protected static $variables = [
        'stack' => 'obj', // USED BY STACK ENGINE
        'stackCtx' => 'obj', // USED BY STACK ENGINE

        'firstPlayerId' => 'int',
        'roundNumber' => 'int',
        'lastRound' => 'bool',
        'lastRoundNotify' => 'bool',
        'addConfirmTurnEnd' => 'bool',
        'actionDone' => 'bool',
        'passNextTurn' => 'obj',
        // Id of the newest snapshot when the turn's undo point was set, see Snapshots::savepoint()
        'savepointSnapshot' => 'int',

        // Solo only: the Virtual Player, see Models\VirtualPlayer
        // SOLO_*: the faction drawn at setup, only with SOLO_RANDOM, see GameOptions::getSoloOpponent()
        'vpRandomOpponent' => 'int',
        'vpScore' => 'int',
        'vpPassed' => 'bool',
        'vpMode' => 'str',
        // This round's attempts of the current mode, and whether an attack succeeded
        'vpAttempts' => 'int',
        'vpSuccess' => 'bool',
        // The final scores are in: the result is shown from then on
        'soloFinished' => 'bool',
    ];

    protected static $table = 'global_variables';
    protected static $primary = 'name';

    protected static function cast($row)
    {
        $val = json_decode(stripslashes($row['value']), true);
        return self::$variables[$row['name']] === 'int' ? ((int) $val) : $val;
    }

    /*
     * Fetch all existings variables from DB
     */
    protected static $data = [];

    public static function fetch()
    {
        foreach (
            self::DB()
                ->select(['value', 'name'])
                ->get(false)
            as $name => $variable
        ) {
            if (array_key_exists($name, self::$variables)) {
                self::$data[$name] = $variable;
            }
        }
        self::$initialized = true;
    }

    /** @return array<string, mixed> every global in the DB, decoded */
    public static function getAllRaw(): array
    {
        $globals = [];
        foreach (self::rawRows() as $row) {
            $globals[$row['name']] = json_decode($row['value'], true);
        }

        return $globals;
    }

    /** @param array<string, mixed> $globals what getAllRaw() returned */
    public static function replaceAll(array $globals): void
    {
        $rows = [];
        foreach ($globals as $name => $value) {
            $rows[] = ['name' => $name, 'value' => json_encode($value)];
        }
        self::replaceRows($rows);
        self::$data = [];
        self::$initialized = false;
    }

    /*
     * Create and store a global variable declared in this file but not present in DB yet
     *  (only happens when adding globals while a game is running)
     */
    public static function create($name)
    {
        if (!array_key_exists($name, self::$variables)) {
            return;
        }

        $default = [
            'int' => 0,
            'obj' => [],
            'bool' => false,
            'str' => '',
        ];
        $val = $default[self::$variables[$name]];
        self::DB()->insert([
            'name' => $name,
            'value' => json_encode($val),
        ]);
        self::$data[$name] = $val;
    }

    /*
     * Magic method that intercept not defined static method and do the appropriate stuff
     */
    public static function __callStatic($method, $args)
    {
        if (!self::$initialized) {
            self::fetch();
        }

        if (preg_match('/^([gs]et|inc|is)([A-Z])(.*)$/', $method, $match)) {
            // Sanity check : does the name correspond to a declared variable ?
            $name = strtolower($match[2]) . $match[3];
            if (!array_key_exists($name, self::$variables)) {
                throw new InvalidArgumentException("Property {$name} doesn't exist");
            }

            // Create in DB if don't exist yet
            if (!array_key_exists($name, self::$data)) {
                self::create($name);
            }

            if ($match[1] === 'get') {
                // Basic getters
                return self::$data[$name];
            } elseif ($match[1] === 'is') {
                // Boolean getter
                if (self::$variables[$name] != 'bool') {
                    throw new InvalidArgumentException("Property {$name} is not of type bool");
                }
                return (bool) self::$data[$name];
            } elseif ($match[1] === 'set') {
                // Setters in DB and update cache
                $value = $args[0];
                if (self::$variables[$name] === 'int') {
                    $value = (int) $value;
                }
                if (self::$variables[$name] === 'bool') {
                    $value = (bool) $value;
                }

                self::$data[$name] = $value;
                self::DB()->update(['value' => addslashes(json_encode($value))], $name);
                return $value;
            } elseif ($match[1] === 'inc') {
                if (self::$variables[$name] != 'int') {
                    throw new InvalidArgumentException("Trying to increase {$name} which is not an int");
                }

                $getter = 'get' . $match[2] . $match[3];
                $setter = 'set' . $match[2] . $match[3];
                return self::$setter(self::$getter() + (empty($args) ? 1 : $args[0]));
            }
        }
        return null;
    }

    public static function willPlayNextTurn(): array
    {
        $passObject = self::getPassNextTurn();
        $passMap = [];
        foreach (Players::getAllNonPassed() as $player) {
            $isPassingAlready = isset($passObject[$player->getId()]) && $passObject[$player->getId()];
            $passMap[$player->getId()] = !$isPassingAlready;
        }

        return $passMap;
    }

    public static function updatePassNextTurn(int $pId, bool $status): void
    {
        $passObject = self::getPassNextTurn();
        $passObject[$pId] = $status;
        self::setPassNextTurn($passObject);
        Notifications::passStatusChanged($pId, $status);
    }
}
