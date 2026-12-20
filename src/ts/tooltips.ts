import { single } from './dom.js';
import { withResourceIcons } from './lexemes.js';
import { tplConnection, tplConnectionText, tplLocation, tplLocationText } from './tpls.js';

const LOCATION_EXPANSION_NEW_ERA = 1012;

export function locationCard(location: FsLocationView): string {
    return tplLocation({
        id: location.id ?? 0,
        sprite: location.sprite ?? 0,
        additionalClass: location.isRuined ? ' back' : '',
        expansionClass: location.expansion === LOCATION_EXPANSION_NEW_ERA ? ' era' : '',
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

export class Tooltips {
    private logEntries = 0;

    constructor(private readonly bga: FsBga) {}

    html(id: string, html: string): void {
        this.bga.gameui.addTooltipHtml(id, html);
    }

    action(id: string, html: string): void {
        this.bga.gameui.addTooltip(id, '', html);
    }

    location(location: FsLocationView): void {
        if (location.text) {
            const card = locationCard({ ...location, isRuined: false });
            this.html(`location_${location.id}`, card + locationText(location.text, location.name!));
        }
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

    /** For the Location named in the newest log line. A silent notification adds none */
    logEntry(location: FsLocation): void {
        const name = single('.log .locationName') as HTMLElement | null;
        if (name === null) return;

        if (!name.id) name.id = `fs_log_location_${++this.logEntries}`;
        this.html(name.id, locationCard(location));
    }
}
