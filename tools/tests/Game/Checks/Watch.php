<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Checks;

use BgaTools\Harness\Harness;
use PHPUnit\Framework\Assert;

/** Hangs {@see Validate} and {@see Payloads} on a harness's hooks. */
final class Watch
{
    public const SPECTATOR = 9999;

    /** @param list<int> $players */
    public static function over(Harness $h, array $players): void
    {
        $h->afterNotifications = function (string $label, array $notifications) use ($h, $players): void {
            $failures = $h->read(
                fn() => Payloads::notificationFailures($notifications, [...$players, self::SPECTATOR]),
            );
            Assert::assertSame([], $failures, "Payloads after {$label}");
        };
        $h->afterRequest = function (string $label) use ($h): void {
            Assert::assertSame([], Validate::failures($h), "Validate after {$label}");
        };
        $h->afterPageLoad = function (int $viewer, array $page): void {
            Assert::assertSame([], Payloads::pageFailures($viewer, $page), "Payloads on {$viewer}'s page");
        };
    }
}
