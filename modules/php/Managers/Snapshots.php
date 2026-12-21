<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Managers;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\DB_Manager;

/*
 * The table as it was before each player action, for the Studio undo. Players are stored as
 * seats, never as ids: loading a production table into Studio replaces the ids.
 */
class Snapshots extends DB_Manager
{
    protected static $table = 'fs_snapshot';
    protected static $primary = 'snapshot_id';

    public const KEPT = 300;

    public const MULTIACTIVE_STATES = [ST_CHOOSE_FACTION, ST_DISCARD_CARDS_GAME_START];

    public const PLAYER_COLUMNS = [
        'player_color',
        'player_faction_side',
        'player_fuel',
        'player_gun',
        'player_iron',
        'player_brick',
        'player_worker',
        'player_arrow_grey',
        'player_arrow_red',
        'player_arrow_blue',
        'player_arrow_uni',
        'player_ammo',
        'player_defence',
        'player_devel',
        'player_passed',
        'player_is_multiactive',
    ];

    private const SEAT = 'seat:';

    public static function take(): void
    {
        $players = [];
        $seats = [];
        foreach (Players::rawRows() as $row) {
            $seats[$row['player_id']] = self::SEAT . $row['player_no'];
            $players[] = array_intersect_key($row, array_flip(['player_id', ...self::PLAYER_COLUMNS])) + [
                'score' => Game::get()->bga->playerScore->get((int) $row['player_id']),
                'scoreAux' => Game::get()->bga->playerScoreAux->get((int) $row['player_id']),
            ];
        }

        $data = self::translate([
            'locations' => Locations::rawRows(),
            'connections' => Connections::rawRows(),
            'factions' => Factions::rawRows(),
            'resources' => Resources::rawRows(),
            'players' => $players,
            'globals' => Globals::getAllRaw(),
            'state' => Game::get()->gamestate->getCurrentMainStateId(),
            'active' => (int) Game::get()->getActivePlayerId(),
        ], $seats);

        try {
            // Not insert(): it returns 0 for an auto-increment id
            [$id] = static::DB()->multipleInsert(['data'])->values([[json_encode($data, JSON_THROW_ON_ERROR)]]);
        } catch (\Throwable $e) {
            // A running table whose upgrade did not create the table must go on playing
            if (Game::get()->getUniqueValueFromDB("SHOW TABLES LIKE 'fs_snapshot'") === null) {
                return;
            }
            throw $e;
        }
        static::DB()->delete()->where(static::$primary, '<=', $id - self::KEPT)->run();
    }

    /**
     * BGA's undo point for "Reset turn". The id of the newest snapshot goes with it: actions after
     * that one belong to this turn, so a debug undo of one of them leaves the point where it is.
     */
    public static function savepoint(): void
    {
        Game::get()->undoSavepoint();
        $newest = static::DB()->orderBy(static::$primary, 'DESC')->getSingle();
        Globals::setSavepointSnapshot($newest === null ? 0 : (int) $newest[static::$primary]);
    }

    /** @return bool false when there is nothing to take back */
    public static function restoreLast(): bool
    {
        $row = static::DB()->orderBy(static::$primary, 'DESC')->getSingle();
        if ($row === null) {
            return false;
        }

        $ids = [];
        foreach (Players::rawRows() as $player) {
            $ids[self::SEAT . $player['player_no']] = (int) $player['player_id'];
        }
        $data = self::translate(json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR), $ids);
        // The undo point now: still valid when the action taken back came after it
        $insideTurn = (int) Globals::getSavepointSnapshot() > 0 && (int) $row[static::$primary] > (int) Globals::getSavepointSnapshot();

        Locations::replaceRows($data['locations']);
        Connections::replaceRows($data['connections']);
        Factions::replaceRows($data['factions']);
        Resources::replaceRows($data['resources']);
        $multiactive = [];
        foreach ($data['players'] as $player) {
            $id = (int) $player['player_id'];
            // The scores are BGA counters, not columns to write
            Game::get()->bga->playerScore->set($id, (int) $player['score'], null);
            Game::get()->bga->playerScoreAux->set($id, (int) $player['scoreAux'], null);
            unset($player['player_id'], $player['score'], $player['scoreAux']);
            Players::DB()->update($player, $id);
            if ((int) $player['player_is_multiactive'] === 1) {
                $multiactive[] = $id;
            }
        }
        Game::get()->reloadPlayersBasicInfos();
        Globals::replaceAll($data['globals']);
        static::DB()->delete()->where((int) $row[static::$primary])->run();

        self::restoreState($data['state'], $data['active'], $multiactive, $insideTurn);

        return true;
    }

    /** @param int[] $multiactive */
    private static function restoreState(int $state, int $active, array $multiactive, bool $insideTurn): void
    {
        $gamestate = Game::get()->gamestate;
        if (in_array($state, self::MULTIACTIVE_STATES, true)) {
            // Set after the jump: entering the state makes everyone active, which would override it
            $gamestate->jumpToState($state);
            $gamestate->setPlayersMultiactive($multiactive, '', true);

            return;
        }

        // The active player cannot be changed from inside a player state
        $gamestate->jumpToState(ST_RESOLVE_STACK);
        $gamestate->changeActivePlayer($active);
        $gamestate->jumpToState($state);
        // "Reset turn" must not go back to a savepoint newer than what was restored. One of this
        // turn stays: Reset turn still goes to the turn's beginning.
        if (!$insideTurn) {
            self::savepoint();
        }
    }

    /** Replaces every value and array key that `$map` names, however deep, `hand_<player>` locations included. */
    private static function translate(mixed $data, array $map): mixed
    {
        if (is_array($data)) {
            $out = [];
            foreach ($data as $key => $value) {
                $out[$map[$key] ?? $key] = self::translate($value, $map);
            }

            return $out;
        }
        if (!is_int($data) && !is_string($data)) {
            return $data;
        }
        if (isset($map[$data])) {
            return $map[$data];
        }
        $zones = implode('|', [LOCATION_HAND, LOCATION_BOARD, LOCATION_DEALS, LOCATION_KEEP]);
        if (is_string($data) && preg_match("/^((?:{$zones})_)(.+)$/", $data, $match) && isset($map[$match[2]])) {
            return $match[1] . $map[$match[2]];
        }

        return $data;
    }
}
