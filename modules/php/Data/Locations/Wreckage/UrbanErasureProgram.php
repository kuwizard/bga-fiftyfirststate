<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class UrbanErasureProgram extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_URBAN_ERASURE_PROGRAM;
        $this->name = clienttranslate("Urban Erasure Program");
        $this->distance = 1;
        $this->spoils = [RESOURCE_GUN, RESOURCE_CARD];
        $this->icons = [ICON_GUN, ICON_ARROW];
        $this->deals = [RESOURCE_GUN];
        $this->action = new Act(
            [RESOURCE_ARROW_RED],
            [],
            wrecks: [Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {arrowRedIcon} to Wreck 1 Location in an opponent's State"),
        ];
    }
}
