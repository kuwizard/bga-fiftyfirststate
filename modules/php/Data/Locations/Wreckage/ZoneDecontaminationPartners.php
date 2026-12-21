<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class ZoneDecontaminationPartners extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_ZONE_DECONTAMINATION;
        $this->name = clienttranslate("Zone Decontamination Partners");
        $this->distance = 2;
        $this->spoils = [RESOURCE_GUN, RESOURCE_GUN, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_GUN];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {gunIcon} to Wreck 1 Location in your State and gain 2 {scoreIcon}'),
        ];
    }
}
