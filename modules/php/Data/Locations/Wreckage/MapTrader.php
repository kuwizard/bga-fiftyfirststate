<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;

class MapTrader extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_MAP_TRADER;
        $this->name = clienttranslate("Map Trader");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD];
        $this->deals = [RESOURCE_VP];
        $this->action = new Act(
            [RESOURCE_ANY_OF_MAIN, RESOURCE_ANY_OF_MAIN],
            [RESOURCE_CARD],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 2 {gunIcon}/{ironIcon}/{brickIcon}/{fuelIcon} to gain 1 {cardIcon}'),
        ];
    }
}
