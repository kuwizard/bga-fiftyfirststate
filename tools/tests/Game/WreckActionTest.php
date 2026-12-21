<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** WR p.3–4: Actions that pay, Wreck and then gain (#8, #28, #30–#36, #40–#44, #50). */
final class WreckActionTest extends TestCase
{
    use PlaysTheGame;

    public static function cards(): iterable
    {
        // card, spend per activation, Goods gained, VP gained, whose State is Wrecked, activations per round
        yield '#28 Mike the Snitch' => [CARD_MIKE_THE_SNITCH, ['worker' => 1], ['arrowUni' => 1], 0, ['own'], 1];
        yield '#30 Clean Burn Solutions' => [CARD_CLEAN_BURN_SOLUTIONS, ['fuel' => 1], [], 2, ['own'], 1];
        yield '#31 Scorched Earth Solutions' => [CARD_SCORCHED_EARTH_SOLUTIONS, ['brick' => 1], [], 2, ['own'], 1];
        yield '#32 Industrial Purge Inc.' => [CARD_INDUSTRIAL_PURGE_INC, ['iron' => 1], [], 2, ['own'], 1];
        yield '#33 Zone Decontamination Partners' => [CARD_ZONE_DECONTAMINATION, ['gun' => 1], [], 2, ['own'], 1];
        yield '#34 Reassembly Yards' => [CARD_REASSEMBLY_YARDS, ['worker' => 1], ['arrowGrey' => 1], 0, ['own'], 2];
        yield '#35 Urban Salvage Protocol' => [CARD_URBAN_SALVAGE_PROTOCOL, ['worker' => 1], ['worker' => 2], 0, ['own'], 2];
        yield '#36 Urban Erasure Program' => [CARD_URBAN_ERASURE_PROGRAM, ['arrowRed' => 1], [], 0, ['opponent'], 1];
        yield '#40 Burn Platoon' => [CARD_BURN_PLATOON, ['fuel' => 1], [], 1, ['opponent'], 2];
        yield '#41 Nuke Messiah' => [CARD_NUKE_MESSIAH, ['brick' => 1], [], 1, ['opponent'], 2];
        yield '#42 Tankbusters' => [CARD_TANKBUSTERS, ['iron' => 1], [], 1, ['opponent'], 2];
        yield '#43 Kill Team' => [CARD_KILL_TEAM, ['gun' => 1], [], 1, ['opponent'], 2];
        yield '#44 Rick the Madman Dude' => [CARD_RICK_THE_MADMAN_DUDE, ['worker' => 1], [], 0, ['own', 'opponent'], 1];
        yield '#50 Demolision Hub' => [CARD_DEMOLISION_HUB, ['worker' => 1, 'gun' => 1], [], 1, ['opponent'], 1];
    }

    /**
     * @param array<string, int> $spend
     * @param array<string, int> $gain
     * @param string[] $picks
     */
    #[DataProvider('cards')]
    public function testPaysThenWrecksThenGains(
        string $card,
        array $spend,
        array $gain,
        int $vp,
        array $picks,
        int $activations,
    ): void {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        // Two icons on each side: enough for two activations
        $targets = ['own' => $this->build(self::A, CARD_GUNSMITH), 'opponent' => $this->build(self::B, CARD_ARENA)];
        $this->giveGoods(self::A, array_map(static fn(int $n): int => $n * $activations, $spend));
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        for ($activation = 1; $activation <= $activations; $activation++) {
            $log = [];
            if ($activation === 1) {
                $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
            } else {
                $this->assertSame('activateSecondTime', $this->state());
                $this->actAs(self::A, 'actActivateAgain');
            }
            $this->paySources();
            foreach ($picks as $pick) {
                $this->assertSame('chooseWreckTarget', $this->state());
                $this->assertSame($score + $vp * ($activation - 1), $this->score(self::A), 'gained before the Wreck');
                $args = $this->h->loadPage(self::A)['args'];
                $this->assertSame([$pick, $id], [$args['scope'], $args['source']]);
                $target = $targets[$pick];
                array_push($log, ...$this->logged($this->wreckOn($target, $args['locations'][$target][0])));
            }
            // One line for the whole activation, naming the card and what it Wrecked
            $this->assertCount(1, $log);
            $this->assertStringContainsString('uses ${from}, spends ${spendList} to Wreck', $log[0]['log']);
            $this->assertSame($id, $log[0]['args']['fromLocation']->getId());
            $this->assertSame($targets[$picks[0]], $log[0]['args']['location']->getId());
            $this->assertContains('fromLocation', $log[0]['args']['preserve']);
        }

        $expected = $before;
        foreach ($spend as $name => $amount) {
            $expected[$name] -= $amount * $activations;
        }
        foreach ($gain as $name => $amount) {
            $expected[$name] += $amount * $activations;
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + $vp * $activations, $this->score(self::A));
        foreach ($picks as $pick) {
            $this->assertCount($activations, $this->wrecked($targets[$pick]), $pick);
        }
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->assertSame(self::B, $this->active());
    }

    /** #8: any of the four Resources pays; the card drawn comes after the Wreck. */
    public function testUndergroundExplorersDrawsAfterTheWreck(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_UNDERGROUND_EXPLORERS);
        $this->giveGoods(self::A, ['gun' => 1, 'iron' => 1]);
        $hand = count($this->hand(self::A));

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->assertSame('chooseResourceToSpend', $this->state());
        $this->actAs(self::A, 'actChooseResourceToSpend', ['resourceName' => 'iron']);
        $this->paySources();
        $this->assertSame('chooseWreckTarget', $this->state());
        $this->assertCount($hand, $this->hand(self::A));

        $this->wreckOn($id, 0);

        $this->assertCount($hand + 1, $this->hand(self::A));
        $this->assertSame([1, 0], [$this->goods(self::A)['gun'], $this->goods(self::A)['iron']]);
    }

    /** WR p.3, p.4: without a target for every Wreck the Action can't be used. */
    #[DataProvider('withoutATarget')]
    public function testIsNotOfferedWithoutATarget(string $card, array $goods, ?int $owner): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, $goods);
        if ($owner !== null) {
            $this->build($owner, CARD_GUNSMITH);
        }
        if ($card === CARD_DEMOLISION_HUB) {
            $this->arranged(fn() => Players::get(self::B)->markAsPassed());
        }

        $this->assertActionRefused(self::A, 'actActivateLocation', ['id' => $id], 'cannot be activated');
    }

    public static function withoutATarget(): iterable
    {
        yield 'no opponent card' => [CARD_BURN_PLATOON, ['fuel' => 1], null];
        yield 'Rick, own only' => [CARD_RICK_THE_MADMAN_DUDE, ['worker' => 1], null];
        yield 'the only opponent has passed' => [CARD_DEMOLISION_HUB, ['worker' => 1, 'gun' => 1], self::B];
    }

    /** The second activation is not offered once the first has used the last target. */
    public function testNoSecondActivationWithoutATarget(): void
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_BURN_PLATOON);
        $theirs = $this->build(self::B, CARD_SCRAP_METAL);
        $this->giveGoods(self::A, ['fuel' => 2]);

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->paySources();
        $this->wreckOn($theirs, 0);

        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function paySources(): void
    {
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
    }

    /** The log lines about the card and its Wrecks, not the draws and confirmations around them. */
    private function logged(array $notifications): array
    {
        return array_values(array_filter(
            $notifications,
            static fn(array $n): bool => str_contains($n['log'] ?? '', 'uses ${from}') || str_contains($n['log'] ?? '', 'Wreck'),
        ));
    }

    private function wreckOn(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    /** @return int[] */
    private function wrecked(int $id): array
    {
        return $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions());
    }
}
