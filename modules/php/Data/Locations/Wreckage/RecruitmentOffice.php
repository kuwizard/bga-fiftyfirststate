<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\FeaturePassiveAbility;

class RecruitmentOffice extends FeaturePassiveAbility
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RECRUITMENT_OFFICE;
        $this->name = clienttranslate("Recruitment Office");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD];
        $this->icons = [ICON_WORKER, ICON_CARD];
        $this->deals = [RESOURCE_WORKER];
        $this->buildingBonus = [RESOURCE_WORKER, RESOURCE_WORKER];
        $this->passiveAbilities = [LOCATION_ACTION_NEW_TYPE => [RESOURCE_WORKER, RESOURCE_WORKER]];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => clienttranslate('Each time you build a Location with a Type not already in your State, gain 2 {workerIcon}'),
            TEXT_BONUS_DESCRIPTION => clienttranslate('2 {workerIcon}'),
        ];
    }
}
