import { all, byId, place, single } from './dom.js';
import { getActionsHeaderLexeme, getFactionActionLexeme, getFactionChooserDisclaimerLexeme, getFactionChooserHeaderLexeme, getFactionChooserLeftSideLexeme, getFactionChooserRightSideLexeme, getIDontCareFactionChooseLexeme, getPriorityHeaderLexeme, getProductionHeaderLexeme, withResourceIcons, } from './lexemes.js';
import { tplFactionBoard, tplFactionChooser, tplFactionToChoose, tplResourceIcon } from './tpls.js';
const PRIORITY_PREFERENCES = [201, 202, 203, 204];
const SIDE_PREFERENCES = [301, 302, 303, 304];
const FACTIONS = [0, 1, 2, 3];
function dropdowns() {
    return all('#factions .priorityDropdown');
}
function switches() {
    return all('.switch');
}
function priorities() {
    return dropdowns().map((dropdown) => dropdown.value);
}
function sortedPriorities() {
    return priorities()
        .map((value) => parseInt(value, 10))
        .sort((a, b) => a - b);
}
function collectAndSetRemaining(changed) {
    const counts = {};
    sortedPriorities().forEach((value) => (counts[value] = (counts[value] ?? 0) + 1));
    delete counts[0];
    if (Object.values(counts).includes(2)) {
        const outdated = dropdowns().find((dropdown) => dropdown.value === changed.value && dropdown !== changed);
        outdated.value = ['1', '2', '3', '4'].find((value) => !Object.keys(counts).includes(value));
    }
    if (JSON.stringify(sortedPriorities()) === JSON.stringify([0, 1, 2, 3])) {
        dropdowns()
            .filter((dropdown) => dropdown.value === '0')
            .forEach((dropdown) => (dropdown.value = '4'));
    }
}
function production({ order, production }) {
    const items = order.map((resource) => `${production[resource]} ${tplResourceIcon({ type: resource })}`);
    return `${items[0]} ${items[1]}<br/>${items[2]} ${items[3]}`;
}
export class FactionChooser {
    constructor(bga, model, actions, tooltips) {
        this.bga = bga;
        this.model = model;
        this.actions = actions;
        this.tooltips = tooltips;
    }
    show(args) {
        all('.factionBoard, #deckConnectionsBlock, #hand').forEach((element) => element.classList.add('hidden'));
        if (this.model.isSpectator() || document.getElementById('factionChooser'))
            return;
        place(tplFactionChooser({
            header: getFactionChooserHeaderLexeme(),
            disclaimer: getFactionChooserDisclaimerLexeme(),
        }), byId('board'));
        this.model.orderedPlayers().forEach((player) => {
            const name = single(`#player_name_${player.id} a`);
            name.style.color = '#000';
            name.style.textShadow = 'none';
            player.color = '000';
        });
        args.prodActions.forEach((faction, index) => {
            place(tplFactionToChoose({
                type: index,
                altType: index + 4,
                productionHeader: getProductionHeaderLexeme(),
                production: production(faction),
                actionsHeader: getActionsHeaderLexeme(),
                priorityHeader: getPriorityHeaderLexeme(),
                actions: withResourceIcons(getFactionActionLexeme(index).join('<br/>'), true),
                optionOne: getFactionChooserLeftSideLexeme(),
                optionTwo: getFactionChooserRightSideLexeme(),
            }), byId('factions'));
        });
        this.showSaved(args._private ?? {});
        this.connect();
    }
    showSaved(preferences) {
        Object.entries(preferences).forEach(([prefId, value]) => {
            const priority = PRIORITY_PREFERENCES.indexOf(Number(prefId));
            const side = SIDE_PREFERENCES.indexOf(Number(prefId));
            if (priority !== -1) {
                byId(`priorityDropdown_${priority}`).value = value === '-1' ? '0' : value;
            }
            else if (side !== -1) {
                byId(`switch_${side}`).checked = value !== '1';
            }
        });
    }
    connect() {
        FACTIONS.forEach((index) => {
            [index, index + 4].forEach((faction) => this.addInfo(faction));
            const dropdown = byId(`priorityDropdown_${index}`);
            dropdown.addEventListener('change', () => {
                collectAndSetRemaining(dropdown);
                this.actions.removeButtons();
                this.addDoneButtonIfNeeded();
                this.addIDontCareButton();
            });
        });
    }
    addInfo(faction) {
        const id = `factionInfo_${faction}`;
        this.tooltips.html(id, tplFactionBoard({ id: 0, faction }));
        const element = byId(id);
        element.addEventListener('click', () => this.bga.gameui.tooltips[id].open(element));
    }
    setActive(active) {
        if (!document.getElementById('factionChooser'))
            return;
        [...dropdowns(), ...switches()].forEach((control) => (control.disabled = !active));
        this.actions.removeButtons();
        if (active) {
            this.addDoneButtonIfNeeded();
            this.addIDontCareButton();
        }
        else {
            this.actions.button('buttonChange', _('I changed my mind!'), () => this.actions.perform('actChangedMind', {}, false), 'secondary');
        }
    }
    addDoneButtonIfNeeded() {
        if (!priorities().includes('0')) {
            this.actions.button('buttonConfirmPreferences', _('Save preferences'), () => this.save());
        }
    }
    save() {
        const factions = priorities();
        const sides = switches().map((checkbox) => (checkbox.checked ? '2' : '1'));
        PRIORITY_PREFERENCES.forEach((prefId, index) => this.setLater(prefId, Number(factions[index]), 100));
        SIDE_PREFERENCES.forEach((prefId, index) => this.setLater(prefId, Number(sides[index]), 500));
        this.actions.perform('actChooseFactionsPreferences', { factions: factions.join(';'), sides: sides.join(';') });
    }
    setLater(prefId, value, delay) {
        setTimeout(() => this.bga.userPreferences.set(prefId, value), delay + prefId * 10);
    }
    addIDontCareButton() {
        this.actions.button('buttonIDontCare', _("I don't care"), this.actions.confirm(getIDontCareFactionChooseLexeme(), () => {
            PRIORITY_PREFERENCES.forEach((prefId) => this.setLater(prefId, 0, 100));
            SIDE_PREFERENCES.forEach((prefId) => this.setLater(prefId, 0, 500));
            dropdowns().forEach((dropdown) => (dropdown.value = '0'));
            this.actions.perform('actIDontCare');
        }), 'alert');
    }
}
