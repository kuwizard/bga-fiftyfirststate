import { debug } from './debug.js';
import { byId } from './dom.js';
import { getCardWarningLexeme, getNextTurnPassWarningLexeme, withResourceIcons } from './lexemes.js';
import { tplResourceIcon } from './tpls.js';
const CHOOSER_PREFERENCES = [201, 202, 203, 204, 301, 302, 303, 304];
export class Actions {
    constructor(bga, model) {
        this.bga = bga;
        this.model = model;
        this.timerId = null;
        this.timerLabel = '';
    }
    perform(action, args = {}, check = true, checkPossibleActions = true) {
        const params = check ? {} : { checkAction: false, checkPossibleActions };
        this.bga.actions.performAction(action, args, params);
    }
    button(id, label, callback, color = 'primary') {
        if (!document.getElementById(id)) {
            this.bga.statusBar.addActionButton(label, callback, { id, color });
        }
    }
    iconButton(id, label, callback) {
        this.button(id, label, callback);
        byId(id).classList.add('resourceButton');
    }
    removeButtons() {
        this.bga.statusBar.removeActionButtons();
    }
    confirm(lexeme, callback, condition = true) {
        return condition ? () => this.bga.gameui.confirmationDialog(lexeme, () => callback()) : () => callback();
    }
    confirmDraw(callback, drawsCard) {
        return this.confirm(getCardWarningLexeme(), callback, drawsCard);
    }
    resourceButton(resource, action, mayDrawCard = true) {
        this.iconButton(`buttonStore${resource}`, tplResourceIcon({ type: resource }), this.confirmDraw(() => this.perform(action, { resourceName: resource }), mayDrawCard && resource === 'card'));
    }
    undoButton() {
        this.button('buttonActionUndo', _('Undo'), () => this.perform('actUndo'), 'secondary');
    }
    resetTurnButton() {
        this.button('buttonResetTurn', _('Reset turn'), () => this.perform('actResetTurn'), 'alert');
    }
    developButton(resource) {
        this.iconButton(`buttonDevelop${resource}`, withResourceIcons(_('Develop (spend {icon})').replace('{icon}', `{${resource}Icon}`)), () => this.perform('actDevelop', { resourceName: resource }));
    }
    placeDefenceButton() {
        this.iconButton('buttonPlaceDefence', withResourceIcons(_('Place {defenceIcon}')), () => this.perform('actEnablePlaceDefenceState'));
    }
    passNextTurnButton() {
        this.button('buttonPassNext', _('Pass next turn'), this.confirm(getNextTurnPassWarningLexeme(), () => this.perform('actPassNextTurn', {}, false, false)), 'alert');
    }
    cancelPassNextTurnButton() {
        this.button('buttonCancelPassNext', _("I don't want to pass!"), () => this.perform('actCancelPassNextTurn', {}, false, false), 'secondary');
    }
    showPassNextTurnButton(willPlayNextTurn) {
        const status = willPlayNextTurn?.[this.model.currentPlayerId];
        if (status === undefined || status === null || this.bga.players.isCurrentPlayerActive())
            return;
        if (status) {
            this.passNextTurnButton();
        }
        else {
            this.cancelPassNextTurnButton();
        }
    }
    passStatusChanged({ status }) {
        this.removeButtons();
        if (status) {
            this.cancelPassNextTurnButton();
        }
        else {
            this.passNextTurnButton();
        }
    }
    startTimer(buttonId, seconds) {
        const button = document.getElementById(buttonId);
        if (button === null || this.model.isReadOnly()) {
            debug('Ignoring startTimer', buttonId);
            return;
        }
        this.timerLabel = button.innerHTML;
        let remaining = seconds;
        const tick = () => {
            const current = document.getElementById(buttonId);
            if (current === null) {
                this.stopTimer();
            }
            else if (remaining-- > 1) {
                current.innerHTML = `${this.timerLabel} (${remaining})`;
            }
            else {
                current.click();
            }
        };
        button.addEventListener('click', () => this.stopTimer());
        tick();
        this.timerId = window.setInterval(tick, 1000);
    }
    stopTimer(buttonId = null) {
        if (this.timerId !== null) {
            window.clearInterval(this.timerId);
            this.timerId = null;
        }
        if (buttonId !== null) {
            byId(buttonId).innerHTML = this.timerLabel;
        }
    }
    hideChooserPreferences() {
        CHOOSER_PREFERENCES.forEach((prefId) => this.bga.userPreferences.toggleVisibility(prefId, false));
    }
}
