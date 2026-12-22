# Test harness

Local only: no CI runs it. Nothing under `tools/` is deployed.

```bash
composer install              # once: PHPStan, PHPUnit and ParaTest into vendor/
tools/harness/start-db.sh     # once per boot: MySQL 8.4 running natively, port 3307 (brew install mysql@8.4 once)
composer test                 # every test under tools/tests/ (ParaTest)
composer test-fast            # without the `slow` suite
composer test -- --filter HarnessTest
composer bot                  # whole random games, see "The bot"
composer bot-remote           # the computer the bot can play on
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

This game's states are `GameState` classes in `modules/php/States/`. `Harness::act()` sends an
action to a `#[PossibleAction]` of the current state, or to `Game`, checked as `checkAction()` does
unless the method has `#[CheckAction(false)]`. `Harness::zombie()` runs the current state's
`zombie()`. The harness also still runs BGA's legacy arrays in `states.inc.php`, unused here.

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
| `setPreference()` | a user preference, else its default from `gamepreferences.jsonc` |

Running PHPUnit directly (`vendor/bin/phpunit -c tools/tests/phpunit.xml`) prints each request: the action, the states
entered, the notifications sent, and any rollback (`HARNESS_TRACE=0` turns it off). Each test
drops its schema when it ends; `HARNESS_KEEP_DB=1` keeps the last test's table to browse
(127.0.0.1:3307, root/root).

`undoSavepoint()` / `undoRestorePoint()` work as on BGA: the copy is taken when the saving request
ends, into `zz_savepoint_*` tables of the same schema, and covers every table but `gamelog` (the move
number goes on). One savepoint; multiactive states are refused.

## The bot (random-play, `composer bot`)

Whole games of random client-legal moves (`Game/RandomPlayTest.php`, moves in
`Game/RandomPlayer.php`): Base Set, New Era and Wreckage at 2–4 players, and
one solo game, so one seed is 10 games. The seed draws the solo game's variant and its opponent, a
faction or "No faction" (`BotRuns::soloGame()`); "Random faction" is not played.
Wreckage is played before `gameoptions.jsonc` offers it (`BotRuns::UNRELEASED`). It is not part of
`composer test`.

```bash
tools/harness/start-db.sh                    # once per boot
composer bot                                 # seed 1
BOT_SEEDS=1-20 composer bot                  # also `7`, `3,9`, `1-3,7`
BOT_SEEDS=new:20 composer bot                # the 20 lowest seeds not in the log
composer bot -- --filter 'New Era, 3p,'      # one variant; extra arguments go to ParaTest
composer bot -- --filter 'Wreckage,'         # Wreckage only
composer bot -- --filter ', 1p'              # solo only, one game a seed
composer bot-report                          # every game in the log, by code
BOT_SEEDS=1-5 composer bot-coverage          # the same run, with code coverage
tools/replay-failures.sh <pattern> [code]    # replays the failures whose file matches (--print only lists)
```

In PhpStorm, the run configuration "Bot (local)" is `tools/bot.php` with `BOT_SEEDS=new:10`;
"Bot (remote)" (detached, 150 new seeds), "Bot sync (remote)" and "Bot stop (remote)" drive the
other computer. They live in `.idea/`, so they are not in git.

**Moves** are what the client offers: `RandomPlayer` ports `src/ts/States/*.ts` onto the same
state args and gamedatas a browser gets. So a move the server refuses is a game finding, and a move
the client would never offer is a bot bug. Now and then it takes Undo / Reset turn, or clicks as a
player who is not to move. In one game of four a player quits, early or in mid-game, and
the state's `zombie()` plays for them, with no player logged in, as on BGA. A new action needs a move source in `RandomPlayer`, listed in `PLAYED`,
or a `NOT_PLAYED` entry with its reason (`Game/BotCompletenessTest`, in `composer test`, fails
otherwise).

**Checks** after every move: no exception, `Validate` and `Payloads` hold, something was sent or the
state changed, somebody is to move, the table does not rest in a `game` state, and the game ends
within its move bound. The game progression stays within 0 to 100 and ends at 100. The page load of the player about to move must write nothing.

**The log** is `tools/bot-runs/` (gitignored): `runs.jsonl`, a line per game, and `failures/`, a
file per failed game with its `Replay:` command, every move and the last requests' trace. A game
ends `won`, `stuck` (move bound) or `failed`. A seed replays the same game only on the same code,
so each game is filed under the commit, plus a hash of the uncommitted changes to tracked files.
After a fix the bot may take another path, so a passing replay is no proof of the fix: that is the
regression test's job.

A run uses the schema prefix `bga_harness_fs_bot`, so it can go beside `composer test`.
`BOT_FULL_DIFF=1` compares rows rather than checksums around page loads, to name what one wrote.

### Coverage

`composer bot-coverage` plays the run with code coverage on `modules/php` (pcov, else Xdebug) into
`tools/bot-runs/coverage/<run>/`: `html/index.html`, and `never-run.txt`, which lists

- the cards never built, never dealt and never activated in any game of the run. Most card
  classes are a constructor alone, so line coverage cannot tell this; every game logs it
  (`cards` in `runs.jsonl`). "Activated" covers Action cards and open Production;
- the methods that ran no line, by file: a state's trait is named after its state.

A report is only about the code named on its first line.

### The bot on another computer

`composer bot-remote set user@host` remembers a computer reachable over SSH (by its host key: when
its address changes, the local network is scanned for it). Then `BOT_FORCE_REMOTE=1 composer bot`
(or `bot-coverage`) plays there: the working tree goes there as a commit, into
`~/bga-fiftyfirststate`, and the games, failure files and coverage reports come back into `tools/bot-runs/` as if played here.

```bash
composer bot-remote set user@host                                  # once
BOT_DETACH=1 BOT_FORCE_REMOTE=1 BOT_SEEDS=1-150 composer bot       # leave it playing there
composer bot-remote sync                                           # bring back what it has played; safe to repeat
composer bot-remote stop                                           # stop it, keeping its coverage
```

Without `BOT_DETACH=1` the run is followed here, and Ctrl-C stops it there. Stopping it either way
leaves a file (`tools/bot-runs/stop`) that ends the games at their next move and skips the rest,
so the run still writes its coverage report; `stop` then brings everything back. Starting a run
there kills this project's previous one, whose coverage is lost. The other computer needs git, PHP, Composer and a MySQL 8.4
server; `tools/harness/start-db.sh` there uses one already up, whoever started it. An Ubuntu
computer is set up by one script, safe to run again:
`ssh user@host 'bash -s' < tools/harness/setup-bot-linux.sh`. Bots of other projects on the same
computer are left alone: each has its own clone, log and schema prefix.

## The tests (`tools/tests/`)

- `Harness/HarnessTest`: the fake framework against a made-up legacy game (`FixtureGame/`), one
  test per modelled behaviour.
- `Harness/UndoSavepointTest`: the fake's undo savepoint.
- `Game/UndoTurnTest`: "Reset turn" after a Lookout pick and after a build.
- `Game/SetupSmokeTest`: the real game, 2 players Base, from setup to the first Action turn.
- `Game/SetupTest`: the table setup leaves, Base and New Era, 2–4 players.
- `Game/SoloSetupTest`: a 1-player table and the Virtual Player's start, and that 2–4 players have none.
- `Game/SoloLookoutTest`: the solo Lookout step by step, and with too few cards left.
- `Game/SoloTurnTest`: the solo Action phase: who plays when, the Connections the Virtual Player claims, and passes.
- `Game/SoloAttackTest`: the Virtual Player's attacks: a Raze, a miss, a Shield, how many, and when they stop.
- `Game/SoloInteractionTest`: the player Razes the Virtual Player's Locations and uses its Open Production, until it passes.
- `Game/SoloVariantsTest`: the Merchants' attacks on Deals and the Appalachians' Rebuilds.
- `Game/DebugWreckageGameTest`: `debug_wreckageGame`, the Studio way to a Wreckage table.
- `Game/SoloWreckageTest`: what Wrecked and missing Types change for the Virtual Player's attacks and Rebuilds, and the log.
- `Game/SoloEndTest`: what ends a solo game, the final scores, a win, a loss and the achievement titles.
- `Game/Solo/*`: the card tests of the same names again on a solo table, against the Virtual Player
  (`Solo/AgainstTheVirtualPlayer`). A test about what the other player owns or does is overridden there.
- `Game/VirtualAttackTest`: which Location an attack hits, tie-break by tie-break, on made-up cards.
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

## Type check (`tools/typecheck.mjs`)

`composer typecheck`, also the last step of `composer test`: type-checks `src/ts/` and, against
`src/ts/types.d.ts`, every `getAllDatas()` and state args payload `GamedatasShapeTest` builds, so a
PHP payload change the client's types do not know fails here. Needs the test database, Node and the
root `npm install`. Notification args are not checked.

## The BGA client in a browser (`tools/bga-client/`)

BGA's own client code, run against the harness by a small local server: the game page is
the frame BGA serves a Studio table, its BGA files from a local capture, the game's from
this repository, and every action and notification goes through the
harness. Nothing is fetched from BGA while it runs.

```bash
tools/harness/start-db.sh            # once per boot
cd tools/bga-client
npm install                          # once (Playwright, uses the installed Chrome)
npm run capture                      # once per BGA release, see below
npm run serve                        # then http://127.0.0.1:8096/
```

**Capture.** `npm run capture` opens Chrome with a profile of its own (`.profile/`): sign in
to Studio there (only the first time), open a 51st State table, let it load fully, then press
Enter in the terminal. The files land in `cache/<release>/` (gitignored: BGA's code, never
committed). A capture taken while the client was still a dojo one is refused: take a new one.

**Play.** The start page makes a table (1–4 players, New Era or Base, a solo opponent for 1) and opens it as the
first player. The bar under the game opens another player's tab, runs a `debug_*` function
or takes the last action back. A check failure (`Validate`, `Payloads`) is printed in the
server's output and kept in `cache/failures.json`.


**Tests.** `npm test` runs the quick specs in `tests/`; `npm run test:slow` runs those tagged
`@slow`, the random whole games and the reload checks, which take many minutes. Run both
before a release or a client rewrite. Both use headless Chrome against a server of its own
(port 8097, its own database schema and `cache/test/`), so the table you play on is left
alone. A test fails on a console error or uncaught exception, BGA's own script error report,
a server error that is not a player's mistake, a request off localhost, or a `Validate` /
`Payloads` failure. `BGA_CLIENT_SLOW=1 npm test -- --headed` shows a run at a player's speed.
A failed test leaves its screenshot and trace in `test-results/`.
