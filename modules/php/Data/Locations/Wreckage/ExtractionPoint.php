<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeThresholdProduction;

class ExtractionPoint extends TypeThresholdProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_EXTRACTION_POINT;
        $this->name = clienttranslate("Extraction Point");
        $this->distance = 2;
        $this->spoils = [RESOURCE_IRON, RESOURCE_IRON, RESOURCE_WORKER];
        $this->icons = [ICON_IRON, ICON_VP];
        $this->deals = [RESOURCE_IRON];
        $this->thresholdGood = RESOURCE_IRON;
        $this->thresholdType = ICON_IRON;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {ironIcon} for each {ironAcon} you have more than 2 of in your State. 1 {scoreIcon} for each {ironAcon} you have more than 2 of in your State'),
        ];
    }
}
