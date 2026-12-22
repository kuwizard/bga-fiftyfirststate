import { Actions } from './actions.js';
import { initAnimationSpeed, PREFERENCE_ANIMATION_SPEED, setAnimationSpeed, wait } from './anim.js';
import { Board } from './board.js';
import { debug } from './debug.js';
import { skipOtherExpansionsImages } from './expansions.js';
import { FactionBoards } from './factionBoard.js';
import { FactionChooser } from './factionChooser.js';
import { Hand } from './hand.js';
import { formatLog } from './logFormat.js';
import { Model } from './model.js';
import { Panels } from './playerPanels.js';
import { Selection } from './selection.js';
import { Tooltips } from './tooltips.js';
import { ChooseFaction } from './States/ChooseFaction.js';
import { DiscardCardsGameStart } from './States/DiscardCardsGameStart.js';
import { PhaseOneLookoutChoose } from './States/PhaseOneLookoutChoose.js';
import { PhaseTwoProduction } from './States/PhaseTwoProduction.js';
import { PhaseThreeAction } from './States/PhaseThreeAction.js';
import { SpendWorkers } from './States/SpendWorkers.js';
import { FactionActions } from './States/FactionActions.js';
import { LocationActions } from './States/LocationActions.js';
import { DiscardLocationForResources } from './States/DiscardLocationForResources.js';
import { ChooseResourceSource } from './States/ChooseResourceSource.js';
import { ChooseResourceToStore } from './States/ChooseResourceToStore.js';
import { DevelopChooseFromHand } from './States/DevelopChooseFromHand.js';
import { DevelopChooseDestination } from './States/DevelopChooseDestination.js';
import { OpenProductionOrRaze } from './States/OpenProductionOrRaze.js';
import { ChoosePlayerToSteal } from './States/ChoosePlayerToSteal.js';
import { ChooseResourceToSteal } from './States/ChooseResourceToSteal.js';
import { ChooseResourceToSpend } from './States/ChooseResourceToSpend.js';
import { ChooseDealToLose } from './States/ChooseDealToLose.js';
import { ActivateSecondTime } from './States/ActivateSecondTime.js';
import { ActivateSpendWorkersAgain } from './States/ActivateSpendWorkersAgain.js';
import { ActivateProduction } from './States/ActivateProduction.js';
import { PlaceDefence } from './States/PlaceDefence.js';
import { ChooseWreckTarget } from './States/ChooseWreckTarget.js';
import { ProductionMoveWreckage } from './States/ProductionMoveWreckage.js';
import { ChooseGain } from './States/ChooseGain.js';
import { KeepOneCard } from './States/KeepOneCard.js';
import { ChooseCardToRuin } from './States/ChooseCardToRuin.js';
import { ConfirmTurnEnd } from './States/ConfirmTurnEnd.js';
import { showSoloResult } from './soloResult.js';
import { StudioGameOver } from './States/StudioGameOver.js';

export class Game {
    model!: Model;
    actions!: Actions;
    selection!: Selection;
    tooltips!: Tooltips;
    board!: Board;
    hand!: Hand;
    panels!: Panels;
    factions!: FactionBoards;
    chooser!: FactionChooser;

    constructor(public readonly bga: FsBga) {
        const register = (name: keyof FsStateArgs | 'phaseTwoProduction', state: StateClass<any>) =>
            bga.states.register(name, state);
        register('chooseFaction', new ChooseFaction(this));
        register('discardCardsGameStart', new DiscardCardsGameStart(this));
        register('phaseOneLookoutChoose', new PhaseOneLookoutChoose(this));
        register('phaseTwoProduction', new PhaseTwoProduction(this));
        register('phaseThreeAction', new PhaseThreeAction(this));
        register('spendWorkers', new SpendWorkers(this));
        register('factionActions', new FactionActions(this));
        register('locationActions', new LocationActions(this));
        register('discardLocationForResources', new DiscardLocationForResources(this));
        register('chooseResourceSource', new ChooseResourceSource(this));
        register('chooseResourceToStore', new ChooseResourceToStore(this));
        register('developChooseFromHand', new DevelopChooseFromHand(this));
        register('developChooseDestination', new DevelopChooseDestination(this));
        register('openProductionOrRaze', new OpenProductionOrRaze(this));
        register('choosePlayerToSteal', new ChoosePlayerToSteal(this));
        register('chooseResourceToSteal', new ChooseResourceToSteal(this));
        register('chooseResourceToSpend', new ChooseResourceToSpend(this));
        register('chooseDealToLose', new ChooseDealToLose(this));
        register('activateSecondTime', new ActivateSecondTime(this));
        register('activateSpendWorkersAgain', new ActivateSpendWorkersAgain(this));
        register('activateProduction', new ActivateProduction(this));
        register('placeDefence', new PlaceDefence(this));
        register('chooseWreckTarget', new ChooseWreckTarget(this));
        register('productionMoveWreckage', new ProductionMoveWreckage(this));
        register('chooseGain', new ChooseGain(this));
        register('keepOneCard', new KeepOneCard(this));
        register('chooseCardToRuin', new ChooseCardToRuin(this));
        register('confirmTurnEnd', new ConfirmTurnEnd(this));
        register('studioGameOver', new StudioGameOver());
    }

    setup(gamedatas: FsGamedatas): void {
        debug('SETUP', gamedatas);
        skipOtherExpansionsImages(this.bga, gamedatas.expansion);
        initAnimationSpeed(this.bga);
        this.model = new Model(this.bga, gamedatas);
        this.actions = new Actions(this.bga, this.model);
        this.selection = new Selection(this.model, this.actions);
        this.tooltips = new Tooltips(this.bga);
        this.tooltips.watchLog();
        this.board = new Board(this.bga, this.model, this.tooltips);
        this.hand = new Hand(this.bga, this.model, this.board);
        this.panels = new Panels(this.bga, this.model);
        this.factions = new FactionBoards(this.bga, this.model, this.board, this.tooltips);
        this.chooser = new FactionChooser(this.bga, this.model, this.actions, this.tooltips);

        this.board.create();
        this.panels.create();
        this.hand.create();
        this.board.createDeckAndConnections();
        this.factions.create();
        this.actions.hideChooserPreferences();
        this.board.watchResize();
        if (gamedatas.lastRound) this.board.showLastRound();
        if (gamedatas.soloResult) showSoloResult(this.bga, this.model, gamedatas.soloResult);

        this.bga.userPreferences.onChange = (prefId, value) => {
            if (prefId === PREFERENCE_ANIMATION_SPEED) setAnimationSpeed(value);
            this.factions.preferenceChanged(prefId, value);
        };
        // Every notification holds the queue for 1 ms only, the two that return a wait() longer
        this.bga.notifications.setupPromiseNotifications({ minDuration: 1, minDurationNoText: 1, logger: debug });
    }

    bgaFormatText(log: string, args: any): { log: string; args: any } {
        return this.tooltips ? formatLog(this.model, this.tooltips, log, args) : { log, args };
    }

    onEnteringState(stateName: string, gamestate: { args?: any }): void {
        debug('Entering state: ' + stateName, gamestate);
        this.actions.showPassNextTurnButton(gamestate.args?.willPlayNextTurn);
    }

    onLeavingState(stateName: string): void {
        debug('Leaving state: ' + stateName);
        this.selection.clear();
        this.actions.removeButtons();
    }

    notif_resourcesChanged(args: FsNotifications['resourcesChanged']): void {
        this.panels.updateResources(args);
    }

    notif_resourcesLocationChanged(args: FsNotifications['resourcesLocationChanged']): void {
        this.factions.removeResourceFromLocation(args);
    }

    notif_locationsDrawn(args: FsNotifications['locationsDrawn']): void {
        this.hand.draw(args);
    }

    notif_cardKept(args: FsNotifications['cardKept']): Promise<void> {
        return this.board.keepCard(args);
    }

    notif_handCardRuined(args: FsNotifications['handCardRuined']): void {
        this.board.renumber(args.handId, args.ruins);
    }

    notif_ruinsAdded(args: FsNotifications['ruinsAdded']): void {
        this.factions.addRuins(args);
    }

    notif_deckChanged(args: FsNotifications['deckChanged']): void {
        this.board.setDeckCount(args.deckCount);
    }

    notif_locationPicked(args: FsNotifications['locationPicked']): void {
        this.board.pickLocation(args);
    }

    notif_virtualPlayerGetsLocation(args: FsNotifications['virtualPlayerGetsLocation']): Promise<void> {
        return this.board.giveToVirtualPlayer(args);
    }

    notif_resourcesSpentFaction(args: FsNotifications['resourcesSpentFaction']): void {
        this.factions.spendOnFactionAction(args.player_id, args.order, args.resources);
    }

    notif_locationBuilt(args: FsNotifications['locationBuilt']): void {
        this.factions.build(args);
    }

    notif_locationDealMade(args: FsNotifications['locationDealMade']): void {
        this.factions.makeDeal(args);
    }

    notif_locationDiscarded(args: FsNotifications['locationDiscarded']): void {
        this.board.discardLocation(args);
    }

    notif_resourcesPlacedOnLocation(args: FsNotifications['resourcesPlacedOnLocation']): void {
        this.factions.placeResourcesOnLocation(args.id, args.resources);
    }

    notif_locationRuined(args: FsNotifications['locationRuined']): void {
        this.factions.ruin(args.location.id);
    }

    notif_connectionTaken(args: FsNotifications['connectionTaken']): void {
        this.board.takeConnection(args);
    }

    notif_virtualPlayerClaimsConnection(args: FsNotifications['virtualPlayerClaimsConnection']): void {
        this.board.takeConnection(args);
        this.panels.setScore(args.player_id, args.score);
    }

    notif_virtualPlayerRevealsCard(args: FsNotifications['virtualPlayerRevealsCard']): Promise<void> {
        return this.board.revealVirtualPlayerCard(args);
    }

    notif_virtualPlayerRazes(args: FsNotifications['virtualPlayerRazes']): void {
        this.factions.ruin(args.location.id);
        this.panels.setScore(args.player_id, args.score);
    }

    notif_shieldDiscarded(args: FsNotifications['shieldDiscarded']): void {
        this.factions.removeResourceFromLocation(args);
    }

    notif_virtualPlayerDiscardsPile(args: FsNotifications['virtualPlayerDiscardsPile']): Promise<void> {
        return this.board.moveToDiscard(args.location, args.newDiscardCount, args.player_id);
    }

    notif_connectionPlayed(args: FsNotifications['connectionPlayed']): void {
        this.board.removeConnection(args.id);
    }

    notif_connectionDiscarded(args: FsNotifications['connectionDiscarded']): void {
        this.board.removeConnection(args.id);
    }

    notif_newConnections(args: FsNotifications['newConnections']): void {
        this.board.newConnections(args);
    }

    notif_playerPassed(args: FsNotifications['playerPassed']): void {
        this.panels.setPassed(args.player_id);
    }

    notif_playerGotResourcesFromStorage(args: FsNotifications['playerGotResourcesFromStorage']): void {
        this.panels.gainFromStorage(args);
    }

    notif_lastRound(): void {
        this.board.showLastRound();
    }

    notif_roundChanged(args: FsNotifications['roundChanged']): void {
        this.board.setRound(args.round);
    }

    notif_removeLastRound(): void {
        this.board.removeLastRound();
    }

    notif_dealDiscarded(args: FsNotifications['dealDiscarded']): Promise<void> {
        return this.factions.discardDeal(args);
    }

    notif_locationsReshuffle(args: FsNotifications['locationsReshuffle']): void {
        this.board.reshuffle(args);
    }

    notif_endOfGameVPGained(args: FsNotifications['endOfGameVPGained']): void {
        this.panels.setScore(args.player_id, args.total);
    }

    notif_soloResult({ result }: FsNotifications['soloResult']): void {
        showSoloResult(this.bga, this.model, result);
        this.board.scrollToTop();
    }

    notif_firstPlayerChanged(args: FsNotifications['firstPlayerChanged']): void {
        this.panels.moveFirstPlayer(args.player_id);
    }

    notif_applyFactions(args: FsNotifications['applyFactions']): void {
        this.factions.applyFactions(args);
    }

    notif_locationDefended(args: FsNotifications['locationDefended']): void {
        this.factions.placeResourcesOnLocation(args.location.id, ['defence']);
    }

    notif_locationWrecked({ location }: FsNotifications['locationWrecked']): void {
        this.board.setWreckage(location);
    }

    notif_wreckageRemoved({ location }: FsNotifications['wreckageRemoved']): void {
        this.board.setWreckage(location);
    }

    notif_wreckageMoved({ location, location2 }: FsNotifications['wreckageMoved']): void {
        this.board.setWreckage(location2);
        this.board.setWreckage(location);
    }

    notif_passStatusChanged(args: FsNotifications['passStatusChanged']): void {
        this.actions.passStatusChanged(args);
    }

    /** Skipped when a replay (or a test) is fast-forwarding */
    private pause(ms: number): Promise<void> {
        return this.bga.gameui.bgaAnimationsActive() ? wait(ms) : Promise.resolve();
    }

    notif_playersResetAllResources(): Promise<void> {
        this.factions.clearSpentResources();
        this.panels.resetResources();
        return this.pause(600);
    }

    notif_playerPhaseTwoProduction(): Promise<void> {
        return this.pause(500);
    }

    // Log line only
    notif_message(): void {}

    // Studio only: debug_undo rewrote the table
    notif_studioReload(): void {
        window.location.reload();
    }
}
