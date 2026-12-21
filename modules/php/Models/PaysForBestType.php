<?php

namespace Bga\Games\Fiftyfirststate\Models;

/** 1 VP for each of one Type in the State beyond the second (WR p.3) */
trait PaysForBestType
{
    /** A tie goes to the first Type in ICON_* order */
    public function chosenType(Player $player): int
    {
        $counts = $player->countTypes();
        ksort($counts);
        return $counts === [] ? ICON_VP : array_search(max($counts), $counts, true);
    }

    /** @return int[] */
    private function payForBestType(Player $player): array
    {
        $count = $player->countTypes()[$this->chosenType($player)] ?? 0;
        return array_fill(0, max(0, $count - TYPE_THRESHOLD_PER_LOCATION), RESOURCE_VP);
    }
}
