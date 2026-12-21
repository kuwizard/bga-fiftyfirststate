import { tplResourceAconLog, tplResourceIcon, tplResourceIconLog } from './tpls.js';
export function withResourceIcons(lexeme, isLogIcon = false) {
    let match = lexeme.match(/{(.*?[IA]con)}/);
    while (match !== null) {
        const type = match[1].replace(/[IA]con$/, '');
        let tpl = isLogIcon ? tplResourceIconLog : tplResourceIcon;
        if (lexeme.match(/[IA]con}/)[0] === 'Acon}') {
            tpl = tplResourceAconLog;
        }
        lexeme = lexeme.replace(/{.*?}/, tpl({ type }));
        match = lexeme.match(/{(.*?[IA]con)}/);
    }
    return lexeme;
}
export function getDeckLexeme() {
    return _('Deck');
}
export function getRoundLexeme() {
    return _('Round');
}
export function getDiscardLexeme() {
    return _('Discard');
}
export function getExpandConnectionsLexeme() {
    return _('Expand this to see Connections');
}
export function getExpandLocationsLexeme() {
    return _('Expand this to see locations to choose from');
}
export function getSelectorAllLexeme() {
    return _('All');
}
export function getSelectorLocationsLexeme() {
    return _('Locations');
}
export function getSelectorConnectionsLexeme() {
    return _('Connections');
}
export function getFeatureAreaLexeme() {
    return _('Do not discard {cardIcon} from your hand during the Cleanup phase.');
}
export function getWorkersActionLexeme() {
    return _('Spend 2 {workerIcon} to gain 1 Resource or 1 {cardIcon}. This Action may be activated any number of times.');
}
export function getOpenProdActionLexeme() {
    return _('Open Production: Spend 1 {workerIcon} to gain 1 {resourceName}. {playerName} will receive 1 {workerIcon} as a bonus.');
}
export function getFactionActionLexeme(faction) {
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
export function getCardWarningLexeme() {
    return _('You\'re going to get one or more Location card(s) and, therefore, Reset Turn option will be unavailable (or will reset you to the state after drawing)');
}
export function getPassWarningLexeme() {
    return _('After you pass, you will not be able to take any Actions for the round. Also other players will not interact with your Locations in any way.');
}
export function getNextTurnPassWarningLexeme() {
    return _('On your next turn as an action, you\'re going to pass. This means you will not be able to take any Actions for the round. Also other players will not interact with your Locations in any way. They still can before your next turn starts.');
}
export function getIDontCareFactionChooseLexeme() {
    return _('Faction will be assigned randomly based on what your opponents chose as their last priority');
}
export function getFactionChooserHeaderLexeme() {
    return _('Choose your faction preferences<br/>(1 is the most preferred, 4 is the least)');
}
export function getFactionChooserDisclaimerLexeme() {
    return _('Please note that the chosen faction is not guaranteed. If multiple players choose the same faction, it will be assigned randomly.');
}
export function getFactionChooserLeftSideLexeme() {
    return _('Side 1');
}
export function getFactionChooserRightSideLexeme() {
    return _('Side 2');
}
export function getProductionHeaderLexeme() {
    return _('Production');
}
export function getActionsHeaderLexeme() {
    return _('Actions');
}
export function getPriorityHeaderLexeme() {
    return _('Priority:');
}
export function getConnectionsSpendLexeme() {
    return _('Spend 2 {workerIcon} to gain:');
}
