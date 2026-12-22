<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use Bga\Games\Fiftyfirststate\Rules\SoloResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.14, "Game end": 25 VP of either side, a point per Location for both, and who wins. */
final class SoloEndTest extends TestCase
{
    use PlaysTheGame;

    /** A Connection brings it to 25: the Action phase goes on, then the game ends without a Cleanup. */
    public function testTheVirtualPlayerTriggersTheEnd(): void
    {
        $this->solo(10, 23);
        $sent = $this->endTurn();

        $this->assertSame(25, $this->virtualScore());
        $this->assertTrue($this->isLastRound());
        [$last] = $this->ofType($sent, 'lastRound');
        $this->assertSame([VIRTUAL_PLAYER_ID, 'Virtual Player'], [$last['args']['player_id'], $last['args']['player_name']]);
        $this->assertContains('player_name', $last['args']['i18n']);
        $this->assertSame('phaseThreeAction', $this->state());

        $sent = $this->endTurn();
        $this->assertSame(27, $this->virtualScore());
        $this->assertSame([], $this->ofType($sent, 'lastRound'), 'Told once');
        $this->assertSame('phaseThreeAction', $this->state());

        $sent = $this->actAs(self::A, 'actActionPass');
        $this->assertSame('gameEnd', $this->state());
        $this->assertContains('{highlight}Phase 4: Cleanup is skipped...', array_column($sent, 'log'));
    }

    public function testTwentyFourDoesNotEndTheGame(): void
    {
        $this->solo(10, 22);
        $this->endTurn();
        $this->assertSame(24, $this->virtualScore());
        $this->assertFalse($this->isLastRound());

        $this->actAs(self::A, 'actActionPass');
        $this->assertSame('phaseOneLookoutChoose', $this->state());
        $this->assertNull($this->h->gameResult);
        $this->assertNull($this->h->loadPage(self::A)['gamedatas']['soloResult']);
    }

    public function testARazeTriggersTheEnd(): void
    {
        $this->solo(0, 23);
        $this->build(self::A, CARD_SHELTER);
        $this->virtualPlayerAttacks();
        $this->deckTop([CARD_SCRAP_METAL]);
        $sent = $this->endTurn();

        $this->assertSame(25, $this->virtualScore());
        $this->assertInOrder($sent, 'virtualPlayerRazes', 'lastRound');
        $this->assertTrue($this->isLastRound());
    }

    /** Museum's Deal is 1 VP: the Raze takes both to 25, and the end is told once, of the player. */
    public function testARazeThatTakesBothToTheEndIsToldOnce(): void
    {
        $this->solo(24, 23);
        $this->build(self::A, CARD_MUSEUM);
        $this->virtualPlayerAttacks();
        $this->deckTop([CARD_CHURCH]);
        $sent = $this->endTurn();

        $this->assertSame([25, 25], [$this->score(self::A), $this->virtualScore()]);
        $this->assertSame([self::A], array_column(array_column($this->ofType($sent, 'lastRound'), 'args'), 'player_id'));
    }

    public function testARebuildTriggersTheEnd(): void
    {
        $this->solo(0, 24, SOLO_APPALACHIANS);
        $this->build(VIRTUAL_PLAYER_ID, CARD_SHELTER);
        $this->virtualPlayerAttacks(VP_MODE_REBUILD);
        $this->deckTop([CARD_SCRAP_METAL]);
        $sent = $this->endTurn();

        $this->assertSame(25, $this->virtualScore());
        $this->assertInOrder($sent, 'resourcesChanged', 'lastRound');
    }

    /** The point for its Open Production comes in the player's turn, so Reset turn takes the end back. */
    public function testItsOpenProductionTriggersTheEndAndResetTurnTakesItBack(): void
    {
        $this->solo(0, 24);
        $this->arranged(fn() => VirtualPlayer::gainFromOpenProduction());
        $this->assertTrue($this->isLastRound());

        $this->solo(0, 24);
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->h->arrange(fn() => VirtualPlayer::gainFromOpenProduction());
        $this->assertTrue($this->isLastRound());
        $this->actAs(self::A, 'actResetTurn');
        $this->assertFalse($this->isLastRound());
        $this->assertSame(24, $this->virtualScore());
    }

    /** "add 1 [VP] to your score for each Location in your State. Do the same for the Virtual Player." */
    public function testBothScoreTheirLocationsAndTheHigherScoreWins(): void
    {
        $this->solo(24, 20);
        $this->build(self::A, CARD_CHURCH);
        $this->build(self::A, CARD_SCHOOL, ruined: true);
        foreach ([CARD_SHELTER, CARD_ARENA] as $card) {
            $this->build(VIRTUAL_PLAYER_ID, $card);
        }
        $this->reach(30, 20);
        $locations = $this->virtualLocations();
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(31, $this->score(self::A), 'The Ruins score nothing');
        $this->assertSame(20 + $locations, $this->virtualScore());
        $gained = array_column($this->ofType($sent, 'endOfGameVPGained'), 'args');
        $this->assertSame([self::A, VIRTUAL_PLAYER_ID], array_column($gained, 'player_id'));
        $this->assertSame([1, $locations], array_column($gained, 'amount'));
        $this->assertSame([31, 20 + $locations], array_column($gained, 'total'));
        $this->assertResult(true, 31);
        $result = $this->resultLine($sent);
        $this->assertStringContainsString('wins', $result['log']);
        $this->assertSame([31, 20 + $locations, 'Survivor'], [$result['args']['score'], $result['args']['virtualScore'], $result['args']['title']]);
        $this->assertContains('title', $result['args']['i18n']);
        $this->assertSame([20.0 + $locations, 2.0], $this->stats());

        // The card: the same live and after a reload
        $panel = $result['args']['result'];
        $this->assertSame([true, 31, 20 + $locations], [$panel['won'], $panel['score'], $panel['virtualScore']]);
        $this->assertSame('Survivor', $panel['title']);
        $this->assertSame($panel, $this->h->loadPage(self::A)['gamedatas']['soloResult']);
    }

    /** "If you have the same or fewer points you lose." The player's own score stays. */
    #[DataProvider('losses')]
    public function testTheSameOrFewerPointsLose(int $behind, string $text): void
    {
        $this->solo(0, 0);
        $locations = $this->virtualLocations();
        $this->reach(30, 30 - $locations + $behind);
        $sent = $this->actAs(self::A, 'actActionPass');

        $this->assertSame([30, 30 + $behind], [$this->score(self::A), $this->virtualScore()]);
        $this->assertResult(false, 30);
        $result = $this->resultLine($sent);
        $this->assertStringContainsString($text, $result['log']);
        $this->assertNull($result['args']['title']);
        $this->assertSame([30.0 + $behind, 0.0], $this->stats());
        $this->assertFalse($result['args']['result']['won']);
        $this->assertNull($result['args']['result']['title']);
    }

    public static function losses(): iterable
    {
        yield 'a tie' => [0, 'a tie at'];
        yield 'fewer' => [1, 'loses'];
    }

    /** RB p.14, the achievement table; "30 >" is below 30. */
    #[DataProvider('titles')]
    public function testAchievementTable(int $score, int $virtualScore, ?string $title): void
    {
        $this->solo(0, 0);
        $this->assertSame($title, SoloResult::getTitle(SoloResult::getAchievement($score, $virtualScore)));
    }

    public static function titles(): iterable
    {
        foreach ([[25, 'Mutant'], [29, 'Mutant'], [30, 'Survivor'], [39, 'Survivor'], [40, 'Human'], [50, 'Trader'], [60, 'Soldier'],
            [70, 'Cyborg'], [79, 'Cyborg'], [80, 'Grand Master'], [120, 'Grand Master']] as [$score, $title]) {
            yield "{$score}" => [$score, 24, $title];
        }
        yield 'a tie' => [80, 80, null];
        yield 'fewer' => [80, 81, null];
    }

    /** The labels of the statistic are the titles, in their order. */
    public function testTheStatisticHasTheTitles(): void
    {
        $this->solo(0, 0);
        $json = preg_replace('#^\s*//.*$#m', '', (string) file_get_contents(dirname(__DIR__, 3) . '/stats.jsonc'));
        $stats = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $labels = $stats['value_labels'][$stats['player'][STAT_SOLO_ACHIEVEMENT]['id']];

        $this->assertNull(SoloResult::getTitle(0));
        $this->assertSame(array_slice($labels, 1), array_map(SoloResult::getTitle(...), range(1, count($labels) - 1)));
    }

    public function testProgressionFollowsTheHigherScore(): void
    {
        $this->solo(5, 10);
        $progression = fn(): int|float => $this->h->read(fn(Game $game): int|float => $game->getGameProgression());
        $this->assertSame(40, $progression());
        $this->reach(5, 25);
        $this->assertSame(99, $progression());
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame(100, $progression());
    }

    /** Studio stops before BGA's end, for debug_undo; debug_endGame goes on to it. */
    public function testOnStudioTheResultWaitsForDebugEndGame(): void
    {
        $this->startGame(1, environment: 'studio', opponent: SOLO_STANDARD);
        $this->toActionPhase(self::A);
        $this->reach(60, 10);
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame('studioGameOver', $this->state());
        $this->assertNull($this->h->gameResult);

        $this->h->debug(self::A, 'debug_endGame');
        $this->assertSame('gameEnd', $this->state());
        $this->assertResult(true, 60);
    }

    /** Tables of several players end as before. */
    public function testATableOfTwoReturnsNoResult(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);
        $this->arranged(fn() => Players::get(self::A)->increaseResource(RESOURCE_VP, 25));
        $this->actAs(self::A, 'actActionPass');
        $this->actAs(self::B, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertNull($this->h->gameResult);
    }

    private function solo(int $score, int $virtualScore, int $opponent = SOLO_STANDARD): void
    {
        if (isset($this->h)) {
            $this->h->dropTable();
        }
        $this->startSolo($opponent);
        $this->toActionPhase(self::A);
        $this->soloScores($score, $virtualScore);
    }

    /** Scores of which one has reached 25, as if in this Action phase. */
    private function reach(int $score, int $virtualScore): void
    {
        $this->soloScores($score, $virtualScore);
        $this->arranged(function (): void {
            Globals::setLastRound(true);
            Globals::setLastRoundNotify(false);
        });
    }

    /**
     * Two workers for a gun: an Action that leaves the State and the deck alone.
     *
     * @return list<array> what was sent when the turn ended
     */
    private function endTurn(): array
    {
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'gun']);
        // Production left it more workers
        if ($this->state() === 'activateSpendWorkersAgain') {
            $this->actAs(self::A, 'actDoNotActivateAgain');
        }
        $before = count($this->h->notifications());
        $this->actAs(self::A, 'actConfirmTurnEnd');

        return array_slice($this->h->notifications(), $before);
    }

    private function assertResult(bool $win, int $score): void
    {
        $this->assertNotNull($this->h->gameResult);
        $this->assertSame([$win, $score], [$this->h->gameResult->win, $this->h->gameResult->score]);
    }

    private function assertInOrder(array $sent, string $first, string $then): void
    {
        $types = array_column($sent, 'type');
        $this->assertContains($first, $types);
        $this->assertContains($then, $types);
        $this->assertLessThan(array_search($then, $types, true), array_search($first, $types, true));
    }

    /** The log line of the result */
    private function resultLine(array $sent): array
    {
        $lines = array_values(array_filter($sent, static fn(array $n): bool => isset($n['args']['virtualScore'])));
        $this->assertCount(1, $lines);

        return $lines[0];
    }

    /** @return array{float, float} the Virtual Player's score and the achievement */
    private function stats(): array
    {
        return $this->h->read(fn(Game $game): array => [
            $game->bga->playerStats->get(STAT_SOLO_VP_SCORE, self::A),
            $game->bga->playerStats->get(STAT_SOLO_ACHIEVEMENT, self::A),
        ]);
    }

    private function virtualScore(): int
    {
        return $this->h->read(fn(): int => Globals::getVpScore());
    }

    private function virtualLocations(): int
    {
        return $this->h->read(fn(): int => VirtualPlayer::getBoard()->count());
    }

    private function isLastRound(): bool
    {
        return $this->h->read(fn(): bool => Globals::isLastRound());
    }

    /** @return list<array> */
    private function ofType(array $notifications, string $type): array
    {
        return array_values(array_filter($notifications, static fn(array $n): bool => $n['type'] === $type));
    }
}
