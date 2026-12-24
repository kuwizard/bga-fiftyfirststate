<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use BgaTools\Harness\Jsonc;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * What the random-play bot keeps between runs, in `tools/bot-runs/` (gitignored): `runs.jsonl`, one
 * line per game, and `failures/`, one file per failed game.
 *
 * A seed replays the same game only on the same code, so every game is filed under the code it ran
 * on: the commit, plus a hash of the uncommitted changes to tracked files when there are any.
 */
final class BotRuns
{
    public const END_WON    = 'won';
    public const END_STUCK  = 'stuck';
    public const END_FAILED = 'failed';

    /** Played though `gameoptions.jsonc` does not offer them yet. Numbers: the game's constants may not be loaded. */
    private const UNRELEASED = [1013 => 'Wreckage'];

    /** "Random faction": not played, as it only draws one of the other opponents */
    private const RANDOM_OPPONENT = 1026;

    private static ?string $code = null;

    /** @return array<int, string> the expansion option's values the bot plays => their names */
    public static function variants(): array
    {
        $values = Jsonc::gameFile(dirname(__DIR__, 3), 'gameoptions')['101']['values'];

        return array_map(fn(array $value): string => $value['name'], $values) + self::UNRELEASED;
    }

    /** @return array<int, string> the "Solo opponent" option's values => their names */
    public static function opponents(): array
    {
        $values = Jsonc::gameFile(dirname(__DIR__, 3), 'gameoptions')['102']['values'];

        return array_map(fn(array $value): string => $value['name'], $values);
    }

    /**
     * The one solo game of a seed, always the same for that seed.
     *
     * @return array{int, int} the expansion option's value and the "Solo opponent" one's
     */
    public static function soloGame(int $seed): array
    {
        // Not `$seed` itself: the game's own draws start from it
        $random = new Randomizer(new Mt19937(crc32("solo {$seed}")));
        $draw = fn(array $values): int => $values[$random->getInt(0, count($values) - 1)];

        return [
            $draw(array_keys(self::variants())),
            $draw(array_values(array_diff(array_keys(self::opponents()), [self::RANDOM_OPPONENT]))),
        ];
    }

    /** `New Era, 3p` or `New Era, 1p against Mutants`: how a game is named in the tests, the log's report and `--filter`. */
    public static function label(int $option, int $players, ?int $opponent): string
    {
        $label = sprintf('%s, %dp', self::variants()[$option] ?? $option, $players);

        return $opponent === null ? $label : $label . ' against ' . (self::opponents()[$opponent] ?? $opponent);
    }

    /** `BOT_RUNS_DIR` moves it, for the tests of this class. */
    public static function dir(): string
    {
        return getenv('BOT_RUNS_DIR') ?: dirname(__DIR__, 3) . '/tools/bot-runs';
    }

    /**
     * While this file is there, the run ends early: games being played stop at their next move and
     * the rest are skipped, so ParaTest still finishes and writes its coverage. The next run
     * removes it.
     */
    public static function stopFile(): string
    {
        return self::dir() . '/stop';
    }

    public static function stopRequested(): bool
    {
        clearstatcache(true, self::stopFile());

        return is_file(self::stopFile());
    }

    /** `BOT_CODE` names it on the farm, whose clients have no git repository. */
    public static function code(): string
    {
        if (self::$code === null && getenv('BOT_CODE')) {
            self::$code = getenv('BOT_CODE');
        }
        if (self::$code === null) {
            $root   = escapeshellarg(dirname(__DIR__, 3));
            $commit = trim((string) shell_exec("git -C {$root} rev-parse --short=10 HEAD"));
            $diff   = (string) shell_exec("git -C {$root} diff HEAD");
            self::$code = $diff === '' ? $commit : $commit . '+' . substr(sha1($diff), 0, 8);
        }

        return self::$code;
    }

    /**
     * One game's line in the log, its failure's text in a file of its own.
     *
     * @param array<string, string> $cards card type => its uses, {@see BotCoverage}
     * @param list<string> $activatable
     * @return ?string the failure's file
     */
    public static function record(int $option, int $players, int $seed, int $moves, int $rounds, string $end, ?string $failure, array $cards = [], array $activatable = [], ?int $opponent = null): ?string
    {
        $entry = self::entry($option, $players, $seed, $moves, $rounds, $end, $failure, $cards, $activatable, $opponent);
        if ($failure !== null) {
            self::writeFailure($option, $players, $opponent, $seed, $failure);
        }
        self::ensureDir(self::dir());
        file_put_contents(self::dir() . '/runs.jsonl', json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);

        return $entry['file'];
    }

    /**
     * What {@see record()} logs, written nowhere: on the farm the worker hands it to the kit
     * (`FarmResults`), and the server writes the line and the failure's file here. `$failure` is the
     * failure's full text; the log keeps its first line.
     *
     * @param array<string, string> $cards card type => its uses, {@see BotCoverage}
     * @param list<string> $activatable
     * @return array<string, mixed>
     */
    public static function entry(int $option, int $players, int $seed, int $moves, int $rounds, string $end, ?string $failure, array $cards = [], array $activatable = [], ?int $opponent = null): array
    {
        return [
            'time'    => date('c'),
            'run'     => getenv('BOT_RUN') ?: null,
            'code'    => self::code(),
            'option'  => $option,
            'players' => $players,
            'opponent' => $opponent,
            'seed'    => $seed,
            'moves'   => $moves,
            'rounds'  => $rounds,
            'end'     => $end,
            'result'  => $failure === null ? 'pass' : 'fail',
            'failure' => $failure === null ? null : strtok($failure, "\n"),
            'file'    => $failure === null ? null : str_replace(dirname(__DIR__, 3) . '/', '', self::failurePath($option, $players, $opponent, $seed)),
            'cards'   => $cards,
            'activatable' => $activatable,
        ];
    }

    /** @return \Generator<int, array<string, mixed>> every game played (of one run, when named), oldest first */
    public static function each(?string $run = null): \Generator
    {
        $file = self::dir() . '/runs.jsonl';
        if (!is_file($file)) {
            return;
        }
        $handle = fopen($file, 'rb');
        while (($line = fgets($handle)) !== false) {
            $entry = json_decode($line, true);
            if (is_array($entry) && ($run === null || $entry['run'] === $run)) {
                yield $entry;
            }
        }
        fclose($handle);
    }

    /**
     * The games of each(), without their cards: those are most of a line, and only
     * {@see BotCoverage} reads them, a game at a time. Thousands of games fit in memory without them.
     *
     * @return list<array<string, mixed>>
     */
    public static function games(?string $run = null): array
    {
        $games = [];
        foreach (self::each($run) as $entry) {
            $games[] = self::withoutCards($entry);
        }

        return $games;
    }

    /**
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    public static function withoutCards(array $entry): array
    {
        unset($entry['cards'], $entry['activatable']);

        return $entry;
    }

    /** @return list<int> `7`, `3,9`, `1-20`, or a mix (`1-3,7`) */
    public static function parseSeeds(string $spec): array
    {
        $seeds = [];
        foreach (explode(',', $spec) as $part) {
            if (preg_match('/^\s*(\d+)(?:-(\d+))?\s*$/', $part, $m) !== 1 || (int) ($m[2] ?? $m[1]) < (int) $m[1]) {
                throw new \InvalidArgumentException("BOT_SEEDS='{$spec}': write 7, 1-20, 3,9 or new:20");
            }
            array_push($seeds, ...range((int) $m[1], (int) ($m[2] ?? $m[1])));
        }

        return $seeds;
    }

    /** @return list<int> the `$count` lowest seeds no game in the log has used, on any code */
    public static function newSeeds(int $count): array
    {
        $played = [];
        foreach (self::each() as $entry) {
            $played[$entry['seed']] = true;
        }
        $seeds = [];
        for ($seed = 1; count($seeds) < $count; $seed++) {
            if (!isset($played[$seed])) {
                $seeds[] = $seed;
            }
        }

        return $seeds;
    }

    /** How to play the game again on the farm, alone. */
    public static function replayCommand(string $label, int $seed): string
    {
        return sprintf("BOT_SEEDS=%d composer bot-farm -- --only '%s,'", $seed, $label);
    }

    private static function failurePath(int $option, int $players, ?int $opponent, int $seed): string
    {
        return sprintf('%s/failures/o%d-%dp%s-seed%d-%s.txt', self::dir(), $option, $players, $opponent === null ? '' : "-{$opponent}", $seed, self::code());
    }

    private static function writeFailure(int $option, int $players, ?int $opponent, int $seed, string $failure): void
    {
        $path = self::failurePath($option, $players, $opponent, $seed);
        self::ensureDir(dirname($path));
        file_put_contents($path, $failure);
    }

    /** Parallel workers may race to create it. */
    private static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create {$dir}");
        }
    }
}
