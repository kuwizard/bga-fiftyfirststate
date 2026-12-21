<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class DeadZoneScout extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_DEAD_ZONE_SCOUT;
        $this->name = clienttranslate("Dead Zone Scout");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD];
        $this->deals = [RESOURCE_CARD];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 2 {workerIcon} to draw 3 {cardIcon}. Keep 1, discard the rest'),
        ];
    }
}
