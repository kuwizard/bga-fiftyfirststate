<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** #9–#12, #14–#16, #39: cards counting different Types, thresholds and rows (WR p.3–4). */
final class VarietyCountingTest extends TestCase
{
    use PlaysTheGame;

    /** Five VP Types with the card under test, and the Gun Type on five too */
    private const FIVE_GUNS = [CARD_RUSTED_RIGS, CARD_WARLORDS_MARKET, CARD_KILL_TEAM, CARD_RICK_THE_MADMAN_DUDE, CARD_GUNSMITH];
    private const FOUR_VP = [CARD_NUKE_MESSIAH, CARD_TANKBUSTERS, CARD_BURN_PLATOON, CARD_CLEAN_BURN_SOLUTIONS];

    /** #9, WR p.3: per qualifying Type, and a Type needs more than 4 */
    public function testJunkPeddlerPaysPerTypeAboveFour(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_JUNK_PEDDLER);
        $this->giveGoods(self::A, ['worker' => 1]);
        $this->buildAll(self::FOUR_VP);
        // VP: the Peddler and four more. Gun: Kill Team and four more below.
        $this->buildAll([CARD_RUSTED_RIGS, CARD_WARLORDS_MARKET, CARD_RICK_THE_MADMAN_DUDE]);
        $score = $this->score(self::A);
        $this->buildAll([CARD_KILL_TEAM, CARD_GUNSMITH]);

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame($score + 2, $this->score(self::A));
    }

    public static function countingActions(): iterable
    {
        yield '#9 Junk Peddler' => [CARD_JUNK_PEDDLER];
        yield '#10 Solid District' => [CARD_SOLID_DISTRICT];
    }

    /** An Action that would gain nothing is not offered */
    #[DataProvider('countingActions')]
    public function testActionWorthNothingIsNotOffered(string $card): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, ['worker' => 1]);

        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], '');
    }

    /** #10, WR p.3: the 3rd and each further one of the best Type, which the log names */
    public function testSolidDistrictPicksTheBestType(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_SOLID_DISTRICT);
        $this->giveGoods(self::A, ['worker' => 1]);
        $this->buildAll(self::FIVE_GUNS);
        $score = $this->score(self::A);

        $log = $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame($score + 3, $this->score(self::A));
        $line = array_values(array_filter($log, static fn(array $n): bool => str_contains($n['log'] ?? '', 'chooses')));
        $this->assertCount(1, $line);
        $this->assertSame('gun', $line[0]['args']['typeIcon']);
    }

    public static function buildingBonuses(): iterable
    {
        // card, State already built, VP for building it
        yield '#11 Gathering Hub' => [CARD_GATHERING_HUB, [CARD_RUSTED_RIGS, CARD_CONCRETE_RATS], 5];
        yield '#11 Gathering Hub, max 6' => [
            CARD_GATHERING_HUB,
            [CARD_RUSTED_RIGS, CARD_CONCRETE_RATS, CARD_REASSEMBLY_YARDS, CARD_DEADLAND_WELLS],
            6,
        ];
        yield '#12 Strip Zone' => [CARD_STRIP_ZONE, self::FIVE_GUNS, 3];
        yield '#39 Margot the Evictor, Production and bonus' => [
            CARD_MARGOT_THE_EVICTOR,
            [...self::FIVE_GUNS, ...self::FOUR_VP],
            // Guns and VP (Margot's own included): 2 each time
            4,
        ];
    }

    /** @param list<string> $state */
    #[DataProvider('buildingBonuses')]
    public function testPaysOnBuild(string $card, array $state, int $vp): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->buildAll($state);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => 3]);
        $score = $this->score(self::A);

        $this->buildFromHand(self::A, $card);

        $this->assertSame($score + $vp, $this->score(self::A));
    }

    public static function rowCards(): iterable
    {
        // card, State, VP it produces
        $actions = [CARD_KILL_TEAM, CARD_REASSEMBLY_YARDS, CARD_URBAN_SALVAGE_PROTOCOL];
        // Gun, VP, Iron, Arrow, Brick, Worker; the Feature and Production rows add nothing
        yield '#14 Old GM Facility' => [CARD_OLD_GM_FACILITY, [...$actions, CARD_GATHERING_HUB, CARD_DEADLAND_WELLS], 4];
        yield '#16 The Rust Zone' => [CARD_RUST_ZONE, [...$actions, CARD_GATHERING_HUB, CARD_DEADLAND_WELLS], 3];
        // VP from Gathering Hub only: Actions and Productions do not count
        yield '#15 Black Gold Territory' => [CARD_BLACK_GOLD_TERRITORY, [...$actions, CARD_GATHERING_HUB], 1];
    }

    /** @param list<string> $state */
    #[DataProvider('rowCards')]
    public function testCountsTheTypesOfOneRow(string $card, array $state, int $vp): void
    {
        $this->startGame(2, WRECKAGE);
        $id = $this->build(self::A, $card);
        $this->buildAll($state);

        $this->assertSame($vp, $this->product($id));
    }

    public function testAWreckedTypeIsNotCounted(): void
    {
        $this->startGame(2, WRECKAGE);
        $id = $this->build(self::A, CARD_BLACK_GOLD_TERRITORY);
        $hub = $this->build(self::A, CARD_GATHERING_HUB);
        $this->putWreckage($hub, 0);

        $this->assertSame(0, $this->product($id));
    }

    /** @param list<string> $cards */
    private function buildAll(array $cards): void
    {
        foreach ($cards as $card) {
            $this->build(self::A, $card);
        }
    }

    private function product(int $id): int
    {
        return $this->h->read(fn(): int => count(Locations::get($id)->getProduct(Players::get(self::A))));
    }
}
