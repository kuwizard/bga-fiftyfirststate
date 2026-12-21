<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use PHPUnit\Framework\TestCase;

/** WR p.1: a Wrecked Type is gone for every purpose, so Types are read through `getIcons()` only. */
final class IconAccessTest extends TestCase
{
    private const SOURCES = __DIR__ . '/../../../modules/php';

    public function testOnlyTheLocationModelReadsThePrintedIcons(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::SOURCES, \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php' || $file->getFilename() === 'Location.php') {
                continue;
            }
            foreach (file($file->getPathname()) as $number => $line) {
                // Card classes assign their printed icons; anything else is a read
                if (preg_match('/->icons\b(?!\s*=(?!=))/', $line)) {
                    $offenders[] = $file->getFilename() . ':' . ($number + 1);
                }
            }
        }

        $this->assertSame([], $offenders);
    }
}
