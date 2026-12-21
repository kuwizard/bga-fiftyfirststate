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
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;

/** Stack atom: `source`, the Feature that gives; `gains`, the Goods to pick one of. */
class ChooseGain extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_GAIN,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseGain',
            description: clienttranslate('${actplayer} must choose what to gain'),
            descriptionMyTurn: clienttranslate('${you} must choose what to gain'),
        );
    }

    public function getArgs(): array
    {
        $ctx = Stack::getCtx();

        return [
            'resources' => ResourcesHelper::getResourceNames($ctx['gains'] ?? []),
            'source' => $ctx['source'] ?? null,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseGain(string $resourceName): void
    {
        Snapshots::take();
        $this->game->checkOffered($resourceName, $this->getArgs()['resources']);
        $this->gain(ResourcesHelper::getResourceType($resourceName));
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

    private function gain(int $resource): void
    {
        $player = Players::getActive();
        $player->increaseResource($resource);
        Notifications::passiveAbilityApplied($player, Locations::get(Stack::getCtx()['source']), [$resource]);
        Stats::incPlayer($player, STAT_PLAYER_FEATURES_ACTIVATED);
        if ($resource === RESOURCE_CARD) {
            Notifications::locationsDrawn($player);
            Notifications::deckChanged();
            // The card has been seen: "Reset turn" must not give it back, and the turn ends like after any draw
            Snapshots::savepoint();
            Stack::removeNextIfState(ST_CONFIRM_TURN_END);
        }
        Notifications::resourcesChanged($player, $player->getResourcesWithNames([$resource]));
        $this->game->giveExtraTime($player->getId());
        Stack::finishState();
    }
}
