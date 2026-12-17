<?php
declare(strict_types=1);

namespace BgaTools\FixtureGame;

use Bga\GameFramework\Actions\CheckAction;
use Bga\GameFramework\Actions\Types\IntArrayParam;
use Bga\GameFramework\Actions\Types\JsonParam;
use Bga\GameFramework\Actions\Types\StringParam;
use Bga\GameFramework\Table;
use Bga\GameFramework\UserException;

/** A made-up legacy game: one method per framework behaviour HarnessTest checks. */
class Game extends Table
{
    public static int $counter = 0;

    public function __construct()
    {
        parent::__construct();
        self::initGameStateLabels(['shown' => 100]);
    }

    public function put(string $name, mixed $value): void
    {
        $this->DbQuery("REPLACE INTO `fixture` (`name`, `value`) VALUES ('{$name}', '" . $this->escapeStringForDB(json_encode($value)) . "')");
    }

    public function get(string $name): mixed
    {
        $raw = $this->getUniqueValueFromDB("SELECT `value` FROM `fixture` WHERE `name` = '{$name}'");

        return $raw === null ? null : json_decode($raw, true);
    }

    public function trace(string $line): void
    {
        $this->put('trace', [...$this->get('trace') ?? [], $line]);
    }

    protected function setupNewGame($players, $options = [])
    {
        foreach (array_keys($players) as $i => $id) {
            $color = $this->getGameinfos()['player_colors'][$i];
            $this->DbQuery("INSERT INTO `player` (`player_id`, `player_name`, `player_color`) VALUES ({$id}, '{$players[$id]['player_name']}', '{$color}')");
        }
        $this->put('preferences', $this->player_preferences);
        $this->bga->playerStats->init('turns', 0, true);
    }

    public function getAllDatas(): array
    {
        return ['me' => (int) $this->getCurrentPlayerId()];
    }

    public function argNoNotify(): array
    {
        return ['_no_notify' => true];
    }

    public function stStart(): void
    {
        $this->gamestate->changeActivePlayer(array_key_first($this->loadPlayersBasicInfos()));
        $this->trace('before jump');
        $this->gamestate->jumpToState(10);
        $this->trace('after jump');
    }

    public function argAsk(): array
    {
        $this->trace('args');

        return ['n' => 7];
    }

    public function stAsk(): void
    {
        $this->gamestate->setAllPlayersMultiactive();
        $this->trace('enter ask');
    }

    public function actDone(): void
    {
        $this->gamestate->setPlayerNonMultiactive((int) $this->getCurrentPlayerId(), '');
    }

    #[CheckAction(false)]
    public function actAnytime(): void
    {
        $this->gamestate->checkPossibleAction('actAnytime');
        $this->put('anytime', (int) $this->getCurrentPlayerId());
    }

    public function actEveryoneOff(): void
    {
        $this->gamestate->setPlayersMultiactive([], '', true);
    }

    public function actFail(): void
    {
        $this->put('failed', true);
        $this->notify->all('failing', '', []);
        throw new UserException('No');
    }

    public function actStatic(): void
    {
        $this->put('counter', ++static::$counter);
    }

    public function actEliminate(): void
    {
        $id = (int) $this->getCurrentPlayerId();
        $before = $this->loadPlayersBasicInfos()[$id]['player_eliminated'];
        $this->DbQuery("UPDATE `player` SET `player_eliminated` = 1 WHERE `player_id` = {$id}");
        $cached = $this->loadPlayersBasicInfos()[$id]['player_eliminated'];
        $this->reloadPlayersBasicInfos();
        $this->put('eliminated', [$before, $cached, $this->loadPlayersBasicInfos()[$id]['player_eliminated']]);
    }

    public function actTyped(
        int $n,
        bool $flag,
        #[IntArrayParam] array $ids,
        #[StringParam(enum: ['a', 'b'])] string $letter,
        #[JsonParam] array $data,
        ?int $optional = null,
    ): void {
        $this->put('typed', [$n, $flag, $ids, $letter, $data, $optional]);
    }

    public function actRoll(): void
    {
        $this->put('rolls', [bga_rand(1, 6), bga_rand(1, 6)]);
    }

    public function actShuffle(): void
    {
        $cards = range(1, 20);
        shuffle($cards);
        $this->put('shuffled', $cards);
    }

    public function actStat(): void
    {
        $this->bga->playerStats->inc('turns', 2, (int) $this->getCurrentPlayerId(), true);
    }

    public function actHandOver(): void
    {
        $this->gamestate->jumpToState(15);
    }

    public function stHandOver(): void
    {
        $this->gamestate->changeActivePlayer($this->getNextPlayerTable()[(int) $this->getActivePlayerId()]);
        $this->gamestate->jumpToState(30);
    }

    public function argTurn(): array
    {
        return ['reloaded' => $this->get('reloaded') ?? false];
    }

    public function actReload(): void
    {
        $this->put('reloaded', true);
        $this->gamestate->reloadState();
    }

    public function actToClass(): void
    {
        $this->gamestate->jumpToState(40);
    }

    public function actEnd(): void
    {
        $this->gamestate->jumpToState(99);
    }

    public function stFinish(): void
    {
        $this->gamestate->jumpToState(99);
    }

    public function actSave(int $value): void
    {
        $this->put('value', $value);
        $this->undoSavepoint();
        $this->put('value', $value + 1);
    }

    public function actSaveAndLeave(): void
    {
        $this->undoSavepoint();
        $this->gamestate->jumpToState(35);
    }

    public function actSaveAndFail(): void
    {
        $this->undoSavepoint();
        throw new UserException('No');
    }

    public function actLeave(): void
    {
        $this->put('value', 100);
        $this->bga->playerStats->inc('turns', 1, (int) $this->getCurrentPlayerId());
        $this->gamestate->jumpToState(35);
    }

    public function actRestore(): void
    {
        $this->undoRestorePoint();
        $this->gamestate->reloadState();
    }

    public function actHandBack(): void
    {
        $this->gamestate->changeActivePlayer($this->getNextPlayerTable()[(int) $this->getActivePlayerId()]);
    }

    public function debug_setValue(string $name, int $value): void
    {
        $this->put($name, $value);
    }
}
