import type { Game } from '../Game.js';
import { withPrivate } from './shared.js';

/** Dead Zone Scout: only the player who drew the cards sees them */
export class KeepOneCard implements StateClass<FsKeepOneCardArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsKeepOneCardArgs, isActive: boolean): void {
        if (!isActive) return;

        const { actions, board, selection } = this.game;
        board.showCardsToKeep(withPrivate(args).locations, (element, id) => {
            selection.selectable(element);
            selection.onClick(element, () => actions.perform('actKeepCard', { id }));
        });
    }
}
