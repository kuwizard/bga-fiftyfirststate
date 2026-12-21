<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Models\Production;

class EmptyDistrict extends Production
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_EMPTY_DISTRICT;
        $this->name = clienttranslate("Empty District");
        $this->distance = 2;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_WORKER, RESOURCE_CARD];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_BRICK];
        $this->text = [
            ...$this->getText(true),
            TEXT_DESCRIPTION => clienttranslate('Gain 1 {scoreIcon} for every Wreckage token in your State you have more than 2'),
            TEXT_BONUS_DESCRIPTION => clienttranslate('Gain 1 {brickIcon} for every Wreckage token in your State you have more than 2'),
        ];
    }

    public function getProduct(Player $player): array
    {
        return array_fill(0, max(0, $player->countWreckageTokens() - 2), RESOURCE_VP);
    }

    /** Resolved apart from the Production (WR p.4) */
    public function getBuildingBonus(?Player $player = null): array
    {
        // The card face asks without a player
        return $player === null ? [] : array_fill(0, max(0, $player->countWreckageTokens() - 2), RESOURCE_BRICK);
    }
}
