<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.11 and p.18 FAQ: taking and playing a Connection are Actions on two separate turns. */
final class ConnectionTest extends TestCase
{
    use PlaysTheGame;

    public static function connectionCards(): iterable
    {
        yield 'Junk Train' => [
            CONNECTION_JUNK_TRAIN,
            LOCATION_CONNECTIONS_BLUE_FLIPPED,
            LOCATION_CONNECTIONS_BLUE_DISCARD,
            [],
            ['arrowBlue' => 3],
        ];
        yield 'Merchants' => [
            CONNECTION_MERCHANTS,
            LOCATION_CONNECTIONS_BLUE_FLIPPED,
            LOCATION_CONNECTIONS_BLUE_DISCARD,
            [],
            ['arrowBlue' => 2],
        ];
        yield 'Punks' => [
            CONNECTION_PUNKS,
            LOCATION_CONNECTIONS_RED_FLIPPED,
            LOCATION_CONNECTIONS_RED_DISCARD,
            [],
            ['arrowRed' => 2],
        ];
        yield 'Thugs' => [
            CONNECTION_THUGS,
            LOCATION_CONNECTIONS_RED_FLIPPED,
            LOCATION_CONNECTIONS_RED_DISCARD,
            ['gun' => 1],
            ['arrowRed' => 3],
        ];
    }

    /**
     * Card faces give the printed cost and Goods. RB p.11: taking costs 2 Workers; RB p.18 FAQ:
     * "Can I play a Connection card on the same turn that I gain it? No, you need two separate turns".
     *
     * @param array<string, int> $spend
     * @param array<string, int> $gain
     */
    #[DataProvider('connectionCards')]
    public function testTakeForTwoWorkersThenPlayOnANextTurn(
        string $type,
        string $flipped,
        string $discard,
        array $spend,
        array $gain,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->faceUp($type, $flipped);
        $this->giveGoods(self::A, ['worker' => 2, ...$spend]);
        $before = $this->goods(self::A);
        $this->assertContains($id, $this->h->loadPage(self::A)['args']['connectionsToTake']);

        $this->actAs(self::A, 'actTakeConnection', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $afterTaking = $before;
        $afterTaking['worker'] -= 2;
        $this->assertSame($afterTaking, $this->goods(self::A));
        $this->assertSame(LOCATION_HAND . '_' . self::A, $this->h->read(
            fn(): string => Connections::getLocation($id),
        ));
        $this->assertSame('confirmTurnEnd', $this->state());

        // The turn has not ended yet: playing now is refused, not merely hidden by the client.
        $this->assertActionRefused(
            self::A,
            'actPlayConnection',
            ['id' => $id],
            'actPlayConnection is not an action of state confirmTurnEnd',
        );
        $this->assertSame($afterTaking, $this->goods(self::A));

        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame(self::A, $this->active());
        $this->assertContains($id, $this->h->loadPage(self::A)['args']['_private']['connectionsToPlay']);

        $this->actAs(self::A, 'actPlayConnection', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected = $afterTaking;
        foreach ($spend as $resource => $amount) {
            $expected[$resource] -= $amount;
        }
        foreach ($gain as $resource => $amount) {
            $expected[$resource] += $amount;
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($discard, $this->h->read(fn(): string => Connections::getLocation($id)));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** RB p.11: "Discard all face-up Connection cards that were not taken in the round". */
    public function testUntakenFaceUpConnectionsAreDiscardedInCleanup(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $shown = $this->h->read(fn(): array => [
            LOCATION_CONNECTIONS_BLUE_DISCARD => array_values(
                Connections::getInLocation(LOCATION_CONNECTIONS_BLUE_FLIPPED)->getIds(),
            ),
            LOCATION_CONNECTIONS_RED_DISCARD => array_values(
                Connections::getInLocation(LOCATION_CONNECTIONS_RED_FLIPPED)->getIds(),
            ),
        ]);

        $this->answerUntil('phaseOneLookoutChoose');

        foreach ($shown as $discard => $ids) {
            $this->assertNotSame([], $ids);
            $inDiscard = $this->h->read(fn(): array => array_values(
                Connections::getInLocation($discard)->getIds(),
            ));
            foreach ($ids as $id) {
                $this->assertContains($id, $inDiscard);
                $this->assertSame($discard, $this->h->read(fn(): string => Connections::getLocation($id)));
            }
        }
    }

    private function faceUp(string $type, string $flipped): int
    {
        $id = $this->h->read(fn(): int => Connections::getAll()
            ->filter(static fn($connection): bool => $connection->getType() === $type)
            ->first()
            ->getId());
        $discard = $flipped === LOCATION_CONNECTIONS_BLUE_FLIPPED
            ? LOCATION_CONNECTIONS_BLUE_DISCARD
            : LOCATION_CONNECTIONS_RED_DISCARD;
        $this->arranged(function () use ($id, $flipped, $discard): void {
            Connections::moveAllInLocation($flipped, $discard);
            Connections::move($id, $flipped);
        });

        return $id;
    }
}
