<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class ScorchedEarthSolutions extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_SCORCHED_EARTH_SOLUTIONS;
        $this->name = clienttranslate("Scorched Earth Solutions");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->action = new Act(
            [RESOURCE_BRICK],
            [RESOURCE_VP, RESOURCE_VP],
            wrecks: [Wreck::OWN],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {brickIcon} to Wreck 1 Location in your State and gain 2 {scoreIcon}'),
        ];
    }
}
