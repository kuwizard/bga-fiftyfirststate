export class ChooseDealToLose {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        args.resources.forEach((resource) => this.game.actions.resourceButton(resource, 'actChooseDeal', false));
        this.game.actions.undoButton();
    }
}
