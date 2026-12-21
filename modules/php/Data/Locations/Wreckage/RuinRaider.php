<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;

class RuinRaider extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUIN_RAIDER;
        $this->name = clienttranslate("Ruin Raider");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD];
        $this->deals = [RESOURCE_WORKER];
        $this->activationsMax = 2;
        $this->action = new Act(
            [RESOURCE_WORKER],
            [RESOURCE_CARD],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to gain 1 {cardIcon}'),
        ];
    }
}
