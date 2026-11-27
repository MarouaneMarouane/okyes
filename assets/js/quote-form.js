(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var form = document.getElementById('okyes-devis-form');
        if (!form) return;
        var config = null;
        var money = function (n) { return new Intl.NumberFormat('fr-MA', { maximumFractionDigits: 2 }).format(n) + ' DH HT'; };
        function values() { return Object.fromEntries(new FormData(form).entries()); }
        window.okyesWhatsAppSnapshot = function () {
            var input = values();
            return window.OkYesWhatsApp.build(input, config ? window.OkYesQuote.calculate(input, config) : null);
        };
        function update() {
            var input = values();
            ['led', 'stage', 'totem', 'mapping'].forEach(function (key) {
                var panel = document.getElementById('quote-' + key + '-dimensions');
                var enabled = input[key + '_choice'] === 'yes';
                panel.hidden = !enabled;
                panel.querySelectorAll('input').forEach(function (field) { field.disabled = !enabled; });
            });
            if (!config) return;
            input = values();
            var quote = window.OkYesQuote.calculate(input, config);
            var tier = quote.tier ? config.tiers.find(function (t) { return t.id === quote.tier; }) : null;
            document.getElementById('quote-room-result').textContent = quote.area === null ?
                'Renseignez la largeur et la longueur pour connaître votre gamme.' :
                new Intl.NumberFormat('fr-MA').format(quote.area) + ' m² — ' + (tier ? 'Gamme ' + tier.id + ' recommandée' : 'Étude personnalisée au-delà de 600 m²');
            ['sound', 'lighting'].forEach(function (key) {
                document.getElementById('quote-' + key + '-price').textContent = tier ? money(tier[key]) + '/jour' : 'Tarif après étude de votre salle';
                form.elements[key].value = input[key + '_choice'] === 'no' ? 'Non' :
                    input[key + '_choice'] === 'advice' || !tier ? 'À conseiller' : 'Gamme ' + tier.id;
            });
            form.elements.led.value = input.led_choice === 'yes' ? 'Écran LED' : input.led_choice === 'advice' ? 'À conseiller' : 'Non';
            form.elements.stage_type.value = input.stage_choice === 'yes' ? 'Scène' : input.stage_choice === 'advice' ? 'À conseiller' : 'Non';
            form.elements.mapping.value = input.mapping_choice === 'yes' ? 'Mapping' : input.mapping_choice === 'advice' ? 'À conseiller' : 'Non';
            form.elements.dj_regie.value = [input.dj_choice === 'yes' ? 'DJ' : '', input.streaming_choice === 'yes' ? 'Streaming' : ''].filter(Boolean).join(', ') || 'Non';
            if (window.okCurrentStep === 5 && window.okyesBuildRecap) window.okyesBuildRecap();
        }
        form.addEventListener('input', update);
        form.addEventListener('change', update);
        function newRequestId() { form.elements.request_id.value = window.crypto && crypto.randomUUID ? crypto.randomUUID() : 'req-' + Date.now() + '-' + Math.random().toString(16).slice(2); }
        newRequestId();
        form.addEventListener('reset', function () { setTimeout(function () { newRequestId(); update(); }, 0); });
        update();
        Promise.all(['assets/data/pricing.json', 'assets/data/logistics.json'].map(function (url) {
            return fetch(url, {cache:'no-cache'}).then(function (response) { if (!response.ok) throw new Error('pricing'); return response.json(); });
        }))
            .then(function (data) { config = data[0]; config.logistics = data[1]; update(); })
            .catch(function () {
                document.getElementById('quote-room-result').textContent = 'Notre équipe confirmera la gamme adaptée à votre salle après réception de votre demande.';
            });
    });
}());
