<?php
// ============================================================================
// RegistrArc - lib/registrarc_mail.inc.php
// Envoi par e-mail des factures et des feuilles de marque, avec la boîte mail de
// l'organisateur : SMTP par curl, déjà dans le PHP d'I@nseo (rien à installer,
// aucun service à payer).
// - Compte d'envoi : data/mail_account.json, propre à ce poste et commun à tous
//   les concours ; jamais dans l'export ni dans la sauvegarde du concours ; le
//   mot de passe n'est jamais renvoyé à la page.
// - Demandes et journal des envois du concours : data/mails_<TourId>.json (dans
//   la sauvegarde). Un reçu demandé au Kiosk compte comme une demande de facture.
// - Adresse de l'archer : celle saisie dans Registr'Arc, sinon celle d'I@nseo
//   (ExtraData, lue seulement : I@nseo n'est jamais modifié).
// - Feuille de marque prête quand toutes les flèches du départ de l'archer sont
//   saisies (QuHits face aux volées × flèches de DistanceInformation).
// Les PDF joints sont faits par lib/registrarc_pdf.inc.php, chargé à l'envoi.
// ============================================================================

define('REGISTRARC_MAIL_LOG_MAX', 500);

function registrarc_mail_account_path() {
    return registrarc_data_dir() . '/mail_account.json';
}

function registrarc_mail_requests_path($TourId) {
    return registrarc_data_dir() . '/mails_' . intval($TourId) . '.json';
}

// Fonction en preview : badge à côté de chaque entrée (paramètres, menu de la
// liste, fenêtre d'envoi, vue Envois du tableau de bord)
function registrarc_mail_preview_badge() {
    return '<span class="mail-preview" title="Fonction nouvelle, encore en test : signalez tout problème depuis ? Aide">Preview</span>';
}

// ---------------------------------------------------------------------------
// Messageries proposées : serveur, port et sécurité imposés (fixed) ou à saisir
// ---------------------------------------------------------------------------
function registrarc_mail_providers() {
    $box = function ($label, $host) {
        return [
            'label' => $label,
            'host' => $host,
            'port' => 465,
            'security' => 'ssl',
            'fixed' => true,
            'password' => 'Mot de passe de la messagerie',
            'help' => $label . ' : le mot de passe de votre messagerie ' . $label . '.',
        ];
    };

    return [
        'gmail' => [
            'label' => 'Gmail',
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'security' => 'starttls',
            'fixed' => true,
            'password' => "Mot de passe d'application",
            'help' => "Gmail : un mot de passe d'application (16 lettres), créé dans votre compte Google après la validation en 2 étapes ; votre mot de passe habituel est refusé. Jusqu'à 500 e-mails par jour.",
            // Lien vers « Obtenir un mot de passe d'application » dans l'aide
            'guide' => true,
        ],
        'orange' => array_merge($box('Orange', 'smtp.orange.fr'), [
            'help' => "Orange : le mot de passe de votre messagerie Orange, ou le mot de passe d'application si vous en avez créé un dans votre compte Orange.",
            'guide' => true,
        ]),
        'free' => $box('Free', 'smtp.free.fr'),
        'sfr' => $box('SFR', 'smtp.sfr.fr'),
        'laposte' => $box('La Poste', 'smtp.laposte.net'),
        'club' => [
            'label' => 'Messagerie du club (OVH, Gandi, o2switch…)',
            'host' => '',
            'port' => 465,
            'security' => 'ssl',
            'fixed' => false,
            'password' => 'Mot de passe de la boîte',
            'help' => "Messagerie du club : serveur d'envoi, port et sécurité donnés par votre hébergeur (OVH : ssl0.ovh.net, port 465, SSL/TLS).",
        ],
        'outlook' => [
            'label' => 'Outlook / Hotmail',
            'host' => 'smtp-mail.outlook.com',
            'port' => 587,
            'security' => 'starttls',
            'fixed' => true,
            'password' => 'Mot de passe',
            'help' => 'Outlook / Hotmail : incompatible pour le moment.',
            'unsupported' => true,
        ],
        'autre' => [
            'label' => 'Autre',
            'host' => '',
            'port' => 587,
            'security' => 'starttls',
            'fixed' => false,
            'password' => 'Mot de passe',
            'help' => "Autre messagerie : serveur d'envoi (SMTP), port et sécurité indiqués par votre fournisseur.",
        ],
    ];
}

function registrarc_mail_default_subject() {
    return '{concours} : {pieces}';
}

function registrarc_mail_default_body() {
    return "Bonjour {archer},\n\nVeuillez trouver ci-joint {pieces} du concours {concours}.\n\nSportivement,\n{structure}";
}

// Texte sur une ligne : caractères de contrôle (retours à la ligne compris) remplacés par une espace
function registrarc_mail_line($value, $max) {
    $value = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$value);

    return mb_substr(trim($value === null ? '' : $value), 0, $max);
}

function registrarc_mail_valid_address($address) {
    $address = (string)$address;

    return $address !== ''
        && strlen($address) <= 254
        && !preg_match('/[\s<>,;"]/', $address)
        && filter_var($address, FILTER_VALIDATE_EMAIL) !== false;
}

// ---------------------------------------------------------------------------
// Compte d'envoi
// ---------------------------------------------------------------------------
function registrarc_mail_normalize_account($account) {
    $account = is_array($account) ? $account : [];
    $providers = registrarc_mail_providers();
    $provider = isset($account['provider']) && isset($providers[(string)$account['provider']]) ? (string)$account['provider'] : 'gmail';
    $preset = $providers[$provider];

    $out = [
        'provider' => $provider,
        'host' => $preset['host'],
        'port' => $preset['port'],
        'security' => $preset['security'],
    ];

    // Messagerie du club ou autre : serveur, port et sécurité saisis
    if (!$preset['fixed']) {
        $host = strtolower(preg_replace('/[^A-Za-z0-9.\-]/', '', isset($account['host']) ? (string)$account['host'] : ''));
        $port = isset($account['port']) ? intval($account['port']) : 0;
        $security = isset($account['security']) ? (string)$account['security'] : '';

        $out['host'] = substr($host, 0, 120);
        $out['port'] = $port >= 1 && $port <= 65535 ? $port : $preset['port'];
        $out['security'] = in_array($security, ['ssl', 'starttls'], true) ? $security : $preset['security'];
    }

    $out['from'] = registrarc_mail_line(isset($account['from']) ? $account['from'] : '', 120);

    $password = str_replace(["\r", "\n"], '', isset($account['password']) ? (string)$account['password'] : '');

    // Mot de passe d'application collé tel que Google l'affiche (« abcd efgh ijkl mnop »)
    if ($provider === 'gmail') {
        $password = str_replace(' ', '', $password);
    }

    $out['password'] = substr($password, 0, 200);
    $out['from_name'] = registrarc_mail_line(isset($account['from_name']) ? $account['from_name'] : '', 120);
    $out['bcc'] = !empty($account['bcc']);

    $subject = registrarc_mail_line(isset($account['subject']) ? $account['subject'] : '', 200);
    $out['subject'] = $subject !== '' ? $subject : registrarc_mail_default_subject();

    $body = str_replace(["\r\n", "\r"], "\n", isset($account['body']) ? (string)$account['body'] : '');
    $body = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $body);
    $body = trim($body === null ? '' : $body);
    $out['body'] = $body !== '' ? mb_substr($body, 0, 4000) : registrarc_mail_default_body();

    return $out;
}

// Compte enregistré sur ce poste ; 'saved' : déjà enregistré une fois
function registrarc_load_mail_account() {
    $data = registrarc_load_json_file(registrarc_mail_account_path());
    $saved = isset($data['account']) && is_array($data['account']);
    $account = registrarc_mail_normalize_account($saved ? $data['account'] : []);
    $account['saved'] = $saved;

    return $account;
}

// $posted : champs du formulaire des paramètres ; mot de passe vide = garder celui enregistré
function registrarc_save_mail_account(array $posted) {
    $ok = registrarc_update_json_file(registrarc_mail_account_path(), function (array &$data) use ($posted) {
        $current = isset($data['account']) && is_array($data['account']) ? $data['account'] : [];

        if (!isset($posted['password']) || (string)$posted['password'] === '') {
            $posted['password'] = isset($current['password']) ? $current['password'] : '';
        }

        $data = [
            'account' => registrarc_mail_normalize_account($posted),
            'saved_at' => date('Y-m-d H:i:s'),
        ];
    });
    registrarc_mail_account_drop_backup();

    return $ok;
}

// « Oublier le mot de passe » (Paramètres, partie 3) : le mot de passe enregistré sur ce
// poste est effacé, le reste du réglage est gardé ; plus aucun envoi n'est possible.
function registrarc_forget_mail_password() {
    $ok = registrarc_update_json_file(registrarc_mail_account_path(), function (array &$data) {
        if (!isset($data['account']['password']) || $data['account']['password'] === '') {
            return false;
        }

        $data['account']['password'] = '';
        $data['saved_at'] = date('Y-m-d H:i:s');
    });
    registrarc_mail_account_drop_backup();

    return $ok;
}

// Le stockage garde une copie .bak avant chaque écriture : jamais pour ce réglage, elle
// garderait l'ancien mot de passe (après un changement ou « Oublier le mot de passe »).
function registrarc_mail_account_drop_backup() {
    $backup = registrarc_mail_account_path() . '.bak';

    if (is_file($backup)) {
        @unlink($backup);
    }
}

// Champs du formulaire des paramètres (partie 3, carte « Envoi par e-mail »)
function registrarc_mail_posted_account(array $post) {
    $out = ['bcc' => !empty($post['mail_bcc'])];

    foreach (['provider', 'host', 'port', 'security', 'from', 'password', 'from_name', 'subject', 'body'] as $field) {
        $out[$field] = isset($post['mail_' . $field]) && is_scalar($post['mail_' . $field]) ? (string)$post['mail_' . $field] : '';
    }

    return $out;
}

// E-mail de test vers l'adresse d'envoi ; ['ok', 'error']
function registrarc_mail_send_test($TourId) {
    $account = registrarc_load_mail_account();
    $structure = registrarc_load_structure($TourId);
    $fromName = $account['from_name'] !== '' ? $account['from_name'] : $structure['name'];

    return registrarc_mail_send(
        $account,
        $account['from'],
        "Registr'Arc : e-mail de test",
        "Bonjour,

Si vous lisez ce message, l'envoi par e-mail de Registr'Arc fonctionne avec l'adresse " . $account['from'] . ".
Les factures et les feuilles de marque partiront de cette adresse.

" . $fromName,
        [],
        $fromName
    );
}

// '' si l'envoi peut partir, sinon la raison (à afficher)
function registrarc_mail_account_problem(array $account) {
    $providers = registrarc_mail_providers();

    if (!empty($providers[$account['provider']]['unsupported'])) {
        return 'Outlook / Hotmail : incompatible pour le moment.';
    }

    if ($account['host'] === '' || $account['from'] === '' || $account['password'] === '') {
        return "Envoi par e-mail non réglé : serveur d'envoi, adresse d'envoi et mot de passe (Paramètres, partie 3).";
    }

    if (!registrarc_mail_valid_address($account['from'])) {
        return "Adresse d'envoi invalide (Paramètres, partie 3).";
    }

    return '';
}

// ---------------------------------------------------------------------------
// Message
// ---------------------------------------------------------------------------
function registrarc_mail_parts(array $parts) {
    return array_values(array_intersect(['fac', 'fdm'], array_map('strval', $parts)));
}

// « votre facture », « votre feuille de marque » ou les deux ; $scorecards : nombre de
// feuilles jointes (plusieurs départs : « vos feuilles de marque »)
function registrarc_mail_pieces_label(array $parts, $scorecards = 1) {
    $labels = [];

    if (in_array('fac', $parts, true)) {
        $labels[] = 'votre facture';
    }

    if (in_array('fdm', $parts, true)) {
        $labels[] = $scorecards > 1 ? 'vos feuilles de marque' : 'votre feuille de marque';
    }

    return implode(' et ', $labels);
}

// {archer}, {concours}, {pieces}, {structure}
function registrarc_mail_fill($template, array $vars) {
    $map = [];

    foreach (['archer', 'concours', 'pieces', 'structure'] as $key) {
        $map['{' . $key . '}'] = isset($vars[$key]) ? (string)$vars[$key] : '';
    }

    return strtr((string)$template, $map);
}

// En-tête : tel quel en ASCII, sinon encodé (RFC 2047) ; $indent : longueur du nom de l'en-tête
function registrarc_mail_encode_header($text, $indent = 0) {
    $text = (string)$text;

    if (!preg_match('/[^\x20-\x7E]/', $text)) {
        return $text;
    }

    return mb_encode_mimeheader($text, 'UTF-8', 'B', "\r\n", $indent);
}

function registrarc_mail_address_header($name, $address) {
    $name = registrarc_mail_line($name, 120);

    if ($name === '') {
        return $address;
    }

    if (!preg_match('/[^\x20-\x7E]/', $name)) {
        return '"' . addcslashes($name, '"\\') . '" <' . $address . '>';
    }

    return mb_encode_mimeheader($name, 'UTF-8', 'B', "\r\n", 6) . ' <' . $address . '>';
}

// Nom de pièce jointe en ASCII sans guillemets (les accents passent mal d'une messagerie à l'autre)
function registrarc_mail_file_name($name) {
    $name = preg_replace('/[^A-Za-z0-9._\-]+/', '-', (string)$name);

    return trim($name, '-.') !== '' ? trim($name, '-') : 'document.pdf';
}

// Message complet (RFC 5322, MIME), lignes terminées par CRLF.
// $m : from, from_name, to, subject, body, attachments [[name, content, type]] ;
// date, id, boundary (facultatifs : pour les tests)
function registrarc_mail_build_message(array $m) {
    $eol = "\r\n";
    $at = strrchr($m['from'], '@');
    $domain = $at !== false && strlen($at) > 1 ? substr($at, 1) : 'localhost';

    $headers = [
        'Date: ' . date('r', isset($m['date']) ? $m['date'] : time()),
        'From: ' . registrarc_mail_address_header(isset($m['from_name']) ? $m['from_name'] : '', $m['from']),
        'To: ' . $m['to'],
        'Subject: ' . registrarc_mail_encode_header($m['subject'], 9),
        'Message-ID: <' . (isset($m['id']) ? $m['id'] : bin2hex(random_bytes(12))) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'X-Mailer: RegistrArc',
    ];

    $body = str_replace("\n", $eol, str_replace(["\r\n", "\r"], "\n", (string)$m['body']));
    $text = rtrim(chunk_split(base64_encode($body), 76, $eol));
    $attachments = isset($m['attachments']) ? $m['attachments'] : [];

    if (empty($attachments)) {
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';

        return implode($eol, $headers) . $eol . $eol . $text . $eol;
    }

    $boundary = isset($m['boundary']) ? $m['boundary'] : 'RegistrArc-' . bin2hex(random_bytes(12));
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $out = implode($eol, $headers) . $eol . $eol
        . 'This is a multi-part message in MIME format.' . $eol
        . '--' . $boundary . $eol
        . 'Content-Type: text/plain; charset=UTF-8' . $eol
        . 'Content-Transfer-Encoding: base64' . $eol . $eol
        . $text . $eol;

    foreach ($attachments as $attachment) {
        $name = registrarc_mail_file_name($attachment['name']);

        $out .= '--' . $boundary . $eol
            . 'Content-Type: ' . (isset($attachment['type']) ? $attachment['type'] : 'application/pdf') . '; name="' . $name . '"' . $eol
            . 'Content-Transfer-Encoding: base64' . $eol
            . 'Content-Disposition: attachment; filename="' . $name . '"' . $eol . $eol
            . rtrim(chunk_split(base64_encode($attachment['content']), 76, $eol)) . $eol;
    }

    return $out . '--' . $boundary . '--' . $eol;
}

// ---------------------------------------------------------------------------
// Envoi (SMTP par curl). $GLOBALS['registrarc_mail_transport'] remplace curl
// dans les tests : function (array $account, array $recipients, $message).
// ---------------------------------------------------------------------------
function registrarc_mail_curl_error($errno, $message, array $account) {
    $server = $account['host'] . ':' . $account['port'];

    switch (intval($errno)) {
        case 6:     // nom du serveur introuvable
        case 7:     // connexion impossible
        case 28:    // délai dépassé
            return "pas de connexion à internet, ou serveur d'envoi injoignable (" . $server . ')';
        case 67:    // identification refusée
            return "identifiant ou mot de passe refusé par le serveur d'envoi"
                . ($account['provider'] === 'gmail' ? " (Gmail : mot de passe d'application attendu)" : '');
        case 64:    // STARTTLS refusé
            return 'le serveur refuse STARTTLS : essayez SSL/TLS, port 465';
        case 35:
        case 60:
        case 77:
            return 'connexion chiffrée impossible : vérifiez le port et la sécurité (SSL/TLS ou STARTTLS) — ' . $message;
        default:
            return "envoi refusé par le serveur d'envoi : " . $message;
    }
}

function registrarc_mail_transport(array $account, array $recipients, $message) {
    if (isset($GLOBALS['registrarc_mail_transport']) && is_callable($GLOBALS['registrarc_mail_transport'])) {
        return call_user_func($GLOBALS['registrarc_mail_transport'], $account, $recipients, $message);
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => "l'extension curl de PHP n'est pas activée sur ce poste"];
    }

    $scheme = $account['security'] === 'ssl' ? 'smtps' : 'smtp';
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $message);
    rewind($stream);

    $ch = curl_init($scheme . '://' . $account['host'] . ':' . intval($account['port']));
    $options = [
        CURLOPT_USERNAME => $account['from'],
        CURLOPT_PASSWORD => $account['password'],
        CURLOPT_MAIL_FROM => '<' . $account['from'] . '>',
        CURLOPT_MAIL_RCPT => array_map(function ($a) { return '<' . $a . '>'; }, $recipients),
        CURLOPT_UPLOAD => true,
        CURLOPT_INFILE => $stream,
        CURLOPT_INFILESIZE => strlen($message),
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 90,
        CURLOPT_RETURNTRANSFER => true,
    ];

    if ($account['security'] === 'starttls') {
        $options[CURLOPT_USE_SSL] = CURLUSESSL_ALL;
    }

    // Sans fichier de certificats dans php.ini : ceux de Windows
    if ((string)ini_get('curl.cainfo') === '' && defined('CURLOPT_SSL_OPTIONS')) {
        $options[CURLOPT_SSL_OPTIONS] = defined('CURLSSLOPT_NATIVE_CA') ? CURLSSLOPT_NATIVE_CA : 16;
    }

    curl_setopt_array($ch, $options);
    $ok = curl_exec($ch) !== false;
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    curl_close($ch);
    fclose($stream);

    return $ok && $errno === 0
        ? ['ok' => true, 'error' => '']
        : ['ok' => false, 'error' => registrarc_mail_curl_error($errno, $error, $account)];
}

// Erreur qui arrêterait aussi les envois suivants (connexion, identification, réglage)
function registrarc_mail_error_stops($error) {
    foreach (['pas de connexion', 'identifiant ou mot de passe', 'connexion chiffrée', 'le serveur refuse STARTTLS', "l'extension curl", 'Envoi par e-mail non réglé', 'Outlook'] as $start) {
        if (strpos((string)$error, $start) === 0) {
            return true;
        }
    }

    return false;
}

// Envoie un e-mail ; copie cachée à l'adresse d'envoi si demandé (les archives du club)
function registrarc_mail_send(array $account, $to, $subject, $body, array $attachments = [], $fromName = null) {
    $problem = registrarc_mail_account_problem($account);

    if ($problem !== '') {
        return ['ok' => false, 'error' => $problem];
    }

    if (!registrarc_mail_valid_address($to)) {
        return ['ok' => false, 'error' => 'adresse du destinataire invalide'];
    }

    $message = registrarc_mail_build_message([
        'from' => $account['from'],
        'from_name' => $fromName !== null ? $fromName : $account['from_name'],
        'to' => $to,
        'subject' => $subject,
        'body' => $body,
        'attachments' => $attachments,
    ]);

    $recipients = [$to];

    if ($account['bcc'] && strcasecmp($to, $account['from']) !== 0) {
        $recipients[] = $account['from'];
    }

    return registrarc_mail_transport($account, $recipients, $message);
}

// ---------------------------------------------------------------------------
// Demandes et journal des envois du concours
// requests[EnId] : email (saisi), fac / fdm : state (requested, sent, failed),
//                  at, by, to, error, invoice
// log : at, id, archer, parts, to, by, ok, error, invoice (du plus ancien au plus récent)
// ---------------------------------------------------------------------------
function registrarc_load_mail_store($TourId) {
    $data = registrarc_load_json_file(registrarc_mail_requests_path($TourId));

    return [
        'requests' => isset($data['requests']) && is_array($data['requests']) ? $data['requests'] : [],
        'log' => isset($data['log']) && is_array($data['log']) ? $data['log'] : [],
    ];
}

function registrarc_update_mail_store($TourId, callable $mutator) {
    return registrarc_update_json_file(registrarc_mail_requests_path($TourId), function (array &$data) use ($mutator) {
        foreach (['requests', 'log'] as $key) {
            if (!isset($data[$key]) || !is_array($data[$key])) {
                $data[$key] = [];
            }
        }

        return $mutator($data);
    });
}

// Demande (ou nouvelle demande) de facture et / ou de feuille de marque ;
// $email : adresse à garder pour l'archer ('' : rien ne change)
function registrarc_mail_request($TourId, $id, array $parts, $email = '') {
    $key = (string)intval($id);
    $parts = registrarc_mail_parts($parts);
    $now = date('Y-m-d H:i:s');
    $by = registrarc_operator_name();

    return registrarc_update_mail_store($TourId, function (array &$data) use ($key, $parts, $email, $now, $by) {
        $request = isset($data['requests'][$key]) && is_array($data['requests'][$key]) ? $data['requests'][$key] : [];

        foreach ($parts as $part) {
            $request[$part] = ['state' => 'requested', 'at' => $now, 'by' => $by];
        }

        if ($email !== '') {
            $request['email'] = $email;
        }

        $data['requests'][$key] = $request;
    });
}

// Adresse saisie pour un archer (gardée dans Registr'Arc ; I@nseo n'est pas modifié)
function registrarc_mail_set_address($TourId, $id, $email) {
    $key = (string)intval($id);

    return registrarc_update_mail_store($TourId, function (array &$data) use ($key, $email) {
        $request = isset($data['requests'][$key]) && is_array($data['requests'][$key]) ? $data['requests'][$key] : [];
        $request['email'] = $email;
        $data['requests'][$key] = $request;
    });
}

// Résultat d'un envoi : état des pièces et ligne du journal
function registrarc_mail_record($TourId, $id, array $parts, $to, $ok, $error, $archer, $invoice = '') {
    return registrarc_mail_record_group($TourId, [intval($id) => $parts], $to, $ok, $error, $archer, $invoice);
}

// $plan : [engagement => pièces] d'un même e-mail ; chaque engagement note ses pièces
// envoyées (ou l'échec), une seule ligne au journal
// $failedRequests false : un échec va au journal seulement (sélection de la liste,
// envoyée à une seule adresse : rien à renvoyer depuis la vue Envois)
function registrarc_mail_record_group($TourId, array $plan, $to, $ok, $error, $archer, $invoice = '', $failedRequests = true) {
    $now = date('Y-m-d H:i:s');
    $by = registrarc_operator_name();
    $clean = [];
    $allParts = [];

    foreach ($plan as $id => $parts) {
        $clean[(string)intval($id)] = registrarc_mail_parts((array)$parts);
        $allParts = array_merge($allParts, $clean[(string)intval($id)]);
    }

    $allParts = registrarc_mail_parts(array_unique($allParts));

    return registrarc_update_mail_store($TourId, function (array &$data) use ($clean, $allParts, $to, $ok, $error, $archer, $invoice, $now, $by, $failedRequests) {
        foreach (($ok || $failedRequests ? $clean : []) as $key => $parts) {
            $request = isset($data['requests'][$key]) && is_array($data['requests'][$key]) ? $data['requests'][$key] : [];

            foreach ($parts as $part) {
                $request[$part] = $ok
                    ? ['state' => 'sent', 'at' => $now, 'by' => $by, 'to' => $to]
                    : ['state' => 'failed', 'at' => $now, 'by' => $by, 'to' => $to, 'error' => (string)$error];

                if ($part === 'fac' && $invoice !== '') {
                    $request[$part]['invoice'] = (string)$invoice;
                }
            }

            $data['requests'][$key] = $request;
        }

        $ids = array_map('intval', array_keys($clean));
        $data['log'][] = [
            'at' => $now,
            'id' => $ids ? $ids[0] : 0,
            'ids' => $ids,
            'archer' => (string)$archer,
            'parts' => $allParts,
            'to' => (string)$to,
            'by' => $by,
            'ok' => (bool)$ok,
            'error' => $ok ? '' : (string)$error,
            'invoice' => (string)$invoice,
        ];

        if (count($data['log']) > REGISTRARC_MAIL_LOG_MAX) {
            $data['log'] = array_slice($data['log'], -REGISTRARC_MAIL_LOG_MAX);
        }
    });
}

// ---------------------------------------------------------------------------
// Lecture d'I@nseo (seulement)
// ---------------------------------------------------------------------------
// Adresses e-mail des archers saisies dans I@nseo (ExtraData, type E), par EnId
function registrarc_ianseo_emails($TourId) {
    $TourId = intval($TourId);
    $out = [];
    $rs = safe_r_sql("SELECT EdId, EdEmail FROM ExtraData INNER JOIN Entries ON EnId = EdId AND EnTournament = $TourId WHERE EdType = 'E'");

    while ($rs && ($row = safe_fetch($rs))) {
        $email = trim((string)$row->EdEmail);

        if (registrarc_mail_valid_address($email)) {
            $out[intval($row->EdId)] = $email;
        }
    }

    return $out;
}

// Flèches d'un départ complet, par départ : volées × flèches des distances de qualification
function registrarc_session_arrows($TourId) {
    $TourId = intval($TourId);
    $out = [];
    $rs = safe_r_sql("SELECT DiSession, SUM(DiEnds * DiArrows) AS Arrows FROM DistanceInformation WHERE DiTournament = $TourId AND DiType = 'Q' AND DiEnds > 0 AND DiArrows > 0 GROUP BY DiSession");

    while ($rs && ($row = safe_fetch($rs))) {
        $out[(string)intval($row->DiSession)] = intval($row->Arrows);
    }

    return $out;
}

// L'archer a tiré toutes les flèches de son départ : sa feuille de marque est complète
function registrarc_fdm_done(array $engagement, array $sessionArrows) {
    $session = (string)$engagement['session'];

    return $session !== ''
        && !empty($sessionArrows[$session])
        && intval($engagement['hits']) >= $sessionArrows[$session];
}

// ---------------------------------------------------------------------------
// Suivi (Tableau de bord, vue Envois)
// ---------------------------------------------------------------------------
// État d'une pièce : none, wait (feuille pas finie), noaddr, ready, failed, sent
function registrarc_mail_part_state($record, $part, $email, $fdmDone) {
    if (!is_array($record) || empty($record['state'])) {
        return 'none';
    }

    if ($record['state'] === 'sent') {
        return 'sent';
    }

    if ($part === 'fdm' && !$fdmDone) {
        return 'wait';
    }

    if ($email === '') {
        return 'noaddr';
    }

    return $record['state'] === 'failed' ? 'failed' : 'ready';
}

// Adresse de l'archer : saisie dans Registr'Arc, sinon celle d'I@nseo ; source : typed, ianseo, ''
function registrarc_mail_address_for($id, array $request, array $ianseoEmails) {
    if (isset($request['email']) && registrarc_mail_valid_address($request['email'])) {
        return ['email' => $request['email'], 'source' => 'typed'];
    }

    if (isset($ianseoEmails[intval($id)])) {
        return ['email' => $ianseoEmails[intval($id)], 'source' => 'ianseo'];
    }

    return ['email' => '', 'source' => ''];
}

// Archers qui ont une demande (ou un envoi), états des pièces, compteurs et journal
function registrarc_mail_overview($TourId) {
    $engagements = registrarc_load_engagements($TourId);
    $store = registrarc_load_mail_store($TourId);
    $payments = registrarc_load_payments($TourId);
    $ianseoEmails = registrarc_ianseo_emails($TourId);
    $sessionArrows = registrarc_session_arrows($TourId);

    $rows = [];
    $counts = ['ready' => 0, 'noaddr' => 0, 'wait' => 0, 'sent' => 0, 'failed' => 0];

    foreach ($engagements as $id => $e) {
        if (!empty($e['removed'])) {
            continue;
        }

        $key = (string)$id;
        $request = isset($store['requests'][$key]) && is_array($store['requests'][$key]) ? $store['requests'][$key] : [];
        $records = [
            'fac' => isset($request['fac']) && is_array($request['fac']) ? $request['fac'] : null,
            'fdm' => isset($request['fdm']) && is_array($request['fdm']) ? $request['fdm'] : null,
        ];

        // Reçu demandé au Kiosk : demande de facture (l'envoi l'efface, comme l'émission)
        $kiosk = !empty($payments[$key]['receipt_required']);

        if ($kiosk && (!$records['fac'] || $records['fac']['state'] === 'sent')) {
            $records['fac'] = ['state' => 'requested', 'kiosk' => true];
        }

        if (!$records['fac'] && !$records['fdm']) {
            continue;
        }

        $address = registrarc_mail_address_for($id, $request, $ianseoEmails);

        // Envoi (réussi ou raté) vers une adresse non gardée : la plus récente sert encore
        $lastAt = '';

        foreach ($records as $record) {
            if ($address['source'] !== 'typed' && $address['source'] !== 'ianseo' && is_array($record) && isset($record['to'], $record['at'])
                && registrarc_mail_valid_address($record['to']) && strcmp((string)$record['at'], $lastAt) >= 0) {
                $address = ['email' => $record['to'], 'source' => 'last'];
                $lastAt = (string)$record['at'];
            }
        }

        $done = registrarc_fdm_done($e, $sessionArrows);
        $states = [];
        $sendable = [];

        foreach ($records as $part => $record) {
            $states[$part] = registrarc_mail_part_state($record, $part, $address['email'], $done);

            if (isset($counts[$states[$part]])) {
                $counts[$states[$part]]++;
            }

            if (in_array($states[$part], ['ready', 'failed'], true)) {
                $sendable[] = $part;
            }
        }

        $rows[] = [
            'id' => intval($id),
            'nom' => $e['nom'],
            'prenom' => $e['prenom'],
            'club' => $e['club'],
            'session' => (string)$e['session'],
            'fdm_done' => $done,
            'kiosk' => $kiosk,
            'email' => $address['email'],
            'email_source' => $address['source'],
            'records' => $records,
            'states' => $states,
            'sendable' => $sendable,
        ];
    }

    usort($rows, function ($a, $b) {
        return strcmp($a['nom'] . ' ' . $a['prenom'], $b['nom'] . ' ' . $b['prenom']) ?: $a['id'] <=> $b['id'];
    });

    return [
        'rows' => $rows,
        'counts' => $counts,
        'ready_rows' => count(array_filter($rows, function ($r) { return !empty($r['sendable']); })),
        'log' => array_reverse(array_slice($store['log'], -100)),
    ];
}

// Facture déjà émise, par engagement (numéro) : l'individuelle d'abord, sinon la plus
// récente qui le contient (groupée)
function registrarc_mail_invoice_numbers($TourId) {
    $invoices = registrarc_invoices_for_tour($TourId);
    $out = [];

    foreach ([true, false] as $single) {
        foreach ($invoices as $number => $invoice) {
            if ($single !== (count($invoice['engagement_ids']) === 1)) {
                continue;
            }

            foreach ($invoice['engagement_ids'] as $id) {
                if (!isset($out[intval($id)])) {
                    $out[intval($id)] = (string)$number;
                }
            }
        }
    }

    return $out;
}

// Pour la liste des engagements : adresse, feuille complète et facture déjà émise, par EnId
function registrarc_mail_list_info($TourId, array $engagements) {
    $store = registrarc_load_mail_store($TourId);
    $invoices = registrarc_mail_invoice_numbers($TourId);
    $ianseoEmails = registrarc_ianseo_emails($TourId);
    $sessionArrows = registrarc_session_arrows($TourId);
    $out = [];

    foreach ($engagements as $id => $e) {
        $request = isset($store['requests'][(string)$id]) && is_array($store['requests'][(string)$id]) ? $store['requests'][(string)$id] : [];
        $address = registrarc_mail_address_for($id, $request, $ianseoEmails);
        $out[intval($id)] = [
            'email' => $address['email'],
            'fdm_done' => registrarc_fdm_done($e, $sessionArrows),
            'invoice' => isset($invoices[intval($id)]) ? $invoices[intval($id)] : '',
        ];
    }

    return $out;
}

// ---------------------------------------------------------------------------
// Facture jointe : celle qui contient déjà l'engagement (individuelle d'abord,
// sinon groupée), sinon une facture individuelle émise maintenant (numéro
// définitif, comme « Émettre la facture »). null et $error si impossible.
// ---------------------------------------------------------------------------
function registrarc_mail_invoice_for($TourId, $id, &$error) {
    $invoices = registrarc_mail_invoices_for_ids($TourId, [$id], $error);

    return $invoices ? $invoices[0] : null;
}

// Factures à envoyer pour des engagements (un archer ou une sélection de la liste) :
// celle qui contient déjà chacun (individuelle d'abord, sinon groupée), jamais deux
// factures pour un engagement ; ceux qui n'en ont pas reçoivent une seule facture,
// émise ensemble (groupée s'ils sont de plusieurs archers). Concours clôturé :
// rien n'est émis. [] et $error en cas d'échec.
function registrarc_mail_invoices_for_ids($TourId, array $ids, &$error) {
    $error = '';
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $numbers = registrarc_mail_invoice_numbers($TourId);
    $found = [];
    $missing = [];

    foreach ($ids as $id) {
        if (isset($numbers[$id])) {
            $found[$numbers[$id]] = true;
        } else {
            $missing[] = $id;
        }
    }

    $out = [];

    foreach (array_keys($found) as $number) {
        $invoice = registrarc_find_invoice($TourId, (string)$number);

        if ($invoice) {
            $out[] = $invoice;
        }
    }

    if (!$missing) {
        return $out;
    }

    if (registrarc_is_closed($TourId)) {
        $error = 'concours clôturé : facture non émise';
        return [];
    }

    $rows = registrarc_invoice_rows($TourId, $missing, registrarc_load_payment_modes($TourId));

    if (empty($rows)) {
        $error = 'engagement introuvable : facture non émise';
        return [];
    }

    $total = 0;

    foreach ($rows as $row) {
        $total += $row['amount'];
    }

    $number = registrarc_issue_invoice($TourId, $missing, ['rows' => $rows, 'total' => $total]);

    if ($number === '') {
        $error = "facture non émise : erreur d'enregistrement" . registrarc_storage_error_suffix();
        return [];
    }

    $out[] = registrarc_find_invoice($TourId, $number);

    return $out;
}

// Pièce jointe d'une facture émise ; null si le PDF n'a pas pu être fait.
// $GLOBALS['registrarc_mail_invoice_pdf_maker'] remplace le PDF dans les tests.
function registrarc_mail_invoice_attachment($TourId, array $invoice) {
    if (isset($GLOBALS['registrarc_mail_invoice_pdf_maker']) && is_callable($GLOBALS['registrarc_mail_invoice_pdf_maker'])) {
        $content = call_user_func($GLOBALS['registrarc_mail_invoice_pdf_maker'], $TourId, $invoice);
    } else {
        require_once(dirname(__FILE__) . '/registrarc_pdf.inc.php');
        $content = registrarc_invoice_pdf_content($TourId, $invoice);
    }

    if (!is_string($content) || $content === '') {
        return null;
    }

    return ['name' => 'Facture-' . registrarc_safe_filename_part($invoice['number']) . '.pdf', 'content' => $content, 'type' => 'application/pdf'];
}

// PDF d'une pièce : ['ok', 'error', 'name', 'content', 'invoice'].
// $GLOBALS['registrarc_mail_pdf_maker'] le remplace dans les tests.
function registrarc_mail_make_pdf($TourId, $part, array $engagement) {
    if (isset($GLOBALS['registrarc_mail_pdf_maker']) && is_callable($GLOBALS['registrarc_mail_pdf_maker'])) {
        return call_user_func($GLOBALS['registrarc_mail_pdf_maker'], $TourId, $part, $engagement);
    }

    require_once(dirname(__FILE__) . '/registrarc_pdf.inc.php');

    return registrarc_mail_scorecard_pdf($TourId, $engagement);
}

// Envoie à $to la facture et / ou la feuille de marque de l'engagement $id et note le
// résultat (sauf réglage absent ou adresse invalide : rien n'est parti, rien n'est noté).
// Facture envoyée : le reçu demandé au Kiosk est fait.
function registrarc_mail_send_parts($TourId, $id, array $parts, $to, $account = null) {
    return registrarc_mail_send_group($TourId, [intval($id) => $parts], $to, $account);
}

// Un e-mail, à une seule adresse, pour un ou plusieurs engagements (sélection de la
// liste : un archer ou plusieurs) : $plan = [engagement => pièces prêtes]. Factures :
// registrarc_mail_invoices_for_ids() (une seule émise pour ceux qui n'en ont pas) ;
// une feuille de marque par engagement. Réglage absent ou adresse invalide : rien
// n'est noté (recorded false) ; sinon chaque engagement note l'envoi, et l'échec si
// $failedRequests (sinon l'échec va au journal seulement).
function registrarc_mail_send_group($TourId, array $plan, $to, $account = null, $failedRequests = true) {
    $account = $account !== null ? $account : registrarc_load_mail_account();
    $engagements = registrarc_load_engagements($TourId);
    $known = [];

    foreach ($plan as $id => $parts) {
        $id = intval($id);

        if (isset($engagements[$id]) && empty($engagements[$id]['removed'])) {
            $known[$id] = registrarc_mail_parts((array)$parts);
        }
    }

    if (!$known) {
        return ['ok' => false, 'error' => 'engagement introuvable', 'recorded' => false];
    }

    $plan = array_filter($known);

    if (!$plan) {
        return ['ok' => false, 'error' => 'rien à envoyer', 'recorded' => false];
    }

    // {archer} : l'archer, sinon le club, sinon « Madame, Monsieur »
    $label = registrarc_mail_invoice_label(array_intersect_key($engagements, $plan), 'envoi groupé');
    $archer = $label['log'];
    $problem = registrarc_mail_account_problem($account);

    if ($problem === '' && !registrarc_mail_valid_address($to)) {
        $problem = 'adresse du destinataire invalide';
    }

    if ($problem !== '') {
        return ['ok' => false, 'error' => $problem, 'recorded' => false];
    }

    $fail = function ($error) use ($TourId, $plan, $to, $archer, $failedRequests) {
        registrarc_mail_record_group($TourId, $plan, $to, false, $error, $archer, '', $failedRequests);

        return ['ok' => false, 'error' => $error, 'recorded' => true, 'invoice' => ''];
    };

    $attachments = [];
    $invoices = [];
    $facIds = array_keys(array_filter($plan, function ($parts) { return in_array('fac', $parts, true); }));
    $fdmIds = array_keys(array_filter($plan, function ($parts) { return in_array('fdm', $parts, true); }));

    if ($facIds) {
        $error = '';
        $invoices = registrarc_mail_invoices_for_ids($TourId, $facIds, $error);

        if (!$invoices) {
            return $fail($error !== '' ? $error : 'facture introuvable');
        }

        foreach ($invoices as $invoice) {
            $attachment = registrarc_mail_invoice_attachment($TourId, $invoice);

            if (!$attachment) {
                return $fail('PDF de la facture impossible');
            }

            $attachments[] = $attachment;
        }
    }

    foreach ($fdmIds as $id) {
        $made = registrarc_mail_make_pdf($TourId, 'fdm', $engagements[$id]);

        if (empty($made['ok'])) {
            return $fail(isset($made['error']) && $made['error'] !== '' ? $made['error'] : 'PDF impossible');
        }

        $attachments[] = ['name' => $made['name'], 'content' => $made['content'], 'type' => 'application/pdf'];
    }

    $numbers = array_map(function ($invoice) { return (string)$invoice['number']; }, $invoices);
    $tournament = registrarc_get_tournament_info($TourId);
    $structure = registrarc_load_structure($TourId);
    $fromName = $account['from_name'] !== '' ? $account['from_name'] : $structure['name'];
    $vars = [
        'archer' => $label['greeting'],
        'concours' => $tournament['name'],
        'pieces' => registrarc_mail_pieces_label(array_merge($facIds ? ['fac'] : [], $fdmIds ? ['fdm'] : []), count($fdmIds)),
        'structure' => $fromName,
    ];

    $result = registrarc_mail_send($account, $to, registrarc_mail_fill($account['subject'], $vars), registrarc_mail_fill($account['body'], $vars), $attachments, $fromName);
    registrarc_mail_record_group($TourId, $plan, $to, $result['ok'], $result['error'], $archer, implode(', ', $numbers), $failedRequests);

    // Reçu fait : la demande de reçu de ces engagements s'efface (liste, Kiosk)
    if ($result['ok']) {
        foreach ($invoices as $invoice) {
            $covered = array_values(array_intersect($facIds, array_map('intval', $invoice['engagement_ids'])));

            if ($covered) {
                registrarc_mark_receipts_issued($TourId, $covered, $invoice['number']);
            }
        }
    }

    return ['ok' => $result['ok'], 'error' => $result['error'], 'recorded' => true, 'invoice' => implode(', ', $numbers)];
}

// ---------------------------------------------------------------------------
// Page de la facture (invoice.php) : envoi d'une facture émise, individuelle ou
// groupée, à l'adresse saisie. Envoyée : chaque engagement de la facture la
// compte comme envoyée (vue Envois), sa demande de reçu s'efface. Échec :
// journal seulement, l'erreur s'affiche sur la page de la facture.
// $GLOBALS['registrarc_mail_invoice_pdf_maker'] remplace le PDF dans les tests.
// ---------------------------------------------------------------------------

// Pour {archer} et le journal : l'archer, sinon le club, sinon le nombre d'archers
// ($what : « facture groupée », « envoi groupé »)
function registrarc_mail_invoice_label(array $rows, $what = 'facture groupée') {
    $people = [];
    $clubs = [];

    foreach ($rows as $row) {
        $people[trim($row['prenom'] . ' ' . $row['nom'])] = trim($row['nom'] . ' ' . $row['prenom']);
        $clubs[trim((string)$row['club'])] = true;
    }

    if (count($people) === 1) {
        return ['greeting' => (string)key($people), 'log' => (string)reset($people)];
    }

    $club = count($clubs) === 1 ? (string)key($clubs) : '';

    return [
        'greeting' => $club !== '' ? $club : 'Madame, Monsieur',
        'log' => ($club !== '' ? $club : count($people) . ' archers') . ' (' . $what . ')',
    ];
}

function registrarc_mail_send_invoice($TourId, array $invoice, $to, $account = null) {
    $account = $account !== null ? $account : registrarc_load_mail_account();
    $to = trim((string)$to);
    $problem = registrarc_mail_account_problem($account);

    if ($problem === '' && !registrarc_mail_valid_address($to)) {
        $problem = 'adresse du destinataire invalide';
    }

    if ($problem !== '') {
        return ['ok' => false, 'error' => $problem];
    }

    $number = (string)$invoice['number'];
    $ids = array_values(array_filter(array_map('intval', isset($invoice['engagement_ids']) ? (array)$invoice['engagement_ids'] : [])));
    $label = registrarc_mail_invoice_label(isset($invoice['snapshot']['rows']) ? (array)$invoice['snapshot']['rows'] : []);

    $attachment = registrarc_mail_invoice_attachment($TourId, $invoice);

    if (!$attachment) {
        $result = ['ok' => false, 'error' => 'PDF de la facture impossible'];
    } else {
        $tournament = registrarc_get_tournament_info($TourId);
        $structure = registrarc_load_structure($TourId);
        $fromName = $account['from_name'] !== '' ? $account['from_name'] : $structure['name'];
        $vars = [
            'archer' => $label['greeting'],
            'concours' => $tournament['name'],
            'pieces' => registrarc_mail_pieces_label(['fac']),
            'structure' => $fromName,
        ];
        $result = registrarc_mail_send($account, $to, registrarc_mail_fill($account['subject'], $vars), registrarc_mail_fill($account['body'], $vars), [$attachment], $fromName);
    }

    $now = date('Y-m-d H:i:s');
    $by = registrarc_operator_name();
    $ok = !empty($result['ok']);
    $error = $ok ? '' : (string)$result['error'];

    registrarc_update_mail_store($TourId, function (array &$data) use ($ids, $to, $ok, $error, $label, $number, $now, $by) {
        if ($ok) {
            foreach ($ids as $id) {
                $key = (string)$id;
                $request = isset($data['requests'][$key]) && is_array($data['requests'][$key]) ? $data['requests'][$key] : [];
                $request['fac'] = ['state' => 'sent', 'at' => $now, 'by' => $by, 'to' => $to, 'invoice' => $number];
                $data['requests'][$key] = $request;
            }
        }

        $data['log'][] = [
            'at' => $now,
            'id' => count($ids) === 1 ? $ids[0] : 0,
            'archer' => $label['log'],
            'parts' => ['fac'],
            'to' => $to,
            'by' => $by,
            'ok' => $ok,
            'error' => $error,
            'invoice' => $number,
        ];

        if (count($data['log']) > REGISTRARC_MAIL_LOG_MAX) {
            $data['log'] = array_slice($data['log'], -REGISTRARC_MAIL_LOG_MAX);
        }
    });

    if ($ok) {
        registrarc_mark_receipts_issued($TourId, $ids, $number);
    }

    return ['ok' => $ok, 'error' => $error];
}
