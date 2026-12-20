import type { Game } from '../Game.js';

export class PlaceDefence implements StateClass<FsChooseLocationArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseLocationArgs, isActive: boolean): void {
        if (!isActive) return;

        this.game.selection.ownLocation('actPlaceDefence', args.locations);
        this.game.actions.undoButton();
    }
}
