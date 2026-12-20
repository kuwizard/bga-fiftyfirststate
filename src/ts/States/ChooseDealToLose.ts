import type { Game } from '../Game.js';

export class ChooseDealToLose implements StateClass<FsChooseResourceArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseResourceArgs, isActive: boolean): void {
        if (!isActive) return;

        // Losing a card Deal draws nothing, so it needs no confirmation
        args.resources.forEach((resource) => this.game.actions.resourceButton(resource, 'actChooseDeal', false));
        this.game.actions.undoButton();
    }
}
