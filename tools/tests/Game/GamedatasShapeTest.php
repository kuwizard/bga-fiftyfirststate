<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use BgaTools\Tests\Game\Checks\Watch;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The shape of what the client reads, `getAllDatas()` and every state's args, against committed
 * snapshots: each key and the types its values take, never the values. A renamed, dropped or retyped
 * key shows up as a diff; a moved card or a changed count does not.
 *
 * In a shape, a list or a map keyed by ids (every key holds a number) is one `*` row merged from all
 * of its rows; a key only some rows have ends in `?`; `|` lists the scalar types a value also takes
 * beside an object, and `[]` is an array that was always empty.
 *
 * `UPDATE_SNAPSHOTS=1` writes the snapshots afresh: review the diff before staging it.
 * `PAYLOADS_DIR=<dir>` also writes each payload there, for tools/typecheck.mjs.
 */
final class GamedatasShapeTest extends TestCase
{
    use PlaysTheGame;

    /** Each state that sends args, and the method that brings a table there. */
    private const STATES = [
        'chooseFaction' => 'atChooseFaction',
        'discardCardsGameStart' => 'atDiscardCardsGameStart',
        'phaseOneLookoutChoose' => 'atLookout',
        'phaseThreeAction' => 'atActionTurn',
        'factionActions' => 'atFactionActions',
        'locationActions' => 'atLocationActions',
        'chooseResourceSource' => 'atChooseResourceSource',
        'chooseResourceToStore' => 'atChooseResourceToStore',
        'developChooseFromHand' => 'atDevelopChooseFromHand',
        'developChooseDestination' => 'atDevelopChooseDestination',
        'openProductionOrRaze' => 'atOpenProductionOrRaze',
        'choosePlayerToSteal' => 'atChoosePlayerToSteal',
        'chooseResourceToSteal' => 'atChooseResourceToSteal',
        'chooseResourceToSpend' => 'atChooseResourceToSpend',
        'chooseDealToLose' => 'atChooseDealToLose',
        'activateSecondTime' => 'atActivateSecondTime',
        'activateSpendWorkersAgain' => 'atActivateSpendWorkersAgain',
        'activateProduction' => 'atActivateProduction',
        'placeDefence' => 'atPlaceDefence',
        'chooseWreckTarget' => 'atChooseWreckTarget',
        'productionMoveWreckage' => 'atProductionMoveWreckage',
        'chooseGain' => 'atChooseGain',
        'keepOneCard' => 'atKeepOneCard',
        'chooseCardToRuin' => 'atChooseCardToRuin',
        'confirmTurnEnd' => 'atConfirmTurnEnd',
    ];

    public function testEveryStateWithArgsHasASnapshot(): void
    {
        $this->startGame(2);
        $machinestates = Checks\StateList::all();

        $withArgs = array_filter($machinestates, fn(array $s) => ($s['args'] ?? 'argNoNotify') !== 'argNoNotify');

        $this->assertEqualsCanonicalizing(array_column($withArgs, 'name'), array_keys(self::STATES));
    }

    public function testThePageKeepsItsShape(): void
    {
        $shapes = [];
        foreach ([BASE_GAME, NEW_ERA] as $option) {
            foreach ([2, 3, 4] as $players) {
                $this->startGame($players, $option);
                array_push($shapes, ...$this->everyonesPage($players));
                $this->h->dropTable();
            }
        }
        // A fresh table has nothing on it: most of a card's keys only show on a played one
        $this->fillTheTable();
        array_push($shapes, ...$this->everyonesPage(2));
        $this->h->dropTable();
        $this->startSolo();
        $this->build(VIRTUAL_PLAYER_ID, CARD_QUARRY);
        $this->arranged(fn() => Locations::move($this->findCard(CARD_CHURCH), LOCATION_VP_ATTACK));
        array_push($shapes, ...$this->everyonesPage(1));
        $this->h->dropTable();
        $this->startSolo(SOLO_MERCHANTS);
        array_push($shapes, ...$this->everyonesPage(1));
        $this->h->arrange(fn() => Globals::setSoloFinished(true));
        array_push($shapes, ...$this->everyonesPage(1));

        $this->assertMatchesSnapshot('gamedatas', self::merge($shapes));
    }

    public static function states(): iterable
    {
        foreach (self::STATES as $state => $method) {
            yield $state => [$state, $method];
        }
    }

    #[DataProvider('states')]
    public function testTheStateArgsKeepTheirShape(string $state, string $method): void
    {
        $shapes = [];
        // A method with several ways in yields once at each
        foreach ($this->$method() as $pId) {
            $this->assertSame($state, $this->state());
            $args = $this->h->loadPage($pId)['args'];
            self::dump("args-{$state}", $args);
            $shapes[] = self::shape($args);
            $this->h->dropTable();
        }

        $this->assertMatchesSnapshot("args-{$state}", self::merge($shapes));
    }

    // ── Tables ───────────────────────────────────────────────────────────────

    /** @return list<string|array> */
    private function everyonesPage(int $players): array
    {
        return array_map(
            function (int $viewer): string|array {
                $gamedatas = $this->h->loadPage($viewer)['gamedatas'];
                self::dump('gamedatas', $gamedatas);

                return self::shape($gamedatas);
            },
            [...$this->playerIds($players), Watch::SPECTATOR],
        );
    }

    private static function dump(string $name, array $payload): void
    {
        $dir = getenv('PAYLOADS_DIR');
        if ($dir !== false) {
            $number = count(glob("{$dir}/{$name}.*.json"));
            file_put_contents("{$dir}/{$name}.{$number}.json", json_encode($payload, JSON_PRETTY_PRINT));
        }
    }

    private function actionTurn(int $players = 2, int $seed = 1): void
    {
        $this->startGame($players, seed: $seed);
        $this->toActionPhase(self::A);
    }

    /** Both boards with Ruins, shields, stored Goods, activations, deals and Connections. */
    private function fillTheTable(): void
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['iron' => 4]);
        $shelter = $this->build(self::A, CARD_SHELTER, defended: true);
        $storage = $this->build(self::A, CARD_SCRAP_METAL);
        $this->build(self::A, CARD_RUINED_LIBRARY);
        $this->build(self::A, CARD_CHURCH, ruined: true);
        $this->build(self::B, CARD_QUARRY);
        $this->toDeal(self::A, CARD_CHURCH);
        $this->toDeal(self::B, CARD_QUARRY);
        $this->arranged(function () use ($storage): void {
            Resources::add($storage, RESOURCE_IRON);
            foreach ([self::A, self::B] as $i => $pId) {
                Connections::move(Connections::getTopOf(
                    [LOCATION_CONNECTIONS_BLUE_DECK, LOCATION_CONNECTIONS_RED_DECK][$i]
                )->getId(), [LOCATION_HAND, $pId]);
            }
        });
        $this->actAs(self::A, 'actActivateLocation', ['id' => $shelter]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->actAs(self::A, 'actDoNotActivateAgain');
        $this->actAs(self::A, 'actConfirmTurnEnd');
        // B's turn: a used Faction action (every faction's second one costs a gun)
        $this->giveGoods(self::B, ['gun' => 1]);
        $this->actAs(self::B, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::B, 'actFactionAct', ['id' => 1]);
    }

    // ── One method per state: yields whose args to read ──────────────────────

    private function atProductionMoveWreckage(): iterable
    {
        $this->startGame(2, WRECKAGE);
        $this->build(self::A, CARD_RUBBLE_CREW);
        $this->putWreckage($this->build(self::A, CARD_GUNSMITH), 0);
        $this->toActionPhase(self::A);
        yield self::A;
    }

    private function atKeepOneCard(): iterable
    {
        yield $this->activated(CARD_DEAD_ZONE_SCOUT, ['worker' => 2]);
    }

    private function atChooseCardToRuin(): iterable
    {
        yield $this->activated(CARD_ROBERT_THE_FIXER, ['gun' => 1]);
    }

    /** @param array<string, int> $goods */
    private function activated(string $card, array $goods): int
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $id = $this->build(self::A, $card);
        $this->giveGoods(self::A, $goods);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        return self::A;
    }

    private function atChooseGain(): iterable
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_PROSPERITY_PLANNER);
        $card = $this->toHand(self::A, CARD_CHURCH);
        $this->giveGoods(self::A, ['arrowGrey' => 3]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->actAs(self::A, 'actLocationBuild');
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        yield self::A;
    }

    private function atChooseFaction(): iterable
    {
        $this->startGame(2, stopAt: 'chooseFaction');
        yield self::A;
    }

    private function atDiscardCardsGameStart(): iterable
    {
        $this->startGame(2, stopAt: 'discardCardsGameStart');
        yield self::A;
    }

    private function atLookout(): iterable
    {
        $this->startGame(2);
        yield $this->active();
    }

    private function atActionTurn(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['arrowRed' => 9, 'iron' => 2, 'brick' => 1, 'defence' => 1]);
        $this->build(self::A, CARD_SHELTER);
        $this->build(self::B, CARD_QUARRY);
        $this->toHand(self::A, CARD_CLAY_PIT);
        $this->arranged(function (): void {
            Connections::move(Connections::getTopOf(LOCATION_CONNECTIONS_BLUE_DECK)->getId(), [LOCATION_HAND, self::A]);
        });
        // Fills `willPlayNextTurn`
        $this->actAs(self::B, 'actPassNextTurn');
        yield self::A;
    }

    private function atFactionActions(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['iron' => 2, 'gun' => 1, 'fuel' => 2, 'brick' => 1]);
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => true]);
        yield self::A;
    }

    private function atLocationActions(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['arrowUni' => 3]);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        yield self::A;
    }

    private function atChooseResourceSource(): iterable
    {
        // Arrows: the grey one and the universal one
        $this->actionTurn();
        $this->giveGoods(self::A, ['arrowUni' => 2]);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->actAs(self::A, 'actLocationBuild');
        yield self::A;

        // Goods: the player's own and those stored on a Location
        $this->actionTurn();
        $this->giveGoods(self::A, ['iron' => 2]);
        $storage = $this->build(self::A, CARD_SCRAP_METAL);
        $this->arranged(fn() => Resources::add($storage, RESOURCE_IRON));
        $shelter = $this->build(self::A, CARD_SHELTER);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $shelter]);
        yield self::A;

        // Ammo stored on a Location, spent as a joker. Seed 1 deals out the only card that stores it
        $this->actionTurn(seed: 2);
        $this->giveGoods(self::A, ['iron' => 2]);
        $ammo = $this->build(self::A, CARD_RADIOACTIVE_COLONY);
        $this->arranged(fn() => Resources::add($ammo, RESOURCE_AMMO));
        $shelter = $this->build(self::A, CARD_SHELTER);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $shelter]);
        yield self::A;
    }

    private function atChooseResourceToStore(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['fuel' => 1]);
        $this->build(self::A, CARD_RUINED_LIBRARY);
        $this->actAs(self::A, 'actActionPass');
        yield self::A;
    }

    private function atDevelopChooseFromHand(): iterable
    {
        $this->developing();
        yield self::A;
    }

    private function atDevelopChooseDestination(): iterable
    {
        $card = $this->developing();
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $card]);
        yield self::A;
    }

    /** @return int the card in hand that can replace the one on the board */
    private function developing(): int
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['brick' => 1]);
        $this->build(self::A, CARD_BRICK_STORAGE);
        $card = $this->toHand(self::A, CARD_QUARRY);
        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'brick']);

        return $card;
    }

    private function atOpenProductionOrRaze(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['arrowRed' => 9]);
        $quarry = $this->build(self::B, CARD_QUARRY);
        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $quarry]);
        yield self::A;
    }

    private function atChoosePlayerToSteal(): iterable
    {
        $this->stealing();
        yield self::A;
    }

    private function atChooseResourceToSteal(): iterable
    {
        $this->stealing();
        $this->actAs(self::A, 'actChoosePlayerToSteal', ['pId' => self::B]);
        yield self::A;
    }

    private function stealing(): void
    {
        $this->actionTurn(3);
        $this->giveGoods(self::B, ['gun' => 1, 'iron' => 1]);
        $caravan = $this->build(self::A, CARD_THIEVES_CARAVAN);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $caravan]);
    }

    private function atChooseResourceToSpend(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['fuel' => 1, 'gun' => 1]);
        $shop = $this->build(self::A, CARD_CORNER_SHOP);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $shop]);
        yield self::A;
    }

    private function atChooseDealToLose(): iterable
    {
        $this->actionTurn();
        $hideout = $this->build(self::A, CARD_HIDEOUT);
        $this->toDeal(self::A, CARD_CHURCH);
        $this->toDeal(self::A, CARD_QUARRY);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $hideout]);
        yield self::A;
    }

    private function atActivateSecondTime(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['iron' => 4]);
        $shelter = $this->build(self::A, CARD_SHELTER);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $shelter]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        yield self::A;
    }

    private function atActivateSpendWorkersAgain(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        yield self::A;
    }

    private function atActivateProduction(): iterable
    {
        $this->actionTurn();
        $manager = $this->build(self::A, CARD_PRODUCTION_MANAGER);
        $this->build(self::A, CARD_QUARRY);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $manager]);
        yield self::A;
    }

    private function atPlaceDefence(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['defence' => 1]);
        $this->build(self::A, CARD_SHELTER);
        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        yield self::A;
    }

    private function atChooseWreckTarget(): iterable
    {
        $this->startGame(2, environment: 'studio');
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_SHELTER);
        $this->h->debug(self::A, 'debug_wreck', ['own', '1']);
        yield self::A;
    }

    private function atConfirmTurnEnd(): iterable
    {
        $this->actionTurn();
        $this->giveGoods(self::A, ['arrowGrey' => 1]);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->actAs(self::A, 'actLocationBuild');
        yield self::A;
    }

    // ── Shapes ───────────────────────────────────────────────────────────────

    private function assertMatchesSnapshot(string $name, string|array $shape): void
    {
        $json = json_encode($shape, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $file = __DIR__ . "/Snapshots/{$name}.json";
        if (getenv('UPDATE_SNAPSHOTS') === '1') {
            file_put_contents($file, $json);
        }
        $this->assertFileExists($file, 'no snapshot yet: run with UPDATE_SNAPSHOTS=1');
        $this->assertSame(
            file_get_contents($file),
            $json,
            "{$name} changed shape; if on purpose, run with UPDATE_SNAPSHOTS=1",
        );
    }

    /** A value's shape: a scalar's type name, an object's keys sorted, a table's rows merged under `*`. */
    private static function shape(mixed $value): string|array
    {
        if (!is_array($value)) {
            return get_debug_type($value);
        }
        if ($value === []) {
            return '[]';
        }
        if (array_filter(array_keys($value), fn($key) => !preg_match('/\d/', (string) $key)) === []) {
            return ['*' => self::merge(array_map(self::shape(...), array_values($value)))];
        }
        ksort($value);

        return array_map(self::shape(...), $value);
    }

    /**
     * Shapes merged into one: objects key by key (a key some lack marked `?`), scalar types joined
     * with `|`.
     *
     * @param list<string|array> $shapes
     */
    private static function merge(array $shapes): string|array
    {
        $scalars = [];
        $objects = [];
        foreach ($shapes as $shape) {
            if (is_string($shape)) {
                array_push($scalars, ...explode('|', $shape));
            } else {
                $scalars = array_merge($scalars, isset($shape['|']) ? explode('|', $shape['|']) : []);
                unset($shape['|']);
                $objects[] = $shape;
            }
        }
        $scalars = array_unique($scalars);
        // An empty array says nothing next to a filled one, but `null` beside it does
        if ($objects !== []) {
            $scalars = array_diff($scalars, ['[]']);
        }
        sort($scalars);
        if ($objects === []) {
            return implode('|', $scalars);
        }

        $keys = [];
        foreach ($objects as $object) {
            foreach (array_keys($object) as $key) {
                $keys[rtrim((string) $key, '?')] = true;
            }
        }
        ksort($keys);

        $merged = $scalars === [] ? [] : ['|' => implode('|', $scalars)];
        foreach (array_keys($keys) as $key) {
            $values = [];
            $optional = false;
            foreach ($objects as $object) {
                if (array_key_exists($key, $object)) {
                    $values[] = $object[$key];
                } elseif (array_key_exists("{$key}?", $object)) {
                    $values[] = $object["{$key}?"];
                    $optional = true;
                } else {
                    $optional = true;
                }
            }
            $merged[$optional ? "{$key}?" : $key] = self::merge($values);
        }

        return $merged;
    }
}
