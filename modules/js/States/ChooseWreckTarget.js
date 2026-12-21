import { byId } from '../dom.js';
export class ChooseWreckTarget {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        this.setTitle(args, isActive);
        if (!isActive)
            return;
        const { selection, actions, board } = this.game;
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        Object.entries(args.locations).forEach(([id, positions]) => {
            const card = byId(`location_${id}`);
            card.classList.remove('unselectable');
            selection.allSelectableAndClickable(board.addWreckTargets(card, positions), (target) => actions.perform('actChooseWreckTarget', {
                locationId: Number(id),
                position: Number(target.dataset.position),
            }));
        });
        actions.resetTurnButton();
    }
    setTitle(args, isActive) {
        if (args.scope === null)
            return;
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
    onLeavingState() {
        this.game.board.removeWreckTargets();
    }
}
