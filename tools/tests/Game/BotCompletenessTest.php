<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use BgaTools\Harness\Harness;
use PHPUnit\Framework\TestCase;

/** Every player action is one the bot sends, or says why not. */
final class BotCompletenessTest extends TestCase
{
    public function testEveryActionHasAMoveSourceOrAReason(): void
    {
        $root = dirname(__DIR__, 3);
        // Registers the game's autoloader
        new Harness($root, 'Bga\\Games\\Fiftyfirststate');
        $machinestates = [];
        require "{$root}/states.inc.php";

        // The states' actions, and every act* of Game: the out-of-turn ones are in no state
        $actions = array_merge(...array_values(array_map(fn(array $state) => $state['possibleactions'] ?? [], $machinestates)));
        foreach ((new \ReflectionClass(Game::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (preg_match('/^act[A-Z]/', $method->getName()) === 1) {
                $actions[] = $method->getName();
            }
        }
        $actions = array_values(array_unique($actions));

        $listed = [...RandomPlayer::PLAYED, ...array_keys(RandomPlayer::NOT_PLAYED)];
        sort($actions);
        sort($listed);
        $this->assertSame($actions, $listed, 'RandomPlayer::PLAYED and NOT_PLAYED against the game\'s actions');
    }
}
