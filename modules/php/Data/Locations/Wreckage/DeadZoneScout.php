<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Player;
use Bga\Games\Fiftyfirststate\Rules\KeepRules;

class DeadZoneScout extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_DEAD_ZONE_SCOUT;
        $this->name = clienttranslate("Dead Zone Scout");
        $this->distance = 2;
        $this->spoils = [RESOURCE_CARD, RESOURCE_CARD, RESOURCE_VP];
        $this->icons = [ICON_CARD];
        $this->deals = [RESOURCE_CARD];
        $this->action = new Act([RESOURCE_WORKER, RESOURCE_WORKER], []);
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 2 {workerIcon} to draw 3 {cardIcon}. Keep 1, discard the rest'),
        ];
    }

    public function drawsCardWhenActivated(): bool
    {
        return true;
    }

    public function afterPayment(Player $player): void
    {
        KeepRules::draw($player, $this->id, 3);
    }
}
