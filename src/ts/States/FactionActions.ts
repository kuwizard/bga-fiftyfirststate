import type { Game } from '../Game.js';
import { tplResourceIcon } from '../tpls.js';

const MULTI_RESOURCES = ['iron', 'gun', 'fuel', 'brick', 'card'];

export class FactionActions implements StateClass<FsFactionActionsArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState(args: FsFactionActionsArgs, isActive: boolean): void {
        if (!isActive) return;

        Object.entries(args.actions as { [id: string]: FsAct }).forEach(([id, action]) => this.addButton(id, action));
        this.game.selection.unselectableLocations('.location');
        this.game.selection.unselectableLocations('.connection');
        this.game.actions.undoButton();
    }

    private addButton(id: string, { spendRequirements, bonus }: FsAct): void {
        const icon = (type: string) => tplResourceIcon({ type });
        const spent = spendRequirements.map(icon).join('');
        const gained = bonus
            .map((resource) => (resource === 'multi' ? MULTI_RESOURCES.map(icon).join('/') : icon(resource)))
            .join('');
        const { actions } = this.game;
        actions.iconButton(`buttonGain${id}`, `${spent} ➤ ${gained}`, () => {
            if (bonus.includes('multi')) {
                actions.perform('actSpendWorkers');
            } else {
                actions.perform('actFactionAct', { id });
            }
        });
    }
}
