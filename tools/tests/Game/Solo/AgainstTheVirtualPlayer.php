<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use BgaTools\Harness\Harness;

/**
 * For a subclass of a card test: every test of it again on a solo table, with the Virtual Player for player B.
 * It takes its real turns. A test about what B owns or does is overridden with what RB p.13 says instead.
 */
trait AgainstTheVirtualPlayer
{
    protected function startGame(
        int $players,
        int $option = NEW_ERA,
        int $seed = 1,
        string $stopAt = 'phaseOneLookoutChoose',
        string $environment = 'prod',
        ?int $opponent = null,
    ): Harness {
        return parent::startGame(1, $option, $seed, $stopAt, $environment, $opponent ?? SOLO_STANDARD);
    }

    /** The Lookout may have dealt A the only copy already. */
    protected function toHand(int $pId, string $card): int
    {
        $this->arranged(function () use ($pId, $card): void {
            foreach (Locations::getHand($pId) as $held) {
                if ($held->getType() === $card) {
                    Locations::move($held->getId(), LOCATION_DISCARD);
                }
            }
        });

        return parent::toHand($pId, $card);
    }

    /** It has had its turn by the time A may act. */
    protected function otherPlayerPasses(): void
    {
        $this->assertSame(self::A, $this->active());
    }

    protected function opponent(): int
    {
        return VIRTUAL_PLAYER_ID;
    }

    protected function markOpponentAsPassed(): void
    {
        $this->arranged(fn() => Globals::setVpPassed(true));
    }

    protected function assertTurnPassedOn(): void
    {
        $this->assertSame(self::A, $this->active());
        $this->assertGreaterThan(0, $this->h->read(VirtualPlayer::getScore(...)), 'It has claimed a Connection');
    }

    /**
     * RB p.13: "the Virtual Player gains 1 [VP] instead of a [worker]". Once a round, as any (RB p.10).
     *
     * @param array<string, int> $product
     */
    protected function assertItsOpenProduction(string $card, array $product, int $option): void
    {
        $this->startGame(1, $option);
        $this->toActionPhase(self::A);
        $id = $this->build(VIRTUAL_PLAYER_ID, $card);
        $this->giveGoods(self::A, ['worker' => 1]);
        $expected = $this->goods(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected['worker']--;
        foreach ($product as $name => $amount) {
            if ($name !== 'card') {
                $expected[$name] += $amount;
            }
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertCount($hand + ($product['card'] ?? 0), $this->hand(self::A));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($id)->isActivatable()));
        // A drawn card ends the turn at once: its own turn has then added the 2 VP of a Connection
        $turnIsOver = $this->state() !== 'confirmTurnEnd';
        $this->assertSame(isset($product['card']), $turnIsOver);
        $this->assertSame($turnIsOver ? 3 : 1, $this->h->read(VirtualPlayer::getScore(...)));

        if (!$turnIsOver) {
            $this->actAs(self::A, 'actConfirmTurnEnd');
        }
        $this->giveGoods(self::A, ['worker' => 1]);
        $this->assertActionRefused(self::A, 'actUseOtherPlayerLocation', ['id' => $id], 'is not one you can make');
    }
}
