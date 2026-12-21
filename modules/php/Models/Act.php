<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Core\Stack;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Rules\Wreck;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

class Act implements \JsonSerializable
{
    /**
     * @var int
     */
    protected $type;
    /**
     * @var int[]
     */
    protected $spendRequirements;
    /**
     * @var int[]
     */
    protected $bonus;
    /**
     * @var WreckScope[] whose State is Wrecked, for each Wreck made between paying and gaining, in order
     */
    protected $wrecks;

    public function __construct($spendRequirements, $bonus, $type = ACTION_TYPE_SPEND, array $wrecks = [], protected bool $removesWreckage = false)
    {
        $this->wrecks = $wrecks;
        $this->spendRequirements = $spendRequirements;
        $this->bonus = $bonus;
        $this->type = $type;
    }

    public function getSpendRequirements(): array
    {
        return $this->spendRequirements;
    }

    /** @return WreckScope[] */
    public function getWrecks(): array
    {
        return $this->wrecks;
    }

    /** Whether it takes a Wreckage token off between paying and gaining */
    public function removesWreckage(): bool
    {
        return $this->removesWreckage;
    }

    /** @return string[] what its player picks between paying and gaining, as stored in the Stack atoms */
    private function getPicks(): array
    {
        return $this->removesWreckage
            ? [Wreck::REMOVE]
            : array_map(static fn(WreckScope $scope): string => $scope->value, $this->wrecks);
    }

    public function getSpendRequirementsUI(): array
    {
        return ResourcesHelper::getResourceNames($this->spendRequirements);
    }

    public function getBonus(): array
    {
        return $this->bonus;
    }

    public function getBonusUi(): array
    {
        return ResourcesHelper::getResourceNames($this->bonus);
    }

    public function getSpendRequirementsUIRemoveCard(): array
    {
        $requirements = $this->spendRequirements;
        if (in_array(RESOURCE_CARD, $requirements)) {
            $requirements = array_diff($requirements, [RESOURCE_CARD]);
        }
        return ResourcesHelper::getResourceNames($requirements);
    }

    public function activate(?int $activatorId): void
    {
        switch ($this->type) {
            case ACTION_TYPE_SPEND:
                $spendRequirements = $this->spendRequirements;
                Stack::insertOnTop(ST_CREATE_RESOURCE_SOURCE_MAP, [
                    'spend' => $spendRequirements,
                    'bonus' => $this->bonus,
                    'activatorId' => $activatorId,
                    'wrecks' => $this->getPicks(),
                ]);
                break;
            case ACTION_TYPE_STEAL_ANOTHER_PLAYER:
                Stack::insertOnTop(ST_CHOOSE_PLAYER_TO_STEAL, [
                    'spend' => $this->spendRequirements,
                    'resourcesAllowed' => $this->bonus,
                    'activatorId' => $activatorId,
                ]);
                break;
            case ACTION_TYPE_ACTIVATE_PRODUCTION:
                Stack::insertOnTop(ST_ACTIVATE_PRODUCTION, ['productionManagerId' => $activatorId]);
                break;
            default:
                throw new VisibleSystemException('Unknown type: ' . $this->type . '. ActivatorId: ' . $activatorId);
        }
    }

    public function jsonSerialize(): mixed
    {
        return [
            'spendRequirements' => $this->getSpendRequirementsUI(),
            'bonus' => ResourcesHelper::getResourceNames($this->bonus),
        ];
    }
}
