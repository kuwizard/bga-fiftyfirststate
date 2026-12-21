<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class Tankbusters extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_TANKBUSTERS;
        $this->name = clienttranslate("Tankbusters");
        $this->distance = 2;
        $this->spoils = [RESOURCE_IRON, RESOURCE_IRON, RESOURCE_VP];
        $this->icons = [ICON_IRON, ICON_VP];
        $this->deals = [RESOURCE_IRON];
        $this->activationsMax = 2;
        $this->action = new Act(
            [RESOURCE_IRON],
            [RESOURCE_VP],
            wrecks: [Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {ironIcon} to Wreck 1 Location in an opponent's State and gain 1 {scoreIcon}"),
        ];
    }
}
