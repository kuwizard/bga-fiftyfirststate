<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\StateType;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** A state's zombie() must leave the quitter's turn without preventing the other players from continuing. */
final class ZombieTest extends TestCase
{
    use PlaysTheGame;

    /** The multiactive Faction choice also needs a zombie path, although no Stack exists yet. */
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

    /** Zombie at the confirmation finishes a Lookout confirmation left by an earlier action. */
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

    /** A zombie in the Action phase passes; the remaining player can pass normally and reach the next round. */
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

    /** Zombie in a nested choice unwinds a nested choice back to the suspended Action phase. */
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

    /** The next player has not acted: Undo and the Shield must both lead back to their Action menu. */
    public function testZombieAtConfirmTurnEndLeavesTheNextPlayerTheirAction(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $shielded = $this->build(self::B, CARD_CHURCH);
        $this->giveGoods(self::B, ['defence' => 1]);
        $this->gainFuelForWorkers(self::A);
        $this->assertSame('confirmTurnEnd', $this->state());

        $this->zombie(self::A);

        $this->assertNextPlayerHasTheirAction($shielded);
    }

    /** The Shield choice opened from the confirmation is left by the same way. */
    public function testZombiePlacingAShieldAfterTheirActionLeavesTheNextPlayerTheirAction(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_SHELTER);
        $shielded = $this->build(self::B, CARD_CHURCH);
        $this->giveGoods(self::A, ['defence' => 1]);
        $this->giveGoods(self::B, ['defence' => 1]);
        $this->gainFuelForWorkers(self::A);
        $this->actAs(self::A, 'actEnablePlaceDefenceState');

        $this->zombie(self::A);

        $this->assertNextPlayerHasTheirAction($shielded);
    }

    public function testZombieAtActivateSecondTimeLeavesNoConfirmationBehind(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $hideout = $this->build(self::A, CARD_HIDEOUT);
        $this->toDeal(self::A, CARD_FUEL_TANK);
        $this->toDeal(self::A, CARD_QUARRY);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $hideout]);
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => 'fuel']);
        $this->assertSame('activateSecondTime', $this->state());
        $this->assertTrue($this->h->read(fn(): bool => Globals::isAddConfirmTurnEnd()));

        $this->zombie(self::A);

        $this->assertNoFlagIsLeft();
    }

    public function testZombieAtActivateSpendWorkersAgainLeavesNoConfirmationBehind(): void
    {
        $this->startGame(3, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->giveGoods(self::A, ['worker' => 4]);
        $this->gainFuelForWorkers(self::A);
        $this->assertSame('activateSpendWorkersAgain', $this->state());
        $this->assertTrue($this->h->read(fn(): bool => Globals::isAddConfirmTurnEnd()));

        $this->zombie(self::A);

        $this->assertNoFlagIsLeft();
    }

    /** BGA calls the state's zombie() and there is no fallback: every state with a player to move needs one. */
    public function testEveryPlayerStateHasAZombie(): void
    {
        $this->startGame(2);

        $missing = $this->h->read(static function (Game $game): array {
            $missing = [];
            foreach ($game->gamestate->states() as $state) {
                $isPlayerState = in_array($state['type'], [StateType::ACTIVE_PLAYER, StateType::MULTIPLE_ACTIVE_PLAYER], true);
                if ($isPlayerState && !method_exists($state['object'], 'zombie')) {
                    $missing[] = $state['name'];
                }
            }

            return $missing;
        });

        $this->assertSame([], $missing);
    }

    private function gainFuelForWorkers(int $pId): void
    {
        $this->actAs($pId, 'actSpendWorkers');
        $this->actAs($pId, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
    }

    private function assertNextPlayerHasTheirAction(int $shielded): void
    {
        $this->assertNoFlagIsLeft();
        $this->actAs(self::B, 'actEnablePlaceDefenceState');
        $this->actAs(self::B, 'actUndo');
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());

        $this->actAs(self::B, 'actEnablePlaceDefenceState');
        $this->actAs(self::B, 'actPlaceDefence', ['id' => $shielded]);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
    }

    private function assertNoFlagIsLeft(): void
    {
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());
        $this->assertFalse($this->h->read(fn(): bool => Globals::isActionDone()), 'actionDone');
        $this->assertFalse($this->h->read(fn(): bool => Globals::isAddConfirmTurnEnd()), 'addConfirmTurnEnd');
    }

    private function zombie(int $pId): void
    {
        $this->h->arrange(function (Game $game) use ($pId): void {
            $game->DbQuery("UPDATE player SET player_zombie = 1 WHERE player_id = {$pId}");
            $game->reloadPlayersBasicInfos();
        });
        $this->h->zombie($pId);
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
