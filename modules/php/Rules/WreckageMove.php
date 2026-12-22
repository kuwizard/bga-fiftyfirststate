<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Player;

/** Moving a Wreckage token (Rubble Crew). It is not Wrecking (WR p.2): nothing reacts to it. */
class WreckageMove
{
    /**
     * The moves of one token from any State to an active Type icon of another Location in `$player`'s (`[H8]`).
     * Passed opponents are never targets (RB p.11). Only the ends that have a counterpart are listed.
     *
     * @return array{from: array<int, int[]>, to: array<int, int[]>} icon positions by Location id
     */
    public static function moves(Player $player): array
    {
        $positions = static fn(array $targets): array => array_map(
            static fn(array $target): array => $target['positions'],
            $targets,
        );
        // What may be taken off is what may be moved
        $from = $positions(Wreck::removable($player));
        $to = $positions(Wreck::targets($player, WreckScope::OWN));

        $hasAnother = static fn(array $others): \Closure =>
            static fn(int $id): bool => array_diff(array_keys($others), [$id]) !== [];

        return [
            'from' => array_filter($from, $hasAnother($to), ARRAY_FILTER_USE_KEY),
            'to' => array_filter($to, $hasAnother($from), ARRAY_FILTER_USE_KEY),
        ];
    }

    /** Offers the move on top of the Stack, when the card is one that moves a token and there is one to make. */
    public static function offerMove(Player $player, Location $source, array $atom = []): bool
    {
        if (!$source->movesWreckage() || self::moves($player)['from'] === []) {
            return false;
        }
        Stack::insertOnTop(
            ST_PRODUCTION_MOVE_WRECKAGE,
            ['pId' => $player->getId(), 'source' => $source->getId()] + $atom,
        );

        return true;
    }

    public static function move(
        Player $actor,
        Location $source,
        int $ownerId,
        Location $from,
        int $fromPosition,
        Location $to,
        int $toPosition): void
    {
        $from->unwreck($fromPosition);
        $to->wreck($toPosition);
        Notifications::wreckageMoved($actor, $source, $ownerId, $from, $fromPosition, $to, $toPosition);
    }
}
