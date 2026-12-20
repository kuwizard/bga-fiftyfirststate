export class PhaseTwoProduction {
    constructor(game) {
        this.game = game;
    }
    onEnteringState() {
        this.game.board.hideLookout();
    }
}
