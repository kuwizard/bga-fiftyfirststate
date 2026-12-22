<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.7, p.10: every Faction board produces and its three printed Actions can each be used once per round. */
class FactionTest extends TestCase
{
    use PlaysTheGame;

    public static function factionBoards(): iterable
    {
        $boards = [
            'New York' => [
                FACTION_NEW_YORK,
                ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1, 'card' => 1],
                [
                    ['spend' => ['iron' => 1], 'gain' => ['arrowGrey' => 1]],
                    ['spend' => ['gun' => 1], 'gain' => ['arrowRed' => 2]],
                    ['spend' => ['fuel' => 2], 'gain' => ['arrowBlue' => 2]],
                ],
            ],
            'Appalachian Federation' => [
                FACTION_APPALACHIAN,
                ['worker' => 3, 'brick' => 1, 'arrowGrey' => 1, 'card' => 1],
                [
                    ['spend' => ['brick' => 1, 'card' => 1], 'gain' => ['arrowGrey' => 2]],
                    ['spend' => ['gun' => 1], 'gain' => ['arrowRed' => 2]],
                    ['spend' => ['fuel' => 1], 'gain' => ['arrowBlue' => 2]],
                ],
            ],
            'Mutants Union' => [
                FACTION_MUTANTS,
                ['worker' => 3, 'gun' => 1, 'arrowGrey' => 1, 'card' => 1],
                [
                    ['spend' => ['iron' => 2], 'gain' => ['arrowGrey' => 2]],
                    ['spend' => ['gun' => 1], 'gain' => ['arrowRed' => 3]],
                    ['spend' => ['fuel' => 1], 'gain' => ['arrowBlue' => 1]],
                ],
            ],
            'The Merchants Guild' => [
                FACTION_MERCHANTS,
                ['worker' => 3, 'fuel' => 1, 'arrowGrey' => 1, 'card' => 1],
                [
                    ['spend' => ['iron' => 2], 'gain' => ['arrowGrey' => 2]],
                    ['spend' => ['gun' => 1], 'gain' => ['arrowRed' => 2]],
                    ['spend' => ['fuel' => 1], 'gain' => ['arrowBlue' => 3]],
                ],
            ],
        ];
        foreach ($boards as $name => [$faction, $production, $actions]) {
            foreach ([1, 2] as $side) {
                yield "{$name} / side {$side}" => [$faction, $side, $production, $actions];
            }
        }
    }

    /**
     * The board faces in Data\Factions give the expected values. RB p.10: spent Goods mark an Action as used;
     * Cleanup makes all three available again, then the board produces its printed Goods.
     *
     * @param array<string, int> $production `card` counts drawn Locations
     * @param list<array{spend: array<string, int>, gain: array<string, int>}> $actions
     */
    #[DataProvider('factionBoards')]
    public function testProductionActionsOncePerRoundAndCleanupReset(
        int $faction,
        int $side,
        array $production,
        array $actions,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, $faction, $side);
        $required = [];
        foreach ($actions as $action) {
            foreach ($action['spend'] as $resource => $amount) {
                if ($resource !== 'card') {
                    $required[$resource] = ($required[$resource] ?? 0) + $amount;
                }
            }
        }
        $this->giveGoods(self::A, $required);
        $zero = array_map(static fn(): int => 0, $this->goods(self::A));

        foreach ($actions as $id => $action) {
            $before = $this->goods(self::A);
            $hand = count($this->hand(self::A));
            $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
            $args = $this->h->loadPage(self::A)['args']['actions'];
            $this->assertArrayHasKey($id, $args);
            $this->assertSame($this->resourceCountsToList($action['spend']), $args[$id]['spendRequirements']);
            $this->assertSame($this->resourceCountsToList($action['gain']), $args[$id]['bonus']);

            $this->actAs(self::A, 'actFactionAct', ['id' => $id]);
            while (in_array($this->state(), ['discardLocationForResources', 'chooseResourceSource'], true)) {
                if ($this->state() === 'discardLocationForResources') {
                    $this->actAs(self::A, 'actDiscardLocation', ['id' => $this->hand(self::A)[0]]);
                } else {
                    $this->payFromFirstSource();
                }
            }

            $this->assertSame('confirmTurnEnd', $this->state());
            $expected = $before;
            foreach ($action['spend'] as $resource => $amount) {
                if ($resource !== 'card') {
                    $expected[$resource] -= $amount;
                }
            }
            $this->addGoods($expected, $action['gain']);
            $this->assertSame($expected, $this->goods(self::A));
            $this->assertCount(
                $hand - ($action['spend']['card'] ?? 0) + ($action['gain']['card'] ?? 0),
                $this->hand(self::A),
            );
            $this->assertSame(
                array_map(static fn(int $number): int => $number <= $id ? 1 : 0, range(0, 2)),
                $this->usedActions($faction),
            );
            $available = $this->h->read(
                fn(): array => array_keys(Players::get(self::A)->getAvailableFactionActions()),
            );
            $this->assertNotContains($id, $available);

            $this->actAs(self::A, 'actConfirmTurnEnd');
            if ($this->active() === self::B) {
                $this->actAs(self::B, 'actActionPass');
            }
            $this->assertSame(self::A, $this->active());
        }

        $this->assertSame([1, 1, 1], $this->usedActions($faction));
        $this->assertSame([], $this->h->read(
            fn(): array => array_keys(Players::get(self::A)->getAvailableFactionActions()),
        ));

        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame([0, 0, 0], $this->usedActions($faction));
        $this->assertSame($zero, $this->goods(self::A));
        $hand = count($this->hand(self::A));
        $this->toActionPhase(self::A);

        $expectedProduction = $zero;
        $this->addGoods($expectedProduction, $production);
        $this->assertSame($expectedProduction, $this->goods(self::A));
        $this->assertCount($hand + $production['card'], $this->hand(self::A));
    }

    public static function workerPurchases(): iterable
    {
        foreach (['fuel', 'gun', 'iron', 'brick', 'card'] as $resource) {
            yield $resource => [$resource];
        }
    }

    /** RB p.10 example 2: the combined offer spends 2 Workers for any basic Resource or a card, repeatedly. */
    #[DataProvider('workerPurchases')]
    public function testCombinedFactionMenuOffersEveryWorkerPurchase(string $resource): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->h->arrange(function (): void {
            $player = Players::get(self::A);
            $player->decreaseResource(RESOURCE_WORKER, $player->getResource(RESOURCE_WORKER));
            $player->increaseResource(RESOURCE_WORKER, 2);
        });
        $before = $this->goods(self::A);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => true]);
        $actions = $this->h->loadPage(self::A)['args']['actions'];
        $this->assertSame(['worker', 'worker'], $actions[10]['spendRequirements']);
        $this->assertSame(['multi'], $actions[10]['bonus']);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->assertSame('spendWorkers', $this->state());
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => $resource]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $expected = $before;
        $expected['worker'] -= 2;
        if ($resource !== 'card') {
            $expected[$resource]++;
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertCount($hand + ($resource === 'card' ? 1 : 0), $this->hand(self::A));
        $this->assertSame($resource === 'card' ? 'phaseThreeAction' : 'confirmTurnEnd', $this->state());
    }

    /**
     * @param array<string, int> $resources
     * @return list<string>
     */
    private function resourceCountsToList(array $resources): array
    {
        $result = [];
        foreach ($resources as $resource => $amount) {
            for ($i = 0; $i < $amount; $i++) {
                $result[] = $resource;
            }
        }
        return $result;
    }

    /** @return list<int> */
    private function usedActions(int $faction): array
    {
        return $this->h->read(fn(): array => array_map(
            static fn(array $row): int => (int) $row['used'],
            Factions::getAllForFaction($faction),
        ));
    }

    /**
     * @param array<string, int> $goods
     * @param array<string, int> $gain
     */
    private function addGoods(array &$goods, array $gain): void
    {
        foreach ($gain as $resource => $amount) {
            if ($resource !== 'card') {
                $goods[$resource] += $amount;
            }
        }
    }
}
