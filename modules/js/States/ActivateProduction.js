export class ActivateProduction {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        this.game.selection.ownLocation('actActivateProduction', args.locations);
        this.game.actions.undoButton();
    }
}
