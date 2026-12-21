export class ChooseGain {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        if (!isActive)
            return;
        const { actions, selection } = this.game;
        if (args.source !== null) {
            selection.selected(document.getElementById(`location_${args.source}`));
        }
        args.resources.forEach((resource) => {
            actions.resourceButton(resource, 'actChooseGain', resource === 'card');
        });
        actions.resetTurnButton();
    }
}
