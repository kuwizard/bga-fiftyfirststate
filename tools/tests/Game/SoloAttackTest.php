<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The Virtual Player's attacks, RB p.13, on a table with no Connection left. The choice of the target: VirtualAttackTest. */
final class SoloAttackTest extends TestCase
{
    use PlaysTheGame;

    /** "Give the Virtual Player two points and you receive the Goods shown in the blue Deal field as normal." */
    public function testAMatchingLocationIsRazed(): void
    {
        $this->solo();
        $shelter = $this->build(self::A, CARD_SHELTER);
        $church = $this->build(self::A, CARD_CHURCH);
        $this->deckTop([CARD_SCRAP_METAL]);
        $deck = $this->deckCount();
        $sent = $this->endTurn();

        $this->assertTrue($this->isRuined($shelter));
        $this->assertFalse($this->isRuined($church));
        $this->assertContains($shelter, $this->board(self::A));
        $this->assertSame(1, $this->goods(self::A)['iron']);
        $this->assertSame(2, $this->virtualPlayer()['score']);
        $this->assertSame($deck - 1, $this->deckCount());
        $this->assertSame([CARD_SCRAP_METAL], $this->pile());

        [$attack] = $this->ofType($sent, 'virtualPlayerRevealsCard');
        $this->assertSame([1, 3, $deck - 1], [$attack['args']['attempt'], $attack['args']['maxAttempts'], $attack['args']['deckCount']]);
        [$raze] = $this->ofType($sent, 'virtualPlayerRazes');
        $this->assertSame([0, self::A, 2], [$raze['args']['player_id'], $raze['args']['victim_id'], $raze['args']['score']]);
        $this->assertSame(['score', 'score'], $raze['args']['resourcesList']);
        $this->assertSame(['iron'], $raze['args']['resourcesList2']);
        $this->assertContains('location', $raze['args']['preserve']);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    /** "stop attacking as soon as they successfully raze one", "pass on the next turn", then the player plays on alone. */
    public function testAfterASuccessItPassesAndDiscardsItsPile(): void
    {
        $this->solo();
        $this->build(self::A, CARD_SHELTER);
        $second = $this->build(self::A, CARD_OILMEN_FORTRESS);
        $this->deckTop([CARD_SCRAP_METAL]);
        $this->endTurn();
        $this->assertFalse($this->virtualPlayer()['passed']);
        $discarded = $this->discardCount();
        $sent = $this->endTurn();

        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertSame([], $this->pile());
        $this->assertSame($discarded + 1, $this->discardCount());
        [$pile] = $this->ofType($sent, 'virtualPlayerDiscardsPile');
        $this->assertSame($discarded + 1, $pile['args']['newDiscardCount']);
        $this->assertCount(1, $this->ofType($sent, 'playerPassed'));
        $this->assertFalse($this->isRuined($second));

        $sent = $this->endTurn();
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertSame('phaseThreeAction', $this->state());
    }

    /** "attack a maximum of three times each round", Mutants five (RB p.15). */
    #[DataProvider('opponents')]
    public function testItGivesUpAfterItsLastAttempt(int $opponent, int $attempts): void
    {
        $this->solo($opponent);
        $church = $this->build(self::A, CARD_CHURCH);
        $cards = [CARD_SCRAP_METAL, CARD_SHELTER, CARD_QUARRY, CARD_SCHOOL, CARD_CROSSROADS];
        $this->deckTop($cards);
        for ($i = 1; $i <= $attempts; $i++) {
            $sent = $this->endTurn();
            $this->assertCount(1, $this->ofType($sent, 'virtualPlayerRevealsCard'));
            $this->assertStringContainsString('unsuccessful', $this->ofType($sent, 'message')[0]['log']);
            $this->assertSame(array_slice($cards, 0, $i), $this->pile());
            $this->assertFalse($this->virtualPlayer()['passed']);
        }
        $sent = $this->endTurn();

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame([], $this->pile());
        // The last card revealed is on top, as the client is told
        [$pile] = $this->ofType($sent, 'virtualPlayerDiscardsPile');
        $this->assertSame($cards[$attempts - 1], $this->cardType($pile['args']['location']->getId()));
        $top = $this->h->loadPage(self::A)['gamedatas']['discardLastLocation'];
        $this->assertSame($pile['args']['location']->getId(), $top['id']);
        $this->assertFalse($this->isRuined($church));
        $this->assertSame(0, $this->virtualPlayer()['score']);
    }

    public static function opponents(): iterable
    {
        yield 'standard' => [SOLO_STANDARD, 3];
        yield 'New York' => [SOLO_NEW_YORK, 3];
        yield 'Mutants' => [SOLO_MUTANTS, 5];
    }

    /** "discard the [shield] instead [...] The attack is still considered successful" */
    public function testAShieldIsDiscardedInstead(): void
    {
        $this->solo();
        $shelter = $this->build(self::A, CARD_SHELTER, defended: true);
        $this->deckTop([CARD_SCRAP_METAL]);
        $sent = $this->endTurn();

        $this->assertFalse($this->isRuined($shelter));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($shelter)->isDefended()));
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->assertSame(0, $this->goods(self::A)['iron']);
        $this->assertSame(0, $this->goods(self::A)['defence']);
        [$shield] = $this->ofType($sent, 'shieldDiscarded');
        $this->assertSame([$shelter, 'defence'], [$shield['args']['locationId'], $shield['args']['resourceName']]);
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRazes'));

        $this->endTurn();
        $this->assertTrue($this->virtualPlayer()['passed']);
    }

    /** `[H20]`, RB p.19: its [shield] is printed and stays, "but the attack is considered successful". */
    public function testThePrintedShieldOfHiddenForgeStopsEveryAttack(): void
    {
        $this->solo();
        $forge = $this->build(self::A, CARD_HIDDEN_FORGE);
        $this->deckTop([CARD_GUNSMITH]);
        $sent = $this->endTurn();

        $this->assertFalse($this->isRuined($forge));
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->assertSame([], $this->ofType($sent, 'shieldDiscarded'));
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRazes'));
        $lines = array_values(array_filter($this->ofType($sent, 'message'), static fn(array $n): bool => str_contains($n['log'], 'printed')));
        $this->assertCount(1, $lines);
        $this->assertSame(['defence'], $lines[0]['args']['spendList']);
        $this->assertContains('location', $lines[0]['args']['preserve']);

        $this->endTurn();
        $this->assertTrue($this->virtualPlayer()['passed']);
    }

    /** RB p.19: "When resolving the Virtual Player's attack (in Solo games), all cards match these cards' types." */
    #[DataProvider('typelessCards')]
    public function testACardWithNoTypeIsHitByAnyAttack(string $typeless): void
    {
        $this->solo();
        $id = $this->build(self::A, $typeless);
        $this->deckTop([CARD_CHURCH]);
        $this->endTurn();

        $this->assertTrue($this->isRuined($id));
        $this->assertSame(2, $this->virtualPlayer()['score']);
    }

    public static function typelessCards(): iterable
    {
        yield 'Radioactive Colony' => [CARD_RADIOACTIVE_COLONY];
        yield 'Foundation' => [CARD_FOUNDATION];
    }

    /** "once you pass, you cannot be attacked anymore": the pile goes, and the next round starts from no attempts. */
    public function testThePlayersPassEndsTheAttacks(): void
    {
        $this->solo();
        $shelter = $this->build(self::A, CARD_SHELTER);
        $this->deckTop([CARD_CHURCH, CARD_SCRAP_METAL]);
        $this->endTurn();
        $this->assertSame([CARD_CHURCH], $this->pile());
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertCount(1, $this->ofType($sent, 'virtualPlayerDiscardsPile'));
        $this->assertFalse($this->isRuined($shelter));
        $this->assertSame([], $this->pile());
        $this->assertSame([0, false], $this->h->read(fn(): array => [Globals::getVpAttempts(), Globals::isVpSuccess()]));
    }

    /** `[H18]`: the last tie-break is random, and the log says so. */
    public function testEqualTargetsArePickedAtRandom(): void
    {
        $razed = [];
        foreach ([0, 1] as $roll) {
            $this->solo();
            $quarries = [$this->build(self::A, CARD_QUARRY), $this->build(self::A, CARD_QUARRY)];
            $this->deckTop([CARD_RUBBLE]);
            $this->h->queueRand($roll);
            $sent = $this->endTurn();

            $id = $this->ofType($sent, 'virtualPlayerRazes')[0]['args']['location']->getId();
            $this->assertSame([$id], array_values(array_filter($quarries, $this->isRuined(...))));
            [$random] = $this->ofType($sent, 'message');
            $this->assertStringContainsString('picked at random', $random['log']);
            $this->assertSame($id, $random['args']['location']->getId());
            $razed[] = $id;
            $this->h->dropTable();
        }
        $this->assertNotSame($razed[0], $razed[1]);
    }

    /** RB p.10, as for any Raze: a Deal of a card is drawn, and the Goods stored on the Location come back. */
    public function testTheOwnerGetsACardAndStoredGoods(): void
    {
        $this->solo();
        $motel = $this->build(self::A, CARD_MOTEL);
        $this->deckTop([CARD_PUB]);
        $hand = count($this->hand(self::A));
        $sent = $this->endTurn();
        $this->assertTrue($this->isRuined($motel));
        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertCount(1, $this->ofType($sent, 'locationsDrawn'));
        $this->h->dropTable();

        $this->solo();
        $storage = $this->build(self::A, CARD_SCRAP_METAL);
        $this->arranged(fn() => Locations::get($storage)->placeResources());
        $stored = $this->h->read(fn(): int => count(Resources::get($storage)));
        $this->assertGreaterThan(0, $stored);
        $this->deckTop([CARD_SHELTER]);
        $this->endTurn();
        $this->assertTrue($this->isRuined($storage));
        $this->assertSame($stored + 1, $this->goods(self::A)['iron']);
    }

    /** A Deal of 1 VP can end the game: it is told at once. */
    public function testADealOfPointsCanTriggerTheLastRound(): void
    {
        $this->solo();
        $this->build(self::A, CARD_CHURCH);
        $this->arranged(fn() => Players::get(self::A)->increaseResource(RESOURCE_VP, 24 - Players::get(self::A)->getScore()));
        $this->deckTop([CARD_MUSEUM]);
        $sent = $this->endTurn();

        $this->assertSame(25, $this->score(self::A));
        $this->assertCount(1, $this->ofType($sent, 'lastRound'));
        $this->assertTrue($this->h->read(fn(): bool => Globals::isLastRound()));
    }

    /** Reset turn cannot reroll an attack. */
    public function testResetTurnKeepsTheAttack(): void
    {
        $this->solo();
        $shelter = $this->build(self::A, CARD_SHELTER);
        $this->deckTop([CARD_SCRAP_METAL]);
        $this->endTurn();
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertTrue($this->isRuined($shelter));
        $this->assertSame([CARD_SCRAP_METAL], $this->pile());
        $this->assertSame(2, $this->virtualPlayer()['score']);
    }

    public function testAnEmptyDeckIsReshuffledAndNoCardAtAllMeansAPass(): void
    {
        $this->solo();
        $this->arranged(fn() => Locations::moveAllInLocation(LOCATION_DECK, LOCATION_DISCARD));
        $sent = $this->endTurn();
        $this->assertCount(1, $this->ofType($sent, 'locationsReshuffle'));
        $this->assertCount(1, $this->pile());
        $this->h->dropTable();

        $this->solo();
        // The Virtual Player's own State: a place that holds any number of cards
        $this->arranged(function (): void {
            Locations::moveAllInLocation(LOCATION_DECK, [LOCATION_BOARD, VIRTUAL_PLAYER_ID]);
            Locations::moveAllInLocation(LOCATION_DISCARD, [LOCATION_BOARD, VIRTUAL_PLAYER_ID]);
        });
        $sent = $this->endTurn();
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertTrue($this->virtualPlayer()['passed']);
    }

    private function solo(int $opponent = SOLO_STANDARD): void
    {
        $this->startSolo($opponent);
        $this->toActionPhase(self::A);
        $this->arranged(function (): void {
            Globals::setVpMode(VP_MODE_RAZE);
            // Nothing from Production: the tests count what a Raze gives, and endTurn() spends the only workers
            $player = Players::get(self::A);
            foreach (ALL_RESOURCES_LIST as $type) {
                $player->decreaseResource($type, $player->getResource($type));
            }
        });
    }

    /**
     * Two workers for a gun: an Action that leaves the State and the deck alone.
     *
     * @return list<array> what was sent when the turn ended
     */
    private function endTurn(): array
    {
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'gun']);
        $before = count($this->h->notifications());
        $this->actAs(self::A, 'actConfirmTurnEnd');

        return array_slice($this->h->notifications(), $before);
    }

    private function isRuined(int $id): bool
    {
        return $this->h->read(fn(): bool => Locations::get($id)->isRuined());
    }

    /** @return list<string> the first card revealed first */
    private function pile(): array
    {
        $pile = $this->h->loadPage(self::A)['gamedatas']['virtualPlayer']['piles']['attack'];

        return array_map(fn(array $card): string => $this->cardType($card['id']), array_values($pile));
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
