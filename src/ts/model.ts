/** The client's copy of the game: gamedatas, kept up to date by notifications */
export class Model {
    constructor(
        private readonly bga: FsBga,
        public readonly data: FsGamedatas,
    ) {}

    get currentPlayerId(): number {
        return this.bga.players.getCurrentPlayerId();
    }

    player(playerId: number): FsPlayer {
        return this.data.players[playerId];
    }

    get playerCount(): number {
        return this.realPlayers().length;
    }

    /** Without the Virtual Player, who is in `players` for its name, color and pass only */
    private realPlayers(): FsPlayer[] {
        return Object.values(this.data.players).filter((player) => player.id !== this.data.virtualPlayer?.id);
    }

    orderedPlayers(): FsPlayer[] {
        const playerIds =
            this.data.playerorder.length === this.playerCount
                ? this.data.playerorder
                : this.realPlayers()
                      .sort((a, b) => a.no - b.no)
                      .map((player) => player.id);
        return playerIds.map((playerId) => this.player(Number(playerId)));
    }

    coloredPlayerName(playerId: number, fallback: string = ''): string {
        const player = this.player(playerId);
        if (player === undefined) return fallback;

        return `<!--PNS--><span class="playername" style="color:#${player.color}">${player.name}</span><!--PNE-->`;
    }

    isSpectator(): boolean {
        return this.bga.players.isCurrentPlayerSpectator();
    }

    isReadOnly(): boolean {
        return this.isSpectator() || typeof g_replayFrom !== 'undefined' || g_archive_mode;
    }
}
