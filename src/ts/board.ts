import { addTemporaryClass, changeParent, dealFrom, fadeOutAndDestroyAll, slide, animDur } from './anim.js';
import { all, byId, destroyAll, place, single, waitForDisappearance } from './dom.js';
import {
    getConnectionsSpendLexeme,
    getDeckLexeme,
    getDiscardLexeme,
    getRoundLexeme,
    getExpandConnectionsLexeme,
    getExpandLocationsLexeme,
    withResourceIcons,
} from './lexemes.js';
import { Model } from './model.js';
import { getPlayerBoard } from './playerPanels.js';
import { aimAt, animated, Popup } from './popup.js';
import { locationCard, Tooltips } from './tooltips.js';
import { unreleased } from './unreleased.js';
import {
    tplArrowUp,
    tplBoard,
    tplCollapsedText,
    tplConnection,
    tplDeckConnections,
    tplEye,
    tplHeader,
    tplKeepCard,
    tplWreckageToken,
} from './tpls.js';

/** The board itself: deck, discard pile, Connections and Lookout, and how cards move between them */
export class Board {
    private reshuffles = 0;
    /** A pick can arrive before the Lookout cards are placed, its notification waits for this */
    private lookoutShown: Promise<void> = Promise.resolve();
    /** What the Lookout showed last, to tell newly dealt cards from the rest. Unknown after a page load */
    private lookoutIds: Set<number> | null = null;
    private readonly keepPopup: Popup;

    constructor(
        private readonly bga: FsBga,
        private readonly model: Model,
        private readonly tooltips: Tooltips,
    ) {
        this.keepPopup = new Popup(bga, 'keepCards', () => unreleased('Show cards'));
    }

    create(): void {
        place(tplBoard(), this.bga.gameArea.getElement());
        const toTop = byId('toTop');
        place(tplArrowUp(), toTop);
        toTop.addEventListener('click', () => this.scrollToTop());
    }

    createDeckAndConnections(): void {
        const { data } = this.model;
        place(tplDeckConnections(), byId('board'));
        place(tplArrowUp(), byId('collapseButton'));
        this.addPeekConnections();
        place(tplHeader({ text: `${getDeckLexeme()}: `, value: data.deck }), byId('deckHeader'));
        place(tplHeader({ text: `${getDiscardLexeme()}: `, value: data.discard }), byId('discardHeader'));
        place(tplHeader({ text: `${getRoundLexeme()}: `, value: data.round }), byId('roundHeader'));
        place(tplCollapsedText({ text: getExpandConnectionsLexeme() }), byId('connections'), 'first');
        place(tplCollapsedText({ text: getExpandLocationsLexeme() }), byId('lookout'));
        this.addLocation({ isRuined: true }, byId('deck'));
        const discardTop = this.addLocation(data.discardLastLocation ?? {}, byId('discard'));
        if (!data.discardLastLocation) {
            discardTop.classList.add('placeholder');
        }
        const header = withResourceIcons(getConnectionsSpendLexeme(), true);
        place(tplHeader({ text: header, value: '' }), byId('connections'), 'first');
        this.addConnections(data.connections);
        byId('collapseButton').addEventListener('click', () => this.toggleCollapsed());
    }

    /** Holding the eye shows the Connections instead of the Lookout */
    private addPeekConnections(): void {
        const eye = place(tplEye(), byId('deckConnectionsBlock'));
        eye.classList.add('hidden');
        const show = (visible: boolean) => () => {
            byId('lookout').classList.toggle('hidden', visible);
            byId('connections').classList.toggle('hidden', !visible);
        };
        eye.addEventListener('touchstart', show(true));
        eye.addEventListener('touchend', show(false));
        eye.addEventListener('mousedown', show(true));
        eye.addEventListener('mouseup', show(false));
        eye.addEventListener('mouseleave', show(false));
    }

    private toggleCollapsed(): void {
        const block = byId('deckConnectionsBlock');
        block.classList.toggle('collapsing');
        // The cards are hidden with a slight delay
        setTimeout(() => {
            block.classList.toggle('collapsing');
            block.classList.toggle('collapsed');
        }, animDur(100));
    }

    scrollToTop(): void {
        single('#topbar').scrollIntoView({ behavior: 'smooth' });
    }

    addLocation(location: FsLocationView, destination: HTMLElement, isFirst: boolean = false): HTMLElement {
        const element = place(locationCard(location), destination, isFirst ? 'first' : 'last');
        this.tooltips.location(location);
        if (location.typeCount !== undefined) element.dataset.types = String(location.typeCount);
        if (location.id !== undefined && location.sprite === undefined) element.dataset.hidden = '';
        this.placeWreckage(element, location.wreckedIcons ?? []);
        return element;
    }

    /** The card on the table has got a new id: its element and tooltip go by that one from now on */
    renumber(oldId: number, location: FsLocation): void {
        this.tooltips.remove(`location_${oldId}`);
        byId(`location_${oldId}`).id = `location_${location.id}`;
        this.tooltips.location(location);
    }

    /** Redraws the Wreckage tokens of a Location that is on the table */
    setWreckage({ id, wreckedIcons }: FsLocation): void {
        const element = document.getElementById(`location_${id}`);
        if (element) this.placeWreckage(element, wreckedIcons);
    }

    removeWreckage(element: HTMLElement): void {
        all('.wreckageToken', element).forEach((token) => token.remove());
    }

    private placeWreckage(element: HTMLElement, positions: number[]): void {
        this.removeWreckage(element);
        positions.forEach((position) => place(tplWreckageToken({ position }), element));
    }

    addConnection(connection: FsConnection | null, destination: HTMLElement): void {
        if (connection === null) {
            place(tplConnection({ id: 0, sprite: 0, additionalClass: ' back' }), destination);
            return;
        }
        place(tplConnection({ id: connection.id, sprite: connection.sprite, additionalClass: '' }), destination);
        this.tooltips.connection(connection);
    }

    private addConnections(connections: (FsConnection | null)[]): void {
        connections.forEach((connection) => this.addConnection(connection, byId('connectionsCards')));
    }

    newConnections({ connections }: FsNewConnectionsArgs): void {
        // A new round: its Lookout is not dealt yet
        this.lookoutIds = new Set();
        destroyAll('#connections .connection');
        this.addConnections(connections);
    }

    takeConnection({ id, player_id }: Pick<FsConnectionTakenArgs, 'id' | 'player_id'>): void {
        const card = byId(`connection_${id}`);
        const clone = card.cloneNode(true) as HTMLElement;
        const isFirst = single('#deckConnectionsBlock .connection') === card;
        clone.id = 'connection_0';
        clone.classList.add('back');
        clone.classList.remove('selectable');
        const parent = card.parentElement!;
        if (player_id === this.model.currentPlayerId) {
            slide(this.bga, card, 'handConnections');
        } else {
            slide(this.bga, card, getPlayerBoard(this.bga, player_id), { destroy: true });
        }
        parent.insertBefore(clone, isFirst ? parent.firstChild : null);
    }

    /** Played or discarded */
    removeConnection(id: number): void {
        fadeOutAndDestroyAll(`#connection_${id}`);
    }

    setDeckCount(count: number): void {
        single('#deckHeader .headerValue').innerText = String(count);
    }

    setRound(round: number): void {
        single('#roundHeader .headerValue').innerText = String(round);
    }

    setDiscardCount(count: number): void {
        single('#discardHeader .headerValue').innerText = String(count);
    }

    showLastRound(): void {
        this.bga.gameArea.addLastTurnBanner(_('This is the last round!'));
    }

    removeLastRound(): void {
        document.getElementById('lastRound')?.remove();
    }

    /** Of its header, if the deck is not shown: its block is collapsed or narrow */
    private deckRect(): DOMRect {
        const deck = byId('deck').getBoundingClientRect();
        return deck.width > 0 ? deck : byId('deckHeader').getBoundingClientRect();
    }

    /** The drawn cards to keep one of, in a popup: they fly into it from the deck */
    showCardsToKeep(locations: FsLocation[], onCard: (element: HTMLElement, id: number) => void): void {
        const panel = this.keepPopup.show(locations.map((_location, index) => tplKeepCard({ index })).join(''));
        const slots = all('.keepCard', panel);
        locations.forEach((location, index) => {
            onCard(this.addLocation(location, single('.keepCardInner', slots[index])), location.id);
        });
        if (!this.bga.gameui.bgaAnimationsActive()) return;

        const { x, y, width, height } = this.deckRect();
        // Scrolled away: from the edge of the screen on that side, so that the flight is seen
        const from = new DOMRect(x, Math.min(Math.max(y, -height), window.innerHeight), width, height);
        slots.forEach(async (slot) => {
            slot.style.setProperty('--deck-scale', String(Math.min(1, from.width / slot.offsetWidth)));
            aimAt(slot, from);
            await animated(slot, 'flying', true);
            slot.classList.remove('flying');
        });
    }

    /** The kept card goes to the hand; the popup closes once the discarded ones have left it too */
    async keepCard({ location, newPosition }: FsCardKeptArgs): Promise<void> {
        document.getElementById('keepCards')?.classList.add('leaving');
        waitForDisappearance('#keepCards .location').then(() => this.keepPopup.close());
        const shown = document.getElementById(`location_${location.id}`);
        const element = shown ?? this.addLocation(location, byId('deckBlock'), true);
        await slide(this.bga, element, 'handLocations', {
            phantom: true,
            targetPos: newPosition,
            turn: shown === null ? 'up' : null,
        });
        addTemporaryClass(element, 'justPickedSlide', 2000);
        this.updateOverlap();
    }

    showLookout(args: FsPhaseOneLookoutChooseArgs, onCard: (element: HTMLElement, id: number) => void): void {
        this.lookoutShown = this.placeLookout(args, onCard);
    }

    private async placeLookout(
        { locations, deckCount }: FsPhaseOneLookoutChooseArgs,
        onCard: (element: HTMLElement, id: number) => void,
    ): Promise<void> {
        const known = this.lookoutIds;
        this.lookoutIds = new Set(locations.map(({ id }) => id));
        const dealt = known === null ? [] : locations.filter(({ id }) => !known.has(id));
        byId('lookout').classList.remove('hidden');
        byId('connections').classList.add('hidden');
        await waitForDisappearance('.moving');
        destroyAll('#lookout .location');
        locations.forEach((location) => onCard(this.addLocation(location, byId('lookout')), location.id));
        this.setDeckCount(deckCount);
        byId('deckConnectionsBlock').classList.remove('collapsed');
        byId('collapseButton').classList.add('hidden');
        byId('peekConnections').classList.remove('hidden');
        this.updateOverlap();
        if (!this.bga.gameui.bgaAnimationsActive()) return;

        const deck = this.deckRect();
        await Promise.all(dealt.map(({ id }, index) => dealFrom(byId(`location_${id}`), deck, index * 200)));
    }

    async hideLookout(): Promise<void> {
        byId('collapseButton').classList.remove('hidden');
        byId('peekConnections').classList.add('hidden');
        // The discards of phase one, then the card being picked up from the deck
        await waitForDisappearance('.discarding');
        await waitForDisappearance('.moving');
        byId('lookout').classList.add('hidden');
        byId('connections').classList.remove('hidden');
    }

    async pickLocation({ source, player_id, location, newPosition }: FsLocationPickedArgs): Promise<void> {
        await waitForDisappearance('.moving');
        if (source === 'lookout') {
            await this.lookoutShown;
            const id = `location_${location.id}`;
            if (player_id === this.model.currentPlayerId) {
                await slide(this.bga, id, 'handLocations', { phantom: true, targetPos: newPosition });
                addTemporaryClass(byId(id), 'justPickedSlide', 2000);
            } else {
                slide(this.bga, id, getPlayerBoard(this.bga, player_id), { destroy: true });
            }
        }
    }

    /** From the Lookout or the deck to its State. The next notification waits, so that cards arrive one by one */
    async giveToVirtualPlayer(args: FsVirtualPlayerGetsLocationArgs): Promise<void> {
        const { player_id, location, factionRow, source, deckCount } = args;
        await waitForDisappearance('.moving');
        if (source === 'lookout') await this.lookoutShown;
        const shown = document.getElementById(`location_${location.id}`);
        const card = shown ?? this.addLocation(location, byId('deckBlock'), true);
        this.setDeckCount(deckCount);
        await slide(this.bga, card, single(`#faction_${player_id} .${factionRow}`), {
            phantomEnd: true,
            turn: shown === null ? 'up' : null,
        });
        this.updateOverlap();
    }

    /** From the deck to its pile. The next notification, the result, waits for it */
    async revealVirtualPlayerCard({ player_id, location, pile, deckCount }: FsVirtualPlayerRevealsCardArgs): Promise<void> {
        await waitForDisappearance('.moving');
        this.setDeckCount(deckCount);
        const card = this.addLocation(location, byId('deckBlock'), true);
        const cards = single(`#faction_${player_id} [data-pile="${pile}"] .virtualPlayerPileCards`);
        await slide(this.bga, card, cards, { phantomEnd: true, turn: 'up' });
        this.updateOverlap();
    }

    /** `location`, the last one revealed, ends up on top of the discard pile */
    async discardVirtualPlayerPile({ player_id, location, newDiscardCount }: FsVirtualPlayerDiscardsPileArgs): Promise<void> {
        await waitForDisappearance('.moving');
        const collapsed = document.querySelector('#deckConnectionsBlock.collapsed') !== null;
        const others = all(`#faction_${player_id} .virtualPlayerPile .location:not(#location_${location.id})`);
        await Promise.all([
            ...others.map((card) => slide(this.bga, card, collapsed ? 'discardHeader' : 'discard', { destroy: true })),
            this.moveToDiscard(location, newDiscardCount, player_id),
        ]);
        this.updateOverlap();
    }

    reshuffle({ deckCount, discardCount }: FsLocationsReshuffleArgs): void {
        this.setDeckCount(deckCount);
        this.setDiscardCount(discardCount);
        // Not the old top card: it comes back from the deck, and its id has to be free by then
        this.reshuffles++;
        destroyAll('#discard .location');
        this.addLocation({}, byId('discard')).classList.add('placeholder');
    }

    async discardLocation(args: FsLocationDiscardedArgs): Promise<void> {
        const { location, player_id, newDiscardCount, discardResources } = args;
        const reshuffles = this.reshuffles;
        byId('board').classList.add('discarding');
        await waitForDisappearance('.moving');

        all(`#location_${location.id} .resourceIcon`).forEach((icon, index) => {
            if (discardResources) {
                const type = Array.from(icon.classList).find((name) => name !== 'resourceIcon')!.replace('Icon', '');
                const target = single(`.${type}`, this.bga.playerPanels.getElement(player_id));
                slide(this.bga, icon, target, { delay: index * 70, destroy: true });
            } else {
                icon.remove();
            }
        });
        await waitForDisappearance('.moving');
        await this.moveToDiscard(location, newDiscardCount, player_id, reshuffles);
        this.updateOverlap();
        byId('board').classList.remove('discarding');
    }

    /** The card on the table. Another player's hidden Ruins gets its front, known now that it is discarded */
    private withFront(location: FsLocation): HTMLElement | null {
        const element = document.getElementById(`location_${location.id}`);
        if (element?.dataset.hidden === undefined) return element;

        const { parentElement, nextSibling } = element;
        element.remove();
        const card = this.addLocation({ ...location, isRuined: true }, parentElement!);
        parentElement!.insertBefore(card, nextSibling);
        return card;
    }

    async moveToDiscard(
        location: FsLocation,
        newDiscardCount: number,
        playerId: number,
        reshuffles: number = this.reshuffles,
    ): Promise<void> {
        const element =
            this.withFront(location) ?? this.addLocation(location, getPlayerBoard(this.bga, playerId), true);
        this.removeWreckage(element);
        if (document.querySelector('#deckConnectionsBlock.collapsed')) {
            await slide(this.bga, element, 'discardHeader', { destroy: false });
            changeParent(element, byId('discard'), true);
        } else {
            await slide(this.bga, element, 'discard');
            element.classList.remove('back');
        }
        // The discard pile went back into the deck while the card was on its way there
        if (reshuffles !== this.reshuffles) {
            element.remove();
            return;
        }
        destroyAll(`#discard .location:not(#location_${location.id})`);
        this.setDiscardCount(newDiscardCount);
    }

    watchResize(): void {
        window.addEventListener('resize', () => this.updateOverlap(), true);
    }

    /** Rows overlap their cards unless all of them fit side by side */
    updateOverlap(): void {
        const cardWidth = Math.max(single('.location').offsetWidth, 169);
        const rowWidth = (cards: number, gap: number) => cardWidth * cards + (cards - 1) * gap;
        const fits = (element: Element, condition: boolean) => element.classList.toggle('notTooManyChildren', condition);

        if (!this.model.isSpectator()) {
            const hand = byId('handLocations');
            fits(hand, hand.offsetWidth > rowWidth(all('.locationImage', hand).length, 5));
        }
        all('.cardsBlock').forEach((row) => fits(row, row.offsetWidth > rowWidth(row.childElementCount, 4)));

        const lookout = byId('lookout');
        if (!lookout.classList.contains('hidden')) {
            fits(lookout, window.innerWidth * 0.7 > rowWidth(all('.location', lookout).length, 5));
        }
        // 1366 is the iPad Pro width, but with 4 players even that is too small
        const narrowWidth = this.model.playerCount === 4 ? 1500 : 1366;
        byId('deckConnectionsBlock').classList.toggle('narrow', window.innerWidth <= narrowWidth);
    }
}
