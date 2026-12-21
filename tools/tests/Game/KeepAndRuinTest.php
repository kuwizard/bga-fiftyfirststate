<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

/** #5 Dead Zone Scout: draw 3, keep 1. #21 Robert, the Fixer: a hand card becomes Ruins (WR p.3). */
final class KeepAndRuinTest extends TestCase
{
    use PlaysTheGame;

    private const DRAWN = [CARD_CHURCH, CARD_ARENA, CARD_GUNSMITH];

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

        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $held]);

        $this->assertContains($held, $this->board(self::A));
        $this->assertTrue($this->h->read(fn() => Locations::get($held)->isRuined()));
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
            $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $held]);

            $ruins = function (int $viewer) use ($held): array {
                $row = $this->h->loadPage($viewer)['gamedatas']['players'][self::A]['locations']['feature'];

                return array_values(array_filter($row, fn(array $location) => $location['id'] === $held))[0];
            };
            $this->assertArrayHasKey('name', $ruins(self::A));
            foreach ([self::B, Watch::SPECTATOR] as $viewer) {
                $this->assertSame(
                    ['id' => $held, 'isRuined' => true, 'isDefended' => false, 'wreckedIcons' => []],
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
        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $held]);
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actActionPass');
        $new = $this->toHand(self::A, CARD_CHURCH);
        $this->giveGoods(self::A, ['devel' => 1]);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'devel']);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $held]);

        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($held, $this->cardsIn(LOCATION_DISCARD));
        $this->assertFalse($this->h->read(fn() => Locations::get($held)->isRuined()));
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
