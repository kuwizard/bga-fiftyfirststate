<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which Faction board each player gets, by their preferences. */
final class FactionChoiceTest extends TestCase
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

    /** @param list<int> $order */
    private function priorities(array $order): string
    {
        return implode(';', array_map(
            static fn(int $faction): int => array_search($faction, $order, true) + 1,
            self::FACTION_ORDER,
        ));
    }
}
