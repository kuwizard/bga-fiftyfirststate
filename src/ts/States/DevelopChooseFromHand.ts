import type { Game } from '../Game.js';
import { withPrivate } from './shared.js';

export class DevelopChooseFromHand implements StateClass<FsDevelopChooseFromHandArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsDevelopChooseFromHandArgs, isActive: boolean): void {
        if (!isActive) return;

        const { possibleHandIds } = withPrivate(args);
        const { selection, actions } = this.game;
        selection.unselectableLocations('.factionBoard .location');
        selection.unselectableLocations('#connections .connection');
        selection.locations('#handLocations .location', 'actDevelopChooseFromHand', possibleHandIds);
        selection.unselectableLocations('#discard .location');
        actions.undoButton();
    }
}
