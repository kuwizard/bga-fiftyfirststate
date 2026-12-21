<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;

class Pile extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_PILE;
        $this->name = clienttranslate("Pile");
        $this->distance = 0;
        $this->spoils = [RESOURCE_BRICK];
        $this->icons = [ICON_VOID];
        $this->deals = [RESOURCE_BRICK];
        $this->buildingBonus = [RESOURCE_BRICK, RESOURCE_BRICK];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate('2 {brickIcon}'),
        ];
    }
}
