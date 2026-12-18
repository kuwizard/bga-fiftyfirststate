<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.8–9: Develop replaces a Location for 1 Brick or Development token and awards 1 VP. */
final class DevelopTest extends TestCase
{
    use PlaysTheGame;

    /**
     * RB p.8: "Choose one card from your hand and one Location you already have in your State that
     * shares a Type with it." and "As a reward you get 1 Victory Point." RB p.9 NOTE 4: Goods stored
     * on the replaced Location go to the personal supply. RB p.11: its Shield returns to the supply.
     */
    public function testBrickDevelopOffersOnlySharedTypesAndReplacesTheOldLocation(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_SCRAP_METAL, defended: true); // Iron Type
        $church = $this->build(self::A, CARD_CHURCH); // Church Type, not a legal destination
        $this->emptyHand();
        $new = $this->toHand(self::A, CARD_SHELTER); // Iron Type
        $other = $this->toHand(self::A, CARD_GUNSMITH); // Gun / Contact Types
        $this->arranged(fn() => Resources::place($old, [RESOURCE_IRON, RESOURCE_IRON]));
        $this->giveGoods(self::A, ['brick' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $possible = $this->h->loadPage(self::A)['args']['_private']['possibleHandIds'];
        $this->assertSame([$new], array_keys($possible));
        $this->assertArrayNotHasKey($other, $possible);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $destinations = $this->h->loadPage(self::A)['args']['_private']['possibleDestinations'];
        $this->assertSame([$old], array_keys($destinations));
        $this->assertArrayNotHasKey($church, $destinations);
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected = $before;
        $expected['brick']--;
        $expected['iron'] += 2;
        // No Contact tokens are paid in addition to the Brick (RB p.18 FAQ), checked by the full Goods array.
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertCount($hand - 1, $this->hand(self::A));
        $this->assertContains($new, $this->board(self::A));
        $this->assertNotContains($old, $this->board(self::A));
        $this->assertContains($old, $this->cardsIn(LOCATION_DISCARD));
        $this->assertSame([], $this->h->read(fn(): array => Resources::get($old)));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($old)->isDefended()));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** RB p.8: "If you do this, the cards don't need to share a common Type." */
    public function testDevelopmentTokenIgnoresTypesAndDoesNotSpendBrick(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_CHURCH);
        $this->emptyHand();
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->giveGoods(self::A, ['brick' => 1, 'devel' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->assertSame(
            ['brick' => false, 'development' => true, 'ammo' => false],
            $this->h->loadPage(self::A)['args']['_private']['develop'],
        );
        $this->develop('devel', $new, $old);

        $expected = $before;
        $expected['devel']--;
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($old, $this->cardsIn(LOCATION_DISCARD));
    }

    /** RB p.4: Ammo may be spent instead of any basic Resource, including the Brick for Develop. */
    public function testAmmoPaysForDevelopWhenNoBrickIsHeld(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_SCRAP_METAL);
        $this->emptyHand();
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->giveGoods(self::A, ['ammo' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->assertSame(
            ['brick' => false, 'development' => false, 'ammo' => true],
            $this->h->loadPage(self::A)['args']['_private']['develop'],
        );
        $this->develop('ammo', $new, $old);

        $expected = $before;
        $expected['ammo']--;
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
    }

    /** The ammo path is the substitute for a missing Brick, not a second button while a Brick is available. */
    public function testAmmoDevelopIsNotOfferedWhileBrickIsHeld(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_SCRAP_METAL);
        $this->emptyHand();
        $this->toHand(self::A, CARD_SHELTER);
        $this->giveGoods(self::A, ['brick' => 1, 'ammo' => 1]);

        $this->assertSame(
            ['brick' => true, 'development' => false, 'ammo' => false],
            $this->h->loadPage(self::A)['args']['_private']['develop'],
        );
        $this->assertActionRefused(
            self::A,
            'actDevelop',
            ['resourceName' => 'ammo'],
            'is not one you can make',
        );
    }

    /** RB p.9 NOTE 3: "Ruins ... are treated as if they have any Type." */
    public function testRuinsAcceptAnyNewTypeWithBrick(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $ruins = $this->build(self::A, CARD_CHURCH, ruined: true);
        $this->emptyHand();
        $new = $this->toHand(self::A, CARD_SHELTER);
        $other = $this->toHand(self::A, CARD_GUNSMITH);
        $this->giveGoods(self::A, ['brick' => 1]);
        $score = $this->score(self::A);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $possible = $this->h->loadPage(self::A)['args']['_private']['possibleHandIds'];
        $this->assertEqualsCanonicalizing([$new, $other], array_keys($possible));
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $destinations = $this->h->loadPage(self::A)['args']['_private']['possibleDestinations'];
        $this->assertSame([$ruins], array_keys($destinations));
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $ruins]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($ruins, $this->cardsIn(LOCATION_DISCARD));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($ruins)->isRuined()));
    }

    public static function typelessDirections(): iterable
    {
        yield 'typeless card from hand' => [CARD_FOUNDATION, CARD_SHELTER];
        yield 'typeless card on board' => [CARD_SHELTER, CARD_FOUNDATION];
    }

    /** RB p.9 NOTE 5 and p.19: cards without a Type match every Type in either direction. */
    #[DataProvider('typelessDirections')]
    public function testTypelessCardDevelopsInEitherDirection(string $oldCard, string $newCard): void
    {
        $this->startGame(2, NEW_ERA);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, $oldCard);
        $this->emptyHand();
        $new = $this->toHand(self::A, $newCard);
        $this->giveGoods(self::A, ['brick' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->develop('brick', $new, $old);

        $before['brick']--;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($old, $this->cardsIn(LOCATION_DISCARD));
        $stored = $newCard === CARD_FOUNDATION ? [RESOURCE_DEVELOPMENT] : [];
        $this->assertSame($stored, $this->h->read(fn(): array => Resources::get($new)));
    }

    private function develop(string $resource, int $new, int $old): void
    {
        $this->actAs(self::A, 'actDevelop', ['resourceName' => $resource]);
        $this->assertSame('developChooseFromHand', $this->state());
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $this->assertSame('developChooseDestination', $this->state());
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function emptyHand(): void
    {
        $this->arranged(function (): void {
            Locations::moveAllInLocation([LOCATION_HAND, self::A], LOCATION_DISCARD);
        });
    }
}
