<?php

namespace Bga\Games\Fiftyfirststate\States;

use Bga\GameFramework\StateType;
use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use Bga\Games\Fiftyfirststate\Rules\ResourceSourceRules;

class ChooseResourceSource extends GameState
{
    public function __construct(protected Game $game)
    {
        parent::__construct(
            $game,
            id: ST_CHOOSE_RESOURCE_SOURCE,
            type: StateType::ACTIVE_PLAYER,
            name: 'chooseResourceSource',
            description: clienttranslate('${actplayer} must choose resources to spend'),
            descriptionMyTurn: clienttranslate('${you} need to spend ${resourcesList}. ${spendText}'),
        );
    }

    public function getArgs(): array
    {
        $ctx = Stack::getCtx();
        $resource = $ctx['resourceIcon'];
        $toSpend = empty($ctx['sourcesRaw']) ? [$resource] : array_merge([$resource],
            array_map('key', $ctx['sourcesRaw']));
        $sources = $ctx['sources'];
        if (isset($sources['joker'])) {
            $sources['jokerIcon'] = ResourcesHelper::getResourceName($sources['joker']);
        }
        // TODO: Remove this "if" after 24/11/2024
        if (isset($sources['locations'])) {
            $sources['locations'] = array_values($sources['locations']);
        }
        return [
            'resourceIcon' => ResourcesHelper::getResourceName($resource),
            'resourcesList' => ResourcesHelper::getResourceNames($toSpend),
            'spendText' => clienttranslate('Choose where to spend {resourceIcon} from:'),
            'sources' => $sources,
            'willPlayNextTurn' => Globals::willPlayNextTurn(),
        ];
    }

    #[PossibleAction]
    public function actChooseSource(int $id): void
    {
        Snapshots::take();
        $ctx = Stack::getCtx();
        $sources = $ctx['sources'];
        $offered = [
            ...array_column($sources['locations'] ?? [], 'id'),
            ...array_column($sources['locationsWithJoker'] ?? [], 'id'),
        ];
        if (isset($sources['faction'])) {
            $offered[] = 0;
        }
        if (isset($sources['joker'])) {
            $offered[] = $sources['joker'];
        }
        $this->game->checkOffered($id, $offered);
        $resourceToSpend = in_array($id, ALL_RESOURCES_LIST) ? $id : $ctx['resourceIcon'];
        ResourceSourceRules::decreaseResource(
            $id,
            Players::getActive(),
            $resourceToSpend,
            $ctx['activatorId']
        );
        ResourceSourceRules::addAtomToContinueProcessResources($ctx, [$resourceToSpend]);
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
