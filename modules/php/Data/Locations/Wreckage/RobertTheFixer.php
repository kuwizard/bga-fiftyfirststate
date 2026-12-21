<?php
declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Data\Locations\Wreckage;

use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Managers\Players;
use Bga\Games\Fiftyfirststate\Models\Act;
use Bga\Games\Fiftyfirststate\Models\Action;
use Bga\Games\Fiftyfirststate\Models\Player;

class RobertTheFixer extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->type = CARD_ROBERT_THE_FIXER;
        $this->name = clienttranslate("Robert, the Fixer");
        $this->distance = 2;
        $this->spoils = [RESOURCE_GUN, RESOURCE_GUN, RESOURCE_CARD];
        $this->icons = [ICON_VP];
        $this->deals = [RESOURCE_GUN];
        $this->action = new Act([RESOURCE_GUN], []);
        $this->text = [
            ...$this->getText(),
            TEXT_DESCRIPTION => clienttranslate('Spend 1 {gunIcon} to add 1 {cardIcon} from your hand to your State as a Ruins. Gain 1 {scoreIcon} for each different Type you have more than 4 of in your State'),
        ];
    }

    /** WR p.3: at least 1 card in hand */
    public function isActivatable(): bool
    {
        return parent::isActivatable() && !Players::getOwner($this->id)->getHand()->empty();
    }

    public function afterPayment(Player $player): void
    {
        Stack::insertOnTop(ST_CHOOSE_CARD_TO_RUIN, ['source' => $this->id]);
    }
}
