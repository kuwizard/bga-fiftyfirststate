<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Rules\Wreck;

class ConcreteRats extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_CONCRETE_RATS;
        $this->name = clienttranslate("Concrete Rats");
        $this->distance = 1;
        $this->spoils = [RESOURCE_CARD, RESOURCE_WORKER];
        $this->icons = [ICON_WORKER, ICON_BRICK];
        $this->deals = [RESOURCE_BRICK];
        $this->action = new Act(
            [RESOURCE_WORKER],
            [],
            wrecks: [Wreck::REMOVE],
        );
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to remove 1 Wreckage token'),
        ];
    }
}
