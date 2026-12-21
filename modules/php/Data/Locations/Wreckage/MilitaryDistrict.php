<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\FeaturePassiveAbility;

class MilitaryDistrict extends FeaturePassiveAbility
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_MILITARY_DISTRICT;
        $this->name = clienttranslate("Military District");
        $this->distance = 3;
        $this->spoils = [RESOURCE_CARD, RESOURCE_GUN, RESOURCE_GUN, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_VP];
        $this->passiveAbilities = [LOCATION_ACTION_WRECK => RESOURCE_VP];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} each time you Wreck a Location'),
        ];
    }
}
