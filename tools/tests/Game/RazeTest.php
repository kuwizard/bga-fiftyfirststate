<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use BgaTools\Harness\Db;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.7 and p.10: Raze in an opponent's State costs category Defense, plus 1 for a Shield. */
final class RazeTest extends TestCase
{
    use PlaysTheGame;

    public static function opponentLocations(): iterable
    {
        // card, Shield, Defense, razer's Goods / VP, owner's compensation Goods / VP, activation marker
        yield 'Production / School' => [
            CARD_SCHOOL, false, 3, ['worker' => 2], 0, ['worker' => 1], 0, false,
        ];
        yield 'Feature / Church' => [
            CARD_CHURCH, false, 4, [], 2, [], 1, false,
        ];
        yield 'Action / Archive' => [
            CARD_ARCHIVE, false, 5, ['worker' => 2], 0, ['worker' => 1], 0, true,
        ];
        yield 'Production / School with Shield (RB p.10 example)' => [
            CARD_SCHOOL, true, 4, ['worker' => 2], 0, ['worker' => 1], 0, false,
        ];
    }

    /**
     * RB p.10: "As compensation, the opponent whose card you Razed takes the Good depicted in the
     * Deal field. Then, they turn the Location face-down, it is now considered to be Ruins."
     *
     * @param array<string, int> $spoils
     * @param array<string, int> $compensation
     */
    #[DataProvider('opponentLocations')]
    public function testRazePaysDefenseGivesSpoilsAndCompensationAndLeavesRuins(
        string $card,
        bool $shield,
        int $defense,
        array $spoils,
        int $spoilsScore,
        array $compensation,
        int $compensationScore,
        bool $used,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $id = $this->build(self::B, $card, defended: $shield);
        if ($used) {
            $this->arranged(fn() => Locations::increaseActivatedTimes($id, 1));
        }
        $this->giveGoods(self::A, ['arrowRed' => $defense]);
        $razerBefore = $this->goods(self::A);
        $razerScore = $this->score(self::A);
        $ownerBefore = $this->goods(self::B);
        $ownerScore = $this->score(self::B);
        $this->assertArrayHasKey($id, $this->h->loadPage(self::A)['args']['otherPlayersLocations']);

        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $razerExpected = $razerBefore;
        $razerExpected['arrowRed'] -= $defense;
        $this->addGoods($razerExpected, $spoils);
        $this->assertSame($razerExpected, $this->goods(self::A));
        $this->assertSame($razerScore + $spoilsScore, $this->score(self::A));
        $ownerExpected = $ownerBefore;
        $this->addGoods($ownerExpected, $compensation);
        $this->assertSame($ownerExpected, $this->goods(self::B));
        $this->assertSame($ownerScore + $compensationScore, $this->score(self::B));
        $this->assertContains($id, $this->board(self::B));
        $this->assertTrue($this->h->read(fn(): bool => Locations::get($id)->isRuined()));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($id)->isDefended()));
        $this->assertSame(0, $this->h->read(
            fn(): int => (int) Db::value("SELECT activated_times FROM locations WHERE location_id = {$id}"),
        ));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** RB p.10 NOTE 2: stored tokens stay with the owner; the razer still receives only the Spoils. */
    public function testRazeReturnsStoredGoodsToTheOwner(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $id = $this->build(self::B, CARD_SCRAP_METAL);
        $this->arranged(fn() => Resources::place($id, [RESOURCE_IRON, RESOURCE_IRON]));
        $this->giveGoods(self::A, ['arrowRed' => 4]);
        $razerBefore = $this->goods(self::A);
        $ownerBefore = $this->goods(self::B);

        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $razerBefore['arrowRed'] -= 4;
        $razerBefore['iron'] += 2; // Scrap Metal Spoils
        $ownerBefore['iron'] += 3; // 2 stored Iron plus the 1-Iron Deal compensation
        $this->assertSame($razerBefore, $this->goods(self::A));
        $this->assertSame($ownerBefore, $this->goods(self::B));
        $this->assertSame([], $this->h->read(fn(): array => Resources::get($id)));
        $this->assertTrue($this->h->read(fn(): bool => Locations::get($id)->isRuined()));
    }

    public static function waysToRaze(): iterable
    {
        yield 'Church, Raze at once' => [CARD_CHURCH, false];
        yield 'Pub, Raze picked over its Open Production' => [CARD_PUB, true];
    }

    #[DataProvider('waysToRaze')]
    public function testOneRazeCountsOnceInTheStats(string $card, bool $asks): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $id = $this->build(self::B, $card);
        $this->giveGoods(self::A, ['arrowRed' => 5, 'worker' => 1]);

        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
        $this->assertSame($asks ? 'openProductionOrRaze' : 'confirmTurnEnd', $this->state());
        if ($asks) {
            $this->actAs(self::A, 'actOptionRaze');
        }

        $this->assertTrue($this->h->read(fn(): bool => Locations::get($id)->isRuined()));
        $this->assertSame(1, $this->h->read(
            fn(Game $game): int => (int) $game->bga->playerStats->get(STAT_LOCATIONS_RAZED_OPPONENTS, self::A),
        ));
    }

    /** RB p.10 NOTE 1: "Once a player has passed, their Locations may not be Razed". */
    public function testPassedPlayersLocationsCannotBeRazed(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $id = $this->build(self::B, CARD_SCHOOL);
        $this->giveGoods(self::A, ['arrowRed' => 3]);

        // Take one real Action so the turn reaches B, who passes; play then returns to A.
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame(self::A, $this->active());
        $before = $this->goods(self::A);
        $this->assertArrayNotHasKey($id, $this->h->loadPage(self::A)['args']['otherPlayersLocations']);

        $this->assertActionRefused(
            self::A,
            'actUseOtherPlayerLocation',
            ['id' => $id],
            'is not one you can make',
        );

        $this->assertSame($before, $this->goods(self::A));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($id)->isRuined()));
    }

    /**
     * @param array<string, int> $goods
     * @param array<string, int> $gain
     */
    private function addGoods(array &$goods, array $gain): void
    {
        foreach ($gain as $resource => $amount) {
            $goods[$resource] += $amount;
        }
    }
}
