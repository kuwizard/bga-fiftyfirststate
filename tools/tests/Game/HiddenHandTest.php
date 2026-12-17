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

    public function testAnOversizedRequestIsCaught(): void
    {
        $this->startGame(2, BASE_GAME);
        $big = ['player' => null, 'type' => 'message', 'log' => '', 'args' => ['text' => str_repeat('x', 9000)]];
        $failures = $this->h->read(fn() => Payloads::notificationFailures(array_fill(0, 15, $big), [self::A]));

        // Each of the 15 is over 8 KB, and together they are over 128 KB
        $this->assertCount(16, $failures);
    }
}
