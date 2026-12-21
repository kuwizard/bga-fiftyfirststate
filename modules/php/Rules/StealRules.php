<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Player;

class StealRules
{
    public static function stealResourceFromPlayer(Player $victim, string $resourceName, array $spend, int $activatorId): void
    {
        $resource = ResourcesHelper::getResourceType($resourceName);
        $victim->decreaseResource($resource);
        Notifications::resourcesChanged($victim, $victim->getResourcesWithNames([$resource]));
        Notifications::resourceStolen(Players::getActive(), $victim, $resource);
        Stack::insertOnTopAndFinish(
            ST_CREATE_RESOURCE_SOURCE_MAP,
            [
                'spend' => $spend,
                'bonus' => [$resource],
                'activatorId' => $activatorId,
            ]
        );
    }
}
