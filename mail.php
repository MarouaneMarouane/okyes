<?php
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
date_default_timezone_set('Africa/Casablanca');
require_once __DIR__ . '/quote-email.php';
require_once __DIR__ . '/quote-email-html.php';

// SMTP Gmail configuration (Option 2)
$SMTP_HOST = "smtp.gmail.com";
$SMTP_PORT = 587;
$SMTP_USER = "comfreshcom@gmail.com";
$privateConfigFile = __DIR__ . '/config.private.php';
$privateConfig = is_file($privateConfigFile) ? require $privateConfigFile : array();
$SMTP_PASS = getenv('OKYES_SMTP_PASSWORD') ?: ($privateConfig['smtp_password'] ?? '');
$SMTP_FROM_EMAIL = "comfreshcom@gmail.com";
$SMTP_FROM_NAME = "OkYes Web";
$GOOGLE_SHEET_WEBHOOK = getenv('OKYES_SHEETS_WEBHOOK') ?: '';

function smtp_read_response($socket) {
    $response = "";
    while (($line = fgets($socket, 515)) !== false) {
        $response .= $line;
        if (preg_match('/^\d{3}\s/', $line)) {
            break;
        }
    }
    return $response;
}

function smtp_expect($socket, $expectedCodes) {
    $response = smtp_read_response($socket);
    $code = (int) substr($response, 0, 3);
    $expected = is_array($expectedCodes) ? $expectedCodes : array($expectedCodes);
    if (!in_array($code, $expected, true)) {
        throw new Exception("SMTP erreur ($code): " . trim($response));
    }
    return $response;
}

function smtp_command($socket, $command, $expectedCodes) {
    fwrite($socket, $command . "\r\n");
    return smtp_expect($socket, $expectedCodes);
}

function smtp_send_mail($host, $port, $username, $password, $fromEmail, $fromName, $toEmail, $subject, $body, $replyTo, $html = null) {
    $socket = stream_socket_client(
        "tcp://{$host}:{$port}",
        $errno,
        $errstr,
        20,
        STREAM_CLIENT_CONNECT
    );

    if (!$socket) {
        throw new Exception("Connexion SMTP impossible: $errstr ($errno)");
    }

    try {
        smtp_expect($socket, 220);
        smtp_command($socket, "EHLO localhost", 250);

        if ((int) $port === 587) {
            smtp_command($socket, "STARTTLS", 220);
            $cryptoEnabled = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                throw new Exception("Impossible d'activer TLS avec le serveur SMTP");
            }
            smtp_command($socket, "EHLO localhost", 250);
        }

        smtp_command($socket, "AUTH LOGIN", 334);
        smtp_command($socket, base64_encode($username), 334);
        smtp_command($socket, base64_encode($password), 235);

        smtp_command($socket, "MAIL FROM:<{$fromEmail}>", 250);
        smtp_command($socket, "RCPT TO:<{$toEmail}>", array(250, 251));
        smtp_command($socket, "DATA", 354);

        $headers  = "MIME-Version: 1.0\r\n";
        $mime = okyes_email_mime($body, $html, __DIR__ . '/assets/img/logo-white.png');
        $headers .= $mime['headers'];
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "Reply-To: {$replyTo}\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

        // Dot-stuffing to comply with SMTP DATA rules.
        $safeBody = preg_replace('/^\./m', '..', $mime['body']);
        $mimeMessage = "Subject: {$subject}\r\n" . $headers . "\r\n" . $safeBody . "\r\n.\r\n";

        fwrite($socket, $mimeMessage);
        smtp_expect($socket, 250);
        smtp_command($socket, "QUIT", 221);
    } finally {
        fclose($socket);
    }

    return true;
}

function save_devis_locally($body) {
    $logFile = __DIR__ . DIRECTORY_SEPARATOR . "private" . DIRECTORY_SEPARATOR . "devis-submissions.log";
    $entry = "\r\n\r\n----- " . date('Y-m-d H:i:s') . " -----\r\n" . $body;
    $written = @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    if ($written !== false) {
        return true;
    }

    // Secondary fallback in temp directory if project file cannot be written.
    $tempLogFile = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . "okyes-devis-submissions.log";
    $tempWritten = @file_put_contents($tempLogFile, $entry, FILE_APPEND | LOCK_EX);
    return $tempWritten !== false;
}

function sheet_response_ok($response) {
    $data = json_decode($response, true);
    return trim($response) === 'OK' || (is_array($data) &&
        (($data['ok'] ?? false) === true || ($data['success'] ?? false) === true || ($data['status'] ?? '') === 'success' || ($data['result'] ?? '') === 'success'));
}

function send_to_google_sheet($url, $payload) {
    if (empty($url) || !is_array($payload)) {
        return false;
    }

    $postData = http_build_query($payload);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_MAXREDIRS, 3);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/x-www-form-urlencoded'
        ));
        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return $response !== false && $httpCode >= 200 && $httpCode < 300 && sheet_response_ok($response);
    }

    $context = stream_context_create(array(
        'http' => array(
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $postData,
            'timeout' => 12,
        )
    ));

    $result = @file_get_contents($url, false, $context);
    return $result !== false && sheet_response_ok($result);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        http_response_code(403);
        echo "Accès refusé.";
        exit;
}

$multiFields = array('led', 'mapping', 'lighting', 'stage_type', 'sound', 'dj_regie');
foreach ($_POST as $field => $value) {
    $items = is_array($value) && in_array($field, $multiFields, true) ? $value : array($value);
    if (count($items) > 30) { http_response_code(400); exit('Trop de valeurs.'); }
    foreach ($items as $item) {
        if (!is_string($item) || strlen($item) > 10000) {
            http_response_code(400); exit('Format de champ invalide.');
        }
    }
}
if (!empty($_POST['website_confirm'])) { http_response_code(400); exit('Envoi refusé.'); }
$isContact = ($_POST['source'] ?? '') === 'okyes-contact-form';

$name     = strip_tags(trim($_POST["name"]    ?? ""));
$phone    = strip_tags(trim($_POST["phone"]   ?? ""));
$email    = filter_var(trim($_POST["email"]   ?? ""), 
                        FILTER_SANITIZE_EMAIL);
$company  = strip_tags(trim($_POST["company"] ?? ""));

$event_type  = strip_tags(trim($_POST["event_type"]  ?? ""));
$location    = strip_tags(trim($_POST["location"]    ?? ""));
$event_start = strip_tags(trim($_POST["event_start"] ?? ""));
$event_end   = strip_tags(trim($_POST["event_end"]   ?? ""));
$event_days  = strip_tags(trim($_POST["event_days"]  ?? ""));
$event_date  = strip_tags(trim($_POST["event_date"]  ?? ""));

$venue_type = strip_tags(trim($_POST["venue_type"] ?? ""));
$largeur    = strip_tags(trim($_POST["largeur"]    ?? "-"));
$longueur   = strip_tags(trim($_POST["longueur"]   ?? "-"));
$hauteur    = strip_tags(trim($_POST["hauteur"]    ?? "-"));
$guests     = strip_tags(trim($_POST["guests"]     ?? ""));

function sanitize_multi_post($value) {
    if (!isset($value) || $value === "") {
        return "Non";
    }
    $items = is_array($value) ? $value : array($value);
    $items = array_map(function($item) {
        return strip_tags(trim((string)$item));
    }, $items);
    $items = array_values(array_filter($items, function($item) {
        return $item !== "";
    }));
    return $items ? implode(", ", $items) : "Non";
}

$led = sanitize_multi_post($_POST["led"] ?? null);
$led_larg = strip_tags(trim($_POST["led_largeur"]  ?? "-"));
$led_haut = strip_tags(trim($_POST["led_hauteur"]  ?? "-"));
$led_qte  = strip_tags(trim($_POST["led_quantite"] ?? "-"));

$mapping = sanitize_multi_post($_POST["mapping"] ?? null);
$lighting = sanitize_multi_post($_POST["lighting"] ?? null);
$stage_type = sanitize_multi_post($_POST["stage_type"] ?? null);
$stage_larg = strip_tags(trim($_POST["stage_largeur"]    ?? "-"));
$stage_prof = strip_tags(trim($_POST["stage_profondeur"] ?? "-"));
$stage_haut = strip_tags(trim($_POST["stage_hauteur"]    ?? "-"));

$sound = sanitize_multi_post($_POST["sound"] ?? null);
$dj_regie = sanitize_multi_post($_POST["dj_regie"] ?? null);

$message = strip_tags(trim($_POST["message"] ?? ""));

if (empty($name) || (!$isContact && empty($phone)) || ($isContact && empty($message)) || 
        !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo "Champs obligatoires manquants.";
        exit;
}

if (preg_match('/[\r\n]/', $email) || strlen($name) > 200 || strlen($phone) > 60) {
    http_response_code(400); exit('Coordonnées invalides.');
}
if ($event_start !== '' || $event_end !== '') {
    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $event_start);
    $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $event_end);
    if (!$startDate || !$endDate || $startDate->format('Y-m-d') !== $event_start ||
        $endDate->format('Y-m-d') !== $event_end || $endDate < $startDate) {
        http_response_code(400); exit('Dates de début et de fin invalides.');
    }
    $days = (int) $startDate->diff($endDate)->days + 1;
    $event_days = $days . ($days > 1 ? ' jours' : ' jour');
    $event_date = $event_start . ' au ' . $event_end . ' (' . $event_days . ')';
}
foreach (array('largeur', 'longueur', 'hauteur', 'led_largeur', 'led_hauteur', 'led_quantite', 'stage_largeur', 'stage_profondeur', 'stage_hauteur', 'totem_quantite', 'mapping_hours') as $field) {
    $value = $_POST[$field] ?? '';
    if ($value !== '' && $value !== '-' && (!is_numeric($value) || (float) $value <= 0 ||
        ($field === 'led_quantite' && (float) $value != (int) $value))) {
        http_response_code(400); exit('Dimensions ou quantité invalides.');
    }
}

$quote = null;
$extraNeeds = '';
if (!$isContact && in_array($_POST['quote_version'] ?? '', array('gammes-v3','gammes-v4'), true)) {
    foreach (array('location','event_start','event_end','largeur','longueur','hauteur') as $requiredField) {
        if (trim($_POST[$requiredField] ?? '') === '' || $_POST[$requiredField] === '-') {
            http_response_code(400); exit('Merci de renseigner la ville, les dates et les trois dimensions de la salle.');
        }
    }
}
if (!$isContact && isset($_POST['quote_version'])) {
    if (!in_array($_POST['quote_version'], array('gammes-v1', 'gammes-v2', 'gammes-v3', 'gammes-v4'), true)) {
        http_response_code(400); exit('Version de formulaire inconnue.');
    }
    foreach (array('sound', 'lighting', 'led', 'stage', 'totem') as $service) {
        if (!in_array($_POST[$service . '_choice'] ?? '', array('yes', 'no', 'advice'), true)) {
            http_response_code(400); exit('Choix de prestation invalide.');
        }
    }
    foreach (array('dj', 'streaming', 'mapping') as $service) {
        if (!isset($_POST[$service . '_choice']) && $_POST['quote_version'] === 'gammes-v1') $_POST[$service . '_choice'] = 'no';
        if (!in_array($_POST[$service . '_choice'] ?? '', array('yes', 'no', 'advice'), true)) {
            http_response_code(400); exit('Choix de prestation invalide.');
        }
    }
    if (strlen($message) > 5000 || strlen($_POST['extra_needs'] ?? '') > 1000) {
        http_response_code(400); exit('Merci de raccourcir la description du projet.');
    }
    require_once __DIR__ . '/quote-pricing.php';
    try {
        $quote = okyes_quote($_POST);
    } catch (Throwable $error) {
        http_response_code(503); exit('Estimation indisponible. Merci de réessayer.');
    }
    $serviceLabel = function($service) use ($quote) {
        if ($_POST[$service . '_choice'] === 'no') return 'Non';
        return $_POST[$service . '_choice'] === 'advice' || !$quote['tier'] ? 'À conseiller' : 'Gamme ' . $quote['tier'];
    };
    $sound = $serviceLabel('sound');
    $lighting = $serviceLabel('lighting');
    $led = $_POST['led_choice'] === 'yes' ? 'Écran LED' : ($_POST['led_choice'] === 'advice' ? 'À conseiller' : 'Non');
    $stage_type = $_POST['stage_choice'] === 'yes' ? 'Scène' : ($_POST['stage_choice'] === 'advice' ? 'À conseiller' : 'Non');
    $mapping = $_POST['mapping_choice'] === 'yes' ? 'Mapping' : ($_POST['mapping_choice'] === 'advice' ? 'À conseiller' : 'Non');
    $regie = array();
    if ($_POST['dj_choice'] === 'yes') $regie[] = 'DJ';
    if ($_POST['streaming_choice'] === 'yes') $regie[] = 'Streaming';
    $dj_regie = $regie ? implode(', ', $regie) : 'Non';
    $extraNeeds = strip_tags(trim($_POST['extra_needs'] ?? ''));
}

$recipient = "comfreshcom@gmail.com";
$subject   = "=?UTF-8?B?" 
                     . base64_encode(($isContact ? "Contact OkYes - " : "Devis OkYes - ") . $name) 
                     . "?=";

$body  = $isContact ? "NOUVEAU MESSAGE CONTACT - OkYes\r\n" : "NOUVELLE DEMANDE DE DEVIS - OkYes\r\n";
$body .= "===================================\r\n\r\n";
$body .= "CLIENT\r\n";
$body .= "Nom      : $name\r\n";
$body .= "Tel      : $phone\r\n";
$body .= "Email    : $email\r\n";
$body .= "Societe  : $company\r\n\r\n";
$body .= "EVENEMENT\r\n";
$body .= "Type     : $event_type\r\n";
$body .= "Lieu     : $location\r\n";
if (!empty($event_start) || !empty($event_end) || !empty($event_days)) {
    $body .= "Debut    : $event_start\r\n";
    $body .= "Fin      : $event_end\r\n";
    $body .= "Duree    : $event_days\r\n\r\n";
} else {
    $body .= "Date     : $event_date\r\n\r\n";
}
$body .= "LIEU\r\n";
$body .= "Type     : $venue_type\r\n";
$body .= "Largeur  : {$largeur}\r\n";
$body .= "Longueur : {$longueur}\r\n";
$body .= "Hauteur  : {$hauteur}\r\n";
$body .= "Invites  : $guests\r\n\r\n";
$body .= "TECHNIQUE\r\n";
$body .= "LED      : $led\r\n";
$body .= "largeur ecran: $led_larg\r\n";
$body .= "hauteur ecran: $led_haut\r\n";
$body .= "Nb d'ecrans: $led_qte\r\n";
$body .= "Mapping  : $mapping\r\n";
$body .= "Eclairage: $lighting\r\n";
$body .= "Scene    : $stage_type\r\n";
$body .= "largeur scene: $stage_larg\r\n";
$body .= "profondeur scene: $stage_prof\r\n";
$body .= "hauteur scene: $stage_haut\r\n";
$body .= "Son      : $sound\r\n";
$body .= "DJ/Regie : $dj_regie\r\n\r\n";
$body .= "DESCRIPTION\r\n$message\r\n\r\n";
if ($quote !== null) {
    $body .= "AUTRES BESOINS\r\n$extraNeeds\r\n\r\n" . okyes_quote_text($quote) . "\r\n\r\n";
}
$body .= "www.OkYes.ma\r\n";
$reference = $isContact ? '' : 'OY-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
if (!$isContact) $body = "Référence : $reference\r\n\r\n" . $body;

$sheetPayload = array(
    'source' => $isContact ? 'okyes-contact-form' : 'okyes-devis-form',
    'submitted_at' => date('Y-m-d H:i:s'),
    'name' => $name,
    'phone' => $phone,
    'email' => $email,
    'company' => $company,
    'event_type' => $event_type,
    'location' => $location,
    'event_start' => $event_start,
    'event_end' => $event_end,
    'event_days' => $event_days,
    'event_date' => $event_date,
    'venue_type' => $venue_type,
    'largeur' => $largeur,
    'longueur' => $longueur,
    'hauteur' => $hauteur,
    'guests' => $guests,
    'led' => $led,
    'led_largeur' => $led_larg,
    'led_hauteur' => $led_haut,
    'led_quantite' => $led_qte,
    'mapping' => $mapping,
    'lighting' => $lighting,
    'stage_type' => $stage_type,
    'stage_largeur' => $stage_larg,
    'stage_profondeur' => $stage_prof,
    'stage_hauteur' => $stage_haut,
    'sound' => $sound,
    'dj_regie' => $dj_regie,
    'message' => $quote === null ? $message : $message . "\n\nAutres besoins : " . $extraNeeds . "\n\n" . okyes_quote_text($quote)
);
if ($quote !== null) {
    $requestId = $_POST['request_id'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_-]{8,80}$/', $requestId)) $requestId = bin2hex(random_bytes(16));
    $sheetPayload['quote_version'] = in_array($_POST['quote_version'], array('gammes-v3','gammes-v4'), true) ? $_POST['quote_version'] : 'gammes-v2';
    foreach (array('sound', 'lighting', 'led', 'stage', 'totem', 'dj', 'streaming', 'mapping') as $service) {
        $sheetPayload[$service . '_choice'] = $_POST[$service . '_choice'];
    }
    $sheetPayload['totem_quantite'] = $_POST['totem_choice'] === 'yes' ? ($_POST['totem_quantite'] ?? '') : '';
    $sheetPayload['mapping_hours'] = $_POST['mapping_choice'] === 'yes' ? ($_POST['mapping_hours'] ?? '') : '';
    $sheetPayload['extra_needs'] = $extraNeeds;
    $sheetPayload['request_id'] = $requestId;
}

// Persist first: mail and spreadsheet delivery can fail independently.
$savedLocally = save_devis_locally($body);
$sheetDelivered = $isContact ? false : send_to_google_sheet($GOOGLE_SHEET_WEBHOOK, $sheetPayload);
if (!$isContact && !$sheetDelivered) {
    error_log('OkYes: Google Sheets non confirmé; vérifier le journal privé des demandes.');
}

if ($SMTP_PASS === "VOTRE_MOT_DE_PASSE_APPLICATION" || trim($SMTP_PASS) === "") {
    if ($savedLocally || $sheetDelivered) {
        http_response_code(200);
        echo $isContact ? "Votre message a bien été enregistré." : "Votre demande a été enregistrée. L’envoi automatique par e-mail est indisponible ; notre équipe assurera le suivi.";
    } else {
        http_response_code(500);
        echo "SMTP non configure et sauvegarde locale impossible.";
    }
    exit;
}

$adminDelivered = false;
try {
    smtp_send_mail(
        $SMTP_HOST,
        $SMTP_PORT,
        $SMTP_USER,
        $SMTP_PASS,
        $SMTP_FROM_EMAIL,
        $SMTP_FROM_NAME,
        $recipient,
        $subject,
        $body,
        $email,
        $isContact ? null : okyes_client_email_html($sheetPayload, $quote, $reference, $SMTP_FROM_EMAIL, true)
    );
    $adminDelivered = true;
} catch (Exception $e) {
    $smtpCode = preg_match('/SMTP erreur \((\d{3})\)/', $e->getMessage(), $smtpMatch) ? $smtpMatch[1] : 'connexion/TLS';
    error_log('OkYes: notification interne par e-mail non envoyée ; SMTP ' . $smtpCode);
}

// Send independently: an internal notification failure must not prevent the client copy.
$clientDelivered = false;
if (!$isContact) {
    $clientMessage = okyes_client_email($sheetPayload, $quote, $reference, $SMTP_FROM_EMAIL);
    try {
        smtp_send_mail($SMTP_HOST, $SMTP_PORT, $SMTP_USER, $SMTP_PASS,
            $SMTP_FROM_EMAIL, 'OkYes', $email, $clientMessage['subject'],
            $clientMessage['body'], $SMTP_FROM_EMAIL, $clientMessage['html']);
        $clientDelivered = true;
    } catch (Exception $e) {
        $smtpCode = preg_match('/SMTP erreur \((\d{3})\)/', $e->getMessage(), $smtpMatch) ? $smtpMatch[1] : 'connexion/TLS';
        error_log('OkYes: e-mail client non envoyé ; SMTP ' . $smtpCode . ' ; référence ' . $reference);
    }
}
if ($savedLocally || $sheetDelivered || $adminDelivered || $clientDelivered) {
    http_response_code(200);
    echo $isContact ? 'Votre message a bien été enregistré.' : ($clientDelivered
        ? 'Votre demande a été enregistrée. Un e-mail récapitulatif a été envoyé à votre adresse. Vérifiez également vos courriers indésirables.'
        : 'Votre demande a été enregistrée, mais l’e-mail récapitulatif n’a pas pu être envoyé. Notre équipe assurera le suivi.');
} else {
    http_response_code(500);
    error_log('OkYes: échec SMTP, Sheets et sauvegarde.');
    echo 'Envoi impossible. Veuillez nous contacter par téléphone.';
}
?>
