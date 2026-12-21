<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class NukeMessiah extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_NUKE_MESSIAH;
        $this->name = clienttranslate("Nuke Messiah");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK, RESOURCE_VP];
        $this->icons = [ICON_BRICK, ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->activationsMax = 2;
        $this->action = new Act(
            [RESOURCE_BRICK],
            [RESOURCE_VP],
            wrecks: [Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {brickIcon} to Wreck 1 Location in an opponent's State and gain 1 {scoreIcon}"),
        ];
    }
}
