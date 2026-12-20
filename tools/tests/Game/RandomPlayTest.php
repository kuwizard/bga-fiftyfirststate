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

/**
 * Whole games of random client-legal moves ({@see RandomPlayer}), every expansion option at every
 * player count. After every request: no exception, `Validate` and `Payloads` hold, something was
 * sent or the state changed, a page load writes nothing, somebody is to move; and the game ends
 * within its move bound.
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
    // Rounds (one per VP it takes to end the game) × 100 moves per player in a round, far above what a game needs
    private const MAX_MOVES_PER_PLAYER = GLOBAL_END_OF_GAME_VP * 100;

    /** @var list<string> every move sent, the failing one included */
    private array $moves = [];
    private int $rounds = 0;
    private bool $stuck = false;
    /** @var array<string, string> card type => how the game used it, {@see BotCoverage} */
    private array $cards = [];
    /** @var list<string> the card types that can be activated */
    private array $activatable = [];

    /** @return iterable<string, array{int, int, int}> */
    public static function games(): iterable
    {
        $root = dirname(__DIR__, 3);
        // Read without a Harness, which the list of tests is built without
        $options = Jsonc::gameFile($root, 'gameoptions')['101']['values'];
        $gameinfos = Jsonc::gameFile($root, 'gameinfos');

        foreach (BotRuns::parseSeeds(getenv('BOT_SEEDS') ?: '1') as $seed) {
            foreach ($options as $option => $value) {
                foreach ($gameinfos['players'] as $count) {
                    yield "{$value['name']}, {$count}p, seed {$seed}" => [(int) $option, $count, $seed];
                }
            }
        }
    }

    #[DataProvider('games')]
    public function testARandomGameEndsClean(int $option, int $count, int $seed): void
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
            $this->play($option, $players, $seed);
        } catch (\Throwable $e) {
            // The data set is named `<variant>, <n>p, seed <s>`
            $variant = explode(', ', (string) $this->dataName())[0];
            $what = sprintf('Option %d, %d players, seed %d, move %d: %s', $option, $count, $seed, count($this->moves), match (true) {
                $e instanceof ExpectationFailedException => $e->getMessage() . "\n" . $e->getComparisonFailure()?->getDiff(),
                $e instanceof AssertionFailedError => $e->getMessage(),
                default => (string) $e,
            });
            $report = fn(array $moves) => implode("\n", [
                $what,
                '',
                'Replay: ' . BotRuns::replayCommand($variant, $count, $seed),
                'Code: ' . BotRuns::code() . ', run: ' . (getenv('BOT_RUN') ?: 'none'),
                '',
                'Moves (player, state, action, args):',
                ...$moves,
                ...$this->h->recentTrace(),
            ]);
            $end = $this->stuck ? BotRuns::END_STUCK : BotRuns::END_FAILED;
            $file = BotRuns::record($option, $count, $seed, count($this->moves), $this->rounds, $end, $report($this->moves), $this->cards, $this->activatable);
            $this->fail($report(array_slice($this->moves, -self::MOVES_SHOWN)) . "\n\nEvery move: {$file}");
        }
        // Cut short: not a game to log, though what it ran still counts as covered
        if ($this->h->stateId() !== ST_END_GAME) {
            $this->markTestSkipped('the run was stopped');
        }
        BotRuns::record($option, $count, $seed, count($this->moves), $this->rounds, BotRuns::END_WON, null, $this->cards, $this->activatable);
    }

    /** @param list<int> $players */
    private function play(int $option, array $players, int $seed): void
    {
        $this->h->createTable($players, [OPT_EXPANSION => $option], $seed);
        $this->listCards();
        $bot = new RandomPlayer($seed);
        $maxMoves = self::MAX_MOVES_PER_PLAYER * count($players);

        while ($this->h->stateId() !== ST_END_GAME && !BotRuns::stopRequested()) {
            $this->stuck = count($this->moves) >= $maxMoves;
            $this->assertFalse($this->stuck, "the game never ends: {$maxMoves} moves played");
            $this->playOneMove($bot, $players);
        }
    }

    /** @param list<int> $players */
    private function playOneMove(RandomPlayer $bot, array $players): void
    {
        [$state, $active] = $this->toMove();

        $pId = $bot->actor($active, $players);
        $move = $bot->next($state, $pId, in_array($pId, $active, true), $this->loadPageWritingNothing($pId));
        if ($move === null) {
            $pId = $active[0];
            $move = $bot->next($state, $pId, true, $this->loadPageWritingNothing($pId));
        }
        $line = sprintf('%d %s %s %s', $pId, $state, $move['action'], json_encode($move['args']));
        $this->moves[] = $line;
        $this->assertContains($move['action'], RandomPlayer::PLAYED, 'list it in RandomPlayer::PLAYED');

        $notifications = $this->h->act($pId, $move['action'], $move['args']);
        $this->noteCardUses();
        // Each round starts with one Lookout setup
        $this->rounds += count(array_keys($this->h->transitions(), ST_PHASE_ONE_LOOKOUT_SETUP, true));
        $this->assertTrue($notifications !== [] || $this->h->transitions() !== [], "{$line}: no notification and no state change");

        if ($this->h->stateId() === ST_END_GAME) {
            return;
        }
        [$state, $active, $type] = $this->toMove();
        $this->assertNotSame('game', $type, "{$line}: the table rests in game state {$state}");
        $this->assertNotEmpty(array_intersect($active, $players), "{$line}: nobody is to move in {$state}");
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

    /** @return array{string, list<int>, string} the state's name, who is active, the state's type */
    private function toMove(): array
    {
        return $this->h->read(function (Game $game): array {
            $state = $game->gamestate->current();

            return [$state['name'], array_map('intval', $game->gamestate->getActivePlayerList()), $state['type']];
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
