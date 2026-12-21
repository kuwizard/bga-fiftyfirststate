<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** #25 Concrete Rats: spend a Worker to remove a Wreckage token (WR p.2, `[H12]`). */
final class WreckRemovalTest extends TestCase
{
    use PlaysTheGame;

    public function testRemovesOneTokenFromOwnState(): void
    {
        $id = $this->rats();
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $this->putWreckage($mine, 0);
        $this->putWreckage($mine, 1);
        $workers = $this->goods(self::A)['worker'];

        $this->activate($id);
        $args = $this->h->loadPage(self::A)['args'];
        $this->assertSame(['remove', $id, [$mine => [0, 1]]], [$args['scope'], $args['source'], $args['locations']]);
        $notifications = $this->choose($mine, 1);

        $this->assertSame([0], $this->wrecked($mine));
        $this->assertSame($workers - 1, $this->goods(self::A)['worker']);
        $this->assertContains('wreckageRemoved', array_column($notifications, 'type'));
        $lines = $this->lines($notifications);
        $this->assertCount(1, $lines);
        $this->assertStringContainsString('remove the Wreckage', $lines[0]['log']);
        $this->assertSame('${locationName}', $lines[0]['args']['target']['log']);
        $this->assertSame($mine, $lines[0]['args']['target']['args']['location']->getId());
        $this->assertSame($id, $lines[0]['args']['fromLocation']->getId());
        $this->assertSame($mine, $lines[0]['args']['location']->getId());
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    public function testRemovesATokenFromAnOpponent(): void
    {
        $id = $this->rats();
        $theirs = $this->build(self::B, CARD_ARENA);
        $this->putWreckage($theirs, 0);

        $this->activate($id);
        $lines = $this->lines($this->choose($theirs, 0));

        $this->assertSame([], $this->wrecked($theirs));
        $this->assertStringContainsString('${target}', $lines[0]['log']);
        $this->assertStringContainsString("\${victim_name}'s", $lines[0]['args']['target']['log']);
        $this->assertSame(self::B, $lines[0]['args']['target']['args']['victim_id']);
    }

    public function testOnlyATokenMayBePicked(): void
    {
        $id = $this->rats();
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $this->putWreckage($mine, 0);

        $this->activate($id);

        $this->assertActionRefused(self::A, 'actChooseWreckTarget', ['locationId' => $mine, 'position' => 1], 'Cannot wreck icon');
    }

    public function testIsNotOfferedWithoutAToken(): void
    {
        $id = $this->rats();
        $this->build(self::A, CARD_GUNSMITH);

        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], 'cannot be activated');
    }

    public function testAPassedOpponentKeepsTheirToken(): void
    {
        $id = $this->rats();
        $this->putWreckage($this->build(self::B, CARD_ARENA), 0);
        $this->arranged(fn() => Players::get(self::B)->markAsPassed());

        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], 'cannot be activated');
    }

    public function testResetTurnPutsTheTokenBack(): void
    {
        $id = $this->rats();
        $mine = $this->build(self::A, CARD_GUNSMITH);
        $this->putWreckage($mine, 0);
        $workers = $this->goods(self::A)['worker'];

        $this->activate($id);
        $this->choose($mine, 0);
        $this->actAs(self::A, 'actResetTurn');

        $this->assertSame([0], $this->wrecked($mine));
        $this->assertSame($workers, $this->goods(self::A)['worker']);
    }

    private function rats(): int
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_CONCRETE_RATS);
        $this->giveGoods(self::A, ['worker' => 1]);

        return $id;
    }

    private function activate(int $id): void
    {
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->assertSame('chooseWreckTarget', $this->state());
    }

    private function choose(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    private function lines(array $notifications): array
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
