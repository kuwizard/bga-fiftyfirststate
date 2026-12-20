import { all } from '../dom.js';
export class DiscardCardsGameStart {
    constructor(game) {
        this.game = game;
    }
    onEnteringState(_args, isActive) {
        this.render(isActive);
    }
    onPlayerActivationChange(_args, isActive) {
        this.render(isActive);
    }
    render(isActive) {
        this.game.selection.clear();
        this.game.actions.removeButtons();
        if (isActive) {
            this.offerHand();
        }
    }
    offerHand() {
        this.game.selection.allSelectableAndClickable(this.game.hand.locations(), (location) => this.toggle(location));
    }
    toggle(location) {
        const { selection, actions } = this.game;
        const wasSelected = location.classList.contains('selected');
        if (wasSelected) {
            location.classList.remove('selected');
        }
        else {
            selection.selected(location);
        }
        const selected = all('#handLocations .location.selected');
        if (wasSelected) {
            selection.clear();
            actions.removeButtons();
            this.offerHand();
            selected.forEach((element) => selection.selected(element));
        }
        else if (selected.length === 2) {
            selection.clear();
            actions.removeButtons();
            selection.allSelectedAndClickable(selected, (element) => this.toggle(element));
            all('#handLocations .location:not(.selected)').forEach((element) => selection.unselectable(element));
            actions.button('buttonDiscardCards', _('Discard selected'), () => {
                const locationsIds = selected.map((element) => element.id.replace('location_', '')).join(';');
                actions.perform('actDiscardCardsGameStart', { locationsIds });
                selection.clear();
                actions.removeButtons();
            });
        }
    }
}
