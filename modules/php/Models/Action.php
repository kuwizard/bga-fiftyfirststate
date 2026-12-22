<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Core\Stats;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

class Action extends Location
{
    /**
     * @var Act|null
     */
    protected $action;
    /**
     * @var int
     */
    protected $activationsMax;

    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->activationsMax = 1;
    }

    protected function getText(): array
    {
        return [
            ...parent::getText(),
            TEXT_MAY_BE_ACTIVATED_TWICE => $this->activationsMax === 2 ? clienttranslate('May be activated twice.') : '',
        ];
    }

    public function getFactionRow(): string
    {
        return FACTION_ROW_ACTIONS;
    }

    public function getFactionRowName(): string
    {
        return clienttranslate('Actions');
    }

    public function getRowText(): string
    {
        return clienttranslate('ACTION');
    }

    public function getSpendRequirements(): array
    {
        return $this->action?->getSpendRequirements() ?? [];
    }

    public function isActivatable(): bool
    {
        return $this->action !== null && !$this->isRuined() && $this->activatedTimes < $this->activationsMax;
    }

    /** Activated this round */
    public function isUsed(): bool
    {
        return $this->activatedTimes > 0;
    }

    public function getBonus(): array
    {
        return $this->action?->getBonus() ?? [];
    }

    /** Drawing limits Reset turn, so the client asks first */
    public function drawsCardWhenActivated(): bool
    {
        return in_array(RESOURCE_CARD, $this->getBonus());
    }

    /** @return WreckScope[] */
    public function getWrecks(): array
    {
        return $this->action?->getWrecks() ?? [];
    }

    public function removesWreckage(): bool
    {
        return $this->action?->removesWreckage() ?? false;
    }

    public function activate(Player $player): void
    {
        $newActivatedTimes = $this->activatedTimes + 1;
        if ($newActivatedTimes < $this->activationsMax) {
            Stack::insertOnTop(ST_ACTIVATE_SECOND_TIME, ['locationId' => $this->id]);
        }
        Stats::incPlayer($player, STAT_PLAYER_ACTIONS_ACTIVATED);
        $this->action->activate($this->id);
    }

    public function postActivation()
    {
        $this->activatedTimes = $this->activatedTimes + 1;
        Locations::increaseActivatedTimes($this->id, $this->activatedTimes);
    }

    public function getDefenceValue(): int
    {
        return 5 + parent::getDefenceValue();
    }
}
