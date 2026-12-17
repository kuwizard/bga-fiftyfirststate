<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

/**
 * The real game, headless: a 2-player Base table played from setup to the first Action turn.
 */
final class SetupSmokeTest extends TestCase
{
    private const A = 2001;
    private const B = 2002;
    private const PLAYERS = [self::A, self::B];

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate');
        Watch::over($this->h, self::PLAYERS);
        $this->h->createTable(self::PLAYERS, [101 => BASE_GAME]);
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
    }

    public function testTwoPlayerBaseGameReachesTheFirstActionTurn(): void
    {
        $this->assertSame(ST_CHOOSE_FACTION, $this->h->stateId());
        foreach (self::PLAYERS as $pId) {
            $this->h->act($pId, 'actIDontCare');
        }

        // RB p.6, setup step 8: 6 cards each, keep 4
        $this->assertSame(ST_DISCARD_CARDS_GAME_START, $this->h->stateId());
        foreach (self::PLAYERS as $pId) {
            $this->assertCount(6, $this->hand($pId));
            $this->h->act($pId, 'actDiscardCardsGameStart', [
                'locationsIds' => implode(';', array_slice($this->hand($pId), 0, 2)),
            ]);
        }
        foreach (self::PLAYERS as $pId) {
            $this->assertCount(4, $this->hand($pId));
        }

        // RB p.7: players + 1 cards are revealed, picked from the first player on; then
        // players + 1 again, picked from the last player back
        $this->assertSame(ST_PHASE_ONE_LOOKOUT_CHOOSE, $this->h->stateId());
        $first = $this->h->activePlayerId();
        $last = $first === self::A ? self::B : self::A;
        foreach ([$first, $last, $last, $first] as $i => $pId) {
            $this->assertSame(ST_PHASE_ONE_LOOKOUT_CHOOSE, $this->h->stateId(), "pick {$i}");
            $this->assertSame($pId, $this->h->activePlayerId(), "pick {$i}");
            $lookout = $this->lookout();
            $this->assertCount($i % 2 === 0 ? 3 : 2, $lookout, "pick {$i}");

            $this->h->act($pId, 'actChooseCardLookout', ['id' => $lookout[0]]);
            $this->assertSame(ST_CONFIRM_TURN_END, $this->h->stateId(), "pick {$i}");
            if ($i === 3) {
                // Two picks each; checked here because Production draws a card too
                $this->assertCount(6, $this->hand(self::A));
                $this->assertCount(6, $this->hand(self::B));
            }
            $this->h->act($pId, 'actConfirmTurnEnd');
        }

        // Production ran on its own
        $this->assertContains(ST_PHASE_TWO_PRODUCTION, $this->h->transitions());
        $this->assertSame(ST_PHASE_THREE_ACTION, $this->h->stateId());
        $this->assertSame($first, $this->h->activePlayerId());
        // Every faction board produces one card (Models\Faction)
        foreach (self::PLAYERS as $pId) {
            $this->assertCount(7, $this->hand($pId));
        }
    }

    /** @return list<int> */
    private function hand(int $pId): array
    {
        return $this->h->read(fn() => array_values(Players::get($pId)->getHand()->getIds()));
    }

    /** @return list<int> */
    private function lookout(): array
    {
        return $this->h->read(fn() => array_values(Locations::getInLocation(LOCATION_LOOKOUT)->getIds()));
    }
}
