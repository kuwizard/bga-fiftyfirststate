<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\TypeScalingProduction;

class RustWastelands extends TypeScalingProduction
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_RUST_WASTELANDS;
        $this->name = clienttranslate("Rust Wastelands");
        $this->distance = 1;
        $this->spoils = [RESOURCE_BRICK, RESOURCE_VP];
        $this->icons = [ICON_BRICK, ICON_AMMO];
        $this->deals = [RESOURCE_BRICK];
        $this->scaledGood = RESOURCE_BRICK;
        $this->scaledType = ICON_BRICK;
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('1 {brickIcon}. Additionally, 1 {brickIcon} for every 2 {brickAcon} in your State'),
        ];
    }
}
