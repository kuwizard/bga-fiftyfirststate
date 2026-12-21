<?php

namespace Bga\Games\Fiftyfirststate\Models;

/** 1 VP for each different Type in one row of the State beyond the threshold (WR p.4) */
class RowVarietyProduction extends Production
{
    protected string $countedRow;
    protected int $threshold = 0;

    protected function product(Player $player): array
    {
        return array_fill(0, max(0, count($player->countTypes($this->countedRow)) - $this->threshold), RESOURCE_VP);
    }
}
