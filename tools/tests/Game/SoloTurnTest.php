<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The solo Action phase, RB p.13: turns alternate, the Virtual Player claims Connections, and who passes when. */
final class SoloTurnTest extends TestCase
{
    use PlaysTheGame;

    /** "You always play first during the Action Phase." */
    public function testThePlayerStarts(): void
    {
        $this->solo();

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertCount(2, $this->available());
        $this->assertSame(0, $this->virtualPlayer()['score']);
    }

    /** "choose one at random and return the other card back face up onto its pile" */
    #[DataProvider('rolls')]
    public function testItClaimsOneOfTwoConnectionsAtRandom(int $roll): void
    {
        $this->solo();
        $both = $this->available();
        $this->h->queueRand($roll);
        $sent = $this->takeATurn();

        $this->assertSame([$both[1 - $roll]], $this->available());
        $this->assertSame(
            [LOCATION_CONNECTIONS_BLUE_DISCARD, LOCATION_CONNECTIONS_RED_DISCARD][$roll],
            $this->h->read(fn(): string => Connections::getLocation($both[$roll])),
        );
        $this->assertSame(2, $this->virtualPlayer()['score']);
        [$claim] = $this->ofType($sent, 'virtualPlayerClaimsConnection');
        $this->assertStringContainsString('picked at random', $claim['log']);
        $this->assertSame(['Blue', 'Red'][$roll], $claim['args']['deckName']);
        $this->assertSame([$both[$roll], 0, 2], [$claim['args']['id'], $claim['args']['player_id'], $claim['args']['score']]);
        $this->assertSame(['score', 'score'], $claim['args']['resourcesList']);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    public static function rolls(): iterable
    {
        yield 'blue' => [0];
        yield 'red' => [1];
    }

    /** RB p.14, the example round: the player takes one, the Virtual Player the other. */
    public function testItClaimsTheOneThePlayerLeft(): void
    {
        $this->solo();
        [$blue, $red] = $this->available();
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actTakeConnection', ['id' => $blue]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        // Its turn waits for the end of the player's
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->assertSame([$red], $this->available());

        $sent = $this->actAs(self::A, 'actConfirmTurnEnd');

        $this->assertSame([], $this->available());
        [$claim] = $this->ofType($sent, 'virtualPlayerClaimsConnection');
        $this->assertStringNotContainsString('random', $claim['log']);
        $this->assertSame(2, $this->virtualPlayer()['score']);
    }

    public function testItClaimsOneATurnUntilNoneIsLeft(): void
    {
        $this->solo();
        $this->takeATurn();
        $this->assertCount(1, $this->available());
        $this->takeATurn();
        $this->assertCount(0, $this->available());
        $this->assertSame(VP_MODE_CONNECTIONS, $this->mode());
        // Then it attacks: with a card that matches none of the Quarries
        $this->deckTop([CARD_CHURCH]);
        $sent = $this->takeATurn();

        $this->assertSame([], $this->ofType($sent, 'virtualPlayerClaimsConnection'));
        $this->assertCount(1, $this->ofType($sent, 'virtualPlayerRevealsCard'));
        $this->assertSame(VP_MODE_RAZE, $this->mode());
        $this->assertSame(4, $this->virtualPlayer()['score']);
        $this->assertFalse($this->virtualPlayer()['passed']);
        $this->assertSame('phaseThreeAction', $this->state());
    }

    /** "once you pass [...] the Virtual Player passes on his next Action": it claims nothing more. */
    public function testItPassesRightAfterThePlayerAndTheNextRoundStartsAfresh(): void
    {
        $this->solo();
        $this->takeATurn();
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame([self::A, VIRTUAL_PLAYER_ID], array_column(array_column($this->ofType($sent, 'playerPassed'), 'args'), 'player_id'));
        $this->assertSame([], $this->ofType($sent, 'virtualPlayerClaimsConnection'));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertFalse($this->virtualPlayer()['passed']);
        $this->assertSame(VP_MODE_CONNECTIONS, $this->mode());
        // The points stay
        $this->assertSame(2, $this->virtualPlayer()['score']);

        $this->answerUntil('phaseThreeAction');
        $this->takeATurn();
        $this->assertSame(4, $this->virtualPlayer()['score']);
    }

    /** RB p.14: "Monica may now take any number of consecutive Actions". */
    public function testAfterItPassesThePlayerPlaysOnAlone(): void
    {
        $this->solo();
        $this->h->arrange(function (): void {
            Globals::setVpPassed(true);
            // The turn queued when the player's began
            Globals::setStack(array_values(array_filter(
                Globals::getStack(),
                static fn(array $atom): bool => $atom['state'] !== ST_VIRTUAL_PLAYER_TURN,
            )));
        });
        $this->takeATurn();
        $this->takeATurn();

        $this->assertCount(2, $this->available());
        $this->assertSame(0, $this->virtualPlayer()['score']);
        $sent = $this->actAs(self::A, 'actActionPass');
        $this->assertCount(1, $this->ofType($sent, 'playerPassed'));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    /** Cancelling an action re-enters the turn: still one turn of the Virtual Player after it. */
    public function testCancellingAnActionDoesNotGiveItASecondTurn(): void
    {
        $this->solo();
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => true]);
        $this->actAs(self::A, 'actUndo');
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(1, $this->turnsQueued());

        $sent = $this->takeATurn();
        $this->assertCount(1, $this->ofType($sent, 'virtualPlayerClaimsConnection'));

        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => true]);
        $this->actAs(self::A, 'actUndo');
        $sent = $this->actAs(self::A, 'actActionPass');
        $this->assertCount(2, $this->ofType($sent, 'playerPassed'));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    /** Reset turn goes back to after the Virtual Player's last turn, so it cannot reroll the claim. */
    public function testResetTurnKeepsWhatItClaimed(): void
    {
        $this->solo();
        $this->takeATurn();
        $left = $this->available();
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actTakeConnection', ['id' => $left[0]]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame($left, $this->available());
        $this->assertSame(2, $this->virtualPlayer()['score']);
        $this->assertSame(1, $this->turnsQueued());
        $this->takeATurn();
        $this->assertSame(4, $this->virtualPlayer()['score']);
    }

    public function testAPassChosenInAdvanceIsFollowedByItsPass(): void
    {
        $this->solo();
        $this->actAs(self::A, 'actPassNextTurn');
        $sent = $this->takeATurn();

        $this->assertCount(1, $this->ofType($sent, 'virtualPlayerClaimsConnection'));
        $this->assertCount(2, $this->ofType($sent, 'playerPassed'));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    public function testATableOfTwoHasNoSuchTurn(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);

        $this->assertSame(0, $this->turnsQueued());
    }

    private function solo(): void
    {
        $this->startSolo();
        $this->toActionPhase(self::A);
    }

    /**
     * An Action that touches nothing the tests look at: a Location built.
     *
     * @return list<array> what was sent when the turn ended
     */
    private function takeATurn(): array
    {
        $this->toHand(self::A, CARD_QUARRY);
        $this->giveGoods(self::A, ['arrowGrey' => 3]);
        $before = count($this->h->notifications());
        $this->buildFromHand(self::A, CARD_QUARRY);

        return array_slice($this->h->notifications(), $before);
    }

    /** @return list<int> blue first */
    private function available(): array
    {
        return $this->h->read(fn(): array => array_values(Connections::getBothAvailable()->getIds()));
    }

    private function virtualPlayer(): array
    {
        return $this->h->loadPage(self::A)['gamedatas']['virtualPlayer'];
    }

    private function mode(): string
    {
        return $this->h->read(fn(): string => Globals::getVpMode());
    }

    private function turnsQueued(): int
    {
        return count(array_keys(array_column($this->stack(), 'state'), ST_VIRTUAL_PLAYER_TURN, true));
    }

    /** @return list<array> */
    private function ofType(array $notifications, string $type): array
    {
        return array_values(array_filter($notifications, static fn(array $n): bool => $n['type'] === $type));
    }
}
