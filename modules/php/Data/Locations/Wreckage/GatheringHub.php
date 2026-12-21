<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;

class GatheringHub extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_GATHERING_HUB;
        $this->name = clienttranslate("Gathering Hub");
        $this->distance = 3;
        $this->spoils = [RESOURCE_WORKER, RESOURCE_WORKER, RESOURCE_VP, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_VP];
        $this->text = [
            ...$this->getText(true),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for each different Type you have in your State (max. 6)'),
        ];
    }
}
