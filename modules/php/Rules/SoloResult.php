<?php

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\Core\Globals;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\VirtualPlayer;

/** How a solo game ends, RB p.14. */
class SoloResult
{
    /** The score each title starts from: the achievement table */
    private const THRESHOLDS = [
        7 => 80,
        6 => 70,
        5 => 60,
        4 => 50,
        3 => 40,
        2 => 30,
        1 => 0,
    ];

    /** "If you have the same or fewer points you lose" */
    public static function isWon(int $score, int $virtualScore): bool
    {
        return $score > $virtualScore;
    }

    /** @return int 0 for a loss, else as in the `value_labels` of stats.jsonc */
    public static function getAchievement(int $score, int $virtualScore): int
    {
        if (!self::isWon($score, $virtualScore)) {
            return 0;
        }

        return array_find_key(self::THRESHOLDS, static fn(int $from): bool => $score >= $from) ?? 0;
    }

    /** For the card on the table: null until the final scores are in */
    public static function getUiData(): ?array
    {
        if (!Globals::isSoloFinished()) {
            return null;
        }
        $player = Players::getAll()->first();
        $achievement = self::getAchievement($player->getScore(), VirtualPlayer::getScore());

        return [
            'playerId' => $player->getId(),
            'score' => $player->getScore(),
            'virtualScore' => VirtualPlayer::getScore(),
            'won' => $achievement > 0,
            'title' => self::getTitle($achievement),
        ];
    }

    /** @return ?string null for a loss */
    public static function getTitle(int $achievement): ?string
    {
        return [
            1 => clienttranslate('Mutant'),
            2 => clienttranslate('Survivor'),
            3 => clienttranslate('Human'),
            4 => clienttranslate('Trader'),
            5 => clienttranslate('Soldier'),
            6 => clienttranslate('Cyborg'),
            7 => clienttranslate('Grand Master'),
        ][$achievement] ?? null;
    }
}
