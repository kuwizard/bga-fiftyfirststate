<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Game;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** The Studio undo steps back one player action at a time: every action takes a snapshot, and only one. */
final class SnapshotCoverageTest extends TestCase
{
    use PlaysTheGame;

    /** `actConfirmTurnEnd`: not a step worth returning to, undo goes to before the action it confirms */
    private const NO_SNAPSHOT = ['actChangePreference', 'actConfirmTurnEnd'];

    /** @return array<string, \ReflectionMethod> */
    private function actions(): array
    {
        // Loads the game's classes
        $this->startGame(2);
        $actions = [];
        foreach ((new \ReflectionClass(Game::class))->getMethods() as $method) {
            if (preg_match('/^act[A-Z]/', $method->getName())) {
                $actions[$method->getName()] = $method;
            }
        }
        // State classes (M2): their #[PossibleAction] methods are actions too
        $dir = dirname((new \ReflectionClass(Game::class))->getFileName()) . '/States/';
        foreach (glob($dir . '*.php') as $file) {
            $class = (new \ReflectionClass(Game::class))->getNamespaceName() . '\\States\\' . basename($file, '.php');
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if ($method->class === $class && $method->getAttributes(PossibleAction::class) !== []) {
                    $actions[basename($file, '.php') . '::' . $method->getName()] = $method;
                }
            }
        }

        return $actions;
    }

    private static function source(\ReflectionMethod $method): string
    {
        $lines = file($method->getFileName());
        $from = $method->getStartLine() - 1;

        return implode('', array_slice($lines, $from, $method->getEndLine() - $from));
    }

    public function testEveryActionTakesASnapshotFirst(): void
    {
        // A class state's action is keyed `Class::method`
        $actions = array_filter(
            $this->actions(),
            static fn(string $key): bool => !in_array(substr(strrchr('::' . $key, ':'), 1), self::NO_SNAPSHOT, true),
            ARRAY_FILTER_USE_KEY,
        );
        $this->assertNotEmpty($actions);

        $missing = [];
        foreach ($actions as $name => $method) {
            // A class state's undo, reset or spend-workers only hands over to the Game method, which takes the snapshot
            if (!preg_match('/^[^{]*\{\s*(Snapshots::take\(\)|\$this->game->act\w+\(\));/', self::source($method))) {
                $missing[] = $name;
            }
        }

        $this->assertSame([], $missing);
    }

    /** A state or an action calling an action would take a snapshot no click stands for. Zombie turns are clicks. */
    public function testOnlyZombieCallsAnAction(): void
    {
        $this->startGame(2);
        $game = new \ReflectionClass(Game::class);
        $dir = dirname($game->getFileName());
        $methods = array_filter(
            $game->getMethods(),
            static fn(\ReflectionMethod $method): bool => str_starts_with((string) $method->getFileName(), $dir),
        );
        foreach (glob($dir . '/States/*.php') as $file) {
            $class = $game->getNamespaceName() . '\\States\\' . basename($file, '.php');
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if ($method->class === $class && $method->getName() !== 'zombie') {
                    $methods[] = $method;
                }
            }
        }

        $callers = [];
        foreach ($methods as $method) {
            $source = self::source($method);
            // An action may hand over to the Game method of the same kind, which takes the snapshot itself
            if ($method->getAttributes(PossibleAction::class) !== []) {
                $source = preg_replace('/\$this->game->act\w+\(\)/', '', $source);
            }
            if (preg_match('/(->|::)act[A-Z]\w*\(/', $source)) {
                $callers[] = $method->class . '::' . $method->getName();
            }
        }

        $this->assertSame([], $callers);
    }

    public function testEachActionLeavesOneSnapshot(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);
        $before = (int) Db::value('SELECT COUNT(*) FROM `fs_snapshot`');

        $this->actAs(self::B, 'actPassNextTurn');
        $this->actAs(self::A, 'actActionPass');

        // B's auto-pass, on A's request, adds none
        $this->assertSame($before + 2, (int) Db::value('SELECT COUNT(*) FROM `fs_snapshot`'));
    }
}
