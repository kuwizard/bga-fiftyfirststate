<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use PHPUnit\Framework\Attributes\DataProvider;

final class BaseActionBTest extends \BgaTools\Tests\Game\BaseActionBTest
{
    use AgainstTheVirtualPlayer;

    /** RB p.18: "when playing against a Virtual Player [...] this action has no effect". So it is not offered. */
    #[DataProvider('stealableResourceChoices')]
    public function testThievesCaravanStealsEveryPrintedResource(string $resource): void
    {
        $this->startGame(1, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_THIEVES_CARAVAN);
        $this->build(VIRTUAL_PLAYER_ID, CARD_FUEL_TANK);
        // The player's own Goods are not there to take either
        $this->giveGoods(self::A, ['worker' => 2, $resource => 1]);

        $this->assertArrayNotHasKey($id, $this->h->loadPage(self::A)['args']['_private']['locations']);
        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], 'This location cannot be activated');
    }
}
