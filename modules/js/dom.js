export function byId(id) {
    return document.getElementById(id);
}
export function single(selector, root = document) {
    return root.querySelector(selector);
}
export function all(selector, root = document) {
    return Array.from(root.querySelectorAll(selector));
}
export function destroyAll(selector) {
    all(selector).forEach((element) => element.remove());
}
export function insertAt(parent, element, position = 'last') {
    if (position === 'first') {
        parent.prepend(element);
    }
    else if (position === 'last') {
        parent.append(element);
    }
    else {
        parent.insertBefore(element, parent.children[position] ?? null);
    }
}
export function place(html, parent, position = 'last') {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const element = template.content.firstElementChild;
    insertAt(parent, element, position);
    return element;
}
export function waitForDisappearance(selector) {
    return new Promise((resolve) => {
        const check = () => {
            if (document.querySelector(selector) === null) {
                resolve();
            }
            else {
                setTimeout(check, 100);
            }
        };
        check();
    });
}
