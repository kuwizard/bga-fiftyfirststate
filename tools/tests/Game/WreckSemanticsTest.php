<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** WR p.1–2: what a Wrecked Type no longer does, and when the tokens go back to the supply. */
final class WreckSemanticsTest extends TestCase
{
    use PlaysTheGame;

    private function wreck(int $id, int ...$positions): void
    {
        $this->arranged(function () use ($id, $positions): void {
            foreach ($positions as $position) {
                Locations::get($id)->wreck($position);
            }
        });
    }

    private function toDevelop(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $this->arranged(fn() => Locations::moveAllInLocation([LOCATION_HAND, self::A], LOCATION_DISCARD));
    }

    /** @return list<int> */
    private function offeredFromHand(string $resource): array
    {
        $this->actAs(self::A, 'actDevelop', ['resourceName' => $resource]);

        return array_keys($this->h->loadPage(self::A)['args']['_private']['possibleHandIds']);
    }

    /** @return list<int> */
    private function offeredDestinations(int $new): array
    {
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);

        return array_keys($this->h->loadPage(self::A)['args']['_private']['possibleDestinations']);
    }

    private function replace(int $old): void
    {
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
    }

    private function tokensColumn(int $id): int
    {
        return $this->h->read(
            fn(): int => (int) Db::rows("SELECT * FROM `locations` WHERE `location_id` = {$id}")[0]['wrecked_icons'],
        );
    }

    /** WR p.1: "A Wrecked Type does not count toward any card effect that counts Location Types". */
    public function testAWreckedTypeIsNotCounted(): void
    {
        $this->startGame(2, BASE_GAME);
        $gunsmith = $this->build(self::A, CARD_GUNSMITH); // Gun / Contact
        $this->build(self::A, CARD_ASSASSIN); // Gun / Ammo
        $count = fn(): array => $this->h->read(fn(): array => [
            count(Players::get(self::A)->getBoardIcons(ICON_GUN)),
            Locations::get($gunsmith)->getIcons(),
            Locations::get($gunsmith)->isTypeless(),
        ]);
        $this->assertSame([2, [ICON_GUN, ICON_ARROW], false], $count());

        $this->wreck($gunsmith, 0);
        $this->assertSame([1, [ICON_ARROW], false], $count());

        $this->wreck($gunsmith, 1);
        $this->assertSame([1, [], true], $count());
        $this->assertSame([ICON_GUN, ICON_ARROW], $this->h->read(
            fn(): array => Locations::get($gunsmith)->getPrintedIcons(),
        ));
    }

    /** WR p.1: "A Wrecked Type is considered no Type for purpose of Developing a Location." */
    public function testAWreckedTypeOnTheBoardNoLongerMatches(): void
    {
        $this->toDevelop();
        $factory = $this->build(self::A, CARD_FACTORY); // Iron / VP
        $scrap = $this->build(self::A, CARD_SCRAP_METAL); // Iron
        $new = $this->toHand(self::A, CARD_SHELTER); // Iron
        $this->wreck($factory, 0);
        $this->giveGoods(self::A, ['brick' => 1]);

        $this->assertSame([$new], $this->offeredFromHand('brick'));
        $this->assertSame([$scrap], $this->offeredDestinations($new));
    }

    /** With its only Type on the board wrecked, a card sharing that Type can no longer be developed. */
    public function testNothingIsOfferedOnceTheSharedTypeIsWrecked(): void
    {
        $this->toDevelop();
        $factory = $this->build(self::A, CARD_FACTORY); // Iron / VP
        $this->toHand(self::A, CARD_SHELTER); // Iron
        $this->wreck($factory, 0);
        $this->giveGoods(self::A, ['brick' => 1]);

        $this->assertFalse($this->h->loadPage(self::A)['args']['_private']['develop']['brick']);
    }

    /** WR p.1: "If Location has no Type, it can be Developed by card of any Type." */
    public function testAFullyWreckedLocationIsDevelopedByAnyType(): void
    {
        $this->toDevelop();
        $wrecked = $this->build(self::A, CARD_SCRAP_METAL); // Iron
        $church = $this->build(self::A, CARD_CHURCH);
        $new = $this->toHand(self::A, CARD_GUNSMITH); // Gun / Contact, shares nothing
        $this->wreck($wrecked, 0);
        $this->giveGoods(self::A, ['brick' => 1]);

        $this->assertSame([$new], $this->offeredFromHand('brick'));
        $destinations = $this->offeredDestinations($new);
        $this->assertSame([$wrecked], $destinations);
        $this->assertNotContains($church, $destinations);
        $this->replace($wrecked);

        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($wrecked, $this->cardsIn(LOCATION_DISCARD));
        $this->assertSame(0, $this->tokensColumn($wrecked));
    }

    /** WR p.2: "It is possible to Develop a Location with 2 Wreckage tokens on it using the Development token." */
    public function testTheDevelopmentTokenReplacesATwiceWreckedLocation(): void
    {
        $this->toDevelop();
        $factory = $this->build(self::A, CARD_FACTORY);
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->wreck($factory, 0, 1);
        $this->giveGoods(self::A, ['devel' => 1]);

        $this->assertSame([$new], $this->offeredFromHand('devel'));
        $this->assertSame([$factory], $this->offeredDestinations($new));
        $this->replace($factory);

        $this->assertContains($factory, $this->cardsIn(LOCATION_DISCARD));
        $this->assertSame(0, $this->tokensColumn($factory));
    }
}
