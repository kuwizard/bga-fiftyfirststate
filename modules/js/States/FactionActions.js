import { tplResourceIcon } from '../tpls.js';
const MULTI_RESOURCES = ['iron', 'gun', 'fuel', 'brick', 'card'];
export class FactionActions {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        Object.entries(args.actions).forEach(([id, action]) => this.addButton(id, action));
        this.game.selection.unselectableLocations('.location');
        this.game.selection.unselectableLocations('.connection');
        this.game.actions.undoButton();
    }
    addButton(id, { spendRequirements, bonus }) {
        const icon = (type) => tplResourceIcon({ type });
        const spent = spendRequirements.map(icon).join('');
        const gained = bonus
            .map((resource) => (resource === 'multi' ? MULTI_RESOURCES.map(icon).join('/') : icon(resource)))
            .join('');
        const { actions } = this.game;
        actions.iconButton(`buttonGain${id}`, `${spent} ➤ ${gained}`, () => {
            if (bonus.includes('multi')) {
                actions.perform('actSpendWorkers');
            }
            else {
                actions.perform('actFactionAct', { id });
            }
        });
    }
}
