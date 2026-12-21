import type { Game } from '../Game.js';

/** Two clicks: the token to move, then the Type icon of another Location to put it on */
export class ProductionMoveWreckage implements StateClass<FsProductionMoveWreckageArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsProductionMoveWreckageArgs, isActive: boolean): void {
        if (!isActive) return;

        this.chooseToken(args);
    }

    private chooseToken(args: FsProductionMoveWreckageArgs): void {
        this.reset(_('${you} may choose a Wreckage token to move'), args);
        this.game.selection.wreckTargets(args.from, (locationId, position) =>
            this.chooseDestination(args, locationId, position),
        );
        this.commonButtons(args);
    }

    private chooseDestination(args: FsProductionMoveWreckageArgs, fromId: number, fromPosition: number): void {
        const { selection, actions } = this.game;
        this.reset(_('${you} must choose where to move the Wreckage'), args);

        const others = Object.fromEntries(Object.entries(args.to).filter(([id]) => Number(id) !== fromId));
        selection.wreckTargets(others, (toId, toPosition) =>
            actions.perform('actMoveWreckage', { fromId, fromPosition, toId, toPosition }),
        );
        // The picked token stays marked, a click on it takes the pick back
        selection.wreckTargets({ [fromId]: [fromPosition] }, () => this.chooseToken(args), 'selected');
        actions.button('buttonCancelWreckageMove', _('Cancel'), () => this.chooseToken(args), 'secondary');
        this.commonButtons(args);
    }

    private reset(title: string, args: FsProductionMoveWreckageArgs): void {
        const { selection, actions, bga } = this.game;
        selection.clear();
        selection.removeWreckTargets();
        actions.removeButtons();
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        bga.statusBar.setTitle(title, args);
    }

    private commonButtons(args: FsProductionMoveWreckageArgs): void {
        const { actions } = this.game;
        actions.button('buttonPassMoveWreckage', _("Don't move"), () => actions.perform('actPassMoveWreckage'));
        if (args.inTurn) actions.resetTurnButton();
    }

    onLeavingState(): void {
        this.game.selection.removeWreckTargets();
    }
}
