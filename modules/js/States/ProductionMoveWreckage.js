import { unreleased } from '../unreleased.js';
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
        this.reset(unreleased('${you} may choose a Wreckage token to move'), args);
        this.game.selection.wreckTargets(args.from, (locationId, position) => this.chooseDestination(args, locationId, position));
        this.commonButtons(args);
    }
    chooseDestination(args, fromId, fromPosition) {
        const { selection, actions } = this.game;
        this.reset(unreleased('${you} must choose where to move the Wreckage'), args);
        const others = Object.fromEntries(Object.entries(args.to).filter(([id]) => Number(id) !== fromId));
        selection.wreckTargets(others, (toId, toPosition) => actions.perform('actMoveWreckage', { fromId, fromPosition, toId, toPosition }));
        selection.wreckTargets({ [fromId]: [fromPosition] }, () => this.chooseToken(args), 'selected');
        actions.button('buttonCancelWreckageMove', unreleased('Cancel'), () => this.chooseToken(args), 'secondary');
        this.commonButtons(args);
    }
    reset(title, args) {
        const { selection, actions, bga } = this.game;
        selection.clear();
        selection.removeWreckTargets();
        actions.removeButtons();
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        bga.statusBar.setTitle(title, args);
    }
    commonButtons(args) {
        const { actions } = this.game;
        actions.button('buttonPassMoveWreckage', unreleased("Don't move"), () => actions.perform('actPassMoveWreckage'));
        if (args.inTurn)
            actions.resetTurnButton();
    }
    onLeavingState() {
        this.game.selection.removeWreckTargets();
    }
}
