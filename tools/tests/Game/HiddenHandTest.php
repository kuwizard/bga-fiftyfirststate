<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use BgaTools\Tests\Game\Checks\Payloads;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

final class HiddenHandTest extends TestCase
{
    use PlaysTheGame;

    public function testEachPageShowsOnlyItsOwnHand(): void
    {
        $this->startGame(3, NEW_ERA);
        $this->toActionPhase(self::A);

        foreach ([...$this->playerIds(3), Watch::SPECTATOR] as $viewer) {
            $players = $this->h->loadPage($viewer)['gamedatas']['players'];
            $this->assertCount(3, $players);
            foreach ($players as $id => $player) {
                $shown = array_column($player['hand'], 'id');
                sort($shown);
                $own = (int) $id === $viewer ? $this->hand($viewer) : [];
                sort($own);
                $this->assertSame($own, $shown, "{$id}'s hand on {$viewer}'s page");
            }
        }
    }

    /** Loading each page runs the payload check, which fails on anybody else's card ids. */
    public function testStateArgsNameHandCardsToTheirOwnerOnly(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $built = $this->build(self::A, CARD_SHELTER);
        $this->giveGoods(self::A, ['arrowUni' => 3, 'devel' => 1]);
        $args = function (): array {
            foreach ([self::B, self::C, Watch::SPECTATOR] as $viewer) {
                $this->assertNull($this->h->loadPage($viewer)['args']['_private'] ?? null);
            }

            return $this->h->loadPage(self::A)['args']['_private'];
        };

        $this->assertArrayHasKey($card, $args()['locations']);

        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->assertSame($card, $args()['id']);
        $this->actAs(self::A, 'actUndo');

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'devel']);
        $this->assertArrayHasKey($card, $args()['possibleHandIds']);

        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $card]);
        $this->assertSame($card, $args()['newLocationId']);
        $this->assertArrayHasKey($built, $args()['possibleDestinations']);
    }

    public function testActivatingALocationThatIsNotOfferedIsRefused(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $other = $this->build(self::B, CARD_SHELTER);

        $this->expectExceptionMessage('This location cannot be activated');
        $this->actAs(self::A, 'actActivateLocation', ['id' => $other]);
    }

    public function testAHandCardIdInPublicArgsIsCaught(): void
    {
        $this->startGame(2, BASE_GAME);
        $held = $this->hand(self::B)[0];
        foreach ([['locations' => [$held => false]], ['possibleHandIds' => [$held => false]], ['id' => $held]] as $args) {
            $page = ['gamedatas' => ['players' => []], 'args' => $args];
            $this->h->read(function () use ($page): void {
                $this->assertCount(1, Payloads::pageFailures(self::A, $page));
                $this->assertSame([], Payloads::pageFailures(self::B, $page));
            });
        }
    }

    public function testAHandCardInAPayloadIsCaught(): void
    {
        $this->startGame(3, NEW_ERA);
        $held = $this->hand(self::B)[0];
        $this->h->read(function () use ($held): void {
            $card = Locations::get($held);
            $public = [['player' => null, 'type' => 'message', 'log' => '', 'args' => ['location' => $card]]];
            $own = [['player' => self::B] + $public[0]];
            $viewers = [...$this->playerIds(3), Watch::SPECTATOR];

            $this->assertCount(3, Payloads::notificationFailures($public, $viewers));
            $this->assertSame([], Payloads::notificationFailures($own, $viewers));
            $page = ['gamedatas' => ['players' => []], 'args' => ['card' => $card->jsonSerialize()]];
            $this->assertNotSame([], Payloads::pageFailures(self::A, $page));
            $this->assertSame([], Payloads::pageFailures(self::B, $page));
        });
    }

    public function testPrivateArgsAreCheckedAgainstWhoGetsThem(): void
    {
        $this->startGame(2, BASE_GAME);
        $held = $this->hand(self::B)[0];
        $this->h->read(function () use ($held): void {
            $sent = fn(int $active) => Payloads::notificationFailures([[
                'player' => null,
                'type' => 'gameStateChange',
                'log' => '',
                'args' => [
                    'active_player' => (string) $active,
                    'args' => ['_private' => ['active' => ['locations' => [Locations::get($held)]]]],
                ],
            ]], [self::A, self::B, Watch::SPECTATOR]);

            $this->assertSame([], $sent(self::B));
            $this->assertCount(1, $sent(self::A));
        });
    }

    public function testTheLocationDevelopedOverMayBeReshuffledIntoAHand(): void
    {
        $this->startGame(2, BASE_GAME);
        $held = $this->hand(self::B)[0];
        $this->h->read(function () use ($held): void {
            $card = Locations::get($held);
            $built = fn(string $key) => ['player' => null, 'type' => 'locationBuilt', 'log' => '', 'args' => [$key => $card]];
            $reshuffle = ['player' => null, 'type' => 'locationsReshuffle', 'log' => '', 'args' => []];
            $failures = fn(array $notifications) => Payloads::notificationFailures($notifications, [self::A]);

            $this->assertSame([], $failures([$built('location2'), $reshuffle]));
            $this->assertCount(1, $failures([$built('location2')]));
            $this->assertCount(1, $failures([$reshuffle, $built('location2')]));
            $this->assertCount(1, $failures([$built('location'), $reshuffle]));
        });
    }

    public function testAnOversizedRequestIsCaught(): void
    {
        $this->startGame(2, BASE_GAME);
        $big = ['player' => null, 'type' => 'message', 'log' => '', 'args' => ['text' => str_repeat('x', 9000)]];
        $failures = $this->h->read(fn() => Payloads::notificationFailures(array_fill(0, 15, $big), [self::A]));

        // Each of the 15 is over 8 KB, and together they are over 128 KB
        $this->assertCount(16, $failures);
    }
}
