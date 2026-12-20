export class OpenProductionOrRaze {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { selection, actions } = this.game;
        selection.selected(document.getElementById(`location_${args.locationId}`));
        actions.button('buttonOpenProd', _('Use it as open production'), actions.confirmDraw(() => actions.perform('actOptionOpenProduction'), args.openProd));
        actions.button('buttonRazeIt', _('Raze it'), actions.confirmDraw(() => actions.perform('actOptionRaze'), args.raze));
        actions.undoButton();
    }
}
