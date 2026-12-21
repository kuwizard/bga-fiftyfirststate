<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class DemolisionHubLocation extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_DEMOLISION_HUB;
        $this->name = clienttranslate("Demolision Hub Location");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER];
        $this->icons = [ICON_VOID];
        $this->deals = [RESOURCE_BRICK];
        $this->action = new Act(
            [RESOURCE_WORKER, RESOURCE_GUN],
            [RESOURCE_VP],
            wrecks: [Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {workerIcon} and 1 {gunIcon} to Wreck 1 Location in an opponent's State and gain 1 {scoreIcon}"),
        ];
    }
}
