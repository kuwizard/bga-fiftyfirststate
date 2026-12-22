<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The player against the Virtual Player's State, RB p.13: Raze, Open Production, and neither once it has passed. */
final class SoloInteractionTest extends TestCase
{
    use PlaysTheGame;

    /** `[H19]`: the cost is the Defense of the category. */
    public static function locations(): iterable
    {
        yield 'Production / School' => [CARD_SCHOOL, 3, ['worker' => 2], 0];
        yield 'Feature / Church' => [CARD_CHURCH, 4, [], 2];
        yield 'Action / Archive' => [CARD_ARCHIVE, 5, ['worker' => 2], 0];
    }

    /**
     * "it is discarded. They don't keep the card as a Ruins nor gain Goods depicted in the Deal field."
     *
     * @param array<string, int> $spoils
     */
    #[DataProvider('locations')]
    public function testARazedLocationIsDiscarded(string $card, int $defense, array $spoils, int $points): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, $card);
        $this->giveGoods(self::A, ['arrowRed' => $defense - 1]);
        $this->assertNotContains($id, $this->offered());
        $this->giveGoods(self::A, ['arrowRed' => 1]);
        $this->assertContains($id, $this->offered());
        $discarded = $this->discardCount();
        $sent = $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertNotContains($id, $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame([false, LOCATION_DISCARD], $this->h->read(
            fn(): array => [Locations::get($id)->isRuined(), Locations::getLocation($id)],
        ));
        $this->assertSame($spoils, array_filter($this->goods(self::A)));
        $this->assertSame($points, $this->score(self::A));
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->assertSame([1, 0], $this->h->read(fn(Game $game): array => [
            (int) $game->bga->playerStats->get(STAT_LOCATIONS_RAZED_OPPONENTS, self::A),
            (int) $game->bga->playerStats->get(STAT_PLAYER_VICTIM_OF_RAZE, self::A),
        ]));

        $this->assertSame([], $this->ofType($sent, 'locationRuined'));
        [$raze] = $this->ofType($sent, 'locationDiscarded');
        $this->assertSame(
            [self::A, VIRTUAL_PLAYER_ID, $discarded + 1],
            [$raze['args']['player_id'], $raze['args']['victim_id'], $raze['args']['newDiscardCount']],
        );
        $this->assertSame(array_fill(0, $defense, 'arrowRed'), $raze['args']['spendList']);
        $this->assertContains('location', $raze['args']['preserve']);
        $this->assertContains('victim_id', $raze['args']['preserve']);
    }

    /** "the Virtual Player gains 1 [VP] instead of a [worker]" */
    public function testItsOpenProductionGivesItAPoint(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
        $this->assertNotContains($id, $this->offered());
        $this->giveGoods(self::A, ['worker' => 2]);
        $page = $this->h->loadPage(self::A)['args'];
        $this->assertArrayHasKey($id, $page['otherPlayersLocations']);
        // The client looks the Goods up in the owner's panel, and this one has none
        $this->assertSame([], $page['otherPlayersResources']);
        $sent = $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertSame(['fuel' => 1, 'worker' => 1], array_filter($this->goods(self::A)));
        $this->assertSame(1, $this->virtualPlayer()['score']);
        $scores = array_filter(
            $this->ofType($sent, 'resourcesChanged'),
            static fn(array $n): bool => $n['args']['player_id'] === VIRTUAL_PLAYER_ID,
        );
        $this->assertSame([['score' => 1]], array_values(array_map(static fn(array $n): array => $n['args']['resources'], $scores)));
        [$line] = $this->ofType($sent, 'message');
        $this->assertStringContainsString('Open Production', $line['log']);
        $this->assertSame([VIRTUAL_PLAYER_ID, ['score']], [$line['args']['victim_id'], $line['args']['resourcesList2']]);
        $this->assertContains('fromLocation', $line['args']['preserve']);
        $this->assertSame(1, $this->h->read(
            fn(Game $game): int => (int) $game->bga->playerStats->get(STAT_LOCATIONS_USED_OPEN_PROD, self::A),
        ));

        // Once a round (RB p.10)
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->assertNotContains($id, $this->offered());
        $this->actAs(self::A, 'actActionPass');
        $this->answerUntil('phaseOneLookoutChoose');
        $this->assertTrue($this->h->read(fn(): bool => Locations::get($id)->isActivatable()));
    }

    public function testBothWaysAreAskedAbout(): void
    {
        foreach (['actOptionRaze', 'actOptionOpenProduction'] as $choice) {
            $this->solo();
            $id = $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
            $this->giveGoods(self::A, ['worker' => 1, 'arrowRed' => 3]);
            $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
            $this->assertSame('openProductionOrRaze', $this->state());
            $this->actAs(self::A, $choice);

            $razed = $choice === 'actOptionRaze';
            $this->assertSame(!$razed, in_array($id, $this->board(VIRTUAL_PLAYER_ID), true));
            $this->assertSame($razed ? 0 : 1, $this->virtualPlayer()['score']);
            $this->assertSame($razed ? ['fuel' => 2, 'worker' => 1] : ['fuel' => 1, 'arrowRed' => 3], array_filter($this->goods(self::A)));
            $this->h->dropTable();
        }
    }

    /** A used one that is Razed comes back from the deck unused. */
    public function testARazedLocationForgetsItsUse(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
        $this->arranged(fn() => Locations::increaseActivatedTimes($id, 1));
        $this->giveGoods(self::A, ['worker' => 1, 'arrowRed' => 3]);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertTrue($this->h->read(fn(): bool => Locations::get($id)->isActivatable()));
    }

    /**
     * The cards that pay for a Raze (New Era) pay for this one as well.
     *
     * @param array<string, int> $goods the 2 workers of Archive included
     */
    #[DataProvider('razeRewards')]
    public function testRazingItsLocationTriggersThePlayersCards(string $card, array $goods, int $points, int $cards): void
    {
        $this->solo();
        $this->build(self::A, $card);
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_ARCHIVE);
        $this->giveGoods(self::A, ['arrowRed' => 5]);
        $hand = count($this->hand(self::A));
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertEquals($goods, array_filter($this->goods(self::A)));
        $this->assertSame($points, $this->score(self::A));
        $this->assertCount($hand + $cards, $this->hand(self::A));
    }

    public static function razeRewards(): iterable
    {
        yield 'Hunters' => [CARD_HUNTERS, ['worker' => 3], 0, 0];
        yield "Mesmerizers' Dwelling" => [CARD_MESMERIZERS_DWELLING, ['worker' => 2], 1, 0];
        yield 'Rifle' => [CARD_RIFLE, ['worker' => 2], 0, 1];
        yield 'Truck' => [CARD_TRUCK, ['worker' => 2, 'ammo' => 1], 0, 0];
        yield 'Bus Station, for Deals only' => [CARD_BUS_STATION, ['worker' => 2], 0, 0];
    }

    /** RB p.10 adds 1 for a [shield]; Hidden Forge has it printed. */
    public function testItsHiddenForgeCostsOneMore(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_HIDDEN_FORGE);
        $this->giveGoods(self::A, ['arrowRed' => 3]);
        $this->assertNotContains($id, $this->offered());
        $this->giveGoods(self::A, ['arrowRed' => 1]);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertNotContains($id, $this->board(VIRTUAL_PLAYER_ID));
        $this->assertSame(['worker' => 2], array_filter($this->goods(self::A)));
    }

    /** RB p.11: "on one of your Locations" */
    public function testAShieldIsNotPlacedOnItsLocations(): void
    {
        $this->solo();
        $own = $this->build(self::A, CARD_SHELTER);
        $its = $this->build(VIRTUAL_PLAYER_ID, CARD_CHURCH);
        $this->giveGoods(self::A, ['defence' => 1]);
        $this->actAs(self::A, 'actEnablePlaceDefenceState');

        $this->assertSame([$own], array_keys($this->h->loadPage(self::A)['args']['locations']));
        $this->assertActionRefused(self::A, 'actPlaceDefence', ['id' => $its], 'Cannot place a defence token');
    }

    /** RB p.14: after it passes "she can no longer interact with the Virtual Player". */
    public function testNothingOnceItHasPassed(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
        $this->giveGoods(self::A, ['worker' => 1, 'arrowRed' => 9]);
        $this->assertContains($id, $this->offered());
        $this->arranged(fn() => Globals::setVpPassed(true));

        $this->assertSame([], $this->offered());
        $this->assertActionRefused(self::A, 'actUseOtherPlayerLocation', ['id' => $id], 'is not one you can make');
        $this->assertContains($id, $this->board(VIRTUAL_PLAYER_ID));
    }

    /**
     * Reset turn takes the Virtual Player's part back as well.
     *
     * @param array<string, int> $goods
     */
    #[DataProvider('waysToUse')]
    public function testResetTurnTakesItBack(array $goods): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
        $this->giveGoods(self::A, $goods);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertContains($id, $this->board(VIRTUAL_PLAYER_ID));
        $this->assertContains($id, $this->offered());
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->assertSame($goods, array_filter($this->goods(self::A)));
    }

    public static function waysToUse(): iterable
    {
        yield 'Open Production' => [['worker' => 1]];
        yield 'Raze' => [['arrowRed' => 3]];
    }

    /** The Virtual Player's State is empty of cards and the player has no Goods, so that a test sees only its own. */
    private function solo(): void
    {
        $this->startSolo();
        $this->toActionPhase(self::A);
        $this->arranged(function (): void {
            Locations::discard(VirtualPlayer::getBoard()->getIds());
            $player = Players::get(self::A);
            foreach (ALL_RESOURCES_LIST as $type) {
                $player->decreaseResource($type, $player->getResource($type));
            }
        });
    }

    /** @return list<int> the Virtual Player's Locations the player may use */
    private function offered(): array
    {
        return array_keys($this->h->loadPage(self::A)['args']['otherPlayersLocations']);
    }

    private function discardCount(): int
    {
        return $this->h->loadPage(self::A)['gamedatas']['discard'];
    }

    private function virtualPlayer(): array
    {
        return $this->h->loadPage(self::A)['gamedatas']['virtualPlayer'];
    }

    /** @return list<array> */
    private function ofType(array $notifications, string $type): array
    {
        return array_values(array_filter($notifications, static fn(array $n): bool => $n['type'] === $type));
    }
}
