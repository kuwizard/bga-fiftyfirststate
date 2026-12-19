<?php
declare(strict_types=1);

namespace BgaTools\Tests\Harness;

use Bga\GameFramework\SystemException;
use Bga\GameFramework\Table;
use Bga\GameFramework\UserException;
use Bga\GameFramework\VisibleSystemException;
use BgaTools\FixtureGame\Game;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\TestCase;

/**
 * The harness against a made-up game (FixtureGame/): every framework behaviour the harness
 * models, each checked on its own, so a change to the fake that drifts from BGA fails here
 * before it misleads a game test.
 */
final class HarnessTest extends TestCase
{
    private const A = 101;
    private const B = 102;

    private Harness $h;

    protected function setUp(): void
    {
        $this->h = new Harness(__DIR__ . '/FixtureGame', 'BgaTools\\FixtureGame');
        $this->h->createTable([self::A, self::B]);
    }

    protected function tearDown(): void
    {
        $this->h->dropTable();
    }

    public function testChecksumsShowAnUncommittedWriteAndLeaveItToBeRolledBack(): void
    {
        $score = fn() => Db::value('SELECT `player_score` FROM `player` WHERE `player_id` = ' . self::A);
        $saved = $score();

        $this->h->read(function (): void {
            $before = DbState::checksums();
            $this->assertSame($before, DbState::checksums());

            Db::query('UPDATE `player` SET `player_score` = `player_score` + 1 WHERE `player_id` = ' . self::A);

            $this->assertSame(['player'], array_keys(array_diff_assoc(DbState::checksums(), $before)));
        });

        $this->assertSame($saved, $score());
    }

    private function value(string $name): mixed
    {
        return $this->h->read(fn(Game $game) => $game->get($name));
    }

    /** Studio, 2026-11-15: the new state is entered inside jumpToState(). */
    public function testJumpToStateEntersTheNewStateBeforeTheCallerGoesOn(): void
    {
        $this->assertSame(['before jump', 'args', 'enter ask', 'after jump'], $this->value('trace'));
    }

    public function testAStateWithNoNotifyArgsIsNotSentToTheClients(): void
    {
        $sent = array_values(array_filter($this->h->notifications(), fn(array $n) => $n['type'] === 'gameStateChange'));

        $this->assertSame([10], array_map(fn(array $n) => $n['args']['id'], $sent));
    }

    public function testEveryShownOptionGetsItsDefault(): void
    {
        $this->assertSame('2', $this->h->read(fn(Game $game) => $game->getGameStateValue('shown')));
        $this->assertNull(Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 101'));
    }

    public function testOptionDisplayConditions(): void
    {
        $min   = ['type' => 'minplayers', 'value' => [3, 4]];
        $max   = ['type' => 'maxplayers', 'value' => 2];
        $other = ['type' => 'otheroption', 'id' => 100, 'value' => [2]];
        $all   = [100 => ['default' => 2]];

        $this->assertTrue(Harness::optionShown(['displaycondition' => [$min]], 3));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$min]], 2));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$min, $max]], 3));
        $this->assertTrue(Harness::optionShown(['displaycondition' => [$min, $max], 'displayconditionoperand' => 'or'], 2));
        $this->assertTrue(Harness::optionShown(['displaycondition' => [$other]], 2, [], $all));
        $this->assertFalse(Harness::optionShown(['displaycondition' => [$other]], 2, [100 => 1], $all));
    }

    public function testSetupGetsEveryPreferenceAtItsDefault(): void
    {
        $this->assertSame([self::A => [201 => 0, 202 => 2], self::B => [201 => 0, 202 => 2]], $this->value('preferences'));
    }

    public function testAPreferenceCanBeSetBeforeSetup(): void
    {
        $this->h->setPreference(self::B, 201, 1);
        $this->h->createTable([self::A, self::B]);

        $this->assertSame([201 => 1, 202 => 2], $this->value('preferences')[self::B]);
    }

    public function testAPageLoadIsThatPlayersDatasAndTheStateArgs(): void
    {
        $this->assertSame(['gamedatas' => ['me' => self::B], 'args' => ['n' => 7]], $this->h->loadPage(self::B));
    }

    public function testAPlayerSeesOnlyTheirOwnPrivateArgs(): void
    {
        $args = ['n' => 1, '_private' => [self::A => ['mine' => 'a'], 'active' => ['mine' => 'active']]];

        $this->assertSame(['mine' => 'a'], Harness::argsFor($args, self::A, true)['_private']);
        $this->assertSame(['mine' => 'active'], Harness::argsFor($args, self::B, true)['_private']);
        $this->assertNull(Harness::argsFor($args, self::B, false)['_private']);
    }

    public function testTheLastPlayerToLeaveTransitions(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->assertSame(10, $this->h->stateId());

        $this->h->act(self::B, 'actDone');
        $this->assertSame(99, $this->h->stateId());
        $this->assertSame([20, 99], $this->h->transitions());
    }

    public function testAMultiactivePassSendsWhoIsStillActive(): void
    {
        $sent = $this->h->act(self::A, 'actDone');

        $updates = array_values(array_filter($sent, fn(array $n) => $n['type'] === 'gameStateMultipleActiveUpdate'));
        $this->assertSame([['active' => [(string) self::B]]], array_map(fn(array $n) => $n['args'], $updates));
    }

    public function testMakeEveryoneActiveIsAStateAction(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->arrange(fn(Game $game) => $game->gamestate->jumpToState(25));

        $this->assertSame(
            [(string) self::A, (string) self::B],
            $this->h->read(fn(Game $game) => $game->gamestate->getActivePlayerList()),
        );
    }

    /** setPlayersMultiactive([], …, true) does not reliably transition on BGA: never here. */
    public function testEmptySetPlayersMultiactiveDoesNotTransition(): void
    {
        $this->h->act(self::A, 'actEveryoneOff');

        $this->assertSame(10, $this->h->stateId());
        $this->assertSame([], $this->h->transitions());
    }

    public function testAnInactivePlayerCannotAct(): void
    {
        $this->h->act(self::A, 'actDone');

        $this->expectException(\BgaSystemException::class);
        $this->h->act(self::A, 'actDone');
    }

    public function testAnUncheckedActionIsTakenFromAnInactivePlayer(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->act(self::A, 'actAnytime');

        $this->assertSame(self::A, $this->value('anytime'));
    }

    public function testOnlyPossibleActionsCanBeCalled(): void
    {
        $this->expectException(\BgaSystemException::class);
        $this->h->act(self::A, 'actEnd');
    }

    public function testAFailedActionLeavesNoTrace(): void
    {
        $before = count($this->h->notifications());
        try {
            $this->h->act(self::A, 'actFail');
            $this->fail('actFail did not throw');
        } catch (UserException) {
        }

        $this->assertNull($this->value('failed'));
        $this->assertCount($before, $this->h->notifications());
    }

    /** On BGA statics die with the request. */
    public function testEveryRequestStartsFromFreshStatics(): void
    {
        $this->h->act(self::A, 'actStatic');
        $this->h->act(self::B, 'actStatic');

        $this->assertSame(1, $this->value('counter'));
    }

    public function testAPinnedStaticKeepsItsValueAcrossRequests(): void
    {
        $this->h->pinStatic(Game::class, 'counter', 5);
        $this->h->act(self::A, 'actStatic');
        $this->h->act(self::B, 'actStatic');
        $this->assertSame(6, $this->value('counter'));

        $this->h->pinStatic(Game::class, 'counter', null);
        $this->h->act(self::A, 'actStatic');
        $this->assertSame(1, $this->value('counter'));
    }

    public function testPlayerInfoIsCachedUntilReloaded(): void
    {
        $this->h->act(self::A, 'actEliminate');

        $this->assertSame(['0', '0', '1'], $this->value('eliminated'));
    }

    public function testArgumentsArriveAsStringsAndAreConvertedByType(): void
    {
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'flag' => true, 'ids' => [4, 5], 'letter' => 'b', 'data' => ['x' => [1]]]);

        $this->assertSame([3, true, [4, 5], 'b', ['x' => [1]], null], $this->value('typed'));
    }

    public function testAnEmptyNullableArgumentIsNull(): void
    {
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'flag' => false, 'ids' => [], 'letter' => 'a', 'data' => [], 'optional' => '']);

        $this->assertSame([3, false, [], 'a', [], null], $this->value('typed'));
    }

    public function testAStringOutsideItsEnumIsRefused(): void
    {
        $this->expectException(\BgaSystemException::class);
        $this->h->act(self::A, 'actTyped', ['n' => 3, 'flag' => true, 'ids' => [], 'letter' => 'z', 'data' => []]);
    }

    public function testQueuedRandValuesComeFirst(): void
    {
        $this->h->queueRand(6, 2);
        $this->h->act(self::A, 'actRoll');

        $this->assertSame([6, 2], $this->value('rolls'));
        $this->assertSame([], $this->h->unusedRand());
    }

    public function testAQueuedValueOutsideTheRangeThrows(): void
    {
        $this->h->queueRand(7);

        $this->expectException(\LogicException::class);
        $this->h->act(self::A, 'actRoll');
    }

    public function testTheSameSeedShufflesTheSame(): void
    {
        $this->h->act(self::A, 'actShuffle');
        $first = $this->value('shuffled');

        $this->h->createTable([self::A, self::B]);
        $this->h->act(self::A, 'actShuffle');

        $this->assertSame($first, $this->value('shuffled'));
    }

    public function testARequestSeedReplaysWhateverRanBefore(): void
    {
        $this->h->requestSeed = 3;
        $this->h->act(self::A, 'actShuffle');
        $first = $this->value('shuffled');

        $this->h->createTable([self::A, self::B]);
        mt_rand();
        $this->h->act(self::A, 'actShuffle');

        $this->assertSame($first, $this->value('shuffled'));
    }

    public function testAPlayerStatCanUpdateTheTableStatToo(): void
    {
        $this->h->act(self::A, 'actStat');

        $this->h->read(function (Game $game): void {
            $this->assertSame(2.0, $game->bga->playerStats->get('turns', self::A));
            $this->assertSame(0.0, $game->bga->playerStats->get('turns', self::B));
            $this->assertSame(2.0, $game->bga->tableStats->get('turns'));
        });
    }

    public function testAGameStateHandsTheTurnToAnotherPlayer(): void
    {
        $this->h->act(self::A, 'actHandOver');

        $this->assertSame([15, 30], $this->h->transitions());
        $this->assertSame(self::B, $this->h->activePlayerId());
        try {
            $this->h->act(self::A, 'actEnd');
            $this->fail('An inactive player ended the turn');
        } catch (\BgaSystemException) {
        }
        $this->h->act(self::B, 'actEnd');
        $this->assertSame(99, $this->h->stateId());
    }

    public function testReloadStateSendsTheStateAgainWithoutEnteringIt(): void
    {
        $this->h->act(self::A, 'actHandOver');
        $sent = $this->h->act(self::B, 'actReload');

        $this->assertSame(['gameStateChange'], array_column($sent, 'type'));
        $this->assertSame(['reloaded' => true], $sent[0]['args']['args']);
        $this->assertSame([], $this->h->transitions());
    }

    public function testAStateClassRunsBesideTheArrayStates(): void
    {
        $this->h->act(self::A, 'actHandOver');
        $this->h->act(self::B, 'actToClass');
        $this->assertSame(40, $this->h->stateId());

        $this->h->act(self::B, 'actBack');
        $this->assertSame(30, $this->h->stateId());
    }

    public function testTheGamelogPacketIsShapedAsOnStudio(): void
    {
        $this->h->act(self::A, 'actDone');
        $this->h->act(self::B, 'actDone');

        $row = Db::rows('SELECT * FROM `gamelog` ORDER BY `gamelog_packet_id` DESC LIMIT 1')[0];
        $this->assertSame(['0', null, (string) self::B], [$row['gamelog_private'], $row['gamelog_player'], $row['gamelog_current_player']]);
        foreach (json_decode($row['gamelog_notification'], true) as $notification) {
            $this->assertArrayHasKey('uid', $notification);
        }
    }

    public function testADebugFunctionRunsAsARequest(): void
    {
        $this->h->debug(self::A, 'debug_setValue', ['colour', '3']);

        $this->assertSame(3, $this->value('colour'));
    }

    public function testArrangeCommitsAndReadNeverDoes(): void
    {
        $this->h->arrange(fn(Game $game) => $game->put('arranged', true));
        $this->h->read(fn(Game $game) => $game->put('leaked', true));

        $this->assertTrue($this->value('arranged'));
        $this->assertNull($this->value('leaked'));
    }

    /** Every row of every table, and the auto-increment counters. */
    private function dump(): array
    {
        Db::query('SET SESSION information_schema_stats_expiry = 0');
        $dump = [];
        foreach (Db::rows("SELECT `TABLE_NAME` AS `name`, `AUTO_INCREMENT` AS `counter` FROM information_schema.`TABLES` WHERE `TABLE_SCHEMA` = DATABASE() ORDER BY `TABLE_NAME`") as $table) {
            $dump[$table['name']] = [$table['counter'], Db::rows("SELECT * FROM `{$table['name']}` ORDER BY 1")];
        }

        return $dump;
    }

    public function testARestoredTableIsTheTableSetupBuilds(): void
    {
        putenv('HARNESS_SNAPSHOTS=0');
        try {
            $this->h->createTable([self::A, self::B]);
        } finally {
            putenv('HARNESS_SNAPSHOTS');
        }
        $built = [$this->dump(), $this->h->notifications(), $this->h->transitions()];
        $this->h->act(self::A, 'actDone');

        $this->h->createTable([self::A, self::B]);

        $this->assertEquals($built, [$this->dump(), $this->h->notifications(), $this->h->transitions()]);
    }

    public function testASavedTableComesBackWithItsOwnSeed(): void
    {
        $this->h->act(self::A, 'actRoll');
        $saved = $this->h->saveTable();
        $dump  = $this->dump();
        $this->h->act(self::A, 'actDone');

        $this->h->restoreTable($saved, 5);
        $this->assertEquals($dump, $this->dump());
        $this->h->act(self::A, 'actRoll');
        $fromFive = $this->value('rolls');

        $this->h->restoreTable($saved, 5);
        $this->h->act(self::A, 'actRoll');
        $this->assertSame($fromFive, $this->value('rolls'));
    }

    public function testAfterRequestRunsOnlyAfterACommit(): void
    {
        $seen = [];
        $this->h->afterRequest = function (string $request) use (&$seen): void {
            $seen[] = $request;
        };

        $this->h->act(self::A, 'actDone');
        try {
            $this->h->act(self::B, 'actFail');
        } catch (UserException) {
        }
        $this->h->read(fn() => null);

        $this->assertSame(['actDone'], $seen);
    }

    /** A game catching BGA's own exception classes gets the framework's too. */
    public function testFrameworkExceptionsAreBgaExceptions(): void
    {
        $this->assertInstanceOf(\BgaUserException::class, new UserException('x'));
        $this->assertInstanceOf(\BgaSystemException::class, new SystemException('x'));
        $this->assertInstanceOf(\BgaVisibleSystemException::class, new VisibleSystemException('x'));
    }

    public function testAnInterfaceInStatesBreaksSetup(): void
    {
        $broken = new Harness(__DIR__ . '/BrokenFixtureGame', 'BgaTools\\BrokenFixtureGame');

        $this->expectExceptionMessage('States/ holds an interface');
        try {
            $broken->createTable([self::A]);
        } finally {
            $broken->dropTable();
        }
    }
}
