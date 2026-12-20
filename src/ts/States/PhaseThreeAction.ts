import type { Game } from '../Game.js';
import { waitForDisappearance } from '../dom.js';
import { getOpenProdActionLexeme, getPassWarningLexeme, withResourceIcons } from '../lexemes.js';
import { withPrivate } from './shared.js';

export class PhaseThreeAction implements StateClass<FsPhaseThreeActionArgs> {
    constructor(private readonly game: Game) {}

    async onEnteringState(publicArgs: FsPhaseThreeActionArgs, isActive: boolean): Promise<void> {
        if (!isActive) return;

        const args = withPrivate(publicArgs);
        const { game } = this;
        const me = game.model.currentPlayerId;
        await game.hand.drawing;
        await waitForDisappearance('.moving');

        if (args.spendWorkers) {
            game.selection.area('spendWorkersArea', 'actSpendWorkers');
        }
        if (args.factionActions) {
            game.selection.area('actionsArea', 'actEnableFactionActions', { combined: false });
        }
        game.selection.connections(args.connectionsToTake, false, 'actTakeConnection');
        game.selection.connections(args.connectionsToPlay, true, 'actPlayConnection');
        game.selection.locations('#handLocations .location', 'actUseLocation', args.locations);
        game.selection.locations(`#faction_${me} .location`, 'actActivateLocation', args.locations);
        game.selection.locations(
            `.factionBoard:not(#faction_${me}) .location`,
            'actUseOtherPlayerLocation',
            args.otherPlayersLocations,
        );
        game.selection.unselectableLocations('#discard .location');
        if (this.noActionsAvailable(args)) {
            game.bga.statusBar.setTitle(_('No possible actions left'));
        }
        this.addButtons(args);
        Object.entries(args.otherPlayersResources).forEach(([playerId, resources]) => {
            this.offerOpenProductions(Number(playerId), resources);
        });
    }

    private noActionsAvailable(args: FsPhaseThreeActionArgs): boolean {
        return (
            args.connectionsToPlay.length === 0 &&
            args.connectionsToTake.length === 0 &&
            !args.develop.ammo &&
            !args.develop.brick &&
            !args.develop.development &&
            !args.factionActions &&
            Object.keys(args.locations).length === 0 &&
            Object.keys(args.otherPlayersLocations).length === 0 &&
            !args.spendWorkers
        );
    }

    private addButtons(args: FsPhaseThreeActionArgs): void {
        const { actions } = this.game;
        if (args.factionActions || args.spendWorkers) {
            actions.button('buttonfactionActions', _('Faction Action(s)'), () =>
                actions.perform('actEnableFactionActions', { combined: true }),
            );
        }
        if (args.develop.brick) actions.developButton('brick');
        if (args.develop.development) actions.developButton('devel');
        if (args.develop.ammo) actions.developButton('ammo');
        if (args.placeDefence) actions.placeDefenceButton();
        actions.button(
            'buttonActionPass',
            _('Pass'),
            actions.confirm(getPassWarningLexeme(), () => actions.perform('actActionPass')),
            'alert',
        );
    }

    private offerOpenProductions(playerId: number, resources: FsResourceName[]): void {
        const { selection, actions, model, tooltips } = this.game;
        resources.forEach((resourceName) => {
            const id = `${resourceName}_${playerId}`;
            const element = document.getElementById(id)!;
            selection.selectable(element);
            selection.onClick(element, () =>
                actions.confirmDraw(
                    () => actions.perform('actUseOpenProduction', { resourceName, pId: playerId }),
                    resourceName === 'card',
                )(),
            );
            const lexeme = getOpenProdActionLexeme()
                .replace('{playerName}', model.coloredPlayerName(playerId))
                .replace('{resourceName}', `{${resourceName}Icon}`);
            tooltips.action(id, withResourceIcons(lexeme, true));
        });
    }
}
