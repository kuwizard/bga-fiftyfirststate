<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Connections;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\TestCase;

/** An action given an id the player was not offered is refused: a modified client can send any. */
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
