import type { Game } from '../Game.js';

export class ChooseResourceToSteal implements StateClass<FsChooseResourceToStealArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseResourceToStealArgs, isActive: boolean): void {
        if (!isActive) return;

        const { selection, actions, bga } = this.game;
        const { playerId, resources = [] } = args;
        if (playerId !== undefined) {
            const panel = bga.playerPanels.getElement(playerId);
            selection.panelResources(panel, resources, 'actChooseResourceToSteal', (resourceName) => ({ resourceName }));
        }
        resources.forEach((resource) => actions.resourceButton(resource, 'actChooseResourceToSteal'));
        actions.undoButton();
    }
}
