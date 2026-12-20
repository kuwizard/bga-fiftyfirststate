export class DiscardLocationForResources {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(_args, isActive) {
        if (!isActive)
            return;
        const { selection, actions, hand } = this.game;
        selection.allSelectableAndClickable(hand.locations(), (location) => actions.perform('actDiscardLocation', { id: Number(location.id.replace('location_', '')) }));
        selection.allSelectableAndClickable(hand.connections(), (connection) => actions.perform('actDiscardConnection', { id: Number(connection.id.replace('connection_', '')) }));
    }
}
