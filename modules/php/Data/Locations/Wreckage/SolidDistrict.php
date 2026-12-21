<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\ChoosesType;
use Bga\Games\Fiftyfirststate\Models\CountingAction;
use Bga\Games\Fiftyfirststate\Models\PaysForBestType;
use Bga\Games\Fiftyfirststate\Models\Player;

class SolidDistrict extends CountingAction implements ChoosesType
{
    use PaysForBestType;

    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_SOLID_DISTRICT;
        $this->name = clienttranslate("Solid District");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {workerIcon} to choose 1 Type and gain 1 {scoreIcon} for each of that Type you have more than 2 of in your State'),
        ];
    }

    protected function getGain(Player $player): array
    {
        return $this->payForBestType($player);
    }
}
