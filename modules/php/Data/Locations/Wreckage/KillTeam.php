<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class KillTeam extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_KILL_TEAM;
        $this->name = clienttranslate("Kill Team");
        $this->distance = 2;
        $this->spoils = [RESOURCE_GUN, RESOURCE_GUN, RESOURCE_VP];
        $this->icons = [ICON_GUN, ICON_VP];
        $this->deals = [RESOURCE_GUN];
        $this->activationsMax = 2;
        $this->action = new Act(
            [RESOURCE_GUN],
            [RESOURCE_VP],
            wrecks: [Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {gunIcon} to Wreck 1 Location in an opponent's State and gain 1 {scoreIcon}"),
        ];
    }
}
