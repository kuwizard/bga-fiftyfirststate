import { byId } from '../dom.js';
export class ProductionMoveWreckage {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        this.chooseToken(args);
    }
    chooseToken(args) {
        this.reset(_('${you} may choose a Wreckage token to move'), args);
        this.targets(args.from, (locationId, position) => this.chooseDestination(args, locationId, position));
        this.commonButtons(args);
    }
    chooseDestination(args, fromId, fromPosition) {
        const { selection, actions } = this.game;
        this.reset(_('${you} must choose where to move the Wreckage'), args);
        const others = Object.fromEntries(Object.entries(args.to).filter(([id]) => Number(id) !== fromId));
        this.targets(others, (toId, toPosition) => actions.perform('actMoveWreckage', { fromId, fromPosition, toId, toPosition }));
        const card = byId(`location_${fromId}`);
        card.classList.remove('unselectable');
        selection.allSelectedAndClickable(this.game.board.addWreckTargets(card, [fromPosition]), () => this.chooseToken(args));
        actions.button('buttonCancelWreckageMove', _('Cancel'), () => this.chooseToken(args), 'secondary');
        this.commonButtons(args);
    }
    reset(title, args) {
        const { selection, actions, board, bga } = this.game;
        selection.clear();
        board.removeWreckTargets();
        actions.removeButtons();
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        bga.statusBar.setTitle(title, args);
    }
    targets(locations, callback) {
        const { selection, board } = this.game;
        Object.entries(locations).forEach(([id, positions]) => {
            const card = byId(`location_${id}`);
            card.classList.remove('unselectable');
            selection.allSelectableAndClickable(board.addWreckTargets(card, positions), (target) => callback(Number(id), Number(target.dataset.position)));
        });
    }
    commonButtons(args) {
        const { actions } = this.game;
        actions.button('buttonPassMoveWreckage', _("Don't move"), () => actions.perform('actPassMoveWreckage'));
        if (args.inTurn)
            actions.resetTurnButton();
    }
    onLeavingState() {
        this.game.board.removeWreckTargets();
    }
}
