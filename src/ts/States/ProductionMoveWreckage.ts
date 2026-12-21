import type { Game } from '../Game.js';
import { byId } from '../dom.js';

/** Two clicks: the token to move, then the Type icon of another Location to put it on */
export class ProductionMoveWreckage implements StateClass<FsProductionMoveWreckageArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsProductionMoveWreckageArgs, isActive: boolean): void {
        if (!isActive) return;

        this.chooseToken(args);
    }

    private chooseToken(args: FsProductionMoveWreckageArgs): void {
        this.reset(_('${you} may choose a Wreckage token to move'), args);
        this.targets(args.from, (locationId, position) => this.chooseDestination(args, locationId, position));
        this.commonButtons(args);
    }

    private chooseDestination(args: FsProductionMoveWreckageArgs, fromId: number, fromPosition: number): void {
        const { selection, actions } = this.game;
        this.reset(_('${you} must choose where to move the Wreckage'), args);

        const others = Object.fromEntries(Object.entries(args.to).filter(([id]) => Number(id) !== fromId));
        this.targets(others, (toId, toPosition) =>
            actions.perform('actMoveWreckage', { fromId, fromPosition, toId, toPosition }),
        );
        // The picked token stays marked, a click on it takes the pick back
        const card = byId(`location_${fromId}`);
        card.classList.remove('unselectable');
        selection.allSelectedAndClickable(this.game.board.addWreckTargets(card, [fromPosition]), () =>
            this.chooseToken(args),
        );
        actions.button('buttonCancelWreckageMove', _('Cancel'), () => this.chooseToken(args), 'secondary');
        this.commonButtons(args);
    }

    private reset(title: string, args: FsProductionMoveWreckageArgs): void {
        const { selection, actions, board, bga } = this.game;
        selection.clear();
        board.removeWreckTargets();
        actions.removeButtons();
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        bga.statusBar.setTitle(title, args);
    }

    private targets(locations: FsIdMap<number[]>, callback: (locationId: number, position: number) => void): void {
        const { selection, board } = this.game;
        Object.entries(locations).forEach(([id, positions]) => {
            const card = byId(`location_${id}`);
            card.classList.remove('unselectable');
            selection.allSelectableAndClickable(board.addWreckTargets(card, positions), (target) =>
                callback(Number(id), Number(target.dataset.position)),
            );
        });
    }

    private commonButtons(args: FsProductionMoveWreckageArgs): void {
        const { actions } = this.game;
        actions.button('buttonPassMoveWreckage', _("Don't move"), () => actions.perform('actPassMoveWreckage'));
        if (args.inTurn) actions.resetTurnButton();
    }

    onLeavingState(): void {
        this.game.board.removeWreckTargets();
    }
}
