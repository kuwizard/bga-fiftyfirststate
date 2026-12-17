<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** RB p.9: a Feature's Building Bonus applies once on Build, including the card's own Type icon. */
final class BaseFeatureTest extends TestCase
{
    use PlaysTheGame;

    public static function featureCards(): iterable
    {
        // Variable rows have five supporting Type icons; the card itself is the sixth, proving Max. 5.
        yield 'Church' => [CARD_CHURCH, 2, [], 2, 0];
        yield 'Crossroads' => [CARD_CROSSROADS, 1, [], 0, 2];
        yield 'Factory' => [
            CARD_FACTORY,
            2,
            [CARD_ASSEMBLY_PLANT, CARD_CONSTRUCTION_VEHICLES, CARD_DOCKS, CARD_HUGE_MACHINERY, CARD_SCRAP_TRADER],
            5,
            0,
        ];
        yield "Murderers' Pub" => [
            CARD_MURDERERS_PUB,
            2,
            [CARD_BIOWEAPONRY, CARD_CONFESSOR, CARD_GUN_SHOP, CARD_GUNSMITH, CARD_SHADOW],
            5,
            0,
        ];
        yield 'Museum' => [
            CARD_MUSEUM,
            2,
            [CARD_CHURCH, CARD_CHURCH, CARD_OLD_CINEMA, CARD_WRECKED_TANK, CARD_WRECKED_TANK],
            5,
            0,
        ];
        yield 'Old Cinema' => [CARD_OLD_CINEMA, 1, [], 1, 0];
        yield 'Refinery' => [
            CARD_REFINERY,
            2,
            [CARD_CONVOY, CARD_GASOLINE_CULTIST, CARD_GASOLINE_DEN, CARD_HIDEOUT, CARD_OIL_TRADER],
            5,
            0,
        ];
        yield 'Rubble' => [
            CARD_RUBBLE,
            2,
            [CARD_ABANDONED_SUBURBS, CARD_CLAY_PIT, CARD_EXCAVATOR, CARD_RUBBLE_TRADER, CARD_SKYSCRAPER],
            5,
            0,
        ];
        yield 'Wrecked Tank' => [
            CARD_WRECKED_TANK,
            2,
            [CARD_CHURCH, CARD_CHURCH, CARD_MUSEUM, CARD_OLD_CINEMA, CARD_WRECKED_TANK],
            5,
            0,
        ];
    }

    /** @param list<string> $support */
    #[DataProvider('featureCards')]
    public function testBuildingBonusIsImmediateAndDoesNotRepeat(
        string $card,
        int $distance,
        array $support,
        int $scoreGain,
        int $cardGain,
    ): void {
        $this->startGame(2, BASE_GAME);
        $this->toActionPhase(self::A);
        foreach ($support as $supportCard) {
            $this->build(self::A, $supportCard);
        }
        $this->toHand(self::A, $card);
        $this->giveGoods(self::A, ['arrowGrey' => $distance]);
        $score = $this->score(self::A);
        $handBefore = count($this->hand(self::A));

        $id = $this->buildFromHand(self::A, $card);

        $this->assertSame($score + $scoreGain, $this->score(self::A));
        $this->assertCount($handBefore - 1 + $cardGain, $this->hand(self::A));
        $this->assertContains($id, $this->board(self::A));

        $this->answerUntil('phaseOneLookoutChoose');
        $score = $this->score(self::A);
        $handBefore = count($this->hand(self::A));
        $this->toActionPhase(self::A);

        // Every base Faction draws one card in Production; a Building Bonus does not happen again.
        $this->assertSame($score, $this->score(self::A));
        $this->assertCount($handBefore + 1, $this->hand(self::A));
    }
}
