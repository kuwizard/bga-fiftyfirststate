import { withPrivate } from './shared.js';
export class DevelopChooseFromHand {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { possibleHandIds } = withPrivate(args);
        const { selection, actions } = this.game;
        selection.unselectableLocations('.factionBoard .location');
        selection.unselectableLocations('#connections .connection');
        selection.locations('#handLocations .location', 'actDevelopChooseFromHand', possibleHandIds);
        selection.unselectableLocations('#discard .location');
        actions.undoButton();
    }
}
