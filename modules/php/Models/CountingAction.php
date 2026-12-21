<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Managers\Players;

/** Spend 1 Worker to gain what the State is worth at that moment; unusable while that is nothing */
abstract class CountingAction extends Action
{
    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->action = new Act([RESOURCE_WORKER], []);
    }

    /** @return int[] */
    abstract protected function getGain(Player $player): array;

    public function isActivatable(): bool
    {
        return parent::isActivatable() && $this->getGain(Players::getOwner($this->id)) !== [];
    }

    public function activate(Player $player): void
    {
        $this->action = new Act($this->action->getSpendRequirements(), $this->getGain($player));
        parent::activate($player);
    }
}
