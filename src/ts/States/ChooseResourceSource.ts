import type { Game } from '../Game.js';
import { withResourceIcons } from '../lexemes.js';

export class ChooseResourceSource implements StateClass<FsChooseResourceSourceArgs> {
    constructor(private readonly game: Game) {}

    onEnteringState({ sources }: FsChooseResourceSourceArgs, isActive: boolean): void {
        const { actions } = this.game;
        const choose = (id: number) => () => actions.perform('actChooseSource', { id });
        if (isActive) {
            if (sources.faction) {
                actions.button('buttonChooseSourceFaction', _('Faction'), choose(0));
            }
            sources.locations?.forEach((location) => {
                actions.button(`buttonChooseSource${location.id}`, _(location.name), choose(location.id));
            });
            sources.locationsWithJoker?.forEach((location) => {
                const label = withResourceIcons(`${_(location.name)} ({ammoIcon})`, true);
                actions.button(`buttonChooseSource${location.id}`, label, choose(location.id));
            });
            if (sources.joker) {
                const label = _('Use {joker} instead').replace('joker', `${sources.jokerIcon}Icon`);
                actions.iconButton('buttonChooseSourceJoker', withResourceIcons(label), choose(sources.joker));
            }
        }
        // Offered to everyone, as before
        actions.resetTurnButton();
    }
}
