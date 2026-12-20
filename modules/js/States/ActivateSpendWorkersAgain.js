import { askToActivateAgain } from './shared.js';
export class ActivateSpendWorkersAgain {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(_args, isActive) {
        if (!isActive)
            return;
        askToActivateAgain(this.game, null);
    }
}
