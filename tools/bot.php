<?php
declare(strict_types=1);

/**
 * Runs the random-play bot (RandomPlayTest) and reads its log.
 *
 *   composer bot                              seed 1
 *   BOT_SEEDS=1-20 composer bot               seeds 1 to 20 (also `7`, `3,9`)
 *   BOT_SEEDS=new:20 composer bot             20 seeds no game in the log has used yet
 *   composer bot -- --filter 'New Era, 3p,'   extra arguments go to ParaTest
 *   composer bot-report                       every game in the log, by code
 *   BOT_SEEDS=1-5 composer bot-coverage       the same run, with code coverage (BotCoverage)
 *   composer bot-remote set user@host         remember another computer to play on
 *   composer bot-remote status / forget       which one / none any more
 *   BOT_FORCE_REMOTE=1 composer bot           play there (also with bot-coverage)
 *   BOT_DETACH=1 BOT_FORCE_REMOTE=1 composer bot   leave it playing there
 *   composer bot-remote sync                  bring back the games played there, and their coverage
 *   composer bot-remote stop                  stop the run playing there, keeping its coverage
 *
 * `new:N` is resolved here, once: each ParaTest worker builds the test list again, while the log grows.
 */

use BgaTools\Harness\Jsonc;
use BgaTools\Tests\Game\BotCoverage;
use BgaTools\Tests\Game\BotRemote;
use BgaTools\Tests\Game\BotRuns;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$args = array_slice($argv, 1);
if (($args[0] ?? null) === '--report') {
    report(iterator_to_array(BotRuns::each(), false));
    exit(0);
}
if (($args[0] ?? null) === '--remote' && ($args[1] ?? null) === 'sync') {
    try {
        $games = BotRemote::sync();
    } catch (\RuntimeException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
    if ($games !== []) {
        echo "\n";
        report($games);
    }
    exit(0);
}
if (($args[0] ?? null) === '--remote') {
    exit(BotRemote::command(array_slice($args, 1)));
}

$coverage = ($args[0] ?? null) === '--coverage';
if ($coverage) {
    $args = array_slice($args, 1);
    // There, the bot checks its own
    if (!BotRemote::enabled() && BotCoverage::driver() === null) {
        fwrite(STDERR, "No coverage driver: load pcov or Xdebug\n");
        exit(1);
    }
}

$seeds = getenv('BOT_SEEDS') ?: '1';
if (preg_match('/^new:(\d+)$/', $seeds, $m) === 1) {
    $seeds = implode(',', BotRuns::newSeeds((int) $m[1]));
}
try {
    $parsed = BotRuns::parseSeeds($seeds);
} catch (\InvalidArgumentException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$run = getenv('BOT_RUN') ?: date('Ymd-His'); // named already when played on another computer (BotRemote)
if (BotRemote::enabled()) {
    $status = BotRemote::run($seeds, $run, $args, $coverage, $stopped);
    if ($stopped) {
        // The report there may not have reached this terminal
        echo "\n";
        report(iterator_to_array(BotRuns::each($run), false));
    }
    exit($status);
}
if (is_file(BotRuns::stopFile())) {
    unlink(BotRuns::stopFile()); // left by the stop of an earlier run
}
putenv("BOT_SEEDS={$seeds}");
putenv("BOT_RUN={$run}");
putenv('XDEBUG_MODE=' . ($coverage && BotCoverage::driver() === 'xdebug' ? 'coverage' : 'off'));
if ($coverage) {
    $args = [...BotCoverage::paratestArgs($run), ...$args];
}
// A schema apart from the tests', so a bot run and `composer test` can share the server
foreach (['HARNESS_TRACE' => '0', 'HARNESS_DB_SCHEMA' => 'bga_harness_fs_bot'] as $name => $default) {
    if (getenv($name) === false) {
        putenv("{$name}={$default}");
    }
}

// A new worker every 20 games, unless asked otherwise: a worker's memory only grows, which
// fills a small computer over a long run
if (preg_grep('/^(-m|--max-batch-size)(=|$)/', $args) === []) {
    $args = ['--max-batch-size=20', ...$args];
}

printf("Run %s on code %s, seeds %s%s\n\n", $run, BotRuns::code(), compactSeeds($parsed), $coverage ? ', coverage with ' . BotCoverage::driver() : '');
passthru(sprintf(
    'cd %s && %s vendor/bin/paratest -c tools/tests/phpunit.xml --functional --group bot %s',
    escapeshellarg($root),
    escapeshellarg(PHP_BINARY),
    implode(' ', array_map('escapeshellarg', $args)),
), $status);

echo "\n";
report(iterator_to_array(BotRuns::each($run), false));
if ($coverage) {
    $never = BotCoverage::writeNeverRun($run);
    echo $never === null
        ? "\nNo coverage written: the run stopped before the end\n"
        : sprintf("\nCoverage: %s/html/index.html\n%d methods never ran, %d cards went unused: %s/never-run.txt\n", BotCoverage::dir($run), $never['methods'], $never['cards'], BotCoverage::dir($run));
}
exit($status);

/**
 * Per code, newest last: games, seeds and failures, the rounds and end reasons, a line per variant,
 * then each failure with its file.
 *
 * @param list<array<string, mixed>> $entries
 */
function report(array $entries): void
{
    if ($entries === []) {
        echo "No games in the log.\n";

        return;
    }
    $options = Jsonc::gameFile(dirname(__DIR__), 'gameoptions')['101']['values'];
    $byCode = [];
    foreach ($entries as $entry) {
        $byCode[$entry['code']][] = $entry;
    }
    foreach ($byCode as $code => $games) {
        $failed = array_filter($games, fn(array $e) => $e['result'] === 'fail');
        printf(
            "Code %s%s: %d games, seeds %s, %d failed\n",
            $code,
            (string) $code === BotRuns::code() ? ' (current)' : '',
            count($games),
            compactSeeds(array_column($games, 'seed')),
            count($failed),
        );
        printf("  %s\n  Rounds: %s\n  Ends:   %s\n", summary($games), tally($games, 'rounds'), tally($games, 'end'));
        $byVariant = [];
        foreach ($games as $entry) {
            $byVariant[sprintf('%s, %dp', $options[$entry['option']]['name'] ?? $entry['option'], $entry['players'])][] = $entry;
        }
        ksort($byVariant);
        foreach ($byVariant as $variant => $of) {
            printf("    %s: %s; rounds %s; %s\n", $variant, summary($of), tally($of, 'rounds'), tally($of, 'end'));
        }
        foreach ($failed as $entry) {
            printf("  %s\n    %s\n", $entry['failure'], $entry['file']);
        }
    }
}

/** `30 games, won 90.0 %, median 412 moves`. @param non-empty-list<array<string, mixed>> $games */
function summary(array $games): string
{
    $moves = array_column($games, 'moves');
    sort($moves);
    $middle = intdiv(count($moves), 2);
    $median = count($moves) % 2 === 1 ? $moves[$middle] : ($moves[$middle - 1] + $moves[$middle]) / 2;
    $won = count(array_filter($games, fn(array $e) => $e['end'] === BotRuns::END_WON));

    return sprintf('%d games, won %.1f %%, median %s moves', count($games), 100 * $won / count($games), $median);
}

/**
 * `1 ×12, 2 ×40`: how many games have each value of `$key`, numbers in order.
 *
 * @param array<array<string, mixed>> $games
 */
function tally(array $games, string $key): string
{
    $counts = array_count_values(array_column($games, $key));
    ksort($counts, SORT_NATURAL);

    return implode(', ', array_map(fn($value, int $n) => "{$value} ×{$n}", array_keys($counts), $counts));
}

/** `1-3,7`. @param list<int> $seeds */
function compactSeeds(array $seeds): string
{
    $seeds = array_values(array_unique($seeds));
    sort($seeds);
    $parts = [];
    for ($i = 0; $i < count($seeds); $i = $j) {
        for ($j = $i + 1; $j < count($seeds) && $seeds[$j] === $seeds[$j - 1] + 1; $j++) {
        }
        $parts[] = $j - 1 > $i ? "{$seeds[$i]}-{$seeds[$j - 1]}" : (string) $seeds[$i];
    }

    return implode(',', $parts);
}
