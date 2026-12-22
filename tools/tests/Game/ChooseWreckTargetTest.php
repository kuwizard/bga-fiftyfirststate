<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Game;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Rules\Wreck;
use PHPUnit\Framework\TestCase;

/** WR p.1–2, p.4; RB p.11: picking what to Wreck. */
class ChooseWreckTargetTest extends TestCase
{
    use PlaysTheGame;

    private function table(int $players = 2): void
    {
        $this->startGame($players, environment: 'studio');
        $this->toActionPhase(self::A);
    }

    private function debugWreck(string $scope, int $count = 1): array
    {
        return $this->h->debug(self::A, 'debug_wreck', [$scope, (string) $count]);
    }

    /** What a freshly loaded page is offered. */
    private function offered(): array
    {
        return $this->h->loadPage(self::A)['args']['locations'];
    }

    private function pick(int $locationId, int $position): array
    {
        return $this->actAs(self::A, 'actChooseWreckTarget', ['locationId' => $locationId, 'position' => $position]);
    }

    /** @return int[] */
    private function wreckedOn(int $id): array
    {
        return $this->h->read(fn(): array => Locations::get($id)->getWreckedPositions());
    }

    /** @param string[] $picks */
    private function canWreck(array $picks): bool
    {
        return $this->h->read(fn(): bool => Wreck::canWreck(Players::get(self::A), $picks));
    }

    /** WR p.1: a token goes on a Type icon; Ruins and typeless cards have none. */
    public function testEachScopeOffersItsActiveTypeIcons(): void
    {
        $this->table();
        $own = $this->build(self::A, CARD_GUNSMITH); // Gun / Contact
        $this->build(self::A, CARD_SHELTER, ruined: true);
        $this->build(self::A, CARD_FOUNDATION); // no Type
        $theirs = $this->build($this->opponent(), CARD_SCRAP_METAL); // Iron

        foreach ([
            'own' => [$own => [0, 1]],
            'opponent' => [$theirs => [0]],
            'any' => [$own => [0, 1], $theirs => [0]],
        ] as $scope => $expected) {
            $this->debugWreck($scope);
            $this->assertEquals($expected, $this->offered(), $scope);
            $this->actAs(self::A, 'actResetTurn');
            $this->assertSame('phaseThreeAction', $this->state());
        }
    }

    public function testAPickPlacesTheTokenAndReturnsToTheTurn(): void
    {
        $this->table();
        $theirs = $this->build($this->opponent(), CARD_GUNSMITH);
        $this->debugWreck('opponent');

        $notifications = $this->pick($theirs, 1);

        $this->assertSame([1], $this->wreckedOn($theirs));
        $wrecked = array_values(array_filter($notifications, fn(array $n): bool => $n['type'] === 'locationWrecked'));
        $this->assertCount(1, $wrecked);
        $this->assertSame('arrow', $wrecked[0]['args']['typeIcon']);
        $this->assertSame(
            [$theirs, 1, self::A, $this->opponent()],
            [...array_map(
                fn(string $key): int => (int) $wrecked[0]['args'][$key],
                ['locationId', 'position', 'player_id', 'ownerId'],
            )],
        );
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
        $this->giveGoods(self::A, ['worker' => 2]);
        $this->actAs(self::A, 'actSpendWorkers');
        $this->actAs(self::A, 'actGainResourceForWorkers', ['resourceName' => 'gun']);
        $this->answerUntil('phaseThreeAction');
        $this->assertTurnPassedOn();
    }

    /** WR p.2: one token per Type icon. A page loaded between two Wrecks shows what is left. */
    public function testAReloadBetweenTwoWrecksOffersWhatIsLeft(): void
    {
        $this->table();
        $own = $this->build(self::A, CARD_GUNSMITH);
        $this->debugWreck('own', 2);
        $this->assertSame(2, $this->h->loadPage(self::A)['args']['remaining']);

        $this->pick($own, 0);

        $this->assertSame('chooseWreckTarget', $this->state());
        $this->assertSame(1, $this->h->loadPage(self::A)['args']['remaining']);
        $this->assertEquals([$own => [1]], $this->offered());
        $this->assertActionRefused(
            self::A,
            'actChooseWreckTarget',
            ['locationId' => $own, 'position' => 0],
            'Cannot wreck',
        );
    }

    /** RB p.11: a player who has passed can't be targeted. */
    public function testAPassedOpponentIsNotATarget(): void
    {
        $this->table(3);
        $passed = $this->build($this->opponent(), CARD_GUNSMITH);
        $playing = $this->build(self::C, CARD_SCRAP_METAL);
        $this->markOpponentAsPassed();

        $this->debugWreck('opponent');

        $this->assertEquals([$playing => [0]], $this->offered());
        $this->assertActionRefused(
            self::A,
            'actChooseWreckTarget',
            ['locationId' => $passed, 'position' => 0],
            'Cannot wreck',
        );
    }

    /** WR p.4, Rick: "Resolve the Wreck in your State first." */
    public function testThePairWrecksOwnFirstThenAnOpponents(): void
    {
        $this->table();
        $own = $this->build(self::A, CARD_SCRAP_METAL);
        $theirs = $this->build($this->opponent(), CARD_GUNSMITH);
        $this->debugWreck('pair');

        $this->assertEquals([$own => [0]], $this->offered());
        $this->pick($own, 0);
        $this->assertEquals([$theirs => [0, 1]], $this->offered());
        $this->pick($theirs, 0);

        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame([[0], [0]], [$this->wreckedOn($own), $this->wreckedOn($theirs)]);
    }

    /** WR p.4: "if you cannot perform both, you cannot use this Action." */
    public function testThePairNeedsBothTargets(): void
    {
        $this->table();
        $pair = [Wreck::OWN, Wreck::OPPONENT];
        $this->assertFalse($this->canWreck($pair));

        $this->build(self::A, CARD_SCRAP_METAL);
        $this->assertFalse($this->canWreck($pair));
        $this->assertTrue($this->canWreck([Wreck::OWN]));
        $this->assertFalse($this->canWreck([Wreck::OWN, Wreck::OWN]));

        $this->build($this->opponent(), CARD_SHELTER);
        $this->assertTrue($this->canWreck($pair));
        $this->assertFalse($this->canWreck([...$pair, Wreck::ANY]));
    }

    public function testAWreckWithNothingToTargetIsSkipped(): void
    {
        $this->table();
        $theirs = $this->build($this->opponent(), CARD_SCRAP_METAL);

        $this->debugWreck('pair');
        $this->assertEquals([$theirs => [0]], $this->offered());
        $this->pick($theirs, 0);
        $this->assertSame('phaseThreeAction', $this->state());

        $this->debugWreck('any', 3);
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::A, $this->active());
    }

    public function testAZombieLeavesThePickAndTheOtherPlayerGoesOn(): void
    {
        $this->table();
        $own = $this->build(self::A, CARD_SCRAP_METAL);
        $this->debugWreck('own');

        $this->h->arrange(function (Game $game): void {
            $game->DbQuery('UPDATE player SET player_zombie = 1 WHERE player_id = ' . self::A);
            $game->reloadPlayersBasicInfos();
        });
        $this->h->zombie(self::A);

        $this->assertSame([], $this->wreckedOn($own));
        $this->assertSame('phaseThreeAction', $this->state());
    }

    public function testDebugWreckIsStudioOnly(): void
    {
        $this->startGame(2);
        $this->toActionPhase(self::A);

        $this->expectExceptionMessage('only available in Studio');
        $this->debugWreck('own');
    }
}
