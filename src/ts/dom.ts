export function byId(id: string): HTMLElement {
    return document.getElementById(id) as HTMLElement;
}

export function single(selector: string, root: ParentNode = document): HTMLElement {
    return root.querySelector<HTMLElement>(selector) as HTMLElement;
}

export function all(selector: string, root: ParentNode = document): HTMLElement[] {
    return Array.from(root.querySelectorAll<HTMLElement>(selector));
}

export function destroyAll(selector: string): void {
    all(selector).forEach((element) => element.remove());
}

/** A number is the index among the children */
export function insertAt(parent: Element, element: Element, position: number | 'first' | 'last' = 'last'): void {
    if (position === 'first') {
        parent.prepend(element);
    } else if (position === 'last') {
        parent.append(element);
    } else {
        parent.insertBefore(element, parent.children[position] ?? null);
    }
}

export function place(html: string, parent: Element, position: 'first' | 'last' = 'last'): HTMLElement {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const element = template.content.firstElementChild as HTMLElement;
    insertAt(parent, element, position);
    return element;
}

export function waitForDisappearance(selector: string): Promise<void> {
    return new Promise((resolve) => {
        const check = () => {
            if (document.querySelector(selector) === null) {
                resolve();
            } else {
                setTimeout(check, 100);
            }
        };
        check();
    });
}
