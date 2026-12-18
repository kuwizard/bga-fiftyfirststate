<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** RB p.7–11: the four phases and the state they carry from one round to the next. */
final class RoundFlowTest extends TestCase
{
    use PlaysTheGame;

    /** RB p.7: clockwise from the First Player, then counter-clockwise from the last player. */
    public function testLookoutDraftOrderLeftoversAndConnections(): void
    {
        $this->startGame(3, BASE_GAME);
        $openingHands = [];
        foreach ($this->playerIds(3) as $pId) {
            $openingHands[$pId] = count($this->hand($pId));
        }
        $available = $this->h->read(fn(): array => Connections::getBothAvailable()->getIds());
        $this->assertCount(2, $available);
        $this->assertCount(1, $this->h->read(
            fn(): array => Connections::getInLocation(LOCATION_CONNECTIONS_BLUE_FLIPPED)->getIds(),
        ));
        $this->assertCount(1, $this->h->read(
            fn(): array => Connections::getInLocation(LOCATION_CONNECTIONS_RED_FLIPPED)->getIds(),
        ));
        $newConnections = array_values(array_filter(
            $this->h->notifications(),
            static fn(array $notification): bool => $notification['type'] === 'newConnections',
        ));
        $this->assertNotEmpty($newConnections);
        $this->assertSame($available, array_map(
            static fn($connection): int => $connection->getId(),
            $newConnections[array_key_last($newConnections)]['args']['connections'],
        ));

        foreach ([[self::A, self::B, self::C], [self::C, self::B, self::A]] as $order) {
            foreach ($order as $i => $pId) {
                $this->assertSame('phaseOneLookoutChoose', $this->state());
                $this->assertSame($pId, $this->active());
                $lookout = $this->lookout();
                $this->assertCount(4 - $i, $lookout);
                $picked = $lookout[0];
                $leftover = $i === 2 ? $lookout[1] : null;

                $this->actAs($pId, 'actChooseCardLookout', ['id' => $picked]);
                $this->assertContains($picked, $this->hand($pId));
                $this->actAs($pId, 'actConfirmTurnEnd');

                if ($leftover !== null) {
                    $this->assertContains($leftover, $this->cardsIn(LOCATION_DISCARD));
                    $this->assertNotContains($leftover, $this->lookout());
                }
            }
        }

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
        foreach ($this->playerIds(3) as $pId) {
            // Two Lookout picks and the one card printed on every Faction's Production.
            $this->assertCount($openingHands[$pId] + 3, $this->hand($pId));
        }
    }

    /** RB p.7–8 and the card faces: New York + School + a Pub Deal produce together, in that order. */
    public function testProductionCombinesFactionLocationsAndDealsInThatOrder(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->build(self::A, CARD_SCHOOL);
        $this->toDeal(self::A, CARD_PUB);
        $before = $this->goods(self::A);
        $hand = count($this->hand(self::A));
        $notificationOffset = count($this->h->notifications());

        $this->toActionPhase(self::A);

        $expected = $before;
        $expected['worker'] += 4;
        $expected['iron']++;
        $expected['arrowGrey']++;
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertCount($hand + 2, $this->hand(self::A));

        $notifications = array_slice($this->h->notifications(), $notificationOffset);
        $production = array_values(array_filter(
            $notifications,
            static fn(array $notification): bool => $notification['type'] === 'playerPhaseTwoProduction'
                && $notification['args']['player_id'] === self::A,
        ));
        $this->assertSame([
            ['worker', 'worker', 'worker', 'card', 'arrowGrey', 'iron'],
            ['worker'],
            ['card'],
        ], array_map(
            static fn(array $notification): array => $notification['args']['resourcesList'],
            $production,
        ));
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    /** RB p.8 and p.11: one Action per player clockwise; the last pass goes straight to Cleanup. */
    public function testActionTurnOrderAndCleanupAfterEveryonePasses(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);

        foreach ([self::A, self::B, self::C] as $pId) {
            $this->assertSame('phaseThreeAction', $this->state());
            $this->assertSame($pId, $this->active());
            $notifications = $this->actAs($pId, 'actActionPass');
            $this->assertSame($pId, $notifications[0]['args']['player_id']);
            $this->assertSame('playerPassed', $notifications[0]['type']);
        }

        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertSame(self::B, $this->h->read(fn(): int => Globals::getFirstPlayerId()));
        $this->assertSame([false, false, false], $this->h->read(fn(): array => array_map(
            static fn($player): bool => $player->isPassed(),
            Players::getAll()->toArray(),
        )));
    }

    /** The out-of-turn preference is applied when that player's Action turn begins, and can be cancelled. */
    public function testPassNextTurnCanBeCancelledOutOfTurnAndIsAppliedOnArrival(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);

        $this->actAs(self::B, 'actPassNextTurn');
        $this->assertSame([self::A => true, self::B => false], $this->h->read(
            fn(): array => Globals::willPlayNextTurn(),
        ));
        $this->actAs(self::B, 'actCancelPassNextTurn');
        $this->assertSame([self::A => true, self::B => true], $this->h->read(
            fn(): array => Globals::willPlayNextTurn(),
        ));
        $this->actAs(self::B, 'actPassNextTurn');

        $notifications = $this->actAs(self::A, 'actActionPass');

        $passes = array_values(array_filter(
            $notifications,
            static fn(array $notification): bool => $notification['type'] === 'playerPassed',
        ));
        $this->assertSame([self::A, self::B], array_column(
            array_column($passes, 'args'),
            'player_id',
        ));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertSame([self::A => true, self::B => true], $this->h->read(
            fn(): array => Globals::willPlayNextTurn(),
        ));
    }

    /**
     * RB p.11: only stored Goods and cards in hand survive. Today's code also removes placed Shields;
     * whether the rulebook's "shields" includes those is logged as a rules question in test-gaps.md.
     */
    public function testCleanupKeepsOnlyStoredGoodsAndResetsRoundState(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $camp = $this->build(self::A, CARD_CAMP);
        $archive = $this->build(self::A, CARD_ARCHIVE);
        $defended = $this->build(self::A, CARD_SCHOOL, defended: true);
        $this->arranged(function () use ($camp, $archive): void {
            Locations::get($camp)->placeResources();
            Locations::increaseActivatedTimes($archive, 2);
        });
        $this->giveGoods(self::A, [
            'fuel' => 1,
            'gun' => 2,
            'iron' => 3,
            'brick' => 4,
            'worker' => 5,
            'arrowGrey' => 1,
            'arrowRed' => 2,
            'arrowBlue' => 3,
            'arrowUni' => 1,
            'ammo' => 2,
            'defence' => 1,
            'devel' => 1,
        ]);
        $this->giveGoods(self::B, ['gun' => 2, 'defence' => 1]);
        $hands = [self::A => $this->hand(self::A), self::B => $this->hand(self::B)];
        $connections = $this->h->read(fn(): array => [
            LOCATION_CONNECTIONS_BLUE_DISCARD => Connections::getInLocation(
                LOCATION_CONNECTIONS_BLUE_FLIPPED,
            )->getIds(),
            LOCATION_CONNECTIONS_RED_DISCARD => Connections::getInLocation(
                LOCATION_CONNECTIONS_RED_FLIPPED,
            )->getIds(),
        ]);

        $this->answerUntil('phaseOneLookoutChoose');

        $zero = array_map(static fn(): int => 0, $this->goods(self::A));
        $this->assertSame($zero, $this->goods(self::A));
        $this->assertSame($zero, $this->goods(self::B));
        $this->assertSame($hands, [self::A => $this->hand(self::A), self::B => $this->hand(self::B)]);
        $this->assertSame(['worker', 'worker', 'worker'], $this->h->read(
            fn(): array => Locations::get($camp)->getResourcesUI(),
        ));
        $this->assertSame(0, $this->activatedTimes($archive));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($defended)->isDefended()));
        foreach ($connections as $discard => $ids) {
            $this->assertNotSame([], $ids);
            $discarded = $this->h->read(fn(): array => Connections::getInLocation($discard)->getIds());
            foreach ($ids as $id) {
                $this->assertContains($id, $discarded);
            }
        }
        $this->assertSame(self::B, $this->h->read(fn(): int => Globals::getFirstPlayerId()));
    }

    /** RB p.12: drawing more cards than remain forms a new Deck from the Discard and notifies once. */
    public function testExhaustedDeckIsRebuiltFromDiscard(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->arranged(function (): void {
            $last = Locations::getTopOf(LOCATION_DECK);
            Locations::moveAllInLocation(LOCATION_DECK, LOCATION_DISCARD);
            Locations::move($last->getId(), LOCATION_DECK);
        });
        $discardBefore = count($this->cardsIn(LOCATION_DISCARD));
        $hand = count($this->hand(self::A));
        $notificationOffset = count($this->h->notifications());
        $this->assertSame(1, $this->deckCount());

        $this->h->arrange(function (): void {
            Players::get(self::A)->drawCards(2);
        }, self::A);

        $reshuffles = array_values(array_filter(
            array_slice($this->h->notifications(), $notificationOffset),
            static fn(array $notification): bool => $notification['type'] === 'locationsReshuffle',
        ));
        $this->assertCount(1, $reshuffles);
        $this->assertSame($discardBefore, $reshuffles[0]['args']['deckCount']);
        $this->assertSame(0, $reshuffles[0]['args']['discardCount']);
        $this->assertCount($hand + 2, $this->hand(self::A));
        $this->assertSame($discardBefore - 1, $this->deckCount());
        $this->assertSame([], $this->cardsIn(LOCATION_DISCARD));
    }

    private function activatedTimes(int $id): int
    {
        return $this->h->read(fn(Game $game): int => (int) $game->getUniqueValueFromDB(
            "SELECT activated_times FROM locations WHERE location_id = {$id}",
        ));
    }
}
