<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Harness\Jsonc;
use BgaTools\Tests\Game\Checks\Validate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The solo table as setup leaves it, RB p.13 "Setup". */
final class SoloSetupTest extends TestCase
{
    use PlaysTheGame;

    private const EMPTY_BOARD = ['production' => [], 'feature' => [], 'actions' => []];

    private const EMPTY_PILES = ['attack' => [], 'merchant' => [], 'development' => []];

    /** Literal values: the constants load with the game, after the providers run. */
    public static function opponents(): iterable
    {
        yield 'standard' => [1021, null, '000000'];
        yield 'mutants' => [1022, 2, 'ff0000'];
        yield 'new york' => [1023, 0, '869da8'];
        yield 'merchants' => [1024, 3, '0000ff'];
        yield 'appalachians' => [1025, 1, 'ffa500'];
    }

    #[DataProvider('opponents')]
    public function testTheVirtualPlayerStartsWithNothing(int $opponent, ?int $faction, string $color): void
    {
        $this->startSolo($opponent);

        $this->assertSame([
            'id' => VIRTUAL_PLAYER_ID,
            'name' => 'Virtual Player',
            'color' => $color,
            'opponent' => $opponent,
            'faction' => $faction,
            'score' => 0,
            'passed' => false,
            'locations' => self::EMPTY_BOARD,
            'piles' => self::EMPTY_PILES,
        ], $this->virtualPlayer());
        $this->assertSame(VP_MODE_CONNECTIONS, $this->h->read(fn() => Globals::getVpMode()));
        $this->assertSame('1', Db::value('SELECT COUNT(*) FROM `player`'));
    }

    public function testARandomOpponentIsAnyOfTheFactionsAndNeverNone(): void
    {
        $drawn = [];
        for ($seed = 1; $seed <= 20; $seed++) {
            $this->startSolo(SOLO_RANDOM, seed: $seed, stopAt: 'chooseFaction');
            $virtualPlayer = $this->virtualPlayer();
            $this->assertNotNull($virtualPlayer['faction']);
            $drawn[$virtualPlayer['opponent']] = true;
        }
        ksort($drawn);

        $this->assertSame([SOLO_MUTANTS, SOLO_NEW_YORK, SOLO_MERCHANTS, SOLO_APPALACHIANS], array_keys($drawn));
    }

    public function testARandomOpponentStaysTheSame(): void
    {
        $this->startSolo(SOLO_RANDOM, stopAt: 'chooseFaction');
        $opponent = $this->virtualPlayer()['opponent'];
        $this->answerUntil('phaseThreeAction');
        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame(2, $this->h->read(fn() => Globals::getRoundNumber()));
        $this->assertSame($opponent, $this->virtualPlayer()['opponent']);
    }

    /** "Set up the game normally": 6 cards dealt and 4 kept, score 0, one Faction board. */
    public function testThePlayerIsSetUpAsUsual(): void
    {
        $this->startSolo();

        $this->assertCount(4, $this->hand(self::A));
        $this->assertSame([], $this->board(self::A));
        $this->assertSame(0, $this->score(self::A));
        $this->assertSame('3', Db::value('SELECT COUNT(*) FROM `factions`'));
        $this->assertSame(self::A, $this->active());
        $this->assertSame(self::A, $this->h->read(fn() => Globals::getFirstPlayerId()));
    }

    public function testThePlayerGetsTheFactionTheyChose(): void
    {
        $this->startSolo(stopAt: 'chooseFaction');
        $this->actAs(self::A, 'actChooseFactionsPreferences', ['factions' => '3;1;2;4', 'sides' => '1;1;1;1']);

        // The second preference is the Appalachians'
        $this->assertSame(FACTION_APPALACHIAN, $this->h->read(fn() => Players::get(self::A)->getFaction()));
    }

    /** RB p.14: the first player token stays with the player. */
    public function testThePlayerIsFirstAgainInTheSecondRound(): void
    {
        $this->startSolo();
        $this->answerUntil('phaseThreeAction');
        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame(2, $this->h->read(fn() => Globals::getRoundNumber()));
        $this->assertSame(self::A, $this->h->read(fn() => Globals::getFirstPlayerId()));
    }

    #[DataProvider('playerCounts')]
    public function testOnlyASoloTableHasAVirtualPlayer(int $players): void
    {
        $this->startGame($players);

        $this->assertNull($this->virtualPlayer());
        $this->assertSame([], Db::rows("SELECT * FROM `global_variables` WHERE `name` LIKE 'vp%'"));
        $this->assertSame([], Db::rows('SELECT * FROM `global` WHERE `global_id` = ' . OPT_SOLO));
    }

    public static function playerCounts(): iterable
    {
        yield '2p' => [2];
        yield '3p' => [3];
        yield '4p' => [4];
    }

    public function testTheOptionIsOfferedToOnePlayerOnly(): void
    {
        $this->startSolo();
        $options = Jsonc::gameFile(dirname(__DIR__, 3), 'gameoptions');

        $this->assertSame(
            [SOLO_STANDARD, SOLO_MUTANTS, SOLO_NEW_YORK, SOLO_MERCHANTS, SOLO_APPALACHIANS, SOLO_RANDOM],
            array_keys($options[OPT_SOLO]['values']),
        );
        $this->assertTrue(Harness::optionShown($options[OPT_SOLO], 1));
        $this->assertFalse(Harness::optionShown($options[OPT_SOLO], 2));
    }

    public function testItsLocationsAreOnThePageByRowAndBelongToNoPlayer(): void
    {
        $this->startSolo();
        $quarry = $this->build(VIRTUAL_PLAYER_ID, CARD_QUARRY);

        $this->assertSame([$quarry], array_column($this->virtualPlayer()['locations']['production'], 'id'));
        $this->assertSame([$quarry], array_values($this->h->read(fn() => VirtualPlayer::getBoard()->getIds())));
        $this->assertNull($this->h->read(fn() => Players::getOwner($quarry)));
        $this->assertSame([], $this->board(self::A));
    }

    public function testAnUndoBringsItBackAndLeavesItsOwnerIdAlone(): void
    {
        $this->startSolo();
        $quarry = $this->build(VIRTUAL_PLAYER_ID, CARD_QUARRY);
        $this->h->arrange(function (): void {
            Globals::setVpScore(7);
            Snapshots::take();
        }, self::A);
        $data = json_decode(Db::value('SELECT `data` FROM `fs_snapshot` ORDER BY `snapshot_id` DESC LIMIT 1'), true);
        $this->assertContains('board_0', array_column($data['locations'], 'location_location'));

        $this->h->arrange(function () use ($quarry): void {
            Globals::setVpScore(9);
            Globals::setVpMode(VP_MODE_RAZE);
            Locations::discard([$quarry]);
        });
        $this->h->arrange(fn() => Snapshots::restoreLast(), self::A);

        $virtualPlayer = $this->virtualPlayer();
        $this->assertSame(7, $virtualPlayer['score']);
        $this->assertSame([$quarry], array_column($virtualPlayer['locations']['production'], 'id'));
        $this->assertSame(VP_MODE_CONNECTIONS, $this->h->read(fn() => Globals::getVpMode()));
    }

    public function testValidateKnowsWhatTheVirtualPlayerMayHold(): void
    {
        $this->startSolo();
        $id = $this->build(VIRTUAL_PLAYER_ID, CARD_QUARRY);
        $this->assertSame([], Validate::failures($this->h));

        Db::query("UPDATE `locations` SET `is_ruined` = 1 WHERE `location_id` = {$id}");
        $this->assertSame(["Location {$id} is a Ruins of the Virtual Player"], Validate::failures($this->h));

        Db::query("UPDATE `locations` SET `is_ruined` = 0, `location_location` = 'hand_0' WHERE `location_id` = {$id}");
        $this->assertSame(["Location {$id} is in unknown 'hand_0'"], Validate::failures($this->h));
    }

    public function testValidateRefusesTheVirtualPlayersCardsWithTwoPlayers(): void
    {
        $this->startGame(2);
        $id = (int) Db::value("SELECT `location_id` FROM `locations` WHERE `location_location` = 'deck' LIMIT 1");
        Db::query("UPDATE `locations` SET `location_location` = 'board_0' WHERE `location_id` = {$id}");

        $this->assertSame(["Location {$id} is in unknown 'board_0'"], Validate::failures($this->h));
    }

    private function virtualPlayer(): ?array
    {
        return $this->h->loadPage(self::A)['gamedatas']['virtualPlayer'];
    }
}
