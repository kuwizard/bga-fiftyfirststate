import type { Game } from '../Game.js';

export class SpendWorkers implements StateClass<null> {
    constructor(private readonly game: Game) {}

    onEnteringState(_args: null, isActive: boolean): void {
        if (!isActive) return;

        (['fuel', 'gun', 'iron', 'brick', 'card'] as const).forEach((resource) => {
            this.game.actions.resourceButton(resource, 'actGainResourceForWorkers');
        });
        this.game.selection.unselectableLocations('.location');
        this.game.selection.unselectableLocations('.connection');
        this.game.actions.resetTurnButton();
    }
}
