<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class CultOfMadness extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_CULT_OF_MADNESS;
        $this->name = clienttranslate("Cult of Madness");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK];
        $this->icons = [ICON_CHURCH];
        $this->deals = [RESOURCE_BRICK];
        $this->buildingWrecks = [Wreck::OPPONENT, Wreck::OPPONENT, Wreck::OWN];
        $this->gainAfterBuildingWrecks = [RESOURCE_CARD];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate("Wreck 2 Locations in any opponent's State and 1 Location in your State. Gain 1 {cardIcon}"),
        ];
    }
}
