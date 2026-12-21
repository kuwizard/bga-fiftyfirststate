<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;

/** What may be Wrecked or have its token taken off, and doing either. */
class Wreck
{
    public const WreckScope OWN = WreckScope::OWN;
    public const WreckScope OPPONENT = WreckScope::OPPONENT;
    public const WreckScope ANY = WreckScope::ANY;
    /** In Stack atoms and args, the pick that takes a token off, next to the {@see WreckScope} values */
    public const string REMOVE = 'remove';

    /**
     * What `$actor` may put a Wreckage token on.
     *
     * @return array<int, array{owner: Player, location: Location, positions: int[]}> by Location id
     */
    public static function targets(Player $actor, WreckScope $scope): array
    {
        return self::onBoards($actor, $scope, static function (Location $location): array {
            $active = array_diff($location->getPrintedIcons(), [ICON_VOID]);

            return array_values(array_diff(array_keys($active), $location->getWreckedPositions()));
        });
    }

    /**
     * What `$actor` may take a Wreckage token off, in any State (`[H12]`).
     *
     * @return array<int, array{owner: Player, location: Location, positions: int[]}> by Location id
     */
    public static function removable(Player $actor): array
    {
        return self::onBoards(
            $actor,
            WreckScope::ANY,
            static fn(Location $location): array => $location->getWreckedPositions(),
        );
    }

    /**
     * Whether every one of the Wrecks can be made: a card that costs one can't be used otherwise (WR p.3, p.4).
     *
     * @param WreckScope[] $wrecks
     */
    public static function canWreck(Player $actor, array $wrecks): bool
    {
        if ($wrecks === []) {
            return true;
        }
        $available = static fn(WreckScope $scope): int => array_sum(array_map(
            static fn(array $target): int => count($target['positions']),
            self::targets($actor, $scope),
        ));
        $wanted = static fn(WreckScope $scope): int => count(array_keys($wrecks, $scope, true));

        return $wanted(WreckScope::OWN) <= $available(WreckScope::OWN)
            && $wanted(WreckScope::OPPONENT) <= $available(WreckScope::OPPONENT)
            && count($wrecks) <= $available(WreckScope::ANY);
    }

    public static function canRemove(Player $actor): bool
    {
        return self::removable($actor) !== [];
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

    /**
     * Passed opponents are never targets (RB p.11).
     *
     * @param \Closure(Location): int[] $positions the icons that qualify on a card
     * @return array<int, array{owner: Player, location: Location, positions: int[]}> by Location id
     */
    private static function onBoards(Player $actor, WreckScope $scope, \Closure $positions): array
    {
        $owners = $scope === WreckScope::OPPONENT ? [] : [$actor];
        if ($scope !== WreckScope::OWN) {
            array_push($owners, ...array_values(Players::getAllNonPassed($actor->getId())->toArray()));
        }

        $targets = [];
        foreach ($owners as $owner) {
            /** @var Location $location */
            foreach ($owner->getBoard() as $location) {
                $found = $positions($location);
                if ($found !== []) {
                    $targets[$location->getId()] = ['owner' => $owner, 'location' => $location, 'positions' => $found];
                }
            }
        }

        return $targets;
    }
}
