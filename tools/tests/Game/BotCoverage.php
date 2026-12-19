<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use SebastianBergmann\CodeCoverage\CodeCoverage;
use SebastianBergmann\CodeCoverage\Node\File;

/**
 * `composer bot-coverage`: a bot run with code coverage on `modules/php`, written to
 * `tools/bot-runs/coverage/<run>/` (gitignored): `html/`, the full report; `coverage.php`, the raw
 * data; `never-run.txt`, what the bot never reached. Written last, `never-run.txt` also marks the
 * report finished, for {@see BotRemote} to bring back.
 *
 * Most card classes are a constructor alone, which runs as soon as the card is in the deck, so code
 * coverage cannot tell which cards were played. `never-run.txt` therefore has two parts: the
 * methods that never ran (a state's trait, a card's own method), and the cards never built, dealt
 * or activated, from what each game logged ({@see BotRuns::record()}).
 *
 * Uses pcov when it is loaded, Xdebug otherwise (much slower).
 */
final class BotCoverage
{
    /** What a game logs of a card, by the flag in its `cards` entry. */
    public const BUILT     = 'b';
    public const DEALT     = 'd';
    public const ACTIVATED = 'a';

    /** Every run's reports, or `$run`'s. */
    public static function dir(?string $run = null): string
    {
        return BotRuns::dir() . '/coverage' . ($run === null ? '' : "/{$run}");
    }

    /** `pcov` or `xdebug`, null when neither is loaded. */
    public static function driver(): ?string
    {
        return match (true) {
            extension_loaded('pcov')   => 'pcov',
            extension_loaded('xdebug') => 'xdebug',
            default                    => null,
        };
    }

    /**
     * What ParaTest needs to collect the coverage and write `$run`'s reports. pcov's workers are
     * told where the code is: left to guess, pcov picks the repository's `src/`.
     *
     * @return list<string>
     */
    public static function paratestArgs(string $run): array
    {
        $args = ['--coverage-html', self::dir($run) . '/html', '--coverage-php', self::dir($run) . '/coverage.php'];
        if (self::driver() === 'pcov') {
            $args[] = "--passthru-php='-d' 'pcov.directory=" . dirname(__DIR__, 3) . "/modules/php'";
        }

        return $args;
    }

    /**
     * The cards of the games that were never built, never dealt, and (of those that can be) never
     * activated.
     *
     * @param iterable<array<string, mixed>> $games log entries
     * @return array{built: list<string>, dealt: list<string>, activated: list<string>}
     */
    public static function unusedCards(iterable $games): array
    {
        $flags = $activatable = [];
        foreach ($games as $game) {
            foreach ($game['cards'] ?? [] as $type => $used) {
                $flags[$type] = ($flags[$type] ?? '') . $used;
            }
            $activatable += array_flip($game['activatable'] ?? []);
        }
        ksort($flags);
        $without = fn(array $cards, string $flag) => array_keys(array_filter($cards, fn(string $used) => !str_contains($used, $flag)));

        return [
            'built'     => $without($flags, self::BUILT),
            'dealt'     => $without($flags, self::DEALT),
            'activated' => $without(array_intersect_key($flags, $activatable), self::ACTIVATED),
        ];
    }

    /**
     * Writes `never-run.txt` from the run's `coverage.php` and log, null when the run wrote no
     * coverage (it stopped before the end).
     *
     * @return ?array{methods: int, cards: int} how many of each it lists
     */
    public static function writeNeverRun(string $run): ?array
    {
        $file = self::dir($run) . '/coverage.php';
        if (!is_file($file)) {
            return null;
        }
        /** @var CodeCoverage $coverage */
        $coverage = require $file;
        $root     = dirname(__DIR__, 3) . '/modules/php/';

        $methods = [];
        foreach ($coverage->getReport() as $node) {
            if (!$node instanceof File || !str_starts_with($node->pathAsString(), $root)) {
                continue;
            }
            foreach ([...array_values($node->classes()), ...array_values($node->traits())] as $type) {
                foreach ($type->methods as $method) {
                    if ($method->executableLines > 0 && $method->executedLines === 0) {
                        $methods[substr($node->pathAsString(), strlen($root))][] = $method->methodName;
                    }
                }
            }
        }
        ksort($methods);
        $methodCount = array_sum(array_map('count', $methods));
        $cards       = self::unusedCards(BotRuns::each($run));

        $lines = [sprintf('Run %s on code %s', $run, BotRuns::code()), ''];
        foreach ($cards as $use => $types) {
            $lines[] = sprintf('Cards never %s (%d): %s', $use, count($types), implode(', ', $types));
        }
        array_push($lines, '', "Methods that never ran ({$methodCount}):");
        foreach ($methods as $path => $names) {
            $lines[] = "  {$path}: " . implode(', ', $names);
        }
        file_put_contents(self::dir($run) . '/never-run.txt', implode("\n", $lines) . "\n");

        return ['methods' => $methodCount, 'cards' => count(array_unique(array_merge(...array_values($cards))))];
    }
}
