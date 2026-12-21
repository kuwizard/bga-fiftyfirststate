<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class MikeTheSnitch extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_MIKE_THE_SNITCH;
        $this->name = clienttranslate("Mike the Snitch");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD, ICON_ARROW];
        $this->deals = [RESOURCE_CARD];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to Wreck 1 Location in your State and gain 1 {arrowUniIcon}'),
        ];
    }
}
