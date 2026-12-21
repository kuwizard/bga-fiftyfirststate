<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\FeaturePassiveAbility;

class ProsperityPlanner extends FeaturePassiveAbility
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_PROSPERITY_PLANNER;
        $this->name = clienttranslate("Prosperity Planner");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER, RESOURCE_CARD];
        $this->icons = [ICON_CARD, ICON_BRICK];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Each time you build a Location with a Type not already in your State, gain 1 {cardIcon} or 1 {arrowGreyIcon}'),
        ];
    }

    public function getGainsOnNewType(): array
    {
        return [RESOURCE_CARD, RESOURCE_ARROW_GREY];
    }
}
