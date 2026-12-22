import { addTemporaryClass, slide, wait } from './anim.js';
import { Board } from './board.js';
import { all, byId, place, single, waitForDisappearance } from './dom.js';
import { getSelectorAllLexeme, getSelectorConnectionsLexeme, getSelectorLocationsLexeme } from './lexemes.js';
import { Model } from './model.js';
import { tplCollapsedText, tplHand, tplSelector } from './tpls.js';

const FILTERS = ['all', 'locations', 'connections'] as const;

export class Hand {
    /** States that mark the hand wait until the drawn cards are in it */
    drawing: Promise<void> = Promise.resolve();

    constructor(
        private readonly bga: FsBga,
        private readonly model: Model,
        private readonly board: Board,
    ) {}

    create(): void {
        place(tplHand(), byId('board'));
        if (this.model.isSpectator()) return;

        this.createFilter();
        const { hand, connections } = this.model.player(this.model.currentPlayerId);
        const locations = byId('handLocations');
        hand.forEach((location) => this.board.addLocation(location, locations));
        connections.forEach((connection) => this.board.addConnection(connection, byId('handConnections')));

        locations.addEventListener('scroll', () => {
            const atRight = locations.scrollLeft + locations.clientWidth >= locations.scrollWidth - 1;
            locations.classList.toggle('mask-hide-right', atRight);
            locations.classList.toggle('mask-hide-left', locations.scrollLeft <= 1);
        });
        locations.classList.add('mask-hide-left');
    }

    private createFilter(): void {
        place(tplSelector(), byId('hand'), 'first');
        const lexemes = {
            all: getSelectorAllLexeme(),
            locations: getSelectorLocationsLexeme(),
            connections: getSelectorConnectionsLexeme(),
        };
        ['unselected', 'selected'].forEach((layer) => {
            FILTERS.forEach((filter) => {
                place(tplCollapsedText({ text: lexemes[filter] }), single(`#handSelector #${layer} .${filter}Block`));
            });
        });
        FILTERS.forEach((filter) => {
            single(`#handSelector #clickArea .${filter}Block`).addEventListener('click', () => {
                byId('hand').classList.remove(...FILTERS);
                byId('hand').classList.add(filter);
            });
        });
    }

    locations(): HTMLElement[] {
        return all('#handLocations .location');
    }

    connections(): HTMLElement[] {
        return all('#handConnections .connection');
    }

    draw(args: FsLocationsDrawnArgs): void {
        this.drawing = this.addDrawnLocations(args);
    }

    private async addDrawnLocations({ new: drawn, disableAnimation }: FsLocationsDrawnArgs): Promise<void> {
        await waitForDisappearance('.moving, .turnAround');
        for (const [position, location] of Object.entries(drawn) as [string, FsLocation][]) {
            if (disableAnimation) {
                this.board.addLocation(location, byId('handLocations'));
                continue;
            }
            const element = this.board.addLocation(location, byId('deckBlock'), true);
            slide(this.bga, element, 'handLocations', {
                phantomEnd: true,
                targetPos: parseInt(position, 10),
                turn: 'up',
            });
            addTemporaryClass(element, 'justPicked', 3000);
            // One card after another, unless a replay (or a test) is fast-forwarding
            if (this.bga.gameui.bgaAnimationsActive()) await wait(500);
        }
        this.board.updateOverlap();
    }
}
