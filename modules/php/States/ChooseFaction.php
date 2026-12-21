<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

class ChooseFaction extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_FACTION,
            type: StateType::MULTIPLE_ACTIVE_PLAYER,
            name: 'chooseFaction',
            description: clienttranslate('Other players must set their faction preferences'),
            descriptionMyTurn: clienttranslate('${you} must set your faction preferences'),
            transitions: ['' => ST_DISCARD_CARDS_GAME_START],
        );
    }

    public function getArgs(): array
    {
        $preferences = Preferences::getPreferencesAll();
        return [
            'prodActions' => Factions::getAllProductionsAndActionsUI(),
            '_private' => $preferences,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    public function onEnteringState(): void
    {
        $this->gamestate->setAllPlayersMultiactive();
    }

    #[PossibleAction]
    public function actChooseFactionsPreferences(string $factions, string $sides): void
    {
        Snapshots::take();
        $priorities = explode(';', $factions);
        $sidesList = explode(';', $sides);
        // Anything else breaks the faction assignment, which runs on the last player's choice
        $sorted = $priorities;
        sort($sorted);
        if ($sorted !== ['1', '2', '3', '4']
            || count($sidesList) !== 4
            || array_diff($sidesList, ['1', '2']) !== []) {
            throw new VisibleSystemException('Incorrect faction preferences. Please report this as a bug');
        }
        $this->savePreferencesAndMoveOn(Players::getCurrentId(), $priorities, $sidesList);
    }

    #[PossibleAction]
    #[CheckAction(false)]
    public function actChangedMind(): void
    {
        Snapshots::take();
        $this->gamestate->checkPossibleAction('actChangedMind');
        $this->gamestate->setPlayersMultiactive([Players::getCurrentId()], '');
    }

    #[PossibleAction]
    public function actIDontCare(): void
    {
        Snapshots::take();
        $this->savePreferencesAndMoveOn(Players::getCurrentId(), [0, 0, 0, 0], [0, 0, 0, 0]);
    }

    public function zombie(int $playerId): void
    {
        // No player is logged in during a zombie turn: not actIDontCare()
        Snapshots::take();
        $this->savePreferencesAndMoveOn($playerId, [0, 0, 0, 0], [0, 0, 0, 0]);
    }

    private function savePreferencesAndMoveOn(int $pId, array $factions, array $sides): void
    {
        Preferences::setPreferences($pId, $factions, $sides);
        $thisPlayerIsTheLastOne = count($this->gamestate->getActivePlayerList()) === 1
            && (int) $this->gamestate->getActivePlayerList()[0] === $pId;
        if ($thisPlayerIsTheLastOne) {
            Players::assignNewPreferredColorsToPlayers();
            Notifications::applyFactions(Players::getAllFactionsUI());
            Players::giveEachPlayerCardsSetup();
            Notifications::deckChanged();
            Factions::setupNewGame(Players::getAll()->toArray());
            Stats::applyFactions(Players::getAllFactions());
        }
        $this->gamestate->setPlayerNonMultiactive($pId, '');
    }
}
