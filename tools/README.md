# Test harness

Local only: no CI runs it. Nothing under `tools/` is deployed.

```bash
composer install              # once: PHPStan, PHPUnit and ParaTest into vendor/
tools/harness/start-db.sh     # once per boot: MySQL 8.4 running natively, port 3307 (brew install mysql@8.4 once)
composer test                 # every test under tools/tests/ (ParaTest)
composer test-fast            # without the `slow` suite
composer test -- --filter HarnessTest
composer phpstan
```

Run PHPUnit through Composer, or with `XDEBUG_MODE=off`: with Xdebug on, a game is several times
slower. The database runs natively, not in a container: a game makes thousands of queries. The
server (its files in `~/.rc-test-mysql`) is shared with the other BGA projects; each process takes
the first free schema of its prefix (`bga_harness_fs_1`, `_2`, …, held by a MySQL lock while it
lives), so two runs never drop each other's tables. `HARNESS_DB_SCHEMA` changes the prefix.

## The harness (`tools/harness/`)

The tests run the real game code against a fake of the BGA framework and a real MySQL.
`framework.php` mirrors the class and method names of `_ide_helper.php`, but only what the game
calls; anything else fails with "undefined method", the cue to add it. Guesses about BGA's
behaviour are marked `ASSUMPTION` there and in `Harness.php`.

This game runs BGA's legacy state machine: states are arrays in `states.inc.php` whose
`args`/`action` callbacks and `act*` handlers are methods of `Game` (through its `States\*Trait`
traits). `GameState` classes in `States/` work beside them. `Harness::act()` sends an action to a
`#[PossibleAction]` of the current class state, or to `Game`, checked as `checkAction()` does
unless the method has `#[CheckAction(false)]`.

`Harness` creates a table (BGA's own tables, then `dbmodel.sql`, then `setupNewGame()` with every
shown option's default, then state 2), and `act()` sends one player action. Each `act()` is one BGA
request: the game's statics are reset, a new `Game` is built, the work runs in one transaction, and
an exception rolls everything back, notifications included. The first table of a kind (players,
options, seed, preferences) is snapshotted and the next one restored from it
(`HARNESS_SNAPSHOTS=0` builds every table from scratch).

| Call | What it does |
|---|---|
| `read()` | runs game code to inspect the table, always rolled back |
| `loadPage($pId)` | what a browser gets on reload: `getAllDatas()` plus the state args, through JSON |
| `arrange()` | any game code as a committed request |
| `debug($pId, 'debug_x', [...])` | a Studio debug function |
| `queueRand()` | fixes the next `bga_rand()` results; `shuffle()` follows the table's seed |
| `setPreference()` | a user preference, else its default from `gamepreferences.json` |

Running PHPUnit directly (`vendor/bin/phpunit -c tools/tests/phpunit.xml`) prints each request: the action, the states
entered, the notifications sent, and any rollback (`HARNESS_TRACE=0` turns it off). Each test
drops its schema when it ends; `HARNESS_KEEP_DB=1` keeps the last test's table to browse
(127.0.0.1:3307, root/root).

`undoSavepoint()` / `undoRestorePoint()` work as on BGA: the copy is taken when the saving request
ends, into `zz_savepoint_*` tables of the same schema, and covers every table but `gamelog` (the move
number goes on). One savepoint; multiactive states are refused.

## The tests (`tools/tests/`)

- `Harness/HarnessTest`: the fake framework against a made-up legacy game (`FixtureGame/`), one
  test per modelled behaviour.
- `Harness/UndoSavepointTest`: the fake's undo savepoint.
- `Game/UndoTurnTest`: "Reset turn" after a Lookout pick and after a build.
- `Game/SetupSmokeTest`: the real game, 2 players Base, from setup to the first Action turn.
- `Game/SetupTest`: the table setup leaves, Base and New Era, 2–4 players.
- `Game/DriverTest`: the driver's own arrangers and shortcuts.
- `Game/HiddenHandTest`: who is shown whose hand, and that the payload check catches a leak.
- `Game/OfferedChoiceTest`: an action sent an id the player was not offered is refused.
- `Game/GamedatasShapeTest`: the keys and types of `getAllDatas()` and of every state's args against
  `Game/Snapshots/*.json`, so a removed or renamed key fails. A change on purpose:
  `UPDATE_SNAPSHOTS=1 composer test -- --filter GamedatasShape`, then commit the diff with the change.
  A new state with args needs an entry in the test's `STATES`.

A test of the game uses the `Game/PlaysTheGame` trait: `startGame()`, `toActionPhase()`, the
arrangers (`giveGoods`, `toHand`, `toDeal`, `build`, `deckTop`, `setFaction`), `actAs()`,
`buildFromHand()`, `answerUntil()` and the readers.

`Game/Checks/Watch` hangs two checks on the harness, in every test of the game:

- `Checks/Validate`, after every committed request: the table's own rules (card counts and places,
  faction boards, no negative Goods, stored Goods, shields, Ruins, activations, the Stack, passes).
- `Checks/Payloads`, on every notification and page load: nobody is sent a card from the deck or from
  another player's hand, a notification stays under 8 KB and a request under 128 KB.
