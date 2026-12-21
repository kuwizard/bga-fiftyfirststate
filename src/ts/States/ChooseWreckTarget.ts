import type { Game } from '../Game.js';
import { byId } from '../dom.js';

/** Every Type icon that may be Wrecked, or cleared of its token, is clickable at once */
export class ChooseWreckTarget implements StateClass<FsChooseWreckTargetArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseWreckTargetArgs, isActive: boolean): void {
        this.setTitle(args, isActive);
        if (!isActive) return;

        const { selection, actions, board } = this.game;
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
    }

    /** Says whose State the Wreck goes to, and how many are left when more than one */
    private setTitle(args: FsChooseWreckTargetArgs, isActive: boolean): void {
        if (args.scope === null) return;

        const titles = {
            own: [
                _('${you} must choose a Location Type to Wreck in your State'),
                _('${actplayer} must choose a Location Type to Wreck in their State'),
            ],
            opponent: [
                _("${you} must choose a Location Type to Wreck in an opponent's State"),
                _("${actplayer} must choose a Location Type to Wreck in an opponent's State"),
            ],
            any: [
                _('${you} must choose a Location Type to Wreck in any State'),
                _('${actplayer} must choose a Location Type to Wreck in any State'),
            ],
            remove: [
                _('${you} must choose a Wreckage token to remove'),
                _('${actplayer} must choose a Wreckage token to remove'),
            ],
        };
        const title = titles[args.scope][isActive ? 0 : 1];
        this.game.bga.statusBar.setTitle(args.remaining > 1 ? `${title} (${args.remaining})` : title, args);
    }

    onLeavingState(): void {
        this.game.board.removeWreckTargets();
    }
}
