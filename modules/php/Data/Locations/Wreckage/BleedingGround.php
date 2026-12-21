<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Production;

class BleedingGround extends Production
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_BLEEDING_GROUND;
        $this->name = clienttranslate("Bleeding Ground");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK, RESOURCE_WORKER];
        $this->icons = [ICON_BRICK, ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {brickIcon} for each {brickAcon} you have more than 2 of in your State. 1 {scoreIcon} for each {brickAcon} you have more than 2 of in your State'),
        ];
    }
}
