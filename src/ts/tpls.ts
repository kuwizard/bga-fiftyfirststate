export const tplPlayerBoard = ({ pId, card, iron, gun, fuel, brick, arrowGrey, arrowRed, arrowBlue, arrowUni, worker, ammo, defence, devel }: { pId: string | number; card: string | number; iron: string | number; gun: string | number; fuel: string | number; brick: string | number; arrowGrey: string | number; arrowRed: string | number; arrowBlue: string | number; arrowUni: string | number; worker: string | number; ammo: string | number; defence: string | number; devel: string | number }): string => `
    <div class="playerResourcesWrapper">
        <div class="cardsAndStuff">
            <div id="card_${pId}" class="card resource">
                <span class="cardIcon resourceIcon">
                    <span class="cardValue resourceValue">${card}</span>
                </span>
            </div>
            <div class="firstPlayerWrapper"></div>
        </div>
        <div class="playerResources">
            <div id="iron_${pId}" class="iron resource">
                <span class="ironIcon resourceIcon">
                    <span class="ironValue resourceValue">${iron}</span>
                </span>
            </div>
            <div id="gun_${pId}" class="gun resource">
                <span class="gunIcon resourceIcon">
                    <span class="gunValue resourceValue">${gun}</span>
                </span>
            </div>
            <div id="fuel_${pId}" class="fuel resource">
                <span class="fuelIcon resourceIcon">
                    <span class="fuelValue resourceValue">${fuel}</span>
                </span>
            </div>
            <div id="brick_${pId}" class="brick resource">
                <span class="brickIcon resourceIcon">
                    <span class="brickValue resourceValue">${brick}</span>
                </span>
            </div>
            <div id="arrowGrey_${pId}" class="arrowGrey resource">
                <span class="arrowGreyIcon resourceIcon">
                    <span class="arrowGreyValue resourceValue">${arrowGrey}</span>
                </span>
            </div>
            <div id="arrowRed_${pId}" class="arrowRed resource">
                <span class="arrowRedIcon resourceIcon">
                    <span class="arrowRedValue resourceValue">${arrowRed}</span>
                </span>
            </div>
            <div id="arrowBlue_${pId}" class="arrowBlue resource">
                <span class="arrowBlueIcon resourceIcon">
                    <span class="arrowBlueValue resourceValue">${arrowBlue}</span>
                </span>
            </div>
            <div id="arrowUni_${pId}" class="arrowUni resource">
                <span class="arrowUniIcon resourceIcon">
                    <span class="arrowUniValue resourceValue">${arrowUni}</span>
                </span>
            </div>
            <div id="worker_${pId}" class="worker resource">
                <span class="workerIcon resourceIcon">
                    <span class="workerValue resourceValue">${worker}</span>
                </span>
            </div>
            <div id="ammo_${pId}" class="ammo resource">
                <span class="ammoIcon resourceIcon">
                    <span class="ammoValue resourceValue">${ammo}</span>
                </span>
            </div>
            <div id="defence_${pId}" class="defence resource">
                <span class="defenceIcon resourceIcon">
                    <span class="defenceValue resourceValue">${defence}</span>
                </span>
            </div>
            <div id="devel_${pId}" class="devel resource">
                <span class="develIcon resourceIcon">
                    <span class="develValue resourceValue">${devel}</span>
                </span>
            </div>
        </div>
    </div>`;

/** The Virtual Player's: it has no Goods to show */
export const tplVirtualPlayerPanel = (): string => `<div class="playerResourcesWrapper"><div class="cardsAndStuff"></div></div>`;

export const tplBoard = (): string => `<div id="board"><div id="toTop"></div></div>`;

const tplNameAndCards = (): string => `<div class="nameCardsWrapper">
            <div class="name"></div>
            <div class="cards">
                <div class="production cardsBlock"></div>
                <div class="feature cardsBlock"></div>
                <div class="actions cardsBlock"></div>
            </div>
        </div>`;

/** The State of a Virtual Player that is of no faction */
export const tplVirtualPlayerBoard = ({ id }: { id: number }): string => `<div id="faction_${id}" class="factionBoard">${tplNameAndCards()}</div>`;

/** Cards the Virtual Player has revealed this round; hidden while there are none */
export const tplVirtualPlayerPile = ({ pile, header }: { pile: string; header: string }): string => `<div class="virtualPlayerPile" data-pile="${pile}">
        <div class="virtualPlayerPileHeader">${header}</div>
        <div class="virtualPlayerPileCards"></div>
    </div>`;

export const tplFactionBoard = ({ id, faction }: { id: string | number; faction: string | number }): string => `
    <div id="faction_${id}" class="factionBoard">
        <div class="factionWrapper">
            <div class="deals"></div>
            <div class="faction" data-faction="${faction}">
                <div id="featureArea_${id}" class="featureArea"></div>
                <div class="spentArea">
                    <div class="spent" data-order="0"></div>
                    <div class="spent" data-order="1"></div>
                    <div class="spent" data-order="2"></div>
                </div>
                <div id="actionsArea_${id}" class="actionsArea"></div>
                <div id="spendWorkersArea_${id}" class="spendWorkersArea"></div>
            </div>
        </div>
        ${tplNameAndCards()}
    </div>
    `;

export const tplLocation = ({ additionalClass, id, expansionClass, sprite }: { additionalClass: string | number; id: string | number; expansionClass: string | number; sprite: string | number }): string => `<div class="locationWrapper location${additionalClass}" id="location_${id}">
        <div class="locationImage${expansionClass}" data-sprite="${sprite}">
            <div class="resources"></div>
        </div>
    </div>`;

export const tplOldFace = (): string => `<div class="oldFace"></div>`;

export const tplKeepCard = ({ index }: { index: number }): string => `<div class="keepCard" style="--index: ${index}">
        <div class="keepCardInner"><div class="keepCardBack"></div></div>
    </div>`;

export const tplWreckageToken = ({ position }: { position: string | number }): string => `<div class="wreckageToken" data-position="${position}"></div>`;

export const tplWreckTarget = ({ position }: { position: string | number }): string => `<div class="wreckTarget" data-position="${position}"></div>`;

export const tplConnection = ({ id, additionalClass, sprite }: { id: string | number; additionalClass: string | number; sprite: string | number }): string => `<div id="connection_${id}" class="connection${additionalClass}" data-sprite="${sprite}"></div>`;

export const tplHand = (): string => `<div id="hand" class="all">
            <div id="handLocations"></div>
            <div id="handConnections"></div>
        </div>`;

export const tplDeckConnections = (): string => `<div id="deckConnectionsBlock">
        <div id="deckDiscard">
            <div id="deckBlock">
                <div id="deckHeader"></div>
                <div id="deck"></div>
            </div>
            <div id="discardBlock">
                <div id="discardHeader"></div>
                <div id="discard"></div>
            </div>
            <div id="roundBlock">
                <div id="roundHeader"></div>
                <div id="round"></div>
            </div>
        </div>
        <div id="connections"><div id="connectionsCards"></div></div>
        <div id="lookout" class="hidden"></div>
        <div id="collapseButton">
        </div>
    </div>`;

export const tplArrowUp = (): string => `
            <svg fill="#000000" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 330 330" xml:space="preserve">
                <path id="XMLID_222_" d="M250.606,154.389l-150-149.996c-5.857-5.858-15.355-5.858-21.213,0.001
                c-5.857,5.858-5.857,15.355,0.001,21.213l139.393,139.39L79.393,304.394c-5.857,5.858-5.857,15.355,0.001,21.213
                C82.322,328.536,86.161,330,90,330s7.678-1.464,10.607-4.394l149.999-150.004c2.814-2.813,4.394-6.628,4.394-10.606
                C255,161.018,253.42,157.202,250.606,154.389z"/>
            </svg>`;

export const tplHeader = ({ text, value }: { text: string | number; value: string | number }): string => `<span class="header">
        <span class="headerText">${text}</span>
        <span class="headerValue">${value}</span>
    </span>`;

export const tplResourceIcon = ({ type }: { type: string | number }): string => `<span class="${type}Icon resourceIcon"></span>`;

export const tplResourceIconLog = ({ type }: { type: string | number }): string => `<span class="${type}Icon resourceIcon logIcon"></span>`;

export const tplResourceAconLog = ({ type }: { type: string | number }): string => `<span class="${type}Acon resourceAcon logAcon"></span>`;

export const tplResourceBlock = ({ type }: { type: string | number }): string => `<span class="${type}Block resourceBlock"></span>`;

export const tplCollapsedText = ({ text }: { text: string | number }): string => `<div class="collapsedText">${text}</div>`;

export const tplSelector = (): string => `<div id="handSelector">
            <div id="unselected">
                <div class="allBlock"></div>
                <div class="locationsBlock"></div>
                <div class="connectionsBlock"></div>
            </div>
            <div id="selected">
                <div class="allBlock"></div>
                <div class="locationsBlock"></div>
                <div class="connectionsBlock"></div>
            </div>
            <div id="clickArea">
                <div class="allBlock"></div>
                <div class="locationsBlock"></div>
                <div class="connectionsBlock"></div>
            </div>
        </div>`;

export const tplLocationText = ({ name, type, description, activatedHidden, mayBeActivated, hidden, bbonus, bonusDescription }: { name: string | number; type: string | number; description: string | number; activatedHidden: string | number; mayBeActivated: string | number; hidden: string | number; bbonus: string | number; bonusDescription: string | number }): string => `<div class="locationNameText">${name}</div>
    <b>${type}:</b> ${description}.<span class="mayBeActivated ${activatedHidden}">
        ${mayBeActivated}
    </span>
    <br/>
    <div class="buildingBonus${hidden}">
        <b>${bbonus}:</b> ${bonusDescription}.
    </div>`;

export const tplConnectionText = ({ name, type, description }: { name: string | number; type: string | number; description: string | number }): string => `<div class="locationNameText">${name}</div>
    <b>${type}:</b> ${description}.`;

export const tplFirstPlayer = (): string => `<div id="firstPlayer"></div>`;

export const tplFactionChooser = ({ header, disclaimer }: { header: string | number; disclaimer: string | number }): string => `<div id="factionChooser">
        <div id="chooserHeader">${header}</div>
        <div id="chooserDisclaimer">${disclaimer}</div>
        <div id="factions"></div>
    </div>`;

export const tplFactionToChoose = ({ type, productionHeader, production, actionsHeader, actions, priorityHeader, altType, optionOne, optionTwo }: { type: string | number; productionHeader: string | number; production: string | number; actionsHeader: string | number; actions: string | number; priorityHeader: string | number; altType: string | number; optionOne: string | number; optionTwo: string | number }): string => `<div class="factionToChoose" data-faction="${type}">
        <div class="factionName"></div>
        <div class="productionHeader">${productionHeader}</div>
        <div class="production">${production}</div>
        <div class="actionsHeader">${actionsHeader}</div>
        <div class="actions">${actions}</div>
        <div class="priority">
            <span class="priorityHeader">${priorityHeader}</span>
            <span class="priorityDropdownWrapper">
                <select id="priorityDropdown_${type}" class="priorityDropdown">
                    <option value="0">Any</option>
                    <option value="1">1</option>
                    <option value="2">2</option>
                    <option value="3">3</option>
                    <option value="4">4</option>
                </select>
            </span>
        </div>
        <div class="sideChooser">
            <span id="factionInfo_${altType}" class="factionInfo" data-type="${altType}">?</span>
            <span class="optionOne">${optionOne}</span>
            <input type="checkbox" id="switch_${type}" class="switch" checked/><label for="switch_${type}">Toggle</label>
            <span class="optionTwo">${optionTwo}</span>
            <span id="factionInfo_${type}" class="factionInfo" data-type="${type}">?</span>
        </div>
    </div>`;

export const tplMidsizeDialog = ({ content }: { content: string | number }): string => `<div class="midSizeDialog">${content}</div>`;

export const tplKeyhole = ({ pId }: { pId: string | number }): string => `
    <div id="scroll_to_${pId}" class="keyhole">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 85 145">
            <path fill="currentColor" d="M 1.6,144.19321 C 0.72,143.31321 0,141.90343 0,141.06039 0,140.21734 5.019,125.35234 11.15333,108.02704 L 22.30665,76.526514 14.626511,68.826524 C 8.70498,62.889705 6.45637,59.468243 4.80652,53.884537 0.057,37.810464 3.28288,23.775161 14.266011,12.727735 23.2699,3.6711383 31.24961,0.09115725 42.633001,0.00129225 c 15.633879,-0.123414 29.7242,8.60107205 36.66277,22.70098475 8.00349,16.263927 4.02641,36.419057 -9.54327,48.363567 l -6.09937,5.36888 10.8401,30.526466 c 5.96206,16.78955 10.84011,32.03102 10.84011,33.86992 0,1.8389 -0.94908,3.70766 -2.10905,4.15278 -1.15998,0.44513 -19.63998,0.80932 -41.06667,0.80932 -28.52259,0 -39.386191,-0.42858 -40.557621,-1.6 z M 58.000011,54.483815 c 3.66666,-1.775301 9.06666,-5.706124 11.99999,-8.735161 l 5.33334,-5.507342 -6.66667,-6.09345 C 59.791321,26.035633 53.218971,23.191944 43.2618,23.15582 33.50202,23.12041 24.44122,27.164681 16.83985,34.94919 c -4.926849,5.045548 -5.023849,5.323672 -2.956989,8.478106 3.741259,5.709878 15.032709,12.667218 24.11715,14.860013 4.67992,1.129637 13.130429,-0.477436 20,-3.803494 z m -22.33337,-2.130758 c -2.8907,-1.683676 -6.3333,-8.148479 -6.3333,-11.893186 0,-11.58942 14.57544,-17.629692 22.76923,-9.435897 8.41012,8.410121 2.7035,22.821681 -9,22.728685 -2.80641,-0.0223 -6.15258,-0.652121 -7.43593,-1.399602 z m 14.6667,-6.075289 c 3.72801,-4.100734 3.78941,-7.121364 0.23656,-11.638085 -2.025061,-2.574448 -3.9845,-3.513145 -7.33333,-3.513145 -10.93129,0 -13.70837,13.126529 -3.90323,18.44946 3.50764,1.904196 7.30574,0.765377 11,-3.29823 z m -11.36999,0.106494 c -3.74071,-2.620092 -4.07008,-7.297494 -0.44716,-6.350078 3.2022,0.837394 4.87543,-1.760912 2.76868,-4.29939 -1.34051,-1.615208 -1.02878,-1.94159 1.85447,-1.94159 4.67573,0 8.31873,5.36324 6.2582,9.213366 -1.21644,2.27295 -5.30653,5.453301 -7.0132,5.453301 -0.25171,0 -1.79115,-0.934022 -3.42099,-2.075605 z"></path>
        </svg>
    </div>`;

export const tplEye = (): string => `
    <div id="peekConnections">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 576 512">
            <!--! Font Awesome Pro 6.2.1 by @fontawesome - https://fontawesome.com License - https://fontawesome.com/license (Commercial License) Copyright 2022 Fonticons, Inc. -->
            <path d="M288 32c-80.8 0-145.5 36.8-192.6 80.6C48.6 156 17.3 208 2.5 243.7c-3.3 7.9-3.3 16.7 0 24.6C17.3 304 48.6 356 95.4 399.4C142.5 443.2 207.2 480 288 480s145.5-36.8 192.6-80.6c46.8-43.5 78.1-95.4 93-131.1c3.3-7.9 3.3-16.7 0-24.6c-14.9-35.7-46.2-87.7-93-131.1C433.5 68.8 368.8 32 288 32zM432 256c0 79.5-64.5 144-144 144s-144-64.5-144-144s64.5-144 144-144s144 64.5 144 144zM288 192c0 35.3-28.7 64-64 64c-11.5 0-22.3-3-31.6-8.4c-.2 2.8-.4 5.5-.4 8.4c0 53 43 96 96 96s96-43 96-96s-43-96-96-96c-2.8 0-5.6 .1-8.4 .4c5.3 9.3 8.4 20.1 8.4 31.6z">
            </path>
        </svg>
    </div>`;

export const tplSoloResult = ({ outcome, player, opponent, score, virtualScore, note, titleHeader, title }: { outcome: string; player: string; opponent: string; score: number; virtualScore: number; note: string; titleHeader: string; title: string }): string => `
    <div id="soloResult">
        <div class="soloResultCard">
            <div class="soloResultPlate">
                <div class="soloResultOutcome">${outcome}</div>
                ${title ? `<div>${titleHeader}</div><div class="soloResultTitle">${title}</div>` : ''}
                ${note ? `<div>${note}</div>` : ''}
                <div class="soloResultScores">
                    <div>${player} <span class="soloResultScore">${score}</span>${tplResourceIcon({ type: 'score' })}</div>
                    <div>${opponent} <span class="soloResultScore">${virtualScore}</span>${tplResourceIcon({ type: 'score' })}</div>
                </div>
            </div>
        </div>
    </div>`;
