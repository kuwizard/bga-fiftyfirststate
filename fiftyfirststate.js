/**
 *------
 * BGA framework: © Gregory Isabelli <gisabelli@boardgamearena.com> & Emmanuel Colin <ecolin@boardgamearena.com>
 * 51 State implementation : © Pavel Kulagin (KuWizard) kuzwiz@mail.ru
 *
 * This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
 * See http://en.boardgamearena.com/#!doc/Studio for more information.
 * -----
 *
 * fiftyfirststate.js
 *
 * 51 State user interface script
 *
 */
var isDebug = window.location.host === 'studio.boardgamearena.com' || window.location.hash.indexOf('debug') > -1;
var debug = isDebug ? console.info.bind(window.console) : function () {
};

define([
    'dojo',
    'dojo/_base/declare',
    'ebg/counter',
    g_gamethemeurl + 'modules/js/legacy/Core/game.js',
    g_gamethemeurl + 'modules/js/legacy/tpls.js',
    g_gamethemeurl + 'modules/js/legacy/States/DiscardCardsGameStartState.js',
    g_gamethemeurl + 'modules/js/legacy/States/PhaseOneLookoutChooseState.js',
    g_gamethemeurl + 'modules/js/legacy/States/PhaseThreeActionState.js',
    g_gamethemeurl + 'modules/js/legacy/States/FactionActions.js',
    g_gamethemeurl + 'modules/js/legacy/States/ChooseResourceSourceState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ChooseResourceToStoreState.js',
    g_gamethemeurl + 'modules/js/legacy/States/DevelopState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ChoosePlayerToStealState.js',
    g_gamethemeurl + 'modules/js/legacy/States/PhaseFourCleanupState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ActivateSecondTimeState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ActivateProductionState.js',
    g_gamethemeurl + 'modules/js/legacy/States/SpecificLocationActions.js',
    g_gamethemeurl + 'modules/js/legacy/States/PhaseTwoProductionState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ConfirmTurnEndState.js',
    g_gamethemeurl + 'modules/js/legacy/States/ChooseFactionState.js',
    g_gamethemeurl + 'modules/js/legacy/States/PlaceDefenceState.js',
    g_gamethemeurl + 'modules/js/legacy/playerboard.js',
    g_gamethemeurl + 'modules/js/legacy/factionboard.js',
    g_gamethemeurl + 'modules/js/legacy/hand.js',
    g_gamethemeurl + 'modules/js/legacy/common.js',
    g_gamethemeurl + 'modules/js/legacy/lexemes.js',
], function (dojo, declare) {
    return declare(
        'bgagame.fiftyfirststate',
        [
            customgame.game,
            state.discardCardsGameStart,
            state.phaseOneLookoutChoose,
            state.phaseThreeAction,
            state.playerboard,
            state.factionboard,
            state.hand,
            state.common,
            state.factionActions,
            state.chooseResourceSource,
            state.chooseResourceToStore,
            state.develop,
            state.choosePlayerToSteal,
            state.phaseFourCleanup,
            state.activateSecondTime,
            state.activateProduction,
            state.specificLocationActions,
            state.phaseTwoProduction,
            state.confirmTurnEnd,
            state.chooseFaction,
            state.placeDefence,
            state.lexemes,
        ],
        {
            constructor() {
                this.default_viewport = 'width=990';
            },

            setup(gamedatas) {
                debug('SETUP', gamedatas);
                this.inherited(arguments);
            },

            notif_template(n) {
                debug('Notif: template', n);
            },
        }
    );
});
