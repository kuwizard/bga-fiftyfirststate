<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Location;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

/** #5 Dead Zone Scout: draw 3, keep 1. #21 Robert, the Fixer: a hand card becomes Ruins (WR p.3). */
final class KeepAndRuinTest extends TestCase
{
    use PlaysTheGame;

    private const DRAWN = [CARD_CHURCH, CARD_ARENA, CARD_GUNSMITH];

    private const MARKED = 400;

    private int $source;

    public function testScoutKeepsOneAndDiscardsTheRest(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2], fn() => $this->deckTop(self::DRAWN));
        $this->assertSame('keepOneCard', $this->state());
        $drawn = $this->cardsIn([LOCATION_KEEP, self::A]);
        $this->assertEqualsCanonicalizing(self::DRAWN, array_map($this->cardType(...), $drawn));
        $hand = $this->hand(self::A);

        $this->actAs(self::A, 'actKeepCard', ['id' => $drawn[1]]);

        $this->assertEqualsCanonicalizing([...$hand, $drawn[1]], $this->hand(self::A));
        $this->assertSame([], array_diff([$drawn[0], $drawn[2]], $this->cardsIn(LOCATION_DISCARD)));
        $this->assertSame([], $this->cardsIn([LOCATION_KEEP, self::A]));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** loadPage() also runs the payload check, which knows the drawn cards are hidden */
    public function testOnlyTheScoutsOwnerSeesTheDrawnCards(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2]);
        $drawn = $this->cardsIn([LOCATION_KEEP, self::A]);

        $own = $this->h->loadPage(self::A)['args']['_private']['locations'];
        $this->assertEqualsCanonicalizing($drawn, array_column($own, 'id'));
        foreach ([self::B, Watch::SPECTATOR] as $viewer) {
            $args = $this->h->loadPage($viewer)['args'];
            $this->assertSame([], $args['locations']);
            $this->assertNull($args['_private'] ?? null);
        }
    }

    public function testResetTurnDoesNotDrawAgain(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2]);
        $drawn = $this->cardsIn([LOCATION_KEEP, self::A]);
        $this->actAs(self::A, 'actKeepCard', ['id' => $drawn[0]]);
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('keepOneCard', $this->state());
        $this->assertSame($drawn, $this->cardsIn([LOCATION_KEEP, self::A]));
    }

    public function testACardThatWasNotDrawnCannotBeKept(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2]);
        $this->assertActionRefused(self::A, 'actKeepCard', ['id' => $this->hand(self::A)[0]], 'not one you can make');
    }

    public function testScoutTakesWhatIsLeft(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2], function (): void {
            $this->arranged(function (): void {
                Locations::moveAllInLocation(LOCATION_DISCARD, [LOCATION_DEALS, self::B]);
                $ids = array_values(Locations::getInLocation(LOCATION_DECK)->getIds());
                Locations::move(array_slice($ids, 2), [LOCATION_DEALS, self::B]);
            });
        });
        $this->assertCount(2, $this->cardsIn([LOCATION_KEEP, self::A]));
    }

    public function testZombiesDoNotBlockTheTable(): void
    {
        $this->activate(CARD_DEAD_ZONE_SCOUT, ['worker' => 2]);
        $this->h->zombie(self::A);
        $this->assertSame([], $this->cardsIn([LOCATION_KEEP, self::A]));
        $this->h->dropTable();

        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1]);
        $this->h->zombie(self::A);
        $this->assertNotSame('chooseCardToRuin', $this->state());
    }

    /** `[H5]`: 1 VP for the one Type there are 5 of; the Ruins adds none. */
    public function testRobertPutsAHandCardDownAndScores(): void
    {
        $held = 0;
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], function () use (&$held): void {
            foreach ([CARD_JUNK_PEDDLER, CARD_SOLID_DISTRICT, CARD_GATHERING_HUB, CARD_STRIP_ZONE] as $card) {
                $this->build(self::A, $card);
            }
            $held = $this->toHand(self::A, CARD_MILITARY_DISTRICT);
        });
        $score = $this->score(self::A);

        $ruins = $this->ruinFromHand($held);

        $this->assertSame(CARD_MILITARY_DISTRICT, $this->cardType($ruins));
        $this->assertTrue($this->h->read(fn() => Locations::get($ruins)->isRuined()));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    public function testRobertScoresNothingWithFourOfAType(): void
    {
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], function (): void {
            foreach ([CARD_JUNK_PEDDLER, CARD_SOLID_DISTRICT, CARD_GATHERING_HUB] as $card) {
                $this->build(self::A, $card);
            }
        });
        $score = $this->score(self::A);
        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $this->hand(self::A)[0]]);
        $this->assertSame($score, $this->score(self::A));
    }

    /** RB p.4: the owner may look at the front, nobody else. A Production and a storage add keys of their own. */
    public function testOnlyTheOwnerSeesWhatTheRuinsIs(): void
    {
        foreach ([CARD_CLAY_PIT, CARD_BRICK_STORAGE] as $card) {
            $held = 0;
            $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], function () use ($card, &$held): void {
                $held = $this->toHand(self::A, $card);
            });
            $id = $this->ruinFromHand($held);

            $ruins = function (int $viewer) use ($id): array {
                $row = $this->h->loadPage($viewer)['gamedatas']['players'][self::A]['locations']['feature'];

                return array_values(array_filter($row, fn(array $location) => $location['id'] === $id))[0];
            };
            $this->assertArrayHasKey('name', $ruins(self::A));
            foreach ([self::B, Watch::SPECTATOR] as $viewer) {
                $this->assertSame(
                    ['id' => $id, 'isRuined' => true, 'isDefended' => false, 'wreckedIcons' => []],
                    $ruins($viewer),
                );
            }
            $this->h->dropTable();
        }
    }

    public function testRobertNeedsACardInHand(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_ROBERT_THE_FIXER);
        $this->giveGoods(self::A, ['gun' => 1]);
        $this->arranged(fn() => Locations::moveAllInLocation([LOCATION_HAND, self::A], LOCATION_DISCARD));

        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], 'cannot be activated');
    }

    /** WR p.3: the Ruins can be Developed normally, with any card. */
    public function testTheRuinsCanBeDevelopedOver(): void
    {
        $held = 0;
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], function () use (&$held): void {
            $held = $this->toHand(self::A, CARD_CLAY_PIT);
        });
        $ruins = $this->ruinFromHand($held);
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $new = $this->toHand(self::A, CARD_CHURCH);
        $this->giveGoods(self::A, ['devel' => 1]);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'devel']);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $sent = $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $ruins]);

        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($ruins, $this->cardsIn(LOCATION_DISCARD));
        $this->assertFalse($this->h->read(fn() => Locations::get($ruins)->isRuined()));
        // Everybody is shown the front of the discarded card
        $over = array_column(array_column(array_filter($sent, fn(array $n) => $n['player'] === null), 'args'), 'location2');
        $this->assertSame([[$ruins, 'Clay Pit']], array_map(fn(Location $card) => [$card->getId(), $card->getName()], $over));
        $top = $this->h->loadPage(self::B)['gamedatas']['discardLastLocation'];
        $this->assertSame([$ruins, 'Clay Pit'], [$top['id'], $top['name']]);
    }

    /** Everybody may know the card's id from a Lookout pick: nothing public may link the Ruins to it. */
    public function testOnlyTheOwnerIsToldWhichHandCardTheRuinsWas(): void
    {
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], $this->markCardInHand(...));

        $sent = $this->actAs(self::A, 'actChooseCardToRuin', ['id' => self::MARKED]);

        $named = [];
        foreach ($sent as $n) {
            // The state args' private part goes to the active player alone
            unset($n['args']['args']['_private']);
            if ($this->namesMarked($n)) {
                $named[] = [$n['player'], $n['type']];
            }
        }
        $this->assertSame([[self::A, 'handCardRuined']], $named);
        $types = array_column($sent, 'type');
        $this->assertLessThan(array_search('ruinsAdded', $types, true), array_search('handCardRuined', $types, true));
        foreach ([self::A, self::B, Watch::SPECTATOR] as $viewer) {
            $this->assertFalse($this->namesMarked($this->h->loadPage($viewer)), "{$viewer}'s page");
        }
        $flow = $this->h->read(fn() => [Globals::getStack(), Globals::getStackCtx()]);
        $this->assertFalse($this->namesMarked($flow), 'the Stack');
    }

    public function testResetTurnPutsTheCardBackInTheHand(): void
    {
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1], $this->markCardInHand(...));
        $hand = $this->hand(self::A);
        $board = $this->board(self::A);
        $this->ruinFromHand(self::MARKED);

        $this->actAs(self::A, 'actResetTurn');

        $this->assertEqualsCanonicalizing($hand, $this->hand(self::A));
        $this->assertEqualsCanonicalizing($board, $this->board(self::A));
        $this->assertSame(CARD_CLAY_PIT, $this->cardType(self::MARKED));
    }

    public function testRuinsFromHandCannotBeRazed(): void
    {
        $this->activate(CARD_ROBERT_THE_FIXER, ['gun' => 1]);
        $ruins = $this->ruinFromHand($this->hand(self::A)[0]);
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->giveGoods(self::B, ['arrowRed' => 5]);

        $locations = $this->h->loadPage(self::B)['args']['locations'] ?? [];
        $this->assertArrayNotHasKey($ruins, $locations);
        $this->assertActionRefused(self::B, 'actUseLocation', ['id' => $ruins], '');
    }

    /** A Clay Pit in A's hand, with an id that stands for nothing else in what is sent */
    private function markCardInHand(): void
    {
        $held = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->arranged(fn() => Locations::DB()->update(['location_id' => self::MARKED], $held));
    }

    private function namesMarked(array $sent): bool
    {
        return preg_match('/\b' . self::MARKED . '\b/', json_encode($sent, JSON_THROW_ON_ERROR)) === 1;
    }

    /** @return int the id of the Ruins, a new one */
    private function ruinFromHand(int $handId): int
    {
        $board = $this->board(self::A);
        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $handId]);
        $new = array_values(array_diff($this->board(self::A), $board));
        $this->assertCount(1, $new);
        $this->assertNotSame($handId, $new[0]);
        $this->assertNotContains($handId, $this->hand(self::A));

        return $new[0];
    }

    /** @param array<string, int> $goods */
    private function activate(string $card, array $goods, ?\Closure $arrange = null): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->source = $this->build(self::A, $card);
        $this->giveGoods(self::A, $goods);
        if ($arrange !== null) {
            $arrange();
        }
        $this->actAs(self::A, 'actActivateLocation', ['id' => $this->source]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
    }
}
