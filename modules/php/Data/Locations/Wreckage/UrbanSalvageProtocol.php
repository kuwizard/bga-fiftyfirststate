<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class UrbanSalvageProtocol extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_URBAN_SALVAGE_PROTOCOL;
        $this->name = clienttranslate("Urban Salvage Protocol");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER];
        $this->icons = [ICON_BRICK, ICON_WORKER];
        $this->deals = [RESOURCE_BRICK];
        $this->activationsMax = 2;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to Wreck 1 Location in your State and gain 2 {workerIcon}'),
        ];
    }
}
