<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use PHPUnit\Framework\Attributes\DataProvider;

final class EraProductionTest extends \BgaTools\Tests\Game\EraProductionTest
{
    use AgainstTheVirtualPlayer;

    /** @param array<string, int> $product */
    #[DataProvider('openProductionCards')]
    public function testOpenProduction(string $card, array $product): void
    {
        $this->assertItsOpenProduction($card, $product, NEW_ERA);
    }
}
