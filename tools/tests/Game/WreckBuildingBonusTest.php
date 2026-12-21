<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** WR p.4, `[H6]`, `[H7]`: Building Bonuses that Wreck (#38, #47). */
final class WreckBuildingBonusTest extends TestCase
{
    use PlaysTheGame;

    /** #38: the builder splits the 3 Wrecks freely, one token per Type icon. */
    public function testExplosivesStockSplitsItsThreeWrecks(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $theirs = $this->build(self::B, CARD_ARENA);
        $id = $this->buildIt(CARD_EXPLOSIVES_STOCK);

        $this->assertSame(['any', 3, $id], $this->pick());
        $this->wreckOn($mine, 0);
        $this->assertSame(['any', 2, $id], $this->pick());
        $this->wreckOn($theirs, 0);
        $log = $this->wreckOn($theirs, 1);

        $this->assertStringContainsString('Wrecks the', implode(' ', array_column($log, 'log')));
        $this->assertSame([[0], [0, 1]], [$this->wrecked($mine), $this->wrecked($theirs)]);
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->assertSame(self::B, $this->active());
    }

    /** `[H6]`: mandatory only while targets exist. */
    public function testExplosivesStockStopsWithoutATarget(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->buildIt(CARD_EXPLOSIVES_STOCK);

        // Its own Type is the only one in play
        $this->wreckOn($id, 0);

        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** #47: 2 in opponents' States, then 1 of the builder's, then the card. */
    public function testCultOfMadnessDrawsAfterTheLastWreck(): void
    {
        $this->startGame(3, WRECKAGE);
        $this->toActionPhase(self::A);
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $b = $this->build(self::B, CARD_SCRAP_METAL);
        $c = $this->build(self::C, CARD_ARENA);
        $id = $this->buildIt(CARD_CULT_OF_MADNESS);
        $hand = count($this->hand(self::A));

        $this->assertSame(['opponent', 3, $id], $this->pick());
        $this->wreckOn($b, 0);
        $this->assertSame(['opponent', 2, $id], $this->pick());
        $this->wreckOn($c, 0);
        $this->assertSame(['own', 1, $id], $this->pick());
        $this->assertCount($hand, $this->hand(self::A));
        $log = $this->wreckOn($mine, 0);

        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertStringContainsString('has a building bonus', implode(' ', array_column($log, 'log')));
        // The draw ends the turn by itself
        $this->assertNotSame('confirmTurnEnd', $this->state());
        $this->assertSame(self::B, $this->active());
    }

    /** `[H7]`: a Wreck with no target is skipped, the card still comes. */
    public function testCultOfMadnessSkipsWhatItCannotWreck(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->arranged(fn() => Players::get(self::B)->markAsPassed());
        $id = $this->buildIt(CARD_CULT_OF_MADNESS);
        $hand = count($this->hand(self::A));

        $this->assertSame(['own', 1, $id], $this->pick());
        $this->wreckOn($id, 0);

        $this->assertCount($hand + 1, $this->hand(self::A));
    }

    /** RB p.9: a Develop gives the Building Bonus too. */
    public function testDevelopingIntoItWrecksToo(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_CHURCH);
        $theirs = $this->build(self::B, CARD_ARENA);
        $id = $this->toHand(self::A, CARD_EXPLOSIVES_STOCK);
        $this->giveGoods(self::A, ['brick' => 1]);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $id]);
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame(['any', 3, $id], $this->pick());
        $this->wreckOn($theirs, 0);
    }

    /** Puts the card in hand and Builds it, as far as the first Wreck pick. */
    private function buildIt(string $card): int
    {
        $id = $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => 2]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        return $id;
    }

    /** @return array{0: string, 1: int, 2: int} */
    private function pick(): array
    {
        $this->assertSame('chooseWreckTarget', $this->state());
        $args = $this->h->loadPage(self::A)['args'];

        return [$args['scope'], $args['remaining'], $args['source']];
    }

    private function wreckOn(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    /** @return int[] */
    private function wrecked(int $id): array
    {
        return $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions());
    }
}
