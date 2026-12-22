import { tplResourceAconLog, tplResourceIconLog } from './tpls.js';
import { Model } from './model.js';
import { Tooltips } from './tooltips.js';

function logIcons(resources: FsResourceName[]): string {
    return resources.map((type) => tplResourceIconLog({ type })).join(', ');
}

/** For bgaFormatText: icons, coloured names and bold Location names in a log line */
export function formatLog(model: Model, tooltips: Tooltips, log: string, args: any): { log: string; args: any } {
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
            if (log.includes('${scoreIcon}')) {
                args.scoreIcon = tplResourceIconLog({ type: 'score' });
            }
            ['typeIcon', 'typeIcon2'].forEach((key) => {
                if (args[key] && log.includes('${' + key + '}')) {
                    args[key] = tplResourceAconLog({ type: args[key] });
                }
            });
            if (args.player_name && !args.player_name.includes('style="color:#')) {
                args.player_name = model.coloredPlayerName(args.player_id, args.player_name);
            }
            if (args.victim_name) {
                args.victim_name = model.coloredPlayerName(args.victim_id, args.victim_name);
            }
            [['locationName', 'location'], ['locationName2', 'location2'], ['from', 'fromLocation']].forEach(([key, location]) => {
                if (args[location] && log.includes('${' + key + '}')) {
                    args[key] = tooltips.logName(args[location], _(args[key]));
                }
            });
            if (log.includes('{highlight}')) {
                log = _(log).replace('{highlight}', '');
            }
        }
    } catch (e) {
        console.error(log, args, 'Exception thrown', (e as Error).stack);
    }

    return { log, args };
}
