<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Feature;

class StripZone extends Feature
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_STRIP_ZONE;
        $this->name = clienttranslate("Strip Zone");
        $this->distance = 3;
        $this->spoils = [RESOURCE_VP, RESOURCE_WORKER, RESOURCE_WORKER, RESOURCE_CARD];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_WORKER];
        $this->text = [
            ...$this->getText(true),
            TEXT_DESCRIPTION => '-',
            TEXT_BONUS_DESCRIPTION => clienttranslate('Choose 1 Type and gain 1 {scoreIcon} for each of that Type you have more than 2 of in your State'),
        ];
    }
}
