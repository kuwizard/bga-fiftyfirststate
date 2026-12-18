<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\FeaturePassiveAbility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.8–10 and p.19; each New Era card's printed passive ability gives exactly one depicted Good. */
final class EraPassiveTest extends TestCase
{
    use PlaysTheGame;

    public static function passiveCards(): iterable
    {
        // Printed card text, in order: bonus on Make a Deal, bonus on Raze.
        yield 'Bus Station' => [CARD_BUS_STATION, RESOURCE_WORKER, null];
        yield 'Espionage Center' => [CARD_ESPIONAGE_CENTER, RESOURCE_CARD, null];
        yield "Guild's Garage" => [CARD_GUILDS_GARAGE, RESOURCE_CARD, null];
        yield 'Human Trafficer' => [CARD_HUMAN_TRAFFICER, RESOURCE_WORKER, null];
        yield 'Hunters' => [CARD_HUNTERS, null, RESOURCE_WORKER];
        yield "Mesmerizers' Dwelling" => [CARD_MESMERIZERS_DWELLING, null, RESOURCE_VP];
        yield "Pete's Office" => [CARD_PETES_OFFICE, RESOURCE_VP, null];
        yield 'Rifle' => [CARD_RIFLE, null, RESOURCE_CARD];
        yield 'Truck' => [CARD_TRUCK, RESOURCE_AMMO, RESOURCE_AMMO];
    }

    #[DataProvider('passiveCards')]
    public function testDealGainsOnlyThePrintedDealBonus(string $card, ?int $dealBonus, ?int $razeBonus): void
    {
        $this->assertLocationAction($card, $dealBonus, $razeBonus, LOCATION_ACTION_DEAL);
    }

    #[DataProvider('passiveCards')]
    public function testRazeGainsOnlyThePrintedRazeBonus(string $card, ?int $dealBonus, ?int $razeBonus): void
    {
        $this->assertLocationAction($card, $dealBonus, $razeBonus, LOCATION_ACTION_RAZE);
    }

    #[DataProvider('passiveCards')]
    public function testBuildDoesNotTriggerEitherPrintedBonus(string $card, ?int $dealBonus, ?int $razeBonus): void
    {
        $this->assertLocationAction($card, $dealBonus, $razeBonus, LOCATION_ACTION_BUILD);
    }

    private function assertLocationAction(
        string $card,
        ?int $dealBonus,
        ?int $razeBonus,
        string $locationAction,
    ): void {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $passiveId = $this->build(self::A, $card);
        $targetId = $this->toHand(self::A, CARD_ARCHIVE);
        [$action, $contact] = match ($locationAction) {
            LOCATION_ACTION_DEAL => ['actLocationDeal', 'arrowBlue'],
            LOCATION_ACTION_RAZE => ['actLocationRaze', 'arrowRed'],
            LOCATION_ACTION_BUILD => ['actLocationBuild', 'arrowGrey'],
        };
        $this->giveGoods(self::A, [$contact => 1]);
        $beforeGoods = $this->goods(self::A);
        $beforeScore = $this->score(self::A);
        $beforeHand = count($this->hand(self::A));
        $this->assertPassiveDefinition($passiveId, $card, $dealBonus, $razeBonus);

        $this->assertSame($targetId, $this->useLocationFromHand(self::A, CARD_ARCHIVE, $action));

        // Archive: Distance 1, Deal Good 1 worker, Spoils 2 workers, no Building Bonus.
        $expectedGoods = $beforeGoods;
        $expectedGoods[$contact]--;
        $expectedGoods['worker'] += match ($locationAction) {
            LOCATION_ACTION_DEAL => 1,
            LOCATION_ACTION_RAZE => 2,
            LOCATION_ACTION_BUILD => 0,
        };
        $passiveBonus = match ($locationAction) {
            LOCATION_ACTION_DEAL => $dealBonus,
            LOCATION_ACTION_RAZE => $razeBonus,
            LOCATION_ACTION_BUILD => null,
        };
        if ($passiveBonus !== null && !in_array($passiveBonus, [RESOURCE_CARD, RESOURCE_VP], true)) {
            $expectedGoods[ResourcesHelper::getResourceName($passiveBonus)]++;
        }
        $this->assertSame($expectedGoods, $this->goods(self::A), "{$card}: Goods after {$locationAction}");
        $this->assertSame(
            $beforeScore + ($passiveBonus === RESOURCE_VP ? 1 : 0),
            $this->score(self::A),
            "{$card}: VP after {$locationAction}",
        );
        $this->assertCount(
            $beforeHand - 1 + ($passiveBonus === RESOURCE_CARD ? 1 : 0),
            $this->hand(self::A),
            "{$card}: cards after {$locationAction}",
        );
        $this->assertContains($passiveId, $this->board(self::A));
        $this->assertSame(self::B, $this->active());

        match ($locationAction) {
            LOCATION_ACTION_DEAL => $this->assertContains($targetId, $this->deals(self::A)),
            LOCATION_ACTION_RAZE => $this->assertContains($targetId, $this->cardsIn(LOCATION_DISCARD)),
            LOCATION_ACTION_BUILD => $this->assertContains($targetId, $this->board(self::A)),
        };
    }

    private function assertPassiveDefinition(int $id, string $card, ?int $dealBonus, ?int $razeBonus): void
    {
        $location = $this->h->read(fn(): FeaturePassiveAbility => Locations::get($id));
        foreach ([
            LOCATION_ACTION_DEAL => $dealBonus,
            LOCATION_ACTION_RAZE => $razeBonus,
            LOCATION_ACTION_BUILD => null,
        ] as $trigger => $bonus) {
            $this->assertSame($bonus !== null, $location->isTriggeredBy($trigger), "{$card}: trigger {$trigger}");
            $this->assertSame($bonus, $location->getBonusFor($trigger), "{$card}: bonus for {$trigger}");
        }
    }
}
