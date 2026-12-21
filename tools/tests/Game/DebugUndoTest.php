<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** `debug_undo` and the Studio end of the game, which stays open for it. */
final class DebugUndoTest extends TestCase
{
    use PlaysTheGame;

    public function testStudioGameEndStaysOpenAndUndoReturnsToTheLastAction(): void
    {
        $this->toLastPass();

        $this->assertSame('studioGameOver', $this->state());

        $notifications = $this->h->debug(self::A, 'debug_undo');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertContains('studioReload', array_column($notifications, 'type'));
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame('studioGameOver', $this->state());
    }

    public function testEveryCallGoesOneActionFurtherBack(): void
    {
        $this->toLastPass();

        $this->h->debug(self::A, 'debug_undo');
        $this->h->debug(self::A, 'debug_undo');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    public function testZombieEndsAFinishedStudioGame(): void
    {
        $this->toLastPass();

        $pId = $this->active();
        $this->h->arrange(fn(Game $game) => $game->zombieTurn($game->gamestate->state(), $pId), $pId);

        $this->assertSame('gameEnd', $this->state());
    }

    public function testRefusedOutsideStudio(): void
    {
        $this->startGame(2);

        $this->expectExceptionMessage('only available in Studio');
        $this->h->debug(self::A, 'debug_undo');
    }

    /** Placing a Shield, taking it back with debug_undo and playing on: Reset turn is still the turn's beginning. */
    public function testResetTurnAfterADebugUndoGoesToTheStartOfTheTurn(): void
    {
        $this->startGame(2, BASE_GAME, environment: 'studio');
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $school = $this->build(self::A, CARD_SCHOOL);
        $this->giveGoods(self::A, ['defence' => 2]);
        $goods = $this->goods(self::A);

        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        $this->actAs(self::A, 'actPlaceDefence', ['id' => $school]);
        $this->h->debug(self::A, 'debug_undo');
        $this->assertSame('placeDefence', $this->state());
        $this->actAs(self::A, 'actPlaceDefence', ['id' => $school]);
        $take = $this->h->loadPage(self::A)['args']['connectionsToTake'][0];
        $this->actAs(self::A, 'actTakeConnection', ['id' => $take]);
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame($goods, $this->goods(self::A));
    }

    /** Going back past the start of the turn moves the undo point there: Reset turn does not return to the later turn. */
    public function testDebugUndoPastTheStartOfTheTurnMovesTheResetPoint(): void
    {
        $this->startGame(2, BASE_GAME, environment: 'studio');
        $this->toActionPhase(self::A);
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame(self::B, $this->active());

        $this->h->debug(self::B, 'debug_undo');
        $this->assertSame(self::A, $this->active());
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    /** Two players, one of them at 25 VP, both pass: B's pass is the last action. */
    private function toLastPass(): void
    {
        $this->startGame(2, BASE_GAME, environment: 'studio');
        $this->toActionPhase(self::A);
        $this->arranged(function (): void {
            Players::get(self::A)->increaseResource(RESOURCE_VP, 25);
        });
        $this->actAs(self::A, 'actActionPass');
        $this->actAs(self::B, 'actActionPass');
    }
}
