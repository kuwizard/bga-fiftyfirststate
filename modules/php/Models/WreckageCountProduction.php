<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Models;

/** 1 Good for each Wreckage token in the State beyond the second; the Building Bonus pays the same way, on its own (WR p.4) */
class WreckageCountProduction extends Production
{
    private const TOKENS_THRESHOLD = 2;

    protected int $producedGood;
    protected int $bonusGood;

    protected function product(Player $player): array
    {
        return $this->payForTokens($player, $this->producedGood);
    }

    public function getBuildingBonus(Player $player): array
    {
        return $this->payForTokens($player, $this->bonusGood);
    }

    /** @return int[] */
    private function payForTokens(Player $player, int $good): array
    {
        return array_fill(0, max(0, $player->countWreckageTokens() - self::TOKENS_THRESHOLD), $good);
    }
}
