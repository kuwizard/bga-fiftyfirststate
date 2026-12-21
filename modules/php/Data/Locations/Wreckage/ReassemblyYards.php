<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class ReassemblyYards extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_REASSEMBLY_YARDS;
        $this->name = clienttranslate("Reassembly Yards");
        $this->distance = 1;
        $this->spoils = [RESOURCE_IRON, RESOURCE_CARD];
        $this->icons = [ICON_IRON, ICON_ARROW];
        $this->deals = [RESOURCE_IRON];
        $this->activationsMax = 2;
        $this->action = new Act(
            [RESOURCE_WORKER],
            [RESOURCE_ARROW_GREY],
            wrecks: [Wreck::OWN],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to Wreck 1 Location in your State and gain 1 {arrowGreyIcon}'),
        ];
    }
}
