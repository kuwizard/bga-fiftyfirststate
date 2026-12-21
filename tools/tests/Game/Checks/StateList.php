<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use Bga\GameFramework\States\GameState;
use Bga\GameFramework\States\PossibleAction;

/**
 * Every state of the game, by id, whether it is still an array in `states.inc.php` or already a class
 * in `States/` (M2; no array is left after its commit 5). Class states come in the arrays' shape: `args` is `getArgs`, `possibleactions` the
 * `#[PossibleAction]` methods. The game's classes must be loaded (a Harness exists).
 */
final class StateList
{
    private const ROOT = __DIR__ . '/../../../..';

    /** @return array<int, array{name: string, type: string, args?: string, possibleactions?: list<string>}> */
    public static function all(): array
    {
        $machinestates = [];
        if (is_file(self::ROOT . '/states.inc.php')) {
            require self::ROOT . '/states.inc.php';
        }

        foreach (glob(self::ROOT . '/modules/php/States/*.php') as $file) {
            $class = 'Bga\\Games\\Fiftyfirststate\\States\\' . basename($file, '.php');
            if (!class_exists($class) || !is_subclass_of($class, GameState::class)) {
                continue;
            }
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract()) {
                continue;
            }
            $object = new $class(\Bga\Games\Fiftyfirststate\Game::get());
            $actions = [];
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getAttributes(PossibleAction::class) !== []) {
                    $actions[] = $method->getName();
                }
            }
            $machinestates[$object->id] = [
                'name' => $object->name ?? $reflection->getShortName(),
                'type' => $object->type->value,
                // A game state's only args are `_no_notify`, as `argNoNotify` was
                'args' => $reflection->hasMethod('getArgs') && $object->type->value !== 'game' ? 'getArgs' : 'argNoNotify',
                'possibleactions' => $actions,
            ];
        }
        ksort($machinestates);

        return $machinestates;
    }
}
