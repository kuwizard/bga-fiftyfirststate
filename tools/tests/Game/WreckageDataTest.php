<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Models\Location;
use BgaTools\Harness\Db;
use PHPUnit\Framework\TestCase;

/** The 50 Wreckage cards against their transcription, `doc/CARDS_WRECKAGE.md` (#1–#50). */
class WreckageDataTest extends TestCase
{
    use PlaysTheGame;

    private const GOODS = [
        'fuel' => RESOURCE_FUEL,
        'gun' => RESOURCE_GUN,
        'iron' => RESOURCE_IRON,
        'brick' => RESOURCE_BRICK,
        'worker' => RESOURCE_WORKER,
        'VP' => RESOURCE_VP,
        'card' => RESOURCE_CARD,
        'grey contact' => RESOURCE_ARROW_GREY,
        'red contact' => RESOURCE_ARROW_RED,
        'universal contact' => RESOURCE_ARROW_UNIVERSAL,
    ];

    private const TYPES = [
        'Fuel Type' => ICON_FUEL,
        'Gun Type' => ICON_GUN,
        'Iron Type' => ICON_IRON,
        'Brick Type' => ICON_BRICK,
        'Card Type' => ICON_CARD,
        'Worker Type' => ICON_WORKER,
        'VP Type' => ICON_VP,
        'Light-green Type' => ICON_CHURCH,
        'Yellow Type' => ICON_ARROW,
        'Ammo Type' => ICON_AMMO,
    ];

    public function testEveryCardMatchesItsRow(): void
    {
        $this->startGame(2, WRECKAGE);
        $rows = $this->rows();
        $this->assertCount(50, $rows);

        $this->h->read(function () use ($rows): void {
            $types = array_column(Db::rows("SELECT DISTINCT `type` FROM `locations`"), 'type');
            $cards = [];
            foreach ($types as $type) {
                if (Locations::getExpansion($type) === WRECKAGE) {
                    $this->assertLessThanOrEqual(25, strlen($type));
                    $cards[Locations::getSprite($type) + 1] = $this->card($type);
                }
            }
            $this->assertCount(50, $cards);

            foreach ($rows as $number => [$name, $distance, $printed, $spoils, $deal]) {
                $card = $cards[$number];
                $this->assertSame(strtoupper($name), strtoupper($card->getName()), "#{$number}");
                $this->assertSame($distance, $card->getDistance(), "#{$number} distance");
                $this->assertSame($printed, $card->getPrintedIcons(), "#{$number} Types");
                $this->assertSame($spoils, $card->getSpoils(), "#{$number} spoils");
                $this->assertSame($deal, $card->getDeals(), "#{$number} deal");
            }
        });
    }

    public function testTheDeckIsTheBaseSetAndOneOfEachWreckageCard(): void
    {
        $this->startGame(2, WRECKAGE);

        $this->assertSame(88 + 50, (int) Db::rows('SELECT COUNT(*) AS `n` FROM `locations`')[0]['n']);
    }

    /** A card whose ability is not there yet still Produces, stands and can be drawn. */
    public function testARoundPassesWithEveryCardBuilt(): void
    {
        $this->startGame(2, WRECKAGE);
        $types = $this->h->read(fn() => array_values(array_filter(
            array_column(Db::rows("SELECT DISTINCT `type` FROM `locations`"), 'type'),
            fn(string $type): bool => Locations::getExpansion($type) === WRECKAGE,
        )));
        foreach ($types as $i => $type) {
            $this->build($i % 2 === 0 ? self::A : self::B, $type);
        }

        $this->toActionPhase(self::A);
        $this->actAs(self::A, 'actActionPass');
        $this->answerUntil('phaseOneLookoutChoose');

        $this->assertSame('phaseOneLookoutChoose', $this->state());
    }

    /** The Studio helper, on a table whose deck has no Wreckage cards. */
    public function testTheDebugHelperPutsCardsInHand(): void
    {
        $this->startGame(2, BASE_GAME, environment: 'studio');
        $before = count($this->hand(self::A));

        // Cards beyond the deck: Validate's count no longer holds
        $this->h->afterRequest = null;

        $this->h->debug(self::A, 'debug_wreckageCards', [21, 3]);

        $this->assertCount($before + 3, $this->hand(self::A));
    }

    private function card(string $type): Location
    {
        $row = Db::rows("SELECT * FROM `locations` WHERE `type` = '{$type}' LIMIT 1")[0];

        return Locations::get((int) $row['location_id']);
    }

    /** @return array<int, array{string, int, list<int>, list<int>, list<int>}> by card number */
    private function rows(): array
    {
        $rows = [];
        foreach (file(dirname(__DIR__, 3) . '/doc/CARDS_WRECKAGE.md') as $line) {
            $cells = array_map('trim', explode('|', $line));
            if (count($cells) !== 9 || !ctype_digit($cells[1])) {
                continue;
            }
            [, $number, $name, $distance, $types, $spoils, , $deal] = $cells;
            $rows[(int) $number] = [
                $name,
                (int) $distance,
                $types === '—' ? [ICON_VOID] : $this->icons($types, self::TYPES),
                $this->icons($spoils, self::GOODS),
                $this->icons($deal, self::GOODS),
            ];
        }

        return $rows;
    }

    /** @param array<string, int> $known */
    private function icons(string $cell, array $known): array
    {
        preg_match_all('/\[([^\]]+)\]/', $cell, $matches);

        return array_map(fn(string $name): int => $known[$name], $matches[1]);
    }
}
