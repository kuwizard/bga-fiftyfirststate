/*
 * Random clicks on what the client offers: the elements the game marks
 * `.selectable` or `.selected` and the status bar's buttons, except those that
 * take a move back. A confirmation dialog is always confirmed.
 */
import { expect, type PlayerTab, type Table } from './fixtures';

export const END_STATE = 99;

/** How often a click may be one offered to a player who is not to move. */
const OUT_OF_TURN_CHANCE = 0.05;

/** How long a confirmation dialog may take to fade out; a loaded machine (a test run beside it) is slow. */
const DIALOG_CLOSES_IN = 30_000;

/** This many identical clicks in a row: the click does nothing. */
const STUCK = 40;

/**
 * Never clicked: what takes a move back (the game would never end). "Save
 * preferences" needs the faction chooser's dropdowns filled first.
 */
const NEVER = ['Undo', 'Reset turn', 'I changed my mind!', 'Save preferences'];

const BUTTONS = ['#generalactions', '#customActions', '#restartAction'].map((zone) => `${zone} .bgabutton`).join(', ');

export interface Candidate {
    tab: PlayerTab;
    /** Finds the element again in the game frame. */
    selector: string;
    /** What it is, the same on every load of the page. */
    label: string;
    /** Whether its player was to move when it was read. */
    active: boolean;
}

/** mulberry32: the clicks' own generator, apart from the game's. */
export function random(seed: number): () => number {
    let a = seed >>> 0;

    return () => {
        a = (a + 0x6d2b79f5) >>> 0;
        let t = Math.imul(a ^ (a >>> 15), 1 | a);
        t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;

        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

/** What this tab offers: a dialog's confirmation alone when one is open, as it covers the table. */
export async function offered(tab: PlayerTab): Promise<Candidate[]> {
    const found = await tab.frame.evaluate((buttons) => {
        const gameui = (window as any).gameui;
        const shown = (el: Element) => {
            const style = getComputedStyle(el);

            return el.getClientRects().length > 0 && style.visibility !== 'hidden' && style.pointerEvents !== 'none'
                && !el.classList.contains('disabled');
        };
        /** An id, or the classes under the nearest ancestor that has one. */
        const path = (el: Element): string => {
            if (el.id) return `#${el.id}`;
            const classes = [...el.classList].filter((c) => !['selectable', 'selected', 'unselectable'].includes(c));
            const own = el.tagName.toLowerCase() + classes.map((c) => `.${c}`).join('')
                + [...el.attributes].filter((a) => a.name.startsWith('data-')).map((a) => `[${a.name}="${a.value}"]`).join('');

            return el.parentElement ? `${path(el.parentElement)} > ${own}` : own;
        };
        const active = !!gameui.isCurrentPlayerActive();

        const confirm = [...document.querySelectorAll('.standard_popin .bgabutton')]
            .filter((el) => shown(el) && el.textContent!.trim() === 'I confirm');
        if (confirm.length > 0) {
            return confirm.map((el) => ({ selector: path(el), label: 'I confirm', active }));
        }

        const elements = [...document.querySelectorAll('.selectable, .selected')]
            // The log's entries undo, and the sticky copy of a player board has no click handlers
            .filter((el) => shown(el) && !el.closest('#logs, #chatbar, #sticky'))
            .map((el) => ({ selector: path(el), label: path(el), active }));
        const bar = [...document.querySelectorAll(buttons)].filter(shown).map((el) => ({
            selector: path(el),
            // Without a timer's countdown, "End turn (5)"; an icon button says nothing, its id does
            label: el.textContent!.replace(/\s*\(\d+\)\s*$/, '').trim() || path(el),
            active,
        }));

        return [...elements, ...bar];
    }, BUTTONS);

    return found.filter((c) => !NEVER.includes(c.label)).map((c) => ({ tab, ...c }));
}

export class Clicker {
    /** Every click so far, as "seat: what". */
    readonly clicks: string[] = [];
    private readonly next: () => number;

    constructor(private readonly table: Table, seed: number) {
        this.next = random(seed);
    }

    get tail(): string {
        return this.clicks.slice(-10).join(' | ');
    }

    /** One click by one of the open tabs, then every tab settled. */
    async click(): Promise<void> {
        let all: Candidate[] = [];
        // A state's buttons can come a moment after the tabs have settled
        await expect.poll(async () => (all = (await Promise.all(this.table.tabs.map(offered))).flat()).some((c) => c.active),
            { message: `no tab of a player to move offers a click, after: ${this.tail}`, timeout: 5_000 }).toBe(true);
        const dialogs = all.filter((c) => c.label === 'I confirm');
        const active = all.filter((c) => c.active);
        const from = dialogs.length > 0 ? dialogs : this.next() < OUT_OF_TURN_CHANCE ? all : active;
        const chosen = from[Math.floor(this.next() * from.length)]!;
        this.clicks.push(`${this.table.players.indexOf(chosen.tab.playerId) + 1}: ${chosen.label}`);
        const recent = this.clicks.slice(-STUCK);
        expect(recent.length === STUCK && new Set(recent).size === 1, `the same click ${STUCK} times in a row: ${this.tail}`).toBe(false);
        const target = chosen.tab.game.locator(chosen.selector).first();
        // As a player scrolls to it: the pinned resources board covers what is under it
        await target.evaluate((el) => el.scrollIntoView({ block: 'center', inline: 'center' }));
        // An element wider than what is left of the page next to the pinned player panel (a location row
        // runs under it) has its centre under the panel: click the middle of the part that shows
        const position = await target.evaluate((el) => {
            const r = el.getBoundingClientRect();
            const panel = document.getElementById('right-side')?.getBoundingClientRect();
            if (!panel || r.left + r.width / 2 < panel.left || r.top + r.height / 2 < panel.top || r.top + r.height / 2 > panel.bottom) return undefined;
            const shown = Math.min(r.right, panel.left) - r.left;
            return shown >= 2 ? { x: shown / 2, y: r.height / 2 } : undefined;
        });
        await chosen.tab.click(target, position);
        // A dialog fades out after its click, and must not be offered again. A timeout here is a slow
        // browser or a dialog that never closes: the message says which click it was.
        if (chosen.label === 'I confirm') {
            await target.waitFor({ state: 'hidden', timeout: DIALOG_CLOSES_IN }).catch(async (error: Error) => {
                // BGA removes the dialog when its fade ends: tell a fade that never ran from one that hangs
                const left = await target.evaluate((el) => {
                    const popin = el.closest('.standard_popin');

                    return {
                        page: document.visibilityState,
                        opacity: popin && getComputedStyle(popin).opacity,
                        dialogs: [...document.querySelectorAll('.standard_popin')].map((d) => d.id),
                    };
                }, undefined, { timeout: 1_000 }).catch(() => 'gone by now');
                throw new Error(`the confirmation dialog stayed open ${DIALOG_CLOSES_IN / 1000} s after its click, the last: ${this.tail}\n`
                    + `left: ${JSON.stringify(left)}\n${error.message}`);
            });
        }
    }
}
