<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.7, p.10: every Faction board produces and its three printed Actions can each be used once per round. */
final class FactionTest extends TestCase
{
    use PlaysTheGame;

    private const FACTION_ORDER = [
        FACTION_NEW_YORK,
        FACTION_APPALACHIAN,
        FACTION_MUTANTS,
        FACTION_MERCHANTS,
    ];

    private const PREFERENCES = [
        FACTION_NEW_YORK => [NEW_YORK_PREFERENCE, NEW_YORK_SIDE],
        FACTION_APPALACHIAN => [APPALACHIAN_PREFERENCE, APPALACHIAN_SIDE],
        FACTION_MUTANTS => [MUTANTS_PREFERENCE, MUTANTS_SIDE],
        FACTION_MERCHANTS => [MERCHANTS_PREFERENCE, MERCHANTS_SIDE],
    ];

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

    public static function factionSides(): iterable
    {
        foreach (self::FACTION_ORDER as $faction) {
            foreach ([1, 2] as $side) {
                yield "faction {$faction} / side {$side}" => [$faction, $side];
            }
        }
    }

    /** Preferences 201–204 order the Factions; 301–304 select the side of the board assigned to that player. */
    #[DataProvider('factionSides')]
    public function testFactionAndSidePreferences(int $faction, int $side): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'chooseFaction');
        $others = array_values(array_diff(self::FACTION_ORDER, [$faction]));
        $aOrder = [$faction, ...$others];
        $bOrder = [$others[0], $faction, ...array_slice($others, 1)];
        $aSides = [];
        foreach (self::FACTION_ORDER as $number) {
            $aSides[] = $number === $faction ? $side : 1;
        }

        $this->actAs(self::A, 'actChooseFactionsPreferences', [
            'factions' => $this->priorities($aOrder),
            'sides' => implode(';', $aSides),
        ]);

        foreach (self::FACTION_ORDER as $number) {
            [$priorityPreference, $sidePreference] = self::PREFERENCES[$number];
            $priority = array_search($number, $aOrder, true) + 1;
            $wantedSide = $number === $faction ? $side : 1;
            $this->assertSame(
                (string) $priority,
                $this->h->read(fn() => Preferences::get(self::A, $priorityPreference)),
            );
            $this->assertSame(
                (string) $wantedSide,
                $this->h->read(fn() => Preferences::get(self::A, $sidePreference)),
            );
        }

        $this->actAs(self::B, 'actChooseFactionsPreferences', [
            'factions' => $this->priorities($bOrder),
            'sides' => '1;1;1;1',
        ]);

        $this->assertSame('discardCardsGameStart', $this->state());
        $this->assertSame($faction, $this->h->read(fn(): int => Players::get(self::A)->getFaction()));
        $this->assertSame($side, $this->h->read(fn(): int => Players::get(self::A)->getFactionSide()));
        $this->assertSame($others[0], $this->h->read(fn(): int => Players::get(self::B)->getFaction()));
    }

    /** A player using actIDontCare receives one of the boards no preference-choosing player was assigned. */
    public function testIDontCareAssignsEveryUnusedFaction(): void
    {
        $this->startGame(4, BASE_GAME, stopAt: 'chooseFaction');
        foreach ($this->playerIds(4) as $pId) {
            $this->actAs($pId, 'actIDontCare');
        }

        $assigned = $this->h->read(fn(): array => array_map(
            static fn($player): int => $player->getFaction(),
            Players::getAll()->toArray(),
        ));
        $this->assertEqualsCanonicalizing(self::FACTION_ORDER, $assigned);
        foreach ($this->playerIds(4) as $pId) {
            $this->assertSame(0, $this->h->read(fn(): int => Players::get($pId)->getFactionSide()));
        }
    }

    /** A first-choice conflict has one winner; the other player falls through to their next choice. */
    public function testFactionConflictUsesTheNextPreferenceForTheOtherPlayer(): void
    {
        $this->startGame(3, BASE_GAME, stopAt: 'chooseFaction');
        $choices = [
            self::A => '1;2;3;4', // New York, then Appalachian
            self::B => '1;3;2;4', // New York, then Mutants
            self::C => '2;3;4;1', // Merchants
        ];
        foreach ($choices as $pId => $factions) {
            $this->actAs($pId, 'actChooseFactionsPreferences', [
                'factions' => $factions,
                'sides' => '1;1;1;1',
            ]);
        }

        $factions = $this->h->read(fn(): array => array_map(
            static fn($player): int => $player->getFaction(),
            Players::getAll()->toAssoc(),
        ));
        $newYorkHolder = array_search(FACTION_NEW_YORK, $factions, true);
        $this->assertContains($newYorkHolder, [self::A, self::B]);
        $other = $newYorkHolder === self::A ? self::B : self::A;
        $this->assertSame($other === self::A ? FACTION_APPALACHIAN : FACTION_MUTANTS, $factions[$other]);
        $this->assertSame(FACTION_MERCHANTS, $factions[self::C]);
        $this->assertCount(3, array_unique($factions));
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

    /** @param list<int> $order */
    private function priorities(array $order): string
    {
        return implode(';', array_map(
            static fn(int $faction): int => array_search($faction, $order, true) + 1,
            self::FACTION_ORDER,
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
