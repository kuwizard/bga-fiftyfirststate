import { all, byId, place, single } from './dom.js';
import {
    getActionsHeaderLexeme,
    getFactionActionLexeme,
    getFactionChooserDisclaimerLexeme,
    getFactionChooserHeaderLexeme,
    getFactionChooserLeftSideLexeme,
    getFactionChooserRightSideLexeme,
    getIDontCareFactionChooseLexeme,
    getPriorityHeaderLexeme,
    getProductionHeaderLexeme,
    withResourceIcons,
} from './lexemes.js';
import { Actions } from './actions.js';
import { Model } from './model.js';
import { Tooltips } from './tooltips.js';
import { tplFactionBoard, tplFactionChooser, tplFactionToChoose, tplResourceIcon } from './tpls.js';

const PRIORITY_PREFERENCES = [201, 202, 203, 204];
const SIDE_PREFERENCES = [301, 302, 303, 304];
const FACTIONS = [0, 1, 2, 3];

function dropdowns(): HTMLSelectElement[] {
    return all('#factions .priorityDropdown') as HTMLSelectElement[];
}

function switches(): HTMLInputElement[] {
    return all('.switch') as HTMLInputElement[];
}

function priorities(): string[] {
    return dropdowns().map((dropdown) => dropdown.value);
}

function sortedPriorities(): number[] {
    return priorities()
        .map((value) => parseInt(value, 10))
        .sort((a, b) => a - b);
}

/** A priority can be given once: the dropdown that had it takes a free one. The last one fills itself */
function collectAndSetRemaining(changed: HTMLSelectElement): void {
    const counts: { [value: number]: number } = {};
    sortedPriorities().forEach((value) => (counts[value] = (counts[value] ?? 0) + 1));
    delete counts[0];
    if (Object.values(counts).includes(2)) {
        const outdated = dropdowns().find((dropdown) => dropdown.value === changed.value && dropdown !== changed)!;
        outdated.value = ['1', '2', '3', '4'].find((value) => !Object.keys(counts).includes(value))!;
    }

    if (JSON.stringify(sortedPriorities()) === JSON.stringify([0, 1, 2, 3])) {
        dropdowns()
            .filter((dropdown) => dropdown.value === '0')
            .forEach((dropdown) => (dropdown.value = '4'));
    }
}

function production({ order, production }: FsChooseFactionArgs['prodActions'][number]): string {
    const items = order.map((resource) => `${production[resource]} ${tplResourceIcon({ type: resource })}`);
    return `${items[0]} ${items[1]}<br/>${items[2]} ${items[3]}`;
}

export class FactionChooser {
    constructor(
        private readonly bga: FsBga,
        private readonly model: Model,
        private readonly actions: Actions,
        private readonly tooltips: Tooltips,
    ) {}

    /** The boards make way for the chooser, which a spectator does not get */
    show(args: FsChooseFactionArgs): void {
        all('.factionBoard, #deckConnectionsBlock, #hand').forEach((element) => element.classList.add('hidden'));
        if (this.model.isSpectator() || document.getElementById('factionChooser')) return;

        place(
            tplFactionChooser({
                header: getFactionChooserHeaderLexeme(),
                disclaimer: getFactionChooserDisclaimerLexeme(),
            }),
            byId('board'),
        );
        this.model.orderedPlayers().forEach((player) => {
            const name = single(`#player_name_${player.id} a`);
            name.style.color = '#000';
            // BGA's inline glow was picked for the original colour; on black text it only smudges
            name.style.textShadow = 'none';
            player.color = '000';
        });
        args.prodActions.forEach((faction, index) => {
            place(
                tplFactionToChoose({
                    type: index,
                    altType: index + 4,
                    productionHeader: getProductionHeaderLexeme(),
                    production: production(faction),
                    actionsHeader: getActionsHeaderLexeme(),
                    priorityHeader: getPriorityHeaderLexeme(),
                    actions: withResourceIcons(getFactionActionLexeme(index).join('<br/>'), true),
                    optionOne: getFactionChooserLeftSideLexeme(),
                    optionTwo: getFactionChooserRightSideLexeme(),
                }),
                byId('factions'),
            );
        });
        this.showSaved(args._private ?? {});
        this.connect();
    }

    private showSaved(preferences: { [prefId: number]: string }): void {
        Object.entries(preferences).forEach(([prefId, value]) => {
            const priority = PRIORITY_PREFERENCES.indexOf(Number(prefId));
            const side = SIDE_PREFERENCES.indexOf(Number(prefId));
            if (priority !== -1) {
                (byId(`priorityDropdown_${priority}`) as HTMLSelectElement).value = value === '-1' ? '0' : value;
            } else if (side !== -1) {
                (byId(`switch_${side}`) as HTMLInputElement).checked = value !== '1';
            }
        });
    }

    private connect(): void {
        FACTIONS.forEach((index) => {
            [index, index + 4].forEach((faction) => this.addInfo(faction));
            const dropdown = byId(`priorityDropdown_${index}`) as HTMLSelectElement;
            dropdown.addEventListener('change', () => {
                collectAndSetRemaining(dropdown);
                this.actions.removeButtons();
                this.addDoneButtonIfNeeded();
                this.addIDontCareButton();
            });
        });
    }

    /** The "?" of a side shows its faction board, on hover and on a tap */
    private addInfo(faction: number): void {
        const id = `factionInfo_${faction}`;
        this.tooltips.html(id, tplFactionBoard({ id: 0, faction }));
        const element = byId(id);
        element.addEventListener('click', () => this.bga.gameui.tooltips[id].open(element));
    }

    /** The viewer may choose while active, and may take the choice back afterwards */
    setActive(active: boolean): void {
        if (!document.getElementById('factionChooser')) return;

        [...dropdowns(), ...switches()].forEach((control) => (control.disabled = !active));
        this.actions.removeButtons();
        if (active) {
            this.addDoneButtonIfNeeded();
            this.addIDontCareButton();
        } else {
            this.actions.button(
                'buttonChange',
                _('I changed my mind!'),
                () => this.actions.perform('actChangedMind', {}, false),
                'secondary',
            );
        }
    }

    private addDoneButtonIfNeeded(): void {
        if (!priorities().includes('0')) {
            this.actions.button('buttonConfirmPreferences', _('Save preferences'), () => this.save());
        }
    }

    private save(): void {
        const factions = priorities();
        const sides = switches().map((checkbox) => (checkbox.checked ? '2' : '1'));
        // Sent all at once they can deadlock in the database, so they are spread out
        PRIORITY_PREFERENCES.forEach((prefId, index) => this.setLater(prefId, Number(factions[index]), 100));
        SIDE_PREFERENCES.forEach((prefId, index) => this.setLater(prefId, Number(sides[index]), 500));
        this.actions.perform('actChooseFactionsPreferences', { factions: factions.join(';'), sides: sides.join(';') });
    }

    private setLater(prefId: number, value: number, delay: number): void {
        setTimeout(() => this.bga.userPreferences.set(prefId, value), delay + prefId * 10);
    }

    private addIDontCareButton(): void {
        this.actions.button(
            'buttonIDontCare',
            _("I don't care"),
            this.actions.confirm(getIDontCareFactionChooseLexeme(), () => {
                PRIORITY_PREFERENCES.forEach((prefId) => this.setLater(prefId, 0, 100));
                SIDE_PREFERENCES.forEach((prefId) => this.setLater(prefId, 0, 500));
                dropdowns().forEach((dropdown) => (dropdown.value = '0'));
                this.actions.perform('actIDontCare');
            }),
            'alert',
        );
    }
}
