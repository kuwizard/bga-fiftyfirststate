<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** RB p.12: the last Action phase, final Location scoring, ties and table progression. */
final class EndGameTest extends TestCase
{
    use PlaysTheGame;

    /** Reaching 25 during an Action lets every other player finish the phase; Cleanup is skipped. */
    public function testThresholdDuringActionFinishesThePhaseAndSkipsCleanup(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_ARCHIVE);
        $this->giveGoods(self::A, ['worker' => 1, 'fuel' => 2]);
        $this->giveScore(self::A, 24);

        $this->activateArchiveOnce(self::A);

        $this->assertSame(25, $this->score(self::A));
        $this->assertTrue($this->h->read(fn(): bool => Globals::isLastRound()));
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $goodsBeforeEnd = $this->goods(self::A);

        $this->actAs(self::B, 'actActionPass');
        $this->assertSame(self::A, $this->active(), 'The player who triggered the end may act again before passing');
        $notifications = $this->actAs(self::A, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(26, $this->score(self::A), 'Archive is worth 1 VP; no Cleanup intervened');
        $this->assertSame($goodsBeforeEnd, $this->goods(self::A), 'Cleanup did not discard Goods');
        $this->assertFalse($this->h->read(fn(): bool => Globals::isLastRound()));
        $this->assertNotEmpty(array_filter(
            $notifications,
            static fn(array $notification): bool => $notification['type'] === 'message'
                && $notification['log'] === '{highlight}Phase 4: Cleanup is skipped...',
        ));
    }

    /** Museum's printed Deal gives 1 VP: reaching 25 in Production still leaves a normal Action phase. */
    public function testThresholdDuringProductionStillPlaysTheActionPhase(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->build(self::A, CARD_ARCHIVE);
        $this->toDeal(self::A, CARD_MUSEUM);
        $this->giveScore(self::A, 24);

        $this->toActionPhase(self::A);

        $this->assertSame(25, $this->score(self::A));
        $this->assertTrue($this->h->read(fn(): bool => Globals::isLastRound()));
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());

        $this->activateArchiveOnce(self::A);
        $this->assertSame(26, $this->score(self::A));
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $this->actAs(self::A, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(27, $this->score(self::A), 'The built Archive adds its 1 Location VP');
    }

    /**
     * RB p.12: 1 VP per non-Ruined Location; equal scores use total Goods, then Locations, then share.
     * Exact auxiliary scores below are Goods concatenated with the two-digit Location count.
     */
    public function testFinalLocationScoringAndBothTieBreakers(): void
    {
        $this->startGame(4, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_PUB);
        $this->build(self::A, CARD_SCHOOL, ruined: true);
        foreach ([CARD_ARENA, CARD_FUEL_TANK] as $card) {
            $this->build(self::B, $card);
        }
        foreach ([self::C, self::D] as $pId) {
            foreach ([CARD_CHURCH, CARD_CLAY_PIT, CARD_CORNER_SHOP] as $card) {
                $this->build($pId, $card);
            }
        }
        $this->arranged(function (): void {
            foreach ($this->playerIds(4) as $pId) {
                Players::removeAllResources($pId);
                Locations::moveAllInLocation([LOCATION_HAND, $pId], LOCATION_DISCARD);
            }
            foreach ([self::A => 25, self::B => 24, self::C => 23, self::D => 23] as $pId => $score) {
                Players::get($pId)->increaseResource(RESOURCE_VP, $score);
            }
            foreach ([self::A => 6, self::B => 5, self::C => 6, self::D => 6] as $pId => $goods) {
                Players::get($pId)->increaseResource(RESOURCE_FUEL, $goods);
            }
        });

        foreach ($this->playerIds(4) as $pId) {
            $this->actAs($pId, 'actActionPass');
        }

        $this->assertSame('gameEnd', $this->state());
        foreach ($this->playerIds(4) as $pId) {
            $this->assertSame(26, $this->score($pId));
        }
        $this->assertSame(601, $this->scoreAux(self::A), '6 Goods, 1 Location; the Ruin scores nothing');
        $this->assertSame(502, $this->scoreAux(self::B), '5 Goods lose to 6 before Locations are considered');
        $this->assertSame(603, $this->scoreAux(self::C), 'With Goods tied, 3 Locations beat 1');
        $this->assertSame(603, $this->scoreAux(self::D), 'Equal Goods and Locations remain tied');
        $this->assertSame(6, $this->goods(self::A)['fuel'], 'Goods survive for the tie-breaker');
    }

    public function testGameProgressionFromSetupToEnd(): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'discardCardsGameStart');
        $this->assertSame(0, $this->progression());

        $this->answerUntil('phaseOneLookoutChoose');
        $this->assertSame(1, $this->progression());

        $this->toActionPhase(self::A);
        $this->assertSame(2, $this->progression());
        $this->giveScore(self::A, 5);
        $this->assertSame(20, $this->progression());
        $this->giveScore(self::A, 20);
        $this->assertSame(99, $this->progression());

        $this->actAs(self::A, 'actActionPass');
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(100, $this->progression());
    }

    private function activateArchiveOnce(int $pId): void
    {
        $archive = $this->h->read(fn(): int => Players::get($pId)->getBoard()
            ->filter(static fn($location): bool => $location->getType() === CARD_ARCHIVE)
            ->first()
            ->getId());
        $this->actAs($pId, 'actActivateLocation', ['id' => $archive]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->assertSame('activateSecondTime', $this->state());
        $this->actAs($pId, 'actDoNotActivateAgain');
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function giveScore(int $pId, int $amount): void
    {
        $this->arranged(fn() => Players::get($pId)->increaseResource(RESOURCE_VP, $amount));
    }

    private function scoreAux(int $pId): int
    {
        return $this->h->read(fn(Game $game): int => (int) $game->getUniqueValueFromDB(
            "SELECT player_score_aux FROM player WHERE player_id = {$pId}",
        ));
    }

    private function progression(): int|float
    {
        return $this->h->read(fn(Game $game): int|float => $game->getGameProgression());
    }
}
