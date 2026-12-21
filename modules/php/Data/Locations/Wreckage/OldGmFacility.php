<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\RowVarietyProduction;

class OldGmFacility extends RowVarietyProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_OLD_GM_FACILITY;
        $this->name = clienttranslate("Old GM Facility");
        $this->distance = 3;
        $this->spoils = [RESOURCE_CARD, RESOURCE_IRON, RESOURCE_IRON, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_VP];
        $this->countedRow = FACTION_ROW_ACTIONS;
        $this->threshold = 2;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for each different Type you have more than 2 in your State in your Action row'),
        ];
    }
}
