<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\TestCase;

/** "Reset turn" on the real game: the two places a turn saves from. */
final class UndoTurnTest extends TestCase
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
        foreach (self::PLAYERS as $pId) {
            $this->h->act($pId, 'actIDontCare');
        }
        foreach (self::PLAYERS as $pId) {
            $this->h->act($pId, 'actDiscardCardsGameStart', [
                'locationsIds' => implode(';', array_slice($this->hand($pId), 0, 2)),
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
    }

    public function testResetTurnTakesALookoutPickBack(): void
    {
        $pId = $this->h->activePlayerId();
        $turnStart = $this->table();
        $lookout = $this->lookout();

        $this->h->act($pId, 'actChooseCardLookout', ['id' => $lookout[0]]);
        $this->assertNotSame($lookout, $this->lookout());
        $this->h->act($pId, 'actResetTurn');

        $this->assertSame(ST_PHASE_ONE_LOOKOUT_CHOOSE, $this->h->stateId());
        $this->assertSame($lookout, $this->lookout());
        $this->assertSame([], DbState::diff($turnStart, $this->table()));
    }

    public function testResetTurnTakesABuildBack(): void
    {
        $first = $this->h->activePlayerId();
        $last = $first === self::A ? self::B : self::A;
        foreach ([$first, $last, $last] as $pId) {
            $this->h->act($pId, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
            $this->h->act($pId, 'actConfirmTurnEnd');
        }
        $this->h->act($first, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);

        // Before the last confirm, so Production and the Action turn's savepoint come after
        $card = $this->h->read(fn(): int => Locations::getInLocation(LOCATION_DECK)
            ->filter(fn($location) => $location->getType() === CARD_CLAY_PIT)
            ->first()
            ->getId());
        $this->h->arrange(function () use ($first, $card): void {
            Locations::move($card, [LOCATION_HAND, $first]);
            Players::get($first)->increaseResource(RESOURCE_ARROW_GREY, 2);
        });
        $this->h->act($first, 'actConfirmTurnEnd');
        $this->assertSame(ST_PHASE_THREE_ACTION, $this->h->stateId());

        $turnStart = $this->table();
        $hand = $this->hand($first);
        $board = $this->board($first);
        $goods = $this->goods($first);
        $stack = $this->h->read(fn() => Globals::getStack());

        $this->h->act($first, 'actUseLocation', ['id' => $card]);
        $this->h->act($first, 'actLocationBuild');
        $this->assertSame(ST_CONFIRM_TURN_END, $this->h->stateId());
        $this->assertContains($card, $this->board($first));
        $this->h->act($first, 'actResetTurn');

        $this->assertSame(ST_PHASE_THREE_ACTION, $this->h->stateId());
        $this->assertSame($first, $this->h->activePlayerId());
        $this->assertSame($hand, $this->hand($first));
        $this->assertSame($board, $this->board($first));
        $this->assertSame($goods, $this->goods($first));
        $this->assertSame($stack, $this->h->read(fn() => Globals::getStack()));
        $this->assertSame([], DbState::diff($turnStart, $this->table()));
    }

    /** Without `gamelog` and the move number, which an undo leaves alone. */
    private function table(): array
    {
        return DbState::capture(['gamelog'], ['global' => ['3'], 'global_variables' => ['savepointSnapshot']]);
    }

    /** @return list<int> */
    private function hand(int $pId): array
    {
        return $this->h->read(fn() => array_values(Players::get($pId)->getHand()->getIds()));
    }

    /** @return list<int> */
    private function board(int $pId): array
    {
        return $this->h->read(fn() => array_values(Players::get($pId)->getBoard()->getIds()));
    }

    /** @return array<string, int> */
    private function goods(int $pId): array
    {
        return $this->h->read(fn() => Players::get($pId)->getResourcesWithNames(ALL_RESOURCES_LIST));
    }

    /** @return list<int> */
    private function lookout(): array
    {
        return $this->h->read(fn() => array_values(Locations::getInLocation(LOCATION_LOOKOUT)->getIds()));
    }
}
