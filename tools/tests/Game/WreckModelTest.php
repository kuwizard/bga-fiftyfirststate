<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Location;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** WR p.1–2: a Wreckage token sits on one printed Type icon of a face-up Location. */
final class WreckModelTest extends TestCase
{
    use PlaysTheGame;

    /** @param \Closure(Location): void $change */
    private function change(int $id, \Closure $change): void
    {
        $this->arranged(fn() => $change(Locations::get($id)));
    }

    /** @return array{0: list<int>, 1: int} the wrecked positions and how many, as loaded anew */
    private function wreckage(int $id): array
    {
        return $this->h->read(function () use ($id): array {
            $location = Locations::get($id);

            return [$location->getWreckedPositions(), $location->getWreckageCount()];
        });
    }

    private function assertWreckRefused(int $id, int $position): void
    {
        try {
            $this->change($id, fn(Location $location) => $location->wreck($position));
            $this->fail("Icon {$position} of Location {$id} was wrecked");
        } catch (VisibleSystemException $e) {
            $this->assertStringContainsString('Cannot wreck', $e->getMessage());
        }
    }

    public function testEachTypeIconTakesItsOwnToken(): void
    {
        $this->startGame(2, BASE_GAME);
        $id = $this->build(self::A, CARD_ARENA);
        $this->assertSame([[], 0], $this->wreckage($id));

        $this->change($id, fn(Location $location) => $location->wreck(1));
        $this->assertSame([[1], 1], $this->wreckage($id));
        $this->assertWreckRefused($id, 1);

        $this->change($id, fn(Location $location) => $location->wreck(0));
        $this->assertSame([[0, 1], 2], $this->wreckage($id));
        $this->assertSame([0, 1], $this->h->read(
            fn(): array => Locations::get($id)->jsonSerialize()['wreckedIcons'],
        ));

        $this->change($id, fn(Location $location) => $location->unwreck(1));
        $this->assertSame([[0], 1], $this->wreckage($id));
    }

    public function testRuinsMissingIconsAndTypelessCardsCannotBeWrecked(): void
    {
        $this->startGame(2);
        $ruins = $this->build(self::A, CARD_ARENA, ruined: true);
        $arena = $this->build(self::A, CARD_ASSASSIN);
        $typeless = $this->build(self::A, CARD_RADIOACTIVE_COLONY);

        $this->assertWreckRefused($ruins, 0);
        $this->assertWreckRefused($arena, 2);
        $this->assertWreckRefused($typeless, 0);
        $this->assertSame([[], 0], $this->wreckage($ruins));
    }

    public function testRazingReturnsTheTokens(): void
    {
        $this->startGame(2, BASE_GAME);
        $id = $this->build(self::A, CARD_ARENA);
        $this->change($id, fn(Location $location) => $location->wreck(0));

        $this->change($id, function (Location $location): void {
            $location->ruin();
            $this->assertSame([], $location->getWreckedPositions());
        });

        $this->assertSame([[], 0], $this->wreckage($id));
    }

    public function testARunningTableGainsTheColumnOnUpgrade(): void
    {
        $this->startGame(2, BASE_GAME);
        $id = $this->build(self::A, CARD_ARENA);
        Db::query('ALTER TABLE `locations` DROP COLUMN `wrecked_icons`');

        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));
        $this->h->arrange(fn(Game $game) => $game->upgradeTableDb(0));

        $this->assertSame([[], 0], $this->wreckage($id));
    }
}
