<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\GameFramework\VisibleSystemException;
use Bga\Games\Fiftyfirststate\Helpers\ResourcesHelper;
use Bga\Games\Fiftyfirststate\Managers\Locations;
use Bga\Games\Fiftyfirststate\Rules\WreckScope;

class Location implements \JsonSerializable
{
    protected int|null $id;
    protected string|null $type;
    protected string $name;
    protected int $distance;
    /**
     * @var int[]
     */
    protected $spoils;
    /**
     * @var int[]
     */
    protected $icons;
    /**
     * @var int[]
     */
    protected $buildingBonus;
    /** @var WreckScope[] */
    protected array $buildingWrecks = [];
    /** @var int[] */
    protected array $gainAfterBuildingWrecks = [];
    /**
     * @var int[]
     */
    protected $deals;
    protected int|null $activatedTimes;
    protected bool $isRuined;
    /** A Ruins made from a hand card: only its owner may look at the front (RB p.4) */
    protected bool $isHiddenRuin;
    protected int $copies;
    protected array $expansionCopies;
    protected array $text;
    protected bool $isDefended;
    /** Bit n: the n-th printed Type icon carries a Wreckage token. A card may print a Type twice. */
    protected int $wreckedIcons;

    public function __construct($params = [])
    {
        if (isset($params['location_id'])) {
            // TODO: Find out why it could be id in some cases (getAllDatas) and location_id at others (actUseLocation)
            $params['id'] = $params['location_id'];
        }
        $this->id = isset($params['id']) ? (int) $params['id'] : null;
        $this->type = $params['type'] ?? null;
        $this->buildingBonus = [];
        $this->activatedTimes = isset($params['activated_times']) ? (int) $params['activated_times'] : null;
        $ruined = (int) ($params['is_ruined'] ?? 0);
        $this->isRuined = $ruined !== 0;
        $this->isHiddenRuin = $ruined === Locations::RUINED_FROM_HAND;
        $this->copies = 1;
        $this->expansionCopies = [
            NEW_ERA => 0,
        ];
        $this->text = [];
        $this->isDefended = isset($params['is_defended']) && (int) $params['is_defended'] === 1;
        $this->wreckedIcons = (int) ($params['wrecked_icons'] ?? 0);
    }

    protected function getText(): array
    {
        return [
            TEXT_TYPE => $this->getRowText(),
            TEXT_DESCRIPTION => '',
            TEXT_BUILDING_BONUS => empty($this->getPrintedBuildingBonus()) ? '' : clienttranslate('BUILDING BONUS'),
            TEXT_BONUS_DESCRIPTION => '',
            TEXT_MAY_BE_ACTIVATED_TWICE => '',
        ];
    }

    /** For a Building Bonus that is not a fixed list of Goods */
    protected function getTextWithBuildingBonus(): array
    {
        return [...$this->getText(), TEXT_BUILDING_BONUS => clienttranslate('BUILDING BONUS')];
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getCopies(): int
    {
        return $this->copies;
    }

    public function getExpansionCopies(): array
    {
        return $this->expansionCopies;
    }

    public function getName(): string
    {
        return $this->name;
    }

    /** @return int[] */
    public function getDeals(): array
    {
        return $this->deals;
    }

    public function getDistance(): int
    {
        return $this->distance;
    }

    public function getSpoils(): array
    {
        return $this->spoils;
    }

    /** @return int[] the Goods on the card face; a bonus that counts the State prints none */
    public function getPrintedBuildingBonus(): array
    {
        return $this->buildingBonus;
    }

    /** @return int[] what it gives `$player` now */
    public function getBuildingBonus(Player $player): array
    {
        return $this->getPrintedBuildingBonus();
    }

    /** @return WreckScope[] whose State each Wreck of the Building Bonus is in, in order */
    public function getBuildingWrecks(): array
    {
        return $this->buildingWrecks;
    }

    /** @return int[] what the Building Bonus gives after its last Wreck */
    public function getGainAfterBuildingWrecks(): array
    {
        return $this->gainAfterBuildingWrecks;
    }

    public function drawsCardWhenBuilt(Player $player): bool
    {
        return in_array(RESOURCE_CARD, [...$this->getBuildingBonus($player), ...$this->getGainAfterBuildingWrecks()]);
    }

    /** @return int[] the Types the card has now: a Wrecked one is gone for every purpose (WR p.1) */
    public function getIcons(): array
    {
        return array_values(array_diff_key($this->getPrintedIcons(), array_flip($this->getWreckedPositions())));
    }

    /** Printed without a Type, or every Type Wrecked: any Type matches it when Developing (WR p.1, p.3). */
    public function isTypeless(): bool
    {
        return array_diff($this->getIcons(), [ICON_VOID]) === [];
    }

    /** @return int[] the Type icons on the card face, wrecked ones included */
    public function getPrintedIcons(): array
    {
        return $this->icons;
    }

    /** @return int[] positions in {@see getPrintedIcons()} that carry a Wreckage token */
    public function getWreckedPositions(): array
    {
        return array_values(array_filter(
            array_keys($this->getPrintedIcons()),
            fn(int $position): bool => ($this->wreckedIcons & (1 << $position)) !== 0,
        ));
    }

    public function getWreckageCount(): int
    {
        return count($this->getWreckedPositions());
    }

    /** WR p.1–2: one token per Type icon. Ruins and typeless cards have no Type to Wreck. */
    public function wreck(int $position): void
    {
        $icon = $this->getPrintedIcons()[$position] ?? null;
        if ($this->isRuined || $icon === null || $icon === ICON_VOID || in_array($position, $this->getWreckedPositions(), true)) {
            throw new VisibleSystemException("Cannot wreck icon {$position} of Location {$this->id}");
        }
        $this->wreckedIcons |= 1 << $position;
        Locations::setWreckedIcons($this->id, $this->wreckedIcons);
    }

    public function unwreck(int $position): void
    {
        if (!in_array($position, $this->getWreckedPositions(), true)) {
            throw new VisibleSystemException("No Wreckage token on icon {$position} of Location {$this->id}");
        }
        $this->wreckedIcons &= ~(1 << $position);
        Locations::setWreckedIcons($this->id, $this->wreckedIcons);
    }

    /** @return int[] what its owner picks one of after a Build or Develop that brings a new Type (Prosperity Planner) */
    public function getGainsOnNewType(): array
    {
        return [];
    }

    /** Whether its Production is a move of a Wreckage token (Rubble Crew) */
    public function movesWreckage(): bool
    {
        return false;
    }

    public function getFactionRow(): string
    {
        return '';
    }

    public function getFactionRowName(): string
    {
        return '';
    }

    public function getRowText(): string
    {
        return '';
    }

    public function getSpendRequirements(): array
    {
        return [];
    }

    public function getDefenceValue(): int
    {
        return $this->isDefended ? 1 : 0;
    }

    public function isRuined(): bool
    {
        return $this->isRuined;
    }

    public function isDefended(): bool
    {
        return $this->isDefended;
    }

    public function ruin()
    {
        $this->isRuined = true;
        $this->wreckedIcons = 0;
        Locations::ruin($this);
        Locations::removeDefence($this->id);
    }

    public function unruin()
    {
        $this->isRuined = false;
        $this->isHiddenRuin = false;
        Locations::unruin($this);
    }

    public function isHiddenRuin(): bool
    {
        return $this->isHiddenRuin;
    }

    public function activate(Player $player): void
    {
    }

    /** What its Action does once it is paid for, beyond gaining the bonus */
    public function afterPayment(Player $player): void
    {
    }

    public function postActivation()
    {
    }

    /** What everybody may be sent: a hidden Ruins says nothing about the card it is */
    final public function jsonSerialize(): mixed
    {
        return $this->isHiddenRuin
            ? ['id' => $this->id, 'isRuined' => true, 'isDefended' => false, 'wreckedIcons' => []]
            : $this->getFullData();
    }

    /** The whole card, for whoever may look at its front */
    public function getFullData(): array
    {
        $data = [
            'id' => $this->id,
            'sprite' => Locations::getSprite($this->type),
            'isRuined' => $this->isRuined,
            'name' => $this->name,
            'text' => $this->text,
            'expansion' => Locations::getExpansion($this->type),
            'isDefended' => $this->isDefended,
            'typeCount' => count($this->getPrintedIcons()),
            'wreckedIcons' => $this->getWreckedPositions(),
        ];
        if (!$this->isRuined && $this->activatedTimes > 0) {
            $requirements = $this->getSpendRequirements();
            if (in_array(RESOURCE_DEAL, $requirements)) {
                $requirements = array_values(array_diff($requirements, [RESOURCE_DEAL]));
            }
            $requirementsNames = ResourcesHelper::getResourceNames($requirements);
            $requirementsSingle = $requirementsNames;
            for ($i = 0; $i < $this->activatedTimes - 1; $i++) {
                $requirementsNames = array_merge($requirementsNames, $requirementsSingle);
            }
            $data['resources'] = $requirementsNames;
        }
        return $data;
    }
}
