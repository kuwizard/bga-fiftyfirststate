<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeScalingProduction;

class DeadlandWells extends TypeScalingProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_DEADLAND_WELLS;
        $this->name = clienttranslate("Deadland Wells");
        $this->distance = 1;
        $this->spoils = [RESOURCE_FUEL, RESOURCE_VP];
        $this->icons = [ICON_FUEL, ICON_AMMO];
        $this->deals = [RESOURCE_FUEL];
        $this->scaledGood = RESOURCE_FUEL;
        $this->scaledType = ICON_FUEL;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {fuelIcon}. Additionally, 1 {fuelIcon} for every 2 {fuelAcon} in your State'),
        ];
    }
}
