import type { Game } from '../Game.js';

/** The viewer's private args over the public ones */
export function withPrivate<T extends { _private?: object }>(args: T): T & NonNullable<T['_private']> {
    return { ...args, ...args._private } as T & NonNullable<T['_private']>;
}

export function askToActivateAgain(game: Game, locationId: number | null): void {
    const again = () => game.actions.perform('actActivateAgain');
    if (locationId !== null) {
        const location = document.getElementById(`location_${locationId}`)!;
        game.selection.selected(location);
        game.selection.onClick(location, again);
    }
    game.actions.button('buttonYes', _('Yes, activate again'), again);
    game.actions.button('buttonNo', _('No'), () => game.actions.perform('actDoNotActivateAgain'));
}
