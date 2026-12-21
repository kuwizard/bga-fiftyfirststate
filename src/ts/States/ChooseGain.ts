import type { Game } from '../Game.js';

/** Prosperity Planner: the card that gives stays marked while its owner picks */
export class ChooseGain implements StateClass<FsChooseGainArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseGainArgs, isActive: boolean): void {
        if (!isActive) return;

        const { actions, selection } = this.game;
        if (args.source !== null) {
            selection.selected(document.getElementById(`location_${args.source}`)!);
        }
        args.resources.forEach((resource) => {
            actions.resourceButton(resource, 'actChooseGain', resource === 'card');
        });
        actions.resetTurnButton();
    }
}
