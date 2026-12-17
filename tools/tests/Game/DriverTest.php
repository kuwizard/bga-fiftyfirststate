<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** {@see PlaysTheGame} does what its names say: later tests stand on it. */
final class DriverTest extends TestCase
{
    use PlaysTheGame;

    public function testToActionPhaseStartsTheGivenPlayersTurnAfterProduction(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::B);

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertSame([], $this->lookout());
        $this->assertTrue($this->stack()[0]['suspended']);
        foreach ([self::A, self::B] as $pId) {
            $this->assertSame(3, $this->goods($pId)['worker']);
            $this->assertCount(5, $this->hand($pId));
        }
    }

    public function testArrangersPutCardsAndGoodsWhereAsked(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);

        $held = $this->toHand(self::A, CARD_CLAY_PIT);
        $second = $this->toHand(self::A, CARD_CLAY_PIT);
        $built = $this->build(self::A, CARD_SHELTER, defended: true);
        $ruin = $this->build(self::B, CARD_CHURCH, ruined: true);
        $deal = $this->toDeal(self::B, CARD_QUARRY);
        $fuel = $this->goods(self::A)['fuel'];
        $this->giveGoods(self::A, ['fuel' => 2]);
        $this->deckTop([CARD_MOTEL, CARD_PUB]);

        $this->assertNotSame($held, $second);
        $this->assertContains($held, $this->hand(self::A));
        $this->assertContains($second, $this->hand(self::A));
        $this->assertSame([$built], $this->board(self::A));
        $this->assertSame([$ruin], $this->board(self::B));
        $this->assertSame([$deal], $this->deals(self::B));
        $this->assertSame($fuel + 2, $this->goods(self::A)['fuel']);
        $this->assertTrue($this->h->read(fn() => Locations::get($built)->isDefended()));
        $this->assertTrue($this->h->read(fn() => Locations::get($ruin)->isRuined()));
        $drawn = $this->h->read(fn() => Players::get(self::A)->drawCards(2)->map(fn($card) => $card->getType())->toArray());
        $this->assertEqualsCanonicalizing([CARD_MOTEL, CARD_PUB], array_values($drawn));
    }

    public function testACardWithNoCopyLeftThrows(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->expectException(\LogicException::class);
        for ($i = 0; $i < 20; $i++) {
            $this->toHand(self::A, CARD_CLAY_PIT);
        }
    }

    public function testSetFactionSwapsWithTheHolder(): void
    {
        $this->startGame(2, BASE_GAME);
        $faction = fn(int $pId): int => $this->h->read(fn() => Players::get($pId)->getFaction());
        [$a, $b] = [$faction(self::A), $faction(self::B)];
        $free = array_values(array_diff(
            [FACTION_NEW_YORK, FACTION_APPALACHIAN, FACTION_MUTANTS, FACTION_MERCHANTS],
            [$a, $b],
        ))[0];

        $this->setFaction(self::A, $b);
        $this->assertSame([$b, $a], [$faction(self::A), $faction(self::B)]);

        $this->setFaction(self::A, $free);
        $this->assertSame([$free, $a], [$faction(self::A), $faction(self::B)]);
        $this->toActionPhase(self::A);
        $this->giveGoods(self::A, ['iron' => 2, 'gun' => 1, 'fuel' => 2]);
        $this->assertCount(3, $this->h->read(fn() => Players::get(self::A)->getAvailableFactionActions()));
    }

    public function testBuildFromHandPaysAndEndsTheTurn(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        // Two sources for the arrows, so the payment asks
        $this->giveGoods(self::A, ['arrowUni' => 2]);
        $before = $this->goods(self::A);

        $this->assertSame($card, $this->buildFromHand(self::A, CARD_CLAY_PIT));

        $this->assertSame([$card], $this->board(self::A));
        $this->assertNotSame($before, $this->goods(self::A));
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
    }

    public function testResetTurnKeepsWhatWasArranged(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        // Distance 2, and Production gave one arrow
        $this->giveGoods(self::A, ['arrowGrey' => 1]);
        $goods = $this->goods(self::A);

        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->actAs(self::A, 'actLocationBuild');
        $this->assertSame([$card], $this->board(self::A));
        $this->actAs(self::A, 'actResetTurn');

        $this->assertContains($card, $this->hand(self::A));
        $this->assertSame($goods, $this->goods(self::A));
    }

    public function testAnswerUntilPlaysIntoTheNextRound(): void
    {
        $this->startGame(3, NEW_ERA, stopAt: 'phaseThreeAction');
        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame(self::B, $this->active());
        $this->assertCount(4, $this->lookout());
    }
}
