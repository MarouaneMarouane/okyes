<?php
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Récupération des champs
    $name     = strip_tags(trim($_POST["name"] ?? ""));
    $phone    = strip_tags(trim($_POST["phone"] ?? ""));
    $email    = filter_var(
                  trim($_POST["email"] ?? ""), 
                  FILTER_SANITIZE_EMAIL);
    $company  = strip_tags(trim($_POST["company"] ?? ""));

    // Événement
    $event_type = strip_tags(trim($_POST["event_type"] ?? ""));
    $location   = strip_tags(trim($_POST["location"] ?? ""));
    $event_date = strip_tags(trim($_POST["event_date"] ?? ""));

    // Lieu
    $venue_type = strip_tags(trim($_POST["venue_type"] ?? ""));
    $largeur    = strip_tags(trim($_POST["largeur"] ?? ""));
    $longueur   = strip_tags(trim($_POST["longueur"] ?? ""));
    $hauteur    = strip_tags(trim($_POST["hauteur"] ?? ""));
    $guests     = strip_tags(trim($_POST["guests"] ?? ""));

    // Technique
    $led        = isset($_POST["led"]) 
                  ? implode(", ", $_POST["led"]) 
                  : "Non";
    $led_larg   = strip_tags(trim($_POST["led_largeur"] ?? ""));
    $led_haut   = strip_tags(trim($_POST["led_hauteur"] ?? ""));
    $led_qte    = strip_tags(trim($_POST["led_quantite"] ?? ""));
    $mapping    = isset($_POST["mapping"]) 
                  ? implode(", ", $_POST["mapping"]) 
                  : "Non";
    $mapping_hours = strip_tags(trim($_POST["mapping_hours"] ?? ""));
    $lighting   = isset($_POST["lighting"]) 
                  ? implode(", ", $_POST["lighting"]) 
                  : "Non";
    $stage_type = isset($_POST["stage_type"]) 
                  ? implode(", ", $_POST["stage_type"]) 
                  : "Non";
    $stage_larg = strip_tags(trim($_POST["stage_largeur"] ?? ""));
    $stage_prof = strip_tags(trim($_POST["stage_profondeur"] ?? ""));
    $stage_haut = strip_tags(trim($_POST["stage_hauteur"] ?? ""));
    $sound      = isset($_POST["sound"]) 
                  ? implode(", ", $_POST["sound"]) 
                  : "Non";
    $dj_regie   = isset($_POST["dj_regie"]) 
                  ? implode(", ", $_POST["dj_regie"]) 
                  : "Non";
    $budget     = strip_tags(trim($_POST["budget"] ?? ""));
    $message    = strip_tags(trim($_POST["message"] ?? ""));

    // Validation
    if (empty($name) || empty($phone) || 
        !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo "Veuillez remplir tous les champs obligatoires.";
        exit;
    }

    // Destinataire
    $recipient = "comfreshcom@gmail.com";
    $subject   = "🎪 Nouvelle Demande de Devis — OkYes | " 
                 . $name;

    // Corps du mail
    $body = "
╔══════════════════════════════════════╗
         NOUVELLE DEMANDE DE DEVIS
              OkYes — Casablanca
╚══════════════════════════════════════╝

👤 COORDONNÉES CLIENT
━━━━━━━━━━━━━━━━━━━━━
Nom         : $name
Téléphone   : $phone
Email       : $email
Société     : $company

🎪 ÉVÉNEMENT
━━━━━━━━━━━━━━━━━━━━━
Type        : $event_type
Lieu        : $location
Date        : $event_date

🏛️ LIEU & DIMENSIONS
━━━━━━━━━━━━━━━━━━━━━
Type lieu   : $venue_type
Largeur     : {$largeur}m
Longueur    : {$longueur}m
Hauteur     : {$hauteur}m
Invités     : $guests

⚙️ BESOINS TECHNIQUES
━━━━━━━━━━━━━━━━━━━━━
📺 Écran LED    : $led
   Taille       : {$led_larg}m × {$led_haut}m
   Quantité     : $led_qte

🎥 Mapping      : $mapping
   Heures       : $mapping_hours

💡 Éclairage    : $lighting

🎭 Scène        : $stage_type
   Dimensions   : {$stage_larg}m × {$stage_prof}m × {$stage_haut}m

🔊 Sonorisation : $sound
🎧 DJ / Régie   : $dj_regie

💰 BUDGET
━━━━━━━━━━━━━━━━━━━━━
Budget estimé : $budget

📝 DESCRIPTION
━━━━━━━━━━━━━━━━━━━━━
$message

━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━
Email envoyé depuis : www.OkYes.ma
    ";

    $headers  = "From: OkYes Site Web <no-reply@OkYes.ma>\r\n";
    $headers .= "Reply-To: $email\r\n";
    $headers .= "X-Mailer: PHP/" . phpversion();

    if (mail($recipient, $subject, $body, $headers)) {
        http_response_code(200);
        echo "OK";
    } else {
        http_response_code(500);
        echo "Erreur envoi email.";
    }

} else {
    http_response_code(403);
    echo "Accès refusé.";
}
?>
