<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class UndergroundExplorers extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_UNDERGROUND_EXPLORERS;
        $this->name = clienttranslate("Underground Explorers");
        $this->distance = 1;
        $this->spoils = [RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD];
        $this->deals = [RESOURCE_BRICK];
        $this->action = new Act(
            [RESOURCE_ANY_OF_MAIN],
            [RESOURCE_CARD],
            wrecks: [Wreck::OWN],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {gunIcon}/{ironIcon}/{brickIcon}/{fuelIcon} to Wreck 1 Location in your State and gain 1 {cardIcon}'),
        ];
    }
}
