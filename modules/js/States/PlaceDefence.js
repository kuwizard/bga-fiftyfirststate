export class PlaceDefence {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        this.game.selection.ownLocation('actPlaceDefence', args.locations);
        this.game.actions.undoButton();
    }
}
