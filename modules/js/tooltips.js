import { single } from './dom.js';
import { withResourceIcons } from './lexemes.js';
import { tplConnection, tplConnectionText, tplLocation, tplLocationText } from './tpls.js';
const LOCATION_EXPANSION_NEW_ERA = 1012;
export function locationCard(location) {
    return tplLocation({
        id: location.id ?? 0,
        sprite: location.sprite ?? 0,
        additionalClass: location.isRuined ? ' back' : '',
        expansionClass: location.expansion === LOCATION_EXPANSION_NEW_ERA ? ' era' : '',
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
export class Tooltips {
    constructor(bga) {
        this.bga = bga;
        this.logEntries = 0;
    }
    html(id, html) {
        this.bga.gameui.addTooltipHtml(id, html);
    }
    action(id, html) {
        this.bga.gameui.addTooltip(id, '', html);
    }
    location(location) {
        if (location.text) {
            const card = locationCard({ ...location, isRuined: false });
            this.html(`location_${location.id}`, card + locationText(location.text, location.name));
        }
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
    logEntry(location) {
        const name = single('.log .locationName');
        if (name === null)
            return;
        if (!name.id)
            name.id = `fs_log_location_${++this.logEntries}`;
        this.html(name.id, locationCard(location));
    }
}
