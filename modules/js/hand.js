import { addTemporaryClass, slide, wait } from './anim.js';
import { all, byId, place, single, waitForDisappearance } from './dom.js';
import { getSelectorAllLexeme, getSelectorConnectionsLexeme, getSelectorLocationsLexeme } from './lexemes.js';
import { tplCollapsedText, tplHand, tplSelector } from './tpls.js';
const FILTERS = ['all', 'locations', 'connections'];
export class Hand {
    constructor(bga, model, board) {
        this.bga = bga;
        this.model = model;
        this.board = board;
        this.drawing = Promise.resolve();
    }
    create() {
        place(tplHand(), byId('board'));
        if (this.model.isSpectator())
            return;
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
    createFilter() {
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
    locations() {
        return all('#handLocations .location');
    }
    connections() {
        return all('#handConnections .connection');
    }
    draw(args) {
        this.drawing = this.addDrawnLocations(args);
    }
    async addDrawnLocations({ new: drawn, disableAnimation }) {
        await waitForDisappearance('.moving, .turnAround');
        for (const [position, location] of Object.entries(drawn)) {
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
            if (this.bga.gameui.bgaAnimationsActive())
                await wait(500);
        }
        this.board.updateOverlap();
    }
}
