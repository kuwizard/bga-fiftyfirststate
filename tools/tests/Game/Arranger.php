<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use BgaTools\Harness\Harness;

/**
 * {@see PlaysTheGame}'s arrangers on a table that is already made, for the browser tests
 * (tools/bga-client/server.php, `/harness/arrange`).
 */
final class Arranger
{
    use PlaysTheGame;

    private const CALLS = ['answerUntil', 'toActionPhase', 'setFaction', 'giveGoods', 'toHand', 'toDeal', 'build', 'deckTop', 'toWreckPick', 'putWreckage', 'virtualPlayerAttacks', 'soloScores'];

    public function __construct(Harness $h)
    {
        $this->h = $h;
    }

    /** @param list<mixed> $args the arranger's own, in order */
    public function call(string $name, array $args): mixed
    {
        if (!in_array($name, self::CALLS, true)) {
            throw new \InvalidArgumentException("No arranger {$name}");
        }

        return $this->{$name}(...$args);
    }
}
