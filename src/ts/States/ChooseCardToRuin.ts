import type { Game } from '../Game.js';
import { withPrivate } from './shared.js';

/** Robert, the Fixer: he stays marked while his owner picks a hand card */
export class ChooseCardToRuin implements StateClass<FsChooseCardToRuinArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsChooseCardToRuinArgs, isActive: boolean): void {
        if (!isActive) return;

        const { actions, selection } = this.game;
        selection.unselectableLocations('#connections .connection');
        if (args.source !== null) {
            selection.selected(document.getElementById(`location_${args.source}`)!);
        }
        selection.locations('#handLocations .location', 'actChooseCardToRuin', withPrivate(args).possibleHandIds);
        actions.resetTurnButton();
    }
}
