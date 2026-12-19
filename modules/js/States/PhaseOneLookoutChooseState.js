define(['dojo', 'dojo/_base/declare'], (dojo, declare) => {
    return declare('state.phaseOneLookoutChoose', null, {
        constructor() {
            this._notifications.push(['newConnections', 1]);
            this._notifications.push(['firstPlayerChanged', 1]);
        },

        onEnteringStatePhaseOneLookoutChoose(args) {
            debug('phaseOneLookoutChoose state', args);
            // A pick can arrive before the cards are placed, its notification waits for this
            this.lookoutShown = this.showLookout(args);
        },

        async showLookout(args) {
            dojo.removeClass('lookout', 'hidden');
            dojo.addClass('connections', 'hidden');
            this.forEachPlayer((player) => {
                this.setPlayerUnpass(player.id);
            });
            await this.waitForDisappearance('.moving');
            this.destroyAll('#lookout .location');
            args.locations.forEach((location) => {
                const locationElement = this.addLocation(location, $('lookout'));
                if (this.isCurrentPlayerActive()) {
                    this.addSelectableClass(locationElement);
                    this.dojoConnect(
                        locationElement,
                        () => this.clickLocationLookout(this.extractId(locationElement, 'location'))
                    );
                }
            });
            this.querySingle(`#deckHeader .headerValue`).innerText = args.deckCount;
            dojo.removeClass('deckConnectionsBlock', 'collapsed');
            dojo.addClass('collapseButton', 'hidden');
            dojo.removeClass('peekConnections', 'hidden');
            this.setCorrectClassToOverlapCards();
        },

        clickLocationLookout(id) {
            this.takeAction('actChooseCardLookout', { id: id })
        },

        notif_newConnections(n) {
            debug('Notif: newConnections', n);
            this.destroyAll('#connections .connection');
            this.addConnections(n.args.connections);
        },

        notif_firstPlayerChanged(n) {
            debug('Notif: firstPlayerChanged', n);
            this.slide('firstPlayer', this.bga.playerPanels.getElement(n.args.player_id).querySelector('.firstPlayerWrapper'));
        },
    });
});
