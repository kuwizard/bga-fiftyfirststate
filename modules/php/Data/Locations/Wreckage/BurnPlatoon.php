<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class BurnPlatoon extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_BURN_PLATOON;
        $this->name = clienttranslate("Burn Platoon");
        $this->distance = 2;
        $this->spoils = [RESOURCE_FUEL, RESOURCE_FUEL, RESOURCE_VP];
        $this->icons = [ICON_FUEL, ICON_VP];
        $this->deals = [RESOURCE_FUEL];
        $this->activationsMax = 2;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {fuelIcon} to Wreck 1 Location in an opponent's State and gain 1 {scoreIcon}"),
        ];
    }
}
