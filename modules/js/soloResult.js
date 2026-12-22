import { place } from './dom.js';
import { tplSoloResult } from './tpls.js';
export function showSoloResult(bga, model, result) {
    document.getElementById('soloResult')?.remove();
    const { playerId, score, virtualScore, won, title } = result;
    const player = model.coloredPlayerName(playerId);
    place(tplSoloResult({
        outcome: won ? _('Victory') : _('Defeat'),
        player,
        opponent: model.coloredPlayerName(0),
        score,
        virtualScore,
        note: score === virtualScore ? _('A tie is not enough to win') : '',
        titleHeader: _('${player_name} has earned the title of').replace('${player_name}', () => player),
        title: title ? _(title) : '',
    }), bga.gameArea.getElement(), 'first');
}
