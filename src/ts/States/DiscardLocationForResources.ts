import type { Game } from '../Game.js';

export class DiscardLocationForResources implements StateClass<null> {
    constructor(private readonly game: Game) {}

    onEnteringState(_args: null, isActive: boolean): void {
        if (!isActive) return;

        const { selection, actions, hand } = this.game;
        selection.allSelectableAndClickable(hand.locations(), (location) =>
            actions.perform('actDiscardLocation', { id: Number(location.id.replace('location_', '')) }),
        );
        selection.allSelectableAndClickable(hand.connections(), (connection) =>
            actions.perform('actDiscardConnection', { id: Number(connection.id.replace('connection_', '')) }),
        );
    }
}
