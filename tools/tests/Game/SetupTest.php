<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The table as setup leaves it, at the first Lookout pick: RB p.6 (setup) and p.7 (Lookout). */
final class SetupTest extends TestCase
{
    use PlaysTheGame;

    public static function tables(): iterable
    {
        // RB p.6, step 3: 88 cards in the Base Set, 50 in New Era
        foreach (['base' => [1011, 88], 'new era' => [1012, 138]] as $name => [$option, $cards]) {
            foreach ([2, 3, 4] as $players) {
                foreach ([1, 2, 3] as $seed) {
                    yield "{$name}, {$players}p, seed {$seed}" => [$option, $cards, $players, $seed];
                }
            }
        }
    }

    #[DataProvider('tables')]
    public function testSetup(int $option, int $cards, int $players, int $seed): void
    {
        $this->startGame($players, $option, $seed);
        $ids = $this->playerIds($players);

        $this->assertSame($cards, $this->cardsInClasses($option));
        $this->assertSame($cards, $this->h->read(fn() => Locations::getAll()->count()));
        // RB p.6, step 8: 6 dealt, 4 kept, 2 discarded. RB p.7: players + 1 revealed
        foreach ($ids as $pId) {
            $this->assertCount(4, $this->hand($pId));
            $this->assertSame([], $this->board($pId));
            $this->assertSame([], $this->deals($pId));
        }
        $this->assertCount($players + 1, $this->lookout());
        $this->assertSame(2 * $players, $this->h->read(fn() => Locations::countInLocation(LOCATION_DISCARD)));
        $this->assertSame($cards - 6 * $players - ($players + 1), $this->deckCount());

        $this->assertConnectionDecks();
        $this->assertFactions($ids);

        // RB p.6, step 7: score 0, and nothing is produced before the first Production phase
        foreach ($ids as $pId) {
            $this->assertSame(0, $this->score($pId));
            $this->assertSame([0], array_values(array_unique($this->goods($pId))));
        }

        // RB p.6, step 9 leaves who starts open: here the first seat
        $this->assertSame(self::A, $this->active());
        $this->assertSame(self::A, $this->h->read(fn() => Globals::getFirstPlayerId()));

        $this->assertStats($ids);
    }

    /** RB p.6, steps 3 and 5: 12 Connections in two piles by colour; RB p.7: one of each revealed. */
    private function assertConnectionDecks(): void
    {
        $this->assertSame(12, $this->h->read(fn() => Connections::getAll()->count()));
        foreach ([
            [LOCATION_CONNECTIONS_BLUE_DECK, LOCATION_CONNECTIONS_BLUE_FLIPPED, [CONNECTION_JUNK_TRAIN, CONNECTION_MERCHANTS]],
            [LOCATION_CONNECTIONS_RED_DECK, LOCATION_CONNECTIONS_RED_FLIPPED, [CONNECTION_PUNKS, CONNECTION_THUGS]],
        ] as [$deck, $flipped, $types]) {
            $inDeck = $this->h->read(fn() => Connections::getInLocation($deck)->map(fn($c) => $c->getType())->toArray());
            $shown = $this->h->read(fn() => Connections::getInLocation($flipped)->map(fn($c) => $c->getType())->toArray());
            $this->assertCount(5, $inDeck);
            $this->assertCount(1, $shown);
            $this->assertSame([], array_diff(array_merge($inDeck, $shown), $types));
        }
    }

    /** RB p.6, step 6: one Faction board each. */
    private function assertFactions(array $ids): void
    {
        $factions = [];
        foreach ($ids as $pId) {
            $factions[] = $faction = $this->h->read(fn() => Players::get($pId)->getFaction());
            $rows = $this->h->read(fn() => Factions::getAllForFaction($faction));
            // The three actions of a board (Data\Factions), none used yet
            $this->assertSame([0, 1, 2], array_map(fn($row) => (int) $row['action_number'], $rows));
            $this->assertSame([0, 0, 0], array_map(fn($row) => (int) $row['used'], $rows));
        }
        $this->assertCount(count($ids), array_unique($factions));
        $this->assertSame(3 * count($ids), $this->h->read(fn() => (int) Game::get()->getUniqueValueFromDB(
            'SELECT COUNT(*) FROM factions'
        )));
    }

    /** Every stat starts at 0, but for the faction taken and the 6 cards dealt. */
    private function assertStats(array $ids): void
    {
        $chosen = [
            FACTION_NEW_YORK => STAT_CHOSEN_NEW_YORK,
            FACTION_APPALACHIAN => STAT_CHOSEN_APPALACHIAN,
            FACTION_MUTANTS => STAT_CHOSEN_MUTANTS,
            FACTION_MERCHANTS => STAT_CHOSEN_MERCHANTS,
        ];
        $table = array_fill_keys(Stats::$stats['common'], 0.0);
        foreach ($ids as $pId) {
            $own = $chosen[$this->h->read(fn() => Players::get($pId)->getFaction())];
            $expected = array_fill_keys([...Stats::$stats['common'], ...Stats::$stats['player']], 0.0);
            $expected[$own] = 1.0;
            $expected[STAT_TAKEN_LOCATIONS] = 6.0;
            $actual = $this->h->read(fn(Game $game) => array_map(
                fn(string $name) => $game->bga->playerStats->get($name, $pId),
                array_combine(array_keys($expected), array_keys($expected)),
            ));
            $this->assertSame($expected, $actual);
            $table[$own] += 1.0;
            $table[STAT_TAKEN_LOCATIONS] += 6.0;
        }
        $this->assertSame($table, $this->h->read(fn(Game $game) => array_map(
            fn(string $name) => $game->bga->tableStats->get($name),
            array_combine(array_keys($table), array_keys($table)),
        )));
    }

    /** Copies declared by the card classes themselves, not through the manager's maps. */
    private function cardsInClasses(int $option): int
    {
        $dir = dirname(__DIR__, 3) . '/modules/php/Data/Locations';
        $count = function (string $folder, string $namespace, \Closure $copies): int {
            $total = 0;
            foreach (glob("{$folder}/*.php") as $file) {
                $class = 'Bga\\Games\\Fiftyfirststate\\Data\\Locations\\' . $namespace . basename($file, '.php');
                $total += $copies(new $class());
            }

            return $total;
        };

        return $this->h->read(fn() => $option === BASE_GAME
            ? $count($dir, '', fn($card) => $card->getCopies())
            : $count($dir, '', fn($card) => $card->getCopies() + $card->getExpansionCopies()[NEW_ERA])
            + $count("{$dir}/NewEra", 'NewEra\\', fn($card) => $card->getCopies()));
    }
}
