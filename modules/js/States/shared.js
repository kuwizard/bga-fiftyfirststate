export function withPrivate(args) {
    return { ...args, ...args._private };
}
export function askToActivateAgain(game, locationId) {
    const again = () => game.actions.perform('actActivateAgain');
    if (locationId !== null) {
        const location = document.getElementById(`location_${locationId}`);
        game.selection.selected(location);
        game.selection.onClick(location, again);
    }
    game.actions.button('buttonYes', _('Yes, activate again'), again);
    game.actions.button('buttonNo', _('No'), () => game.actions.perform('actDoNotActivateAgain'));
}
