<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\TestCase;

/** #6, #7, #13, #22–#24, #27, #29, #48, #49: triggers and simple cards. */
class TriggerCardTest extends TestCase
{
    use PlaysTheGame;

    /** #6: 1 worker for 1 card, twice. */
    public function testRuinRaiderDrawsTwice(): void
    {
        $this->toTable();
        $id = $this->build(self::A, CARD_RUIN_RAIDER);
        $this->giveGoods(self::A, ['worker' => 2]);
        $before = $this->goods(self::A)['worker'];
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->payAll();
        $this->assertSame('activateSecondTime', $this->state());
        $this->actAs(self::A, 'actActivateAgain');
        $this->payAll();

        $this->assertCount($hand + 2, $this->hand(self::A));
        $this->assertSame($before - 2, $this->goods(self::A)['worker']);
    }

    /** #7: any 2 of the main Goods, mixed or not. */
    public function testMapTraderTakesTwoGoodsForACard(): void
    {
        $this->toTable();
        $id = $this->build(self::A, CARD_MAP_TRADER);
        $this->giveGoods(self::A, ['gun' => 1, 'brick' => 1]);
        $before = $this->goods(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        for ($i = 0; $i < 5 && in_array($this->state(), ['chooseResourceToSpend', 'chooseResourceSource'], true); $i++) {
            if ($this->state() === 'chooseResourceSource') {
                $this->payFromFirstSource();
                continue;
            }
            $resources = $this->h->loadPage(self::A)['args']['resources'];
            foreach ($resources as $name) {
                $this->assertGreaterThan(0, $this->goods(self::A)[$name], "{$name} is offered but not held");
            }
            $this->actAs(self::A, 'actChooseResourceToSpend', ['resourceName' => array_values($resources)[0]]);
        }

        $after = $this->goods(self::A);
        $spent = array_sum(array_map(fn(string $name) => $before[$name] - $after[$name], ['gun', 'iron', 'brick', 'fuel']));
        $this->assertSame(2, $spent);
        $this->assertCount($hand + 1, $this->hand(self::A));
    }

    /** #29: 2 iron for 2 grey contacts. */
    public function testNorthTrainTradesIronForContacts(): void
    {
        $this->toTable();
        $id = $this->build(self::A, CARD_NORTH_TRAIN);
        $this->giveGoods(self::A, ['iron' => 2]);
        $before = $this->goods(self::A);

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->payAll();

        $after = $this->goods(self::A);
        $this->assertSame([2, 2], [$before['iron'] - $after['iron'], $after['arrowGrey'] - $before['arrowGrey']]);
    }

    /** #22–#24, #48: the Building Bonus. */
    public function testTypelessFeaturesGiveTheirBuildingBonus(): void
    {
        $bonuses = [
            CARD_CHEMICAL_WASTE => ['worker', 1],
            CARD_EMPTY_LOT => ['worker', 1],
            CARD_THE_CRATER => ['worker', 1],
            CARD_PILE => ['brick', 2],
        ];
        $this->toTable();
        foreach ($bonuses as $card => [$name, $amount]) {
            $before = $this->goods(self::A)[$name];
            $this->buildIt($card);
            $this->assertSame($before + $amount, $this->goods(self::A)[$name], $card);
            $this->nextTurn();
        }
    }

    /** #13: 1 VP for each Wreck its owner makes. */
    public function testMilitaryDistrictScoresEachWreck(): void
    {
        $this->toTable();
        $id = $this->build(self::A, CARD_MILITARY_DISTRICT);
        $score = $this->score(self::A);

        $this->toWreckPick('own');
        $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $id, 'position' => 0]);

        $this->assertSame($score + 1, $this->score(self::A));
    }

    /** #27, `[H9]`, `[H13]`: its Building Bonus alone on arrival, then 2 workers for each new Type. */
    public function testRecruitmentOfficeGainsForANewTypeOnly(): void
    {
        $this->toTable();
        $workers = $this->goods(self::A)['worker'];
        $this->buildIt(CARD_RECRUITMENT_OFFICE);
        $this->assertSame($workers + 2, $this->goods(self::A)['worker']);
        $this->nextTurn();

        // Church Type: new
        $workers = $this->goods(self::A)['worker'];
        $this->buildIt(CARD_CHURCH);
        $this->assertSame($workers + 2, $this->goods(self::A)['worker']);
        $this->nextTurn();

        // Nothing typeless is a new Type
        $workers = $this->goods(self::A)['worker'];
        $this->buildIt(CARD_PILE);
        $this->assertSame($workers, $this->goods(self::A)['worker']);
    }

    /** `[H9]`: a Wrecked Type is not in the State any more. */
    public function testAWreckedTypeCountsAsNewAgain(): void
    {
        $this->toTable();
        $this->build(self::A, CARD_RECRUITMENT_OFFICE);
        $this->putWreckage($this->build(self::A, CARD_CHURCH), 0);
        $workers = $this->goods(self::A)['worker'];

        $this->buildIt(CARD_CHURCH);

        $this->assertSame($workers + 2, $this->goods(self::A)['worker']);
    }

    /** `[H9]`: on a Develop the replaced Location has left, so its Types don't count. */
    public function testDevelopingCountsAsBuilding(): void
    {
        $this->toTable();
        $this->build(self::A, CARD_RECRUITMENT_OFFICE);
        $old = $this->build(self::A, CARD_CHURCH);
        $id = $this->toHand(self::A, CARD_CHURCH);
        $this->giveGoods(self::A, ['brick' => 1]);
        $workers = $this->goods(self::A)['worker'];

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $id]);
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        $this->payAll();

        $this->assertSame($workers + 2, $this->goods(self::A)['worker']);
    }

    /** #49: a grey contact. */
    public function testProsperityPlannerOffersAContact(): void
    {
        $this->toTable();
        $planner = $this->build(self::A, CARD_PROSPERITY_PLANNER);
        $this->buildIt(CARD_CHURCH);

        $this->assertSame('chooseGain', $this->state());
        $args = $this->h->loadPage(self::A)['args'];
        $this->assertSame([['card', 'arrowGrey'], $planner], [array_values($args['resources']), $args['source']]);
        $contacts = $this->goods(self::A)['arrowGrey'];
        $this->actAs(self::A, 'actChooseGain', ['resourceName' => 'arrowGrey']);

        $this->assertSame($contacts + 1, $this->goods(self::A)['arrowGrey']);
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** #49: a card ends the turn by itself, as any draw does. */
    public function testProsperityPlannerOffersACard(): void
    {
        $this->toTable();
        $this->build(self::A, CARD_PROSPERITY_PLANNER);
        $this->buildIt(CARD_CHURCH);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actChooseGain', ['resourceName' => 'card']);
        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertTurnPassedOn();
    }

    /** `[H13]`: not for itself, and not without a new Type. */
    public function testProsperityPlannerStaysQuiet(): void
    {
        $this->toTable();
        $this->buildIt(CARD_PROSPERITY_PLANNER);
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->nextTurn();

        $this->buildIt(CARD_PILE);
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function toTable(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
    }

    private function nextTurn(): void
    {
        $this->actAs(self::A, 'actConfirmTurnEnd');
        // B passes once, and is out of the round from then on
        if ($this->active() === self::B) {
            $this->actAs(self::B, 'actActionPass');
        }
        $this->assertSame(['phaseThreeAction', self::A], [$this->state(), $this->active()]);
    }

    private function buildIt(string $card): void
    {
        $id = $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => 3]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');
        $this->payAll();
    }

    private function payAll(): void
    {
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
    }
}
