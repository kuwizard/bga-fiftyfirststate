import type { Game } from '../Game.js';

export class ChoosePlayerToSteal implements StateClass<FsChoosePlayerToStealArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChoosePlayerToStealArgs, isActive: boolean): void {
        if (!isActive) return;

        const { selection, actions, bga } = this.game;
        args.players?.forEach(({ playerId, playerName, resources }) => {
            actions.button(`buttonPlayer${playerId}`, playerName, () =>
                actions.perform('actChoosePlayerToSteal', { pId: playerId }),
            );
            const panel = bga.playerPanels.getElement(playerId);
            selection.panelResources(panel, resources, 'actChoosePlayerAndResourceToSteal', (resource) => ({ pId: playerId, resource }));
        });
        actions.undoButton();
    }
}
