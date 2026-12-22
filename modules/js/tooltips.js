import { NEW_ERA, WRECKAGE } from './expansions.js';
import { withResourceIcons } from './lexemes.js';
import { tplConnection, tplConnectionText, tplLocation, tplLocationText } from './tpls.js';
const EXPANSION_CLASSES = { [NEW_ERA]: ' era', [WRECKAGE]: ' wreckage' };
const LOG_NAME = '.locationName[data-log-location]';
export function locationCard(location) {
    return tplLocation({
        id: location.id ?? 0,
        sprite: location.sprite ?? 0,
        additionalClass: location.isRuined ? ' back' : '',
        expansionClass: EXPANSION_CLASSES[location.expansion ?? 0] ?? '',
    });
}
function translated(text) {
    return withResourceIcons(_(text), true);
}
function locationText(text, name) {
    return tplLocationText({
        name: _(name).toUpperCase(),
        type: translated(text.type),
        description: translated(text.description),
        bbonus: translated(text.bbonus),
        bonusDescription: translated(text.bonusDescription),
        mayBeActivated: translated(text.mayBeActivated),
        hidden: text.bbonus === '' ? ' hidden' : '',
        activatedHidden: text.mayBeActivated === '' ? ' hidden' : '',
    });
}
function locationTooltip(location) {
    const card = locationCard({ ...location, isRuined: false });
    return location.text ? card + locationText(location.text, location.name) : card;
}
export class Tooltips {
    constructor(bga) {
        this.bga = bga;
        this.logEntries = 0;
        this.logLocations = [];
    }
    html(id, html) {
        this.bga.gameui.addTooltipHtml(id, html);
    }
    remove(id) {
        this.bga.gameui.removeTooltip(id);
    }
    action(id, html) {
        this.bga.gameui.addTooltip(id, '', html);
    }
    location(location) {
        if (location.text)
            this.html(`location_${location.id}`, locationTooltip(location));
    }
    connection(connection) {
        const card = tplConnection({ id: connection.id, sprite: connection.sprite, additionalClass: '' });
        const text = tplConnectionText({
            name: _(connection.name).toUpperCase(),
            type: translated(connection.text.type),
            description: translated(connection.text.description),
        });
        this.html(`connection_${connection.id}`, card + text);
    }
    logName(location, name) {
        const key = this.logLocations.push(location) - 1;
        return `<span class="locationName" data-log-location="${key}"><b>${name}</b></span>`;
    }
    watchLog() {
        const bound = new WeakSet();
        const bind = (name) => {
            const location = this.logLocations[Number(name.dataset.logLocation)];
            if (location === undefined || bound.has(name))
                return;
            bound.add(name);
            name.id = `fs_log_location_${++this.logEntries}`;
            this.html(name.id, locationTooltip({ ...location, id: 0 }));
        };
        const bindAll = (node) => {
            if (node instanceof HTMLElement) {
                if (node.matches(LOG_NAME))
                    bind(node);
                node.querySelectorAll(LOG_NAME).forEach(bind);
            }
        };
        bindAll(document.body);
        new MutationObserver((mutations) => mutations.forEach((mutation) => mutation.addedNodes.forEach(bindAll)))
            .observe(document.body, { childList: true, subtree: true });
    }
}
