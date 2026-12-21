<?php

namespace Bga\Games\Fiftyfirststate;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Table;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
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
            'expansion' => 101,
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
        Locations::setupNewGame();
        Connections::setupNewGame();
        Preferences::setupNewGame($players, $this->player_preferences);
        Stats::setupNewGame();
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
        ];
    }

    /*
     * getGameProgression:
     */
    function getGameProgression()
    {
        $players = Players::getAll();
        $maxVP = max(
            $players->map(function ($player) {
                return $player->getScore();
            })->toArray()
        );
        if ($maxVP >= 25) {
            if ($this->gamestate->state()['name'] === 'gameEnd') {
                return 100;
            } else {
                return 99;
            }
        } else if ($maxVP === 0) {
            return match ($this->gamestate->state()['name']) {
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

    ////////////////////////////////////
    ////////////   Zombie   ////////////
    ////////////////////////////////////
    /*
     * zombieTurn:
     *   This method is called each time it is the turn of a player who has quit the game (= "zombie" player).
     *   You can do whatever you want in order to make sure the turn of this player ends appropriately
     */
    public function zombieTurn($state, $activePlayer): void
    {
        // Each state class owns its zombie(); this hands over to the ones with their own behaviour
        $class = match ($state['name']) {
            'chooseFaction' => States\ChooseFaction::class,
            'discardCardsGameStart' => States\DiscardCardsGameStart::class,
            'phaseOneLookoutChoose' => States\PhaseOneLookoutChoose::class,
            'phaseThreeAction' => States\PhaseThreeAction::class,
            'studioGameOver' => States\StudioGameOver::class,
            default => null,
        };
        if ($class === null) {
            Stack::finishState();
            return;
        }
        (new $class($this))->zombie((int) $activePlayer);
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

    public static function a()
    {
//        var_dump(Stack::get());
    }
}
