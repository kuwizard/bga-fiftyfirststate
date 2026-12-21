<?php

declare(strict_types=1);

namespace Bga\Games\Fiftyfirststate\Rules;

use Bga\Games\Fiftyfirststate\States\ChooseWreckTarget;
use Bga\Games\Fiftyfirststate\States\CreateResourceSourceMap;

/**
 * `then` in the atom of {@see ChooseWreckTarget}: the {@see CreateResourceSourceMap} atom that gives
 * what the card gains after its last Wreck.
 */
final class AfterWrecks
{
    /**
     * @param int[] $bonus
     * @param array|null $processed what was spent; null for a Building Bonus
     * @param list<array{int, int, int}> $wrecked owner id, Location id and icon position of each pick made
     */
    private function __construct(
        public readonly ?int $activatorId,
        public readonly array $bonus,
        public readonly ?array $processed = null,
        public readonly array $wrecked = [],
    ) {
    }

    /** @param int[] $bonus */
    public static function afterAction(int $activatorId, array $bonus, array $processed): self
    {
        return new self($activatorId, $bonus, $processed);
    }

    /** @param int[] $bonus */
    public static function afterBuilding(array $bonus): self
    {
        return new self(null, $bonus);
    }

    public static function fromAtom(array $atom): self
    {
        return new self(
            $atom['activatorId'] ?? null,
            $atom['bonus'],
            $atom['processed'] ?? null,
            $atom['wrecked'] ?? [],
        );
    }

    public function toAtom(): array
    {
        $atom = ['spend' => [], 'bonus' => $this->bonus, 'activatorId' => $this->activatorId];
        if ($this->processed !== null) {
            $atom['processed'] = $this->processed;
        }
        if ($this->wrecked !== []) {
            $atom['wrecked'] = $this->wrecked;
        }

        return $atom;
    }

    /** An Action reports its picks in one line with the payment and the gain; a Building Bonus logs each Wreck. */
    public function hasCardLine(): bool
    {
        return $this->activatorId !== null;
    }

    public function withPick(int $ownerId, int $locationId, int $position): self
    {
        return new self(
            $this->activatorId,
            $this->bonus,
            $this->processed,
            [...$this->wrecked, [$ownerId, $locationId, $position]],
        );
    }
}
