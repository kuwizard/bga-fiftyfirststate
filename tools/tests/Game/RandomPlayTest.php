<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Production;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use BgaTools\Harness\Jsonc;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Whole games of random client-legal moves ({@see RandomPlayer}), every expansion option at every
 * player count from 2, and one solo game a seed ({@see BotRuns::soloGame()}). After every request: no exception, `Validate` and `Payloads` hold, something was
 * sent or the state changed, a page load writes nothing, somebody is to move; and the game ends
 * within its move bound. The game progression stays within 0 to 100 and ends at 100. In one game of
 * {@see QUIT_ONE_IN}, a player quits at some move and the state's `zombie()` plays for them from then on.
 *
 * Not in the default run: `composer bot` (tools/bot.php). Every game is logged ({@see BotRuns}).
 * `BOT_SEEDS` picks the seeds (`7`, `1-20`, `3,9`; default `1`). A seed replays the same game on the
 * same code.
 */
#[Group('bot')]
final class RandomPlayTest extends TestCase
{
    use PlaysTheGame;

    /** What a failure shows: the last ones. */
    private const MOVES_SHOWN = 20;
    private const REQUESTS_TRACED = 5;
    private const QUIT_ONE_IN = 4;
    // Half the quits fall in the first moves, so that the setup states see some
    private const QUIT_EARLY_BEFORE = 10;
    private const QUIT_LATEST = 600;
    // Rounds (one per VP it takes to end the game) × 100 moves per player in a round, far above what a game needs
    private const MAX_MOVES_PER_PLAYER = GLOBAL_END_OF_GAME_VP * 100;

    /** @var list<string> every move sent, the failing one included */
    private array $moves = [];
    private int $rounds = 0;
    private bool $stuck = false;
    /** The player who quit, once they have. */
    private ?int $zombie = null;
    /** @var array{string, list<int>} the state's name and who is active, as the last move left them */
    private array $next;
    /** @var array<string, string> card type => how the game used it, {@see BotCoverage} */
    private array $cards = [];
    /** @var list<string> the card types that can be activated */
    private array $activatable = [];

    /** @return iterable<string, array{int, int, int, ?int}> */
    public static function games(): iterable
    {
        $root = dirname(__DIR__, 3);
        // Read without a Harness, which the list of tests is built without
        $variants = array_keys(BotRuns::variants());
        $gameinfos = Jsonc::gameFile($root, 'gameinfos');

        foreach (BotRuns::parseSeeds(getenv('BOT_SEEDS') ?: '1') as $seed) {
            foreach ($variants as $option) {
                foreach (array_diff($gameinfos['players'], [1]) as $count) {
                    yield BotRuns::label($option, $count, null) . ", seed {$seed}" => [$option, $count, $seed, null];
                }
            }
            [$option, $opponent] = BotRuns::soloGame($seed);
            yield BotRuns::label($option, 1, $opponent) . ", seed {$seed}" => [$option, 1, $seed, $opponent];
        }
    }

    #[DataProvider('games')]
    public function testARandomGameEndsClean(int $option, int $count, int $seed, ?int $opponent): void
    {
        if (BotRuns::stopRequested()) {
            $this->markTestSkipped('the run was stopped');
        }
        $players = $this->playerIds($count);
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate');
        $this->h->traceKept = self::REQUESTS_TRACED;
        $this->h->keepNotifications = false;
        $this->h->cacheSetups = false;
        Watch::over($this->h, $players);

        try {
            $this->play($option, $players, $seed, $opponent);
        } catch (\Throwable $e) {
            $label = BotRuns::label($option, $count, $opponent);
            $what = sprintf('%s, seed %d, move %d: %s', $label, $seed, count($this->moves), match (true) {
                $e instanceof ExpectationFailedException => $e->getMessage() . "\n" . $e->getComparisonFailure()?->getDiff(),
                $e instanceof AssertionFailedError => $e->getMessage(),
                default => (string) $e,
            });
            $report = fn(array $moves) => implode("\n", [
                $what,
                '',
                'Replay: ' . BotRuns::replayCommand($label, $seed),
                'Code: ' . BotRuns::code() . ', run: ' . (getenv('BOT_RUN') ?: 'none'),
                '',
                'Moves (player, state, action, args):',
                ...$moves,
                ...$this->h->recentTrace(),
            ]);
            $end = $this->stuck ? BotRuns::END_STUCK : BotRuns::END_FAILED;
            $file = BotRuns::record($option, $count, $seed, count($this->moves), $this->rounds, $end, $report($this->moves), $this->cards, $this->activatable, $opponent);
            $this->fail($report(array_slice($this->moves, -self::MOVES_SHOWN)) . "\n\nEvery move: {$file}");
        }
        // Cut short: not a game to log, though what it ran still counts as covered
        if ($this->h->stateId() !== ST_END_GAME) {
            $this->markTestSkipped('the run was stopped');
        }
        BotRuns::record($option, $count, $seed, count($this->moves), $this->rounds, BotRuns::END_WON, null, $this->cards, $this->activatable, $opponent);
    }

    /** @param list<int> $players */
    private function play(int $option, array $players, int $seed, ?int $opponent): void
    {
        $this->h->createTable($players, [OPT_EXPANSION => $option] + ($opponent === null ? [] : [OPT_SOLO => $opponent]), $seed);
        $this->listCards();
        $bot = new RandomPlayer($seed);
        [$quitter, $quitAt] = self::quit($players, $seed);
        $maxMoves = self::MAX_MOVES_PER_PLAYER * count($players);

        $this->next = $this->toMove();
        while ($this->h->stateId() !== ST_END_GAME && !BotRuns::stopRequested()) {
            $this->stuck = count($this->moves) >= $maxMoves;
            $this->assertFalse($this->stuck, "the game never ends: {$maxMoves} moves played");
            if ($this->zombie === null && $quitter !== null && count($this->moves) >= $quitAt) {
                $this->quitGame($quitter);
            }
            if ($this->zombie !== null && in_array($this->zombie, $this->next[1], true)) {
                $this->playZombieTurn($players);
            } else {
                $this->playOneMove($bot, $players);
            }
        }
    }

    /**
     * Who quits this game and after how many moves, if anybody: drawn apart from the bot's moves, so
     * the other games play as they would without it.
     *
     * @param list<int> $players
     * @return array{?int, int}
     */
    private static function quit(array $players, int $seed): array
    {
        $random = new Randomizer(new Mt19937(crc32('quit ' . count($players) . " {$seed}")));
        if ($random->getInt(1, self::QUIT_ONE_IN) !== 1) {
            return [null, 0];
        }
        $after = $random->getInt(0, 1) === 0
            ? $random->getInt(0, self::QUIT_EARLY_BEFORE - 1)
            : $random->getInt(self::QUIT_EARLY_BEFORE, self::QUIT_LATEST);

        return [$players[$random->getInt(0, count($players) - 1)], $after];
    }

    private function quitGame(int $pId): void
    {
        $this->zombie = $pId;
        $this->moves[] = "{$pId} quits";
        $this->h->arrange(function (Game $game) use ($pId): void {
            $game->DbQuery("UPDATE player SET player_zombie = 1 WHERE player_id = {$pId}");
            $game->reloadPlayersBasicInfos();
        });
        $this->next = $this->toMove();
    }

    /** @param list<int> $players */
    private function playZombieTurn(array $players): void
    {
        $line = "{$this->zombie} {$this->next[0]} zombie";
        $this->moves[] = $line;
        $this->h->zombie($this->zombie);
        $this->checkAfter($line, $players);
    }

    /** @param list<int> $players */
    private function playOneMove(RandomPlayer $bot, array $players): void
    {
        [$state, $active] = $this->next;

        // A player who quit clicks nothing
        $present = array_values(array_diff($players, [$this->zombie]));
        $pId = $bot->actor($active, $present);
        $move = $bot->next($state, $pId, in_array($pId, $active, true), $this->loadPageWritingNothing($pId));
        if ($move === null) {
            $pId = $active[0];
            $move = $bot->next($state, $pId, true, $this->loadPageWritingNothing($pId));
        }
        $line = sprintf('%d %s %s %s', $pId, $state, $move['action'], json_encode($move['args']));
        $this->moves[] = $line;
        $this->assertContains($move['action'], RandomPlayer::PLAYED, 'list it in RandomPlayer::PLAYED');

        $notifications = $this->h->act($pId, $move['action'], $move['args']);
        $this->assertTrue($notifications !== [] || $this->h->transitions() !== [], "{$line}: no notification and no state change");
        $this->checkAfter($line, $players);
    }

    /**
     * What holds after a move and after a zombie turn.
     *
     * @param list<int> $players
     */
    private function checkAfter(string $line, array $players): void
    {
        $this->noteCardUses();
        // Each round starts with one Lookout setup
        $this->rounds += count(array_keys($this->h->transitions(), ST_PHASE_ONE_LOOKOUT_SETUP, true));
        $ended = $this->h->stateId() === ST_END_GAME;

        [$state, $active, $type, $progression] = $this->h->read(function (Game $game): array {
            $state = $game->gamestate->current();
            $active = array_map('intval', $game->gamestate->getActivePlayerList());

            return [$state['name'], $active, $state['type'], $game->getGameProgression()];
        });
        if ($ended) {
            $this->assertEquals(100, $progression, "{$line}: progression of a finished game");

            return;
        }
        $this->assertTrue($progression >= 0 && $progression <= 100, "{$line}: game progression is {$progression}");
        $this->assertNotSame('game', $type, "{$line}: the table rests in game state {$state}");
        $this->assertNotEmpty(array_intersect($active, $players), "{$line}: nobody is to move in {$state}");
        $this->next = [$state, $active];
    }

    /** Every card of this game is in the table from setup on. */
    private function listCards(): void
    {
        [$types, $activatable] = $this->h->read(function (): array {
            $types = $activatable = [];
            foreach (Locations::getAll()->toArray() as $card) {
                $types[$card->getType()] = '';
                if ($card instanceof Action || ($card instanceof Production && $card->isOpen())) {
                    $activatable[$card->getType()] = $card->getType();
                }
            }

            return [$types, array_values($activatable)];
        });
        $this->cards = $types;
        $this->activatable = $activatable;
    }

    /** Read after every move: activations are reset each round, and a card leaves a board. */
    private function noteCardUses(): void
    {
        $used = Db::rows("SELECT `type`, `location_location`, `activated_times` FROM `locations` WHERE `location_location` REGEXP '^(board|deals)_'");
        foreach ($used as $card) {
            $flags = [str_starts_with($card['location_location'], 'board') ? BotCoverage::BUILT : BotCoverage::DEALT];
            if ((int) $card['activated_times'] > 0) {
                $flags[] = BotCoverage::ACTIVATED;
            }
            foreach ($flags as $flag) {
                if (!str_contains($this->cards[$card['type']], $flag)) {
                    $this->cards[$card['type']] .= $flag;
                }
            }
        }
    }

    /** @return array{string, list<int>} the state's name and who is active */
    private function toMove(): array
    {
        return $this->h->read(function (Game $game): array {
            $state = $game->gamestate->current();

            return [$state['name'], array_map('intval', $game->gamestate->getActivePlayerList())];
        });
    }

    /**
     * One player's page load, which must write nothing: it runs in a rolled-back read, so a write
     * only shows from inside it. MySQL's checksums stand in for row copies (the undo snapshots are
     * megabytes late in a game); `BOT_FULL_DIFF=1` replays a failure with the rows.
     *
     * @return array{gamedatas: array, args: ?array}
     */
    private function loadPageWritingNothing(int $playerId): array
    {
        $writes = [];
        $page = $this->h->loadPage($playerId, function (\Closure $load) use (&$writes): array {
            $full = getenv('BOT_FULL_DIFF') === '1';
            // Compared by row: a global's row is created with its default the first time it is read
            $sums = DbState::checksums(['gamelog', 'global_variables']);
            $rowTables = fn() => DbState::capture($full ? ['gamelog'] : ['gamelog', ...array_keys($sums)]);
            $before = $rowTables();
            $page = $load();
            $writes = array_values(array_filter(
                DbState::diff($before, $rowTables()),
                fn(string $write) => preg_match('/^global_variables \[\w+\] added: /', $write) !== 1,
            ));
            foreach (DbState::checksums(['gamelog', 'global_variables']) as $table => $sum) {
                if ($sum !== $sums[$table]) {
                    $writes[] = "{$table}: changed by the page load (BOT_FULL_DIFF=1 shows the rows)";
                }
            }

            return $page;
        });
        $this->assertSame([], $writes, "{$playerId}'s page load wrote to the database");

        return $page;
    }
}
