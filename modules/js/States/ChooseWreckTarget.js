export class ChooseWreckTarget {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(args, isActive) {
        this.setTitle(args, isActive);
        if (!isActive)
            return;
        const { selection, actions } = this.game;
        selection.unselectableLocations('.location');
        selection.unselectableLocations('.connection');
        selection.wreckTargets(args.locations, (locationId, position) => actions.perform('actChooseWreckTarget', { locationId, position }));
        actions.resetTurnButton();
    }
    setTitle(args, isActive) {
        if (args.scope === null)
            return;
        const titles = {
            own: [
                _('${you} must choose a Location Type to Wreck in your State'),
                _('${actplayer} must choose a Location Type to Wreck in their State'),
            ],
            opponent: [
                _("${you} must choose a Location Type to Wreck in an opponent's State"),
                _("${actplayer} must choose a Location Type to Wreck in an opponent's State"),
            ],
            any: [
                _('${you} must choose a Location Type to Wreck in any State'),
                _('${actplayer} must choose a Location Type to Wreck in any State'),
            ],
            remove: [
                _('${you} must choose a Wreckage token to remove'),
                _('${actplayer} must choose a Wreckage token to remove'),
            ],
        };
        const titlesOfSeveral = {
            own: [
                _('${you} must choose a Location Type to Wreck in your State (${remaining})'),
                _('${actplayer} must choose a Location Type to Wreck in their State (${remaining})'),
            ],
            opponent: [
                _("${you} must choose a Location Type to Wreck in an opponent's State (${remaining})"),
                _("${actplayer} must choose a Location Type to Wreck in an opponent's State (${remaining})"),
            ],
            any: [
                _('${you} must choose a Location Type to Wreck in any State (${remaining})'),
                _('${actplayer} must choose a Location Type to Wreck in any State (${remaining})'),
            ],
            remove: titles.remove,
        };
        const [mine, others] = (args.remaining > 1 ? titlesOfSeveral : titles)[args.scope];
        this.game.bga.statusBar.setTitle(isActive ? mine : others, args);
    }
    onLeavingState() {
        this.game.selection.removeWreckTargets();
    }
}
