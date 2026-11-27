<?php
function okyes_client_email_html($data, $quote, $reference, $contactEmail, $internal = false) {
    $esc = function($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $money = function($value) { return number_format($value, 2, ',', ' ') . ' DH'; };
    $complete = $quote !== null && $quote['totalHT'] !== null;
    $title = $complete ? 'Votre événement prend forme.' : 'Votre projet est entre de bonnes mains.';
    if ($internal) $title = 'Nouvelle demande de devis.';
    $clientBlock = '';
    if ($internal) {
        $clientBlock = '<tr><td style="padding:0 24px 24px"><h2 style="font-size:17px;margin:0 0 10px">Coordonnées du client</h2><table role="presentation" width="100%" cellspacing="0" cellpadding="0">';
        foreach (array('name'=>'Nom', 'company'=>'Société', 'phone'=>'Téléphone', 'email'=>'E-mail') as $key=>$label) {
            if (!empty($data[$key])) $clientBlock .= '<tr><td style="padding:6px 10px 6px 0;color:#72727c;width:100px">'.$label.'</td><td style="padding:6px 0;word-break:break-word"><strong>'.$esc($data[$key]).'</strong></td></tr>';
        }
        $clientBlock .= '</table></td></tr>';
    }
    $details = '';
    foreach (array('event_type'=>'Événement', 'location'=>'Lieu', 'event_start'=>'Du', 'event_end'=>'Au', 'event_days'=>'Durée') as $key=>$label) {
        if (!empty($data[$key])) $details .= '<tr><td style="padding:7px 0;color:#72727c;width:100px">'.$label.'</td><td style="padding:7px 0;font-weight:bold">'.$esc($data[$key]).'</td></tr>';
    }
    if (empty($data['event_start']) && !empty($data['event_date'])) $details .= '<tr><td style="padding:7px 0;color:#72727c">Date</td><td>'.$esc($data['event_date']).'</td></tr>';
    if ($internal) foreach (array('venue_type'=>'Espace', 'largeur'=>'Largeur salle (m)', 'longueur'=>'Longueur salle (m)', 'hauteur'=>'Hauteur salle (m)', 'guests'=>'Invités', 'led'=>'Écran LED', 'led_largeur'=>'Largeur LED (m)', 'led_hauteur'=>'Hauteur LED (m)', 'led_quantite'=>'Nombre d’écrans', 'stage_type'=>'Scène', 'stage_largeur'=>'Largeur scène (m)', 'stage_profondeur'=>'Profondeur scène (m)', 'stage_hauteur'=>'Hauteur scène (m)', 'sound'=>'Sonorisation', 'lighting'=>'Éclairage', 'dj_regie'=>'DJ / régie', 'mapping'=>'Mapping', 'mapping_hours'=>'Heures mapping', 'totem_quantite'=>'Nombre de totems') as $key=>$label) {
        if (isset($data[$key]) && $data[$key] !== '' && $data[$key] !== '-') $details .= '<tr><td style="padding:7px 10px 7px 0;color:#72727c">'.$label.'</td><td style="padding:7px 0">'.$esc($data[$key]).'</td></tr>';
    }
    $lines = '';
    if ($quote !== null) foreach ($quote['lines'] as $line) {
        $period = $line['period'] === 'event' ? 'sur l’événement' : 'par jour';
        $quantity = $line['quantity'] === null ? 'Quantité à préciser' : $esc($line['quantity'].' '.$line['unit']).' × '.$esc($money($line['unitPrice'])).($line['period'] === 'event' ? '/heure' : '/jour');
        $amount = $line['amount'] === null ? 'À préciser' : $esc($money($line['amount']));
        $lines .= '<tr><td style="padding:16px 8px 16px 0;border-bottom:1px solid #e9e9ef"><strong>'.$esc($line['label']).'</strong><br><span style="font-size:12px;color:#72727c">'.$quantity.'</span></td><td align="right" style="padding:16px 0;border-bottom:1px solid #e9e9ef;white-space:nowrap"><strong>'.$amount.'</strong><br><span style="font-size:12px;color:#72727c">'.$period.'</span></td></tr>';
    }
    $summary = '';
    if ($quote !== null) {
        $summary = '<p style="margin:0 0 8px">'.($quote['complete'] ? 'Prestations par jour' : 'Prestations déjà chiffrées par jour').' : <strong>'.$esc($money($quote['dailySubtotal'])).' HT</strong></p>';
        if ($quote['eventSubtotal'] > 0) $summary .= '<p style="margin:0 0 8px">Mapping sur l’événement : <strong>'.$esc($money($quote['eventSubtotal'])).' HT</strong></p>';
        if ($quote['days']) $summary .= '<p style="margin:0">Durée de facturation : '.$esc($quote['days']).' jour(s)</p>';
        if (!empty($quote['duration'])) {
            foreach ($quote['duration']['rates'] as $index=>$rate) $summary .= '<p style="margin:8px 0">Jour '.($index+1).' · '.$rate.' % : <strong>'.$esc($money(round($quote['dailySubtotal']*$rate/100,2))).' HT</strong></p>';
            if ($quote['duration']['extraDays']) $summary .= '<p style="margin:8px 0">Jours 4 à '.$esc($quote['days']).' · '.$esc($quote['duration']['extraDays']).' journée(s) à 50 % : <strong>'.$esc($money(round($quote['dailySubtotal']*$quote['duration']['extraDays']*0.5,2))).' HT</strong></p>';
            $summary .= '<p style="margin:8px 0">Prestations après remises : <strong>'.$esc($money(round($quote['dailySubtotal']*$quote['duration']['factor'],2))).' HT</strong></p>';
            $summary .= '<p style="font-size:12px">Remises sur les prestations journalières, hors transport, hébergement et mapping horaire.</p>';
        }
    }
    $notes = '';
    if (!empty($quote['logistics'])) {
        $l = $quote['logistics'];
        $summary .= '<p style="margin:12px 0 8px">Transport aller-retour : <strong>'.($l['transportHT'] === null ? 'à chiffrer' : $esc($money($l['transportHT'])).' HT').'</strong></p>';
        if ($l['distanceKm'] !== null) $summary .= '<p style="margin:0 0 8px;font-size:12px">Depuis Casablanca vers '.$esc($l['city']).' · environ '.$esc($l['distanceKm']).' km aller · forfait unique</p>';
        $summary .= '<p style="margin:0 0 8px">Hébergement équipe : <strong>'.($l['nights'] === null ? 'dates à préciser' : $esc($l['nights']).' nuit(s) × 1 000 DH HT = '.$esc($money($l['lodgingHT'])).' HT').'</strong></p>';
        $summary .= '<p style="margin:0;font-size:12px">Frais estimatifs à confirmer selon l’adresse et les moyens mobilisés.</p>';
    }
    if ($quote !== null) foreach ($quote['notes'] as $note) $notes .= '<p style="margin:6px 0">'.$esc($note).'</p>';
    if (!$complete) $notes = '<p style="margin:0 0 10px"><strong>Étude personnalisée à compléter</strong></p><p>Notre équipe vous contactera pour préciser les éléments nécessaires. Aucun total définitif n’est établi à ce stade.</p>'.$notes;
    $description = explode("\n\nAutres besoins : ", $data['message'] ?? '', 2)[0];
    foreach (array('Votre message'=>$description, 'Autres besoins'=>$data['extra_needs'] ?? '') as $label=>$value) {
        if (trim($value) !== '') $notes .= '<p style="margin:14px 0 0"><strong>'.$label.'</strong><br>'.nl2br($esc($value)).'</p>';
    }
    $total = $complete ? $esc($money($quote['totalHT'])) : 'À compléter';
    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Votre estimation OkYes</title></head>'
    .'<body style="margin:0;padding:0;background:#f3f3f7;color:#22222d;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.6">'
    .'<div style="display:none;max-height:0;overflow:hidden">'.($internal ? 'Nouvelle demande client : coordonnées, besoins techniques et estimation HT.' : 'Votre projet événementiel : récapitulatif et estimation HT par OkYes.').'</div>'
    .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f3f7"><tr><td align="center" style="padding:24px 12px">'
    .'<table role="presentation" width="640" cellspacing="0" cellpadding="0" style="width:100%;max-width:640px;background:#ffffff;border-collapse:collapse">'
    .'<tr><td style="padding:28px 24px;background:#191923;border-bottom:5px solid #e4348a"><img src="cid:okyes-logo" alt="OkYes" width="140" style="display:block;width:140px;max-width:100%;height:auto"><p style="margin:16px 0 0;color:#dddde5;font-size:11px;letter-spacing:2px">VOTRE PARTENAIRE ÉVÉNEMENTIEL</p></td></tr>'
    .'<tr><td style="padding:30px 24px 20px"><p style="margin:0 0 12px;color:#b71d66;font-size:12px;font-weight:bold">'.($internal ? 'NOTIFICATION INTERNE · OKYES' : ($complete ? 'ESTIMATION INDICATIVE HT' : 'DEMANDE DE DEVIS REÇUE')).'</p><h1 style="margin:0 0 16px;font-size:28px;line-height:1.2">'.$title.'</h1>'.($internal ? '<p>Une nouvelle demande a été reçue depuis le formulaire. Retrouvez les coordonnées du client, ses besoins et le chiffrage indicatif ci-dessous.</p>' : '<p>Bonjour '.$esc($data['name']).',</p><p>Merci de faire confiance à OkYes. Voici le récapitulatif de votre demande et des prestations prévues pour votre événement.</p>').'<p style="margin:20px 0 0;font-size:12px;color:#72727c">RÉFÉRENCE &nbsp; <strong style="color:#22222d">'.$esc($reference).'</strong></p></td></tr>'
    .$clientBlock
    .'<tr><td style="padding:0 24px 24px"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f7f7fa"><tr><td style="padding:18px"><h2 style="font-size:17px;margin:0 0 8px">Votre événement</h2><table role="presentation" width="100%" cellspacing="0" cellpadding="0">'.$details.'</table></td></tr></table></td></tr>'
    .($lines ? '<tr><td style="padding:0 24px 24px"><h2 style="font-size:17px;margin:0 0 4px">Le détail de vos prestations</h2><p style="margin:0 0 8px;font-size:12px;color:#72727c">Montants hors taxes · prestations par jour, mapping sur les heures totales</p><table width="100%" cellspacing="0" cellpadding="0" style="font-size:14px">'.$lines.'</table></td></tr>' : '')
    .'<tr><td style="padding:0 24px 24px"><div style="padding:22px;background:#fff2f8;border-left:4px solid #e4348a">'.$summary.'<p style="font-size:12px;margin:22px 0 4px;color:#a82262">TOTAL ESTIMÉ DE L’ÉVÉNEMENT HT</p><p style="font-size:30px;line-height:1.25;font-weight:bold;margin:0">'.$total.'</p></div></td></tr>'
    .($notes ? '<tr><td style="padding:0 24px 24px">'.$notes.'</td></tr>' : '')
    .'<tr><td style="padding:0 24px 30px"><h2 style="font-size:17px;margin:0 0 8px">La prochaine étape</h2><p style="margin:0 0 20px">'.($internal ? 'Vérifiez la faisabilité technique, les disponibilités et les informations à compléter avant de confirmer le devis au client. Répondre à cet e-mail permet de contacter directement le client.' : 'Notre équipe vérifie la faisabilité technique et les disponibilités. Une question ou une modification ? Répondez simplement à cet e-mail en rappelant votre référence.').'</p><a href="mailto:'.$esc($internal ? ($data['email'] ?? $contactEmail) : $contactEmail).'" style="display:inline-block;background:#e4348a;color:#ffffff;text-decoration:none;padding:12px 20px;font-weight:bold;border-radius:4px">'.($internal ? 'Répondre au client' : 'Échanger avec OkYes').'</a></td></tr>'
    .'<tr><td style="padding:24px;background:#191923;color:#dddde5;font-size:12px"><strong style="color:#ffffff">L’équipe OkYes</strong><br><a href="mailto:'.$esc($contactEmail).'" style="color:#ffffff">'.$esc($contactEmail).'</a><p style="margin:16px 0 0;color:#bcbcc8">Estimation indicative, sous réserve de validation technique et de disponibilité. Tous les montants sont HT. Ce message ne confirme pas une réservation.</p></td></tr>'
    .'</table></td></tr></table></body></html>';
}

// MIME builder is independent of SMTP so encoding can be verified without sending.
function okyes_email_mime($text, $html = null, $logoPath = null) {
    if ($html === null) return array('headers'=>"Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n", 'body'=>chunk_split(base64_encode($text), 76, "\r\n"));
    $alt = 'alt_' . bin2hex(random_bytes(12));
    $related = 'related_' . bin2hex(random_bytes(12));
    $logo = $logoPath && is_file($logoPath) ? file_get_contents($logoPath) : false;
    if ($logo === false) $html = str_replace('<img src="cid:okyes-logo" alt="OkYes" width="140" style="display:block;width:140px;max-width:100%;height:auto">', '<strong style="font-size:30px;color:#ffffff">OkYes</strong>', $html);
    $body = '--'.$alt."\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text),76,"\r\n");
    $body .= '--'.$alt."\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html),76,"\r\n").'--'.$alt."--\r\n";
    $headers = 'Content-Type: multipart/alternative; boundary="'.$alt."\"\r\n";
    if ($logo !== false) {
        $headers = 'Content-Type: multipart/related; boundary="'.$related."\"\r\n";
        $body = '--'.$related."\r\nContent-Type: multipart/alternative; boundary=\"".$alt."\"\r\n\r\n".$body.
            '--'.$related."\r\nContent-Type: image/png\r\nContent-ID: <okyes-logo>\r\nContent-Disposition: inline; filename=\"okyes-logo.png\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($logo),76,"\r\n").'--'.$related."--\r\n";
    }
    return array('headers'=>$headers, 'body'=>$body);
}
