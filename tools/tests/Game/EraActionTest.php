<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.9–10, p.19: New Era Actions spend their printed Goods and observe their activation limit. */
final class EraActionTest extends TestCase
{
    use PlaysTheGame;
    use TestsActionLocations;

    public static function simpleActions(): iterable
    {
        // card, spend per activation, Goods gained per activation, VP per activation, activations per round
        yield 'Brick Village' => [CARD_BRICK_VILLAGE, ['worker' => 1], ['brick' => 2], 0, 1];
        yield 'Builders' => [CARD_BUILDERS, ['brick' => 1], ['worker' => 1], 0, 2];
        yield 'Combat Zone' => [CARD_COMBAT_ZONE, ['worker' => 1], ['gun' => 2], 0, 1];
        yield 'Disassembly Workshop' => [CARD_DISASSEMBLY_WORKSHOP, ['worker' => 1], ['iron' => 2], 0, 1];
        yield 'Gasoline Tower' => [CARD_GASOLINE_TOWER, ['fuel' => 1], ['worker' => 1], 0, 2];
        yield 'Labor Camp' => [CARD_LABOR_CAMP, ['worker' => 1], ['worker' => 2], 0, 1];
        yield 'Ohio Cavalry' => [
            CARD_OHIO_CAVALRY,
            ['worker' => 1, 'fuel' => 1],
            ['arrowBlue' => 3],
            0,
            1,
        ];
        yield 'Oilfield' => [CARD_OILFIELD, ['worker' => 1], ['fuel' => 2], 0, 1];
        yield 'Old Settlements' => [CARD_OLD_SETTLEMENTS, ['iron' => 1], ['worker' => 1], 0, 2];
        yield 'Pickers' => [CARD_PICKERS, ['arrowBlue' => 1], ['worker' => 1], 0, 1];
        yield 'Post Office' => [CARD_POST_OFFICE, ['worker' => 1], ['arrowBlue' => 1], 0, 2];
        yield 'Preacher Of The New Era' => [
            CARD_PREACHER_OF_THE_NEW_ERA,
            ['arrowBlue' => 1],
            ['arrowRed' => 1],
            0,
            2,
        ];
        yield 'Rehabilitation Center' => [CARD_REHABILITATION_CENTER, ['arrowRed' => 1], ['worker' => 1], 0, 1];
        yield 'Secret Outpost' => [CARD_SECRET_OUTPOST, ['gun' => 1], ['worker' => 1], 0, 2];
        yield 'The Bronx Gang' => [
            CARD_THE_BRONX_GANG,
            ['worker' => 1, 'gun' => 1],
            ['arrowRed' => 3],
            0,
            1,
        ];
        yield 'Training Camp' => [CARD_TRAINING_CAMP, ['worker' => 1], ['arrowRed' => 1], 0, 2];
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
        $this->assertSimpleAction($card, $spend, $gain, $scoreGain, $activationsMax, NEW_ERA);
    }

    public static function productionManagerChoices(): iterable
    {
        yield 'School produces one worker' => [CARD_SCHOOL, ['worker' => 1]];
        yield 'Pub produces one card' => [CARD_PUB, ['card' => 1]];
    }

    /** Production Manager spends two workers to activate either owned Production Location. */
    #[DataProvider('productionManagerChoices')]
    public function testProductionManagerActivatesChosenProduction(string $chosenCard, array $gain): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_PRODUCTION_MANAGER);
        $schoolId = $this->build(self::A, CARD_SCHOOL);
        $pubId = $this->build(self::A, CARD_PUB);
        $chosenId = $chosenCard === CARD_SCHOOL ? $schoolId : $pubId;
        $this->giveGoods(self::A, ['worker' => 2]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertSame('activateProduction', $this->state());
        $this->assertEqualsCanonicalizing(
            [$schoolId => false, $pubId => true],
            $this->h->loadPage(self::A)['args']['locations'],
        );
        $this->actAs(self::A, 'actActivateProduction', ['id' => $chosenId]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['worker' => 2],
            $gain,
            0,
            1,
            ['worker', 'worker'],
        );
        $this->completeActionAndCheckLimit($id, 1);
    }

    public function testProductionManagerChoiceCanBeCancelledBeforeAnythingIsSpent(): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_PRODUCTION_MANAGER);
        $schoolId = $this->build(self::A, CARD_SCHOOL);
        $this->giveGoods(self::A, ['worker' => 2]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->assertSame('activateProduction', $this->state());
        $this->actAs(self::A, 'actUndo');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame($score, $this->score(self::A));
        $this->assertCount($hand, $this->hand(self::A));
        $this->assertSame(0, $this->activatedTimes($id));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->actAs(self::A, 'actActivateProduction', ['id' => $schoolId]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['worker' => 2],
            ['worker' => 1],
            0,
            1,
            ['worker', 'worker'],
        );
        $this->completeActionAndCheckLimit($id, 1);
    }

    /** RB p.10: a twice-per-round Action may be declined now and used on a later turn instead. */
    public function testSecondActivationCanBeDeclinedAndUsedOnALaterTurn(): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_BUILDERS);
        $this->giveGoods(self::A, ['brick' => 2]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['brick' => 1],
            ['worker' => 1],
            0,
            1,
            ['brick'],
        );
        $this->assertSame('activateSecondTime', $this->state());
        $afterFirst = $this->goods(self::A);

        $this->actAs(self::A, 'actDoNotActivateAgain');

        $this->assertSame($afterFirst, $this->goods(self::A));
        $this->assertSame($score, $this->score(self::A));
        $this->assertSame(1, $this->activatedTimes($id));
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame(self::A, $this->active());

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['brick' => 2],
            ['worker' => 2],
            0,
            2,
            ['brick', 'brick'],
        );
        $this->completeActionAndCheckLimit($id, 2);
    }
}
