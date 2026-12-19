<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\TestCase;

/** RB p.10 note 3 and p.11 Other options: a Shield is free to place, own Locations only, at most one each. */
final class ShieldTest extends TestCase
{
    use PlaysTheGame;

    public function testPlaceShieldOnlyOnOwnUndefendedLocationsWithoutUsingTheAction(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $action = $this->build(self::A, CARD_SHELTER);
        $feature = $this->build(self::A, CARD_SCRAP_METAL);
        $opponent = $this->build(self::B, CARD_CHURCH);
        $this->giveGoods(self::A, ['defence' => 2]);

        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        $locations = $this->h->loadPage(self::A)['args']['locations'];
        $this->assertEqualsCanonicalizing([$action, $feature], array_keys($locations));
        $this->assertArrayNotHasKey($opponent, $locations);
        $this->actAs(self::A, 'actPlaceDefence', ['id' => $action]);

        $this->assertTrue($this->h->read(fn(): bool => Locations::get($action)->isDefended()));
        $this->assertSame(6, $this->h->read(fn(): int => Locations::get($action)->getDefenceValue()));
        $this->assertSame(1, $this->goods(self::A)['defence']);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());

        $this->actAs(self::A, 'actEnablePlaceDefenceState');
        $locations = $this->h->loadPage(self::A)['args']['locations'];
        $this->assertSame([$feature], array_keys($locations));
        $this->assertActionRefused(
            self::A,
            'actPlaceDefence',
            ['id' => $action],
            'Cannot place a defence token',
        );
        $this->assertActionRefused(
            self::A,
            'actPlaceDefence',
            ['id' => $opponent],
            'Cannot place a defence token',
        );
        $this->actAs(self::A, 'actPlaceDefence', ['id' => $feature]);

        $this->assertSame(5, $this->h->read(fn(): int => Locations::get($feature)->getDefenceValue()));
        $this->assertSame(0, $this->goods(self::A)['defence']);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    /** RB p.11: a Razed Location's Shield returns to the general supply, not the owner's supply. */
    public function testRazeReturnsPlacedShieldToGeneralSupply(): void
    {
        $this->startGame(2, BASE_GAME);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toActionPhase(self::A);
        $school = $this->build(self::B, CARD_SCHOOL);
        $this->giveGoods(self::A, ['arrowRed' => 4]);
        $this->giveGoods(self::B, ['defence' => 1]);

        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->actAs(self::B, 'actEnablePlaceDefenceState');
        $this->actAs(self::B, 'actPlaceDefence', ['id' => $school]);
        $this->assertSame(0, $this->goods(self::B)['defence']);
        $this->actAs(self::B, 'actSpendWorkers');
        $this->actAs(self::B, 'actGainResourceForWorkers', ['resourceName' => 'fuel']);
        $this->actAs(self::B, 'actConfirmTurnEnd');
        $this->assertSame(self::A, $this->active());

        $this->actAs(self::A, 'actUseOtherPlayerLocation', ['id' => $school]);
        while ($this->state() === 'chooseResourceSource') {
            $this->payFromFirstSource();
        }

        $this->assertTrue($this->h->read(fn(): bool => Locations::get($school)->isRuined()));
        $this->assertFalse($this->h->read(fn(): bool => Locations::get($school)->isDefended()));
        $this->assertSame(0, $this->goods(self::B)['defence'], 'The token did not return to the owner');
        $this->assertSame('confirmTurnEnd', $this->state());
    }
}
