<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

final class ChooseWreckTargetTest extends \BgaTools\Tests\Game\ChooseWreckTargetTest
{
    use AgainstTheVirtualPlayer;

    /** RB p.14: once it has passed the player "can no longer interact with the Virtual Player". */
    public function testAPassedOpponentIsNotATarget(): void
    {
        $this->startGame(1, environment: 'studio');
        $this->toActionPhase(self::A);
        $own = $this->build(self::A, CARD_SCRAP_METAL);
        $its = $this->build(VIRTUAL_PLAYER_ID, CARD_GUNSMITH);
        $this->markOpponentAsPassed();

        $this->h->debug(self::A, 'debug_wreck', ['any', '1']);

        $this->assertEquals([$own => [0]], $this->h->loadPage(self::A)['args']['locations']);
        $this->assertActionRefused(self::A, 'actChooseWreckTarget', ['locationId' => $its, 'position' => 0], 'Cannot wreck');
    }
}
