<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeThresholdProduction;

class WarlordsMarket extends TypeThresholdProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_WARLORDS_MARKET;
        $this->name = clienttranslate("Warlord's Market");
        $this->distance = 2;
        $this->spoils = [RESOURCE_GUN, RESOURCE_GUN, RESOURCE_WORKER];
        $this->icons = [ICON_GUN, ICON_VP];
        $this->deals = [RESOURCE_GUN];
        $this->thresholdGood = RESOURCE_GUN;
        $this->thresholdType = ICON_GUN;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {gunIcon} for each {gunAcon} you have more than 2 of in your State. 1 {scoreIcon} for each {gunAcon} you have more than 2 of in your State'),
        ];
    }
}
