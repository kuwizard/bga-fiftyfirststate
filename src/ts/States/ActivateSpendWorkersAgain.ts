import type { Game } from '../Game.js';
import { askToActivateAgain } from './shared.js';

export class ActivateSpendWorkersAgain implements StateClass<FsActivateSecondTimeArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(_args: FsActivateSecondTimeArgs, isActive: boolean): void {
        if (!isActive) return;

        askToActivateAgain(this.game, null);
    }
}
