<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

class MargotTheEvictor extends Production
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_MARGOT_THE_EVICTOR;
        $this->name = clienttranslate("Margot the Evictor");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_BRICK];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getTextWithBuildingBonus(),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for every different Type you have more than 4 in your State'),
            TEXT_BONUS_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for every different Type you have more than 4 in your State'),
        ];
    }

    protected function product(Player $player): array
    {
        return array_fill(0, $player->countTypesAbove(TYPE_THRESHOLD_PER_TYPE), RESOURCE_VP);
    }

    public function getBuildingBonus(Player $player): array
    {
        return $this->getProduct($player);
    }
}
