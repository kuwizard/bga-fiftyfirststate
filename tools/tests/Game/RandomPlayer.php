<?php
declare(strict_types=1);

namespace BgaTools\Tests\Game;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Picks one of the moves the client offers: what `src/ts/States/*.ts` makes clickable or puts a
 * button for, read from the same state args and gamedatas the browser gets. A move offered here and
 * refused by the server is a game finding.
 */
final class RandomPlayer
{
    public const PLAYED = [
        'actActionPass',
        'actActivateAgain',
        'actActivateLocation',
        'actActivateProduction',
        'actCancelPassNextTurn',
        'actChangedMind',
        'actChooseCardLookout',
        'actChooseCardToRuin',
        'actChooseDeal',
        'actChooseFactionsPreferences',
        'actChooseGain',
        'actChoosePlayerAndResourceToSteal',
        'actChoosePlayerToSteal',
        'actChooseResourceToSpend',
        'actChooseResourceToSteal',
        'actChooseResourceToStore',
        'actChooseSource',
        'actChooseWreckTarget',
        'actConfirmTurnEnd',
        'actDevelop',
        'actDevelopChooseDestination',
        'actDevelopChooseFromHand',
        'actDiscardCardsGameStart',
        'actDiscardConnection',
        'actDiscardLocation',
        'actDoNotActivateAgain',
        'actEnableFactionActions',
        'actEnablePlaceDefenceState',
        'actFactionAct',
        'actGainResourceForWorkers',
        'actIDontCare',
        'actKeepCard',
        'actLocationBuild',
        'actLocationDeal',
        'actLocationRaze',
        'actMoveWreckage',
        'actPassMoveWreckage',
        'actOptionOpenProduction',
        'actOptionRaze',
        'actPassNextTurn',
        'actPassStoringResource',
        'actPlaceDefence',
        'actPlayConnection',
        'actResetTurn',
        'actSpendWorkers',
        'actTakeConnection',
        'actUndo',
        'actUseLocation',
        'actUseOpenProduction',
        'actUseOtherPlayerLocation',
    ];

    /** @var array<string, string> action => why the bot never sends it */
    public const NOT_PLAYED = [
        'actChangePreference' => 'a no-op',
    ];

    /** How often Undo or Reset turn is taken when there is something else to do. */
    private const UNDO_CHANCE = 0.05;
    /** How often a player who is not to move clicks what is offered to them. */
    private const OUT_OF_TURN_CHANCE = 0.05;
    /** Keeps the bot's numbers apart from the game's, which come from the same seed. */
    private const SEED_MASK = 0x5EED_B075;

    private readonly Randomizer $random;

    public function __construct(int $seed)
    {
        $this->random = new Randomizer(new Mt19937($seed ^ self::SEED_MASK));
    }

    /**
     * Whose page the next move is picked from: now and then a player who is not to move.
     *
     * @param list<int> $active
     * @param list<int> $players
     */
    public function actor(array $active, array $players): int
    {
        $others = array_values(array_diff($players, $active));
        if ($others !== [] && $this->chance(self::OUT_OF_TURN_CHANCE)) {
            return $this->pick($others);
        }

        return $this->pick($active);
    }

    /**
     * That player's move, from their own page.
     *
     * @param array{gamedatas: array, args: ?array} $page
     * @return ?array{action: string, args: array<string, mixed>} null: not to move, and offered nothing
     */
    public function next(string $state, int $pId, bool $isActive, array $page): ?array
    {
        if ($isActive) {
            return $this->move($state, $pId, $page['gamedatas'], $page['args']);
        }
        $offered = $this->outOfTurn($state, $pId, $page['args']);

        return $offered === [] ? null : $this->pick($offered);
    }

    /** @return list<array{action: string, args: array<string, mixed>}> */
    private function outOfTurn(string $state, int $pId, ?array $args): array
    {
        $moves = [];
        if ($state === 'chooseFaction') {
            $moves[] = $this->offer('actChangedMind');
        }
        $status = $args['willPlayNextTurn'][$pId] ?? null;
        if ($status !== null) {
            $moves[] = $this->offer($status ? 'actPassNextTurn' : 'actCancelPassNextTurn');
        }

        return $moves;
    }

    /** @return array{action: string, args: array<string, mixed>} */
    private function move(string $state, int $pId, array $gamedatas, ?array $args): array
    {
        $args = array_merge($args ?? [], $args['_private'] ?? []);
        $me = $gamedatas['players'][$pId];
        $hand = array_column($me['hand'], 'id');
        $handConnections = array_column($me['connections'], 'id');
        $board = $this->boardIds($me);
        $moves = [];
        $undo = null;

        switch ($state) {
            case 'chooseFaction':
                $moves[] = $this->offer('actChooseFactionsPreferences', [
                    'factions' => implode(';', $this->random->shuffleArray([1, 2, 3, 4])),
                    'sides' => implode(';', array_map(fn() => $this->random->getInt(1, 2), range(1, 4))),
                ]);
                $moves[] = $this->offer('actIDontCare');
                break;
            case 'discardCardsGameStart':
                $two = array_slice($this->random->shuffleArray($hand), 0, 2);
                $moves[] = $this->offer('actDiscardCardsGameStart', ['locationsIds' => implode(';', $two)]);
                break;
            case 'phaseOneLookoutChoose':
                foreach ($args['locations'] as $location) {
                    $moves[] = $this->offer('actChooseCardLookout', ['id' => $location['id']]);
                }
                break;
            case 'phaseThreeAction':
                $moves = $this->actionMenu($pId, $gamedatas, $args);
                break;
            case 'spendWorkers':
                foreach (['fuel', 'gun', 'iron', 'brick', 'card'] as $resource) {
                    $moves[] = $this->offer('actGainResourceForWorkers', ['resourceName' => $resource]);
                }
                $undo = 'actResetTurn';
                break;
            case 'factionActions':
                foreach ($args['actions'] as $id => $action) {
                    $moves[] = in_array('multi', $action['bonus'], true)
                        ? $this->offer('actSpendWorkers')
                        : $this->offer('actFactionAct', ['id' => $id]);
                }
                $undo = 'actUndo';
                break;
            case 'locationActions':
                foreach (array_keys($args['locationActionsLexemes']) as $name) {
                    if (array_key_exists($name, $args['actions'])) {
                        $moves[] = $this->offer('actLocation' . ucfirst($name));
                    }
                }
                $undo = 'actUndo';
                break;
            case 'discardLocationForResources':
                foreach ($hand as $id) {
                    $moves[] = $this->offer('actDiscardLocation', ['id' => $id]);
                }
                foreach ($handConnections as $id) {
                    $moves[] = $this->offer('actDiscardConnection', ['id' => $id]);
                }
                break;
            case 'chooseResourceSource':
                $sources = $args['sources'];
                $ids = [
                    ...array_column($sources['locations'] ?? [], 'id'),
                    ...array_column($sources['locationsWithJoker'] ?? [], 'id'),
                ];
                if (!empty($sources['faction'])) {
                    $ids[] = 0;
                }
                if (!empty($sources['joker'])) {
                    $ids[] = $sources['joker'];
                }
                foreach ($ids as $id) {
                    $moves[] = $this->offer('actChooseSource', ['id' => $id]);
                }
                $undo = 'actResetTurn';
                break;
            case 'chooseResourceToStore':
                foreach ($args['_private'] ?? [] as $resource) {
                    $moves[] = $this->offer('actChooseResourceToStore', ['resourceName' => $resource]);
                }
                $moves[] = $this->offer('actPassStoringResource');
                $undo = 'actResetTurn';
                break;
            case 'developChooseFromHand':
                foreach (array_intersect($hand, array_keys($args['possibleHandIds'])) as $id) {
                    $moves[] = $this->offer('actDevelopChooseFromHand', ['id' => $id]);
                }
                $undo = 'actUndo';
                break;
            case 'developChooseDestination':
                foreach (array_intersect($board, array_keys($args['possibleDestinations'])) as $id) {
                    $moves[] = $this->offer('actDevelopChooseDestination', ['id' => $id]);
                }
                $undo = 'actUndo';
                break;
            case 'openProductionOrRaze':
                $moves[] = $this->offer('actOptionOpenProduction');
                $moves[] = $this->offer('actOptionRaze');
                $undo = 'actUndo';
                break;
            case 'choosePlayerToSteal':
                foreach ($args['players'] as $victim) {
                    $moves[] = $this->offer('actChoosePlayerToSteal', ['pId' => $victim['playerId']]);
                    foreach ($victim['resources'] as $resource) {
                        $moves[] = $this->offer(
                            'actChoosePlayerAndResourceToSteal',
                            ['resource' => $resource, 'pId' => $victim['playerId']],
                        );
                    }
                }
                $undo = 'actUndo';
                break;
            case 'chooseResourceToSteal':
                foreach ($args['resources'] as $resource) {
                    $moves[] = $this->offer('actChooseResourceToSteal', ['resourceName' => $resource]);
                }
                $undo = 'actUndo';
                break;
            case 'chooseDealToLose':
                foreach ($args['resources'] as $resource) {
                    $moves[] = $this->offer('actChooseDeal', ['resourceName' => $resource]);
                }
                $undo = 'actUndo';
                break;
            case 'chooseResourceToSpend':
                foreach ($args['resources'] as $resource) {
                    $moves[] = $this->offer('actChooseResourceToSpend', ['resourceName' => $resource]);
                }
                break;
            case 'activateSecondTime':
            case 'activateSpendWorkersAgain':
                $moves[] = $this->offer('actActivateAgain');
                $moves[] = $this->offer('actDoNotActivateAgain');
                break;
            case 'activateProduction':
                foreach (array_intersect($board, array_keys($args['locations'])) as $id) {
                    $moves[] = $this->offer('actActivateProduction', ['id' => $id]);
                }
                $undo = 'actUndo';
                break;
            case 'placeDefence':
                foreach (array_intersect($board, array_keys($args['locations'])) as $id) {
                    $moves[] = $this->offer('actPlaceDefence', ['id' => $id]);
                }
                $undo = 'actUndo';
                break;
            case 'chooseWreckTarget':
                foreach ($args['locations'] as $id => $positions) {
                    foreach ($positions as $position) {
                        $moves[] = $this->offer('actChooseWreckTarget', ['locationId' => $id, 'position' => $position]);
                    }
                }
                $undo = 'actResetTurn';
                break;
            case 'keepOneCard':
                foreach ($args['_private']['locations'] as $location) {
                    $moves[] = $this->offer('actKeepCard', ['id' => $location['id']]);
                }
                break;
            case 'chooseCardToRuin':
                foreach (array_keys($args['_private']['possibleHandIds']) as $id) {
                    $moves[] = $this->offer('actChooseCardToRuin', ['id' => $id]);
                }
                $undo = 'actResetTurn';
                break;
            case 'chooseGain':
                foreach ($args['resources'] as $resource) {
                    $moves[] = $this->offer('actChooseGain', ['resourceName' => $resource]);
                }
                $undo = 'actResetTurn';
                break;
            case 'productionMoveWreckage':
                $moves[] = $this->offer('actPassMoveWreckage');
                foreach ($args['from'] as $fromId => $fromPositions) {
                    foreach ($args['to'] as $toId => $toPositions) {
                        if ($fromId !== $toId) {
                            $moves[] = $this->offer('actMoveWreckage', [
                                'fromId' => $fromId,
                                'fromPosition' => $this->pick($fromPositions),
                                'toId' => $toId,
                                'toPosition' => $this->pick($toPositions),
                            ]);
                        }
                    }
                }
                $undo = $args['inTurn'] ? 'actResetTurn' : null;
                break;
            case 'confirmTurnEnd':
                $moves[] = $this->offer('actConfirmTurnEnd');
                if ($args['mayPlaceDefence']) {
                    $moves[] = $this->offer('actEnablePlaceDefenceState');
                }
                $undo = 'actResetTurn';
                break;
            default:
                throw new \LogicException("The bot has no moves for state {$state}");
        }

        if ($undo !== null && ($moves === [] || $this->chance(self::UNDO_CHANCE))) {
            return $this->offer($undo);
        }
        if ($moves === []) {
            throw new \LogicException("The client offers player {$pId} nothing in state {$state}");
        }

        return $this->pick($moves);
    }

    /** @return list<array{action: string, args: array<string, mixed>}> */
    private function actionMenu(int $pId, array $gamedatas, array $args): array
    {
        $me = $gamedatas['players'][$pId];
        $hand = array_column($me['hand'], 'id');
        $moves = [$this->offer('actActionPass')];

        if ($args['spendWorkers']) {
            $moves[] = $this->offer('actSpendWorkers');
        }
        if ($args['factionActions']) {
            $moves[] = $this->offer('actEnableFactionActions', ['combined' => false]);
        }
        if ($args['factionActions'] || $args['spendWorkers']) {
            $moves[] = $this->offer('actEnableFactionActions', ['combined' => true]);
        }
        $onDisplay = array_column(array_filter($gamedatas['connections']), 'id');
        foreach (array_intersect($onDisplay, $args['connectionsToTake']) as $id) {
            $moves[] = $this->offer('actTakeConnection', ['id' => $id]);
        }
        foreach (array_intersect(array_column($me['connections'], 'id'), $args['connectionsToPlay']) as $id) {
            $moves[] = $this->offer('actPlayConnection', ['id' => $id]);
        }
        $playable = array_keys($args['locations']);
        foreach (array_intersect($hand, $playable) as $id) {
            $moves[] = $this->offer('actUseLocation', ['id' => $id]);
        }
        foreach (array_intersect($this->boardIds($me), $playable) as $id) {
            $moves[] = $this->offer('actActivateLocation', ['id' => $id]);
        }
        foreach ($gamedatas['players'] as $otherId => $other) {
            if ((int) $otherId === $pId) {
                continue;
            }
            foreach (array_intersect($this->boardIds($other), array_keys($args['otherPlayersLocations'])) as $id) {
                $moves[] = $this->offer('actUseOtherPlayerLocation', ['id' => $id]);
            }
        }
        if ($gamedatas['virtualPlayer'] !== null) {
            foreach (array_intersect($this->boardIds($gamedatas['virtualPlayer']), array_keys($args['otherPlayersLocations'])) as $id) {
                $moves[] = $this->offer('actUseOtherPlayerLocation', ['id' => $id]);
            }
        }
        foreach ($args['otherPlayersResources'] as $victimId => $resources) {
            foreach ($resources as $resource) {
                $moves[] = $this->offer('actUseOpenProduction', ['resourceName' => $resource, 'pId' => $victimId]);
            }
        }
        foreach (['brick' => 'brick', 'development' => 'devel', 'ammo' => 'ammo'] as $flag => $name) {
            if ($args['develop'][$flag]) {
                $moves[] = $this->offer('actDevelop', ['resourceName' => $name]);
            }
        }
        if ($args['placeDefence']) {
            $moves[] = $this->offer('actEnablePlaceDefenceState');
        }

        return $moves;
    }

    /** @return list<int> the Locations on a player's faction board, or the Virtual Player's */
    private function boardIds(array $player): array
    {
        return array_column(array_merge(...array_values($player['locations'])), 'id');
    }

    /** @return array{action: string, args: array<string, mixed>} */
    private function offer(string $action, array $args = []): array
    {
        return ['action' => $action, 'args' => $args];
    }

    private function chance(float $probability): bool
    {
        return $this->random->getInt(1, 1000) <= $probability * 1000;
    }

    private function pick(array $from): mixed
    {
        return $from[$this->random->getInt(0, count($from) - 1)];
    }
}
