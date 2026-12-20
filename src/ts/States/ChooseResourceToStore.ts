import type { Game } from '../Game.js';

export class ChooseResourceToStore implements StateClass<FsChooseResourceToStoreArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseResourceToStoreArgs, isActive: boolean): void {
        if (!isActive) return;

        const { actions } = this.game;
        // Added at once, the buttons do not appear
        setTimeout(() => {
            if (args._private) {
                args._private.forEach((resource) => actions.resourceButton(resource, 'actChooseResourceToStore'));
                actions.button('buttonActionPassStoring', _('Done'), () => actions.perform('actPassStoringResource'));
            }
            actions.resetTurnButton();
        }, 1);
    }
}
