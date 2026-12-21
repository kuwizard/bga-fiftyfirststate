<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** #26 Rubble Crew: its Production moves a Wreckage token within its owner's State (RB p.9, `[H8]`). */
final class WreckMoveTest extends TestCase
{
    use PlaysTheGame;

    public function testProductionPausesForTheOwnerOnly(): void
    {
        $this->startGame(2, WRECKAGE);
        $crew = $this->build(self::B, CARD_RUBBLE_CREW);
        $from = $this->build(self::B, CARD_GUNSMITH);
        $to = $this->build(self::B, CARD_ARENA);
        $this->putWreckage($from, 0);

        $this->toActionPhase(self::A);

        $this->assertSame(['productionMoveWreckage', self::B], [$this->state(), $this->active()]);
        $args = $this->h->loadPage(self::B)['args'];
        $this->assertSame([$crew, false], [$args['source'], $args['inTurn']]);
        $this->assertSame([$from => [0]], $args['from']);
        $this->assertArrayHasKey($to, $args['to']);
        $this->assertArrayHasKey($crew, $args['to']);
        $this->assertArrayNotHasKey($from, $args['to'], 'A token never moves within one card');

        $notifications = $this->move(self::B, $from, 0, $to, 0);

        $this->assertSame([[], [0]], [$this->wrecked($from), $this->wrecked($to)]);
        $this->assertContains('wreckageMoved', array_column($notifications, 'type'));
        $this->assertNotContains('locationWrecked', array_column($notifications, 'type'));
        $this->assertStringContainsString('Phase 3', implode(' ', array_column($notifications, 'log')));
        $this->assertSame(['phaseThreeAction', self::A], [$this->state(), $this->active()]);
    }

    /** `[H8]`: the card limits only where the token goes. */
    public function testTakesATokenFromAnOpponent(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_RUBBLE_CREW);
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $theirs = $this->build(self::B, CARD_ARENA);
        $this->putWreckage($theirs, 0);
        $this->toActionPhase(self::A);

        $args = $this->h->loadPage(self::A)['args'];
        $this->assertSame([$theirs => [0]], $args['from']);
        $this->assertArrayNotHasKey($theirs, $args['to'], 'A token only lands in the owner\'s State');

        $notifications = $this->move(self::A, $theirs, 0, $mine, 0);

        $this->assertSame([[], [0]], [$this->wrecked($theirs), $this->wrecked($mine)]);
        $moved = array_column($notifications, 'args', 'type')['wreckageMoved'];
        $this->assertStringContainsString("\${victim_name}'s", $moved['target']['log']);
        $this->assertSame('${locationName}', $moved['target2']['log']);
    }

    /** RB p.11 */
    public function testAPassedOpponentKeepsTheirToken(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->putWreckage($this->build(self::B, CARD_ARENA), 0);
        $this->arranged(fn() => Players::get(self::B)->markAsPassed());
        $id = $this->toHand(self::A, CARD_RUBBLE_CREW);
        $this->giveGoods(self::A, ['arrowGrey' => 1]);

        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame('confirmTurnEnd', $this->state());
    }

    public function testTheMoveIsOptional(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_RUBBLE_CREW);
        $from = $this->build(self::A, CARD_GUNSMITH);
        $this->putWreckage($from, 0);
        $this->toActionPhase(self::A);

        $this->assertActionRefused(self::A, 'actResetTurn', [], 'no turn to reset');
        $this->actAs(self::A, 'actPassMoveWreckage');

        $this->assertSame([0], $this->wrecked($from));
        $this->assertSame('phaseThreeAction', $this->state());
    }

    public function testNothingIsAskedWithoutAToken(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_RUBBLE_CREW);
        $this->build(self::A, CARD_GUNSMITH);

        $this->toActionPhase(self::A);

        $this->assertSame('phaseThreeAction', $this->state());
    }

    public function testAMoveOntoTheSameCardIsRefused(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_RUBBLE_CREW);
        $from = $this->build(self::A, CARD_GUNSMITH);
        $this->putWreckage($from, 0);
        $this->toActionPhase(self::A);

        $this->assertActionRefused(
            self::A,
            'actMoveWreckage',
            ['fromId' => $from, 'fromPosition' => 0, 'toId' => $from, 'toPosition' => 1],
            'Cannot move Wreckage',
        );
    }

    /** RB p.9: a Production Location produces when built. */
    public function testBuildingItAsksAtOnce(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $from = $this->build(self::A, CARD_GUNSMITH);
        $to = $this->build(self::A, CARD_ARENA);
        $this->putWreckage($from, 0);
        $id = $this->toHand(self::A, CARD_RUBBLE_CREW);
        $this->giveGoods(self::A, ['arrowGrey' => 1]);

        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertSame('productionMoveWreckage', $this->state());
        $this->assertTrue($this->h->loadPage(self::A)['args']['inTurn']);
        $this->move(self::A, $from, 0, $to, 0);

        $this->assertSame([0], $this->wrecked($to));
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actResetTurn');
        $this->assertSame([[0], []], [$this->wrecked($from), $this->wrecked($to)]);
    }

    private function move(int $pId, int $fromId, int $fromPosition, int $toId, int $toPosition): array
    {
        return $this->actAs($pId, 'actMoveWreckage', compact('fromId', 'fromPosition', 'toId', 'toPosition'));
    }

    /** @return int[] */
    private function wrecked(int $id): array
    {
        return $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions());
    }
}
