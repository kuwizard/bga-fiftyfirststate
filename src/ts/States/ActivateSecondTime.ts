import type { Game } from '../Game.js';
import { askToActivateAgain } from './shared.js';

export class ActivateSecondTime implements StateClass<FsActivateSecondTimeArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsActivateSecondTimeArgs, isActive: boolean): void {
        if (!isActive) return;

        askToActivateAgain(this.game, args.locationId);
    }
}
