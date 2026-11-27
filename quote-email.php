<?php
// Build customer-facing messages only from validated data and the server calculation.
function okyes_client_email($data, $quote, $reference, $contactEmail) {
    $complete = $quote !== null && $quote['totalHT'] !== null;
    $title = $complete ? 'Votre estimation HT' : 'Votre demande de devis';
    $subject = '=?UTF-8?B?' . base64_encode('OkYes — ' . $title . ' — ' . $reference) . '?=';
    $text = 'Bonjour ' . $data['name'] . ",\n\nMerci pour votre demande auprès de l’équipe OkYes.\n";
    $text .= 'Référence : ' . $reference . "\n\nVOTRE ÉVÉNEMENT\n";
    foreach (array('event_type'=>'Type', 'location'=>'Lieu', 'event_start'=>'Début', 'event_end'=>'Fin', 'event_days'=>'Durée') as $key=>$label) {
        if (!empty($data[$key])) $text .= $label . ' : ' . $data[$key] . "\n";
    }
    if (empty($data['event_start']) && !empty($data['event_date'])) $text .= 'Date : ' . $data['event_date'] . "\n";
    $text .= "\n";
    if ($quote !== null) {
        $text .= okyes_quote_text($quote) . "\n\n";
    } else {
        $text .= "Votre demande a été reçue. Notre équipe préparera votre devis personnalisé.\n\n";
    }
    if (!$complete) $text .= "Certains éléments nécessitent une étude ou des précisions. Notre équipe vous contactera pour établir le devis personnalisé.\n\n";
    if (!empty($data['extra_needs'])) $text .= 'Autres besoins : ' . $data['extra_needs'] . "\n\n";
    if (!empty($data['message'])) {
        // The Sheets message also contains the canonical calculation; use the original description instead.
        $description = explode("\n\nAutres besoins : ", $data['message'], 2)[0];
        if (trim($description) !== '') $text .= 'Votre message : ' . $description . "\n\n";
    }
    $text .= "Estimation indicative, sous réserve de validation technique et de disponibilité.\n";
    $text .= "Tous les montants indiqués sont hors taxes (HT). Ce message ne confirme pas une réservation.\n\n";
    $text .= "Pour toute précision, répondez directement à cet e-mail en rappelant votre référence.\n";
    $text .= "L’équipe OkYes\n" . $contactEmail . "\n";
    require_once __DIR__ . '/quote-email-html.php';
    return array('subject'=>$subject, 'body'=>$text, 'html'=>okyes_client_email_html($data, $quote, $reference, $contactEmail));
}
