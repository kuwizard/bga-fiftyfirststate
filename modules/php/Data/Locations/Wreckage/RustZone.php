<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\RowVarietyProduction;

class RustZone extends RowVarietyProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUST_ZONE;
        $this->name = clienttranslate("The Rust Zone");
        $this->distance = 3;
        $this->spoils = [RESOURCE_CARD, RESOURCE_BRICK, RESOURCE_BRICK, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_VP];
        $this->countedRow = FACTION_ROW_ACTIONS;
        $this->threshold = 3;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for each different Type you have more than 3 in your State in your Action row'),
        ];
    }
}
