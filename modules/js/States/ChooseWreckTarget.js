import { unreleased } from '../unreleased.js';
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
                unreleased('${you} must choose a Location Type to Wreck in your State'),
                unreleased('${actplayer} must choose a Location Type to Wreck in their State'),
            ],
            opponent: [
                unreleased("${you} must choose a Location Type to Wreck in an opponent's State"),
                unreleased("${actplayer} must choose a Location Type to Wreck in an opponent's State"),
            ],
            any: [
                unreleased('${you} must choose a Location Type to Wreck in any State'),
                unreleased('${actplayer} must choose a Location Type to Wreck in any State'),
            ],
            remove: [
                unreleased('${you} must choose a Wreckage token to remove'),
                unreleased('${actplayer} must choose a Wreckage token to remove'),
            ],
        };
        const titlesOfSeveral = {
            own: [
                unreleased('${you} must choose a Location Type to Wreck in your State (${remaining})'),
                unreleased('${actplayer} must choose a Location Type to Wreck in their State (${remaining})'),
            ],
            opponent: [
                unreleased("${you} must choose a Location Type to Wreck in an opponent's State (${remaining})"),
                unreleased("${actplayer} must choose a Location Type to Wreck in an opponent's State (${remaining})"),
            ],
            any: [
                unreleased('${you} must choose a Location Type to Wreck in any State (${remaining})'),
                unreleased('${actplayer} must choose a Location Type to Wreck in any State (${remaining})'),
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
