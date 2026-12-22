<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use Bga\Games\Fiftyfirststate\Managers\Locations;

final class KeepAndRuinTest extends \BgaTools\Tests\Game\KeepAndRuinTest
{
    use AgainstTheVirtualPlayer;

    /** RB p.13: it attacks Locations by their Types, a Ruins is no target, not even for a card that matches any. */
    public function testRuinsFromHandCannotBeRazed(): void
    {
        $this->startGame(1, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_ROBERT_THE_FIXER);
        $held = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->giveGoods(self::A, ['gun' => 1]);
        $this->virtualPlayerAttacks();
        $this->deckTop([CARD_PILE]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $held]);
        [$ruins] = array_values(array_diff($this->board(self::A), [$id]));
        $this->actAs(self::A, 'actConfirmTurnEnd');

        // Robert, the only Location with a front, is what the attack hits
        $this->assertSame([true, true], $this->h->read(
            fn(): array => [Locations::get($id)->isRuined(), Locations::get($ruins)->isHiddenRuin()],
        ));
        $this->assertContains($ruins, $this->board(self::A));
    }
}
