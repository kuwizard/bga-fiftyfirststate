<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\TestCase;

/**
 * The stored shape of the Wreck pick's Stack atom. A running table may be waiting in one,
 * so the literals here must not follow the code when it changes.
 */
final class WreckAtomTest extends TestCase
{
    use PlaysTheGame;

    /** Rick, his own Wreck made and the opponent's still to make. */
    public function testResumesAnActionBetweenItsWrecks(): void
    {
        [$rick, $mine, $theirs] = $this->rick();
        $this->putWreckage($mine, 0);
        $this->resume([
            'picks' => ['opponent'],
            'source' => $rick,
            'then' => $this->actionThen($rick) + ['wrecked' => [[self::A, $mine, 0]]],
        ]);

        $args = $this->h->loadPage(self::A)['args'];
        $this->assertSame(
            ['opponent', 1, $rick, [$theirs => [0, 1]]],
            [$args['scope'], $args['remaining'], $args['source'], $args['locations']],
        );
        $log = $this->cardLines($this->choose($theirs, 1));

        $this->assertCount(1, $log);
        $this->assertSame(
            [$rick, $mine, $theirs],
            [$log[0]['args']['fromLocation']->getId(), $log[0]['args']['location']->getId(), $log[0]['args']['location2']->getId()],
        );
        $this->assertSame([1], $this->wrecked($theirs));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    public function testResumesARemoval(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $rats = $this->build(self::A, CARD_CONCRETE_RATS);
        $theirs = $this->build(self::B, CARD_ARENA);
        $this->putWreckage($theirs, 0);
        $this->resume(['picks' => ['remove'], 'source' => $rats, 'then' => $this->actionThen($rats)]);

        $this->assertSame('remove', $this->h->loadPage(self::A)['args']['scope']);
        $log = $this->cardLines($this->choose($theirs, 0));

        $this->assertStringContainsString('remove the Wreckage', $log[0]['log']);
        $this->assertSame([], $this->wrecked($theirs));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** Cult of Madness, one Wreck before its card. */
    public function testResumesABuildingBonus(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $cult = $this->build(self::A, CARD_CULT_OF_MADNESS);
        $hand = count($this->hand(self::A));
        $this->resume([
            'picks' => ['own'],
            'source' => $cult,
            'then' => ['spend' => [], 'bonus' => [RESOURCE_CARD], 'activatorId' => null],
        ]);

        $log = implode(' ', array_column($this->choose($cult, 0), 'log'));

        $this->assertStringContainsString('Wrecks the', $log);
        $this->assertStringContainsString('has a building bonus', $log);
        $this->assertCount($hand + 1, $this->hand(self::A));
    }

    /** A pick already made still gets its line. */
    public function testAZombieBetweenTheWrecksLeavesTheLine(): void
    {
        [$rick, $mine, $theirs] = $this->rick();
        $this->putWreckage($mine, 0);
        $this->resume([
            'picks' => ['opponent'],
            'source' => $rick,
            'then' => $this->actionThen($rick) + ['wrecked' => [[self::A, $mine, 0]]],
        ]);

        $this->h->arrange(function ($game): void {
            $game->DbQuery('UPDATE player SET player_zombie = 1 WHERE player_id = ' . self::A);
            $game->reloadPlayersBasicInfos();
        });
        $this->h->zombie(self::A);
        $log = $this->cardLines($this->h->notifications());

        $this->assertCount(1, $log);
        $this->assertSame($mine, $log[0]['args']['location']->getId());
        $this->assertSame([], $this->wrecked($theirs));
    }

    public function testAnActionWritesThisShape(): void
    {
        [$rick, $mine] = $this->rick();
        $this->giveGoods(self::A, ['worker' => 1]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $rick]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertAtom(
            ['picks' => ['own', 'opponent'], 'source' => $rick, 'then' => $this->actionThen($rick)],
        );
        $this->choose($mine, 1);
        $this->assertAtom(
            [
                'picks' => ['opponent'],
                'source' => $rick,
                'then' => $this->actionThen($rick) + ['wrecked' => [[self::A, $mine, 1]]],
            ],
        );
    }

    public function testABuildingBonusWritesThisShape(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->build(self::B, CARD_ARENA);
        $cult = $this->toHand(self::A, CARD_CULT_OF_MADNESS);
        $this->giveGoods(self::A, ['arrowGrey' => 2]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $cult]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertAtom(
            [
                'picks' => ['opponent', 'opponent', 'own'],
                'source' => $cult,
                'then' => ['spend' => [], 'bonus' => [RESOURCE_CARD], 'activatorId' => null],
            ],
        );
    }

    /** @return array{int, int, int} Rick the Madman Dude, a card of the player's and one of the opponent's */
    private function rick(): array
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);

        return [
            $this->build(self::A, CARD_RICK_THE_MADMAN_DUDE),
            $this->build(self::A, CARD_GUNSMITH),
            $this->build(self::B, CARD_ARENA),
        ];
    }

    private function actionThen(int $cardId): array
    {
        return ['spend' => [], 'bonus' => [], 'processed' => [RESOURCE_WORKER], 'activatorId' => $cardId];
    }

    private function resume(array $atom): void
    {
        $this->h->arrange(function () use ($atom): void {
            Stack::insertOnTop(ST_PHASE_THREE_ACTION);
            Stack::insertOnTopAndFinish(ST_CHOOSE_WRECK_TARGET, $atom);
        });
        $this->assertSame('chooseWreckTarget', $this->state());
    }

    /** MySQL orders the keys of the stored JSON its own way. */
    private function assertAtom(array $expected): void
    {
        $this->assertSame('chooseWreckTarget', $this->state());
        $atom = array_diff_key($this->h->read(fn(): array => Stack::getCtx()), ['uid' => 0, 'state' => 0]);
        foreach ([&$expected, &$atom] as &$sorted) {
            ksort($sorted);
            ksort($sorted['then']);
        }
        unset($sorted);

        $this->assertSame($expected, $atom);
    }

    private function choose(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    private function cardLines(array $notifications): array
    {
        return array_values(array_filter(
            $notifications,
            static fn(array $n): bool => str_contains($n['log'] ?? '', 'uses ${from}'),
        ));
    }

    /** @return int[] */
    private function wrecked(int $id): array
    {
        return $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions());
    }
}
