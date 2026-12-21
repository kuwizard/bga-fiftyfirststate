<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class IndustrialPurgeInc extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_INDUSTRIAL_PURGE_INC;
        $this->name = clienttranslate("Industrial Purge Inc.");
        $this->distance = 2;
        $this->spoils = [RESOURCE_IRON, RESOURCE_IRON, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_IRON];
        $this->action = new Act(
            [RESOURCE_IRON],
            [RESOURCE_VP, RESOURCE_VP],
            wrecks: [Wreck::OWN],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {ironIcon} to Wreck 1 Location in your State and gain 2 {scoreIcon}'),
        ];
    }
}
