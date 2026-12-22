<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.15: the Merchants' attacks on Deals and the Appalachians' Rebuilds, with no Connection left. */
final class SoloVariantsTest extends TestCase
{
    use PlaysTheGame;

    /** Their Types match no Church, their Deals (fuel and brick) no worker or iron. */
    private const MISSES = [CARD_FUEL_TANK, CARD_QUARRY, CARD_OIL_RIG];

    // ── Merchants ────────────────────────────────────────────────────────────

    /** "After the third Raze attempt, the Merchant will try to eliminate your Deals." */
    public function testMerchantsAttackDealsAfterThreeFailedRazes(): void
    {
        $this->merchantsAfterThreeMisses();
        $school = $this->toDeal(self::A, CARD_SCHOOL);
        $shelter = $this->toDeal(self::A, CARD_SHELTER);
        $this->deckTop([CARD_SCRAP_METAL]);
        $discarded = $this->discardCount();
        $sent = $this->endTurn();

        // The attack pile went first, then the Deal
        $this->assertSame([], $this->pile('attack'));
        $this->assertSame([CARD_SCRAP_METAL], $this->pile('merchant'));
        $this->assertSame([$school], $this->deals(self::A));
        $this->assertSame($discarded + 4, $this->discardCount());
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->assertSame(0, $this->goods(self::A)['iron']);

        [$attack] = $this->ofType($sent, 'virtualPlayerRevealsCard');
        $this->assertStringContainsString('attacks Deals', $attack['log']);
        $this->assertSame([1, 3], [$attack['args']['attempt'], $attack['args']['maxAttempts']]);
        [$lost] = $this->ofType($sent, 'dealDiscarded');
        $this->assertSame([$shelter, self::A, 'iron'], [$lost['args']['discarded']->getId(), $lost['args']['player_id'], $lost['args']['resourceRemoved']]);
        $this->assertSame($this->discardCount(), $lost['args']['newDiscardCount']);
        $this->assertContains('location', $lost['args']['preserve']);
        $this->assertSame($shelter, $this->h->loadPage(self::A)['gamedatas']['discardLastLocation']['id']);

        // "will stop attacking your Deals as soon as one Merchant Attack is successful"
        $sent = $this->endTurn();
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame([], $this->pile('merchant'));
        $this->assertSame([$school], $this->deals(self::A));
    }

    /** "If you have a matching Deal, discard one." */
    public function testMerchantsTakeOneOfTwoMatchingDeals(): void
    {
        $this->merchantsAfterThreeMisses();
        $this->toDeal(self::A, CARD_SHELTER);
        $this->toDeal(self::A, CARD_PARKING_LOT);
        $this->deckTop([CARD_SCRAP_METAL]);
        $this->endTurn();

        $this->assertCount(1, $this->deals(self::A));
    }

    /** "After the third Merchant Attack, the virtual player will pass on the next action." */
    public function testMerchantsGiveUpAfterThreeMerchantAttacks(): void
    {
        $this->merchantsAfterThreeMisses();
        $school = $this->toDeal(self::A, CARD_SCHOOL);
        $this->deckTop(self::MISSES);
        for ($i = 1; $i <= 3; $i++) {
            $sent = $this->endTurn();
            $this->assertCount(1, $this->ofType($sent, 'virtualPlayerRevealsCard'));
            $this->assertStringContainsString('no matching Deal', $this->ofType($sent, 'message')[0]['log']);
            $this->assertSame(array_slice(self::MISSES, 0, $i), $this->pile('merchant'));
            $this->assertFalse($this->virtualPlayer()['passed']);
        }
        $sent = $this->endTurn();

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame([], $this->pile('merchant'));
        $this->assertSame([$school], $this->deals(self::A));
    }

    /** `[H15]`: a successful Raze, the third or one a Shield stopped included, is followed by a pass. */
    #[DataProvider('razes')]
    public function testMerchantsPassAfterASuccessfulRaze(int $missesFirst, bool $defended): void
    {
        $this->solo(SOLO_MERCHANTS);
        $this->build(self::A, CARD_CHURCH, defended: $defended);
        $deal = $this->toDeal(self::A, CARD_SHELTER);
        $this->deckTop([...array_slice(self::MISSES, 0, $missesFirst), CARD_MUSEUM, CARD_SCRAP_METAL]);
        for ($i = 0; $i <= $missesFirst; $i++) {
            $this->endTurn();
        }
        $this->assertFalse($this->virtualPlayer()['passed']);
        $sent = $this->endTurn();

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame([$deal], $this->deals(self::A));
    }

    public static function razes(): iterable
    {
        yield 'the first attempt' => [0, false];
        yield 'the third attempt' => [2, false];
        yield 'stopped by a Shield' => [2, true];
    }

    public function testThePlayersPassEndsTheMerchantAttacks(): void
    {
        $this->merchantsAfterThreeMisses();
        $deal = $this->toDeal(self::A, CARD_SHELTER);
        $this->deckTop([CARD_SCHOOL, CARD_SCRAP_METAL]);
        $this->endTurn();
        $this->assertSame([CARD_SCHOOL], $this->pile('merchant'));
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertSame([], $this->pile('merchant'));
        $this->assertSame([$deal], $this->deals(self::A));
    }

    // ── Appalachians ─────────────────────────────────────────────────────────

    /** "Score 1 VP [...] On the next action, the virtual player will stop Rebuilding and proceed to Attacking." */
    public function testAppalachiansRebuildThenAttack(): void
    {
        $this->solo(SOLO_APPALACHIANS, VP_MODE_REBUILD);
        $shelter = $this->build(VIRTUAL_PLAYER_ID, CARD_SHELTER);
        $church = $this->build(self::A, CARD_CHURCH);
        $this->deckTop([CARD_SCRAP_METAL, CARD_MUSEUM]);
        $sent = $this->endTurn();

        $this->assertSame(1, $this->virtualPlayer()['score']);
        $this->assertSame([CARD_SCRAP_METAL], $this->pile('development'));
        [$reveal] = $this->ofType($sent, 'virtualPlayerRevealsCard');
        $this->assertStringContainsString('tries to rebuild', $reveal['log']);
        $this->assertSame([1, 3], [$reveal['args']['attempt'], $reveal['args']['maxAttempts']]);
        [$rebuild] = array_values(array_filter(
            $this->ofType($sent, 'resourcesChanged'),
            static fn(array $n): bool => $n['args']['player_id'] === VIRTUAL_PLAYER_ID,
        ));
        $this->assertSame([$shelter, ['score' => 1]], [$rebuild['args']['location']->getId(), $rebuild['args']['resources']]);
        $this->assertContains('location', $rebuild['args']['preserve']);

        $sent = $this->endTurn();
        [$attack] = $this->ofType($sent, 'virtualPlayerRevealsCard');
        $this->assertStringContainsString('attacks with', $attack['log']);
        $this->assertSame(1, $attack['args']['attempt']);
        $this->assertSame([], $this->pile('development'));
        $this->assertSame([CARD_MUSEUM], $this->pile('attack'));
        $this->assertTrue($this->h->read(fn(): bool => Locations::get($church)->isRuined()));
        $this->assertSame(3, $this->virtualPlayer()['score']);

        $this->endTurn();
        $this->assertTrue($this->virtualPlayer()['passed']);
    }

    /** "After the third unsuccessful Rebuild action, the Appalachians will stop trying to rebuild and attack instead." */
    public function testAppalachiansGiveUpAfterThreeRebuildsAndStillAttackThreeTimes(): void
    {
        $this->solo(SOLO_APPALACHIANS, VP_MODE_REBUILD);
        $this->build(VIRTUAL_PLAYER_ID, CARD_CHURCH);
        $this->build(self::A, CARD_CHURCH);
        // No target for the last attack: it is Ruins
        $this->build(self::A, CARD_SHELTER, ruined: true);
        $this->deckTop([...self::MISSES, CARD_SCHOOL, CARD_CROSSROADS, CARD_SCRAP_METAL]);
        for ($i = 1; $i <= 3; $i++) {
            $sent = $this->endTurn();
            $this->assertStringContainsString('rebuild is unsuccessful', $this->ofType($sent, 'message')[0]['log']);
            $this->assertSame(array_slice(self::MISSES, 0, $i), $this->pile('development'));
        }
        for ($i = 1; $i <= 3; $i++) {
            $sent = $this->endTurn();
            $this->assertStringContainsString('attack is unsuccessful', $this->ofType($sent, 'message')[0]['log']);
            $this->assertCount($i, $this->pile('attack'));
            $this->assertSame([], $this->pile('development'));
            $this->assertFalse($this->virtualPlayer()['passed']);
        }
        $this->endTurn();

        $this->assertTrue($this->virtualPlayer()['passed']);
        $this->assertSame(0, $this->virtualPlayer()['score']);
    }

    /** `[H16]`: "with any card in the Development pile", not only the one just revealed. */
    public function testAnEarlierCardOfTheDevelopmentPileCounts(): void
    {
        $this->solo(SOLO_APPALACHIANS, VP_MODE_REBUILD);
        // The player's State is nothing to a Rebuild
        $this->build(self::A, CARD_PARKING_LOT);
        $this->deckTop([CARD_SCRAP_METAL, CARD_CHURCH]);
        $this->endTurn();
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $this->build(VIRTUAL_PLAYER_ID, CARD_SHELTER);
        $this->endTurn();

        $this->assertSame(1, $this->virtualPlayer()['score']);
    }

    /** Only the Appalachians Rebuild, once the Connections are gone. */
    #[DataProvider('opponents')]
    public function testTheFirstTurnWithoutConnections(int $opponent, string $mode): void
    {
        $this->solo($opponent, VP_MODE_CONNECTIONS);
        $this->endTurn();
        $this->endTurn();
        $this->assertSame(VP_MODE_CONNECTIONS, $this->h->read(fn(): string => Globals::getVpMode()));
        $this->endTurn();

        $this->assertSame($mode, $this->h->read(fn(): string => Globals::getVpMode()));
    }

    public static function opponents(): iterable
    {
        yield 'standard' => [SOLO_STANDARD, VP_MODE_RAZE];
        yield 'Mutants' => [SOLO_MUTANTS, VP_MODE_RAZE];
        yield 'New York' => [SOLO_NEW_YORK, VP_MODE_RAZE];
        yield 'Merchants' => [SOLO_MERCHANTS, VP_MODE_RAZE];
        yield 'Appalachians' => [SOLO_APPALACHIANS, VP_MODE_REBUILD];
    }

    public function testThePlayersPassEndsTheRebuilds(): void
    {
        $this->solo(SOLO_APPALACHIANS, VP_MODE_REBUILD);
        $this->deckTop([CARD_SCRAP_METAL]);
        $this->endTurn();
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertCount(1, $this->ofType($sent, 'virtualPlayerDiscardsPile'));
        $this->assertSame([], $this->pile('development'));
        $this->assertSame([0, false], $this->h->read(fn(): array => [Globals::getVpAttempts(), Globals::isVpSuccess()]));
    }

    /** On the Action turn, with a Church in the State, after three attacks that missed it. */
    private function merchantsAfterThreeMisses(): void
    {
        $this->solo(SOLO_MERCHANTS);
        $this->build(self::A, CARD_CHURCH);
        $this->deckTop(self::MISSES);
        for ($i = 0; $i < 3; $i++) {
            $this->endTurn();
        }
        $this->assertSame(self::MISSES, $this->pile('attack'));
        $this->assertFalse($this->virtualPlayer()['passed']);
    }

    private function solo(int $opponent, string $mode = VP_MODE_RAZE): void
    {
        $this->startSolo($opponent);
        $this->toActionPhase(self::A);
        $this->virtualPlayerAttacks($mode);
        // Nothing from Production: endTurn() spends the only workers
        $this->arranged(function (): void {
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

    /** @return list<string> the first card revealed first */
    private function pile(string $name): array
    {
        $pile = $this->virtualPlayer()['piles'][$name];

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
