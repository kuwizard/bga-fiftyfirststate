<?php

namespace Bga\Games\Fiftyfirststate\Models;

/** 1 Good and 1 VP for each of a Type in the State beyond the second (WR p.3) */
class TypeThresholdProduction extends Production
{
    protected int $thresholdGood;
    protected int $thresholdType;

    protected function product(Player $player): array
    {
        $over = max(0, count($player->getBoardIcons($this->thresholdType)) - TYPE_THRESHOLD_PER_LOCATION);
        return [...array_fill(0, $over, $this->thresholdGood), ...array_fill(0, $over, RESOURCE_VP)];
    }
}
