<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\RowVarietyProduction;

class BlackGoldTerritory extends RowVarietyProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_BLACK_GOLD_TERRITORY;
        $this->name = clienttranslate("Black Gold Territory");
        $this->distance = 3;
        $this->spoils = [RESOURCE_CARD, RESOURCE_FUEL, RESOURCE_FUEL, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_VP];
        $this->countedRow = FACTION_ROW_FEATURE;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for each different Type in your Feature row'),
        ];
    }
}
