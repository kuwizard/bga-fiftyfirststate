import type { Game } from '../Game.js';

export class PhaseTwoProduction implements StateClass<null> {
    constructor(private readonly game: Game) {}

    onEnteringState(): void {
        this.game.board.hideLookout();
    }
}
