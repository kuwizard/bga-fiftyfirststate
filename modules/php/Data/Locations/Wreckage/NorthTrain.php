<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;

class NorthTrain extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_NORTH_TRAIN;
        $this->name = clienttranslate("North Train");
        $this->distance = 1;
        $this->spoils = [RESOURCE_IRON, RESOURCE_CARD];
        $this->icons = [ICON_ARROW];
        $this->deals = [RESOURCE_IRON];
        $this->action = new Act(
            [RESOURCE_IRON, RESOURCE_IRON],
            [RESOURCE_ARROW_GREY, RESOURCE_ARROW_GREY],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 2 {ironIcon} to gain 2 {arrowGreyIcon}'),
        ];
    }
}
