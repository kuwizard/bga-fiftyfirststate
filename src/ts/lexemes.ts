import { tplResourceAconLog, tplResourceIcon, tplResourceIconLog } from './tpls.js';

/** Replaces {ironIcon}-like tokens with the icon; {ironAcon} is the card-text variant */
export function withResourceIcons(lexeme: string, isLogIcon: boolean = false): string {
    let match = lexeme.match(/{(.*?[IA]con)}/);
    while (match !== null) {
        const type = match[1].replace(/[IA]con$/, '');
        let tpl = isLogIcon ? tplResourceIconLog : tplResourceIcon;
        if (lexeme.match(/[IA]con}/)![0] === 'Acon}') {
            tpl = tplResourceAconLog;
        }
        lexeme = lexeme.replace(/{.*?}/, tpl({ type }));
        match = lexeme.match(/{(.*?[IA]con)}/);
    }
    return lexeme;
}

export function getDeckLexeme(): string {
    return _('Deck');
}

export function getRoundLexeme(): string {
    return _('Round');
}

export function getDiscardLexeme(): string {
    return _('Discard');
}

export function getExpandConnectionsLexeme(): string {
    return _('Expand this to see Connections');
}

export function getExpandLocationsLexeme(): string {
    return _('Expand this to see locations to choose from');
}

export function getSelectorAllLexeme(): string {
    return _('All');
}

export function getSelectorLocationsLexeme(): string {
    return _('Locations');
}

export function getSelectorConnectionsLexeme(): string {
    return _('Connections');
}

export function getFeatureAreaLexeme(): string {
    return _('Do not discard {cardIcon} from your hand during the Cleanup phase.');
}

export function getWorkersActionLexeme(): string {
    return _(
        'Spend 2 {workerIcon} to gain 1 Resource or 1 {cardIcon}. This Action may be activated any number of times.');
}

export function getOpenProdActionLexeme(): string {
    return _(
        'Open Production: Spend 1 {workerIcon} to gain 1 {resourceName}. {playerName} will receive 1 {workerIcon} as a bonus.');
}

export function getFactionActionLexeme(faction: number): string[] {
    return [
        [
            _('Spend 1 {ironIcon} to gain 1 {arrowGreyIcon}.'),
            _('Spend 1 {gunIcon} to gain 2 {arrowRedIcon}.'),
            _('Spend 2 {fuelIcon} to gain 2 {arrowBlueIcon}.')
        ],
        [
            _('Spend 1 {brickIcon} and discard 1 {cardIcon} to gain 2 {arrowGreyIcon}.'),
            _('Spend 1 {gunIcon} to gain 2 {arrowRedIcon}.'),
            _('Spend 1 {fuelIcon} to gain 2 {arrowBlueIcon}.')
        ],
        [
            _('Spend 2 {ironIcon} to gain 2 {arrowGreyIcon}.'),
            _('Spend 1 {gunIcon} to gain 3 {arrowRedIcon}.'),
            _('Spend 1 {fuelIcon} to gain 1 {arrowBlueIcon}.')
        ],
        [
            _('Spend 2 {ironIcon} to gain 2 {arrowGreyIcon}.'),
            _('Spend 1 {gunIcon} to gain 2 {arrowRedIcon}.'),
            _('Spend 1 {fuelIcon} to gain 3 {arrowBlueIcon}.')
        ],
    ][faction];
}

export function getCardWarningLexeme(): string {
    return _(
        'You\'re going to get one or more Location card(s) and, therefore, Reset Turn option will be unavailable (or will reset you to the state after drawing)');
}

export function getPassWarningLexeme(): string {
    return _(
        'After you pass, you will not be able to take any Actions for the round. Also other players will not interact with your Locations in any way.');
}

export function getNextTurnPassWarningLexeme(): string {
    return _(
        'On your next turn as an action, you\'re going to pass. This means you will not be able to take any Actions for the round. Also other players will not interact with your Locations in any way. They still can before your next turn starts.');
}

export function getIDontCareFactionChooseLexeme(): string {
    return _('Faction will be assigned randomly based on what your opponents chose as their last priority');
}

export function getFactionChooserHeaderLexeme(): string {
    return _('Choose your faction preferences<br/>(1 is the most preferred, 4 is the least)');
}

export function getFactionChooserDisclaimerLexeme(): string {
    return _(
        'Please note that the chosen faction is not guaranteed. If multiple players choose the same faction, it will be assigned randomly.');
}

export function getFactionChooserLeftSideLexeme(): string {
    return _('Side 1');
}

export function getFactionChooserRightSideLexeme(): string {
    return _('Side 2');
}

export function getProductionHeaderLexeme(): string {
    return _('Production');
}

export function getActionsHeaderLexeme(): string {
    return _('Actions');
}

export function getPriorityHeaderLexeme(): string {
    return _('Priority:');
}

export function getConnectionsSpendLexeme(): string {
    return _('Spend 2 {workerIcon} to gain:');
}
