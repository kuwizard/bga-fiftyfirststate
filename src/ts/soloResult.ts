import { place } from './dom.js';
import { Model } from './model.js';
import { tplSoloResult } from './tpls.js';

/** The end of a solo game, above the board: a card with who won, the scores and, for a win, the title earned */
export function showSoloResult(bga: FsBga, model: Model, result: FsSoloResult): void {
    document.getElementById('soloResult')?.remove();
    const { playerId, score, virtualScore, won, title } = result;
    const player = model.coloredPlayerName(playerId);

    place(
        tplSoloResult({
            outcome: won ? _('Victory') : _('Defeat'),
            player,
            opponent: model.coloredPlayerName(0),
            score,
            virtualScore,
            note: score === virtualScore ? _('A tie is not enough to win') : '',
            titleHeader: _('${player_name} has earned the title of').replace('${player_name}', () => player),
            title: title ? _(title) : '',
        }),
        bga.gameArea.getElement(),
        'first',
    );
}
