<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Preferences;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Managers\Resources;
use BgaTools\Harness\Db;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Reproductions for fixed tracker bugs and engine regressions. */
final class RegressionTest extends TestCase
{
    use PlaysTheGame;

    /** A multiactive transition can load Confirm Turn End args while the active player id is 0. */
    public function testConfirmTurnEndArgsAllowNoActivePlayerBetweenTransitions(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->actAs(self::A, 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->h->arrange(
            static fn(Game $game) => $game->gamestate->changeActivePlayer(0),
        );

        $args = $this->h->loadPage(self::A)['args'];

        $this->assertSame(0, $this->active());
        $this->assertNull($args['mayPlaceDefence']);
    }

    public function testLookoutIsSkippedWithNothingInTheDeckOrDiscardPile(): void
    {
        $this->startGame(2, BASE_GAME);
        $notifications = $this->lookoutWithCards(deck: 0);

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame([], $this->lookout());
        $this->assertContains(
            'There are no Locations left to draw for the Lookout',
            array_column($notifications, 'log'),
        );
        $this->assertNotContains('locationsReshuffle', array_column($notifications, 'type'));
    }

    public function testLookoutReshufflesTheDiscardPileIntoAnEmptyDeck(): void
    {
        $this->startGame(2, BASE_GAME);
        $notifications = $this->lookoutWithCards(deck: 0, discard: 10);

        $this->assertContains('locationsReshuffle', array_column($notifications, 'type'));
        $this->assertCount(3, $this->lookout());
        $this->assertSame(4, $this->chooseThroughTheLookout());
    }

    /** Two players draw three twice; a leftover of the first draw comes back with the second. */
    #[DataProvider('shortDecks')]
    public function testLookoutHandsOutTheCardsThereAreWhenTooFew(int $left): void
    {
        $this->startGame(2, BASE_GAME);
        $this->lookoutWithCards(deck: $left);

        $this->assertSame($left, $this->chooseThroughTheLookout());
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame([], $this->lookout());
    }

    /** @return iterable<string, array{int}> */
    public static function shortDecks(): iterable
    {
        foreach ([1, 2, 3, 4] as $left) {
            yield "{$left} left" => [$left];
        }
    }

    /** Faction action ids are not Location ids, but their notification still needs a faction label. */
    public function testFactionActionNotificationDoesNotLookUpFactionIdAsLocation(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $this->giveGoods(self::A, ['iron' => 1]);
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);

        $notifications = $this->actAs(self::A, 'actFactionAct', ['id' => 0]);

        $this->assertSame('confirmTurnEnd', $this->state());
        $messages = array_values(array_filter(
            $notifications,
            static fn(array $notification): bool => $notification['type'] === 'message'
                && ($notification['args']['from'] ?? null) === 'a faction action',
        ));
        $this->assertCount(1, $messages);
    }

    /** Bug 140845: Appalachian's first Action must finish after discarding the player's last card. */
    public function testBug140845AppalachianActionDoesNotAskToDiscardASecondCard(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_APPALACHIAN);
        $this->toActionPhase(self::A);
        $this->emptyHand(self::A);
        $card = $this->toHand(self::A, CARD_ARENA);
        $this->giveGoods(self::A, ['brick' => 1]);
        $before = $this->goods(self::A);

        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::A, 'actFactionAct', ['id' => 0]);

        $this->assertSame('discardLocationForResources', $this->state());
        $this->assertSame([$card], $this->hand(self::A));
        $this->actAs(self::A, 'actDiscardLocation', ['id' => $card]);

        $before['brick']--;
        $before['arrowGrey'] += 2;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame([], $this->hand(self::A));
        $this->assertSame('confirmTurnEnd', $this->state(), 'The resolved Action, not another discard, comes next');
    }

    /** Bug 141587: Assassin's printed Spoils are two Guns, without a card. */
    public function testBug141587RazingAssassinFromHandDoesNotDrawACard(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->toHand(self::A, CARD_ASSASSIN);
        $this->giveGoods(self::A, ['arrowRed' => 1]);
        $before = $this->goods(self::A);
        $hand = count($this->hand(self::A));

        $id = $this->useLocationFromHand(self::A, CARD_ASSASSIN, 'actLocationRaze');

        $before['arrowRed']--;
        $before['gun'] += 2;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertCount($hand - 1, $this->hand(self::A));
        $this->assertContains($id, $this->cardsIn(LOCATION_DISCARD));
    }

    /** Bug 143586: the discarded Location's activation markers are cleared when it is Developed over. */
    public function testBug143586DevelopClearsActivationMarkersOnTheDiscardedLocation(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_ARCHIVE);
        $new = $this->toHand(self::A, CARD_CAMP); // Both cards have the Worker Type.
        $this->arranged(fn() => Locations::increaseActivatedTimes($old, 2));
        $this->giveGoods(self::A, ['brick' => 1]);

        $this->develop(self::A, 'brick', $new, $old);

        $this->assertSame(0, $this->activatedTimes($old));
        $this->assertContains($old, $this->cardsIn(LOCATION_DISCARD));
        $this->assertContains($new, $this->board(self::A));
    }

    /** Bug 157973: the two Workers stored on Camp can pay for taking a face-up Connection. */
    public function testBug157973StoredWorkersMakeConnectionsSelectableAndPayForOne(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $camp = $this->build(self::A, CARD_CAMP);
        $this->arranged(function () use ($camp): void {
            Resources::place($camp, [RESOURCE_WORKER, RESOURCE_WORKER]);
            $player = Players::get(self::A);
            $player->decreaseResource(RESOURCE_WORKER, $player->getResource(RESOURCE_WORKER));
        });
        $available = $this->h->read(fn(): array => array_values(Connections::getBothAvailable()->getIds()));
        $this->assertNotSame([], $available);

        $args = $this->h->loadPage(self::A)['args'];
        $this->assertEqualsCanonicalizing($available, $args['connectionsToTake']);
        $this->actAs(self::A, 'actTakeConnection', ['id' => $available[0]]);

        $this->assertSame(0, $this->goods(self::A)['worker']);
        $this->assertSame([], $this->h->read(fn(): array => Resources::get($camp)));
        $this->assertContains($available[0], $this->h->read(
            fn(): array => Connections::getInLocation([LOCATION_HAND, self::A])->getIds(),
        ));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** Bug 160045: Appalachian's discard-a-card cost accepts a Connection as well as a Location. */
    public function testBug160045AppalachianActionCanDiscardAConnection(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_APPALACHIAN);
        $this->toActionPhase(self::A);
        $this->emptyHand(self::A);
        $connection = $this->connectionToHand(self::A, CONNECTION_JUNK_TRAIN);
        $this->giveGoods(self::A, ['brick' => 1]);
        $before = $this->goods(self::A);

        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::A, 'actFactionAct', ['id' => 0]);
        $this->assertSame('discardLocationForResources', $this->state());
        $this->actAs(self::A, 'actDiscardConnection', ['id' => $connection]);

        $before['brick']--;
        $before['arrowGrey'] += 2;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertContains($connection, $this->h->read(
            fn(): array => Connections::getInLocation(LOCATION_CONNECTIONS_BLUE_DISCARD)->getIds(),
        ));
        $this->assertSame(0, $this->h->read(fn(): int => Players::get(self::A)->getHandAmount()));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** Bug 161685: a hand card counts as a Good, and one Location is encoded as 01, not 1. */
    public function testBug161685TieBreakerCountsHandAndPadsTheLocationCount(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_ARCHIVE);
        $this->build(self::B, CARD_SCHOOL);
        $this->arranged(function (): void {
            foreach ([self::A, self::B] as $pId) {
                Players::removeAllResources($pId);
                Locations::moveAllInLocation([LOCATION_HAND, $pId], LOCATION_DISCARD);
                Players::get($pId)->increaseResource(RESOURCE_VP, 25);
                Players::get($pId)->increaseResource(RESOURCE_FUEL, 9);
            }
        });
        $this->toHand(self::A, CARD_ARENA);

        $this->actAs(self::A, 'actActionPass');
        $this->actAs(self::B, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(26, $this->score(self::A));
        $this->assertSame(26, $this->score(self::B));
        $this->assertSame(1001, $this->scoreAux(self::A), '9 Fuel + 1 hand card, then 01 Location');
        $this->assertSame(901, $this->scoreAux(self::B), '9 Goods, then 01 Location');
        $this->assertGreaterThan($this->scoreAux(self::B), $this->scoreAux(self::A));
    }

    /** Bug 168500: the backend rejects an Action Location omitted from its own playable-Location args. */
    public function testBug168500UnaffordableLocationCannotBeActivatedOnTheBackend(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $archive = $this->build(self::A, CARD_ARCHIVE);
        $this->arranged(fn() => Players::removeAllResources(self::A));
        $this->assertArrayNotHasKey(
            $archive,
            $this->h->loadPage(self::A)['args']['_private']['locations'],
        );

        $this->assertActionRefused(
            self::A,
            'actActivateLocation',
            ['id' => $archive],
            'This location cannot be activated',
        );

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(0, $this->activatedTimes($archive));
        $this->assertSame(0, $this->score(self::A));
    }

    /** Bug 193851: Develop cannot be entered by requesting a payment the player does not hold. */
    public function testBug193851DevelopWithoutBrickIsRefusedBeforeChoosingCards(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $old = $this->build(self::A, CARD_SCRAP_METAL);
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->assertSame(0, $this->goods(self::A)['brick']);

        $this->assertActionRefused(
            self::A,
            'actDevelop',
            ['resourceName' => 'brick'],
            'is not one you can make',
        );

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertContains($old, $this->board(self::A));
        $this->assertContains($new, $this->hand(self::A));
    }

    /** Bug 200461: resource rows accept Location ids above the signed-tinyint limit of 127. */
    public function testBug200461ResourcesCanBePlacedOnALocationIdAbove127(): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $id = (int) $this->h->read(fn() => Db::value('SELECT MAX(location_id) FROM locations'));
        $this->assertGreaterThan(127, $id, 'The full New Era deck must exercise the former overflow');

        $this->arranged(function () use ($id): void {
            // Make the high-id card a Storage so the normal post-request invariant accepts its Goods.
            $type = CARD_BRICK_STORAGE;
            Db::query("UPDATE locations SET type = '{$type}' WHERE location_id = {$id}");
            Locations::move($id, [LOCATION_BOARD, self::A]);
            Resources::place($id, [RESOURCE_BRICK, RESOURCE_BRICK]);
        });

        $this->assertSame(
            [RESOURCE_BRICK, RESOURCE_BRICK],
            $this->h->read(fn(): array => Resources::get($id)),
        );
    }

    /** Bug 218321: a Brick stored on Brick Storage is a legal Develop payment. */
    public function testBug218321DevelopCanSpendAStoredBrick(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $storage = $this->build(self::A, CARD_BRICK_STORAGE);
        $old = $this->build(self::A, CARD_SCRAP_METAL);
        $new = $this->toHand(self::A, CARD_SHELTER);
        $this->arranged(fn() => Resources::place($storage, [RESOURCE_BRICK]));
        $this->assertSame(0, $this->goods(self::A)['brick']);
        $score = $this->score(self::A);

        $this->assertTrue($this->h->loadPage(self::A)['args']['_private']['develop']['brick']);
        $this->develop(self::A, 'brick', $new, $old);

        $this->assertSame([], $this->h->read(fn(): array => Resources::get($storage)));
        $this->assertSame($score + 1, $this->score(self::A));
        $this->assertContains($new, $this->board(self::A));
        $this->assertContains($old, $this->cardsIn(LOCATION_DISCARD));
    }

    /** Bug 141055: Ammo stored on a Location is a joker when playing a Connection. */
    public function testBug141055StoredAmmoMakesThugsPlayableAndPaysItsGunCost(): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $storage = $this->build(self::A, CARD_RADIOACTIVE_COLONY);
        $connection = $this->connectionToHand(self::A, CONNECTION_THUGS);
        $this->arranged(function () use ($storage): void {
            $player = Players::get(self::A);
            foreach ([RESOURCE_GUN, RESOURCE_AMMO] as $resource) {
                $player->decreaseResource($resource, $player->getResource($resource));
            }
            Resources::place($storage, [RESOURCE_AMMO]);
        });
        $before = $this->goods(self::A);

        $this->assertContains(
            $connection,
            $this->h->loadPage(self::A)['args']['_private']['connectionsToPlay'],
        );
        $this->actAs(self::A, 'actPlayConnection', ['id' => $connection]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $before['arrowRed'] += 3;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame([], $this->h->read(fn(): array => Resources::get($storage)));
        $this->assertSame(
            LOCATION_CONNECTIONS_RED_DISCARD,
            $this->h->read(fn(): string => Connections::getLocation($connection)),
        );
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    public static function storedResourceActions(): iterable
    {
        yield 'Merc Outpost' => [CARD_MERC_OUTPOST, false];
        yield 'Corner Shop' => [CARD_CORNER_SHOP, true];
    }

    /** Bug 141584: an any-basic-Resource cost includes Goods stored on Locations. */
    #[DataProvider('storedResourceActions')]
    public function testBug141584StoredIronIsOfferedAndSpent(string $card, bool $spendsWorker): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $storage = $this->build(self::A, CARD_SCRAP_METAL);
        $id = $this->build(self::A, $card);
        $this->arranged(function () use ($storage): void {
            $player = Players::get(self::A);
            foreach (MAIN_RESOURCES_LIST as $resource) {
                $player->decreaseResource($resource, $player->getResource($resource));
            }
            Resources::place($storage, [RESOURCE_IRON]);
        });
        if ($spendsWorker) {
            $this->giveGoods(self::A, ['worker' => 1]);
        }
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->actAs(self::A, 'actActivateLocation', ['id' => $id]);

        $this->assertSame('chooseResourceToSpend', $this->state());
        $this->assertSame(['iron'], $this->h->loadPage(self::A)['args']['resources']);
        $this->actAs(self::A, 'actChooseResourceToSpend', ['resourceName' => 'iron']);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        if ($spendsWorker) {
            $before['worker']--;
            $score++;
        } else {
            $before['worker'] += 2;
        }
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame($score, $this->score(self::A));
        $this->assertSame([], $this->h->read(fn(): array => Resources::get($storage)));
        $this->assertSame(1, $this->activatedTimes($id));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    /** Bug 143355: RB p.12's "most total Goods" includes every Multiple-storage Location. */
    public function testBug143355TieBreakSumsTheSameGoodAcrossMultipleStorageLocations(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $library = $this->build(self::A, CARD_RUINED_LIBRARY);
        $warehouse = $this->build(self::A, CARD_UNDERGROUND_WAREHOUSE);
        $this->build(self::B, CARD_ARCHIVE);
        $this->build(self::B, CARD_SCHOOL);
        $this->arranged(function () use ($library, $warehouse): void {
            foreach ([self::A, self::B] as $pId) {
                Players::removeAllResources($pId);
                Locations::moveAllInLocation([LOCATION_HAND, $pId], LOCATION_DISCARD);
                Players::get($pId)->increaseResource(RESOURCE_VP, 25);
            }
            Players::get(self::B)->increaseResource(RESOURCE_FUEL, 1);
            Resources::place($library, [RESOURCE_FUEL]);
            Resources::place($warehouse, [RESOURCE_FUEL]);
        });

        $this->actAs(self::A, 'actActionPass');
        $this->actAs(self::B, 'actActionPass');

        $this->assertSame('gameEnd', $this->state());
        $this->assertSame(27, $this->score(self::A));
        $this->assertSame(27, $this->score(self::B));
        $this->assertSame(202, $this->scoreAux(self::A), '2 stored Goods, then 02 Locations');
        $this->assertSame(102, $this->scoreAux(self::B), '1 Good, then 02 Locations');
        $this->assertGreaterThan($this->scoreAux(self::B), $this->scoreAux(self::A));
    }

    /** Bug 168343: until everyone finishes, a submitted Faction choice can be changed or cancelled. */
    public function testBug168343FactionChoiceCanBeChangedAndCancelledBeforeSetupFinishes(): void
    {
        $this->startGame(4, BASE_GAME, stopAt: 'chooseFaction');
        $this->actAs(self::A, 'actChooseFactionsPreferences', [
            'factions' => '1;2;3;4',
            'sides' => '1;1;1;1',
        ]);
        $this->actAs(self::A, 'actChangedMind');
        $this->actAs(self::A, 'actChooseFactionsPreferences', [
            'factions' => '2;1;3;4',
            'sides' => '1;2;1;1',
        ]);

        $this->assertSame('1', $this->h->read(fn() => Preferences::get(self::A, APPALACHIAN_PREFERENCE)));
        $this->assertSame('2', $this->h->read(fn() => Preferences::get(self::A, APPALACHIAN_SIDE)));
        $this->actAs(self::A, 'actChangedMind');
        $this->actAs(self::A, 'actIDontCare');
        $this->assertSame('0', $this->h->read(fn() => Preferences::get(self::A, APPALACHIAN_PREFERENCE)));
        $this->assertSame('0', $this->h->read(fn() => Preferences::get(self::A, APPALACHIAN_SIDE)));

        $choices = [
            self::B => '1;2;3;4', // New York
            self::C => '2;1;3;4', // Appalachian
            self::D => '2;3;1;4', // Mutants
        ];
        foreach ($choices as $pId => $factions) {
            $this->actAs($pId, 'actChooseFactionsPreferences', [
                'factions' => $factions,
                'sides' => '1;1;1;1',
            ]);
        }

        $this->assertSame('discardCardsGameStart', $this->state());
        $factions = $this->h->read(fn(): array => array_map(
            static fn($player): int => $player->getFaction(),
            Players::getAll()->toAssoc(),
        ));
        $this->assertSame(FACTION_NEW_YORK, $factions[self::B]);
        $this->assertSame(FACTION_APPALACHIAN, $factions[self::C]);
        $this->assertSame(FACTION_MUTANTS, $factions[self::D]);
        $this->assertSame(FACTION_MERCHANTS, $factions[self::A]);
        $this->assertSame(0, $this->h->read(fn(): int => Players::get(self::A)->getFactionSide()));
    }

    /** Bug 204657: the second two-Worker purchase offers Reset Turn, not the old local Undo. */
    public function testBug204657SecondWorkerPurchaseRefusesUndoAndCanFinish(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->arranged(function (): void {
            $player = Players::get(self::A);
            $player->decreaseResource(RESOURCE_WORKER, $player->getResource(RESOURCE_WORKER));
            $player->increaseResource(RESOURCE_WORKER, 4);
        });

        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        $this->assertSame('activateSpendWorkersAgain', $this->state());
        $this->actAs(self::A, 'actActivateAgain');
        $this->assertSame('spendWorkers', $this->state());
        $before = $this->goods(self::A);

        $this->assertActionRefused(self::A, 'actUndo', [], 'checkAction failed: actUndo');

        $this->assertSame('spendWorkers', $this->state());
        $this->assertSame($before, $this->goods(self::A));
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'gun']);
        $before['worker'] -= 2;
        $before['gun']++;
        $this->assertSame($before, $this->goods(self::A));
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function emptyHand(int $pId): void
    {
        $this->arranged(fn() => Locations::moveAllInLocation([LOCATION_HAND, $pId], LOCATION_DISCARD));
    }

    /** A new Lookout with that many cards in the deck and the discard pile, the rest held by B. */
    private function lookoutWithCards(int $deck, int $discard = 0): array
    {
        $this->h->arrange(function () use ($deck, $discard): void {
            foreach ([LOCATION_LOOKOUT, LOCATION_DISCARD] as $place) {
                Locations::moveAllInLocation($place, LOCATION_DECK);
            }
            $ids = array_values(Locations::getInLocation(LOCATION_DECK)->getIds());
            if ($discard > 0) {
                Locations::move(array_slice($ids, $deck, $discard), LOCATION_DISCARD);
            }
            Locations::move(array_slice($ids, $deck + $discard), [LOCATION_HAND, self::B]);
            Stack::setup([ST_PHASE_ONE_LOOKOUT_SETUP, ST_PHASE_TWO_PRODUCTION, ST_PHASE_THREE_ACTION, ST_PHASE_FOUR_CLEANUP, ST_NEXT_ROUND]);
            Stack::finishState();
        });

        return $this->h->notifications();
    }

    /** @return int how many cards were chosen */
    private function chooseThroughTheLookout(): int
    {
        for ($chosen = 0; $this->state() === 'phaseOneLookoutChoose'; $chosen++) {
            $this->actAs($this->active(), 'actChooseCardLookout', ['id' => $this->lookout()[0]]);
            $this->actAs($this->active(), 'actConfirmTurnEnd');
        }

        return $chosen;
    }

    private function connectionToHand(int $pId, string $type): int
    {
        $id = $this->h->read(fn(): int => Connections::getAll()
            ->filter(static fn($connection): bool => $connection->getType() === $type)
            ->first()
            ->getId());
        $this->arranged(fn() => Connections::move($id, [LOCATION_HAND, $pId]));

        return $id;
    }

    private function develop(int $pId, string $resource, int $new, int $old): void
    {
        $this->actAs($pId, 'actDevelop', ['resourceName' => $resource]);
        $this->actAs($pId, 'actDevelopChooseFromHand', ['id' => $new]);
        $this->actAs($pId, 'actDevelopChooseDestination', ['id' => $old]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }
        $this->assertSame('confirmTurnEnd', $this->state());
    }

    private function activatedTimes(int $id): int
    {
        return (int) $this->h->read(
            fn() => Db::value("SELECT activated_times FROM locations WHERE location_id = {$id}"),
        );
    }

    private function scoreAux(int $pId): int
    {
        return $this->h->read(fn(Game $game): int => (int) $game->getUniqueValueFromDB(
            "SELECT player_score_aux FROM player WHERE player_id = {$pId}",
        ));
    }
}
