import { withPrivate } from './shared.js';
export class ChooseCardToRuin {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { actions, selection } = this.game;
        selection.unselectableLocations('#connections .connection');
        if (args.source !== null) {
            selection.selected(document.getElementById(`location_${args.source}`));
        }
        selection.locations('#handLocations .location', 'actChooseCardToRuin', withPrivate(args).possibleHandIds);
        actions.resetTurnButton();
    }
}
