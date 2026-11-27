(function (root, factory) {
    if (typeof module === 'object' && module.exports) module.exports = factory();
    else root.OkYesWhatsApp = factory();
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';
    function build(input, quote) {
        var money = function (n) { return new Intl.NumberFormat('fr-FR', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(n) + ' DH HT'; };
        var text = ['Bonjour OkYes, voici le récapitulatif de ma demande de devis envoyée depuis votre site.'];
        [['name','Nom'],['phone','Téléphone'],['email','E-mail'],['company','Société'],['event_type','Événement'],['location','Lieu'],['event_start','Début'],['event_end','Fin'],['event_days','Durée'],['request_id','Identifiant de demande']].forEach(function (field) {
            if (input[field[0]]) text.push(field[1] + ' : ' + input[field[0]]);
        });
        text.push('');
        if (quote) {
            text.push('ESTIMATION INDICATIVE HT');
            if (quote.area !== null) text.push('Surface de salle : ' + quote.area + ' m²');
            quote.lines.forEach(function (line) {
                text.push(line.label + ' : ' + (line.amount === null ? 'à préciser' :
                    line.quantity + ' ' + line.unit + ' × ' + money(line.unitPrice) + (line.period === 'event' ? '/heure = ' : '/jour = ') + money(line.amount) + (line.period === 'event' ? ' sur l’événement' : '/jour')));
            });
            text.push('Prestations chiffrées par jour : ' + money(quote.dailySubtotal));
            if (quote.duration) {
                quote.duration.rates.forEach(function (rate,index) { text.push('Jour '+(index+1)+' · '+rate+' % : '+money(Math.round(quote.dailySubtotal*rate)/100)); });
                if (quote.duration.extraDays) text.push('Jours 4 à '+quote.days+' · '+quote.duration.extraDays+' journée(s) à 50 % : '+money(Math.round(quote.dailySubtotal*quote.duration.extraDays*50)/100));
                text.push('Prestations après remises : '+money(Math.round(quote.dailySubtotal*quote.duration.factor*100)/100));
                text.push('Remises hors transport, hébergement et mapping horaire.');
            }
            if (quote.eventSubtotal > 0) text.push('Mapping sur l’événement : ' + money(quote.eventSubtotal));
            if (quote.logistics) {
                var l = quote.logistics;
                text.push('Transport aller-retour depuis Casablanca : ' + (l.transportHT === null ? 'à chiffrer' : money(l.transportHT) + ' (forfait unique, ' + l.city + ', env. ' + l.distanceKm + ' km aller)'));
                text.push('Hébergement de toute l’équipe : ' + (l.nights === null ? 'dates à préciser' : l.nights + ' nuit(s) × 1 000 DH HT = ' + money(l.lodgingHT)));
            }
            text.push('Total événement HT : ' + (quote.totalHT === null ? 'à compléter après étude' : money(quote.totalHT)));
            quote.notes.forEach(function (note) { text.push(note); });
        } else {
            text.push('Estimation à confirmer par l’équipe OkYes.');
            ['sound', 'lighting', 'led', 'stage', 'totem', 'dj', 'streaming', 'mapping'].forEach(function (key) {
                if (input[key + '_choice'] && input[key + '_choice'] !== 'no') text.push(key + ' : ' + (input[key + '_choice'] === 'yes' ? 'demandé' : 'à conseiller'));
            });
        }
        ['message', 'extra_needs'].forEach(function (key) {
            if (input[key]) text.push((key === 'message' ? 'Message' : 'Autres besoins') + ' : ' + input[key]);
        });
        text.push('', 'Sous réserve de validation technique et de disponibilité.');
        return 'https://wa.me/212698337292?text=' + encodeURIComponent(text.join('\n'));
    }
    return {build: build};
}));
