<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class BotRunsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/bot-runs-' . bin2hex(random_bytes(6));
        putenv("BOT_RUNS_DIR={$this->dir}");
    }

    protected function tearDown(): void
    {
        putenv('BOT_RUNS_DIR');
        array_map('unlink', [...glob("{$this->dir}/failures/*"), ...glob("{$this->dir}/*.jsonl")]);
        @rmdir("{$this->dir}/failures");
        @rmdir($this->dir);
    }

    /** @param list<int> $seeds */
    #[TestWith(['7', [7]])]
    #[TestWith(['3,9', [3, 9]])]
    #[TestWith(['1-3,7', [1, 2, 3, 7]])]
    public function testSeedsAreReadAsWritten(string $spec, array $seeds): void
    {
        $this->assertSame($seeds, BotRuns::parseSeeds($spec));
    }

    #[TestWith([''])]
    #[TestWith(['5-1'])]
    #[TestWith(['1..5'])]
    #[TestWith(['new:3'])]
    public function testAMistypedSeedListIsRefused(string $spec): void
    {
        $this->expectException(\InvalidArgumentException::class);
        BotRuns::parseSeeds($spec);
    }

    public function testAFailedGameIsLoggedWithItsFile(): void
    {
        $file = BotRuns::record(1011, 2, 5, 40, 3, BotRuns::END_FAILED, "Boom\nand the moves");

        $this->assertSame("Boom\nand the moves", file_get_contents($file));
        $entry = iterator_to_array(BotRuns::each(), false)[0];
        $this->assertSame(['Boom', 'fail', $file], [$entry['failure'], $entry['result'], $entry['file']]);
    }

    public function testASoloGameIsReplayedAgainstItsOpponent(): void
    {
        BotRuns::record(1012, 1, 5, 40, 3, BotRuns::END_WON, null, opponent: 1022);

        $this->assertSame(1022, iterator_to_array(BotRuns::each(), false)[0]['opponent']);
        $this->assertSame(
            "BOT_SEEDS=5 composer bot-farm -- --only 'New Era, 1p against Mutants,'",
            BotRuns::replayCommand(BotRuns::label(1012, 1, 1022), 5),
        );
        $this->assertSame('New Era, 2p', BotRuns::label(1012, 2, null));
    }

    public function testCardsUnusedInEveryGameAreListed(): void
    {
        BotRuns::record(1011, 2, 1, 40, 3, BotRuns::END_WON, null, ['camp' => 'b', 'pub' => '', 'school' => 'd'], ['pub']);
        BotRuns::record(1011, 2, 2, 40, 3, BotRuns::END_WON, null, ['camp' => 'ad', 'pub' => 'b', 'school' => ''], ['pub']);

        $this->assertSame(
            ['built' => ['school'], 'dealt' => ['pub'], 'activated' => ['pub']],
            BotCoverage::unusedCards(BotRuns::each()),
        );
    }

    public function testNewSeedsSkipThoseAlreadyPlayed(): void
    {
        BotRuns::record(1011, 2, 1, 40, 3, BotRuns::END_WON, null);
        BotRuns::record(1012, 4, 3, 40, 3, BotRuns::END_WON, null);

        $this->assertSame([2, 4, 5], BotRuns::newSeeds(3));
    }

    public function testTheSoloGamesOfManySeedsCoverEveryVariantAndOpponentButTheRandomOne(): void
    {
        $games = array_map(BotRuns::soloGame(...), range(1, 100));
        $options = array_values(array_unique(array_column($games, 0)));
        $opponents = array_values(array_unique(array_column($games, 1)));
        sort($options);
        sort($opponents);

        $this->assertSame([1011, 1012, 1013], $options);
        $this->assertSame([1021, 1022, 1023, 1024, 1025], $opponents);
        $this->assertSame($games, array_map(BotRuns::soloGame(...), range(1, 100)));
    }
}
