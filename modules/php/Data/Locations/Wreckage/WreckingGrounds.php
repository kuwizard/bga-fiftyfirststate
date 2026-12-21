<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeScalingProduction;

class WreckingGrounds extends TypeScalingProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_WRECKING_GROUNDS;
        $this->name = clienttranslate("Wrecking Grounds");
        $this->distance = 1;
        $this->spoils = [RESOURCE_IRON, RESOURCE_VP];
        $this->icons = [ICON_IRON, ICON_AMMO];
        $this->deals = [RESOURCE_IRON];
        $this->scaledGood = RESOURCE_IRON;
        $this->scaledType = ICON_IRON;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {ironIcon}. Additionally, 1 {ironIcon} for every 2 {ironAcon} in your State'),
        ];
    }
}
