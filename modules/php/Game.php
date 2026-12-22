<?php

namespace Bga\Games\Fiftyfirststate;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Table;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Helpers\GameOptions;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;
use Bga\Games\Fiftyfirststate\Rules\SoloResult;
use Bga\Games\Fiftyfirststate\Rules\WorkersRules;

require_once __DIR__ . '/constants.inc.php';

class Game extends Table
{
    use Core\DebugTrait;

    public static $instance = null;

    function __construct()
    {
        parent::__construct();
        self::$instance = $this;
        self::initGameStateLabels([
            'expansion' => OPT_EXPANSION,
            'soloOpponent' => OPT_SOLO,
        ]);
    }

    public static function get(): Game
    {
        return self::$instance;
    }

    /*
     * setupNewGame:
     */
    protected function setupNewGame($players, $options = [])
    {
        Players::setupNewGame($players, $options);
        $this->bga->playerScore->initDb(array_keys($players));
        $this->bga->playerScoreAux->initDb(array_keys($players));
        Locations::setupNewGame();
        Connections::setupNewGame();
        Preferences::setupNewGame($players, $this->player_preferences);
        Stats::setupNewGame();
        if (Players::isSolo()) {
            VirtualPlayer::setupNewGame();
        }
        return ST_CHOOSE_FACTION;
    }

    /*
     * getAllDatas:
     */
    public function getAllDatas(): array
    {
        $this->updateDBTableCustom();
        $currentPlayerId = Players::getCurrentId();
        return [
            'expansion' => GameOptions::getExpansion(),
            'players' => Players::getUiData($currentPlayerId),
            'firstPlayerId' => Globals::getFirstPlayerId(),
            'round' => Globals::getRoundNumber(),
            'deck' => Locations::countInLocation(LOCATION_DECK),
            'discard' => Locations::countInLocation(LOCATION_DISCARD),
            'discardLastLocation' => Locations::getTopOf(LOCATION_DISCARD),
            'connections' => [
                Connections::getTopOf(LOCATION_CONNECTIONS_RED_FLIPPED),
                Connections::getTopOf(LOCATION_CONNECTIONS_BLUE_FLIPPED),
            ],
            'lastRound' => Globals::isLastRound(),
            'virtualPlayer' => Players::isSolo() ? VirtualPlayer::getUiData() : null,
            'soloResult' => Players::isSolo() ? SoloResult::getUiData() : null,
        ];
    }

    /*
     * getGameProgression:
     */
    function getGameProgression()
    {
        $scores = Players::getAll()->map(function ($player) {
            return $player->getScore();
        })->toArray();
        if (Players::isSolo()) {
            $scores[] = VirtualPlayer::getScore();
        }
        $maxVP = max($scores);
        if ($maxVP >= 25) {
            if ($this->gamestate->getCurrentMainState()->name === 'gameEnd') {
                return 100;
            } else {
                return 99;
            }
        } else if ($maxVP === 0) {
            return match ($this->gamestate->getCurrentMainState()->name) {
                'discardCardsGameStart' => 0,
                'phaseOneLookoutChoose' => 1,
                default => 2,
            };
        } else {
            return (100 / 25) * $maxVP;
        }
    }

    /** An id or a name from the client must be one of those it was offered. */
    public function checkOffered(int|string $choice, array $offered): void
    {
        if (!in_array($choice, $offered)) {
            throw new VisibleSystemException("The choice $choice is not one you can make. Please report this as a bug");
        }
    }

    /** Valid in several states, so it lives here and the state classes that offer it hand over to it. */
    public function actUndo(): void
    {
        Snapshots::take();
        Stack::removeAllAtomsWithState(ST_ACTIVATE_SECOND_TIME);
        Stack::removeAllAtomsWithState(ST_ACTIVATE_SPEND_WORKERS_AGAIN);
        $nextState = Globals::isActionDone() ? ST_CONFIRM_TURN_END : ST_PHASE_THREE_ACTION;
        Stack::insertOnTopAndFinish($nextState);
    }

    public function actResetTurn(): void
    {
        Snapshots::take();
        // The undo point is then an earlier turn's
        if (Stack::getCtx()['inProduction'] ?? false) {
            throw new VisibleSystemException('There is no turn to reset during the Production phase');
        }
        $this->undoRestorePoint();
        Resources::forget();
        $this->gamestate->reloadState();
    }

    public function actSpendWorkers(): void
    {
        Snapshots::take();
        WorkersRules::spendWorkers();
    }

    public function actEnablePlaceDefenceState(): void
    {
        Snapshots::take();
        Stack::insertOnTopAndFinish(ST_PLACE_DEFENCE);
    }

    #[CheckAction(false)]
    public function actPassNextTurn(): void
    {
        Snapshots::take();
        Globals::updatePassNextTurn(Players::getCurrentId(), true);
    }

    #[CheckAction(false)]
    public function actCancelPassNextTurn(): void
    {
        Snapshots::take();
        Globals::updatePassNextTurn(Players::getCurrentId(), false);
    }

    function actChangePreference($pref, $value)
    {
//        Preferences::set($this->getCurrentPlayerId(), $pref, $value);
    }

    /////////////////////////////////////
    //////////   DB upgrade   ///////////
    /////////////////////////////////////
    // You don't have to care about this until your game has been published on BGA.
    // Once your game is on BGA, this method is called everytime the system detects a game running with your old Database scheme.
    // In this case, if you change your Database scheme, you just have to apply the needed changes in order to
    //   update the game database and allow the game to continue to run with your new version.
    /////////////////////////////////////
    /*
     * upgradeTableDb
     *  - int $from_version : current version of this game database, in numerical form.
     *      For example, if the game was running with a release of your game named "140430-1345", $from_version is equal to 1404301345
     */
    public function upgradeTableDb($from_version)
    {
        $this->applyDbUpgradeToAllDB(
            'CREATE TABLE IF NOT EXISTS `DBPREFIX_fs_snapshot` (
                `snapshot_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `data`        MEDIUMTEXT   NOT NULL,
                PRIMARY KEY (`snapshot_id`)
            ) ENGINE = InnoDB DEFAULT CHARSET = utf8'
        );
        $wreckedColumn = $this->getObjectListFromDB("SHOW COLUMNS FROM `locations` LIKE 'wrecked_icons'");
        if ($wreckedColumn === []) {
            $this->applyDbUpgradeToAllDB('ALTER TABLE `DBPREFIX_locations` ADD `wrecked_icons` TINYINT NOT NULL DEFAULT 0');
        }
    }

    function updateDBTableCustom()
    {
    }

    /////////////////////////////////////////////////////////////
    // Exposing protected methods, please use at your own risk //
    /////////////////////////////////////////////////////////////

    // Exposing protected method getCurrentPlayerId
    public static function getCurrentPId()
    {
        return self::get()->getCurrentPlayerId();
    }
}
