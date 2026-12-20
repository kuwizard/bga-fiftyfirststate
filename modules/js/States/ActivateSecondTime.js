import { askToActivateAgain } from './shared.js';
export class ActivateSecondTime {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        askToActivateAgain(this.game, args.locationId);
    }
}
