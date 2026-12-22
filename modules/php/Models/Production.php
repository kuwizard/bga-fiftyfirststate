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

    final public function getProduct(Player $player): array
    {
        return $this->isRuined() ? [] : $this->product($player);
    }

    /** @return int[] what it produces while it is not Ruins */
    protected function product(Player $player): array
    {
        return $this->product;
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
        if (VirtualPlayer::owns($this->id)) {
            VirtualPlayer::gainFromOpenProduction();
            return;
        }
        $productionOwner = Players::getOwner($this->id);
        $productionOwner->increaseResource(RESOURCE_WORKER);
        Notifications::resourcesChanged($productionOwner, $productionOwner->getResourcesWithNames([RESOURCE_WORKER]));
    }

    public function getFactionRow(): string
    {
        return FACTION_ROW_PRODUCTION;
    }

    public function getFactionRowName(): string
    {
        return clienttranslate('Production');
    }

    public function getRowText(): string
    {
        return $this->isOpen() ? clienttranslate('OPEN PRODUCTION') : clienttranslate('PRODUCTION');
    }

    public function getFullData(): array
    {
        return array_merge(parent::getFullData(), [
            'isOpen' => $this->isOpen,
        ]);
    }
}
