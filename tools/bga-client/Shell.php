<?php
declare(strict_types=1);

namespace BgaTools\Client;

use Bga\GameFramework\StateType;
use Bga\GameFramework\Table;
use BgaTools\Harness\Db;
use BgaTools\Harness\Harness;
use BgaTools\Harness\Jsonc;

/**
 * The game page, built from the frame BGA serves a live Studio table
 * (`frame.html` of a capture, see capture.mjs; never committed) with the
 * harness's table in it instead of Studio's:
 * - BGA's files load from the local cache, the game's from the repository;
 * - the game's `.tpl`, as BGA renders it into the captured page, is replaced
 *   by the repository's ({@see renderTemplate()});
 * - analytics and the cookie banner go;
 * - the frame runs inside {@see Tableview}, as inside Studio's `/tableview`;
 * - `gameui.completesetup()` gets the harness's gamedatas for `$playerId`,
 *   plus the keys BGA's framework adds to `getAllDatas()` itself;
 * - the preferences are `$playerId`'s own ({@see Prefs}), not the capturing
 *   Studio user's;
 * - BGA's "Go to next table" button, which leads to the Studio lobby, is hidden.
 *
 * See tools/README.md, "The BGA client in a browser".
 */
final class Shell
{
    /** "Display tooltips", which BGA gives every game. The game's own ids are all higher. */
    private const TOOLTIPS_PREF = 200;

    /** The table's last packet when the page was built: live packets start after it. */
    private int $lastPacketId = 0;

    public function __construct(
        private readonly Harness $h,
        private readonly Capture $capture,
        private readonly string $gameName,
        private readonly Prefs $prefs,
    ) {}

    public function page(int $playerId): string
    {
        $html = file_get_contents("{$this->capture->dir}/frame.html");
        $html = $this->rewriteUrls($html);
        $html = $this->dropScripts($html);
        $html = $this->neutralizeConfig($html);
        $html = $this->renderTemplate($html);
        $html = $this->replaceSetup($html, $playerId);
        $html = $this->hideMainSiteButtons($html);

        return $html;
    }

    /**
     * BGA's "Go to next table" button (turn-based tables, `#gotonexttable_wrap`) links to the
     * Studio lobby: no use here. Hidden, not removed: BGA's setup attaches a tooltip and a click
     * handler to it, and its status-bar code sets `display` inline, hence `!important`.
     */
    private function hideMainSiteButtons(string $html): string
    {
        return str_replace('</head>', "<style>#gotonexttable_wrap { display: none !important; }</style>\n</head>", $html);
    }

    private function rewriteUrls(string $html): string
    {
        // Any BGA host: Studio serves from static.studio.boardgamearena.com, production from x.boardgamearena.net
        $bga     = '#https://[a-z0-9.-]*boardgamearena\.(?:com|net)/data/';
        $release = preg_quote($this->capture->release, '#');
        $html    = preg_replace([
            "{$bga}themereleases/current/games/{$this->gameName}/[^/]+/#",
            "{$bga}themereleases/{$release}/#",
            "{$bga}game-libs/#",
            // The loading screen's box art (cached)
            "{$bga}gamemedia/#",
        ], ['/game/', "/bga/{$this->capture->release}/", '/game-libs/', '/gamemedia/'], $html);

        // The main-site frame (answered empty)
        return str_replace('https://studio.boardgamearena.com/blank', '/blank', $html);
    }

    /** Only the scripts the game client needs; the rest talk to the outside world. */
    private function dropScripts(string $html): string
    {
        $drop = ['dataLayer', 'googletagmanager', 'didomi', 'Didomi', 'isArchiveOrTutorialPage', 'preconnect'];

        // Favicons, the share image and Tag Manager's <noscript> fetch from BGA by themselves
        $html = preg_replace('#<link\b[^>]*rel="(?:icon|apple-touch-icon|image_src|manifest|canonical|alternate)"[^>]*>#', '', $html);
        $html = preg_replace('#<noscript>.*?</noscript>#s', '', $html);

        return preg_replace_callback('#<script\b[^>]*>.*?</script>#s', function (array $m) use ($drop): string {
            foreach ($drop as $needle) {
                if (str_contains($m[0], $needle)) {
                    return '';
                }
            }

            return $m[0];
        }, $html);
    }

    private function neutralizeConfig(string $html): string
    {
        $html = preg_replace("#requestToken: '[^']*'#", "requestToken: ''", $html);
        // No websocket to BGA: notifications reach the page another way: tools/bga-client/shim.js.
        $html = preg_replace('#centrifugeConfiguration: \{.*?\},\n#s', "centrifugeConfiguration: {\"endpoints\":[]},\n", $html, 1);
        $html = $this->defaultSounds($html);
        // ... and the websocket client itself is replaced (tools/bga-client/shim.js)
        $html = preg_replace(
            '#(<script[^>]*src="/bga/[^"]*/js/centrifuge\.js"[^>]*>\s*</script>)#',
            '$1<script type="text/javascript" src="/local/shim.js"></script>',
            $html,
            1,
        );

        return $html;
    }

    /**
     * The sounds config is the capturing Studio user's own choice
     * (`"yourturn":"main_Star"`); the capture holds BGA's default files
     * (capture.mjs's ALWAYS). Each sound whose chosen file is not cached
     * plays its default instead, when that one is; anything else stays as
     * it was, and a missing file shows as a 404.
     */
    private function defaultSounds(string $html): string
    {
        return preg_replace_callback('#(sounds: )(\{.*?\})#', function (array $m): string {
            $sounds = json_decode($m[2], true);
            if (!is_array($sounds)) {
                return $m[0];
            }
            $cached = fn(string $name): bool => is_file("{$this->capture->dir}/theme/sound/{$name}.ogg");
            foreach ($sounds as $event => $file) {
                if (!$cached((string) $file) && $cached((string) $event)) {
                    $sounds[$event] = $event;
                }
            }

            return $m[1] . json_encode($sounds, JSON_UNESCAPED_SLASHES);
        }, $html, 1);
    }

    /**
     * A legacy game's view: BGA renders `<game>_<game>.tpl` inside
     * `#game_play_area`, with `{OVERALL_GAME_HEADER}` and `_FOOTER` standing
     * for the page around it. The capture holds it rendered as Studio had it
     * then; this puts the repository's in its place, so an edit shows without
     * a new capture. The `.tpl` has no other variables or blocks.
     */
    private function renderTemplate(string $html): string
    {
        $tpl = file_get_contents("{$this->h->gameDir}/{$this->gameName}_{$this->gameName}.tpl");
        $tpl = str_replace(['{OVERALL_GAME_HEADER}', '{OVERALL_GAME_FOOTER}'], '', $tpl);
        if (preg_match('/\{[A-Z0-9_]+\}|<!-- (?:BEGIN|END) /', $tpl, $m) === 1) {
            throw new \RuntimeException("The .tpl has {$m[0]}, which Shell::renderTemplate() does not fill in");
        }

        $background = '<div id="game_play_area_background"></div>';
        $start      = strpos($html, $background);
        $end        = strpos($html, '</div><!-- game_play_area -->');
        if ($start === false || $end === false || $end < $start) {
            throw new \RuntimeException('No #game_play_area in the captured frame: BGA changed its page');
        }
        $start += strlen($background);

        return substr($html, 0, $start) . "\n{$tpl}\n" . substr($html, $end);
    }

    private function replaceSetup(string $html, int $playerId): string
    {
        $page      = $this->h->loadPage($playerId);
        $gamedatas = $page['gamedatas'] + $this->frameworkDatas($page['args'], $playerId);
        $players   = $gamedatas['players'];
        $name      = (string) ($players[$playerId]['name'] ?? "Player {$playerId}");

        $start = strpos($html, 'globalThis.gameui.completesetup(');
        $end   = strpos($html, "\n", $start);
        // ... then the packets after the page's own reach it (tools/bga-client/shim.js)
        $call  = sprintf(
            'globalThis.gameui.completesetup( %s, %s, %d, %d, "", "0", "", %s, %s ); globalThis.bgaLocal.start(%d, %d);',
            json_encode($this->gameName),
            json_encode($this->gameName),
            $this->capture->tableId,
            $playerId,
            json_encode($gamedatas, JSON_UNESCAPED_SLASHES),
            json_encode($this->playersMeta($players), JSON_UNESCAPED_SLASHES),
            $playerId,
            $this->lastPacketId,
        );
        $html = substr($html, 0, $start) . $call . substr($html, $end);
        $html = $this->replaceGameData($html, $playerId, $gamedatas);
        $html = $this->replaceGuiPrefs($html, $playerId);
        $html = $this->ownImagesOnly($html);

        return preg_replace('#gameui\.current_player_name="[^"]*"#', 'gameui.current_player_name=' . json_encode($name), $html);
    }

    /**
     * `g_img_preload`, the images the client loads up front: those of the
     * capture's game. Only the ones this game has in img/ are kept, so a
     * capture of another game's table loads none of its images (each would
     * be a 404, a console error the browser tests fail on).
     */
    private function ownImagesOnly(string $html): string
    {
        return preg_replace_callback('#(globalThis\.g_img_preload=)(\[.*?\]);#', function (array $m): string {
            $images = array_values(array_filter(
                json_decode($m[2], true) ?: [],
                fn(string $image) => is_file("{$this->h->gameDir}/img/{$image}"),
            ));

            return $m[1] . json_encode($images, JSON_UNESCAPED_SLASHES) . ';';
        }, $html, 1);
    }

    /**
     * `globalThis.bgaGameData`, the newer bootstrap object beside
     * `completesetup()`: its players are the capture's, and some of its
     * links point at BGA.
     */
    private function replaceGameData(string $html, int $playerId, array $gamedatas): string
    {
        $marker = 'globalThis.bgaGameData = ';
        $start  = strpos($html, $marker) + strlen($marker);
        $end    = strpos($html, ";\n", $start);
        $data   = json_decode(substr($html, $start, $end - $start), true, flags: JSON_THROW_ON_ERROR);

        $data['currentPlayerId'] = $playerId;
        $data['playerOrder']     = $gamedatas['playerorder'];
        $data['players']         = array_map(fn(int $id) => [
            'id'    => $id,
            'no'    => (int) $gamedatas['players'][$id]['no'],
            'isBot' => false,
            'score' => (int) ($gamedatas['players'][$id]['score'] ?? 0),
        ], $this->seats($gamedatas['players']));
        $data['expressSwitch']   = ['spectatorId' => 0];
        $data['debugFunctions']  = $this->debugFunctions();
        $data['credits']['publishers'] = [];
        $data = $this->applyPrefs($data, $playerId);

        return substr($html, 0, $start) . json_encode($data, JSON_UNESCAPED_SLASHES) . substr($html, $end);
    }

    /**
     * The debug functions list: this game's `debug_*` methods, in the shape
     * BGA sends, in place of the captured table's. {@see Tableview} offers them.
     */
    public function debugFunctions(): object
    {
        $functions = [];
        foreach ((new \ReflectionClass("{$this->h->gameNamespace}\\Game"))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->getName(), 'debug_')) {
                continue;
            }
            $functions[substr($method->getName(), strlen('debug_'))] = [
                'reload'     => false,
                'parameters' => array_map(fn(\ReflectionParameter $p) => [
                    'name'         => $p->getName(),
                    'type'         => (string) $p->getType(),
                    'optional'     => $p->isOptional(),
                    'defaultValue' => $p->isDefaultValueAvailable() ? $p->getDefaultValue() : null,
                ], $method->getParameters()),
            ];
        }

        // An object even when empty: the client reads it by key
        return (object) $functions;
    }

    /**
     * The game's preferences, from its own gamepreferences.json, not the
     * capture's (a capture of another game's table works too), each at the
     * player's saved value, else its default, as for a new BGA user. BGA's
     * global ones (`globalPreferences`) are the capture's, at the saved value.
     */
    private function applyPrefs(array $data, int $playerId): array
    {
        $saved = $this->prefs->of($playerId);
        // The client reads BGA's own one at setup
        $data['userPreferences'] = array_values(array_filter($data['userPreferences'] ?? [], fn(array $p) => $p['id'] === self::TOOLTIPS_PREF));
        foreach ($this->gamePrefs() as $id => $pref) {
            $options = [];
            foreach (self::prefValues($pref) as $value => $option) {
                $options[] = ['label' => $option['name'], 'value' => $value, 'cssPref' => $option['cssPref'] ?? null];
            }
            $data['userPreferences'][] = [
                'id'      => (int) $id,
                'name'    => $pref['name'],
                'value'   => (int) ($saved[(int) $id] ?? $pref['default'] ?? array_key_first(self::prefValues($pref))),
                'options' => $options,
            ];
        }
        foreach ($data['globalPreferences'] ?? [] as $i => $pref) {
            if (isset($saved[$pref['id']])) {
                $data['globalPreferences'][$i]['value'] = (int) $saved[$pref['id']];
            }
        }

        return $data;
    }

    /**
     * `gameui.prefs`, the older copy of the preferences: what
     * `bga.userPreferences.get()` answers while the game's `setup()` runs,
     * before `bgaGameData`'s copy takes over. gamepreferences.json as it is,
     * each with the value {@see applyPrefs()} gives it.
     */
    private function replaceGuiPrefs(string $html, int $playerId): string
    {
        $marker = 'globalThis.gameui.prefs=';
        $start  = strpos($html, $marker);
        if ($start === false) {
            return $html;
        }
        $start += strlen($marker);
        $end    = strpos($html, ";\n", $start);
        $saved  = $this->prefs->of($playerId);
        $captured = json_decode(substr($html, $start, $end - $start), true, flags: JSON_THROW_ON_ERROR);
        $prefs    = array_filter($captured, fn(int $id) => $id === self::TOOLTIPS_PREF, ARRAY_FILTER_USE_KEY);
        foreach ($this->gamePrefs() as $id => $pref) {
            $value = $saved[(int) $id] ?? $pref['default'] ?? array_key_first(self::prefValues($pref));
            $prefs[$id] = $pref + ['value' => ($pref['generic'] ?? false) ? (int) $value : (string) $value];
        }

        return substr($html, 0, $start) . json_encode($prefs, JSON_UNESCAPED_SLASHES) . substr($html, $end);
    }

    /** @return array<string, array> gamepreferences.json, by id */
    private function gamePrefs(): array
    {
        return Jsonc::decodeFile($this->h->gameDir . '/gamepreferences.json');
    }

    /** @return array<int, array> a preference's values by value: a list (BGA's generic ones) is numbered from 0 */
    private static function prefValues(array $pref): array
    {
        $values = [];
        foreach ($pref['values'] as $value => $option) {
            $values[(int) $value] = $option;
        }

        return $values;
    }

    /** @return list<int> the player ids by `player_no` */
    private function seats(array $players): array
    {
        $seats = array_map(fn(array $p): int => (int) $p['no'], $players);
        asort($seats);

        return array_keys($seats);
    }

    /** What BGA's framework adds to the game's own `getAllDatas()`. */
    private function frameworkDatas(?array $args, int $playerId): array
    {
        return $this->h->read(function (Table $game) use ($args, $playerId): array {
            // 99, BGA's own end of the game, has no state class
            $ended       = $game->gamestate->getCurrentMainStateId() === 99;
            $state       = $ended ? null : $game->gamestate->current();
            $this->lastPacketId = (int) Db::value('SELECT MAX(`gamelog_packet_id`) FROM `gamelog`');
            $activeId    = (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 2');
            // As BGA: turn order, starting with the viewer. The client builds the player panels from it
            $playerOrder = array_map('intval', Db::column('SELECT `player_id` FROM `player` ORDER BY `player_no`'));
            $seat        = array_search($playerId, $playerOrder, true);
            if ($seat !== false) {
                $playerOrder = [...array_slice($playerOrder, $seat), ...array_slice($playerOrder, 0, $seat)];
            }
            $gamestate   = [
                'id'                    => $ended ? 99 : ($state['id'] ?? 1),
                'active_player'         => $activeId,
                'args'                  => $args ?? [],
                'reflexion'             => ['total' => array_fill_keys($playerOrder, 7776000)],
                'updateGameProgression' => 0,
            ];
            if (($state['type'] ?? null) === StateType::MULTIPLE_ACTIVE_PLAYER) {
                $gamestate['multiactive'] = $game->gamestate->getActivePlayerList();
            }

            return [
                'gamestate'               => $gamestate,
                'gamestates'              => $this->gamestates($game),
                'tablespeed'              => '20',
                'game_result_neutralized' => '0',
                'neutralized_player_id'   => '0',
                'playerorder'             => $playerOrder,
                // Where the client starts loading the log on a page load (from the next packet on,
                // as history): a Studio table at its first move had '1' here
                'notifications'           => [
                    'last_packet_id' => (string) (int) Db::value('SELECT MIN(`gamelog_packet_id`) FROM `gamelog`'),
                    'move_nbr'       => (string) Db::value('SELECT `global_value` FROM `global` WHERE `global_id` = 3'),
                ],
            ];
        });
    }

    /**
     * Every state's metadata, as BGA sends it: the client reads names, titles
     * and actions from here. Most states are `states.inc.php` arrays; a
     * `GameState` class's actions are its `#[PossibleAction]` methods.
     */
    private function gamestates(Table $game): array
    {
        $meta = [];
        foreach ($game->gamestate->states() as $id => $state) {
            $actions = $state['possibleactions'];
            if ($state['object'] !== null) {
                foreach ((new \ReflectionClass($state['object']))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                    if (Harness::isPossibleAction($state['object'], $method->getName())) {
                        $actions[] = $method->getName();
                    }
                }
            }
            $meta[$id] = self::stateMeta(
                $state['name'],
                $state['type']->value,
                $state['description'],
                $state['descriptionmyturn'],
                $actions,
                $state['updateGameProgression'],
            );
        }

        return $meta;
    }

    private static function stateMeta(string $name, string $type, string $description, string $myTurn, array $actions, bool $progression): array
    {
        return [
            'name'                  => $name,
            'type'                  => $type,
            'description'           => $description,
            'descriptionmyturn'     => $myTurn,
            'action'                => null,
            'args'                  => null,
            'possibleactions'       => $actions,
            'transitions'           => [],
            'updateGameProgression' => $progression,
            'initialprivate'        => null,
        ];
    }

    /** The last `completesetup()` argument: each player's user profile. */
    private function playersMeta(array $players): array
    {
        $meta = [];
        foreach ($players as $id => $p) {
            $meta[$id] = [
                'user_id'       => (string) $id,
                'status'        => 'online',
                'device'        => 'desktop',
                'language'      => 'en',
                'player_name'   => (string) ($p['name'] ?? $id),
                'grade'         => '3',
                'rank'          => 1300,
                'karma'         => '75',
                'country'       => 'XX',
                'city'          => '',
                'avatar'        => '000000',
                'type'          => 'real',
                'gender'        => null,
                'is_premium'    => true,
                'is_beginner'   => false,
                'languages'     => ['en' => ['id' => 'en', 'level' => '0']],
                'country_infos' => ['name' => '', 'cur' => '', 'code' => 'XX', 'flag_x' => 0, 'flag_y' => 0],
            ];
        }

        return $meta;
    }
}
