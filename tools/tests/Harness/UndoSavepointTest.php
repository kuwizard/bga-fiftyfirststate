<?php
declare(strict_types=1);

namespace BgaTools\Tests\Harness;

use Bga\GameFramework\UserException;
use BgaTools\FixtureGame\Game;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\TestCase;

/** `undoSavepoint()` / `undoRestorePoint()` as the fake models them, against FixtureGame/. */
final class UndoSavepointTest extends TestCase
{
    private const A = 101;
    private const B = 102;

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(__DIR__ . '/FixtureGame', 'BgaTools\\FixtureGame');
        $this->h->createTable([self::A, self::B]);
        // To a single-player state, B active
        $this->h->act(self::A, 'actHandOver');
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
    }

    private function value(string $name): mixed
    {
        return $this->h->read(fn(Game $game) => $game->get($name));
    }

    /** Without `gamelog` and the move number, which an undo leaves alone. */
    private function table(): array
    {
        return DbState::capture(['gamelog'], ['global' => ['3']]);
    }

    private function moveNumber(): int
    {
        return (int) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3');
    }

    public function testRestoreGoesBackToWhatTheSavingRequestLeft(): void
    {
        $this->h->act(self::B, 'actSave', ['value' => 1]);
        $saved = $this->table();
        $this->h->act(self::B, 'actLeave');
        $move = $this->moveNumber();
        $packets = count(Db::rows('SELECT * FROM `gamelog`'));

        $sent = $this->h->act(self::B, 'actRestore');

        // Written after the call, in the same request
        $this->assertSame(2, $this->value('value'));
        $this->assertSame(30, $this->h->stateId());
        $this->assertSame([], DbState::diff($saved, $this->table()));
        $this->assertSame($move + 1, $this->moveNumber());
        $this->assertGreaterThan($packets, count(Db::rows('SELECT * FROM `gamelog`')));
        $this->assertSame([30], array_column(array_column($sent, 'args'), 'id'));
    }

    public function testATransitionAfterTheCallIsSaved(): void
    {
        $this->h->act(self::B, 'actSaveAndLeave');
        $this->h->act(self::B, 'actRestore');

        $this->assertSame(35, $this->h->stateId());
    }

    public function testASavepointCanBeRestoredTwiceAndANewOneReplacesIt(): void
    {
        $this->h->act(self::B, 'actSave', ['value' => 1]);
        foreach ([1, 2] as $i) {
            $this->h->act(self::B, 'actLeave');
            $this->h->act(self::B, 'actRestore');
            $this->assertSame(2, $this->value('value'), "restore {$i}");
        }

        $this->h->act(self::B, 'actSave', ['value' => 5]);
        $this->h->act(self::B, 'actLeave');
        $this->h->act(self::B, 'actRestore');
        $this->assertSame(6, $this->value('value'));
    }

    public function testARolledBackRequestLeavesNoSavepoint(): void
    {
        try {
            $this->h->act(self::B, 'actSaveAndFail');
            $this->fail('actSaveAndFail did not throw');
        } catch (UserException) {
        }

        $this->expectExceptionMessage('without a savepoint');
        $this->h->act(self::B, 'actRestore');
    }

    public function testRestoreNeedsTheSavedActivePlayer(): void
    {
        $this->h->act(self::B, 'actSave', ['value' => 1]);
        $this->h->act(self::B, 'actLeave');
        $this->h->act(self::B, 'actHandBack');

        $this->expectExceptionMessage('belongs to player ' . self::B);
        $this->h->act(self::A, 'actRestore');
    }

    public function testASavepointInAMultiactiveStateThrows(): void
    {
        $this->h->createTable([self::A, self::B]);

        $this->expectExceptionMessage('multiactive');
        $this->h->act(self::A, 'actSave', ['value' => 1]);
    }
}
