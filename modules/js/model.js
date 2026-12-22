export class Model {
    constructor(bga, data) {
        this.bga = bga;
        this.data = data;
    }
    get currentPlayerId() {
        return this.bga.players.getCurrentPlayerId();
    }
    player(playerId) {
        return this.data.players[playerId];
    }
    get playerCount() {
        return this.realPlayers().length;
    }
    realPlayers() {
        return Object.values(this.data.players).filter((player) => player.id !== this.data.virtualPlayer?.id);
    }
    orderedPlayers() {
        const playerIds = this.data.playerorder.length === this.playerCount
            ? this.data.playerorder
            : this.realPlayers()
                .sort((a, b) => a.no - b.no)
                .map((player) => player.id);
        return playerIds.map((playerId) => this.player(Number(playerId)));
    }
    coloredPlayerName(playerId, fallback = '') {
        const player = this.player(playerId);
        if (player === undefined)
            return fallback;
        return `<!--PNS--><span class="playername" style="color:#${player.color}">${player.name}</span><!--PNE-->`;
    }
    isSpectator() {
        return this.bga.players.isCurrentPlayerSpectator();
    }
    isReadOnly() {
        return this.isSpectator() || typeof g_replayFrom !== 'undefined' || g_archive_mode;
    }
}
