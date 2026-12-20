export class PhaseOneLookoutChoose {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        this.game.panels.unpassAll();
        this.game.board.showLookout(args, (element, id) => {
            if (!isActive)
                return;
            this.game.selection.selectable(element);
            this.game.selection.onClick(element, () => this.game.actions.perform('actChooseCardLookout', { id }));
        });
    }
}
