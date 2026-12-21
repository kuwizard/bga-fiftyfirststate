import { withResourceIcons } from './lexemes.js';
import { tplConnection, tplConnectionText, tplLocation, tplLocationText } from './tpls.js';

/** The values of the "Expansion" table option */
const NEW_ERA = 1012;
const WRECKAGE = 1013;
const EXPANSION_CLASSES: { [expansion: number]: string } = { [NEW_ERA]: ' era', [WRECKAGE]: ' wreckage' };
const LOG_NAME = '.locationName[data-log-location]';

export function locationCard(location: FsLocationView): string {
    return tplLocation({
        id: location.id ?? 0,
        sprite: location.sprite ?? 0,
        additionalClass: location.isRuined ? ' back' : '',
        expansionClass: EXPANSION_CLASSES[location.expansion ?? 0] ?? '',
    });
}

function translated(text: string): string {
    return withResourceIcons(_(text), true);
}

function locationText(text: FsLocationText, name: string): string {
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

/** The card, and its text in the player's language */
function locationTooltip(location: FsLocationView): string {
    const card = locationCard({ ...location, isRuined: false });

    return location.text ? card + locationText(location.text, location.name!) : card;
}

export class Tooltips {
    private logEntries = 0;
    private readonly logLocations: FsLocationView[] = [];

    constructor(private readonly bga: FsBga) {}

    html(id: string, html: string): void {
        this.bga.gameui.addTooltipHtml(id, html);
    }

    remove(id: string): void {
        this.bga.gameui.removeTooltip(id);
    }

    action(id: string, html: string): void {
        this.bga.gameui.addTooltip(id, '', html);
    }

    location(location: FsLocationView): void {
        if (location.text) this.html(`location_${location.id}`, locationTooltip(location));
    }

    connection(connection: FsConnection): void {
        const card = tplConnection({ id: connection.id, sprite: connection.sprite, additionalClass: '' });
        const text = tplConnectionText({
            name: _(connection.name).toUpperCase(),
            type: translated(connection.text.type),
            description: translated(connection.text.description),
        });
        this.html(`connection_${connection.id}`, card + text);
    }

    /** A Location's name as a log line shows it; {@link watchLog} gives it the tooltip */
    logName(location: FsLocationView, name: string): string {
        const key = this.logLocations.push(location) - 1;

        return `<span class="locationName" data-log-location="${key}"><b>${name}</b></span>`;
    }

    /**
     * BGA puts a log line in the page itself, live and after a reload, and may copy it to a second
     * log: every name gets an id and a tooltip of its own as it appears.
     */
    watchLog(): void {
        const bound = new WeakSet<Element>();
        const bind = (name: HTMLElement): void => {
            const location = this.logLocations[Number(name.dataset.logLocation)];
            if (location === undefined || bound.has(name)) return;

            bound.add(name);
            name.id = `fs_log_location_${++this.logEntries}`;
            // Id 0: the card is not the one on the table, even when both are on screen
            this.html(name.id, locationTooltip({ ...location, id: 0 }));
        };
        const bindAll = (node: Node): void => {
            if (node instanceof HTMLElement) {
                if (node.matches(LOG_NAME)) bind(node);
                node.querySelectorAll<HTMLElement>(LOG_NAME).forEach(bind);
            }
        };

        bindAll(document.body);
        new MutationObserver((mutations) => mutations.forEach((mutation) => mutation.addedNodes.forEach(bindAll)))
            .observe(document.body, { childList: true, subtree: true });
    }
}
