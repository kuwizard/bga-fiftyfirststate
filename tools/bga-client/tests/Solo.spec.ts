/*
 * A solo table: the Virtual Player's panel is BGA's own for an automata, and the Lookout brings
 * its cards into its State, live and after F5. In the Action phase it claims the Connections left,
 * then attacks.
 */
import { expect, test, type PlayerTab, type Table } from './fixtures';

const stateOf = (tab: PlayerTab) => tab.game.locator('#faction_0 .cardsBlock .location');
/** Without BGA's own box of spectators */
const panelsOf = (tab: PlayerTab) => tab.game.locator('.player-board:has(.player-name)');
const lookoutOf = (tab: PlayerTab) => tab.game.locator('#lookout .location');
const END_TURN = /^\s*End turn(\s*\(\d+\))?\s*$/;

test('the Lookout gives the Virtual Player its cards', async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1, opponent: 'newYork' });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    const tab = await table.open(a);

    await expect(panelsOf(tab)).toHaveCount(2);
    await expect(tab.game.locator('#player_name_0')).toHaveText(/^\s*Virtual Player\s*$/);
    await expect(tab.game.locator('#player_score_0')).toHaveText('0');
    await expect(tab.game.locator('#faction_0 .name')).toHaveText('Virtual Player');
    await expect(tab.game.locator('.factionBoard')).toHaveCount(2);
    await expect(tab.game.locator('#faction_0 .faction')).toHaveAttribute('data-faction', '0');
    await expect(lookoutOf(tab)).toHaveCount(4);
    await expect(stateOf(tab)).toHaveCount(0);

    await tab.click(lookoutOf(tab).first());
    await tab.click(END_TURN);
    await expect(lookoutOf(tab)).toHaveCount(2);
    await expect(stateOf(tab)).toHaveCount(1);

    await tab.click(lookoutOf(tab).first());
    await tab.click(END_TURN);
    await expect(stateOf(tab)).toHaveCount(4);
    const lines = tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player gets' });
    await expect(lines).toHaveCount(4);
    const cards = await stateOf(tab).evaluateAll((all) => all.map((card) => card.id).sort());

    await tab.reload();
    await expect(panelsOf(tab)).toHaveCount(2);
    expect(await stateOf(tab).evaluateAll((all) => all.map((card) => card.id).sort())).toEqual(cards);
    await expect(lines).toHaveCount(4);
    for (const i of [0, 1, 2, 3]) {
        await expect(lines.nth(i).locator('.playername[style*="color"]')).toHaveText('Virtual Player');
        await expect(lines.nth(i).locator('.locationName b')).toHaveCount(1);
    }
});

test('the Virtual Player claims a Connection after the turn and passes after the pass', async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1 });
    await table.arrange('answerUntil', 'phaseThreeAction');
    await table.arrange('giveGoods', a, { worker: 2 });
    const tab = await table.open(a);
    const faceUp = tab.game.locator('#connectionsCards .connection:not(.back)');
    const faceDown = tab.game.locator('#connectionsCards .connection.back');
    const score = tab.game.locator('#player_score_0');
    const claims = tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player claims a Connection card' });
    await expect(faceUp).toHaveCount(2);

    await tab.click(faceUp.first());
    await tab.click(END_TURN);
    await expect(faceUp).toHaveCount(0);
    await expect(faceDown).toHaveCount(2);
    await expect(score).toHaveText('2');
    await expect(claims).toHaveCount(1);
    await expect(claims.locator('.playername[style*="color"]')).toHaveText('Virtual Player');
    await expect(tab.game.locator('#handConnections .connection')).toHaveCount(1);

    await tab.reload();
    await expect(faceUp).toHaveCount(0);
    await expect(score).toHaveText('2');
    await expect(claims).toHaveCount(1);

    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await tab.reload();
    await expect(tab.game.locator('#logs .log').filter({ hasText: 'Virtual Player passes' })).toHaveCount(1);
    await expect(tab.game.locator('.player-board.passed')).toHaveCount(0);
    await expect(score).toHaveText('2');
});

/** On the Action turn, no Connection left to claim, enough workers for the turns to play */
async function attacked(table: Table, cards: string[]): Promise<PlayerTab> {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1 });
    await table.arrange('answerUntil', 'phaseThreeAction');
    await table.arrange('virtualPlayerAttacks');
    await table.arrange('deckTop', cards);
    await table.arrange('giveGoods', a, { worker: 2 * cards.length });

    return table.open(a);
}

/** Two workers for a fuel, and the end of the turn */
async function playATurn(tab: PlayerTab): Promise<void> {
    await tab.click(tab.game.locator(`#spendWorkersArea_${tab.playerId}`));
    await tab.click(tab.game.locator('#generalactions .bgabutton:has(.fuelIcon)'));
    // Workers left: it asks whether to spend two more
    if (await tab.button('No').isVisible()) await tab.click('No');
    await tab.click(END_TURN);
}

test('the Virtual Player attacks: a miss, then a Location Razed, then it passes', async ({ table }) => {
    const tab = await attacked(table, ['church', 'scrap_metal', 'school']);
    const shelter = await table.arrange<number>('build', tab.playerId, 'shelter');
    await tab.reload();
    const card = tab.game.locator(`#location_${shelter}`);
    const log = (text: string) => tab.game.locator('#logs .log').filter({ hasText: text });
    const attacks = log('Virtual Player attacks with');
    const razes = log('Virtual Player razes');

    await playATurn(tab);
    await expect(attacks).toHaveCount(1);
    await expect(log('The attack is unsuccessful')).toHaveCount(1);
    await expect(card).not.toHaveClass(/back/);

    await playATurn(tab);
    await expect(attacks).toHaveCount(2);
    await expect(card).toHaveClass(/back/);
    const pile = tab.game.locator('#faction_0 .virtualPlayerPile[data-pile="attack"]');
    await expect(pile.locator('.location')).toHaveCount(2);
    const revealed = await pile.locator('.location').evaluateAll((cards) => cards.map((c) => c.id));
    await tab.reload();
    await expect(pile).toBeVisible();
    expect(await pile.locator('.location').evaluateAll((cards) => cards.map((c) => c.id))).toEqual(revealed);
    await expect(tab.game.locator('#player_score_0')).toHaveText('2');

    const check = async () => {
        await expect(attacks.locator('.playername[style*="color"]')).toHaveText(['Virtual Player', 'Virtual Player']);
        // The newest line is the first
        await expect(attacks.locator('.locationName b')).toHaveText(['Scrap Metal', 'Church']);
        await expect(razes.locator('.locationName b')).toHaveText('Shelter');
        await expect(razes.locator('.playername[style*="color"]')).toHaveCount(2);
        await expect(razes.locator('.ironIcon')).toHaveCount(1);
    };
    await check();

    await playATurn(tab);
    await expect(attacks).toHaveCount(2);
    await expect(tab.game.locator('.player-board.passed')).toHaveCount(1);
    await expect(pile.locator('.location')).toHaveCount(0);
    await expect(pile).toBeHidden();
    // The last card revealed is on top of the discard pile, live and after F5
    const top = tab.game.locator('#discard .location');
    await expect(top).toHaveCount(1);
    const id = await top.getAttribute('id');
    await expect(tab.game.locator('#discardHeader .headerValue')).toHaveText(await discardCount(table, tab));
    await tab.reload();
    await expect(top).toHaveAttribute('id', id!);
    await expect(card).toHaveClass(/back/);
    await check();
});

const discardCount = async (table: Table, tab: PlayerTab) => String((await table.page(tab.playerId)).gamedatas.discard);

/** The ids of the cards in one of the Virtual Player's piles, the first revealed first */
const pileOf = (tab: PlayerTab, pile: 'attack' | 'merchant' | 'development') =>
    tab.game.locator(`#faction_0 .virtualPlayerPile[data-pile="${pile}"]`);
const idsIn = (pile: ReturnType<typeof pileOf>) => pile.locator('.location').evaluateAll((cards) => cards.map((card) => card.id));

test("the Mutants' five attacks all show, inside the board", async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1, opponent: 'mutants' });
    await table.arrange('answerUntil', 'phaseThreeAction');
    await table.arrange('virtualPlayerAttacks');
    // No Location to hit: every attack misses
    await table.arrange('giveGoods', a, { worker: 12 });
    const tab = await table.open(a!);
    const pile = pileOf(tab, 'attack');
    await expect(pile).toBeHidden();

    for (let attacks = 1; attacks <= 5; attacks++) {
        await playATurn(tab);
        await expect(pile.locator('.location')).toHaveCount(attacks);
    }
    const check = async () => {
        const board = (await tab.game.locator('#faction_0').boundingBox())!;
        const boxes = await Promise.all((await pile.locator('.locationImage').all()).map(async (card) => (await card.boundingBox())!));
        expect(boxes).toHaveLength(5);
        boxes.forEach((box, i) => {
            if (i > 0) expect(box.y).toBeGreaterThan(boxes[i - 1]!.y + 20);
            expect(box.y + box.height).toBeLessThanOrEqual(board.y + board.height);
            expect(box.x + box.width).toBeLessThanOrEqual(board.x + board.width);
        });
    };
    await check();
    const ids = await idsIn(pile);
    await tab.reload();
    expect(await idsIn(pile)).toEqual(ids);
    await check();

    await playATurn(tab);
    await expect(pile).toBeHidden();
    await expect(tab.game.locator('#discardHeader .headerValue')).toHaveText(await discardCount(table, tab));
});

test('a Shield is discarded instead of the Location', async ({ table }) => {
    const tab = await attacked(table, ['scrap_metal']);
    const shelter = await table.arrange<number>('build', tab.playerId, 'shelter', false, true);
    await tab.reload();
    const card = tab.game.locator(`#location_${shelter}`);
    await expect(card.locator('.defenceIcon')).toHaveCount(1);

    await playATurn(tab);
    await expect(card.locator('.defenceIcon')).toHaveCount(0);
    await expect(card).not.toHaveClass(/back/);
    await expect(tab.game.locator('#player_score_0')).toHaveText('0');
    await expect(tab.game.locator('#logs .log').filter({ hasText: 'instead of losing it' }).locator('.locationName b')).toHaveText('Shelter');
});

test("the player uses the Virtual Player's Open Production, then Razes it", async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'new', seed: 1 });
    await table.arrange('answerUntil', 'phaseThreeAction');
    const tank = await table.arrange<number>('build', 0, 'fuel_tank');
    await table.arrange('giveGoods', a, { worker: 1, arrowRed: 3 });
    const tab = await table.open(a);
    const card = tab.game.locator(`#faction_0 .production #location_${tank}`);
    const score = tab.game.locator('#player_score_0');
    const log = (text: string) => tab.game.locator('#logs .log').filter({ hasText: text });

    await tab.click(card);
    await tab.click('Use it as open production');
    await expect(score).toHaveText('1');
    await expect(card.locator('.workerIcon')).toHaveCount(1);
    // It then claims a Connection, for 2 more
    await tab.click(END_TURN);
    await expect(score).toHaveText('3');

    await tab.click(card);
    await expect(tab.game.locator(`#faction_0 #location_${tank}`)).toHaveCount(0);
    const top = tab.game.locator(`#discard #location_${tank}`);
    await expect(top).toHaveCount(1);
    await expect(top).not.toHaveClass(/back/);
    await expect(top.locator('.resourceIcon')).toHaveCount(0);
    await expect(tab.game.locator('#discardHeader .headerValue')).toHaveText(await discardCount(table, tab));

    const check = async () => {
        for (const line of [log('as an Open Production'), log('The card is discarded')]) {
            await expect(line).toHaveCount(1);
            await expect(line.locator('.locationName b')).toHaveText('Fuel Tank');
            await expect(line.locator('.playername[style*="color"]')).toHaveCount(2);
        }
        await expect(log('as an Open Production').locator('.scoreIcon')).toHaveCount(1);
        await expect(log('The card is discarded').locator('.arrowRedIcon')).toHaveCount(3);
    };
    await check();
    await tab.reload();
    await expect(top).toHaveCount(1);
    await expect(score).toHaveText('3');
    await check();
});

/** The Virtual Player on its first turn in `mode`, enough workers for the turns to play */
async function against(table: Table, opponent: 'merchants' | 'appalachians', mode: string, cards: string[], seed: number = 1): Promise<number> {
    const [a] = await table.create({ players: 1, variant: 'new', seed, opponent });
    await table.arrange('answerUntil', 'phaseThreeAction');
    await table.arrange('virtualPlayerAttacks', mode);
    await table.arrange('deckTop', cards);
    await table.arrange('giveGoods', a, { worker: 2 * cards.length + 2 });

    return a;
}

test('the Merchants take a Deal, then pass', async ({ table }) => {
    const a = await against(table, 'merchants', 'merchant', ['quarry', 'scrap_metal']);
    await table.arrange('toDeal', a, 'shelter');
    const tab = await table.open(a);
    const deal = tab.game.locator(`#faction_${a} .deals .ironIcon`);
    await expect(tab.game.locator('#faction_0 .faction')).toHaveAttribute('data-faction', '3');
    await expect(tab.game.locator('#faction_0 .playername')).toHaveCSS('color', 'rgb(0, 0, 255)');
    const log = (text: string) => tab.game.locator('#logs .log').filter({ hasText: text });
    await expect(deal).toHaveCount(1);

    await playATurn(tab);
    await expect(log('no matching Deal')).toHaveCount(1);
    await expect(deal).toHaveCount(1);

    await playATurn(tab);
    await expect(deal).toHaveCount(0);
    const pile = pileOf(tab, 'merchant');
    await expect(pile.locator('.location')).toHaveCount(2);
    const revealed = await idsIn(pile);
    const top = tab.game.locator('#discard .location');
    await expect(top).toHaveCount(1);
    const check = async () => {
        await expect(log('attacks Deals with').locator('.locationName b')).toHaveText(['Scrap Metal', 'Quarry']);
        await expect(log('loses a Deal').locator('.locationName b')).toHaveText('Shelter');
        await expect(log('loses a Deal').locator('.ironIcon')).toHaveCount(1);
        await expect(tab.game.locator('#discardHeader .headerValue')).toHaveText(await discardCount(table, tab));
    };
    await check();
    const id = await top.getAttribute('id');
    await tab.reload();
    await expect(top).toHaveAttribute('id', id!);
    await expect(deal).toHaveCount(0);
    expect(await idsIn(pile)).toEqual(revealed);
    await check();

    await playATurn(tab);
    await expect(tab.game.locator('.player-board.passed')).toHaveCount(1);
    await expect(pile).toBeHidden();
    await expect(tab.game.locator('#discard .location')).toHaveCount(1);
    await check();
});

test('the Appalachians rebuild for a point, then attack', async ({ table }) => {
    const a = await against(table, 'appalachians', 'rebuild', ['church', 'scrap_metal', 'museum'], 3);
    // Seed 3: no card the Lookout gave it matches either (one without a Type would), only the Shelter does
    await table.arrange('build', 0, 'shelter');
    const tab = await table.open(a);
    const score = tab.game.locator('#player_score_0');
    const log = (text: string) => tab.game.locator('#logs .log').filter({ hasText: text });

    await playATurn(tab);
    await playATurn(tab);
    await expect(score).toHaveText('1');
    const check = async () => {
        await expect(log('tries to rebuild with').locator('.locationName b')).toHaveText(['Scrap Metal', 'Church']);
        await expect(log('has a matching Type').locator('.locationName b')).toHaveText('Shelter');
        await expect(log('has a matching Type').locator('.playername[style*="color"]')).toHaveText('Virtual Player');
        await expect(log('has a matching Type').locator('.scoreIcon')).toHaveCount(1);
        await expect(log('The rebuild is unsuccessful')).toHaveCount(1);
    };
    await check();
    await expect(pileOf(tab, 'development').locator('.location')).toHaveCount(2);
    const revealed = await idsIn(pileOf(tab, 'development'));
    await tab.reload();
    await expect(score).toHaveText('1');
    expect(await idsIn(pileOf(tab, 'development'))).toEqual(revealed);
    await check();

    await playATurn(tab);
    await expect(log('attacks with').locator('.locationName b')).toHaveText('Museum');
    await expect(pileOf(tab, 'development')).toBeHidden();
    await expect(pileOf(tab, 'attack').locator('.location')).toHaveCount(1);
    await expect(tab.game.locator('#discard .location')).toHaveCount(1);
});

test("the player Wrecks a Type of the Virtual Player's Location", async ({ table }) => {
    const [a] = await table.create({ players: 1, variant: 'wreckage', seed: 1 });
    await table.arrange('answerUntil', 'phaseOneLookoutChoose');
    await table.arrange('toActionPhase', a);
    const arena = await table.arrange<number>('build', 0, 'arena');
    const killTeam = await table.arrange<number>('build', a, 'kill_team');
    await table.arrange('giveGoods', a, { gun: 1 });
    const tab = await table.open(a);
    const card = tab.game.locator(`#faction_0 #location_${arena}`);
    const line = tab.game.locator('#logs .log').filter({ hasText: 'to Wreck the' });

    await tab.click(tab.game.locator(`#location_${killTeam}`));
    await expect(card.locator('.wreckTarget')).toHaveCount(2);
    await tab.click(card.locator('.wreckTarget[data-position="1"]'));

    const check = async () => {
        await expect(card.locator('.wreckageToken')).toHaveCount(1);
        await expect(line).toHaveCount(1);
        await expect(line.locator('.playername[style*="color"]').last()).toHaveText('Virtual Player');
        await expect(line.locator('.locationName b')).toHaveText(['Kill Team', 'Arena']);
    };
    await check();
    await expect(tab.game.locator('.wreckTarget')).toHaveCount(0);
    await tab.reload();
    await check();
});

for (const { score, line, title } of [
    { score: 45, line: 'wins against', title: 'Human' },
    { score: 24, line: 'loses against', title: null },
]) {
    test(`the end of the game: the player ${line} the Virtual Player`, async ({ table }) => {
        const [a] = await table.create({ players: 1, variant: 'new', seed: 1 });
        await table.arrange('answerUntil', 'phaseOneLookoutChoose');
        await table.arrange('toActionPhase', a);
        await table.arrange('build', 0, 'church');
        await table.arrange('soloScores', score - 1, 23);
        await table.arrange('build', a, 'shelter');
        const tab = await table.open(a);
        const log = (text: string) => tab.game.locator('#logs .log').filter({ hasText: text });
        const banner = tab.game.getByText('This is the last round!');

        // It claims a Connection: 25
        await playATurn(tab);
        await expect(tab.game.locator('#player_score_0')).toHaveText('25');
        await expect(banner).toHaveCount(1);
        await expect(log('End of game is triggered').locator('.scoreIcon')).toHaveCount(1);
        await tab.click('Pass');
        await tab.click(tab.game.locator('.standard_popin .bgabutton').filter({ hasText: 'I confirm' }));

        const check = async () => {
            await expect(tab.game.locator('#player_score_0')).toHaveText('26');
            await expect(tab.game.locator(`#player_score_${a}`)).toHaveText(String(score));
            await expect(log(line)).toHaveCount(1);
            await expect(log(line).locator('.playername[style*="color"]').last()).toHaveText('Virtual Player');
            if (title) await expect(log(line)).toContainText(`${score} to 26, and earns the title of ${title}!`);
            else await expect(log(line)).toContainText(`${score} to 26`);
            await expect(banner).toHaveCount(0);
            const panel = tab.game.locator('#soloResult');
            await expect(panel).toHaveCount(1);
            await expect(panel.locator('.soloResultOutcome')).toHaveText(title ? 'Victory' : 'Defeat');
            await expect(panel.locator('.soloResultScore')).toHaveText([String(score), '26']);
            await expect(panel.locator('.soloResultTitle')).toHaveText(title ? [title] : []);
            const header = panel.locator('.soloResultPlate > div').filter({ hasText: 'has earned the title of' });
            await expect(header.locator('.playername[style*="color"]')).toHaveCount(title ? 1 : 0);
        };
        await check();
        await tab.reload();
        await check();
        await expect(log('End of game is triggered').locator('.scoreIcon')).toHaveCount(1);
    });
}
