<?php

namespace Bga\Games\Fiftyfirststate\StateTraits;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Managers\Factions;
use Bga\Games\Fiftyfirststate\Managers\Players;
use \Bga\GameFramework\Actions\CheckAction;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

trait ChooseFactionTrait
{
    public function argChooseFaction()
    {
        $preferences = Preferences::getPreferencesAll();
        return [
            'prodActions' => Factions::getAllProductionsAndActionsUI(),
            '_private' => $preferences,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    public function actChooseFactionsPreferences(string $factions, string $sides)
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

    #[CheckAction(false)]
    public function actChangedMind()
    {
        Snapshots::take();
        $this->gamestate->checkPossibleAction('actChangedMind');
        $this->gamestate->setPlayersMultiactive([Players::getCurrentId()], '');
    }

    public function actIDontCare()
    {
        Snapshots::take();
        $this->savePreferencesAndMoveOn(Players::getCurrentId(), [0, 0, 0, 0], [0, 0, 0, 0]);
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
