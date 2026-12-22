<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** WR p.2 "Solo game", p.3 "Locations with no Type": what Wreckage changes for the Virtual Player's turns, and its log lines. */
final class SoloWreckageTest extends TestCase
{
    use PlaysTheGame;

    /** WR p.1, p.2: the attack misses what it would have hit. */
    public function testAWreckedTypeIsNotHit(): void
    {
        $this->solo();
        $gunsmith = $this->build(self::A, CARD_GUNSMITH); // Gun / Contact
        $this->putWreckage($gunsmith, 0);
        $this->deckTop([CARD_ARENA]); // Gun / Ammo
        $this->endTurn();

        $this->assertFalse($this->isRuined($gunsmith));
        $this->assertSame(0, $this->virtualPlayerScore());
    }

    /** WR p.3: "When the Virtual Player attacks, all card Types match these cards." The tokens go with the Raze. */
    public function testAFullyWreckedLocationIsHitByAnyCard(): void
    {
        $this->solo();
        $shelter = $this->build(self::A, CARD_SHELTER); // Iron
        $this->putWreckage($shelter, 0);
        $this->deckTop([CARD_CHURCH]);
        $this->endTurn();

        $this->assertTrue($this->isRuined($shelter));
        $this->assertSame([], $this->h->read(fn(): array => Locations::get($shelter)->getWreckedPositions()));
        $this->assertSame(2, $this->virtualPlayerScore());
    }

    /** WR p.3 */
    public function testThePrintedTypelessCardsAreHitByAnyCard(): void
    {
        foreach ([CARD_CHEMICAL_WASTE, CARD_EMPTY_LOT, CARD_THE_CRATER, CARD_PILE, CARD_DEMOLISION_HUB] as $card) {
            $this->solo();
            $id = $this->build(self::A, $card);
            $this->deckTop([CARD_CHURCH]);
            $this->endTurn();

            $this->assertTrue($this->isRuined($id), $card);
            $this->h->dropTable();
        }
    }

    /** WR p.2: "A Wrecked Type in the Virtual Player's State no longer matches", so the Appalachians can't Rebuild with it. */
    public function testAWreckedTypeInItsStateDoesNotRebuild(): void
    {
        foreach ([false, true] as $wrecked) {
            $this->solo(SOLO_APPALACHIANS, VP_MODE_REBUILD);
            $this->arranged(fn() => Locations::moveAllInLocation([LOCATION_BOARD, VIRTUAL_PLAYER_ID], LOCATION_DISCARD));
            $gunsmith = $this->build(VIRTUAL_PLAYER_ID, CARD_GUNSMITH);
            if ($wrecked) {
                $this->putWreckage($gunsmith, 0);
            }
            $this->deckTop([CARD_ARENA]);
            $this->endTurn();

            $this->assertSame($wrecked ? 0 : 1, $this->virtualPlayerScore());
            $this->h->dropTable();
        }
    }

    /** WR p.2: the tokens of a Razed Location of its go back to the supply. */
    public function testARazedLocationOfItsLosesItsTokens(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_ARENA);
        $this->putWreckage($id, 0);
        $this->giveGoods(self::A, ['arrowRed' => 5]);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $id]);

        $this->assertSame([LOCATION_DISCARD, []], $this->h->read(
            fn(): array => [Locations::getLocation($id), Locations::get($id)->getWreckedPositions()],
        ));
    }

    /** The token stays through the rounds (WR p.2), and the page shows it. */
    public function testItsLocationKeepsItsTokenInTheNextRound(): void
    {
        $this->solo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_ARENA);
        $this->putWreckage($id, 1);
        $this->actAs(self::A, 'actActionPass');
        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame([1], $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions()));
        $state = array_merge(...array_values($this->h->loadPage(self::A)['gamedatas']['virtualPlayer']['locations']));
        $this->assertSame([$id => [1]], array_filter(array_column($state, 'wreckedIcons', 'id')));
    }

    /** Both ways a Wreck is told, a removal and a move: the card with its tooltip, its owner by a name to translate. */
    public function testTheLogNamesTheVirtualPlayer(): void
    {
        // It claims Connections meanwhile: after an attack it could pass, and be out of reach
        $this->solo(mode: VP_MODE_CONNECTIONS);
        $arena = $this->build(VIRTUAL_PLAYER_ID, CARD_ARENA);
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $lines = [];

        $this->toWreckPick('opponent');
        $lines['Wrecks the'] = $this->wreckOn($arena, 0);
        foreach ([[CARD_KILL_TEAM, 'gun', 1, 'to Wreck'], [CARD_CONCRETE_RATS, 'worker', 0, 'to remove']] as [$card, $goods, $position, $text]) {
            $id = $this->build(self::A, $card);
            $this->giveGoods(self::A, [$goods => 1]);
            $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
            while ($this->state() === 'chooseResourceSource') {
                $this->payFromFirstSource();
            }
            $lines[$text] = $this->wreckOn($arena, $position);
            $this->endTurn();
        }
        $crew = $this->toHand(self::A, CARD_RUBBLE_CREW);
        $this->giveGoods(self::A, ['arrowGrey' => 1]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $crew]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $lines['to move Wreckage'] = $this->actAs(
            self::A, 'actMoveWreckage', ['fromId' => $arena, 'fromPosition' => 1, 'toId' => $mine, 'toPosition' => 0],
        );

        foreach ($lines as $text => $sent) {
            $found = array_values(array_filter($sent, static fn(array $n): bool => str_contains($n['log'] ?? '', $text)));
            $this->assertCount(1, $found, $text);
            $target = $found[0]['args']['target'];
            $this->assertSame('${victim_name}\'s ${locationName}', $target['log'], $text);
            $this->assertSame([VIRTUAL_PLAYER_ID, 'Virtual Player'], [$target['args']['victim_id'], $target['args']['victim_name']], $text);
            $this->assertSame(['locationName', 'victim_name'], $target['args']['i18n'], $text);
            $this->assertSame($arena, $target['args']['location']->getId(), $text);
        }
    }

    /** On an Action turn with no Connection left and none of the Goods of the Production phase. */
    private function solo(int $opponent = SOLO_STANDARD, string $mode = VP_MODE_RAZE): void
    {
        $this->startSolo($opponent, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->arranged(function () use ($mode): void {
            Globals::setVpMode($mode);
            Players::removeAllResources(self::A);
        });
    }

    /** Whatever it takes to end the turn: two workers for a gun, when nothing has been done in it */
    private function endTurn(): void
    {
        if ($this->state() === 'phaseThreeAction') {
            $this->giveGoods(self::A, ['worker' => 2]);
            $this->actAs(self::A, 'actSpendWorkers');
            $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'gun']);
        }
        while ($this->state() !== 'phaseThreeAction') {
            $this->actAs(self::A, $this->state() === 'confirmTurnEnd' ? 'actConfirmTurnEnd' : 'actDoNotActivateAgain');
        }
    }

    private function wreckOn(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    private function isRuined(int $id): bool
    {
        return $this->h->read(fn(): bool => Locations::get($id)->isRuined());
    }

    private function virtualPlayerScore(): int
    {
        return $this->h->read(Globals::getVpScore(...));
    }
}
