<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class ExplosivesStock extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_EXPLOSIVES_STOCK;
        $this->name = clienttranslate("Explosives Stock");
        $this->distance = 1;
        $this->spoils = [RESOURCE_WORKER, RESOURCE_WORKER];
        $this->icons = [ICON_CHURCH];
        $this->deals = [RESOURCE_WORKER];
        $this->buildingWrecks = [Wreck::ANY, Wreck::ANY, Wreck::ANY];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate("Wreck 3 Locations in your and/or opponents' States"),
        ];
    }
}
