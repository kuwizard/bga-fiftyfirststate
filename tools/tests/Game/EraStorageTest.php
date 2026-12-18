<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\FeatureStorageSingle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Card faces; RB p.8–9, p.11, p.19: storage, and Develop in either direction with typeless cards. */
final class EraStorageTest extends TestCase
{
    use PlaysTheGame;

    public static function singleStorageCards(): iterable
    {
        yield 'Foundation' => [CARD_FOUNDATION, 1, ['devel']];
        yield 'Radioactive Colony' => [
            CARD_RADIOACTIVE_COLONY, 2, ['worker', 'ammo', 'ammo', 'arrowBlue', 'arrowRed'],
        ];
    }

    /** The card face lists the Goods placed on Build; RB p.11 says stored Goods survive Cleanup. */
    #[DataProvider('singleStorageCards')]
    public function testSingleStorageIsPlacedOnBuildAndSurvivesCleanup(
        string $card,
        int $distance,
        array $placed,
    ): void {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => $distance, 'gun' => 1]);
        $before = $this->goods(self::A);

        $id = $this->buildFromHand(self::A, $card);

        $before['arrowGrey'] -= $distance;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertEqualsCanonicalizing($placed, $this->storedGoods($id));

        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertEqualsCanonicalizing($placed, $this->storedGoods($id));
        $this->assertSame(array_map(static fn(): int => 0, $before), $this->goods(self::A));
    }

    public static function typelessDevelopDirections(): iterable
    {
        foreach ([CARD_FOUNDATION, CARD_RADIOACTIVE_COLONY] as $card) {
            yield "{$card} / onto it" => [$card, true];
            yield "{$card} / with it" => [$card, false];
        }
    }

    /** RB p.9 note 5 and p.19: a typeless card matches every Type, whether it is the new card or the destination. */
    #[DataProvider('typelessDevelopDirections')]
    public function testTypelessStorageCanDevelopInBothDirections(string $typeless, bool $typelessFromHand): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);

        // Shelter's only printed Type is Iron, so neither direction can pass through an ordinary shared Type.
        $newCard = $typelessFromHand ? $typeless : CARD_SHELTER;
        $oldCard = $typelessFromHand ? CARD_SHELTER : $typeless;
        $oldId = $this->build(self::A, $oldCard);
        if (!$typelessFromHand) {
            $this->placeSingleStorageGoods($oldId);
        }
        $oldStorage = $typelessFromHand ? [] : $this->storedGoods($oldId);
        $newId = $this->toHand(self::A, $newCard);
        $this->giveGoods(self::A, ['brick' => 1]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $this->assertSame('developChooseFromHand', $this->state());
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $newId]);
        $this->assertSame('developChooseDestination', $this->state());
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $oldId]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $before['brick']--;
        $this->addGoods($before, array_count_values($oldStorage));
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertContains($newId, $this->board(self::A));
        $this->assertNotContains($oldId, $this->board(self::A));
        $this->assertContains($oldId, $this->cardsIn(LOCATION_DISCARD));
        if ($typelessFromHand) {
            $this->assertEqualsCanonicalizing($this->printedSingleStorageGoods($typeless), $this->storedGoods($newId));
        } else {
            $this->assertSame([], $this->storedGoods($oldId));
        }
    }

    public static function multipleStorageCards(): iterable
    {
        yield 'Black Market Contacts' => [CARD_BLACK_MARKET_CONTACTS, 'arrowBlue'];
        yield "Gangers' Dive" => [CARD_GANGERS_DIVE, 'arrowRed'];
    }

    /** The card face allows up to 3 of its Contact to be stored in Cleanup and taken back in the next Production. */
    #[DataProvider('multipleStorageCards')]
    public function testMultipleStorageOffersExactlyItsGoodAndReturnsItNextProduction(
        string $card,
        string $resource,
    ): void {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, [
            $resource => 4,
            'fuel' => 1,
            'gun' => 1,
            'iron' => 1,
            'brick' => 1,
            'worker' => 1,
            'ammo' => 1,
            'arrowUni' => 1,
            'devel' => 1,
        ]);

        $this->actAs(self::A, 'actActionPass');

        $this->assertSame('chooseResourceToStore', $this->state());
        $this->assertSame([$resource], $this->h->loadPage(self::A)['args']['_private']);
        for ($i = 0; $i < 3; $i++) {
            $this->actAs(self::A, 'actChooseResourceToStore', ['resourceName' => $resource]);
            if ($i < 2) {
                $this->assertSame('chooseResourceToStore', $this->state());
                $this->assertSame([$resource], $this->h->loadPage(self::A)['args']['_private']);
            }
        }
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertSame([$resource, $resource, $resource], $this->storedGoods($id));
        $zero = array_map(static fn(): int => 0, $this->goods(self::A));

        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame($zero, $this->goods(self::A));
        $this->assertSame([$resource, $resource, $resource], $this->storedGoods($id));

        $this->toActionPhase(self::A);

        // New York side 1 prints 3 workers, 1 iron, 1 grey contact and 1 card; storage returns its 3 Contacts too.
        $this->addGoods($zero, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1, $resource => 3]);
        $this->assertSame($zero, $this->goods(self::A));
        $this->assertSame([], $this->storedGoods($id));
    }

    /** @return list<string> */
    private function storedGoods(int $id): array
    {
        return $this->h->read(fn(): array => array_values(Locations::get($id)->getResourcesUI()));
    }

    private function placeSingleStorageGoods(int $id): void
    {
        $this->h->arrange(function () use ($id): void {
            $location = Locations::get($id);
            $this->assertInstanceOf(FeatureStorageSingle::class, $location);
            $location->placeResources();
        });
    }

    /** @return list<string> the Goods printed in the card's Building Bonus, not read from the implementation */
    private function printedSingleStorageGoods(string $card): array
    {
        return match ($card) {
            CARD_FOUNDATION => ['devel'],
            CARD_RADIOACTIVE_COLONY => ['worker', 'ammo', 'ammo', 'arrowBlue', 'arrowRed'],
            default => throw new \LogicException("Unexpected typeless Storage card '{$card}'"),
        };
    }

    /** @param array<string, int> $goods */
    private function addGoods(array &$goods, array $gain): void
    {
        foreach ($gain as $name => $amount) {
            $goods[$name] += $amount;
        }
    }
}
