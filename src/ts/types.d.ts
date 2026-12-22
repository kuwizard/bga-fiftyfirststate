// What PHP sends to the client: getAllDatas(), state args and notification args.
// An empty PHP map arrives as [], which reads like an empty object.

/** '' is a Deal in spend requirements, 'multi' is "any main resource or a card". */
type FsResourceName =
    | 'fuel'
    | 'gun'
    | 'iron'
    | 'brick'
    | 'worker'
    | 'arrowGrey'
    | 'arrowRed'
    | 'arrowBlue'
    | 'arrowUni'
    | 'ammo'
    | 'defence'
    | 'devel'
    | 'card'
    | 'score'
    | 'multi'
    | '';

type FsFactionRow = 'production' | 'feature' | 'actions';

type FsLocationAction = 'raze' | 'deal' | 'build';

type FsDevelopResource = 'brick' | 'development' | 'ammo';

/** A PHP array whose keys may have gaps: a list when they run 0..n, an object otherwise. */
type FsPhpArray<T> = T[] | { [key: number]: T };

type FsIdMap<T> = { [id: number]: T };

type FsResourceAmounts = Partial<Record<FsResourceName, number>>;

// ---- Models ----

interface FsLocationText {
    type: string;
    description: string;
    bbonus: string;
    bonusDescription: string;
    mayBeActivated: string;
}

interface FsLocation {
    id: number;
    sprite: number;
    isRuined: boolean;
    name: string;
    text: FsLocationText;
    expansion: number;
    isDefended: boolean;
    /** How many Type icons the card face has, 1 or 2, top to bottom */
    typeCount: number;
    /** Printed Type icon positions that carry a Wreckage token */
    wreckedIcons: number[];
    /** Goods on a storage Location, or what was spent on an activated one */
    resources?: FsResourceName[];
    /** Productions only */
    isOpen?: boolean;
}

interface FsConnection {
    id: number;
    sprite: number;
    name: string;
    text: {
        type: string;
        description: string;
    };
}

interface FsAct {
    spendRequirements: FsResourceName[];
    bonus: FsResourceName[];
}

interface FsFactionColor {
    color: string;
    /** 0-3 */
    faction: number;
    side: number;
}

// bga-framework.d.ts types score as string and PHP sends an int here: read it with Number()
interface FsPlayer extends Player {
    id: number;
    no: number;
    /** 0-3 */
    faction: number;
    factionSide: number;
    resources: Record<Exclude<FsResourceName, 'score' | 'multi' | ''>, number>;
    passed: boolean;
    /** Empty for every player but the viewer */
    hand: FsLocation[];
    locations: Record<FsFactionRow, FsLocation[]>;
    /** Faction action number => what was spent on it */
    usedFactionActions: FsIdMap<FsPhpArray<FsResourceName>>;
    dealsResources: FsResourceAmounts | never[];
    /** Empty for every player but the viewer */
    connections: FsConnection[];
    isFirst: boolean;
}

interface FsGamedatas extends Gamedatas<FsPlayer> {
    /** The value of the "Expansions" table option */
    expansion: number;
    firstPlayerId: number;
    round: number;
    deck: number;
    discard: number;
    discardLastLocation: FsLocation | null;
    /** Red, then blue */
    connections: [FsConnection | null, FsConnection | null];
    lastRound: boolean;
    /** Null unless the table has one player */
    virtualPlayer: FsVirtualPlayer | null;
    /** Null until the final scores of a 1-player table are in */
    soloResult: FsSoloResult | null;
}

interface FsSoloResult {
    playerId: number;
    score: number;
    virtualScore: number;
    won: boolean;
    /** Null for a loss */
    title: string | null;
}

type FsVirtualPlayerPile = 'attack' | 'merchant' | 'development';

/** The solo opponent, whom PHP does not list in `players`: see Panels.addVirtualPlayer() */
interface FsVirtualPlayer {
    /** Always 0 */
    id: number;
    name: string;
    color: string;
    /** The value of the "Solo opponent" table option; for a random faction, that of the one drawn */
    opponent: number;
    /** As a player's, for its board; null: of no faction */
    faction: number | null;
    score: number;
    passed: boolean;
    locations: Record<FsFactionRow, FsLocation[]>;
    /** Cards revealed this round, the first one first */
    piles: Record<FsVirtualPlayerPile, FsLocation[]>;
}

// ---- State args ----

/** A private key replaces the public one of the same name */
type FsWithPrivate<T extends { _private?: object }> = Omit<T, keyof NonNullable<T['_private']>> & NonNullable<T['_private']>;

/** Player id => whether they will play their next turn; only players who have not passed */
type FsWillPlayNextTurn = FsIdMap<boolean>;

interface FsTurnArgs {
    willPlayNextTurn: FsWillPlayNextTurn;
}

interface FsChooseFactionArgs extends FsTurnArgs {
    prodActions: {
        production: FsResourceAmounts;
        order: FsResourceName[];
    }[];
    /** The viewer's preference id => value; absent for a spectator */
    _private?: { [prefId: number]: string };
}

/** Also sent in discardCardsGameStart */
interface FsConfirmTurnEndArgs {
    mayPlaceDefence: boolean | null;
    /** Seconds */
    forceTimer: number | false;
    willPlayNextTurn: FsWillPlayNextTurn | null;
}

interface FsPhaseOneLookoutChooseArgs {
    locations: FsLocation[];
    deckCount: number;
}

interface FsPhaseThreeActionArgs extends FsTurnArgs {
    spendWorkers: boolean;
    factionActions: boolean;
    /** Location id => whether using it draws a card; the active player's copy is in _private */
    locations: FsIdMap<boolean>;
    otherPlayersLocations: FsIdMap<boolean>;
    /** Player id => what their open Productions give */
    otherPlayersResources: FsIdMap<FsResourceName[]>;
    develop: Record<FsDevelopResource, boolean>;
    connectionsToTake: number[];
    connectionsToPlay: number[];
    placeDefence: boolean;
    _private?: {
        locations: FsIdMap<boolean>;
        connectionsToPlay: number[];
        develop: Record<FsDevelopResource, boolean>;
    };
}

interface FsFactionActionsArgs extends FsTurnArgs {
    /** Action number => action; 10 is "spend workers" */
    actions: FsPhpArray<FsAct>;
}

interface FsLocationActionsArgs extends FsTurnArgs {
    id: null;
    actions: never[];
    locationActionsLexemes: Record<FsLocationAction, string>;
    _private?: {
        id: number;
        /** A key per possible action => whether it draws a card */
        actions: Partial<Record<FsLocationAction, boolean>>;
    };
}

interface FsChooseResourceSourceArgs extends FsTurnArgs {
    resourceIcon: FsResourceName;
    resourcesList: FsResourceName[];
    spendText: string;
    sources: {
        faction?: true;
        /** Resource type that may be spent instead */
        joker?: number;
        jokerIcon?: FsResourceName;
        locations?: FsLocation[];
        locationsWithJoker?: FsLocation[];
    };
}

interface FsChooseResourceToStoreArgs extends FsTurnArgs {
    /** The active player's only */
    _private?: FsResourceName[];
}

interface FsDevelopChooseFromHandArgs extends FsTurnArgs {
    possibleHandIds: never[];
    _private?: {
        possibleHandIds: FsIdMap<boolean>;
    };
}

interface FsDevelopChooseDestinationArgs extends FsTurnArgs {
    newLocationId: null;
    possibleDestinations: never[];
    _private?: {
        newLocationId: number;
        possibleDestinations: FsIdMap<boolean>;
    };
}

interface FsOpenProductionOrRazeArgs extends FsTurnArgs {
    locationId: number;
    raze: boolean;
    openProd: boolean;
}

/** PHP sends [] while the Stack has already moved on */
interface FsChoosePlayerToStealArgs {
    players?: {
        playerId: number;
        playerName: string;
        resources: FsResourceName[];
    }[];
    willPlayNextTurn?: FsWillPlayNextTurn;
}

/** PHP sends [] while the Stack has already moved on */
interface FsChooseResourceToStealArgs {
    playerId?: number;
    player_name?: string;
    resources?: FsResourceName[];
    willPlayNextTurn?: FsWillPlayNextTurn;
}

/** chooseResourceToSpend and chooseDealToLose */
interface FsChooseResourceArgs extends FsTurnArgs {
    resources: FsResourceName[];
}

/** activateSecondTime and activateSpendWorkersAgain */
interface FsActivateSecondTimeArgs extends FsTurnArgs {
    locationId: number | null;
}

/** activateProduction and placeDefence: Location id => whether choosing it draws a card */
interface FsChooseLocationArgs extends FsTurnArgs {
    locations: FsIdMap<boolean>;
}

/** Location id => positions of the Type icons that may be picked now: to Wreck, or to take a token off */
interface FsChooseWreckTargetArgs extends FsTurnArgs {
    locations: FsIdMap<number[]>;
    scope: 'own' | 'opponent' | 'any' | 'remove' | null;
    remaining: number;
    source: number | null;
}

/** Location id => positions: of the tokens that may move, and of the Type icons one may move to */
interface FsProductionMoveWreckageArgs extends FsTurnArgs {
    from: FsIdMap<number[]>;
    to: FsIdMap<number[]>;
    source: number | null;
    /** false during the Production phase, where there is no turn to reset */
    inTurn: boolean;
}

/** chooseGain: what may be picked, and the card that gives it */
interface FsChooseGainArgs extends FsTurnArgs {
    resources: FsResourceName[];
    source: number | null;
}

/** keepOneCard: the drawn cards, for the player who drew them */
interface FsKeepOneCardArgs extends FsTurnArgs {
    locations: never[];
    _private?: {
        locations: FsLocation[];
    };
}

/** chooseCardToRuin: the hand, and the card that asks */
interface FsChooseCardToRuinArgs extends FsTurnArgs {
    possibleHandIds: never[];
    source: number | null;
    _private?: {
        possibleHandIds: FsIdMap<boolean>;
    };
}

interface FsStateArgs {
    keepOneCard: FsKeepOneCardArgs;
    chooseCardToRuin: FsChooseCardToRuinArgs;
    chooseGain: FsChooseGainArgs;
    productionMoveWreckage: FsProductionMoveWreckageArgs;
    chooseWreckTarget: FsChooseWreckTargetArgs;
    chooseFaction: FsChooseFactionArgs;
    discardCardsGameStart: FsConfirmTurnEndArgs;
    phaseOneLookoutChoose: FsPhaseOneLookoutChooseArgs;
    phaseThreeAction: FsPhaseThreeActionArgs;
    spendWorkers: null;
    factionActions: FsFactionActionsArgs;
    locationActions: FsLocationActionsArgs;
    discardLocationForResources: null;
    chooseResourceSource: FsChooseResourceSourceArgs;
    chooseResourceToStore: FsChooseResourceToStoreArgs;
    developChooseFromHand: FsDevelopChooseFromHandArgs;
    developChooseDestination: FsDevelopChooseDestinationArgs;
    openProductionOrRaze: FsOpenProductionOrRazeArgs;
    choosePlayerToSteal: FsChoosePlayerToStealArgs;
    chooseResourceToSteal: FsChooseResourceToStealArgs;
    chooseResourceToSpend: FsChooseResourceArgs;
    chooseDealToLose: FsChooseResourceArgs;
    activateSecondTime: FsActivateSecondTimeArgs;
    activateSpendWorkersAgain: FsActivateSecondTimeArgs;
    activateProduction: FsChooseLocationArgs;
    placeDefence: FsChooseLocationArgs;
    confirmTurnEnd: FsConfirmTurnEndArgs;
    studioGameOver: null;
}

// ---- Notification args ----

interface FsPlayerNotifArgs {
    player_id: number;
    player_name: string;
}

interface FsVictimNotifArgs {
    victim_id: number;
    victim_name: string;
}

interface FsResourcesChangedArgs extends FsPlayerNotifArgs {
    /** New totals of the resources that changed */
    resources: FsResourceAmounts;
}

interface FsResourcesLocationChangedArgs extends FsPlayerNotifArgs {
    locationId: number;
    resourceName: FsResourceName;
}

/** Sent to the drawing player only */
interface FsLocationsDrawnArgs extends FsPlayerNotifArgs {
    /** Position in hand => Location */
    new: FsPhpArray<FsLocation>;
    disableAnimation: boolean;
}

interface FsDeckChangedArgs {
    deckCount: number;
}

interface FsLocationPickedArgs extends FsPlayerNotifArgs {
    newPosition: number;
    source: string;
    location: FsLocation;
    locationName: string;
}

/** To the owner only */
interface FsCardKeptArgs extends FsPlayerNotifArgs {
    newPosition: number;
    location: FsLocation;
}

/** To the owner only, before ruinsAdded: the hand card that becomes those Ruins */
interface FsHandCardRuinedArgs extends FsPlayerNotifArgs {
    handId: number;
    ruins: FsLocation;
}

interface FsRuinsAddedArgs extends FsPlayerNotifArgs {
    ruinsId: number;
}

interface FsVirtualPlayerGetsLocationArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    factionRow: FsFactionRow;
    source: 'lookout' | 'deck';
    deckCount: number;
}

interface FsResourcesSpentFactionArgs extends FsPlayerNotifArgs {
    /** Faction action number */
    order: number;
    resources: FsResourceName[];
}

interface FsLocationBuiltArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    /** The Location developed over */
    location2: FsLocation | null;
    locationName2?: string;
    factionRow: FsFactionRow;
    factionRowName: string;
    spendList: FsResourceName[];
    resourcesList: FsResourceName[] | null;
}

interface FsLocationDealMadeArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    spendList: FsResourceName[];
    resource: FsResourceName;
    resourcesList: FsResourceName[];
}

/** A discard, or a raze from hand */
interface FsLocationDiscardedArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    newDiscardCount: number;
    /** Discard only */
    discardResources?: boolean;
    /** Raze only */
    spendList?: FsResourceName[];
    /** Raze only */
    resourcesList?: FsResourceName[];
    /** Raze from the Virtual Player's State only */
    victim_id?: number;
    victim_name?: string;
}

interface FsResourcesPlacedOnLocationArgs extends FsPlayerNotifArgs {
    id: number;
    resources: FsResourceName[];
    resourcesList: FsResourceName[];
    /** Set for a building bonus only */
    location: FsLocation | null;
    locationName: string | null;
}

interface FsLocationRuinedArgs extends FsPlayerNotifArgs, FsVictimNotifArgs {
    location: FsLocation;
    locationName: string;
    spendList: FsResourceName[];
    resourcesList: FsResourceName[];
    /** The owner's bonus */
    resourcesList2: FsResourceName[];
}

interface FsConnectionTakenArgs extends FsPlayerNotifArgs {
    id: number;
    deckName: string;
    spendList: FsResourceName[];
}

interface FsVirtualPlayerClaimsConnectionArgs extends FsPlayerNotifArgs {
    id: number;
    deckName: string;
    resourcesList: FsResourceName[];
    /** Its new total */
    score: number;
}

interface FsVirtualPlayerRevealsCardArgs extends FsPlayerNotifArgs {
    /** Of an attack, a Merchant Attack or a Rebuild */
    location: FsLocation;
    locationName: string;
    pile: FsVirtualPlayerPile;
    attempt: number;
    maxAttempts: number;
    deckCount: number;
}

interface FsVirtualPlayerRazesArgs extends FsPlayerNotifArgs, FsVictimNotifArgs {
    location: FsLocation;
    locationName: string;
    resourcesList: FsResourceName[];
    /** The owner's bonus */
    resourcesList2: FsResourceName[];
    /** The Virtual Player's new total */
    score: number;
}

interface FsShieldDiscardedArgs extends FsResourcesLocationChangedArgs {
    location: FsLocation;
    locationName: string;
    spendList: FsResourceName[];
}

interface FsVirtualPlayerDiscardsPileArgs {
    player_id: number;
    /** The card that ends up on top */
    location: FsLocation;
    newDiscardCount: number;
}

interface FsConnectionPlayedArgs extends FsPlayerNotifArgs {
    id: number;
    spendList: FsResourceName[];
    resourcesList: FsResourceName[];
}

interface FsConnectionDiscardedArgs extends FsPlayerNotifArgs {
    id: number;
}

interface FsNewConnectionsArgs {
    connections: FsConnection[];
}

interface FsPlayerGotResourcesFromStorageArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    /** Amounts gained, not totals */
    resources: FsResourceAmounts;
}

interface FsLastRoundArgs extends FsPlayerNotifArgs {
    scoreIcon: string;
}

interface FsRoundChangedArgs {
    round: number;
}

interface FsDealDiscardedArgs extends FsPlayerNotifArgs {
    discarded: FsLocation;
    /** Merchant Attack only, for its log line: the same card and its Deal */
    location?: FsLocation;
    locationName?: string;
    resourcesList?: FsResourceName[];
    newDiscardCount: number;
    resourceRemoved: FsResourceName;
}

interface FsLocationsReshuffleArgs {
    deckCount: number;
    discardCount: number;
}

/** Log line only: which fields come depends on the sentence */
interface FsMessageArgs {
    player_id?: number;
    player_name?: string;
    victim?: null;
    victim_id?: number;
    victim_name?: string;
    location?: FsLocation;
    locationName?: string;
    from?: string;
    spendList?: FsResourceName[];
    resourcesList?: FsResourceName[];
    dealResource?: FsResourceName[] | null;
    target?: FsWreckTargetLog;
    target2?: FsWreckTargetLog;
}

interface FsSoloResultArgs extends FsPlayerNotifArgs {
    victim_id: number;
    victim_name: string;
    score: number;
    virtualScore: number;
    title: string | null;
    result: FsSoloResult;
}

interface FsEndOfGameVPGainedArgs extends FsPlayerNotifArgs {
    amount: number;
    total: number;
    resourcesList: FsResourceName[];
}

interface FsPlayerPhaseTwoProductionArgs extends FsPlayerNotifArgs {
    resourcesList: FsResourceName[];
}

/** Player id => their faction */
type FsApplyFactionsArgs = FsIdMap<FsFactionColor>;

interface FsLocationDefendedArgs extends FsPlayerNotifArgs {
    location: FsLocation;
    locationName: string;
    spendList: FsResourceName[];
}

/** A log inside a log line: the card, after its owner's name if it is an opponent's */
interface FsWreckTargetLog {
    log: string;
    args: Partial<FsVictimNotifArgs> & { location: FsLocation; locationName: string };
}

interface FsLocationWreckedArgs extends FsPlayerNotifArgs {
    ownerId: number;
    locationId: number;
    /** Of the Wrecked icon, among the printed ones */
    position: number;
    location: FsLocation;
    locationName: string;
    typeIcon: string;
    target: FsWreckTargetLog;
}

interface FsWreckageRemovedArgs extends FsPlayerNotifArgs {
    /** As it is after the removal */
    location: FsLocation;
}

interface FsWreckageMovedArgs extends FsPlayerNotifArgs {
    /** Where the token left, as it is after the move */
    location: FsLocation;
    /** Where it arrived, likewise */
    location2: FsLocation;
    target: FsWreckTargetLog;
    target2: FsWreckTargetLog;
}

/** Sent to that player only */
interface FsPassStatusChangedArgs {
    status: boolean;
}

/** Notification name => args */
interface FsNotifications {
    resourcesChanged: FsResourcesChangedArgs;
    wreckageRemoved: FsWreckageRemovedArgs;
    wreckageMoved: FsWreckageMovedArgs;
    resourcesLocationChanged: FsResourcesLocationChangedArgs;
    locationsDrawn: FsLocationsDrawnArgs;
    cardKept: FsCardKeptArgs;
    handCardRuined: FsHandCardRuinedArgs;
    ruinsAdded: FsRuinsAddedArgs;
    deckChanged: FsDeckChangedArgs;
    locationPicked: FsLocationPickedArgs;
    virtualPlayerGetsLocation: FsVirtualPlayerGetsLocationArgs;
    resourcesSpentFaction: FsResourcesSpentFactionArgs;
    locationBuilt: FsLocationBuiltArgs;
    locationDealMade: FsLocationDealMadeArgs;
    locationDiscarded: FsLocationDiscardedArgs;
    resourcesPlacedOnLocation: FsResourcesPlacedOnLocationArgs;
    locationRuined: FsLocationRuinedArgs;
    connectionTaken: FsConnectionTakenArgs;
    virtualPlayerClaimsConnection: FsVirtualPlayerClaimsConnectionArgs;
    virtualPlayerRevealsCard: FsVirtualPlayerRevealsCardArgs;
    virtualPlayerRazes: FsVirtualPlayerRazesArgs;
    shieldDiscarded: FsShieldDiscardedArgs;
    virtualPlayerDiscardsPile: FsVirtualPlayerDiscardsPileArgs;
    connectionPlayed: FsConnectionPlayedArgs;
    connectionDiscarded: FsConnectionDiscardedArgs;
    newConnections: FsNewConnectionsArgs;
    playerPassed: FsPlayerNotifArgs;
    playerGotResourcesFromStorage: FsPlayerGotResourcesFromStorageArgs;
    playersResetAllResources: never[];
    lastRound: FsLastRoundArgs;
    removeLastRound: never[];
    roundChanged: FsRoundChangedArgs;
    dealDiscarded: FsDealDiscardedArgs;
    locationsReshuffle: FsLocationsReshuffleArgs;
    studioReload: never[];
    message: FsMessageArgs;
    endOfGameVPGained: FsEndOfGameVPGainedArgs;
    soloResult: FsSoloResultArgs;
    playerPhaseTwoProduction: FsPlayerPhaseTwoProductionArgs;
    firstPlayerChanged: FsPlayerNotifArgs;
    applyFactions: FsApplyFactionsArgs;
    locationDefended: FsLocationDefendedArgs;
    locationWrecked: FsLocationWreckedArgs;
    passStatusChanged: FsPassStatusChangedArgs;
}

// ---- Client ----

type FsBga = Bga<FsPlayer, FsGamedatas>;

// bga-framework.d.ts leaves out the hook dojo calls when an animation finishes
interface DojoAnimation {
    onEnd: (...args: unknown[]) => void;
}

// bga-framework.d.ts leaves this out: the tooltips made by addTooltipHtml(), by element id
interface GameGui<P extends Player = Player, G extends Gamedatas<P> = Gamedatas<P>> {
    tooltips: { [id: string]: { open(element: Element): void; close(): void } };
}

interface FsSlideOptions {
    duration?: number;
    delay?: number;
    destroy?: boolean;
    attach?: boolean;
    changeParent?: boolean;
    pos?: { x: number; y: number } | null;
    className?: string;
    from?: HTMLElement | null;
    clearPos?: boolean;
    phantom?: boolean;
    phantomStart?: boolean;
    phantomEnd?: boolean;
    targetPos?: number | 'first' | 'last';
    /** A Location: turns face up (out of the deck) or face down (into Ruins) on the way */
    turn?: 'up' | 'down' | null;
}

/** A Location as drawn; a face-down or empty card has no id of its own */
type FsLocationView = Partial<FsLocation>;

/** Location id => whether choosing it draws a card; [] allows none */
type FsAllowedLocations = FsIdMap<boolean> | never[];
