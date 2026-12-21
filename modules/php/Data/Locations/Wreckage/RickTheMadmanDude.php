<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class RickTheMadmanDude extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RICK_THE_MADMAN_DUDE;
        $this->name = clienttranslate("Rick the Madman Dude");
        $this->distance = 1;
        $this->spoils = [RESOURCE_GUN, RESOURCE_CARD];
        $this->icons = [ICON_GUN, ICON_ARROW];
        $this->deals = [RESOURCE_GUN];
        $this->action = new Act(
            [RESOURCE_WORKER],
            [],
            wrecks: [Wreck::OWN, Wreck::OPPONENT],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate("Spend 1 {workerIcon} to Wreck 1 Location in your State and 1 Location in an opponent's State"),
        ];
    }
}
