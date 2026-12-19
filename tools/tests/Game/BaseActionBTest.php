<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.9–10: the remaining Base Actions, including Deals and stealing. */
final class BaseActionBTest extends TestCase
{
    use PlaysTheGame;
    use TestsActionLocations;

    public static function simpleActions(): iterable
    {
        // card, spend per activation, Goods gained per activation, VP per activation, activations per round
        yield 'Motel' => [CARD_MOTEL, ['worker' => 1], ['card' => 1], 0, 2];
        yield 'Oilmen Fortress' => [CARD_OILMEN_FORTRESS, ['worker' => 1, 'fuel' => 2], [], 3, 1];
        yield 'Oil Trader' => [CARD_OIL_TRADER, ['fuel' => 1], [], 1, 2];
        yield 'Radioactive Fuel' => [CARD_RADIOACTIVE_FUEL, ['worker' => 1, 'fuel' => 1], [], 2, 1];
        yield 'Rubble Trader' => [CARD_RUBBLE_TRADER, ['brick' => 1], [], 1, 2];
        yield 'Scrap Trader' => [CARD_SCRAP_TRADER, ['iron' => 1], [], 1, 2];
        yield 'Shadow' => [CARD_SHADOW, ['arrowRed' => 1], [], 1, 2];
        yield 'Shelter' => [CARD_SHELTER, ['iron' => 2], [], 2, 2];
        // [H1] The publisher's card omits "May be activated twice", superseding the old RB p.12 example.
        yield 'Shipwreck' => [CARD_SHIPWRECK, ['worker' => 1, 'iron' => 1], [], 2, 1];
        yield 'Skyscraper' => [CARD_SKYSCRAPER, ['worker' => 1, 'brick' => 2], [], 3, 1];
        yield 'Weapon Trader' => [CARD_WEAPON_TRADER, ['gun' => 1], [], 1, 2];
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

    /** Merc Outpost turns any basic Resource, or Ammo under RB p.6, into two workers. */
    #[DataProvider('basicResourceChoices')]
    public function testMercOutpostOffersEveryResourceChoice(string $resource): void
    {
        $this->assertAnyBasicResourceAction(
            CARD_MERC_OUTPOST,
            [],
            ['worker' => 2],
            0,
            1,
            ['' => 1],
            $resource,
            $resource,
        );
    }

    public static function negotiatorDeals(): iterable
    {
        yield 'fuel Deal' => ['fuel', CARD_FUEL_TANK, CARD_QUARRY];
        yield 'brick Deal' => ['brick', CARD_QUARRY, CARD_FUEL_TANK];
    }

    #[DataProvider('negotiatorDeals')]
    public function testNegotiatorSpendsWorkerAndChosenDeal(string $resource, string $deal, string $otherDeal): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_NEGOTIATOR);
        $dealId = $this->toDeal(self::A, $deal);
        $otherId = $this->toDeal(self::A, $otherDeal);
        $this->giveGoods(self::A, ['worker' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertSame('chooseDealToLose', $this->state());
        $this->assertEqualsCanonicalizing(['fuel', 'brick'], $this->h->loadPage(self::A)['args']['resources']);
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => $resource]);
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['worker' => 1],
            [],
            2,
            1,
            ['worker'],
        );
        $this->assertSame([$otherId], $this->deals(self::A));
        $this->assertContains($dealId, $this->cardsIn(LOCATION_DISCARD));
        $this->completeActionAndCheckLimit($id, 1);
    }

    /** Thieves Caravan can choose any opponent, then any of their four basic Resources; Ammo is not stealable. */
    #[DataProvider('stealableResourceChoices')]
    public function testThievesCaravanStealsEveryPrintedResource(string $resource): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_THIEVES_CARAVAN);
        $this->giveGoods(self::A, ['worker' => 4]);
        foreach ([self::B, self::C] as $victim) {
            $this->giveGoods($victim, ['fuel' => 1, 'gun' => 1, 'iron' => 1, 'brick' => 1, 'ammo' => 1]);
        }
        $before = $this->goods(self::A);
        $victimBefore = [self::B => $this->goods(self::B), self::C => $this->goods(self::C)];
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertSame('choosePlayerToSteal', $this->state());
        $players = $this->h->loadPage(self::A)['args']['players'];
        $this->assertEqualsCanonicalizing([self::B, self::C], array_column($players, 'playerId'));
        foreach ($players as $player) {
            $this->assertEqualsCanonicalizing(['fuel', 'gun', 'iron', 'brick'], $player['resources']);
        }
        $this->actAs(self::A, 'actChoosePlayerAndResourceToSteal', ['resource' => $resource, 'pId' => self::B]);
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['worker' => 2],
            [$resource => 1],
            0,
            1,
            ['worker', 'worker'],
        );
        $expectedVictim = $victimBefore[self::B];
        $expectedVictim[$resource]--;
        $this->assertSame($expectedVictim, $this->goods(self::B));

        $second = ['fuel' => 'gun', 'gun' => 'iron', 'iron' => 'brick', 'brick' => 'fuel', 'ammo' => 'gun'][$resource];
        $this->assertSame('activateSecondTime', $this->state());
        $this->actAs(self::A, 'actActivateAgain');
        $this->assertSame('choosePlayerToSteal', $this->state());
        $this->actAs(self::A, 'actChoosePlayerToSteal', ['pId' => self::C]);
        $this->assertSame('chooseResourceToSteal', $this->state());
        $this->assertSame(self::C, $this->h->loadPage(self::A)['args']['playerId']);
        $this->assertEqualsCanonicalizing(
            ['fuel', 'gun', 'iron', 'brick'],
            $this->h->loadPage(self::A)['args']['resources'],
        );
        $this->actAs(self::A, 'actChooseResourceToSteal', ['resourceName' => $second]);
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            ['worker' => 4],
            [$resource => 1, $second => 1],
            0,
            2,
            ['worker', 'worker', 'worker', 'worker'],
        );
        $expectedVictim = $victimBefore[self::C];
        $expectedVictim[$second]--;
        $this->assertSame($expectedVictim, $this->goods(self::C));
        $this->completeActionAndCheckLimit($id, 2, [self::B, self::C]);
    }
}
