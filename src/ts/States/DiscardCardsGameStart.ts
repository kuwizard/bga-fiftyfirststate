import type { Game } from '../Game.js';
import { all } from '../dom.js';

export class DiscardCardsGameStart implements StateClass<FsConfirmTurnEndArgs> {
    constructor(private readonly game: Game) {}

    // Active players can be known only after the state is entered, so both hooks lead here
    onEnteringState(_args: FsConfirmTurnEndArgs, isActive: boolean): void {
        this.render(isActive);
    }

    onPlayerActivationChange(_args: FsConfirmTurnEndArgs, isActive: boolean): void {
        this.render(isActive);
    }

    private render(isActive: boolean): void {
        this.game.selection.clear();
        this.game.actions.removeButtons();
        if (isActive) {
            this.offerHand();
        }
    }

    private offerHand(): void {
        this.game.selection.allSelectableAndClickable(this.game.hand.locations(), (location) => this.toggle(location));
    }

    private toggle(location: HTMLElement): void {
        const { selection, actions } = this.game;
        const wasSelected = location.classList.contains('selected');
        if (wasSelected) {
            location.classList.remove('selected');
        } else {
            selection.selected(location);
        }
        const selected = all('#handLocations .location.selected');

        if (wasSelected) {
            selection.clear();
            actions.removeButtons();
            this.offerHand();
            selected.forEach((element) => selection.selected(element));
        } else if (selected.length === 2) {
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
