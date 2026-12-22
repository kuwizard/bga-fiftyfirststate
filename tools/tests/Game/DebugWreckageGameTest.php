<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Managers\Locations;
use PHPUnit\Framework\TestCase;

/** `debug_wreckageGame`: a Wreckage table on Studio, while the table options do not offer one. */
final class DebugWreckageGameTest extends TestCase
{
    use PlaysTheGame;

    public function testTheTableIsAsOneMadeWithTheOption(): void
    {
        foreach ([1, 2] as $players) {
            $opponent = $players === 1 ? SOLO_MUTANTS : null;
            $this->startGame($players, WRECKAGE, stopAt: 'chooseFaction', environment: 'studio', opponent: $opponent);
            $expected = $this->types();
            $this->h->dropTable();

            foreach ([BASE_GAME, NEW_ERA] as $option) {
                $this->startGame($players, $option, stopAt: 'chooseFaction', environment: 'studio', opponent: $opponent);
                $this->h->debug(self::A, 'debug_wreckageGame');

                $this->assertSame($expected, $this->types());
                $this->assertSame(WRECKAGE, $this->h->loadPage(self::A)['gamedatas']['expansion']);
                $this->answerUntil('phaseThreeAction');
                $this->actAs($this->active(), 'actActionPass');
                $this->answerUntil('phaseOneLookoutChoose');
                $this->h->dropTable();
            }
        }
    }

    public function testOnlyBeforeTheFactionsAreChosen(): void
    {
        $this->startGame(1, environment: 'studio', opponent: SOLO_STANDARD);
        $this->expectExceptionMessage('only on a new table');
        $this->h->debug(self::A, 'debug_wreckageGame');
    }

    public function testStudioOnly(): void
    {
        $this->startGame(1, stopAt: 'chooseFaction', opponent: SOLO_STANDARD);
        $this->expectExceptionMessage('only available in Studio');
        $this->h->debug(self::A, 'debug_wreckageGame');
    }

    /** @return list<string> of every Location of the table, sorted */
    private function types(): array
    {
        $types = $this->h->read(fn(): array => array_column(Locations::rawRows(), 'type'));
        sort($types);

        return $types;
    }
}
