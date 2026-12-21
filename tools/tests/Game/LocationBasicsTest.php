<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Feature;
use Bga\Games\Fiftyfirststate\Models\Location;
use Bga\Games\Fiftyfirststate\Models\Production;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.7–10: every Location can be Built, made into a Deal, or Razed from hand for its Distance. */
final class LocationBasicsTest extends TestCase
{
    use PlaysTheGame;

    public static function locationActions(): iterable
    {
        $cards = [
            'Arena' => [CARD_ARENA, 2, 'production', Production::class, ['gun' => 1], 0, ['gun' => 1], 0, ['gun' => 3], 0],
            'Church' => [CARD_CHURCH, 2, 'feature', Feature::class, [], 2, [], 1, [], 2],
            'Archive' => [CARD_ARCHIVE, 1, 'actions', Action::class, [], 0, ['worker' => 1], 0, ['worker' => 2], 0],
        ];
        foreach ($cards as $name => [$card, $distance, $row, $class, $build, $buildScore, $deal, $dealScore, $raze, $razeScore]) {
            yield "{$name} / Build" => [
                $card, 'actLocationBuild', 'arrowGrey', $distance, $build, $buildScore, $row, $class,
            ];
            yield "{$name} / Deal" => [
                $card, 'actLocationDeal', 'arrowBlue', $distance, $deal, $dealScore, null, null,
            ];
            yield "{$name} / Raze" => [
                $card, 'actLocationRaze', 'arrowRed', $distance, $raze, $razeScore, null, null,
            ];
        }
    }

    /**
     * @param array<string, int> $gain
     * @param class-string<Location>|null $class
     */
    #[DataProvider('locationActions')]
    public function testBuildDealAndRazeFromHand(
        string $card,
        string $action,
        string $cost,
        int $distance,
        array $gain,
        int $scoreGain,
        ?string $row,
        ?string $class,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, [$cost => $distance]);
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $id = $this->useLocationFromHand(self::A, $card, $action);

        $expected = $before;
        $expected[$cost] -= $distance;
        foreach ($gain as $name => $amount) {
            $expected[$name] += $amount;
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + $scoreGain, $this->score(self::A));
        $this->assertNotContains($id, $this->hand(self::A));
        $this->assertSame('phaseThreeAction', $this->state());
        $this->assertSame(self::B, $this->active());

        if ($action === 'actLocationBuild') {
            // RB p.8: Production top row, Feature middle row, Action bottom row; p.9: immediate gains
            $this->assertContains($id, $this->board(self::A));
            $this->assertNotContains($id, $this->deals(self::A));
            $location = $this->h->read(fn(): Location => Locations::get($id));
            $this->assertInstanceOf($class, $location);
            $this->assertSame($row, $location->getFactionRow());
        } elseif ($action === 'actLocationDeal') {
            // RB p.9: the Deal Good is gained immediately
            $this->assertContains($id, $this->deals(self::A));
            $this->assertNotContains($id, $this->board(self::A));
        } else {
            // RB p.10: Raze from hand discards the card and gives its Spoils
            $this->assertContains($id, $this->cardsIn(LOCATION_DISCARD));
            $this->assertNotContains($id, $this->board(self::A));
            $this->assertNotContains($id, $this->deals(self::A));
        }
    }

    public static function dealProduction(): iterable
    {
        // New York's side 1 supplies 3 workers, 1 iron, 1 grey contact and 1 card; cards are not in goods()
        yield 'Arena' => [CARD_ARENA, 2, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1, 'gun' => 1], 0];
        yield 'Church' => [CARD_CHURCH, 2, ['worker' => 3, 'iron' => 1, 'arrowGrey' => 1], 1];
        yield 'Archive' => [CARD_ARCHIVE, 1, ['worker' => 4, 'iron' => 1, 'arrowGrey' => 1], 0];
    }

    /**
     * RB p.7: a Deal made in a previous round provides its Good in Production.
     * @param array<string, int> $produced
     */
    #[DataProvider('dealProduction')]
    public function testDealProducesAgainNextRound(string $card, int $distance, array $produced, int $scoreGain): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $this->setFaction(self::A, FACTION_NEW_YORK);
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowBlue' => $distance]);
        $id = $this->useLocationFromHand(self::A, $card, 'actLocationDeal');
        $this->answerUntil('phaseOneLookoutChoose');
        $before = $this->goods(self::A);
        $score = $this->score(self::A);

        $this->toActionPhase(self::A);

        $expected = $before;
        foreach ($produced as $name => $amount) {
            $expected[$name] += $amount;
        }
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame($score + $scoreGain, $this->score(self::A));
        $this->assertContains($id, $this->deals(self::A));
    }

    public static function contactSources(): iterable
    {
        yield 'grey contact' => [0, 'arrowGrey'];
        yield 'universal contact' => [RESOURCE_ARROW_UNIVERSAL, 'arrowUni'];
    }

    /** ChooseResourceSource: a coloured Contact and a universal Contact are separate legal sources. */
    #[DataProvider('contactSources')]
    public function testPlayerChoosesWhichContactToSpend(int $source, string $spent): void
    {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        $id = $this->toHand(self::A, CARD_ARCHIVE);
        $this->giveGoods(self::A, ['arrowGrey' => 1, 'arrowUni' => 1]);
        $before = $this->goods(self::A);
        $this->actAs(self::A, 'actUseLocation', ['id' => $id]);
        $this->actAs(self::A, 'actLocationBuild');

        $this->assertSame('chooseResourceSource', $this->state());
        $args = $this->h->loadPage(self::A)['args'];
        $this->assertSame('arrowGrey', $args['resourceIcon']);
        $this->assertSame(['arrowGrey'], $args['resourcesList']);
        $this->assertEquals(['faction' => true, 'joker' => RESOURCE_ARROW_UNIVERSAL, 'jokerIcon' => 'arrowUni'], $args['sources']);

        $this->actAs(self::A, 'actChooseSource', ['id' => $source]);

        $expected = $before;
        $expected[$spent]--;
        $this->assertSame($expected, $this->goods(self::A));
        $this->assertSame('confirmTurnEnd', $this->state());
        $this->actAs(self::A, 'actConfirmTurnEnd');
        $this->assertContains($id, $this->board(self::A));
    }

    /** Location takes its id from `id` alone, so every query for one has to name it so. */
    public function testEveryReadGivesTheLocationItsId(): void
    {
        $this->startGame(2, BASE_GAME);
        $id = $this->toHand(self::A, CARD_ARCHIVE);

        $read = $this->h->read(static fn(): array => [
            'get' => Locations::get($id)->getId(),
            'getMany' => Locations::getMany([$id])->first()->getId(),
            'getAll' => Locations::getAll()[$id]->getId(),
        ]);

        $this->assertSame(['get' => $id, 'getMany' => $id, 'getAll' => $id], $read);
        $this->assertContains($id, $this->h->read(static fn(): array => Locations::getHand(self::A)->getIds()));
    }
}
