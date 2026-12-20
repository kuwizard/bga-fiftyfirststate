import { withPrivate } from './shared.js';
export class LocationActions {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(publicArgs, isActive) {
        if (!isActive)
            return;
        const args = withPrivate(publicArgs);
        const { selection, actions, hand } = this.game;
        hand.locations().forEach((location) => {
            if (location.id === `location_${args.id}`) {
                selection.selected(location);
            }
            else {
                selection.unselectable(location);
            }
        });
        Object.entries(args.locationActionsLexemes).forEach(([name, lexeme]) => {
            const drawsCard = args.actions[name];
            if (drawsCard === undefined)
                return;
            const action = `actLocation${name.charAt(0).toUpperCase()}${name.slice(1)}`;
            actions.button(`button${name}`, _(lexeme), actions.confirmDraw(() => actions.perform(action), drawsCard));
        });
        actions.undoButton();
    }
}
