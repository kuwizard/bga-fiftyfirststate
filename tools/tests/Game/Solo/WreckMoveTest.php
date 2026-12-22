<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

final class WreckMoveTest extends \BgaTools\Tests\Game\WreckMoveTest
{
    use AgainstTheVirtualPlayer;

    /** RB p.13: it gains nothing in the Production phase, so its Rubble Crew moves nothing. */
    public function testProductionPausesForTheOwnerOnly(): void
    {
        $this->startGame(1, WRECKAGE);
        $this->build(VIRTUAL_PLAYER_ID, CARD_RUBBLE_CREW);
        $this->build(VIRTUAL_PLAYER_ID, CARD_ARENA);
        $this->putWreckage($this->build(VIRTUAL_PLAYER_ID, CARD_GUNSMITH), 0);

        $this->toActionPhase(self::A);

        $this->assertSame(['phaseThreeAction', self::A], [$this->state(), $this->active()]);
    }
}
