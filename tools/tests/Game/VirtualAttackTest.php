<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Production;
use Bga\Games\Fiftyfirststate\Rules\VirtualAttack;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\TestCase;

/** RB p.13: which Location an attack card hits, and the tie-breaks in their order. Made-up cards, no table. */
final class VirtualAttackTest extends TestCase
{
    /** No data provider: the game's classes load only once there is a Harness. */
    public function testTheTarget(): void
    {
        new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate');
        foreach (self::attacks() as $case => [$state, $expected]) {
            // In either order: the first card must not win for being first
            foreach ([array_values($state), array_values(array_reverse($state))] as $cards) {
                $targets = VirtualAttack::findTargets(self::card(Feature::class, [ICON_FUEL, ICON_GUN, ICON_VOID]), $cards);
                $names = array_map(static fn(Location $target): string => (string) array_search($target, $state, true), $targets);
                $this->assertEqualsCanonicalizing($expected, $names, $case);
            }
        }
    }

    /** `[H21]`, the other way round. */
    public function testAnAttackCardWithNoTypeMatchesEveryLocation(): void
    {
        new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate');
        $two = self::card(Feature::class, [ICON_IRON, ICON_GUN]);
        $state = [
            self::card(Action::class, [ICON_FUEL], 3),
            $two,
            self::card(Action::class, [ICON_VOID], 3),
            self::card(Action::class, [ICON_IRON, ICON_GUN], 3, params: ['is_ruined' => 1]),
        ];

        $this->assertSame([$two], VirtualAttack::findTargets(self::card(Feature::class, [ICON_VOID]), $state));
    }

    /** @return iterable<string, array{array<string, Location>, list<string>}> the State, and which of it is hit */
    private static function attacks(): iterable
    {
        $card = self::card(...);

        yield 'an empty State' => [[], []];
        yield 'no matching Type' => [['iron' => $card(Action::class, [ICON_IRON])], []];
        // `[H21]`: as many matches as the attack card has Types
        yield 'no Type matches every Type' => [
            ['void' => $card(Production::class, [ICON_VOID], 0), 'one' => $card(Action::class, [ICON_FUEL, ICON_IRON], 3)],
            ['void'],
        ];
        yield 'no Type is tied with a full match, so the Distance decides' => [
            ['void' => $card(Feature::class, [ICON_VOID], 1), 'two' => $card(Feature::class, [ICON_FUEL, ICON_GUN], 2)],
            ['two'],
        ];
        yield 'Ruins are not a target' => [['ruins' => $card(Action::class, [ICON_FUEL], params: ['is_ruined' => 1])], []];
        yield 'a wrecked Type does not match' => [['wrecked' => $card(Action::class, [ICON_FUEL, ICON_IRON], params: ['wrecked_icons' => 1])], []];
        yield 'every Type wrecked is no Type' => [['wrecked' => $card(Action::class, [ICON_IRON], params: ['wrecked_icons' => 1])], ['wrecked']];
        yield 'one Type is enough' => [
            ['match' => $card(Production::class, [ICON_IRON, ICON_GUN]), 'other' => $card(Action::class, [ICON_IRON], 3)],
            ['match'],
        ];
        yield 'most matching Types, before any tie-break' => [
            ['two' => $card(Production::class, [ICON_GUN, ICON_FUEL]), 'one' => $card(Action::class, [ICON_FUEL, ICON_IRON], 3)],
            ['two'],
        ];
        yield '1: greater Distance, before the category' => [
            ['far' => $card(Production::class, [ICON_FUEL], 3), 'near' => $card(Action::class, [ICON_FUEL], 2)],
            ['far'],
        ];
        $used = $card(Action::class, [ICON_FUEL], params: ['activated_times' => 1]);
        yield '2: an unused Action before a used one' => [
            ['unused' => $card(Action::class, [ICON_FUEL]), 'used' => $used],
            ['unused'],
        ];
        yield '3: a used Action before a Feature' => [
            ['used' => $used, 'feature' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_CARD])],
            ['used'],
        ];
        yield '4 and 5: a Feature before a Production' => [
            ['feature' => $card(Feature::class, [ICON_FUEL]), 'production' => $card(Production::class, [ICON_FUEL], spoils: [RESOURCE_CARD])],
            ['feature'],
        ];
        $priority = [
            RESOURCE_CARD, RESOURCE_WORKER, RESOURCE_VP, RESOURCE_ARROW_UNIVERSAL, RESOURCE_ARROW_BLUE, RESOURCE_ARROW_GREY,
            RESOURCE_ARROW_RED, RESOURCE_AMMO, RESOURCE_BRICK, RESOURCE_FUEL, RESOURCE_IRON, RESOURCE_GUN,
            RESOURCE_DEVELOPMENT, RESOURCE_DEFENCE,
        ];
        for ($i = 1; $i < count($priority); $i++) {
            yield "6: Goods {$i} before the next" => [
                [
                    'higher' => $card(Feature::class, [ICON_FUEL], spoils: [$priority[$i - 1]]),
                    'lower' => $card(Feature::class, [ICON_FUEL], spoils: [$priority[$i], $priority[$i], $priority[$i]]),
                ],
                ['higher'],
            ];
        }
        yield '6: more of the same Goods' => [
            [
                'two' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_GUN, RESOURCE_VP, RESOURCE_VP]),
                'one' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_VP, RESOURCE_AMMO, RESOURCE_AMMO]),
            ],
            ['two'],
        ];
        yield '6: the list goes on until the tie is broken' => [
            [
                'brick' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_VP, RESOURCE_BRICK]),
                'gun' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_GUN, RESOURCE_VP]),
            ],
            ['brick'],
        ];
        yield '7: still tied, both are left to pick from' => [
            [
                'a' => $card(Feature::class, [ICON_FUEL], spoils: [RESOURCE_VP, RESOURCE_GUN]),
                'b' => $card(Feature::class, [ICON_GUN], spoils: [RESOURCE_GUN, RESOURCE_VP]),
                'near' => $card(Feature::class, [ICON_GUN], 0, [RESOURCE_CARD]),
            ],
            ['a', 'b'],
        ];
    }

    /**
     * @param class-string<Location> $class
     * @param list<int> $icons
     * @param list<int> $spoils
     */
    private static function card(string $class, array $icons, int $distance = 1, array $spoils = [], array $params = []): Location
    {
        $card = new $class($params);
        (function () use ($icons, $distance, $spoils): void {
            $this->icons = $icons;
            $this->distance = $distance;
            $this->spoils = $spoils;
        })->call($card);

        return $card;
    }
}
