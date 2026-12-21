<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use PHPUnit\Framework\TestCase;

final class SnapshotsTest extends TestCase
{
    use PlaysTheGame;

    /** The only snapshot: the actions that set the table up left their own. */
    private function takeSnapshot(): void
    {
        $this->forgetSnapshots();
        $this->h->arrange(fn() => Snapshots::take(), $this->active());
    }

    private function forgetSnapshots(): void
    {
        Db::query('DELETE FROM `fs_snapshot`');
    }

    private function restoreLast(): bool
    {
        $restored = false;
        $this->h->arrange(function () use (&$restored): void {
            $restored = Snapshots::restoreLast();
        }, $this->active());

        return $restored;
    }

    private function table(): array
    {
        return DbState::capture(['gamelog', 'fs_snapshot'], ['global' => ['3'], 'global_variables' => ['savepointSnapshot']]);
    }

    private function snapshots(): int
    {
        return (int) Db::value('SELECT COUNT(*) FROM `fs_snapshot`');
    }

    public function testRestorePutsBackEveryTableColumnAndGlobal(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);
        $stored = $this->build(self::A, CARD_UNDERGROUND_WAREHOUSE);
        $this->arranged(fn() => \Bga\Games\Fiftyfirststate\Managers\Resources::add($stored, RESOURCE_FUEL));
        $this->takeSnapshot();
        $before = $this->table();

        foreach (['locations', 'connections', 'factions', 'resources'] as $table) {
            Db::query("DELETE FROM `{$table}` LIMIT 1");
        }
        Db::query("UPDATE `locations` SET `location_location` = 'discard', `is_ruined` = 1, `activated_times` = 1, `wrecked_icons` = 3");
        foreach ([...Snapshots::PLAYER_COLUMNS, 'player_score', 'player_score_aux'] as $column) {
            $value = $column === 'player_color' ? "'123456'" : "`{$column}` + 1";
            Db::query("UPDATE `player` SET `{$column}` = {$value}");
        }
        Db::query("UPDATE `global_variables` SET `value` = '[]' WHERE `name` = 'stack'");
        Db::query("DELETE FROM `global_variables` WHERE `name` = 'firstPlayerId'");
        Db::query("REPLACE INTO `global_variables` (`name`, `value`) VALUES ('lastRound', 'true')");
        Db::query('UPDATE `global` SET `global_value` = ' . self::B . ' WHERE `global_id` = 2');
        Db::query('UPDATE `global` SET `global_value` = ' . ST_CONFIRM_TURN_END . ' WHERE `global_id` = 1');

        $this->assertTrue($this->restoreLast());

        $this->assertSame([], DbState::diff($before, $this->table()));
        $this->assertSame(0, $this->snapshots());
        $this->assertFalse($this->restoreLast());
    }

    public function testPlayersAreStoredAsSeats(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);
        $this->takeSnapshot();

        $data = Db::value('SELECT `data` FROM `fs_snapshot`');

        $this->assertStringNotContainsString((string) self::A, $data);
        $this->assertStringNotContainsString((string) self::B, $data);
        $this->assertStringContainsString('hand_seat:1', $data);
    }

    public function testRestoreBringsBackWhoWasStillToChoose(): void
    {
        $this->startGame(3, stopAt: 'chooseFaction');
        $this->actAs(self::A, 'actIDontCare');
        $this->h->arrange(fn() => Snapshots::take(), self::B);
        $before = $this->table();
        $this->actAs(self::B, 'actIDontCare');

        $this->h->arrange(fn() => Snapshots::restoreLast(), self::B);

        $this->assertSame([], DbState::diff($before, $this->table()));
    }

    public function testOnlyTheLastSnapshotsAreKept(): void
    {
        $this->startGame(2);
        $this->forgetSnapshots();
        $this->h->arrange(function (): void {
            for ($i = 0; $i < Snapshots::KEPT + 5; $i++) {
                Snapshots::take();
            }
        }, $this->active());

        $this->assertSame(Snapshots::KEPT, $this->snapshots());
        $ids = Db::rows('SELECT MIN(`snapshot_id`) AS `first`, MAX(`snapshot_id`) AS `last` FROM `fs_snapshot`')[0];
        $this->assertSame(Snapshots::KEPT - 1, $ids['last'] - $ids['first']);
    }

    public function testATableThatMissedTheUpgradeGoesOnAndTheUpgradeCreatesIt(): void
    {
        $this->startGame(2);
        Db::query('DROP TABLE `fs_snapshot`');

        $this->h->arrange(fn() => Snapshots::take(), $this->active());
        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));
        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));
        $this->h->arrange(fn() => Snapshots::take(), $this->active());

        $this->assertSame(1, $this->snapshots());
    }

    public function testEveryMultiactiveStateIsKnown(): void
    {
        // Loads the game's classes and constants
        $this->startGame(2);
        $machinestates = Checks\StateList::all();
        $multiactive = array_keys(array_filter($machinestates, fn(array $s) => $s['type'] === 'multipleactiveplayer'));

        $this->assertEqualsCanonicalizing($multiactive, Snapshots::MULTIACTIVE_STATES);
    }
}
