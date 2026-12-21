<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Production;

class RubbleCrew extends Production
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUBBLE_CREW;
        $this->name = clienttranslate("Rubble Crew");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER];
        $this->icons = [ICON_WORKER, ICON_BRICK];
        $this->deals = [RESOURCE_WORKER];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Move 1 Wreckage token to another Location in your State'),
        ];
    }

    public function movesWreckage(): bool
    {
        return !$this->isRuined();
    }
}
