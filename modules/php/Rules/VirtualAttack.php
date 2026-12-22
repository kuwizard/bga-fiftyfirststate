<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Models\Location;

/**
 * Solo: what a card revealed by the Virtual Player matches: which Location of the player an attack hits (RB p.13),
 * which Deal a Merchant Attack does, and whether the Appalachians Rebuild (RB p.15). Reads nothing but the cards given.
 */
class VirtualAttack
{
    /** RB p.13, tie-break 6: the Goods gained by Razing, the most important first */
    private const GOODS_PRIORITY = [
        RESOURCE_CARD, RESOURCE_WORKER, RESOURCE_VP, RESOURCE_ARROW_UNIVERSAL, RESOURCE_ARROW_BLUE, RESOURCE_ARROW_GREY,
        RESOURCE_ARROW_RED, RESOURCE_AMMO, RESOURCE_BRICK, RESOURCE_FUEL, RESOURCE_IRON, RESOURCE_GUN,
        RESOURCE_DEVELOPMENT, RESOURCE_DEFENCE,
    ];

    /**
     * @param Location[] $state the player's, Ruins included
     * @return list<Location> none: the attack is unsuccessful; several: still tied after every tie-break
     */
    public static function findTargets(Location $attackCard, array $state): array
    {
        $matching = array_filter(
            $state,
            static fn(Location $location): bool => !$location->isRuined() && self::countMatches($attackCard, $location) > 0,
        );
        $targets = self::highest($matching, static fn(Location $location): int => self::countMatches($attackCard, $location));
        $targets = self::highest($targets, static fn(Location $location): int => $location->getDistance());
        $targets = self::highest($targets, self::categoryRank(...));

        return self::highest($targets, self::goodsByPriority(...));
    }

    /**
     * @param int[] $deals the Goods of the player's Deals
     * @return ?int the one the Merchant Attack discards, none: it is unsuccessful
     */
    public static function findMatchingDeal(Location $attackCard, array $deals): ?int
    {
        return array_values(array_intersect($attackCard->getDeals(), $deals))[0] ?? null;
    }

    /**
     * @param Location[] $pile the Development pile
     * @param Location[] $state the Virtual Player's
     * @return ?Location one of the State that shares a Type with a card of the pile
     */
    public static function findRebuildMatch(array $pile, array $state): ?Location
    {
        foreach ($pile as $card) {
            foreach ($state as $location) {
                if (self::countMatches($card, $location) > 0) {
                    return $location;
                }
            }
        }

        return null;
    }

    /** `[H21]`: a card with no Type matches every Type of the other one (RB p.9, p.19; WR p.3) */
    private static function countMatches(Location $attackCard, Location $location): int
    {
        $attackTypes = array_diff($attackCard->getIcons(), [ICON_VOID]);
        $types = array_diff($location->getIcons(), [ICON_VOID]);
        if ($types === [] || $attackTypes === []) {
            return max(1, count($types), count($attackTypes));
        }

        return count(array_intersect($types, $attackTypes));
    }

    /** Tie-breaks 2 to 5: unused Actions, used Actions, Features, Productions (`[H17]`) */
    private static function categoryRank(Location $location): int
    {
        return match (true) {
            $location instanceof Action => $location->isUsed() ? 3 : 4,
            $location instanceof Feature => 2,
            default => 1,
        };
    }

    /** @return list<int> how many of each Goods, in the order of the priority: PHP compares such lists item by item */
    private static function goodsByPriority(Location $location): array
    {
        $amounts = array_count_values($location->getSpoils());

        return array_map(static fn(int $goods): int => $amounts[$goods] ?? 0, self::GOODS_PRIORITY);
    }

    /**
     * @param Location[] $locations
     * @param \Closure(Location): (int|list<int>) $value
     * @return list<Location> those with the highest value
     */
    private static function highest(array $locations, \Closure $value): array
    {
        if ($locations === []) {
            return [];
        }
        $values = array_map($value, $locations);
        $highest = max($values);

        return array_values(array_filter($locations, static fn(int $key): bool => $values[$key] === $highest, ARRAY_FILTER_USE_KEY));
    }
}
