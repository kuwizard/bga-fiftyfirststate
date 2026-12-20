export class SpendWorkers {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(_args, isActive) {
        if (!isActive)
            return;
        ['fuel', 'gun', 'iron', 'brick', 'card'].forEach((resource) => {
            this.game.actions.resourceButton(resource, 'actGainResourceForWorkers');
        });
        this.game.selection.unselectableLocations('.location');
        this.game.selection.unselectableLocations('.connection');
        this.game.actions.resetTurnButton();
    }
}
