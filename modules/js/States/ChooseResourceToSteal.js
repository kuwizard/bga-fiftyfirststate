export class ChooseResourceToSteal {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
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
