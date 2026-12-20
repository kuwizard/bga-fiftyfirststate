import type { Game } from '../Game.js';

export class ChooseFaction implements StateClass<FsChooseFactionArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseFactionArgs, isActive: boolean): void {
        this.game.chooser.show(args);
        this.game.chooser.setActive(isActive);
    }

    onPlayerActivationChange(_args: FsChooseFactionArgs, isActive: boolean): void {
        this.game.chooser.setActive(isActive);
    }
}
