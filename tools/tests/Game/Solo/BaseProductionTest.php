<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game\Solo;

use PHPUnit\Framework\Attributes\DataProvider;

final class BaseProductionTest extends \BgaTools\Tests\Game\BaseProductionTest
{
    use AgainstTheVirtualPlayer;

    /** @param array<string, int> $product */
    #[DataProvider('openProductionCards')]
    public function testOpenProduction(string $card, array $product): void
    {
        $this->assertItsOpenProduction($card, $product, BASE_GAME);
    }
}
