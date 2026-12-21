<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

/** Stack atom: `source`, Robert: a hand card goes face down into the State (WR p.3). */
class ChooseCardToRuin extends GameState
{
    /** `[H5]`: 1 VP for each Type the State holds more than this many of */
    private const TYPE_THRESHOLD = 4;

    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_CARD_TO_RUIN,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseCardToRuin',
            description: clienttranslate('${actplayer} must choose a card from hand to add to their State as Ruins'),
            descriptionMyTurn: clienttranslate('${you} must choose a card from hand to add to your State as Ruins'),
        );
    }

    public function getArgs(): array
    {
        return [
            'possibleHandIds' => [],
            '_private' => ['active' => [
                // false: no card is drawn
                'possibleHandIds' => array_fill_keys(Players::getActive()->getHand()->getIds(), false),
            ]],
            'source' => Stack::getCtx()['source'] ?? null,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseCardToRuin(int $id): void
    {
        Snapshots::take();
        $player = Players::getActive();
        $this->game->checkOffered($id, $player->getHand()->getIds());

        $ruinsId = Locations::ruinFromHand($id, $player->getId());
        // Counted after the Ruins is placed (WR p.3)
        $points = $player->countTypesAbove(self::TYPE_THRESHOLD);
        if ($points > 0) {
            $player->increaseResource(RESOURCE_VP, $points);
        }
        Notifications::ruinsAdded($player, $id, Locations::get($ruinsId), Locations::get(Stack::getCtx()['source']), $points);
        Notifications::resourcesChanged($player, $player->getResourcesWithNames([RESOURCE_CARD, RESOURCE_VP]));
        if (Globals::getLastRoundNotify()) {
            Globals::setLastRoundNotify(false);
            Notifications::lastRound($player);
        }
        $this->game->giveExtraTime($player->getId());
        Stack::finishState();
    }

    /** Valid in several states, so it stays on Game; a class state must list it itself. */
    #[PossibleAction]
    public function actResetTurn(): void
    {
        $this->game->actResetTurn();
    }

    public function zombie(int $playerId): void
    {
        Stack::finishState();
    }
}
