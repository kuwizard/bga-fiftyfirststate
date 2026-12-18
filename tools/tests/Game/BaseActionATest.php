<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.9–10: Base Actions spend their printed Goods, gain their printed benefit, and observe their activation limit. */
final class BaseActionATest extends TestCase
{
    use PlaysTheGame;
    use TestsActionLocations;

    public static function simpleActions(): iterable
    {
        // card, spend per activation, Goods gained per activation, VP per activation, activations per round
        yield 'Abandoned Suburbs' => [CARD_ABANDONED_SUBURBS, ['brick' => 2], [], 2, 2];
        yield 'Archive' => [CARD_ARCHIVE, ['worker' => 1], [], 1, 2];
        yield 'Assembly Plant' => [CARD_ASSEMBLY_PLANT, ['worker' => 1, 'iron' => 2], [], 3, 1];
        yield 'Bioweaponry' => [CARD_BIOWEAPONRY, ['worker' => 1, 'gun' => 1], [], 2, 1];
        yield 'Clay Pit' => [CARD_CLAY_PIT, ['worker' => 1, 'brick' => 1], [], 2, 1];
        yield 'Confessor' => [CARD_CONFESSOR, ['gun' => 2], [], 2, 2];
        yield 'Convoy' => [CARD_CONVOY, ['fuel' => 1], ['arrowBlue' => 1], 0, 2];
        yield 'Deserted Colony' => [CARD_DESERTED_COLONY, ['worker' => 1], ['ammo' => 1], 0, 2];
        yield 'Gasoline Cultist' => [CARD_GASOLINE_CULTIST, ['arrowBlue' => 1], [], 1, 2];
        yield "Gasoline Drinkers' Den" => [CARD_GASOLINE_DEN, ['fuel' => 2], [], 2, 2];
        yield 'Gun Shop' => [CARD_GUN_SHOP, ['worker' => 1, 'gun' => 2], [], 3, 1];
        yield 'Gunsmith' => [CARD_GUNSMITH, ['gun' => 1], ['arrowRed' => 1], 0, 2];
        yield 'Huge Machinery' => [CARD_HUGE_MACHINERY, ['worker' => 1, 'iron' => 1], ['arrowGrey' => 3], 0, 1];
    }

    /**
     * @param array<string, int> $spend
     * @param array<string, int> $gain
     */
    #[DataProvider('simpleActions')]
    public function testSpendGainAndActivationLimit(
        string $card,
        array $spend,
        array $gain,
        int $scoreGain,
        int $activationsMax,
    ): void {
        $this->assertSimpleAction($card, $spend, $gain, $scoreGain, $activationsMax);
    }

    /** Corner Shop offers each basic Resource, and Ammo as its RB p.6 substitute, on both activations. */
    #[DataProvider('basicResourceChoices')]
    public function testCornerShopOffersEveryResourceChoice(string $resource): void
    {
        $second = self::BASIC_RESOURCE_CHOICES[
            (array_search($resource, self::BASIC_RESOURCE_CHOICES, true) + 1) % count(self::BASIC_RESOURCE_CHOICES)
        ];
        $this->assertAnyBasicResourceAction(
            CARD_CORNER_SHOP,
            ['worker' => 1],
            [],
            1,
            2,
            ['' => 1, 'worker' => 1],
            $resource,
            $second,
        );
    }

    public function testHideoutOffersEveryDealAndGainsOnePointPerDiscardedDeal(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_HIDEOUT);
        $fuelDeal = $this->toDeal(self::A, CARD_FUEL_TANK);
        $brickDeal = $this->toDeal(self::A, CARD_QUARRY);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertSame('chooseDealToLose', $this->state());
        $this->assertEqualsCanonicalizing(['fuel', 'brick'], $this->h->loadPage(self::A)['args']['resources']);
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => 'fuel']);
        $this->assertActionOutcome($id, $before, $score, $hand, [], [], 1, 1, []);
        $this->assertSame([$brickDeal], $this->deals(self::A));
        $this->assertContains($fuelDeal, $this->cardsIn(LOCATION_DISCARD));

        $this->assertSame('activateSecondTime', $this->state());
        $this->actAs(self::A, 'actActivateAgain');
        $this->assertSame('chooseDealToLose', $this->state());
        $this->assertSame(['brick'], $this->h->loadPage(self::A)['args']['resources']);
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => 'brick']);
        $this->assertActionOutcome($id, $before, $score, $hand, [], [], 2, 2, []);
        $this->assertSame([], $this->deals(self::A));
        $this->assertContains($brickDeal, $this->cardsIn(LOCATION_DISCARD));
        $this->completeActionAndCheckLimit($id, 2);
    }

    /** RB p.10: a twice-per-round Action may be declined now and used on a later turn instead. */
    public function testSecondActivationCanBeDeclinedAndUsedOnALaterTurn(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_ARCHIVE);
        $this->giveGoods(self::A, ['worker' => 2]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->assertActionOutcome($id, $before, $score, $hand, ['worker' => 1], [], 1, 1, ['worker']);
        $this->assertSame('activateSecondTime', $this->state());
        $afterFirst = $this->goods(self::A);

        $this->actAs(self::A, 'actDoNotActivateAgain');

        $this->assertSame($afterFirst, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertSame(1, $this->activatedTimes($id));
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame(self::A, $this->active());

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertActionOutcome($id, $before, $score, $hand, ['worker' => 2], [], 2, 2, ['worker', 'worker']);
        $this->completeActionAndCheckLimit($id, 2);
    }
}
