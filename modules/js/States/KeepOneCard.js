import { withPrivate } from './shared.js';
export class KeepOneCard {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { actions, board, selection } = this.game;
        board.showCardsToKeep(withPrivate(args).locations, (element, id) => {
            selection.selectable(element);
            selection.onClick(element, () => actions.perform('actKeepCard', { id }));
        });
    }
}
