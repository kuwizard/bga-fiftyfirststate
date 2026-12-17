<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.9, p.11: Goods placed or stored on a Storage Location survive Cleanup; other Goods do not. */
final class BaseStorageTest extends TestCase
{
    use PlaysTheGame;

    public static function singleStorageCards(): iterable
    {
        yield 'Brick Storage' => [CARD_BRICK_STORAGE, 'brick'];
        yield 'Camp' => [CARD_CAMP, 'worker'];
        yield 'City Guards' => [CARD_CITY_GUARDS, 'gun'];
        yield 'Methane Storage' => [CARD_METHANE_STORAGE, 'fuel'];
        yield 'Scrap Metal' => [CARD_SCRAP_METAL, 'iron'];
    }

    /** The card face: Place 3 of this Good on the Location when Built. */
    #[DataProvider('singleStorageCards')]
    public function testSingleStorageIsPlacedOnBuildAndSurvivesCleanup(string $card, string $resource): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => 1, 'ammo' => 1]);
        $before = $this->goods(self::A);

        $id = $this->buildFromHand(self::A, $card);

        $before['arrowGrey']--;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame([$resource, $resource, $resource], $this->storedGoods($id));

        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame([$resource, $resource, $resource], $this->storedGoods($id));
        $this->assertSame(array_map(static fn(): int => 0, $before), $this->goods(self::A));
    }

    public static function multipleStorageCards(): iterable
    {
        yield 'Ruined Library' => [
            CARD_RUINED_LIBRARY,
            ['fuel', 'gun', 'iron', 'brick'],
            ['fuel', 'gun', 'iron'],
            [],
        ];
        yield 'Thieves Den' => [
            CARD_THIEVES_DEN,
            ['fuel', 'gun', 'iron', 'brick', 'worker'],
            ['fuel', 'gun', 'worker', 'worker'],
            ['worker'],
        ];
        yield 'Underground Warehouse' => [
            CARD_UNDERGROUND_WAREHOUSE,
            ['fuel', 'gun', 'iron', 'brick'],
            ['fuel', 'gun', 'iron'],
            [],
        ];
    }

    /**
     * @param list<string> $offered
     * @param list<string> $stored
     * @param list<string> $offeredAfterMainStorageIsFull
     */
    #[DataProvider('multipleStorageCards')]
    public function testMultipleStorageOffersExactlyItsGoodsAndReturnsThemNextProduction(
        string $card,
        array $offered,
        array $stored,
        array $offeredAfterMainStorageIsFull,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, [
            'fuel' => 1,
            'gun' => 1,
            'iron' => 1,
            'brick' => 1,
            'worker' => 2,
            'ammo' => 1,
            'arrowUni' => 1,
            'devel' => 1,
        ]);

        $this->actAs(self::A, 'actActionPass');

        $this->assertSame('chooseResourceToStore', $this->state());
        $this->assertSame($offered, $this->h->loadPage(self::A)['args']['_private']);
        foreach ($stored as $resource) {
            $this->actAs(self::A, 'actChooseResourceToStore', ['resourceName' => $resource]);
            if ($resource === 'gun' && $offeredAfterMainStorageIsFull !== []) {
                $this->assertSame(
                    $offeredAfterMainStorageIsFull,
                    $this->h->loadPage(self::A)['args']['_private'],
                );
            }
        }
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertEqualsCanonicalizing($stored, $this->storedGoods($id));
        $zero = array_map(static fn(): int => 0, $this->goods(self::A));

        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame($zero, $this->goods(self::A));
        $this->assertEqualsCanonicalizing($stored, $this->storedGoods($id));
        $handBefore = count($this->hand(self::A));

        $this->toActionPhase(self::A);

        $this->addGoods($zero, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1]);
        foreach ($stored as $resource) {
            $zero[$resource]++;
        }
        $this->assertSame($zero, $this->goods(self::A));
        $this->assertSame([], $this->storedGoods($id));
        $this->assertCount($handBefore + 1, $this->hand(self::A));
    }

    /** @return list<string> */
    private function storedGoods(int $id): array
    {
        return $this->h->read(fn(): array => array_values(Locations::get($id)->getResourcesUI()));
    }

    /** @param array<string, int> $goods */
    private function addGoods(array &$goods, array $gain): void
    {
        foreach ($gain as $name => $amount) {
            $goods[$name] += $amount;
        }
    }
}
