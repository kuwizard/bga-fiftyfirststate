<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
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
 * Not in the default run: `composer bot`. `BOT_SEEDS` picks the seeds (`7`, `1-20`, `3,9`; default
 * `1`). A seed replays the same game on the same code.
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

    /** @return iterable<string, array{int, int, int}> */
    public static function games(): iterable
    {
        $root = dirname(__DIR__, 3);
        // Read without a Harness, which the list of tests is built without
        $options = Jsonc::decodeFile("{$root}/gameoptions.json")['101']['values'];
        $gameinfos = [];
        require "{$root}/gameinfos.inc.php";

        foreach (self::seeds(getenv('BOT_SEEDS') ?: '1') as $seed) {
            foreach ($options as $option => $value) {
                foreach ($gameinfos['players'] as $count) {
                    yield "{$value['name']}, {$count}p, seed {$seed}" => [(int) $option, $count, $seed];
                }
            }
        }
    }

    /** @return list<int> */
    private static function seeds(string $list): array
    {
        $seeds = [];
        foreach (explode(',', $list) as $part) {
            if (preg_match('/^\s*(\d+)(?:-(\d+))?\s*$/', $part, $m) !== 1) {
                throw new \InvalidArgumentException("BOT_SEEDS: '{$part}' is not a seed or a range");
            }
            array_push($seeds, ...range((int) $m[1], (int) ($m[2] ?? $m[1])));
        }

        return $seeds;
    }

    #[DataProvider('games')]
    public function testARandomGameEndsClean(int $option, int $count, int $seed): void
    {
        $players = $this->playerIds($count);
        $this->h = new Harness(dirname(__DIR__, 3), 'Bga\\Games\\Fiftyfirststate');
        $this->h->traceKept = self::REQUESTS_TRACED;
        $this->h->keepNotifications = false;
        $this->h->cacheSetups = false;
        Watch::over($this->h, $players);

        try {
            $this->play($option, $players, $seed);
        } catch (\Throwable $e) {
            $this->fail(implode("\n", [
                sprintf('Option %d, %d players, seed %d, move %d:', $option, $count, $seed, count($this->moves)),
                match (true) {
                    $e instanceof ExpectationFailedException => $e->getMessage() . "\n" . $e->getComparisonFailure()?->getDiff(),
                    $e instanceof AssertionFailedError => $e->getMessage(),
                    default => (string) $e,
                },
                '',
                "Replay: BOT_SEEDS={$seed} composer bot -- --filter '" . $this->dataName() . "'",
                '',
                'Last moves (player, state, action, args):',
                ...array_slice($this->moves, -self::MOVES_SHOWN),
                ...$this->h->recentTrace(),
            ]));
        }
    }

    /** @param list<int> $players */
    private function play(int $option, array $players, int $seed): void
    {
        $this->h->createTable($players, [OPT_EXPANSION => $option], $seed);
        $bot = new RandomPlayer($seed);
        $maxMoves = self::MAX_MOVES_PER_PLAYER * count($players);

        while ($this->h->stateId() !== ST_END_GAME) {
            $this->assertLessThan($maxMoves, count($this->moves), 'the game never ends');
            $this->playOneMove($bot, $players);
        }
    }

    /** @param list<int> $players */
    private function playOneMove(RandomPlayer $bot, array $players): void
    {
        $pages = [];
        foreach ($players as $playerId) {
            $pages[$playerId] = $this->h->loadPage($playerId);
            $this->assertSame([], $this->pageLoadWrites($playerId), "{$playerId}'s page load wrote to the database");
        }
        [$state, $active] = $this->toMove();

        $move = $bot->next($state, $active, $pages);
        $line = sprintf('%d %s %s %s', $move['player'], $state, $move['action'], json_encode($move['args']));
        $this->moves[] = $line;
        $this->assertContains($move['action'], RandomPlayer::PLAYED, 'list it in RandomPlayer::PLAYED');

        $notifications = $this->h->act($move['player'], $move['action'], $move['args']);
        $this->assertTrue($notifications !== [] || $this->h->transitions() !== [], "{$line}: no notification and no state change");

        if ($this->h->stateId() === ST_END_GAME) {
            return;
        }
        [$state, $active, $type] = $this->toMove();
        $this->assertNotSame('game', $type, "{$line}: the table rests in game state {$state}");
        $this->assertNotEmpty(array_intersect($active, $players), "{$line}: nobody is to move in {$state}");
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
     * What `getAllDatas()` and the state args write. They run in a rolled-back read, so the writes
     * only show from inside it.
     *
     * @return list<string>
     */
    private function pageLoadWrites(int $playerId): array
    {
        return $this->h->read(function (Game $game): array {
            $before = DbState::capture(['gamelog']);
            (new \ReflectionMethod($game, 'getAllDatas'))->invoke($game);
            $game->gamestate->argsOf($game->gamestate->current());

            // A global's row is created with its default the first time it is read
            return array_values(array_filter(
                DbState::diff($before, DbState::capture(['gamelog'])),
                fn(string $write) => preg_match('/^global_variables \[\w+\] added: /', $write) !== 1,
            ));
        }, $playerId);
    }
}
