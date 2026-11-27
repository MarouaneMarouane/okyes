<?php
// Authoritative pricing: never trust totals or tier numbers posted by a browser.
function okyes_positive($value) {
    $text = str_replace(',', '.', trim((string) $value));
    if (!preg_match('/^\d+(?:\.\d+)?$/', $text)) return null;
    $number = (float) $text;
    return is_finite($number) && $number > 0 && $number <= 1000000 ? $number : null;
}
function okyes_quote($input) {
    require_once __DIR__ . '/quote-logistics.php';
    $config = json_decode(file_get_contents(__DIR__ . '/assets/data/pricing.json'), true);
    if (!is_array($config) || empty($config['tiers'])) throw new RuntimeException('Tarifs indisponibles.');
    $width = okyes_positive($input['largeur'] ?? '');
    $length = okyes_positive($input['longueur'] ?? '');
    $area = $width && $length ? round($width * $length, 2) : null;
    $tier = null;
    foreach ($config['tiers'] as $candidate) {
        if ($area && $area <= $candidate['maxArea']) { $tier = $candidate; break; }
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $input['event_start'] ?? '');
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $input['event_end'] ?? '');
    $days = $start && $end && $start->format('Y-m-d') === ($input['event_start'] ?? '') &&
        $end->format('Y-m-d') === ($input['event_end'] ?? '') && $end >= $start ? (int) $start->diff($end)->days + 1 : null;
    $lines = array(); $notes = array();
    $add = function($key, $label, $quantity, $rate, $unit, $period = 'day') use (&$lines) {
        $lines[] = array('key'=>$key, 'label'=>$label, 'quantity'=>$quantity, 'unit'=>$unit,
            'unitPrice'=>$rate, 'period'=>$period, 'amount'=>$quantity === null ? null : round($quantity * $rate, 2),
            'daily'=>$period === 'day' && $quantity !== null ? round($quantity * $rate, 2) : null);
    };
    foreach (array('sound'=>'Sonorisation', 'lighting'=>'Éclairage') as $key=>$label) {
        $mode = $input[$key . '_choice'] ?? 'advice';
        if ($mode === 'no') continue;
        if ($mode === 'advice') { $notes[] = $label . ' : à définir avec notre équipe.'; continue; }
        if (!$tier) { $notes[] = $label . ($area ? ' : étude personnalisée au-delà de 600 m².' : ' : dimensions de la salle à préciser.'); continue; }
        $add($key, $label . ' — Gamme ' . $tier['id'], 1, $tier[$key], 'forfait');
    }
    $mode = $input['led_choice'] ?? 'no';
    if ($mode === 'advice') $notes[] = 'Écran LED : dimensions à définir avec notre équipe.';
    if ($mode === 'yes') {
        $w = okyes_positive($input['led_largeur'] ?? ''); $h = okyes_positive($input['led_hauteur'] ?? '');
        $q = okyes_positive($input['led_quantite'] ?? '');
        $quantity = $w && $h && $q && floor($q) == $q ? round($w * $h * $q, 2) : null;
        $ledGrade = null;
        if ($quantity !== null) foreach ($config['ledTiers'] as $grade) {
            if ($grade['maxArea'] === null || ($grade['inclusive'] ? $quantity <= $grade['maxArea'] : $quantity < $grade['maxArea'])) {
                $ledGrade = $grade; break;
            }
        }
        $add('led', 'Écran LED' . ($ledGrade ? ' — Gamme ' . $ledGrade['id'] : ''), $quantity, $ledGrade ? $ledGrade['rate'] : null, 'm²');
        if ($quantity === null) $notes[] = 'Écran LED : largeur, hauteur et nombre d’écrans à préciser.';
    }
    $mode = $input['stage_choice'] ?? 'no';
    if ($mode === 'advice') $notes[] = 'Scène : dimensions à définir avec notre équipe.';
    if ($mode === 'yes') {
        $w = okyes_positive($input['stage_largeur'] ?? ''); $l = okyes_positive($input['stage_profondeur'] ?? '');
        $quantity = $w && $l ? $w * $l : null;
        $add('stage', 'Scène', $quantity, $config['stagePerSquareMeter'], 'm²');
        if ($quantity === null) $notes[] = 'Scène : largeur et profondeur à préciser.';
    }
    $mode = $input['totem_choice'] ?? 'no';
    if ($mode === 'advice') $notes[] = 'Totems LED mobiles : quantité à définir.';
    if ($mode === 'yes') {
        $q = okyes_positive($input['totem_quantite'] ?? '');
        if ($q !== null && floor($q) != $q) $q = null;
        $add('totem', 'Totem LED mobile', $q, $config['totemPerUnit'], 'unité(s)');
        if ($q === null) $notes[] = 'Totems LED mobiles : nombre d’unités à préciser.';
    }
    foreach (array('dj'=>'DJ', 'streaming'=>'Streaming') as $key=>$label) {
        $mode = $input[$key . '_choice'] ?? 'no';
        if ($mode === 'advice') $notes[] = $label . ' : à définir avec notre équipe.';
        if ($mode === 'yes') $add($key, $label, 1, $config[$key === 'dj' ? 'djPerDay' : 'streamingPerDay'], 'forfait');
    }
    $mode = $input['mapping_choice'] ?? 'no';
    if ($mode === 'advice') $notes[] = 'Mapping : nombre total d’heures à définir.';
    if ($mode === 'yes') {
        $hours = okyes_positive($input['mapping_hours'] ?? '');
        $add('mapping', 'Projection mapping', $hours, $config['mappingPerHour'], 'heure(s)', 'event');
        if ($hours === null) $notes[] = 'Mapping : nombre total d’heures à préciser.';
    }
    if (trim($input['extra_needs'] ?? '') !== '') $notes[] = 'Prestations complémentaires : chiffrage personnalisé.';
    if (!$lines && !$notes) $notes[] = 'Précisez au moins une prestation souhaitée.';
    $daily = round(array_sum(array_column($lines, 'daily')), 2);
    $event = 0;
    foreach ($lines as $line) if ($line['period'] === 'event') $event += $line['amount'] ?? 0;
    $event = round($event, 2);
    $logistics = okyes_logistics($input, $days);
    if ($logistics !== null && $logistics['transportHT'] === null) $notes[] = 'Transport : ville à préciser ou trajet à chiffrer.';
    $duration = ($input['quote_version'] ?? '') === 'gammes-v4' && $days !== null ? array('factor'=>$days === 1 ? 1 : 1.75+max(0,$days-2)*0.5, 'rates'=>array_slice(array(100,75,50),0,$days), 'extraDays'=>max(0,$days-3)) : null;
    $complete = count($notes) === 0;
    return array('version'=>($input['quote_version'] ?? '') === 'gammes-v4' ? '2026-10-26-remises-v4' : ($logistics !== null ? '2026-10-26-logistique-v3' : $config['version']), 'area'=>$area, 'tier'=>$tier ? $tier['id'] : null,
        'days'=>$days, 'lines'=>$lines, 'notes'=>$notes, 'dailySubtotal'=>$daily, 'eventSubtotal'=>$event,
        'duration'=>$duration, 'logistics'=>$logistics, 'complete'=>$complete, 'totalHT'=>$complete && $days ? round($daily * ($duration['factor'] ?? $days) + $event + ($logistics['totalHT'] ?? 0), 2) : null);
}
function okyes_quote_text($quote) {
    $money = function($n) { return number_format($n, 2, ',', ' ') . ' DH HT'; };
    $text = "ESTIMATION INDICATIVE HT — PRESTATIONS PAR JOUR, MAPPING À L’HEURE\n";
    $text .= 'Surface salle : ' . ($quote['area'] === null ? 'à préciser' : $quote['area'] . ' m²') . "\n";
    $text .= 'Gamme : ' . ($quote['tier'] ?? 'étude personnalisée') . "\n";
    foreach ($quote['lines'] as $line) {
        $text .= $line['label'] . ' : ' . ($line['amount'] === null ? 'à préciser' :
            $line['quantity'] . ' ' . $line['unit'] . ' × ' . $money($line['unitPrice']) .
            ($line['period'] === 'event' ? '/heure = ' : '/jour = ') . $money($line['amount']) .
            ($line['period'] === 'event' ? ' sur l’événement' : '/jour')) . "\n";
    }
    $text .= ($quote['complete'] ? 'Total journalier' : 'Sous-total des prestations chiffrées') . ' : ' . $money($quote['dailySubtotal']) . "/jour\n";
    if (!empty($quote['duration'])) {
        foreach ($quote['duration']['rates'] as $index=>$rate) $text .= 'Jour '.($index+1).' — '.$rate.' % : '.$money(round($quote['dailySubtotal']*$rate/100,2))."\n";
        if ($quote['duration']['extraDays']) $text .= 'Jours 4 à '.$quote['days'].' — '.$quote['duration']['extraDays'].' journée(s) à 50 % : '.$money(round($quote['dailySubtotal']*$quote['duration']['extraDays']*0.5,2))."\n";
        $text .= 'Prestations après remises de durée : '.$money(round($quote['dailySubtotal']*$quote['duration']['factor'],2))."\n";
        $text .= "Remises sur les prestations journalières uniquement ; hors transport, hébergement et mapping horaire.\n";
    }
    if ($quote['eventSubtotal'] > 0) $text .= 'Mapping sur l’événement : ' . $money($quote['eventSubtotal']) . "\n";
    if (!empty($quote['logistics'])) {
        $l = $quote['logistics'];
        $text .= 'Transport aller-retour depuis Casablanca : '.($l['transportHT'] === null ? 'à chiffrer' : $money($l['transportHT']))." (une seule fois)\n";
        if ($l['distanceKm'] !== null) $text .= 'Distance routière aller indicative : '.$l['distanceKm']." km — ".$l['city']."\n";
        $text .= 'Hébergement équipe : '.($l['nights'] === null ? 'nuits à préciser' : $l['nights'].' nuit(s) × 1 000 DH HT = '.$money($l['lodgingHT']))."\n";
    }
    $text .= 'Durée : ' . ($quote['days'] ?? 'à préciser') . " jour(s)\n";
    $text .= 'Total événement HT : ' . ($quote['totalHT'] === null ? 'à compléter' : $money($quote['totalHT'])) . "\n";
    if ($quote['notes']) $text .= implode("\n", $quote['notes']) . "\n";
    return $text . "Montant final et faisabilité confirmés par l’équipe OkYes.\nTarifs : " . $quote['version'];
}
