<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use BgaTools\Harness\Db;

/** Shared arrangements and assertions for the Base Action card tests. */
trait TestsActionLocations
{
    protected const BASIC_RESOURCE_CHOICES = ['fuel', 'gun', 'iron', 'brick', 'ammo'];

    public static function basicResourceChoices(): iterable
    {
        foreach (self::BASIC_RESOURCE_CHOICES as $resource) {
            yield $resource => [$resource];
        }
    }

    public static function stealableResourceChoices(): iterable
    {
        foreach (array_slice(self::BASIC_RESOURCE_CHOICES, 0, 4) as $resource) {
            yield $resource => [$resource];
        }
    }

    /**
     * @param array<string, int> $spend one activation
     * @param array<string, int> $gain one activation; `card` counts drawn Locations
     */
    protected function assertSimpleAction(
        string $card,
        array $spend,
        array $gain,
        int $scoreGain,
        int $activationsMax,
        int $option = BASE_GAME,
    ): void {
        $this->startGame(2, $option);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, $this->scaleGoods($spend, $activationsMax));
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));

        for ($activation = 1; $activation <= $activationsMax; $activation++) {
            if ($activation === 1) {
                $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
            } else {
                $this->assertSame('activateSecondTime', $this->state());
                $this->assertSame($id, $this->h->loadPage(self::A)['args']['locationId']);
                $this->actAs(self::A, 'actActivateAgain');
            }
            $this->assertActionOutcome(
                $id,
                $before,
                $score,
                $hand,
                $this->scaleGoods($spend, $activation),
                $this->scaleGoods($gain, $activation),
                $scoreGain * $activation,
                $activation,
                $this->activationMarkers($spend, $activation),
            );
        }

        $this->completeActionAndCheckLimit($id, $activationsMax);
    }

    /** RB p.6: Ammo may replace any of the four basic Resources when paying for an Action. */
    protected function assertAnyBasicResourceAction(
        string $card,
        array $otherSpend,
        array $gain,
        int $scoreGain,
        int $activationsMax,
        array $markerRequirements,
        string $firstChoice,
        string $secondChoice,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        $goods = $this->scaleGoods($otherSpend, $activationsMax);
        foreach (self::BASIC_RESOURCE_CHOICES as $resource) {
            $goods[$resource] = $activationsMax;
        }
        $this->giveGoods(self::A, $goods);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);
        $hand = count($this->hand(self::A));
        $choices = [$firstChoice];
        if ($activationsMax === 2) {
            $choices[] = $secondChoice;
        }

        foreach ($choices as $index => $choice) {
            if ($index === 0) {
                $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
            } else {
                $this->assertSame('activateSecondTime', $this->state());
                $this->actAs(self::A, 'actActivateAgain');
            }
            $this->assertSame('chooseResourceToSpend', $this->state());
            $this->assertEqualsCanonicalizing(
                self::BASIC_RESOURCE_CHOICES,
                $this->h->loadPage(self::A)['args']['resources'],
            );
            $this->actAs(self::A, 'actChooseResourceToSpend', ['resourceName' => $choice]);
            while ($this->state() === 'chooseResourceSource') {
                $this->payFromFirstSource();
            }
        }

        $spent = $this->scaleGoods($otherSpend, $activationsMax);
        foreach ($choices as $choice) {
            $spent[$choice] = ($spent[$choice] ?? 0) + 1;
        }
        $this->assertActionOutcome(
            $id,
            $before,
            $score,
            $hand,
            $spent,
            $this->scaleGoods($gain, $activationsMax),
            $scoreGain * $activationsMax,
            $activationsMax,
            $this->activationMarkers($markerRequirements, $activationsMax),
        );
        $this->completeActionAndCheckLimit($id, $activationsMax);
    }

    /**
     * @param array<string, int> $beforeGoods
     * @param array<string, int> $spent total across all activations
     * @param array<string, int> $gained total across all activations; `card` counts drawn Locations
     * @param list<string> $markers Goods shown on the used Action, in printed order
     */
    protected function assertActionOutcome(
        int $id,
        array $beforeGoods,
        int $beforeScore,
        int $beforeHand,
        array $spent,
        array $gained,
        int $scoreGain,
        int $activations,
        array $markers,
    ): void {
        $expected = $beforeGoods;
        foreach ($spent as $resource => $amount) {
            $expected[$resource] -= $amount;
        }
        foreach ($gained as $resource => $amount) {
            if ($resource !== 'card') {
                $expected[$resource] += $amount;
            }
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($beforeScore + $scoreGain, $this->score(self::A));
        $this->assertCount($beforeHand + ($gained['card'] ?? 0), $this->hand(self::A));
        $this->assertSame($activations, $this->activatedTimes($id));
        $ui = $this->h->read(fn(): array => Locations::get($id)->jsonSerialize());
        $this->assertSame($markers, $ui['resources'] ?? [], 'Goods marking the used Action');
    }

    /** Confirms if asked, passes the other players, then checks the once/twice-per-round limit. */
    protected function completeActionAndCheckLimit(int $id, int $activations, array $otherPlayers = []): void
    {
        $this->assertSame($activations, $this->activatedTimes($id));
        if ($this->state() === 'confirmTurnEnd') {
            $this->actAs(self::A, 'actConfirmTurnEnd');
        }
        $this->assertSame('phaseThreeAction', $this->state());
        foreach ($otherPlayers === [] ? [self::B] : $otherPlayers as $pId) {
            if ($this->active() === self::A) {
                break; // The others passed on an earlier turn; only A remains in the Action phase.
            }
            $this->assertSame($pId, $this->active());
            $this->actAs($pId, 'actActionPass');
        }
        $this->assertSame(self::A, $this->active());

        $playable = $this->h->read(fn(): array => Players::get(self::A)->getPlayableLocationsWithCardWarnings());
        $this->assertArrayNotHasKey($id, $playable);
        $this->expectExceptionMessage('This location cannot be activated');
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
    }

    protected function activatedTimes(int $id): int
    {
        return (int) $this->h->read(
            fn() => Db::value("SELECT activated_times FROM locations WHERE location_id = {$id}")
        );
    }

    /** @param array<string, int> $goods */
    protected function scaleGoods(array $goods, int $times): array
    {
        return array_map(static fn(int $amount): int => $amount * $times, $goods);
    }

    /**
     * @param array<string, int> $requirements
     * @return list<string>
     */
    protected function activationMarkers(array $requirements, int $times): array
    {
        $markers = [];
        for ($activation = 0; $activation < $times; $activation++) {
            foreach ($requirements as $resource => $amount) {
                array_push($markers, ...array_fill(0, $amount, $resource));
            }
        }

        return $markers;
    }
}
