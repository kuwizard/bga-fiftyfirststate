<?php

namespace Bga\Games\Fiftyfirststate\Models;

use Bga\Games\Fiftyfirststate\Managers\Connections;

class Connection implements \JsonSerializable
{
    protected ?int $id;
    protected ?string $type;
    protected string $name;
    protected Act $action;
    protected int $copies;
    protected array $text;

    public function __construct($params = [])
    {
        if (isset($params['connection_id'])) {
            $params['id'] = $params['connection_id'];
        }
        $this->id = isset($params['id']) ? (int) $params['id'] : null;
        $this->type = $params['type'] ?? null;
        $this->text = [
            TEXT_TYPE => clienttranslate('INSTANT'),
            TEXT_DESCRIPTION => '',
        ];
    }

    public function getId(): int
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

    /** @return int[] */
    public function getSpendRequirements(): array
    {
        return $this->action->getSpendRequirements();
    }

    public function getBonusUi()
    {
        return $this->action->getBonusUi();
    }

    public function activate()
    {
        $this->action->activate(null);
        Connections::discard($this->id);
    }

    public function jsonSerialize(): mixed
    {
        return [
            'id' => $this->id,
            'sprite' => Connections::getSprite($this->type),
            'name' => $this->name,
            'text' => $this->text,
        ];
    }
}
