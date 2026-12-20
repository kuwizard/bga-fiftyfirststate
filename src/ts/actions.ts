import { debug } from './debug.js';
import { byId } from './dom.js';
import { getCardWarningLexeme, getNextTurnPassWarningLexeme, withResourceIcons } from './lexemes.js';
import { Model } from './model.js';
import { tplResourceIcon } from './tpls.js';

/** Faction priorities and sides are only edited through the faction chooser */
const CHOOSER_PREFERENCES = [201, 202, 203, 204, 301, 302, 303, 304];

/** Server actions and the status bar buttons that send them */
export class Actions {
    private timerId: number | null = null;
    private timerLabel = '';

    constructor(
        private readonly bga: FsBga,
        private readonly model: Model,
    ) {}

    perform(action: string, args: object = {}, check: boolean = true, checkPossibleActions: boolean = true): void {
        const params = check ? {} : { checkAction: false, checkPossibleActions };
        this.bga.actions.performAction(action, args, params);
    }

    /** Does nothing when a button with this id is already there */
    button(id: string, label: string, callback: () => void, color: AddActionButtonParams['color'] = 'primary'): void {
        if (!document.getElementById(id)) {
            this.bga.statusBar.addActionButton(label, callback, { id, color });
        }
    }

    private iconButton(id: string, label: string, callback: () => void): void {
        this.button(id, label, callback);
        byId(id).classList.add('resourceButton');
    }

    removeButtons(): void {
        this.bga.statusBar.removeActionButtons();
    }

    confirm(lexeme: string, callback: () => void, condition: boolean = true): () => void {
        return condition ? () => this.bga.gameui.confirmationDialog(lexeme, () => callback()) : () => callback();
    }

    /** Drawing a card limits Reset turn, so it is confirmed first */
    confirmDraw(callback: () => void, drawsCard: boolean): () => void {
        return this.confirm(getCardWarningLexeme(), callback, drawsCard);
    }

    resourceButton(resource: FsResourceName, action: string, mayDrawCard: boolean = true): void {
        this.iconButton(
            `buttonStore${resource}`,
            tplResourceIcon({ type: resource }),
            this.confirmDraw(
                () => this.perform(action, { resourceName: resource }),
                mayDrawCard && resource === 'card',
            ),
        );
    }

    undoButton(): void {
        this.button('buttonActionUndo', _('Undo'), () => this.perform('actUndo'), 'secondary');
    }

    resetTurnButton(): void {
        this.button('buttonResetTurn', _('Reset turn'), () => this.perform('actResetTurn'), 'alert');
    }

    developButton(resource: 'brick' | 'devel' | 'ammo'): void {
        this.iconButton(
            `buttonDevelop${resource}`,
            withResourceIcons(_('Develop (spend {icon})').replace('{icon}', `{${resource}Icon}`)),
            () => this.perform('actDevelop', { resourceName: resource }),
        );
    }

    placeDefenceButton(): void {
        this.iconButton('buttonPlaceDefence', withResourceIcons(_('Place {defenceIcon}')), () =>
            this.perform('actEnablePlaceDefenceState'),
        );
    }

    passNextTurnButton(): void {
        this.button(
            'buttonPassNext',
            _('Pass next turn'),
            this.confirm(getNextTurnPassWarningLexeme(), () => this.perform('actPassNextTurn', {}, false, false)),
            'alert',
        );
    }

    cancelPassNextTurnButton(): void {
        this.button(
            'buttonCancelPassNext',
            _("I don't want to pass!"),
            () => this.perform('actCancelPassNextTurn', {}, false, false),
            'secondary',
        );
    }

    /** For a player waiting for their turn */
    showPassNextTurnButton(willPlayNextTurn: FsWillPlayNextTurn | null | undefined): void {
        const status = willPlayNextTurn?.[this.model.currentPlayerId];
        if (status === undefined || status === null || this.bga.players.isCurrentPlayerActive()) return;

        if (status) {
            this.passNextTurnButton();
        } else {
            this.cancelPassNextTurnButton();
        }
    }

    passStatusChanged({ status }: FsPassStatusChangedArgs): void {
        this.removeButtons();
        if (status) {
            this.cancelPassNextTurnButton();
        } else {
            this.passNextTurnButton();
        }
    }

    /** Clicks the button after so many seconds, counting down on its label */
    startTimer(buttonId: string, seconds: number): void {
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
            } else if (remaining-- > 1) {
                current.innerHTML = `${this.timerLabel} (${remaining})`;
            } else {
                current.click();
            }
        };
        button.addEventListener('click', () => this.stopTimer());
        tick();
        this.timerId = window.setInterval(tick, 1000);
    }

    stopTimer(buttonId: string | null = null): void {
        if (this.timerId !== null) {
            window.clearInterval(this.timerId);
            this.timerId = null;
        }
        if (buttonId !== null) {
            byId(buttonId).innerHTML = this.timerLabel;
        }
    }

    hideChooserPreferences(): void {
        CHOOSER_PREFERENCES.forEach((prefId) => this.bga.userPreferences.toggleVisibility(prefId, false));
    }
}
