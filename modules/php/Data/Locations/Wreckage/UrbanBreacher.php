<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\WreckageCountProduction;

class UrbanBreacher extends WreckageCountProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_URBAN_BREACHER;
        $this->name = clienttranslate("Urban Breacher");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER, RESOURCE_CARD];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->producedGood = RESOURCE_VP;
        $this->bonusGood = RESOURCE_VP;
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for every Wreckage token in your State you have more than 2'),
            TEXT_BONUS_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for every Wreckage token in your State you have more than 2'),
        ];
    }
}
