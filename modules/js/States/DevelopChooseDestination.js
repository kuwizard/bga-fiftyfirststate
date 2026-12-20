import { withPrivate } from './shared.js';
export class DevelopChooseDestination {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { newLocationId, possibleDestinations } = withPrivate(args);
        const { selection, actions, model } = this.game;
        const me = model.currentPlayerId;
        selection.unselectableLocations(`#handLocations .location:not(#location_${newLocationId})`);
        selection.unselectableLocations(`.factionBoard:not(#faction_${me}) .location`);
        selection.selected(document.getElementById(`location_${newLocationId}`));
        selection.locations(`#faction_${me} .location`, 'actDevelopChooseDestination', possibleDestinations);
        selection.unselectableLocations('#discard .location');
        selection.unselectableLocations('.connection');
        actions.undoButton();
    }
}
