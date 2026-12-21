<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The log lines about Wreckage, as a player reads them: each for a card of one's own and for an opponent's. */
final class WreckLogTest extends TestCase
{
    use PlaysTheGame;

    /** Rick, whose picks can be of any owners as far as the line goes, and the lines it is to give. */
    public static function wrecks(): iterable
    {
        yield 'own' => [['own'], [], 'to Wreck the gun Type on Gunsmith'];
        yield 'opponent' => [['opponent'], [], "to Wreck the ammo Type on {B}'s Arena"];
        yield 'own, with a gain' => [['own'], [RESOURCE_VP], 'to Wreck the gun Type on Gunsmith and gain score'];
        yield 'opponent, with a gain' => [['opponent'], [RESOURCE_VP], "to Wreck the ammo Type on {B}'s Arena and gain score"];
        yield 'own and opponent' => [
            ['own', 'opponent'], [], "to Wreck the gun Type on Gunsmith and the ammo Type on {B}'s Arena",
        ];
        yield 'opponent and own' => [
            ['opponent', 'own'], [], "to Wreck the ammo Type on {B}'s Arena and the gun Type on Gunsmith",
        ];
    }

    /**
     * @param string[] $picks
     * @param int[] $bonus
     */
    #[DataProvider('wrecks')]
    public function testACardThatWrecks(array $picks, array $bonus, string $expected): void
    {
        $this->assertSame(
            "{A} uses Rick the Madman Dude, spends worker {$expected}",
            $this->cardLine(CARD_RICK_THE_MADMAN_DUDE, $picks, $bonus),
        );
    }

    public function testACardThatRemovesAToken(): void
    {
        $this->assertSame(
            '{A} uses Concrete Rats, spends worker to remove the Wreckage from the gun Type on Gunsmith',
            $this->cardLine(CARD_CONCRETE_RATS, ['own'], []),
        );
        $this->h->dropTable();
        $this->assertSame(
            "{A} uses Concrete Rats, spends worker to remove the Wreckage from the ammo Type on {B}'s Arena",
            $this->cardLine(CARD_CONCRETE_RATS, ['opponent'], []),
        );
    }

    public function testAWreckWithoutACard(): void
    {
        $cards = $this->table();
        $wrecked = fn(string $pick): string => $this->line(function () use ($cards, $pick): void {
            [$ownerId, $id, $position] = $cards[$pick];
            Notifications::locationWrecked(Players::get(self::A), Players::get($ownerId), Locations::get($id), $position);
        });

        $this->assertSame('{A} Wrecks the gun Type on Gunsmith', $wrecked('own'));
        $this->assertSame("{A} Wrecks the ammo Type on {B}'s Arena", $wrecked('opponent'));
    }

    public function testAMove(): void
    {
        $cards = $this->table();
        $crew = $this->build(self::A, CARD_RUBBLE_CREW);
        $to = $this->build(self::A, CARD_ARENA);
        $moved = fn(string $pick): string => $this->line(function () use ($cards, $crew, $to, $pick): void {
            [$ownerId, $id, $position] = $cards[$pick];
            Notifications::wreckageMoved(
                Players::get(self::A), Locations::get($crew), Players::get($ownerId), Locations::get($id), $position, Locations::get($to), 1,
            );
        });

        $this->assertSame(
            '{A} uses Rubble Crew to move Wreckage from the gun Type on Gunsmith to the ammo Type on Arena',
            $moved('own'),
        );
        $this->assertSame(
            "{A} uses Rubble Crew to move Wreckage from the ammo Type on {B}'s Arena to the ammo Type on Arena",
            $moved('opponent'),
        );
    }

    /** @return array<string, array{int, int, int}> owner, Location and icon position, by whose it is */
    private function table(): array
    {
        $this->startGame(2, WRECKAGE);
        $this->toActionPhase(self::A);

        return [
            'own' => [self::A, $this->build(self::A, CARD_GUNSMITH), 0],
            'opponent' => [self::B, $this->build(self::B, CARD_ARENA), 1],
        ];
    }

    private function cardLine(string $card, array $picks, array $bonus): string
    {
        $cards = $this->table();
        $id = $this->build(self::A, $card);
        $wrecked = array_map(static fn(string $pick): array => $cards[$pick], $picks);

        return $this->line(fn() => Notifications::actionUsed(
            Players::get(self::A), $id, [RESOURCE_WORKER], $bonus, null, null, $wrecked,
        ));
    }

    private function line(\Closure $notify): string
    {
        $sent = count($this->h->notifications());
        $this->h->arrange($notify);
        $lines = array_slice($this->h->notifications(), $sent);
        $this->assertCount(1, $lines);

        return self::read($lines[0]['log'], $lines[0]['args']);
    }

    /** The text with its args filled in, nested logs too, as the client does; players by their letter here. */
    private static function read(string $log, array $args): string
    {
        return preg_replace_callback('/\$\{(\w+)\}/', static function (array $match) use ($args): string {
            $value = $args[$match[1]];

            return match (true) {
                in_array($match[1], ['player_name', 'victim_name'], true)
                    => $args[str_replace('name', 'id', $match[1])] === self::A ? '{A}' : '{B}',
                isset($value['log']) => self::read($value['log'], $value['args']),
                is_array($value) => implode(', ', $value),
                default => $value,
            };
        }, $log);
    }
}
