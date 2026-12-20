import type { Game } from '../Game.js';

export class PhaseOneLookoutChoose implements StateClass<FsPhaseOneLookoutChooseArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsPhaseOneLookoutChooseArgs, isActive: boolean): void {
        this.game.panels.unpassAll();
        this.game.board.showLookout(args, (element, id) => {
            if (!isActive) return;

            this.game.selection.selectable(element);
            this.game.selection.onClick(element, () => this.game.actions.perform('actChooseCardLookout', { id }));
        });
    }
}
