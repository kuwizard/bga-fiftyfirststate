import { unreleased } from './unreleased.js';
export async function animated(element, className, subtree = false) {
    element.classList.add(className);
    await Promise.allSettled(element.getAnimations({ subtree }).map((animation) => animation.finished));
}
export function aimAt(element, target) {
    const rect = element.getBoundingClientRect();
    element.style.setProperty('--dx', `${target.left + target.width / 2 - (rect.left + rect.width / 2)}px`);
    element.style.setProperty('--dy', `${target.top + target.height / 2 - (rect.top + rect.height / 2)}px`);
}
export class Popup {
    constructor(bga, id, buttonLabel) {
        this.bga = bga;
        this.id = id;
        this.buttonLabel = buttonLabel;
        document.getElementById(id)?.remove();
    }
    element() {
        return document.getElementById(this.id);
    }
    button() {
        return document.getElementById(`${this.id}Button`);
    }
    show(content) {
        this.remove();
        document.body.insertAdjacentHTML('beforeend', `<div id="${this.id}" class="fsPopup"><span class="fsPopupClose" title="${unreleased('Hide')}">×</span>${content}</div>`);
        const panel = this.element();
        panel.querySelector('.fsPopupClose').addEventListener('click', () => this.minimize());
        return panel;
    }
    remove() {
        this.element()?.remove();
        this.button()?.remove();
    }
    async close() {
        const panel = this.element();
        this.button()?.remove();
        if (!panel)
            return;
        aimAt(panel, document.getElementById('page-title').getBoundingClientRect());
        await animated(panel, 'shrinking');
        panel.remove();
    }
    async minimize() {
        const panel = this.element();
        if (!panel || this.button())
            return;
        this.bga.statusBar.addActionButton(this.buttonLabel(), () => this.restore(), {
            id: `${this.id}Button`,
            color: 'secondary',
        });
        const button = this.button();
        button.classList.add('fsPopupButtonPending');
        aimAt(panel, button.getBoundingClientRect());
        await animated(panel, 'shrinking');
        panel.classList.remove('shrinking');
        panel.classList.add('minimized');
        button.classList.remove('fsPopupButtonPending');
    }
    async restore() {
        const panel = this.element();
        const button = this.button();
        if (!panel || !button)
            return;
        const from = button.getBoundingClientRect();
        button.remove();
        panel.classList.remove('minimized');
        aimAt(panel, from);
        await animated(panel, 'growing');
        panel.classList.remove('growing');
    }
}
