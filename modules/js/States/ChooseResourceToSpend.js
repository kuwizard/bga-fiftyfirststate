export class ChooseResourceToSpend {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        args.resources.forEach((resource) => {
            this.game.actions.resourceButton(resource, 'actChooseResourceToSpend');
        });
    }
}
