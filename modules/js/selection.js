import { all, byId, destroyAll, place, single } from './dom.js';
import { tplWreckTarget } from './tpls.js';
function extractId(element, prefix) {
    return parseInt(element.id.replace(`${prefix}_`, ''), 10);
}
export class Selection {
    constructor(model, actions) {
        this.model = model;
        this.actions = actions;
        this.listeners = new AbortController();
        this.marked = [];
        this.pressed = null;
    }
    clear() {
        this.listeners.abort();
        this.listeners = new AbortController();
        this.marked.forEach((element) => element.classList.remove('selectable', 'selected'));
        this.marked = [];
        all('.unselectable').forEach((element) => element.classList.remove('unselectable'));
    }
    onClick(element, callback) {
        const { signal } = this.listeners;
        element.addEventListener('pointerdown', (event) => {
            event.preventDefault();
            event.stopPropagation();
            this.pressed = element;
        }, { signal });
        element.addEventListener('pointerup', (event) => {
            event.preventDefault();
            event.stopPropagation();
            if (this.pressed === element)
                callback();
        }, { signal });
    }
    selectable(element) {
        this.mark(element, 'selectable');
    }
    selected(element) {
        this.mark(element, 'selected');
    }
    unselectable(element) {
        element.classList.add('unselectable');
    }
    mark(element, className) {
        element.classList.add(className);
        this.marked.push(element);
    }
    allSelectableAndClickable(elements, callback) {
        elements.forEach((element) => {
            this.selectable(element);
            this.onClick(element, () => callback(element));
        });
    }
    allSelectedAndClickable(elements, callback) {
        elements.forEach((element) => {
            this.selected(element);
            this.onClick(element, () => callback(element));
        });
    }
    wreckTargets(locations, callback, className = 'selectable') {
        Object.entries(locations).forEach(([id, positions]) => {
            const card = byId(`location_${id}`);
            card.classList.remove('unselectable');
            positions.forEach((position) => {
                const target = place(tplWreckTarget({ position }), card);
                this.mark(target, className);
                this.onClick(target, () => callback(Number(id), position));
            });
        });
    }
    removeWreckTargets() {
        destroyAll('.wreckTarget');
    }
    locations(locator, action, allowed) {
        const drawsCard = allowed;
        all(locator).forEach((location) => {
            const id = extractId(location, 'location');
            if (id in drawsCard) {
                location.classList.remove('unselectable');
                this.selectable(location);
                this.onClick(location, () => this.actions.confirmDraw(() => this.actions.perform(action, { id }), drawsCard[id])());
            }
            else {
                this.unselectable(location);
            }
        });
    }
    unselectableLocations(locator) {
        this.locations(locator, '', []);
    }
    connections(allowed, inHand, action) {
        const container = inHand ? '#handConnections' : '#deckConnectionsBlock';
        all(`${container} .connection:not(.back)`).forEach((connection) => {
            const id = extractId(connection, 'connection');
            if (allowed.includes(id)) {
                this.selectable(connection);
                this.onClick(connection, () => this.actions.perform(action, { id }));
            }
            else {
                this.unselectable(connection);
            }
        });
    }
    ownLocation(action, allowed) {
        this.unselectableLocations('.location');
        this.unselectableLocations('.connection');
        this.locations(`#faction_${this.model.currentPlayerId} .location`, action, allowed);
    }
    panelResources(panel, resources, action, argsOf) {
        all('.resource', panel).forEach((element) => {
            const resource = Array.from(element.classList).find((name) => resources.includes(name));
            if (resource) {
                this.selectable(element);
                this.onClick(element, () => this.actions.perform(action, argsOf(resource)));
            }
        });
    }
    area(className, action, args = {}) {
        const area = single(`#faction_${this.model.currentPlayerId} .${className}`);
        this.selectable(area);
        this.onClick(area, () => this.actions.perform(action, args));
    }
}
