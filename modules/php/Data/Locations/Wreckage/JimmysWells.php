<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeThresholdProduction;

class JimmysWells extends TypeThresholdProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_JIMMYS_WELLS;
        $this->name = clienttranslate("Jimmy's Wells");
        $this->distance = 2;
        $this->spoils = [RESOURCE_FUEL, RESOURCE_FUEL, RESOURCE_WORKER];
        $this->icons = [ICON_FUEL, ICON_VP];
        $this->deals = [RESOURCE_FUEL];
        $this->thresholdGood = RESOURCE_FUEL;
        $this->thresholdType = ICON_FUEL;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {fuelIcon} for each {fuelAcon} you have more than 2 of in your State. 1 {scoreIcon} for each {fuelAcon} you have more than 2 of in your State'),
        ];
    }
}
