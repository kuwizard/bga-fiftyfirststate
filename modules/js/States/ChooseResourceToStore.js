export class ChooseResourceToStore {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { actions } = this.game;
        setTimeout(() => {
            if (args._private) {
                args._private.forEach((resource) => actions.resourceButton(resource, 'actChooseResourceToStore'));
                actions.button('buttonActionPassStoring', _('Done'), () => actions.perform('actPassStoringResource'));
            }
            actions.resetTurnButton();
        }, 1);
    }
}
