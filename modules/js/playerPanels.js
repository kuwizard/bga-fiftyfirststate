import { slide, wait } from './anim.js';
import { all, byId, place, single, waitForDisappearance } from './dom.js';
import { tplFirstPlayer, tplKeyhole, tplPlayerBoard, tplVirtualPlayerPanel } from './tpls.js';
export function getPlayerBoard(bga, playerId) {
    return bga.playerPanels.getElement(playerId).closest('.player-board');
}
function createCounter(element, value) {
    const counter = new ebg.counter();
    counter.create(element);
    counter.setValue(value);
    return counter;
}
export class Panels {
    constructor(bga, model) {
        this.bga = bga;
        this.model = model;
        this.counters = {};
        this.sticky = null;
        this.scrollPending = false;
    }
    create() {
        this.model.orderedPlayers().forEach((player) => this.addPlayer(player));
        if (this.model.data.virtualPlayer)
            this.addVirtualPlayer(this.model.data.virtualPlayer);
    }
    addVirtualPlayer({ id, name, color, score, passed }) {
        document.getElementById(`overall_player_board_${id}`)?.remove();
        this.bga.playerPanels.addAutomataPlayerPanel(id, _(name), { color, score, iconClass: 'virtualPlayerIcon' });
        this.model.data.players[id] = { id, name: _(name), color };
        const panel = place(tplVirtualPlayerPanel(), this.bga.playerPanels.getElement(id));
        this.addKeyhole(id, single('.cardsAndStuff', panel));
        this.setPassed(id, passed);
    }
    addKeyhole(playerId, parent) {
        place(tplKeyhole({ pId: playerId }), parent).addEventListener('click', () => {
            single(`#faction_${playerId}`).scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }
    addPlayer(player) {
        this.setPassed(player.id, player.passed);
        const panel = this.bga.playerPanels.getElement(player.id);
        place(tplPlayerBoard({ ...player.resources, pId: player.id }), panel);
        this.counters[player.id] = {};
        Object.entries(player.resources).forEach(([resource, amount]) => {
            this.counters[player.id][resource] = createCounter(single(`.${resource}Value`, panel), amount);
            if (amount === 0) {
                single(`.${resource}Icon`, panel).classList.add('blurred');
            }
        });
        if (player.id === this.model.currentPlayerId) {
            this.pinOrUnpin();
            window.addEventListener('scroll', () => {
                if (!this.scrollPending) {
                    setTimeout(() => {
                        this.pinOrUnpin();
                        this.scrollPending = false;
                    }, 50);
                }
                this.scrollPending = true;
            });
        }
        else {
            this.addKeyhole(player.id, single('.cardsAndStuff', panel));
        }
        if (player.isFirst) {
            place(tplFirstPlayer(), single('.firstPlayerWrapper', panel));
        }
        if (this.model.playerCount === 4) {
            single('.playerResourcesWrapper', panel).classList.add('fourplayers');
        }
    }
    setPassed(playerId, passed = true) {
        const sticky = document.getElementById('sticky');
        const element = playerId === this.model.currentPlayerId && sticky ? sticky : getPlayerBoard(this.bga, playerId);
        element.classList.toggle('passed', passed);
        this.model.player(playerId).passed = passed;
    }
    unpassAll() {
        this.model.orderedPlayers().forEach((player) => this.setPassed(player.id, false));
        const { virtualPlayer } = this.model.data;
        if (virtualPlayer)
            this.setPassed(virtualPlayer.id, false);
    }
    pinOrUnpin() {
        const playerId = this.model.currentPlayerId;
        const board = getPlayerBoard(this.bga, playerId);
        const resources = single('.playerResourcesWrapper .playerResources', this.bga.playerPanels.getElement(playerId));
        const passed = this.model.player(playerId).passed;
        if (resources.getBoundingClientRect().y < 0) {
            if (!document.getElementById('sticky')) {
                const pinned = resources.cloneNode(true);
                pinned.id = 'sticky';
                board.append(pinned);
                if (passed)
                    pinned.classList.add('passed');
                board.classList.remove('passed');
                const sticky = {};
                Object.entries(this.counters[playerId]).forEach(([resource, counter]) => {
                    if (resource !== 'card') {
                        sticky[resource] = createCounter(single(`.${resource}Value`, pinned), counter.getValue());
                    }
                });
                this.sticky = sticky;
            }
            byId('toTop').style.visibility = 'unset';
        }
        else {
            if (this.sticky) {
                if (passed)
                    board.classList.add('passed');
                Object.entries(this.sticky).forEach(([resource, counter]) => {
                    this.counters[playerId][resource].setValue(counter.getValue());
                });
                document.getElementById('sticky')?.remove();
                this.sticky = null;
            }
            byId('toTop').style.visibility = 'hidden';
        }
        if (document.querySelector('.mobile_version')) {
            this.fixStickyForMobile();
        }
    }
    fixStickyForMobile() {
        const sticky = document.getElementById('sticky');
        if (!sticky)
            return;
        const pageTitle = document.querySelector('.fixed-page-title');
        if (!pageTitle) {
            sticky.classList.remove('statusBar');
            return;
        }
        sticky.classList.add('statusBar');
        const zoom = sticky.getBoundingClientRect().width / parseFloat(getComputedStyle(sticky).width);
        sticky.style.setProperty('--status-bar-height', `${pageTitle.getBoundingClientRect().height / zoom}px`);
    }
    setCounter(playerId, resource, amount) {
        this.counters[playerId][resource].toValue(amount);
        this.bga.playerPanels
            .getElement(playerId)
            .querySelector(`.${resource}Icon`)
            .classList.toggle('blurred', amount === 0);
        const sticky = playerId === this.model.currentPlayerId ? this.sticky?.[resource] : undefined;
        if (sticky) {
            sticky.toValue(amount);
            single(`#sticky .${resource}Icon`).classList.toggle('blurred', amount === 0);
        }
    }
    async updateResources({ player_id, resources }) {
        await waitForDisappearance('.moving');
        Object.entries(resources).forEach(([resource, amount]) => {
            if (resource === 'score') {
                this.setScore(player_id, amount);
            }
            else {
                this.setCounter(player_id, resource, amount);
            }
        });
    }
    resetResources() {
        Object.entries(this.counters).forEach(([playerId, counters]) => {
            Object.entries(counters).forEach(([resource, counter]) => {
                if (resource === 'card')
                    return;
                counter.toValue(0);
                if (Number(playerId) === this.model.currentPlayerId)
                    this.sticky?.[resource]?.toValue(0);
            });
        });
        all('.player-board .resourceIcon:not(.cardIcon)').forEach((icon) => icon.classList.add('blurred'));
    }
    setScore(playerId, score) {
        this.bga.playerPanels.getScoreCounter(playerId).toValue(score);
    }
    moveFirstPlayer(playerId) {
        slide(this.bga, 'firstPlayer', single('.firstPlayerWrapper', this.bga.playerPanels.getElement(playerId)));
    }
    async gainFromStorage({ player_id, location, resources }) {
        await waitForDisappearance('.discarding');
        for (const [resource, amount] of Object.entries(resources)) {
            for (let i = 0; i < amount; i++) {
                const icon = single(`#location_${location.id} .${resource}Icon`);
                const target = single(`.${resource}Icon`, this.bga.playerPanels.getElement(player_id));
                slide(this.bga, icon, target, { destroy: true });
                await wait(200);
            }
        }
    }
}
