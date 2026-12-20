import type { Game } from '../Game.js';

export class OpenProductionOrRaze implements StateClass<FsOpenProductionOrRazeArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsOpenProductionOrRazeArgs, isActive: boolean): void {
        if (!isActive) return;

        const { selection, actions } = this.game;
        selection.selected(document.getElementById(`location_${args.locationId}`)!);
        actions.button(
            'buttonOpenProd',
            _('Use it as open production'),
            actions.confirmDraw(() => actions.perform('actOptionOpenProduction'), args.openProd),
        );
        actions.button(
            'buttonRazeIt',
            _('Raze it'),
            actions.confirmDraw(() => actions.perform('actOptionRaze'), args.raze),
        );
        actions.undoButton();
    }
}
