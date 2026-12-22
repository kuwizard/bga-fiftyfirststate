<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The solo Lookout, RB p.13 "Lookout phase" steps 1-7, and p.15 for New York. */
final class SoloLookoutTest extends TestCase
{
    use PlaysTheGame;

    public function testThePlayerAndTheVirtualPlayerShareOneDrawOfFour(): void
    {
        $this->startSolo();
        $cards = $this->lookout();
        $this->assertCount(4, $cards);
        $discard = $this->cardsIn(LOCATION_DISCARD);
        $this->assertCount(1, $this->notified('newConnections'));

        // Steps 3 and 4: the second of the remaining three, by the queued roll
        $this->h->queueRand(1);
        $left = $this->pick($cards[0]);
        $this->assertSame([$left[1]], $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertSame(self::A, $this->active());
        $this->assertEqualsCanonicalizing([$left[0], $left[2]], $this->lookout());

        // Steps 5 to 7
        [$next] = $this->topOfDeck(1);
        $this->pick($left[0]);
        $this->assertEqualsCanonicalizing([$left[1], $left[2], $next], $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame([], $this->lookout());
        $this->assertContains($cards[0], $this->hand(self::A));
        $this->assertContains($left[0], $this->hand(self::A));
        $this->assertSame($discard, $this->cardsIn(LOCATION_DISCARD));
        $this->assertSame('phaseThreeAction', $this->state());
    }

    /** Literal values: the constants load with the game, after the providers run. */
    public static function opponents(): iterable
    {
        yield 'standard' => [1021, 3];
        yield 'mutants' => [1022, 3];
        yield 'new york' => [1023, 4];
        yield 'merchants' => [1024, 3];
        yield 'appalachians' => [1025, 3];
    }

    #[DataProvider('opponents')]
    public function testOnlyNewYorkDrawsTwoCardsAtTheEnd(int $opponent, int $expected): void
    {
        $this->startSolo($opponent);
        $this->answerUntil('phaseThreeAction');

        $this->assertCount($expected, $this->board(VIRTUAL_PLAYER_ID));
    }

    /** What the log says and the client needs: BGA's way for a player that is not one, its id and name. */
    public function testEachCardIsLoggedWithWhereItCameFrom(): void
    {
        $this->startSolo(SOLO_NEW_YORK);
        $this->answerUntil('phaseThreeAction');

        $sent = $this->notified('virtualPlayerGetsLocation');
        $this->assertSame([
            '${player_name} gets ${locationName}, picked at random',
            '${player_name} gets ${locationName}, the last Location left',
            '${player_name} gets ${locationName} from the deck',
            '${player_name} gets ${locationName} from the deck',
        ], array_column($sent, 'log'));
        $args = array_column($sent, 'args');
        $this->assertSame(['lookout', 'lookout', 'deck', 'deck'], array_column($args, 'source'));
        $this->assertSame([0, 0, 0, 0], array_column($args, 'player_id'));
        $this->assertSame(array_fill(0, 4, 'Virtual Player'), array_column($args, 'player_name'));
        $this->assertSame([1, 0], array_map(fn(array $a): int => $a['deckCount'] - $args[3]['deckCount'], array_slice($args, 2)));
        foreach ($args as $arg) {
            $this->assertContains($arg['factionRow'], ['production', 'feature', 'actions']);
            $this->assertSame(['player_id', 'location'], $arg['preserve']);
        }
    }

    /** The cards stay from one round to the next, and the next Lookout adds to them. */
    public function testTheSecondRoundAddsToItsState(): void
    {
        $this->startSolo();
        $this->answerUntil('phaseThreeAction');
        $first = $this->board(VIRTUAL_PLAYER_ID);
        $this->answerUntil('phaseOneLookoutChoose');
        $this->assertCount(4, $this->lookout());
        $this->answerUntil('phaseThreeAction');

        $this->assertCount(6, $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame([], array_diff($first, $this->board(VIRTUAL_PLAYER_ID)));
    }

    public function testTheLastDrawReshufflesTheDiscardPile(): void
    {
        $this->startSolo();
        $this->lookoutWith(deck: 4, discard: 5);
        $this->answerUntil('phaseThreeAction');

        $this->assertCount(3, $this->board(VIRTUAL_PLAYER_ID));
        $types = array_column($this->h->notifications(), 'type');
        $this->assertGreaterThan(
            array_search('locationsReshuffle', $types, true),
            max(array_keys($types, 'virtualPlayerGetsLocation', true)),
        );
    }

    /** With both piles run out: player, Virtual Player, player, Virtual Player, as far as the cards go. */
    #[DataProvider('shortDecks')]
    public function testTheCardsThereAreAreHandedOutWhenTooFew(int $left, int $virtual): void
    {
        $this->startSolo();
        $this->lookoutWith(deck: $left, discard: 0);
        $this->answerUntil('phaseThreeAction');

        $this->assertCount($virtual, $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame([], $this->lookout());
    }

    public static function shortDecks(): iterable
    {
        yield 'none' => [0, 0];
        yield '1' => [1, 0];
        yield '2' => [2, 1];
        yield '3' => [3, 1];
        yield '4' => [4, 2];
    }

    /** The random card is only drawn once the pick is confirmed, so Reset turn cannot reroll it. */
    public function testTheRandomCardWaitsForTheConfirmation(): void
    {
        $this->startSolo();
        $this->actAs(self::A, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);

        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertSame([], $this->board(VIRTUAL_PLAYER_ID));
    }

    /** @return list<int> the Lookout as the Virtual Player finds it */
    private function pick(int $id): array
    {
        $this->actAs(self::A, 'actChooseCardLookout', ['id' => $id]);
        $left = $this->lookout();
        $this->actAs(self::A, 'actConfirmTurnEnd');

        return $left;
    }

    /** @return list<int> */
    private function topOfDeck(int $count): array
    {
        return $this->h->read(fn() => array_values(Locations::getTopOf(LOCATION_DECK, $count, false)->getIds()));
    }

    /** @return list<array> */
    private function notified(string $type): array
    {
        return array_values(array_filter($this->h->notifications(), static fn(array $n): bool => $n['type'] === $type));
    }

    /** A new Lookout with that many cards in the deck and the discard pile; the rest are in the player's hand. */
    private function lookoutWith(int $deck, int $discard): void
    {
        $this->h->arrange(function () use ($deck, $discard): void {
            Locations::moveAllInLocation(LOCATION_LOOKOUT, LOCATION_DECK);
            Locations::moveAllInLocation(LOCATION_DISCARD, LOCATION_DECK);
            $ids = array_values(Locations::getInLocation(LOCATION_DECK)->getIds());
            if ($discard > 0) {
                Locations::move(array_slice($ids, $deck, $discard), LOCATION_DISCARD);
            }
            Locations::move(array_slice($ids, $deck + $discard), [LOCATION_HAND, self::A]);
            Stack::setup([ST_PHASE_ONE_LOOKOUT_SETUP, ST_PHASE_THREE_ACTION, ST_PHASE_FOUR_CLEANUP, ST_NEXT_ROUND]);
            Stack::finishState();
        });
    }
}
