import { all, byId, insertAt, place, single, waitForDisappearance } from './dom.js';
import { tplOldFace } from './tpls.js';

export const PREFERENCE_ANIMATION_SPEED = 101;
/** Slow, Normal, Fast, Very fast */
const MULTIPLIERS: Record<number, number> = { 1: 2, 2: 1, 3: 0.5, 4: 0.08 };
const STORAGE_KEY = 'fiftyfirststate_animation_speed';

function applyMultiplier(speed: number): void {
    document.documentElement.style.setProperty('--am', String(MULTIPLIERS[speed] ?? 1));
}

/** The viewer's choice, also kept in the browser for the replays they watch */
export function setAnimationSpeed(speed: number): void {
    applyMultiplier(speed);
    localStorage.setItem(STORAGE_KEY, String(speed));
}

export function initAnimationSpeed(bga: FsBga): void {
    const preferred = bga.userPreferences.get(PREFERENCE_ANIMATION_SPEED);
    if (typeof g_replayFrom === 'undefined' && !g_archive_mode) {
        setAnimationSpeed(preferred);
        return;
    }
    // In a replay the preference may not be the viewer's, so their last speed wins
    const stored = Number(localStorage.getItem(STORAGE_KEY));
    applyMultiplier(stored in MULTIPLIERS ? stored : preferred);
}

/** Scales a duration by --am, which the SCSS times use too */
export function animDur(ms: number): number {
    const multiplier = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--am'));
    return Math.round(ms * (Number.isNaN(multiplier) ? 1 : multiplier));
}

export function wait(ms: number): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, animDur(ms)));
}

export function addTemporaryClass(element: HTMLElement, className: string, ms: number): void {
    element.classList.add(className);
    setTimeout(() => element.classList.remove(className), animDur(ms));
}

export async function fadeOutAndDestroy(element: HTMLElement, ms: number = 600): Promise<void> {
    element.classList.add('fadeout');
    await wait(ms);
    element.remove();
}

export async function fadeOutAndDestroyAll(selector: string): Promise<void> {
    all(selector).forEach((element) => {
        fadeOutAndDestroy(element);
        element.classList.add('destroying');
    });
    await waitForDisappearance(selector);
}

/** Moves an element under a new parent without moving it on the screen */
export function changeParent(mobile: HTMLElement, newParent: HTMLElement, clearStyles: boolean = false): void {
    const before = mobile.getBoundingClientRect();
    mobile.style.position = 'absolute';
    newParent.append(mobile);
    const after = mobile.getBoundingClientRect();
    const style = getComputedStyle(mobile);
    const left = mobile.offsetLeft - parseFloat(style.marginLeft) + before.x - after.x;
    const top = mobile.offsetTop - parseFloat(style.marginTop) + before.y - after.y;
    mobile.style.left = `${left}px`;
    mobile.style.top = `${top}px`;
    // Reading a position forces the browser to apply it before the next move
    void mobile.offsetLeft;
    if (clearStyles) {
        clearPosition(mobile);
    }
}

function clearPosition(element: HTMLElement): void {
    element.style.top = '';
    element.style.left = '';
    element.style.position = '';
}

function cloneAs(element: HTMLElement, suffix: string): HTMLElement {
    const clone = element.cloneNode(true) as HTMLElement;
    clone.id = element.id + suffix;
    return clone;
}

/** Turns a Location over. It has its new face from the start. Call the result once the turn is over, to clean up */
function turnOver(card: HTMLElement, face: 'up' | 'down', duration: number, delay: number): () => void {
    const image = single('.locationImage', card);
    // The face that turns away: the back, unless the front is copied to it
    const oldFace = place(tplOldFace(), card);
    if (face === 'down') {
        const { backgroundImage, backgroundSize, backgroundPosition } = getComputedStyle(image);
        Object.assign(oldFace.style, { backgroundImage, backgroundSize, backgroundPosition });
        card.classList.add('back');
    }
    card.classList.add('turningOver');
    const turn = (element: HTMLElement, from: number) =>
        element.animate([{ transform: `rotateY(${from}deg)` }, { transform: `rotateY(${from - 180}deg)` }], {
            duration,
            delay,
            easing: 'ease-in-out',
            fill: 'both',
        });
    const turns = [turn(image, 180), turn(oldFace, 0)];

    return () => {
        turns.forEach((animation) => animation.cancel());
        oldFace.remove();
        card.classList.remove('turningOver');
    };
}

/** Lifts a Location off the table and puts it back `inAir` ms later: it comes closer and its shadow spreads */
function lift(card: HTMLElement, rise: number, inAir: number): Animation {
    const duration = rise + inAir + rise;
    const lying = { transform: 'scale(1)', filter: 'drop-shadow(0 0 0 rgba(0, 0, 0, 0))' };
    const lifted = { transform: 'translateY(-10px) scale(1.12)', filter: 'drop-shadow(14px 24px 14px rgba(0, 0, 0, 0.5))' };

    return card.animate(
        [
            { ...lying, easing: 'ease-out' },
            { ...lifted, offset: rise / duration },
            { ...lifted, offset: (rise + inAir) / duration, easing: 'ease-in' },
            lying,
        ],
        { duration },
    );
}

/** Picks a Location up, turns it face down in the air and puts it back. Other cards wait for it, as for a sliding one */
export async function turnFaceDown(bga: FsBga, card: HTMLElement): Promise<void> {
    if (!bga.gameui.bgaAnimationsActive()) {
        card.classList.add('back');
        return;
    }
    const rise = animDur(300);
    const turn = animDur(600);
    card.classList.add('moving', 'lifted');
    const turned = turnOver(card, 'down', turn, rise);
    await lift(card, rise, turn).finished;
    turned();
    card.classList.remove('moving', 'lifted');
}

/** Brings a Location that is already in its place there from the deck, turning face up on the way */
export async function dealFrom(card: HTMLElement, deck: DOMRect, delay: number): Promise<void> {
    // Not the card itself, which is narrower than its image while its row overlaps
    const rect = single('.locationImage', card).getBoundingClientRect();
    const dx = deck.left + deck.width / 2 - (rect.left + rect.width / 2);
    const dy = deck.top + deck.height / 2 - (rect.top + rect.height / 2);
    const timing = { duration: animDur(700), delay: animDur(delay) };
    card.classList.add('moving');
    const landed = turnOver(card, 'up', timing.duration, timing.delay);
    const flight = card.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'translate(0, 0)' }], {
        ...timing,
        easing: 'cubic-bezier(0.4, 0, 0.2, 1)',
        fill: 'backwards',
    });
    await flight.finished;
    landed();
    card.classList.remove('moving');
}

export function slide(
    bga: FsBga,
    mobileElement: HTMLElement | string,
    targetElement: HTMLElement | string,
    options: FsSlideOptions = {},
): Promise<void> {
    const config = {
        duration: 700,
        delay: 0,
        destroy: false,
        attach: true,
        changeParent: true, // Under another parent while sliding, to avoid z-index issues
        pos: null,
        className: 'moving',
        from: null,
        clearPos: true,
        phantom: false,
        phantomStart: false,
        phantomEnd: false,
        targetPos: 'last' as const,
        turn: null,
        ...options,
    };
    const phantomStart = config.phantomStart || config.phantom;
    const phantomEnd = config.phantomEnd || config.phantom;
    const original = typeof mobileElement === 'string' ? byId(mobileElement) : mobileElement;
    const playArea = byId('game_play_area');
    let mobile = original;
    let from: HTMLElement | null = config.from;

    if (phantomStart) {
        mobile = cloneAs(original, '_animated');
        playArea.append(mobile);
        bga.gameui.placeOnObject(mobile, original);
        original.classList.add('phantom');
        from = original;
    }

    let target = typeof targetElement === 'string' ? byId(targetElement) : targetElement;
    if (phantomEnd) {
        const phantom = cloneAs(original, '_afterSlide');
        phantom.classList.add('phantom');
        insertAt(target, phantom, config.targetPos);
        target = phantom;
    }

    const newParent = config.attach ? target : (mobile.parentElement as HTMLElement);
    mobile.style.zIndex = '100';
    mobile.classList.add(config.className);
    if (config.changeParent) changeParent(mobile, playArea);
    if (from !== null) bga.gameui.placeOnObject(mobile, from);

    return new Promise((resolve) => {
        const duration = bga.gameui.bgaAnimationsActive() ? animDur(config.duration) : 0;
        const delay = animDur(config.delay);
        const turned = config.turn ? turnOver(mobile, config.turn, duration, delay) : null;

        const finish = (): void => {
            turned?.();
            mobile.style.zIndex = '';
            mobile.classList.remove(config.className);
            if (phantomStart) {
                mobile.replaceWith(original);
                original.classList.remove('phantom');
                mobile = original;
            }
            if (config.changeParent) {
                if (phantomEnd) target.replaceWith(mobile);
                else changeParent(mobile, newParent);
            }
            if (config.destroy) mobile.remove();
            if (config.clearPos && !config.destroy) clearPosition(mobile);
            resolve();
        };

        // A transform runs on the compositor, unlike left/top which relayout the page on every frame
        const mobileRect = mobile.getBoundingClientRect();
        const targetRect = target.getBoundingClientRect();
        // Centre on the centre, plus the requested offset
        const offset = config.pos ?? { x: 0, y: 0 };
        const dx = targetRect.left + targetRect.width / 2 - (mobileRect.left + mobileRect.width / 2) + offset.x;
        const dy = targetRect.top + targetRect.height / 2 - (mobileRect.top + mobileRect.height / 2) + offset.y;
        // Rendered size over layout size: left/top are in the unscaled units
        const scale = mobile.offsetWidth > 0 ? mobileRect.width / mobile.offsetWidth : 1;
        const animation = mobile.animate(
            [{ transform: 'translate(0, 0)' }, { transform: `translate(${dx}px, ${dy}px)` }],
            { duration, delay, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', fill: 'both' },
        );
        mobile.style.willChange = 'transform';
        const land = (): void => {
            const style = getComputedStyle(mobile);
            const left = (parseFloat(style.left) || 0) + dx / scale;
            const top = (parseFloat(style.top) || 0) + dy / scale;
            animation.cancel();
            mobile.style.willChange = '';
            mobile.style.left = `${left}px`;
            mobile.style.top = `${top}px`;
            finish();
        };
        animation.finished.then(land, () => undefined);
    });
}
