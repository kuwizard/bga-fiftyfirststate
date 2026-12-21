<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Action;

class JunkPeddler extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_JUNK_PEDDLER;
        $this->name = clienttranslate("Junk Peddler");
        $this->distance = 2;
        $this->spoils = [RESOURCE_WORKER, RESOURCE_WORKER, RESOURCE_CARD];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_WORKER];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to gain 1 {scoreIcon} for every Type you have more than 4 of in your State'),
        ];
    }
}
