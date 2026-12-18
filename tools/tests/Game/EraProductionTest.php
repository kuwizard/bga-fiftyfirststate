<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Production;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Card faces; RB p.7, p.9–10: Production is immediate on Build, repeats in Phase 2, and may be Open. */
final class EraProductionTest extends TestCase
{
    use PlaysTheGame;

    public static function productionCards(): iterable
    {
        yield 'Car Garage' => [CARD_CAR_GARAGE, 2, ['defence' => 1], ['defence' => 1], ['defence' => 1], true];
        yield 'Courthouse' => [CARD_COURTHOUSE, 2, ['brick' => 1, 'ammo' => 1], ['brick' => 1, 'ammo' => 1], [], false];
        yield 'Expedition Camp' => [
            CARD_EXPEDITION_CAMP, 2, ['gun' => 1, 'ammo' => 1], ['gun' => 1, 'ammo' => 1], [], false,
        ];
        yield 'Hangar' => [CARD_HANGAR, 2, ['fuel' => 1, 'ammo' => 1], ['fuel' => 1, 'ammo' => 1], [], false];
        yield 'Haven' => [CARD_HAVEN, 2, ['iron' => 1, 'ammo' => 1], ['iron' => 1, 'ammo' => 1], [], false];
        yield 'Hidden Forge' => [CARD_HIDDEN_FORGE, 1, ['defence' => 1], ['defence' => 1], [], false];
        yield "Lemmy's Storage" => [CARD_LEMMYS_STORAGE, 2, ['ammo' => 1], ['ammo' => 1], [], false];
        yield 'Natural Shelters' => [
            CARD_NATURAL_SHELTERS, 2, ['worker' => 1, 'ammo' => 1], ['worker' => 1, 'ammo' => 1], [], false,
        ];
        yield 'Ricky The Merchant' => [
            CARD_RICKY_THE_MERCHANT, 1, ['arrowBlue' => 1], ['arrowBlue' => 1], [], false,
        ];
        yield 'The Iron Gang' => [CARD_THE_IRON_GANG, 1, ['arrowRed' => 1], ['arrowRed' => 1], [], false];
    }

    public static function openProductionCards(): iterable
    {
        yield 'Car Garage' => [CARD_CAR_GARAGE, ['defence' => 1]];
    }

    /**
     * The card face supplies the Distance, Production and Building Bonus; RB p.9 makes both immediate on Build.
     * @param array<string, int> $buildProduct
     * @param array<string, int> $phaseTwoProduct
     * @param array<string, int> $buildingBonus
     */
    #[DataProvider('productionCards')]
    public function testBuildAndNextRoundProduction(
        string $card,
        int $distance,
        array $buildProduct,
        array $phaseTwoProduct,
        array $buildingBonus,
        bool $isOpen,
    ): void {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->ensureInHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => $distance]);
        $before = $this->goods(self::A);

        $id = $this->buildFromHand(self::A, $card);

        $expected = $before;
        $expected['arrowGrey'] -= $distance;
        $this->addGoods($expected, $buildProduct, $buildingBonus);
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertContains($id, $this->board(self::A));
        $location = $this->h->read(fn(): Production => Locations::get($id));
        $this->assertSame($isOpen, $location->isOpen());

        $this->answerUntil('phaseOneLookoutChoose');
        $before = $this->goods(self::A);

        $this->toActionPhase(self::A);

        // New York side 1 prints 3 workers, 1 iron, 1 grey contact and 1 card; Building Bonus does not repeat.
        $this->addGoods($before, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1], $phaseTwoProduct);
        $this->assertSame($before, $this->goods(self::A));
    }

    /**
     * Car Garage card face: Open Production of 1 Shield. RB p.10: the visitor spends 1 Worker, the owner gains 1.
     * @param array<string, int> $product
     */
    #[DataProvider('openProductionCards')]
    public function testOpenProduction(string $card, array $product): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::B);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::B, ['worker' => 1]);
        $before = $this->goods(self::B);
        $ownerBefore = $this->goods(self::A);

        $this->actAs(self::B, 'actUseOtherPlayerLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected = $before;
        $expected['worker']--;
        $this->addGoods($expected, $product);
        $this->assertSame($expected, $this->goods(self::B));
        $ownerBefore['worker']++;
        $this->assertSame($ownerBefore, $this->goods(self::A));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($id)->isActivatable()));

        if ($this->state() === 'confirmTurnEnd') {
            $this->actAs(self::B, 'actConfirmTurnEnd');
        }
        $this->assertSame('phaseThreeAction', $this->state());
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame(self::B, $this->active());

        // RB p.10: each Open Production Location can be used only once each round.
        $this->expectExceptionMessage('is not one you can make');
        $this->actAs(self::B, 'actUseOtherPlayerLocation', ['id' => $id]);
    }

    private function ensureInHand(int $pId, string $card): void
    {
        foreach ($this->hand($pId) as $id) {
            if ($this->cardType($id) === $card) {
                return;
            }
        }
        $this->toHand($pId, $card);
    }

    /** @param array<string, int> $goods */
    private function addGoods(array &$goods, array ...$gains): void
    {
        foreach ($gains as $gain) {
            foreach ($gain as $name => $amount) {
                $goods[$name] += $amount;
            }
        }
    }
}
