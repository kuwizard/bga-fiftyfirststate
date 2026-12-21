<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\GameFramework\States\PossibleAction;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use Bga\Games\Fiftyfirststate\Managers\Snapshots;
use BgaTools\Harness\Db;
use BgaTools\Harness\DbState;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The undo invariant: every action of the scripted games is sent, taken back with `debug_undo` and sent again.
 * In between, the database and every player's page must be what they were before the action.
 */
final class UndoSnapshotTest extends TestCase
{
    use PlaysTheGame {
        actAs as private send;
    }

    /** `actResetTurn` takes its snapshot back itself: the savepoint holds `fs_snapshot` too */
    private const NOT_UNDONE = ['actChangePreference', 'actConfirmTurnEnd', 'actResetTurn'];

    private const MULTIACTIVE = ['chooseFaction', 'discardCardsGameStart'];

    /** Scenario => the actions it takes back. A new action must join one of these. */
    private const SCENARIOS = [
        'setupAndLookout' => [
            'actChooseFactionsPreferences', 'actChangedMind', 'actIDontCare', 'actDiscardCardsGameStart',
            'actChooseCardLookout',
        ],
        'locationsFromHand' => [
            'actPassNextTurn', 'actCancelPassNextTurn', 'actUseLocation', 'actLocationBuild', 'actLocationRaze',
            'actLocationDeal', 'actChooseSource', 'actActionPass',
        ],
        'develop' => ['actDevelop', 'actDevelopChooseFromHand', 'actDevelopChooseDestination'],
        'defence' => ['actEnablePlaceDefenceState', 'actPlaceDefence', 'actUndo'],
        'workers' => ['actSpendWorkers', 'actGainResourceForWorkers', 'actActivateAgain', 'actDoNotActivateAgain'],
        'factionDiscardsLocation' => ['actEnableFactionActions', 'actFactionAct', 'actDiscardLocation'],
        'factionDiscardsConnection' => ['actDiscardConnection'],
        'connections' => ['actTakeConnection', 'actPlayConnection'],
        'deals' => ['actActivateLocation', 'actChooseDeal', 'actActivateAgain'],
        'spendAnyResource' => ['actChooseResourceToSpend'],
        'productionManager' => ['actActivateProduction'],
        'steal' => ['actChoosePlayerAndResourceToSteal', 'actChoosePlayerToSteal', 'actChooseResourceToSteal'],
        'openProduction' => ['actUseOpenProduction', 'actUseOtherPlayerLocation'],
        'openProductionOrRaze' => ['actOptionOpenProduction'],
        'razeOrOpenProduction' => ['actOptionRaze'],
        'storage' => ['actChooseResourceToStore', 'actPassStoringResource'],
        'wreck' => ['actChooseWreckTarget'],
        'moveWreckage' => ['actMoveWreckage', 'actPassMoveWreckage'],
        'gain' => ['actChooseGain'],
        'keep' => ['actKeepCard'],
        'ruinFromHand' => ['actChooseCardToRuin'],
    ];

    /** @var array<string, true> */
    private array $undone = [];

    /** @var list<int> */
    private array $viewers = [];

    public static function scenarios(): iterable
    {
        foreach (array_keys(self::SCENARIOS) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('scenarios')]
    public function testEveryActionIsTakenBackExactly(string $scenario): void
    {
        $this->{$scenario}();

        $this->assertSame([], array_values(array_diff(self::SCENARIOS[$scenario], array_keys($this->undone))));
    }

    public function testEveryActionIsInAScenario(): void
    {
        $this->newTable(2, NEW_ERA);
        $actions = [];
        foreach ((new \ReflectionClass(Game::class))->getMethods() as $method) {
            if (preg_match('/^act[A-Z]/', $method->getName())) {
                $actions[] = $method->getName();
            }
        }
        // State classes (M2): their #[PossibleAction] methods are actions too
        $dir = dirname((new \ReflectionClass(Game::class))->getFileName()) . '/States/';
        foreach (glob($dir . '*.php') as $file) {
            $class = (new \ReflectionClass(Game::class))->getNamespaceName() . '\\States\\' . basename($file, '.php');
            foreach ((new \ReflectionClass($class))->getMethods() as $method) {
                if ($method->class === $class && $method->getAttributes(PossibleAction::class) !== []) {
                    $actions[] = $method->getName();
                }
            }
        }

        $covered = array_merge(...array_values(self::SCENARIOS));
        $this->assertSame([], array_values(array_diff($actions, $covered, self::NOT_UNDONE)));
    }

    public function testRestoreFollowsNewPlayerIds(): void
    {
        $this->actionTurn();
        $this->build(self::A, CARD_SHELTER);
        $this->toHand(self::A, CARD_CLAY_PIT);
        $this->actAs(self::B, 'actPassNextTurn');
        $ids = [self::A => 9001, self::B => 9002];
        $before = $this->renumbered($this->table(), $ids);
        $this->send(self::A, 'actActionPass');

        // What loading a bug report into Studio does to the ids
        $this->h->afterNotifications = null;
        $this->h->afterRequest = null;
        foreach ($ids as $old => $new) {
            Db::query("UPDATE `player` SET `player_id` = {$new} WHERE `player_id` = {$old}");
            Db::query("UPDATE `user_preferences` SET `player_id` = {$new} WHERE `player_id` = {$old}");
            Db::query("UPDATE `global` SET `global_value` = {$new} WHERE `global_id` = 2 AND `global_value` = {$old}");
            foreach (['locations' => 'location_location', 'connections' => 'connection_location'] as $table => $column) {
                Db::query("UPDATE `{$table}` SET `{$column}` = REPLACE(`{$column}`, '_{$old}', '_{$new}')");
            }
            Db::query("UPDATE `global_variables` SET `value` = REPLACE(`value`, '{$old}', '{$new}')");
        }
        $this->h->debug($ids[self::A], 'debug_undo');

        $after = $this->table();
        unset($before['user_preferences'], $after['user_preferences']);
        $this->assertSame([], DbState::diff($before, $after));
    }

    public function testEveryTableAndPlayerColumnIsInTheSnapshot(): void
    {
        $this->newTable(2, NEW_ERA);
        $this->h->arrange(fn() => Snapshots::take(), $this->active());
        $data = json_decode(
            Db::value('SELECT `data` FROM `fs_snapshot` ORDER BY `snapshot_id` DESC LIMIT 1'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
        $schema = file_get_contents(dirname(__DIR__, 3) . '/dbmodel.sql');

        preg_match_all('/CREATE TABLE(?: IF NOT EXISTS)?\s+`?(\w+)`?/i', $schema, $tables);
        // Preferences are written at setup only; a new name here must say why it is not saved
        $saved = array_diff($tables[1], ['fs_snapshot', 'user_preferences']);
        $keys = array_map(fn(string $table) => $table === 'global_variables' ? 'globals' : $table, $saved);
        $this->assertNotEmpty($keys);
        $this->assertSame([], array_values(array_diff($keys, array_keys($data))));

        preg_match_all('/ALTER TABLE\s+`?player`?\s+ADD\s+(?:COLUMN\s+)?`?(\w+)/i', $schema, $columns);
        $this->assertSame(substr_count(strtoupper($schema), 'ALTER TABLE'), count($columns[1]));
        $this->assertSame([], array_values(array_diff($columns[1], array_keys($data['players'][0]))));
    }

    // ── The invariant ────────────────────────────────────────────────────────

    /** @param array<string, mixed> $args */
    private function actAs(int $pId, string $action, array $args = []): array
    {
        if (in_array($action, self::NOT_UNDONE, true)) {
            return $this->send($pId, $action, $args);
        }
        $state = $this->state();
        $table = $this->comparable($state, $this->table());
        $pages = $this->pages($state);

        $this->send($pId, $action, $args);
        $this->h->debug($pId, 'debug_undo');

        $diff = DbState::diff($table, $this->comparable($state, $this->table()));
        $this->assertSame([], $diff, "Undo of {$action} in {$state}");
        $this->assertSame($pages, $this->pages($state), "Pages after the undo of {$action} in {$state}");
        $this->undone[$action] = true;

        return $this->send($pId, $action, $args);
    }

    /** Without what an undo leaves alone: the log, the stats and the harness's move number. */
    private function table(): array
    {
        return DbState::capture(['gamelog', 'stats'], ['global' => ['3'], 'global_variables' => ['savepointSnapshot']]);
    }

    /**
     * Two things an undo does not put back, both in the setup's multiactive states only: the active player,
     * who means nothing there, and the Faction preferences, which the player is about to send again.
     */
    private function comparable(string $state, array $table): array
    {
        if (in_array($state, self::MULTIACTIVE, true)) {
            unset($table['global'][2]);
        }
        if ($state === 'chooseFaction') {
            unset($table['user_preferences']);
        }

        return $table;
    }

    private function pages(string $state): array
    {
        return array_map(function (int $pId) use ($state): array {
            $page = $this->h->loadPage($pId);
            // The preferences the faction dialog starts from
            if ($state === 'chooseFaction') {
                unset($page['args']['_private']);
            }
            // Follows the active player, which {@see comparable()} leaves out
            if (in_array($state, self::MULTIACTIVE, true)) {
                unset($page['args']['mayPlaceDefence']);
            }

            return $page;
        }, $this->viewers);
    }

    /** @param array<int, int> $ids old => new */
    private function renumbered(array $table, array $ids): array
    {
        $json = json_encode($table, JSON_THROW_ON_ERROR);
        foreach ($ids as $old => $new) {
            $json = preg_replace("/(?<![0-9a-f]){$old}(?![0-9a-f])/", (string) $new, $json);
        }

        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** A fresh table on `$activePId`'s Action turn. */
    private function actionTurn(int $players = 2, int $option = BASE_GAME, int $activePId = self::A): void
    {
        $this->newTable($players, $option);
        $this->toActionPhase($activePId);
    }

    /** `$stopAt` as in `startGame()` */
    private function newTable(int $players, int $option, string $stopAt = 'phaseOneLookoutChoose'): void
    {
        $this->viewers = [...$this->playerIds($players), Watch::SPECTATOR];
        $this->startGame($players, $option, stopAt: $stopAt, environment: 'studio');
    }

    /** A's Action turn with B out of the round, so every turn that follows is A's. */
    private function aloneInActionPhase(int $option = BASE_GAME): void
    {
        $this->actionTurn(option: $option, activePId: self::B);
        $this->actAs(self::B, 'actActionPass');
    }

    /** @param array<int, int> $resources resource => amount, arrows and tokens too */
    private function give(int $pId, array $resources): void
    {
        $this->arranged(function () use ($pId, $resources): void {
            foreach ($resources as $resource => $amount) {
                Players::get($pId)->increaseResource($resource, $amount);
            }
        });
    }

    private function payAll(): void
    {
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
    }

    private function confirm(): void
    {
        if ($this->state() === 'confirmTurnEnd') {
            $this->actAs($this->active(), 'actConfirmTurnEnd');
        }
    }

    private function connectionToHand(int $pId, string $type): int
    {
        $id = 0;
        $this->arranged(function () use ($pId, $type, &$id): void {
            $id = Connections::getAll()->filter(fn($connection) => $connection->getType() === $type)->first()->getId();
            Connections::move($id, [LOCATION_HAND, $pId]);
        });

        return $id;
    }

    private function activate(int $id): void
    {
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
    }

    // ── Scenarios ────────────────────────────────────────────────────────────

    private function setupAndLookout(): void
    {
        $this->newTable(3, NEW_ERA, 'chooseFaction');
        $choice = ['factions' => '1;2;3;4', 'sides' => '1;1;1;1'];
        $this->actAs(self::A, 'actChooseFactionsPreferences', $choice);
        $this->actAs(self::A, 'actChangedMind');
        $this->actAs(self::A, 'actChooseFactionsPreferences', $choice);
        // Both multiactive states, the Lookout and Production, up to the first Action turn
        $this->answerUntil('phaseThreeAction');
    }

    private function locationsFromHand(): void
    {
        $this->actionTurn();
        $this->actAs(self::B, 'actPassNextTurn');
        $this->actAs(self::B, 'actCancelPassNextTurn');
        $this->actAs(self::B, 'actPassNextTurn');
        // The uni arrows make each payment ask for its source
        $this->give(self::A, [RESOURCE_ARROW_GREY => 5, RESOURCE_ARROW_RED => 5, RESOURCE_ARROW_BLUE => 5]);
        $this->give(self::A, [RESOURCE_ARROW_UNIVERSAL => 5]);
        $uses = ['actLocationBuild' => CARD_CLAY_PIT, 'actLocationRaze' => CARD_QUARRY, 'actLocationDeal' => CARD_FUEL_TANK];
        foreach ($uses as $action => $card) {
            $this->toHand(self::A, $card);
            $this->useLocationFromHand(self::A, $card, $action);
        }
        $this->give(self::A, [RESOURCE_VP => 25]);
        // The last pass ends the game, which in Studio stays open
        $this->actAs(self::A, 'actActionPass');
        $this->answerUntil('studioGameOver');
    }

    private function develop(): void
    {
        $this->actionTurn();
        $old = $this->build(self::A, CARD_SCRAP_METAL, defended: true);
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->arranged(fn() => Resources::place($old, [RESOURCE_IRON, RESOURCE_IRON]));
        $this->give(self::A, [RESOURCE_BRICK => 1]);

        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $new]);
        $this->actAs(self::A, 'actDevelopChooseDestination', ['id' => $old]);
        $this->payAll();
    }

    private function defence(): void
    {
        $this->actionTurn();
        $card = $this->build(self::A, CARD_SHELTER);
        $this->give(self::A, [RESOURCE_DEFENCE => 1]);

        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        $this->actAs(self::A, 'actUndo');
        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        $this->actAs(self::A, 'actPlaceDefence', ['id' => $card]);
    }

    private function wreck(): void
    {
        $this->actionTurn();
        $card = $this->build(self::A, CARD_GUNSMITH);
        $this->h->debug(self::A, 'debug_wreck', ['own', '2']);

        $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $card, 'position' => 0]);
        $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $card, 'position' => 1]);
    }

    private function moveWreckage(): void
    {
        foreach (['actMoveWreckage', 'actPassMoveWreckage'] as $answer) {
            $this->newTable(2, WRECKAGE);
            $this->build(self::A, CARD_RUBBLE_CREW);
            $from = $this->build(self::A, CARD_GUNSMITH);
            $to = $this->build(self::A, CARD_ARENA);
            $this->putWreckage($from, 0);
            $this->toActionPhase(self::A);
            $this->actAs(self::A, $answer, $answer === 'actMoveWreckage'
                ? ['fromId' => $from, 'fromPosition' => 0, 'toId' => $to, 'toPosition' => 0]
                : []);
            $this->h->dropTable();
        }
    }

    private function keep(): void
    {
        $this->newTable(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_DEAD_ZONE_SCOUT);
        $this->give(self::A, [RESOURCE_WORKER => 2]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->payAll();
        $this->actAs(self::A, 'actKeepCard', ['id' => $this->cardsIn([LOCATION_KEEP, self::A])[0]]);
    }

    private function ruinFromHand(): void
    {
        $this->newTable(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, CARD_ROBERT_THE_FIXER);
        $this->give(self::A, [RESOURCE_GUN => 1]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        $this->payAll();
        $this->actAs(self::A, 'actChooseCardToRuin', ['id' => $this->hand(self::A)[0]]);
    }

    private function gain(): void
    {
        foreach (['arrowGrey', 'card'] as $resource) {
            $this->newTable(2, WRECKAGE);
            $this->toActionPhase(self::A);
            $this->build(self::A, CARD_PROSPERITY_PLANNER);
            $card = $this->toHand(self::A, CARD_CHURCH);
            $this->give(self::A, [RESOURCE_ARROW_GREY => 3]);
            $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
            $this->actAs(self::A, 'actLocationBuild');
            $this->payAll();
            $this->actAs(self::A, 'actChooseGain', ['resourceName' => $resource]);
            $this->h->dropTable();
        }
    }

    private function workers(): void
    {
        $this->aloneInActionPhase();
        $this->give(self::A, [RESOURCE_WORKER => 8]);
        foreach (['actActivateAgain', 'actDoNotActivateAgain'] as $answer) {
            $this->buyWithWorkers('fuel');
            $this->assertSame('activateSpendWorkersAgain', $this->state());
            $this->actAs(self::A, $answer);
            if ($answer === 'actActivateAgain') {
                $this->assertSame('spendWorkers', $this->state());
                $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'iron']);
                $this->payAll();
                // Four Workers were still there, so it asks once more
                $this->assertSame('activateSpendWorkersAgain', $this->state());
                $this->actAs(self::A, 'actDoNotActivateAgain');
            }
            $this->confirm();
        }
    }

    private function buyWithWorkers(string $resourceName): void
    {
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => $resourceName]);
        $this->payAll();
    }

    private function appalachianDiscard(): void
    {
        $this->actionTurn();
        $this->setFaction(self::A, FACTION_APPALACHIAN);
        $this->give(self::A, [RESOURCE_BRICK => 1]);
    }

    private function factionDiscardsLocation(): void
    {
        $this->appalachianDiscard();
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::A, 'actFactionAct', ['id' => 0]);
        $this->actAs(self::A, 'actDiscardLocation', ['id' => $this->hand(self::A)[0]]);
        $this->payAll();
    }

    private function factionDiscardsConnection(): void
    {
        $this->appalachianDiscard();
        $connection = $this->connectionToHand(self::A, CONNECTION_JUNK_TRAIN);
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::A, 'actFactionAct', ['id' => 0]);
        $this->actAs(self::A, 'actDiscardConnection', ['id' => $connection]);
        $this->payAll();
    }

    private function connections(): void
    {
        $this->aloneInActionPhase(NEW_ERA);
        $this->give(self::A, [RESOURCE_WORKER => 2]);
        $id = $this->h->loadPage(self::A)['args']['connectionsToTake'][0];
        $this->actAs(self::A, 'actTakeConnection', ['id' => $id]);
        $this->payAll();
        $this->confirm();
        $this->give(self::A, array_fill_keys(
            [RESOURCE_FUEL, RESOURCE_GUN, RESOURCE_IRON, RESOURCE_BRICK, RESOURCE_WORKER, RESOURCE_AMMO],
            3,
        ));
        $playable = $this->h->loadPage(self::A)['args']['_private']['connectionsToPlay'];
        $this->actAs(self::A, 'actPlayConnection', ['id' => array_values($playable)[0]]);
        $this->payAll();
    }

    private function deals(): void
    {
        $this->actionTurn();
        $id = $this->build(self::A, CARD_HIDEOUT);
        $this->toDeal(self::A, CARD_FUEL_TANK);
        $this->toDeal(self::A, CARD_QUARRY);

        $this->activate($id);
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => 'fuel']);
        $this->actAs(self::A, 'actActivateAgain');
        $this->actAs(self::A, 'actChooseDeal', ['resourceName' => 'brick']);
    }

    private function spendAnyResource(): void
    {
        $this->actionTurn();
        $outpost = $this->build(self::A, CARD_MERC_OUTPOST);
        $this->give(self::A, [RESOURCE_FUEL => 1, RESOURCE_IRON => 1]);

        $this->activate($outpost);
        $this->actAs(self::A, 'actChooseResourceToSpend', ['resourceName' => 'iron']);
        $this->payAll();
    }

    private function productionManager(): void
    {
        $this->actionTurn(option: NEW_ERA);
        $manager = $this->build(self::A, CARD_PRODUCTION_MANAGER);
        $school = $this->build(self::A, CARD_SCHOOL);
        $this->give(self::A, [RESOURCE_WORKER => 2]);

        $this->activate($manager);
        $this->actAs(self::A, 'actActivateProduction', ['id' => $school]);
        $this->payAll();
    }

    private function steal(): void
    {
        $this->actionTurn(3);
        $caravan = $this->build(self::A, CARD_THIEVES_CARAVAN);
        $this->give(self::A, [RESOURCE_WORKER => 4]);
        foreach ([self::B, self::C] as $victim) {
            $this->give($victim, [RESOURCE_FUEL => 1, RESOURCE_GUN => 1]);
        }

        $this->activate($caravan);
        $this->actAs(self::A, 'actChoosePlayerAndResourceToSteal', ['resource' => 'fuel', 'pId' => self::B]);
        $this->payAll();
        $this->actAs(self::A, 'actActivateAgain');
        $this->actAs(self::A, 'actChoosePlayerToSteal', ['pId' => self::C]);
        $this->actAs(self::A, 'actChooseResourceToSteal', ['resourceName' => 'gun']);
        $this->payAll();
    }

    /** A with a Worker, B with an open Production. */
    private function openProductionTable(): int
    {
        $this->actionTurn();
        $card = $this->build(self::B, CARD_FUEL_TANK);
        $this->give(self::A, [RESOURCE_WORKER => 2]);

        return $card;
    }

    private function openProduction(): void
    {
        $this->openProductionTable();
        $this->actAs(self::A, 'actUseOpenProduction', ['resourceName' => 'fuel', 'pId' => self::B]);
        $this->payAll();

        $card = $this->openProductionTable();
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $card]);
    }

    private function openProductionOrRazeChoice(string $action): void
    {
        $card = $this->openProductionTable();
        $this->give(self::A, [RESOURCE_ARROW_RED => 5]);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $card]);
        $this->assertSame('openProductionOrRaze', $this->state());
        $this->actAs(self::A, $action);
        $this->payAll();
    }

    private function openProductionOrRaze(): void
    {
        $this->openProductionOrRazeChoice('actOptionOpenProduction');
    }

    private function razeOrOpenProduction(): void
    {
        $this->openProductionOrRazeChoice('actOptionRaze');
    }

    private function storage(): void
    {
        foreach (['actChooseResourceToStore', 'actPassStoringResource'] as $action) {
            $this->actionTurn();
            $this->build(self::A, CARD_UNDERGROUND_WAREHOUSE);
            $this->give(self::A, [RESOURCE_FUEL => 2]);
            $this->actAs(self::A, 'actActionPass');
            $this->assertSame('chooseResourceToStore', $this->state());
            $this->actAs(self::A, $action, $action === 'actChooseResourceToStore' ? ['resourceName' => 'fuel'] : []);
        }
    }
}
