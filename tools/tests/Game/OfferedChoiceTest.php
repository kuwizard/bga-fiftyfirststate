<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\TestCase;

/** An action given an id or a name the player was not offered is refused: a modified client can send any. */
final class OfferedChoiceTest extends TestCase
{
    use PlaysTheGame;

    private const REFUSED = 'is not one you can make';

    public function testOpeningDiscardTakesTwoCardsOfOnesOwnHand(): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'discardCardsGameStart');
        [$own, $second, $third] = $this->hand(self::A);
        $other = $this->hand(self::B)[0];
        $send = fn(array $ids): array => ['locationsIds' => implode(';', $ids)];

        $this->assertRefused('actDiscardCardsGameStart', $send([$own, $other]), self::REFUSED);
        foreach ([[$own], [$own, $own], [$own, $second, $third]] as $ids) {
            $this->assertRefused('actDiscardCardsGameStart', $send($ids), 'exactly 2');
        }
    }

    public function testOnlyACardFromOnesHandCanBeUsed(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $others = $this->toHand(self::B, CARD_CLAY_PIT);
        $inDeck = $this->h->read(
            fn() => (int) array_values(Locations::getInLocation(LOCATION_DECK)->getIds())[0]
        );
        $own = $this->build(self::A, CARD_SHELTER);
        $this->giveGoods(self::A, ['arrowUni' => 5]);

        foreach ([$others, $inDeck, $own] as $id) {
            $this->assertRefused('actUseLocation', ['id' => $id], self::REFUSED);
        }
    }

    public function testOnlyAnOfferedLocationOfAnotherPlayerCanBeRazed(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $held = $this->toHand(self::B, CARD_CLAY_PIT);
        $ruin = $this->build(self::B, CARD_CHURCH, ruined: true);
        $this->giveGoods(self::A, ['arrowRed' => 9]);

        foreach ([$held, $ruin] as $id) {
            $this->assertRefused('actUseOtherPlayerLocation', ['id' => $id], self::REFUSED);
        }
    }

    public function testDevelopTakesOwnCardsOnly(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $held = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->build(self::A, CARD_SHELTER);
        $othersHeld = $this->toHand(self::B, CARD_QUARRY);
        $othersBuilt = $this->build(self::B, CARD_CHURCH);
        $this->giveGoods(self::A, ['devel' => 1]);
        $this->actAs(self::A, 'actDevelop', ['resourceName' => 'devel']);

        $this->assertRefused('actDevelopChooseFromHand', ['id' => $othersHeld], self::REFUSED);
        $this->actAs(self::A, 'actDevelopChooseFromHand', ['id' => $held]);
        $this->assertRefused('actDevelopChooseDestination', ['id' => $othersBuilt], self::REFUSED);
    }

    public function testConnectionsAreTakenFromTheTableAndPlayedFromOnesHand(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->giveGoods(self::A, ['worker' => 2]);
        [$others, $inDeck] = $this->h->read(fn() => array_values(
            Connections::getInLocation(LOCATION_CONNECTIONS_RED_DECK)->getIds()
        ));
        $this->h->arrange(fn() => Connections::move($others, [LOCATION_HAND, self::B]));

        $this->assertRefused('actTakeConnection', ['id' => $others], self::REFUSED);
        $this->assertRefused('actTakeConnection', ['id' => $inDeck], self::REFUSED);
        $this->assertRefused('actPlayConnection', ['id' => $others], self::REFUSED);
    }

    public function testACardCostIsPaidFromOnesHand(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_APPALACHIAN);
        $this->giveGoods(self::A, ['brick' => 1]);
        $others = $this->hand(self::B)[0];
        $connection = $this->h->read(fn() => array_values(
            Connections::getInLocation(LOCATION_CONNECTIONS_RED_DECK)->getIds()
        ))[0];
        $this->h->arrange(fn() => Connections::move($connection, [LOCATION_HAND, self::B]));
        $this->actAs(self::A, 'actEnableFactionActions', ['combined' => false]);
        $this->actAs(self::A, 'actFactionAct', ['id' => 0]);
        $this->assertSame('discardLocationForResources', $this->state());

        $this->assertRefused('actDiscardLocation', ['id' => $others], self::REFUSED);
        $this->assertRefused('actDiscardConnection', ['id' => $connection], self::REFUSED);
    }

    public function testGoodsAreSpentFromAnOfferedSource(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $others = $this->build(self::B, CARD_SHELTER);
        // Two sources for the arrows, so the payment asks
        $this->giveGoods(self::A, ['arrowUni' => 2]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);
        $this->actAs(self::A, 'actLocationBuild');
        $this->assertSame('chooseResourceSource', $this->state());

        // Another player's card, and Goods that do not pay this cost
        foreach ([$others, RESOURCE_WORKER] as $id) {
            $this->assertRefused('actChooseSource', ['id' => $id], self::REFUSED);
        }
    }

    public function testWorkersBuyOnlyTheOfferedGoods(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->actAs(self::A, 'actSpendWorkers');

        foreach (['score', 'ammo', 'devel'] as $name) {
            $this->assertRefused('actGainResourceForWorkers', ['resourceName' => $name], self::REFUSED);
        }
    }

    public function testSpendingWorkersTakesTwo(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->h->arrange(fn() => Players::get(self::A)->decreaseResource(RESOURCE_WORKER, 2));

        $this->assertRefused('actSpendWorkers', [], 'You need 2 workers');
    }

    public function testDevelopIsPaidWithWhatItsButtonsOffer(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->toHand(self::A, CARD_CLAY_PIT);
        $this->build(self::A, CARD_SHELTER);

        foreach (['worker', 'devel', 'score'] as $name) {
            $this->assertRefused('actDevelop', ['resourceName' => $name], self::REFUSED);
        }
    }

    public function testALocationActionNeedsItsArrows(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $card = $this->toHand(self::A, CARD_CLAY_PIT);
        $this->giveGoods(self::A, ['arrowRed' => 9]);
        $this->actAs(self::A, 'actUseLocation', ['id' => $card]);

        $this->assertRefused('actLocationDeal', [], self::REFUSED);
    }

    public function testOpenProductionIsAnotherPlayersAndOfferedGoodsOnly(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->build(self::A, CARD_FUEL_TANK);
        $this->build(self::B, CARD_FUEL_TANK);

        $this->assertRefused('actUseOpenProduction', ['resourceName' => 'fuel', 'pId' => self::A], self::REFUSED);
        $this->assertRefused('actUseOpenProduction', ['resourceName' => 'iron', 'pId' => self::B], self::REFUSED);
    }

    public function testOnlyAllowedGoodsAreStolenFromAnotherPlayer(): void
    {
        $this->startGame(2, NEW_ERA);
        $this->toActionPhase(self::A);
        $caravan = $this->build(self::A, CARD_THIEVES_CARAVAN);
        $this->giveGoods(self::A, ['fuel' => 1]);
        $this->giveGoods(self::B, ['fuel' => 1, 'ammo' => 1]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $caravan]);
        $this->assertSame('choosePlayerToSteal', $this->state());

        $this->assertRefused('actChoosePlayerToSteal', ['pId' => self::A], self::REFUSED);
        foreach ([['fuel', self::A], ['ammo', self::B], ['score', self::B]] as [$resource, $pId]) {
            $this->assertRefused(
                'actChoosePlayerAndResourceToSteal',
                ['resource' => $resource, 'pId' => $pId],
                self::REFUSED,
            );
        }
        $this->actAs(self::A, 'actChoosePlayerToSteal', ['pId' => self::B]);
        $this->assertRefused('actChooseResourceToSteal', ['resourceName' => 'worker'], self::REFUSED);
    }

    public function testAnyOfTheMainGoodsIsOneOfTheMainGoods(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $outpost = $this->build(self::A, CARD_MERC_OUTPOST);
        $this->giveGoods(self::A, ['fuel' => 1, 'iron' => 1]);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $outpost]);
        $this->assertSame('chooseResourceToSpend', $this->state());

        foreach (['worker', 'brick', 'score'] as $name) {
            $this->assertRefused('actChooseResourceToSpend', ['resourceName' => $name], self::REFUSED);
        }
    }

    public function testOnlyAGoodOfOnesOwnDealsPicksTheDealToLose(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $hideout = $this->build(self::A, CARD_HIDEOUT);
        $this->toDeal(self::A, CARD_FUEL_TANK);
        $this->toDeal(self::A, CARD_QUARRY);
        $this->toDeal(self::B, CARD_SCRAP_METAL);
        $this->actAs(self::A, 'actActivateLocation', ['id' => $hideout]);
        $this->assertSame('chooseDealToLose', $this->state());

        foreach (['iron', 'score', 'nothing'] as $name) {
            $this->assertRefused('actChooseDeal', ['resourceName' => $name], self::REFUSED);
        }
    }

    public function testOnlyAGoodOneHasAndCanStoreIsStored(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->build(self::A, CARD_RUINED_LIBRARY);
        $this->giveGoods(self::A, ['gun' => 1, 'devel' => 1]);
        $this->actAs(self::A, 'actActionPass');
        $this->assertSame('chooseResourceToStore', $this->state());
        $offered = $this->h->loadPage(self::A)['args']['_private'];
        $this->assertContains('gun', $offered);

        foreach (['brick', 'devel', 'score', 'nothing'] as $name) {
            $this->assertNotContains($name, $offered);
            $this->assertRefused('actChooseResourceToStore', ['resourceName' => $name], self::REFUSED);
        }
    }

    public function testFactionPreferencesAreAnOrderOfTheFourFactions(): void
    {
        $this->startGame(2, BASE_GAME, stopAt: 'chooseFaction');
        $bad = [
            ['1;1;2;3', '1;1;1;1'],
            ['1;2;3;9', '1;1;1;1'],
            ['1;2;3', '1;1;1;1'],
            ['1;2;3;4', '1;1;1;7'],
            ['1;2;3;4', '1'],
        ];

        foreach ($bad as [$factions, $sides]) {
            $this->assertRefused(
                'actChooseFactionsPreferences',
                ['factions' => $factions, 'sides' => $sides],
                'Incorrect faction preferences',
            );
        }
        $this->actAs(self::A, 'actChooseFactionsPreferences', ['factions' => '4;3;2;1', 'sides' => '2;1;2;1']);
        $this->actAs(self::B, 'actChooseFactionsPreferences', ['factions' => '4;3;2;1', 'sides' => '1;1;1;1']);
        $this->assertSame('discardCardsGameStart', $this->state());
    }

    /** @param array<string, mixed> $args sent by player A */
    private function assertRefused(string $action, array $args, string $message): void
    {
        try {
            $this->actAs(self::A, $action, $args);
        } catch (\Exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("{$action} was accepted: " . json_encode($args));
    }
}
