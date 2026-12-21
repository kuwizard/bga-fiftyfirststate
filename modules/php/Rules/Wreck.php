<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;

class Wreck
{
    public const OWN = 'own';
    public const OPPONENT = 'opponent';
    public const ANY = 'any';
    /** The pick that takes a token off, in any State (`[H12]`) */
    public const REMOVE = 'remove';

    /**
     * What `$actor` may put a Wreckage token on, or take one off for {@see REMOVE}. Passed opponents are never targets (RB p.11).
     *
     * @return array<int, array{owner: Player, location: Location, positions: int[]}> by Location id
     */
    public static function targets(Player $actor, string $scope): array
    {
        $owners = [];
        if ($scope !== self::OPPONENT) {
            $owners[] = $actor;
        }
        if ($scope !== self::OWN) {
            $owners = array_merge($owners, array_values(Players::getAllNonPassed($actor->getId())->toArray()));
        }

        $targets = [];
        foreach ($owners as $owner) {
            /** @var Location $location */
            foreach ($owner->getBoard() as $location) {
                $active = array_diff($location->getPrintedIcons(), [ICON_VOID]);
                $positions = $scope === self::REMOVE
                    ? $location->getWreckedPositions()
                    : array_values(array_diff(array_keys($active), $location->getWreckedPositions()));
                if ($positions !== []) {
                    $targets[$location->getId()] = ['owner' => $owner, 'location' => $location, 'positions' => $positions];
                }
            }
        }

        return $targets;
    }

    /**
     * Whether every one of the picks can be made: a card that costs a Wreck can't be used otherwise (WR p.3, p.4).
     *
     * @param string[] $picks the scope of each Wreck, or {@see REMOVE}
     */
    public static function canWreck(Player $actor, array $picks): bool
    {
        $count = static fn(string $scope): int => array_sum(array_map(
            static fn(array $target): int => count($target['positions']),
            self::targets($actor, $scope),
        ));
        $wanted = array_count_values($picks);

        $removals = $wanted[self::REMOVE] ?? 0;

        return $removals <= $count(self::REMOVE)
            && ($wanted[self::OWN] ?? 0) <= $count(self::OWN)
            && ($wanted[self::OPPONENT] ?? 0) <= $count(self::OPPONENT)
            && count($picks) - $removals <= $count(self::ANY);
    }

    /** The card's line reports it. Nothing reacts to a removal. */
    public static function remove(Player $actor, Location $location, int $position): void
    {
        $location->unwreck($position);
        Notifications::wreckageRemoved($actor, $location);
    }

    /**
     * Moving a token is not Wrecking (WR p.2): only this fires the triggers.
     * `$logged` is false when a later line reports the Wreck along with the rest of the card's effect.
     */
    public static function apply(Player $actor, Player $owner, Location $location, int $position, bool $logged = true): void
    {
        $location->wreck($position);
        Notifications::locationWrecked($actor, $owner, $location, $position, $logged);

        $gained = [];
        foreach ($actor->getAllPassiveLocations() as $passive) {
            $gained = array_merge($gained, $passive->activatePassiveAbility($actor, LOCATION_ACTION_WRECK));
        }
        if ($gained !== []) {
            Notifications::resourcesChanged($actor, $actor->getResourcesWithNames($gained));
        }
    }
}
