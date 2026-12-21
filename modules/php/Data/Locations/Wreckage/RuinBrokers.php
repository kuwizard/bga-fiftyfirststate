<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

class RuinBrokers extends Production
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUIN_BROKERS;
        $this->name = clienttranslate("Ruin Brokers");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for each Location in your State with no Type'),
        ];
    }

    public function getProduct(Player $player): array
    {
        return array_fill(0, $player->countTypelessLocations(), RESOURCE_VP);
    }
}
