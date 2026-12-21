<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Core\Notifications;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Managers\Players;

class Production extends Location
{
    protected bool $isOpen;
    protected array $product = [];

    public function __construct($params = [])
    {
        parent::__construct($params);
        $this->isOpen = false;
    }

    public function getProduct(Player $player): array
    {
        return $this->isRuined() ? [] : $this->product;
    }

    public function isOpen(): bool
    {
        return $this->isOpen;
    }

    public function getSpendRequirements(): array
    {
        return [RESOURCE_WORKER];
    }

    public function isActivatable(): bool
    {
        return !$this->isRuined() && $this->activatedTimes < 1;
    }

    public function getDefenceValue(): int
    {
        return 3 + parent::getDefenceValue();
    }

    public function activate(Player $player): void
    {
        (new Act($this->getSpendRequirements(), $this->getProduct($player)))->activate($this->id);
        $this->activatedTimes = $this->activatedTimes + 1;
        Locations::increaseActivatedTimes($this->id, $this->activatedTimes);
        $productionOwner = Players::getOwner($this->id);
        $productionOwner->increaseResource(RESOURCE_WORKER);
        Notifications::resourcesChanged($productionOwner, $productionOwner->getResourcesWithNames([RESOURCE_WORKER]));
    }

    public function getFactionRow(): string
    {
        return 'production';
    }

    public function getFactionRowName(): string
    {
        return clienttranslate('Production');
    }

    public function getRowText(): string
    {
        return $this->isOpen() ? clienttranslate('OPEN PRODUCTION') : clienttranslate('PRODUCTION');
    }

    public function jsonSerialize(): mixed
    {
        return array_merge(parent::jsonSerialize(), [
            'isOpen' => $this->isOpen,
        ]);
    }
}
