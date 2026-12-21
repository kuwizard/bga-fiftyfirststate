<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;

class ChemicalWaste extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_CHEMICAL_WASTE;
        $this->name = clienttranslate("Chemical Waste");
        $this->distance = 0;
        $this->spoils = [RESOURCE_WORKER];
        $this->icons = [ICON_VOID];
        $this->deals = [RESOURCE_WORKER];
        $this->buildingBonus = [RESOURCE_WORKER];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate('1 {workerIcon}'),
        ];
    }
}
