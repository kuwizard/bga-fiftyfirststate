export class ChoosePlayerToSteal {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { selection, actions, bga } = this.game;
        args.players?.forEach(({ playerId, playerName, resources }) => {
            actions.button(`buttonPlayer${playerId}`, playerName, () => actions.perform('actChoosePlayerToSteal', { pId: playerId }));
            const panel = bga.playerPanels.getElement(playerId);
            selection.panelResources(panel, resources, 'actChoosePlayerAndResourceToSteal', (resource) => ({ pId: playerId, resource }));
        });
        actions.undoButton();
    }
}
