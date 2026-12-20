import type { Game } from '../Game.js';

const PREFERENCE_TIMER = 401;
const TIMER_10_SECONDS = 0;
const BUTTON_ID = 'buttonConfirmTurn';

export class ConfirmTurnEnd implements StateClass<FsConfirmTurnEndArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsConfirmTurnEndArgs, isActive: boolean): void {
        if (!isActive) return;

        const { actions, bga } = this.game;
        this.addEndTurnButton();
        if (bga.userPreferences.get(PREFERENCE_TIMER) === TIMER_10_SECONDS || args.forceTimer) {
            actions.startTimer(BUTTON_ID, args.forceTimer || 10);
            actions.button(
                'buttonLetMeThink',
                _('Let me think'),
                () => {
                    actions.stopTimer(BUTTON_ID);
                    actions.removeButtons();
                    this.addEndTurnButton();
                    this.addOtherButtons(args);
                },
                'secondary',
            );
        }
        this.addOtherButtons(args);
    }

    private addEndTurnButton(): void {
        this.game.actions.button(BUTTON_ID, _('End turn'), () => this.game.actions.perform('actConfirmTurnEnd'));
    }

    private addOtherButtons({ mayPlaceDefence }: FsConfirmTurnEndArgs): void {
        if (mayPlaceDefence) this.game.actions.placeDefenceButton();
        this.game.actions.resetTurnButton();
    }
}
