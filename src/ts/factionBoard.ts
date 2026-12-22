import { addTemporaryClass, slide, turnFaceDown } from './anim.js';
import { Board } from './board.js';
import { all, byId, destroyAll, place, single, waitForDisappearance } from './dom.js';
import {
    getFactionActionLexeme,
    getFeatureAreaLexeme,
    getWorkersActionLexeme,
    withResourceIcons,
} from './lexemes.js';
import { Model } from './model.js';
import { getPlayerBoard } from './playerPanels.js';
import { Tooltips } from './tooltips.js';
import { tplFactionBoard, tplResourceBlock, tplResourceIcon, tplVirtualPlayerBoard, tplVirtualPlayerPile } from './tpls.js';

const PREFERENCE_SCROLLABLE = 402;
const SCROLLABLE_DISABLED = 0;
const ROWS: FsFactionRow[] = ['production', 'feature', 'actions'];

/** The second side of a faction is four sprites further */
function sprite(faction: number, side: number): number {
    return side === 1 ? faction + 4 : faction;
}

function random(min: number, max: number): number {
    return Math.floor(Math.random() * (max - min) + min);
}

function scatter(element: HTMLElement): void {
    element.style.marginLeft = `${random(-7, 7)}px`;
    element.style.marginTop = `${random(-7, 7)}px`;
    element.style.transform = `rotate(${random(-20, 20)}deg)`;
}

export class FactionBoards {
    constructor(
        private readonly bga: FsBga,
        private readonly model: Model,
        private readonly board: Board,
        private readonly tooltips: Tooltips,
    ) {}

    create(): void {
        this.model.orderedPlayers().forEach((player) => this.addPlayer(player));
        const { virtualPlayer } = this.model.data;
        if (virtualPlayer) {
            const { id, faction } = virtualPlayer;
            // Only to show whom it plays as: it has no Deals and uses no faction Action
            const board = faction === null ? tplVirtualPlayerBoard({ id }) : tplFactionBoard({ id, faction });
            const element = place(board, byId('board'));
            this.addNameAndLocations(element, virtualPlayer);
            this.addVirtualPlayerPiles(element, virtualPlayer);
        }
    }

    /** One at a time has cards: it discards a pile before it starts another */
    private addVirtualPlayerPiles(element: HTMLElement, { piles }: FsVirtualPlayer): void {
        const headers: Record<FsVirtualPlayerPile, string> = {
            attack: _('Attack pile'),
            merchant: _('Merchant Attack pile'),
            development: _('Development pile'),
        };
        (Object.keys(headers) as FsVirtualPlayerPile[]).forEach((pile) => {
            const cards = single(
                '.virtualPlayerPileCards',
                place(tplVirtualPlayerPile({ pile, header: headers[pile] }), element),
            );
            piles[pile].forEach((location) => this.board.addLocation(location, cards));
        });
    }

    private addNameAndLocations(element: HTMLElement, { id, locations }: FsPlayer | FsVirtualPlayer): void {
        single('.name', element).insertAdjacentHTML('beforeend', this.model.coloredPlayerName(id));
        ROWS.forEach((row) => {
            locations[row].forEach((location) => {
                this.board.addLocation(location, single(`.${row}`, element));
                if (location.isDefended) this.placeResourcesOnLocation(location.id, ['defence']);
                if (location.resources) this.placeResourcesOnLocation(location.id, location.resources);
            });
        });
    }

    private addPlayer(player: FsPlayer): void {
        const faction = sprite(player.faction, player.factionSide);
        const element = place(tplFactionBoard({ id: player.id, faction }), byId('board'));
        this.addNameAndLocations(element, player);
        (Object.entries(player.dealsResources) as [FsResourceName, number][]).forEach(([resource, amount]) => {
            this.addDeals(player.id, resource, amount);
        });
        Object.entries(player.usedFactionActions).forEach(([order, resources]) => {
            this.spendOnFactionAction(player.id, Number(order), Object.values(resources as FsPhpArray<FsResourceName>));
        });
        this.addTooltips(player.id, player.faction);
        if (this.bga.userPreferences.get(PREFERENCE_SCROLLABLE) === SCROLLABLE_DISABLED) {
            element.classList.remove('scrollable');
        }
    }

    preferenceChanged(prefId: number, value: number): void {
        if (prefId === PREFERENCE_SCROLLABLE) {
            byId('board').classList.toggle('scrollable', value !== SCROLLABLE_DISABLED);
        }
    }

    private addTooltips(playerId: number, faction: number): void {
        const icons = (lexeme: string) => withResourceIcons(lexeme, true);
        this.tooltips.html(`featureArea_${playerId}`, icons(getFeatureAreaLexeme()));
        this.tooltips.html(`spendWorkersArea_${playerId}`, icons(getWorkersActionLexeme()));
        this.tooltips.html(`actionsArea_${playerId}`, icons(getFactionActionLexeme(faction).join('<br/>')));
    }

    /** The factions are settled: recolour the players and show their boards */
    applyFactions(factions: FsApplyFactionsArgs): void {
        document.getElementById('factionChooser')?.remove();
        all('.factionBoard, #deckConnectionsBlock, #hand').forEach((element) => element.classList.remove('hidden'));
        this.model.orderedPlayers().forEach((player) => {
            const { color, faction, side } = factions[player.id];
            single(`#player_name_${player.id} a`).style.color = `#${color}`;
            single(`#faction_${player.id} .playername`).style.color = `#${color}`;
            single(`#faction_${player.id} .faction`).dataset.faction = String(sprite(faction, side));
            player.color = color;
            this.addTooltips(player.id, faction);
        });
    }

    private addDeals(playerId: number, resource: FsResourceName, amount: number): void {
        const deals = single(`#faction_${playerId} .deals`);
        const block =
            deals.querySelector<HTMLElement>(`.${resource}Block`) ??
            place(tplResourceBlock({ type: resource }), deals);
        for (let i = 0; i < amount; i++) {
            place(tplResourceIcon({ type: resource }), block);
        }
    }

    async makeDeal({ player_id, location, resource }: FsLocationDealMadeArgs): Promise<void> {
        if (player_id === this.model.currentPlayerId) {
            const card = byId(`location_${location.id}`);
            card.classList.add('turnAround', 'moving');
            addTemporaryClass(card, 'turning', 450);
            await waitForDisappearance('.turning');
            const deals = single(`#faction_${player_id} .deals`);
            await slide(this.bga, card, deals, { destroy: true, pos: { x: 50, y: 0 }, duration: 700 });
        }
        this.addDeals(player_id, resource, 1);
    }

    discardDeal({ player_id, discarded, newDiscardCount, resourceRemoved }: FsDealDiscardedArgs): Promise<void> {
        const icons = `#faction_${player_id} .deals .${resourceRemoved}Icon`;
        document.querySelector(icons)?.remove();
        if (!document.querySelector(icons)) {
            document.querySelector(`#faction_${player_id} .deals .${resourceRemoved}Block`)?.remove();
        }
        this.board.addLocation(discarded, single(`#faction_${player_id} .deals`));
        return this.board.moveToDiscard(discarded, newDiscardCount, player_id);
    }

    build({ player_id, factionRow, location }: FsLocationBuiltArgs): void {
        const row = single(`#faction_${player_id} .${factionRow}`);
        let card = document.getElementById(`location_${location.id}`);
        if (card) {
            card.classList.remove('selected');
        } else {
            card = this.board.addLocation(location, getPlayerBoard(this.bga, player_id), true);
        }
        slide(this.bga, card, row, { phantomEnd: true });
    }

    ruin(locationId: number): void {
        const card = byId(`location_${locationId}`);
        this.board.removeWreckage(card);
        destroyAll(`#location_${locationId} .resourceIcon`);
        turnFaceDown(this.bga, card);
    }

    /** A hand card goes face down among the Features: only its owner's page knows which one it is */
    addRuins({ player_id, ruinsId }: FsRuinsAddedArgs): void {
        const inHand = document.getElementById(`location_${ruinsId}`);
        const card =
            inHand ??
            this.board.addLocation({ id: ruinsId, isRuined: true }, getPlayerBoard(this.bga, player_id), true);
        slide(this.bga, card, single(`#faction_${player_id} .feature`), {
            phantomEnd: true,
            turn: inHand ? 'down' : null,
        });
    }

    async placeResourcesOnLocation(locationId: number, resources: FsResourceName[]): Promise<void> {
        await waitForDisappearance('.moving');
        resources.forEach((type) => {
            scatter(place(tplResourceIcon({ type }), single(`#location_${locationId} .resources`)));
        });
    }

    removeResourceFromLocation({ locationId, resourceName }: FsResourcesLocationChangedArgs): void {
        document.querySelector(`#location_${locationId} .resources .${resourceName}Icon`)?.remove();
    }

    spendOnFactionAction(playerId: number, order: number, resources: FsResourceName[]): void {
        const area = single(`#faction_${playerId} .spent[data-order="${order}"]`);
        resources.forEach((type) => scatter(place(tplResourceIcon({ type }), area)));
    }

    /** Cleanup */
    clearSpentResources(): void {
        destroyAll('.spentArea .resourceIcon, .actions .resourceIcon, .production .resourceIcon');
    }
}
