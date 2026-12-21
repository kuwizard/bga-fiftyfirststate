import { Actions } from './actions.js';
import { all, byId, destroyAll, place, single } from './dom.js';
import { Model } from './model.js';
import { tplWreckTarget } from './tpls.js';

function extractId(element: Element, prefix: 'location' | 'connection'): number {
    return parseInt(element.id.replace(`${prefix}_`, ''), 10);
}

/** What can be clicked in the current state; clear() on leaving it */
export class Selection {
    private listeners = new AbortController();
    private marked: Element[] = [];
    private pressed: Element | null = null;

    constructor(
        private readonly model: Model,
        private readonly actions: Actions,
    ) {}

    clear(): void {
        this.listeners.abort();
        this.listeners = new AbortController();
        this.marked.forEach((element) => element.classList.remove('selectable', 'selected'));
        this.marked = [];
        all('.unselectable').forEach((element) => element.classList.remove('unselectable'));
    }

    /** A click only counts when it starts and ends on the same element */
    onClick(element: HTMLElement, callback: () => void): void {
        const { signal } = this.listeners;
        element.addEventListener(
            'pointerdown',
            (event) => {
                event.preventDefault();
                event.stopPropagation();
                this.pressed = element;
            },
            { signal },
        );
        element.addEventListener(
            'pointerup',
            (event) => {
                event.preventDefault();
                event.stopPropagation();
                if (this.pressed === element) callback();
            },
            { signal },
        );
    }

    selectable(element: Element): void {
        this.mark(element, 'selectable');
    }

    selected(element: Element): void {
        this.mark(element, 'selected');
    }

    unselectable(element: Element): void {
        element.classList.add('unselectable');
    }

    private mark(element: Element, className: string): void {
        element.classList.add(className);
        this.marked.push(element);
    }

    allSelectableAndClickable(elements: HTMLElement[], callback: (element: HTMLElement) => void): void {
        elements.forEach((element) => {
            this.selectable(element);
            this.onClick(element, () => callback(element));
        });
    }

    allSelectedAndClickable(elements: HTMLElement[], callback: (element: HTMLElement) => void): void {
        elements.forEach((element) => {
            this.selected(element);
            this.onClick(element, () => callback(element));
        });
    }

    /** A clickable area over each of those Type icons; their Locations are not greyed out */
    wreckTargets(
        locations: FsIdMap<number[]>,
        callback: (locationId: number, position: number) => void,
        className: 'selectable' | 'selected' = 'selectable',
    ): void {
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

    removeWreckTargets(): void {
        destroyAll('.wreckTarget');
    }

    /** Clicking an allowed Location sends the action with its id; the others are greyed out */
    locations(locator: string, action: string, allowed: FsAllowedLocations): void {
        const drawsCard = allowed as FsIdMap<boolean>;
        all(locator).forEach((location) => {
            const id = extractId(location, 'location');
            if (id in drawsCard) {
                location.classList.remove('unselectable');
                this.selectable(location);
                this.onClick(location, () =>
                    this.actions.confirmDraw(() => this.actions.perform(action, { id }), drawsCard[id])(),
                );
            } else {
                this.unselectable(location);
            }
        });
    }

    unselectableLocations(locator: string): void {
        this.locations(locator, '', []);
    }

    connections(allowed: number[], inHand: boolean, action: string): void {
        const container = inHand ? '#handConnections' : '#deckConnectionsBlock';
        all(`${container} .connection:not(.back)`).forEach((connection) => {
            const id = extractId(connection, 'connection');
            if (allowed.includes(id)) {
                this.selectable(connection);
                this.onClick(connection, () => this.actions.perform(action, { id }));
            } else {
                this.unselectable(connection);
            }
        });
    }

    /** One of the viewer's own Locations, everything else greyed out */
    ownLocation(action: string, allowed: FsAllowedLocations): void {
        this.unselectableLocations('.location');
        this.unselectableLocations('.connection');
        this.locations(`#faction_${this.model.currentPlayerId} .location`, action, allowed);
    }

    /** The resource icons on another player's panel; `argsOf` is what the action takes for the one clicked */
    panelResources(
        panel: HTMLElement,
        resources: FsResourceName[],
        action: string,
        argsOf: (resource: FsResourceName) => object,
    ): void {
        all('.resource', panel).forEach((element) => {
            const resource = Array.from(element.classList).find((name) => resources.includes(name as FsResourceName));
            if (resource) {
                this.selectable(element);
                this.onClick(element, () => this.actions.perform(action, argsOf(resource as FsResourceName)));
            }
        });
    }

    /** An area of the viewer's own faction board */
    area(className: string, action: string, args: object = {}): void {
        const area = single(`#faction_${this.model.currentPlayerId} .${className}`);
        this.selectable(area);
        this.onClick(area, () => this.actions.perform(action, args));
    }
}
