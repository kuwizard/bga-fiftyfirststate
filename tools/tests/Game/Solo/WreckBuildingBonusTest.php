<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use Bga\Games\Fiftyfirststate\Managers\Locations;

final class WreckBuildingBonusTest extends \BgaTools\Tests\Game\WreckBuildingBonusTest
{
    use AgainstTheVirtualPlayer;

    /** `[H7]`: both Wrecks in an opponent's State go to the only opponent there is. */
    public function testCultOfMadnessDrawsAfterTheLastWreck(): void
    {
        $this->startGame(1, WRECKAGE);
        $this->toActionPhase(self::A);
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $its = $this->build(VIRTUAL_PLAYER_ID, CARD_ARENA);
        $id = $this->toHand(self::A, CARD_CULT_OF_MADNESS);
        $this->giveGoods(self::A, ['arrowGrey' => 2]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $hand = count($this->hand(self::A));

        foreach ([[$its, 0], [$its, 1], [$mine, 0]] as [$locationId, $position]) {
            $this->assertCount($hand, $this->hand(self::A));
            $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
        }

        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertSame([[0, 1], [0]], $this->h->read(
            fn(): array => [Locations::get($its)->getWreckedPositions(), Locations::get($mine)->getWreckedPositions()],
        ));
        $this->assertTurnPassedOn();
    }
}
