<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeScalingProduction;

class RustedRigs extends TypeScalingProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUSTED_RIGS;
        $this->name = clienttranslate("Rusted Rigs");
        $this->distance = 1;
        $this->spoils = [RESOURCE_GUN, RESOURCE_VP];
        $this->icons = [ICON_GUN, ICON_AMMO];
        $this->deals = [RESOURCE_GUN];
        $this->scaledGood = RESOURCE_GUN;
        $this->scaledType = ICON_GUN;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {gunIcon}. Additionally, 1 {gunIcon} for every 2 {gunAcon} in your State'),
        ];
    }
}
