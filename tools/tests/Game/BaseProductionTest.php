<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Production;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.7, p.9–10: Production is immediate on Build, repeats in Phase 2, and may be Open. */
final class BaseProductionTest extends TestCase
{
    use PlaysTheGame;

    public static function productionCards(): iterable
    {
        // The variable rows have three supporting Type icons; the card itself supplies the fourth, proving Max. 3.
        yield 'Arena' => [
            CARD_ARENA, 2, [CARD_CONFESSOR, CARD_GUN_SHOP, CARD_SHADOW], ['gun' => 3], ['gun' => 3], [], false,
        ];
        yield 'Assassin' => [CARD_ASSASSIN, 1, [], ['gun' => 1], ['gun' => 1], [], true];
        yield 'Boiler Room' => [
            CARD_BOILER_ROOM, 2, [], ['worker' => 2], ['worker' => 2], ['worker' => 1], true,
        ];
        yield 'Brick Supplier' => [
            CARD_BRICK_SUPPLIER,
            2,
            [CARD_CLAY_PIT, CARD_SKYSCRAPER, CARD_RUBBLE_TRADER],
            ['brick' => 3],
            ['brick' => 3],
            [],
            false,
        ];
        yield 'Construction Vehicles' => [
            CARD_CONSTRUCTION_VEHICLES, 1, [], ['arrowGrey' => 1], ['arrowGrey' => 1], ['arrowGrey' => 1], true,
        ];
        yield 'Docks' => [CARD_DOCKS, 1, [], ['iron' => 1], ['iron' => 1], [], true];
        yield 'Excavator' => [CARD_EXCAVATOR, 2, [], ['devel' => 1], ['devel' => 1], [], true];
        yield 'Fuel Tank' => [CARD_FUEL_TANK, 1, [], ['fuel' => 1], ['fuel' => 1], [], true];
        yield 'Oil Rig' => [
            CARD_OIL_RIG,
            2,
            [CARD_RADIOACTIVE_FUEL, CARD_OIL_TRADER, CARD_NEGOTIATOR],
            ['fuel' => 3],
            ['fuel' => 3],
            [],
            false,
        ];
        yield 'Parking Lot' => [
            CARD_PARKING_LOT,
            2,
            [CARD_SHELTER, CARD_SCRAP_TRADER, CARD_ASSEMBLY_PLANT],
            ['iron' => 3],
            ['iron' => 3],
            [],
            false,
        ];
        yield 'Pub' => [CARD_PUB, 2, [], ['card' => 1], ['card' => 1], ['card' => 1], true];
        yield 'Quarry' => [CARD_QUARRY, 1, [], ['brick' => 1], ['brick' => 1], [], true];
        yield 'School' => [CARD_SCHOOL, 1, [], ['worker' => 1], ['worker' => 1], ['worker' => 1], false];
        yield 'Sharrash' => [
            CARD_SHARRASH, 1, [], ['arrowUni' => 1], ['arrowUni' => 1], ['arrowUni' => 1], true,
        ];
    }

    public static function openProductionCards(): iterable
    {
        foreach (self::productionCards() as $name => $row) {
            [$card, , , , $phaseTwoProduct, , $isOpen] = $row;
            if ($isOpen) {
                yield $name => [$card, $phaseTwoProduct];
            }
        }
    }

    /**
     * RB p.9: immediate Production and the one-time Building Bonus both apply on Build.
     * @param list<string> $support
     * @param array<string, int> $buildProduct
     * @param array<string, int> $phaseTwoProduct
     * @param array<string, int> $buildingBonus
     */
    #[DataProvider('productionCards')]
    public function testBuildAndNextRoundProduction(
        string $card,
        int $distance,
        array $support,
        array $buildProduct,
        array $phaseTwoProduct,
        array $buildingBonus,
        bool $isOpen,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        foreach ($support as $supportCard) {
            $this->build(self::A, $supportCard);
        }
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => $distance]);
        $before = $this->goods(self::A);
        $handBefore = count($this->hand(self::A));

        $id = $this->buildFromHand(self::A, $card);

        $expected = $before;
        $expected['arrowGrey'] -= $distance;
        $this->addGoods($expected, $buildProduct, $buildingBonus);
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertCount(
            $handBefore - 1 + ($buildProduct['card'] ?? 0) + ($buildingBonus['card'] ?? 0),
            $this->hand(self::A),
        );
        $this->assertContains($id, $this->board(self::A));
        $location = $this->h->read(fn(): Production => Locations::get($id));
        $this->assertSame($isOpen, $location->isOpen());

        $this->answerUntil('phaseOneLookoutChoose');
        $before = $this->goods(self::A);
        $handBefore = count($this->hand(self::A));

        $this->toActionPhase(self::A);

        // New York side 1: 3 workers, 1 iron, 1 grey contact and 1 card; no Building Bonus repeats.
        $this->addGoods($before, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1], $phaseTwoProduct);
        $this->assertSame($before, $this->goods(self::A));
        $this->assertCount($handBefore + 1 + ($phaseTwoProduct['card'] ?? 0), $this->hand(self::A));
    }

    /**
     * RB p.10: another player spends 1 worker for the printed Goods; the owner gains 1 worker.
     * @param array<string, int> $product
     */
    #[DataProvider('openProductionCards')]
    public function testOpenProduction(string $card, array $product): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::B);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::B, ['worker' => 1]);
        $before = $this->goods(self::B);
        $ownerBefore = $this->goods(self::A);
        $handBefore = count($this->hand(self::B));

        $this->actAs(self::B, 'actUseOtherPlayerLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected = $before;
        $expected['worker']--;
        $this->addGoods($expected, $product);
        $this->assertSame($expected, $this->goods(self::B));
        $this->assertCount($handBefore + ($product['card'] ?? 0), $this->hand(self::B));
        $ownerBefore['worker']++;
        $this->assertSame($ownerBefore, $this->goods(self::A));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($id)->isActivatable()));

        if ($this->state() === 'confirmTurnEnd') {
            $this->actAs(self::B, 'actConfirmTurnEnd');
        }
        $this->assertSame('phaseThreeAction', $this->state());
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame(self::B, $this->active());

        // Once per round: the used Open Production is no longer an offered target.
        $this->expectExceptionMessage('is not one you can make');
        $this->actAs(self::B, 'actUseOtherPlayerLocation', ['id' => $id]);
    }

    /** @param array<string, int> $goods */
    private function addGoods(array &$goods, array ...$gains): void
    {
        foreach ($gains as $gain) {
            foreach ($gain as $name => $amount) {
                if ($name !== 'card') {
                    $goods[$name] += $amount;
                }
            }
        }
    }

    /** RB p.10: a Production that counts the State is as silent as any other once it is Ruins. */
    public function testRuinsProduceNothing(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_GUN_SHOP);
        // Each would produce 1 or more here if it did not check that it is Ruins
        foreach ([CARD_DOCKS, CARD_ARENA, CARD_RUSTED_RIGS, CARD_RUIN_BROKERS] as $card) {
            $id = $this->build(self::A, $card, true);
            $this->assertSame([], $this->h->read(fn(): array => Locations::get($id)->getProduct(Players::get(self::A))), $card);
        }
    }
}
