import { unreleased } from './unreleased.js';
/** Plays what CSS animates on the element, and inside it with `subtree`; done at once when nothing does */
export async function animated(element: HTMLElement, className: string, subtree: boolean = false): Promise<void> {
    element.classList.add(className);
    await Promise.allSettled(element.getAnimations({ subtree }).map((animation) => animation.finished));
}

/** Offset from the element's centre to the target's, for keyframes that fly it there or from there */
export function aimAt(element: HTMLElement, target: DOMRect): void {
    const rect = element.getBoundingClientRect();
    element.style.setProperty('--dx', `${target.left + target.width / 2 - (rect.left + rect.width / 2)}px`);
    element.style.setProperty('--dy', `${target.top + target.height / 2 - (rect.top + rect.height / 2)}px`);
}

/**
 * A floating panel in the middle of the screen, otherwise as in Robinson Crusoe. Its × shrinks it into a status bar
 * button, which grows it back; the content stays in the page meanwhile.
 */
export class Popup {
    constructor(
        private readonly bga: FsBga,
        private readonly id: string,
        private readonly buttonLabel: () => string,
    ) {
        // Reset turn sets the game up again on the same page
        document.getElementById(id)?.remove();
    }

    private element(): HTMLElement | null {
        return document.getElementById(this.id);
    }

    private button(): HTMLElement | null {
        return document.getElementById(`${this.id}Button`);
    }

    show(content: string): HTMLElement {
        this.remove();
        document.body.insertAdjacentHTML(
            'beforeend',
            `<div id="${this.id}" class="fsPopup"><span class="fsPopupClose" title="${unreleased('Hide')}">×</span>${content}</div>`,
        );
        const panel = this.element()!;
        panel.querySelector('.fsPopupClose')!.addEventListener('click', () => this.minimize());
        return panel;
    }

    private remove(): void {
        this.element()?.remove();
        this.button()?.remove();
    }

    /** Shrinks into the status bar and is gone */
    async close(): Promise<void> {
        const panel = this.element();
        this.button()?.remove();
        if (!panel) return;

        aimAt(panel, document.getElementById('page-title')!.getBoundingClientRect());
        await animated(panel, 'shrinking');
        panel.remove();
    }

    private async minimize(): Promise<void> {
        const panel = this.element();
        if (!panel || this.button()) return;

        this.bga.statusBar.addActionButton(this.buttonLabel(), () => this.restore(), {
            id: `${this.id}Button`,
            color: 'secondary',
        });
        // Only a target until the panel has reached it
        const button = this.button()!;
        button.classList.add('fsPopupButtonPending');
        aimAt(panel, button.getBoundingClientRect());
        await animated(panel, 'shrinking');
        panel.classList.remove('shrinking');
        panel.classList.add('minimized');
        button.classList.remove('fsPopupButtonPending');
    }

    private async restore(): Promise<void> {
        const panel = this.element();
        const button = this.button();
        if (!panel || !button) return;

        const from = button.getBoundingClientRect();
        button.remove();
        panel.classList.remove('minimized');
        aimAt(panel, from);
        await animated(panel, 'growing');
        panel.classList.remove('growing');
    }
}
