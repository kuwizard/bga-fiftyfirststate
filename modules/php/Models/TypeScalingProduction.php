<?php

namespace Bga\Games\Fiftyfirststate\Models;

/** 1 Good, plus 1 more for every 2 of a Type in the State, the card's own included (WR p.3) */
class TypeScalingProduction extends Production
{
    protected int $scaledGood;
    protected int $scaledType;

    public function getProduct(Player $player): array
    {
        return array_fill(0, 1 + intdiv(count($player->getBoardIcons($this->scaledType)), 2), $this->scaledGood);
    }
}
