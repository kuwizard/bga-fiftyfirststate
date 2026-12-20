export class ChooseFaction {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        this.game.chooser.show(args);
        this.game.chooser.setActive(isActive);
    }
    onPlayerActivationChange(_args, isActive) {
        this.game.chooser.setActive(isActive);
    }
}
