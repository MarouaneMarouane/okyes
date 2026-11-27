(function (root, factory) {
    if (typeof module === 'object' && module.exports) module.exports = factory();
    else root.OkYesQuote = factory();
}(typeof window !== 'undefined' ? window : this, function () {
    'use strict';
    function positive(value) {
        var text = String(value == null ? '' : value).trim().replace(',', '.');
        if (!/^\d+(?:\.\d+)?$/.test(text)) return null;
        var n = Number(text);
        return Number.isFinite(n) && n > 0 && n <= 1000000 ? n : null;
    }
    function round(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }
    function ledTier(area, config) {
        return area === null ? null : config.ledTiers.find(function (t) {
            return t.maxArea === null || (t.inclusive ? area <= t.maxArea : area < t.maxArea);
        });
    }
    function date(text) {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(text || '')) return null;
        var n = Date.parse(text + 'T00:00:00Z');
        return Number.isFinite(n) && new Date(n).toISOString().slice(0, 10) === text ? n : null;
    }
    function calculate(input, config) {
        var width = positive(input.largeur), length = positive(input.longueur);
        var area = width && length ? round(width * length) : null;
        var tier = area ? config.tiers.find(function (t) { return area <= t.maxArea; }) || null : null;
        var start = date(input.event_start), end = date(input.event_end);
        var days = start !== null && end !== null && end >= start ? (end - start) / 86400000 + 1 : null;
        var lines = [], notes = [];
        function line(key, label, quantity, rate, unit, period) {
            period = period || 'day';
            lines.push({ key: key, label: label, quantity: quantity, unit: unit,
                unitPrice: rate, period: period,
                amount: quantity === null ? null : round(quantity * rate),
                daily: period === 'day' && quantity !== null ? round(quantity * rate) : null });
        }
        ['sound', 'lighting'].forEach(function (key) {
            var label = key === 'sound' ? 'Sonorisation' : 'Éclairage';
            var mode = input[key + '_choice'] || 'advice';
            if (mode === 'no') return;
            if (mode === 'advice') { notes.push(label + ' : à définir avec notre équipe.'); return; }
            if (!tier) { notes.push(label + (area ? ' : étude personnalisée au-delà de 600 m².' : ' : dimensions de la salle à préciser.')); return; }
            line(key, label + ' — Gamme ' + tier.id, 1, tier[key], 'forfait');
        });
        var led = input.led_choice || 'no';
        if (led === 'advice') notes.push('Écran LED : dimensions à définir avec notre équipe.');
        if (led === 'yes') {
            var lw = positive(input.led_largeur), lh = positive(input.led_hauteur), lq = positive(input.led_quantite);
            var ledArea = lw && lh && lq && Number.isInteger(lq) ? round(lw * lh * lq) : null;
            var ledGrade = ledTier(ledArea, config);
            line('led', 'Écran LED' + (ledGrade ? ' — Gamme ' + ledGrade.id : ''), ledArea, ledGrade ? ledGrade.rate : null, 'm²');
            if (ledArea === null) notes.push('Écran LED : largeur, hauteur et nombre d’écrans à préciser.');
        }
        var stage = input.stage_choice || 'no';
        if (stage === 'advice') notes.push('Scène : dimensions à définir avec notre équipe.');
        if (stage === 'yes') {
            var sw = positive(input.stage_largeur), sl = positive(input.stage_profondeur);
            var stageArea = sw && sl ? sw * sl : null;
            line('stage', 'Scène', stageArea, config.stagePerSquareMeter, 'm²');
            if (stageArea === null) notes.push('Scène : largeur et profondeur à préciser.');
        }
        var totem = input.totem_choice || 'no';
        if (totem === 'advice') notes.push('Totems LED mobiles : quantité à définir.');
        if (totem === 'yes') {
            var tq = positive(input.totem_quantite);
            if (!Number.isInteger(tq)) tq = null;
            line('totem', 'Totem LED mobile', tq, config.totemPerUnit, 'unité(s)');
            if (tq === null) notes.push('Totems LED mobiles : nombre d’unités à préciser.');
        }
        ['dj', 'streaming'].forEach(function (key) {
            var mode = input[key + '_choice'] || 'no';
            var label = key === 'dj' ? 'DJ' : 'Streaming';
            if (mode === 'advice') notes.push(label + ' : à définir avec notre équipe.');
            if (mode === 'yes') line(key, label, 1, key === 'dj' ? config.djPerDay : config.streamingPerDay, 'forfait');
        });
        var mapping = input.mapping_choice || 'no';
        if (mapping === 'advice') notes.push('Mapping : nombre total d’heures à définir.');
        if (mapping === 'yes') {
            var hours = positive(input.mapping_hours);
            line('mapping', 'Projection mapping', hours, config.mappingPerHour, 'heure(s)', 'event');
            if (hours === null) notes.push('Mapping : nombre total d’heures à préciser.');
        }
        if (input.extra_needs && String(input.extra_needs).trim()) notes.push('Prestations complémentaires : chiffrage personnalisé.');
        if (!lines.length && !notes.length) notes.push('Précisez au moins une prestation souhaitée.');
        var daily = round(lines.reduce(function (sum, item) { return sum + (item.daily || 0); }, 0));
        var oneOff = round(lines.reduce(function (sum, item) { return sum + (item.period === 'event' ? item.amount || 0 : 0); }, 0));
        var logisticsEngine = typeof module === 'object' && module.exports ? require('./quote-logistics.js') : window.OkYesLogistics;
        var logisticsConfig = config.logistics || (typeof module === 'object' && module.exports ? require('../data/logistics.json') : {});
        var logistics = ['gammes-v3','gammes-v4'].includes(input.quote_version) ? logisticsEngine.calculate(input, days, logisticsConfig) : null;
        if (logistics && logistics.transportHT === null) notes.push('Transport : ville à préciser ou trajet à chiffrer.');
        var duration = input.quote_version === 'gammes-v4' && days !== null ? {factor:days === 1 ? 1 : 1.75 + Math.max(0,days-2)*0.5, rates:[100,75,50].slice(0,days), extraDays:Math.max(0,days-3)} : null;
        var complete = notes.length === 0;
        return { version: input.quote_version === 'gammes-v4' ? '2026-10-26-remises-v4' : logistics ? '2026-10-26-logistique-v3' : config.version, area: area, tier: tier ? tier.id : null,
            days: days, lines: lines, notes: notes, dailySubtotal: daily, eventSubtotal: oneOff,
            duration: duration, logistics: logistics, complete: complete, totalHT: complete && days ? round(daily * (duration ? duration.factor : days) + oneOff + (logistics ? logistics.totalHT || 0 : 0)) : null };
    }
    return { calculate: calculate, positive: positive, ledTier: ledTier };
}));
