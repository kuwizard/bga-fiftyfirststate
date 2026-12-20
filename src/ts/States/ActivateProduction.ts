import type { Game } from '../Game.js';

export class ActivateProduction implements StateClass<FsChooseLocationArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseLocationArgs, isActive: boolean): void {
        if (!isActive) return;

        this.game.selection.ownLocation('actActivateProduction', args.locations);
        this.game.actions.undoButton();
    }
}
