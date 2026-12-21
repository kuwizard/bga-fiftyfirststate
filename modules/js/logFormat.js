import { tplResourceAconLog, tplResourceIconLog } from './tpls.js';
function logIcons(resources) {
    return resources.map((type) => tplResourceIconLog({ type })).join(', ');
}
export function formatLog(model, log, args) {
    try {
        if (log && args && !args.processed) {
            args.processed = true;
            if (args.spendText && args.resourcesList) {
                args.spendText =
                    args.resourcesList.length === 1
                        ? _('Choose where to spend it from:')
                        : args.spendText.replace('{resourceIcon}', tplResourceIconLog({ type: args.resourceIcon }));
            }
            ['resourcesList', 'resourcesList2', 'spendList'].forEach((key) => {
                if (args[key] && log.includes('${' + key + '}')) {
                    args[key] = logIcons(args[key]);
                }
            });
            if (args.dealResource && log.includes('${dealResource}')) {
                args.dealResource = tplResourceIconLog({ type: args.dealResource });
            }
            if (args.typeIcon && log.includes('${typeIcon}')) {
                args.typeIcon = tplResourceAconLog({ type: args.typeIcon });
            }
            if (args.player_name && !args.player_name.includes('style="color:#')) {
                args.player_name = model.coloredPlayerName(args.player_id, args.player_name);
            }
            if (args.victim_name) {
                args.victim_name = model.coloredPlayerName(args.victim_id, args.victim_name);
            }
            ['locationName', 'locationName2'].forEach((key) => {
                if (args.location && log.includes('${' + key + '}')) {
                    args[key] = `<span class="locationName"><b>${_(args[key])}</b></span>`;
                }
            });
            if (log.includes('{highlight}')) {
                log = _(log).replace('{highlight}', '');
            }
        }
    }
    catch (e) {
        console.error(log, args, 'Exception thrown', e.stack);
    }
    return { log, args };
}
