<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** Game::zombieTurn must leave the quitter's turn without preventing the other players from continuing. */
final class ZombieTest extends TestCase
{
    use PlaysTheGame;

    /** The multiactive Faction choice also needs a zombie path, although no Stack exists yet. */
    #[Group('finding')]
    public function testZombieLeavesFactionChoiceAndTheOtherPlayerCanFinishSetup(): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'chooseFaction');

        $this->zombie(self::A);

        $this->assertSame('chooseFaction', $this->state());
        $this->assertSame([self::B], $this->activePlayers());
        $this->actAs(self::B, 'actIDontCare');
        $this->assertSame('discardCardsGameStart', $this->state());
    }

    /** Opening discard: a zombie keeps their six cards and leaves the other player active. */
    public function testZombieLeavesOpeningDiscardAndTheOtherPlayerCanFinishSetup(): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'discardCardsGameStart');
        $hand = $this->hand(self::A);

        $this->zombie(self::A);

        $this->assertSame('discardCardsGameStart', $this->state());
        $this->assertSame([self::B], $this->activePlayers());
        $this->assertSame($hand, $this->hand(self::A));
        $this->actAs(self::B, 'actDiscardCardsGameStart', [
            'locationsIds' => implode(';', array_slice($this->hand(self::B), 0, 2)),
        ]);
        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    /** One zombie call in Lookout must pick a card and end the whole turn, including its confirmation. */
    #[Group('finding')]
    public function testZombieLookoutPickLeavesTheWholeTurn(): void
    {
        $this->startGame(2, BASE_GAME);
        $hand = count($this->hand(self::A));

        $this->zombie(self::A);

        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->actAs(self::B, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** The default branch finishes a Lookout confirmation left by an earlier action. */
    public function testZombieAtConfirmTurnEndAdvancesLookout(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->actAs(self::A, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
        $this->assertSame('confirmTurnEnd', $this->state());

        $this->zombie(self::A);

        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->actAs(self::B, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** The Action branch passes; the remaining player can pass normally and reach the next round. */
    public function testZombiePassesDuringActionAndTheRoundContinues(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);

        $this->zombie(self::A);

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertTrue($this->h->read(fn(): bool => Players::get(self::A)->isPassed()));
        $this->actAs(self::B, 'actActionPass');
        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    /** The default branch also unwinds a nested choice back to the suspended Action phase. */
    public function testZombieLeavesANestedLocationChoiceAndTheRoundContinues(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_ARCHIVE);
        $this->giveGoods(self::A, ['arrowGrey' => 1]);
        $this->actAs(self::A, 'actPassNextTurn');
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->assertSame('locationActions', $this->state());

        $this->zombie(self::A);

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $notifications = $this->actAs(self::B, 'actActionPass');
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $passes = array_values(array_filter(
            $notifications,
            static fn(array $notification): bool => $notification['type'] === 'playerPassed',
        ));
        $this->assertSame([self::B, self::A], array_column(
            array_column($passes, 'args'),
            'player_id',
        ));
    }

    private function zombie(int $pId): void
    {
        $this->h->arrange(function (Game $game) use ($pId): void {
            $game->DbQuery("UPDATE player SET player_zombie = 1 WHERE player_id = {$pId}");
            $game->reloadPlayersBasicInfos();
            $game->zombieTurn($game->gamestate->state(), $pId);
        }, $pId);
    }

    /** @return list<int> */
    private function activePlayers(): array
    {
        return $this->h->read(fn(Game $game): array => array_map(
            'intval',
            $game->gamestate->getActivePlayerList(),
        ));
    }
}
