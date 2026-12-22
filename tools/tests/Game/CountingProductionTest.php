<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** #1–#4, #17–#20, #37, #45, #46: Productions that count the State (WR p.3–4). */
class CountingProductionTest extends TestCase
{
    use PlaysTheGame;

    public static function scalingCards(): iterable
    {
        yield '#1 Rusted Rigs' => [CARD_RUSTED_RIGS, 'gun', [CARD_WARLORDS_MARKET, CARD_KILL_TEAM, CARD_RICK_THE_MADMAN_DUDE]];
        yield '#2 Deadland Wells' => [CARD_DEADLAND_WELLS, 'fuel', [CARD_JIMMYS_WELLS, CARD_BURN_PLATOON, CARD_CLEAN_BURN_SOLUTIONS]];
        yield '#3 Wrecking Grounds' => [CARD_WRECKING_GROUNDS, 'iron', [CARD_EXTRACTION_POINT, CARD_TANKBUSTERS, CARD_REASSEMBLY_YARDS]];
        yield '#4 Rust Wastelands' => [CARD_RUST_WASTELANDS, 'brick', [CARD_BLEEDING_GROUND, CARD_NUKE_MESSIAH, CARD_CONCRETE_RATS]];
    }

    /**
     * WR p.3: 1, plus 1 for every 2 of the Type rounded down, the card's own included.
     * @param list<string> $others three cards of the same Type
     */
    #[DataProvider('scalingCards')]
    public function testScalesWithItsType(string $card, string $good, array $others): void
    {
        $this->startGame(2, WRECKAGE);
        $id = $this->build(self::A, $card);
        $this->assertSame([$good => 1], $this->product($id));

        foreach ([2, 2, 3] as $i => $expected) {
            $this->build(self::A, $others[$i]);
            $this->assertSame([$good => $expected], $this->product($id));
        }

        $this->putWreckage($id, 0);
        $this->assertSame([$good => 2], $this->product($id), 'A Wrecked Type does not count');
    }

    public static function thresholdCards(): iterable
    {
        yield '#17 Bleeding Ground' => [CARD_BLEEDING_GROUND, 'brick', [CARD_RUST_WASTELANDS, CARD_NUKE_MESSIAH, CARD_CONCRETE_RATS]];
        yield "#18 Warlord's Market" => [CARD_WARLORDS_MARKET, 'gun', [CARD_RUSTED_RIGS, CARD_KILL_TEAM, CARD_RICK_THE_MADMAN_DUDE]];
        yield '#19 Extraction Point' => [CARD_EXTRACTION_POINT, 'iron', [CARD_WRECKING_GROUNDS, CARD_TANKBUSTERS, CARD_REASSEMBLY_YARDS]];
        yield "#20 Jimmy's Wells" => [CARD_JIMMYS_WELLS, 'fuel', [CARD_DEADLAND_WELLS, CARD_BURN_PLATOON, CARD_CLEAN_BURN_SOLUTIONS]];
    }

    /**
     * 1 Good and 1 VP for each of the Type beyond the second.
     * @param list<string> $others three cards of the same Type
     */
    #[DataProvider('thresholdCards')]
    public function testPaysForEachOfItsTypeBeyondTheSecond(string $card, string $good, array $others): void
    {
        $this->startGame(2, WRECKAGE);
        $id = $this->build(self::A, $card);
        $this->assertSame([], $this->product($id));
        $this->build(self::A, $others[0]);
        $this->assertSame([], $this->product($id));

        $this->build(self::A, $others[1]);
        $this->assertSame([$good => 1, 'score' => 1], $this->product($id));
        $this->build(self::A, $others[2]);
        $this->assertSame([$good => 2, 'score' => 2], $this->product($id));
    }

    /** WR p.3: typeless cards, Ruins and cards with every Type Wrecked. */
    public function testRuinBrokersCountsLocationsWithNoType(): void
    {
        $this->startGame(2, WRECKAGE);
        $id = $this->build(self::A, CARD_RUIN_BROKERS);
        $arena = $this->build(self::A, CARD_ARENA);
        $this->putWreckage($arena, 0);
        $this->assertSame([], $this->product($id), 'One Type left');

        $this->putWreckage($arena, 1);
        $this->build(self::A, CARD_CHEMICAL_WASTE);
        $this->build(self::A, CARD_GUNSMITH, true);
        $this->build($this->opponent(), CARD_PILE);
        $this->assertSame(['score' => 3], $this->product($id));
    }

    public static function tokenCards(): iterable
    {
        yield '#45 Urban Breacher' => [CARD_URBAN_BREACHER, 'score'];
        yield '#46 Empty District' => [CARD_EMPTY_DISTRICT, 'brick'];
    }

    /** WR p.4: Production and Building Bonus count the tokens minus 2, each on its own. */
    #[DataProvider('tokenCards')]
    public function testBuildingPaysForTokensBeyondTheSecond(string $card, string $bonus): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->wreckBothTypes(CARD_ARENA);
        $this->wreckBothTypes(CARD_OIL_RIG);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => 2]);
        [$score, $brick] = [$this->score(self::A), $this->goods(self::A)['brick']];

        $this->buildFromHand(self::A, $card);

        $expected = $bonus === 'score' ? [$score + 4, $brick] : [$score + 2, $brick + 2];
        $this->assertSame($expected, [$this->score(self::A), $this->goods(self::A)['brick']]);
    }

    public function testPhaseTwoPaysTheCountedProduction(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_URBAN_BREACHER);
        $this->wreckBothTypes(CARD_ARENA);
        $this->wreckBothTypes(CARD_OIL_RIG);
        $score = $this->score(self::A);

        $this->toActionPhase(self::A);

        $this->assertSame($score + 2, $this->score(self::A));
    }

    /** RB p.9: the Production on Build counts the card that has just arrived. */
    public function testBuildingCountsItself(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_KILL_TEAM);
        $this->toHand(self::A, CARD_RUSTED_RIGS);
        $this->giveGoods(self::A, ['arrowGrey' => 1]);
        $gun = $this->goods(self::A)['gun'];

        $this->buildFromHand(self::A, CARD_RUSTED_RIGS);

        $this->assertSame($gun + 2, $this->goods(self::A)['gun']);
    }

    private function wreckBothTypes(string $card): void
    {
        $id = $this->build(self::A, $card);
        $this->putWreckage($id, 0);
        $this->putWreckage($id, 1);
    }

    /** @return array<string, int> what the card produces now, by name */
    private function product(int $id): array
    {
        return $this->h->read(fn(): array => array_count_values(array_map(
            ResourcesHelper::getResourceName(...),
            Locations::get($id)->getProduct(Players::get(self::A)),
        )));
    }
}
