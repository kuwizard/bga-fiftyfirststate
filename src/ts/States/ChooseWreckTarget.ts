import type { Game } from '../Game.js';
import { byId } from '../dom.js';

/** Every Type icon that may be Wrecked is clickable at once */
export class ChooseWreckTarget implements StateClass<FsChooseWreckTargetArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseWreckTargetArgs, isActive: boolean): void {
        if (!isActive) return;

        const { selection, actions, board, bga } = this.game;
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');

        Object.entries(args.locations).forEach(([id, positions]) => {
            const card = byId(`location_${id}`);
            card.classList.remove('unselectable');
            selection.allSelectableAndClickable(board.addWreckTargets(card, positions), (target) =>
                actions.perform('actChooseWreckTarget', {
                    locationId: Number(id),
                    position: Number(target.dataset.position),
                }),
            );
        });
        actions.resetTurnButton();

        if (args.remaining > 1) {
            bga.statusBar.setTitle(`${_('${you} must choose a Location Type to Wreck')} (${args.remaining})`, args);
        }
    }

    onLeavingState(): void {
        this.game.board.removeWreckTargets();
    }
}
