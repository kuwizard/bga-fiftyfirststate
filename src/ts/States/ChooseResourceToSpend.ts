import type { Game } from '../Game.js';

export class ChooseResourceToSpend implements StateClass<FsChooseResourceArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseResourceArgs, isActive: boolean): void {
        if (!isActive) return;

        args.resources.forEach((resource) => {
            this.game.actions.resourceButton(resource, 'actChooseResourceToSpend');
        });
    }
}
