<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

/** Stack atom: `source`, the card that drew. The drawn cards lie in the player's LOCATION_KEEP. */
class KeepOneCard extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_KEEP_ONE_CARD,
            type: StateType::ACTIVE_PLAYER,
            name: 'keepOneCard',
            description: clienttranslate('${actplayer} must choose a card to keep'),
            descriptionMyTurn: clienttranslate('${you} must choose a card to keep'),
        );
    }

    public function getArgs(): array
    {
        return [
            'locations' => [],
            '_private' => ['active' => [
                'locations' => Locations::getInLocation([LOCATION_KEEP, Players::getActive()->getId()])->toArray(),
            ]],
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actKeepCard(int $id): void
    {
        Snapshots::take();
        $this->game->checkOffered($id, $this->drawnIds());
        $this->keep($id);
    }

    public function zombie(int $playerId): void
    {
        $this->keep($this->drawnIds()[0]);
    }

    /** @return list<int> */
    private function drawnIds(): array
    {
        return array_values(Locations::getInLocation([LOCATION_KEEP, Players::getActive()->getId()])->getIds());
    }

    private function keep(int $id): void
    {
        $player = Players::getActive();
        $drawn = $this->drawnIds();
        Locations::move($id, [LOCATION_HAND, $player->getId()]);
        Stats::incPlayer($player, STAT_TAKEN_LOCATIONS);
        Notifications::cardKept($player, Locations::get($id), Locations::get(Stack::getCtx()['source']), count($drawn));
        foreach (array_diff($drawn, [$id]) as $discarded) {
            $player->discardSingle($discarded);
            Notifications::locationDiscarded($player, Locations::get($discarded));
        }
        Notifications::resourcesChanged($player, ['card' => $player->getHandAmount()]);
        $this->game->giveExtraTime($player->getId());
        Stack::finishState();
    }
}
