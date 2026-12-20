import { all, byId, insertAt, waitForDisappearance } from './dom.js';
export const PREFERENCE_ANIMATION_SPEED = 101;
const MULTIPLIERS = { 1: 2, 2: 1, 3: 0.5, 4: 0.08 };
const STORAGE_KEY = 'fiftyfirststate_animation_speed';
function applyMultiplier(speed) {
    document.documentElement.style.setProperty('--am', String(MULTIPLIERS[speed] ?? 1));
}
export function setAnimationSpeed(speed) {
    applyMultiplier(speed);
    localStorage.setItem(STORAGE_KEY, String(speed));
}
export function initAnimationSpeed(bga) {
    const preferred = bga.userPreferences.get(PREFERENCE_ANIMATION_SPEED);
    if (typeof g_replayFrom === 'undefined' && !g_archive_mode) {
        setAnimationSpeed(preferred);
        return;
    }
    const stored = Number(localStorage.getItem(STORAGE_KEY));
    applyMultiplier(stored in MULTIPLIERS ? stored : preferred);
}
export function animDur(ms) {
    const multiplier = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--am'));
    return Math.round(ms * (Number.isNaN(multiplier) ? 1 : multiplier));
}
export function wait(ms) {
    return new Promise((resolve) => setTimeout(resolve, animDur(ms)));
}
export function addTemporaryClass(element, className, ms) {
    element.classList.add(className);
    setTimeout(() => element.classList.remove(className), animDur(ms));
}
export async function fadeOutAndDestroy(element, ms = 600) {
    element.classList.add('fadeout');
    await wait(ms);
    element.remove();
}
export async function fadeOutAndDestroyAll(selector) {
    all(selector).forEach((element) => {
        fadeOutAndDestroy(element);
        element.classList.add('destroying');
    });
    await waitForDisappearance(selector);
}
export function changeParent(mobile, newParent, clearStyles = false) {
    const before = mobile.getBoundingClientRect();
    mobile.style.position = 'absolute';
    newParent.append(mobile);
    const after = mobile.getBoundingClientRect();
    const style = getComputedStyle(mobile);
    const left = mobile.offsetLeft - parseFloat(style.marginLeft) + before.x - after.x;
    const top = mobile.offsetTop - parseFloat(style.marginTop) + before.y - after.y;
    mobile.style.left = `${left}px`;
    mobile.style.top = `${top}px`;
    void mobile.offsetLeft;
    if (clearStyles) {
        clearPosition(mobile);
    }
}
function clearPosition(element) {
    element.style.top = '';
    element.style.left = '';
    element.style.position = '';
}
function cloneAs(element, suffix) {
    const clone = element.cloneNode(true);
    clone.id = element.id + suffix;
    return clone;
}
export function slide(bga, mobileElement, targetElement, options = {}) {
    const config = {
        duration: 700,
        delay: 0,
        destroy: false,
        attach: true,
        changeParent: true,
        pos: null,
        className: 'moving',
        from: null,
        clearPos: true,
        phantom: false,
        phantomStart: false,
        phantomEnd: false,
        targetPos: 'last',
        ...options,
    };
    const phantomStart = config.phantomStart || config.phantom;
    const phantomEnd = config.phantomEnd || config.phantom;
    const original = typeof mobileElement === 'string' ? byId(mobileElement) : mobileElement;
    const playArea = byId('game_play_area');
    let mobile = original;
    let from = config.from;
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
    const newParent = config.attach ? target : mobile.parentElement;
    mobile.style.zIndex = '100';
    mobile.classList.add(config.className);
    if (config.changeParent)
        changeParent(mobile, playArea);
    if (from !== null)
        bga.gameui.placeOnObject(mobile, from);
    return new Promise((resolve) => {
        const duration = bga.gameui.bgaAnimationsActive() ? animDur(config.duration) : 0;
        const delay = animDur(config.delay);
        const finish = () => {
            mobile.style.zIndex = '';
            mobile.classList.remove(config.className);
            if (phantomStart) {
                mobile.replaceWith(original);
                original.classList.remove('phantom');
                mobile = original;
            }
            if (config.changeParent) {
                if (phantomEnd)
                    target.replaceWith(mobile);
                else
                    changeParent(mobile, newParent);
            }
            if (config.destroy)
                mobile.remove();
            if (config.clearPos && !config.destroy)
                clearPosition(mobile);
            resolve();
        };
        const mobileRect = mobile.getBoundingClientRect();
        const targetRect = target.getBoundingClientRect();
        const offset = config.pos ?? { x: 0, y: 0 };
        const dx = targetRect.left + targetRect.width / 2 - (mobileRect.left + mobileRect.width / 2) + offset.x;
        const dy = targetRect.top + targetRect.height / 2 - (mobileRect.top + mobileRect.height / 2) + offset.y;
        const scale = mobile.offsetWidth > 0 ? mobileRect.width / mobile.offsetWidth : 1;
        const animation = mobile.animate([{ transform: 'translate(0, 0)' }, { transform: `translate(${dx}px, ${dy}px)` }], { duration, delay, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', fill: 'both' });
        mobile.style.willChange = 'transform';
        const land = () => {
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
