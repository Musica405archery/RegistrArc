<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Envoi par e-mail : compte, message, demandes, suivi, envoi (sans réseau ni PDF)

// Compte Gmail prêt, copie cachée cochée ; envoi simulé : chaque message est gardé
// dans $GLOBALS['test_mails'] ; PDF simulés (facture, feuille de marque)
function test_mail_setup($ok = true, $error = '') {
    registrarc_save_mail_account(['provider' => 'gmail', 'from' => 'club@gmail.com', 'password' => 'abcd efgh ijkl mnop', 'from_name' => 'Arc Club des Tilleuls', 'bcc' => true]);
    $GLOBALS['test_mails'] = [];
    $GLOBALS['registrarc_mail_transport'] = function ($account, $recipients, $message) use ($ok, $error) {
        $GLOBALS['test_mails'][] = ['account' => $account, 'to' => $recipients, 'message' => $message];

        return ['ok' => $ok, 'error' => $ok ? '' : $error];
    };
    $GLOBALS['registrarc_mail_invoice_pdf_maker'] = function ($TourId, $invoice) {
        return '%PDF facture';
    };
    $GLOBALS['registrarc_mail_pdf_maker'] = function ($TourId, $part, $e) {
        return ['ok' => true, 'name' => 'Feuille-de-marque-' . $e['engagement_id'] . '.pdf', 'content' => '%PDF feuille'];
    };
}

// Départ 1 complet à 60 flèches ; $hits : flèches saisies de l'archer
function test_mail_hits($id, $hits) {
    $GLOBALS['test_db']['distances'] = [(object)['DiSession' => 1, 'Arrows' => 60]];
    $GLOBALS['test_db']['entries'][$id - 1]->hits = $hits;
    registrarc_load_engagements(1, true);
}

test('envoi par e-mail : oublier le mot de passe, jamais de copie de secours du réglage', function () {
    registrarc_save_mail_account(['provider' => 'gmail', 'from' => 'club@gmail.com', 'password' => 'abcd efgh ijkl mnop']);
    registrarc_save_mail_account(['provider' => 'gmail', 'from' => 'club@gmail.com', 'password' => 'qrst uvwx yzab cdef']);
    $path = registrarc_mail_account_path();
    assert_same(false, is_file($path . '.bak'), 'pas de .bak avec l\'ancien mot de passe');
    assert_same('qrstuvwxyzabcdef', registrarc_load_mail_account()['password']);

    assert_true(registrarc_forget_mail_password());
    $account = registrarc_load_mail_account();
    assert_same(['', 'club@gmail.com', 'gmail'], [$account['password'], $account['from'], $account['provider']], 'mot de passe effacé, le reste gardé');
    assert_same(false, is_file($path . '.bak'), 'pas de .bak après l\'oubli');
    assert_same(false, strpos(file_get_contents($path), 'qrst') !== false, 'plus rien dans le fichier');
    assert_true(registrarc_mail_account_problem($account) !== '', 'plus d\'envoi possible');
    assert_true(registrarc_forget_mail_password(), 'déjà oublié : rien à faire, pas une erreur');
});

test('envoi par e-mail : compte normalisé, mot de passe gardé, Outlook incompatible', function () {
    $a = registrarc_mail_normalize_account(['provider' => 'gmail', 'host' => 'pirate.example', 'port' => 25, 'from' => " club@gmail.com\n", 'password' => 'abcd efgh ijkl mnop', 'subject' => '', 'body' => '']);
    assert_same('smtp.gmail.com', $a['host'], 'serveur imposé');
    assert_same(587, $a['port']);
    assert_same('starttls', $a['security']);
    assert_same('club@gmail.com', $a['from']);
    assert_same('abcdefghijklmnop', $a['password'], 'espaces du mot de passe d\'application retirées');
    assert_same(registrarc_mail_default_subject(), $a['subject']);
    assert_same(false, $a['bcc'], 'pas de copie à l\'adresse d\'envoi par défaut');
    assert_true(registrarc_mail_normalize_account(['bcc' => '1'])['bcc'], 'copie cochée');

    $club = registrarc_mail_normalize_account(['provider' => 'club', 'host' => ' SSL0.ovh.net/<x> ', 'port' => '99999', 'security' => 'rien']);
    assert_same('ssl0.ovh.netx', $club['host'], 'serveur nettoyé');
    assert_same(465, $club['port'], 'port invalide : celui de la messagerie');
    assert_same('ssl', $club['security']);

    assert_same('gmail', registrarc_mail_normalize_account(['provider' => 'inconnu'])['provider']);
    assert_same('Outlook / Hotmail : incompatible pour le moment.', registrarc_mail_account_problem(registrarc_mail_normalize_account(['provider' => 'outlook', 'from' => 'a@outlook.fr', 'password' => 'x'])));
    assert_true(strpos(registrarc_mail_account_problem(registrarc_mail_normalize_account([])), 'non réglé') !== false);

    // Mot de passe vide au nouvel enregistrement : celui enregistré est gardé, jamais effacé
    assert_true(registrarc_save_mail_account(['provider' => 'gmail', 'from' => 'club@gmail.com', 'password' => 'abcdefghijklmnop']));
    assert_true(registrarc_save_mail_account(registrarc_mail_posted_account(['mail_provider' => 'gmail', 'mail_from' => 'club@gmail.com', 'mail_password' => '', 'mail_subject' => 'Objet {archer}'])));
    $saved = registrarc_load_mail_account();
    assert_same('abcdefghijklmnop', $saved['password']);
    assert_same('Objet {archer}', $saved['subject']);
    assert_same(false, $saved['bcc'], 'case décochée');
    assert_true($saved['saved']);
    assert_same('', registrarc_mail_account_problem($saved));

    // Le compte reste hors de la sauvegarde du concours
    assert_true(!in_array(registrarc_mail_account_path(), registrarc_backup_files(1), true));
    assert_true(in_array(registrarc_mail_requests_path(1), registrarc_backup_files(1), true), 'demandes sauvegardées');
});

test('envoi par e-mail : message MIME, en-têtes encodés, pièce jointe', function () {
    $raw = registrarc_mail_build_message([
        'from' => 'club@gmail.com',
        'from_name' => 'Arc Club des Tilleuls',
        'to' => 'alain.terrieur@exemple.fr',
        'subject' => 'Concours salle : votre facture',
        'body' => "Bonjour Alain,\nci-joint.",
        'attachments' => [['name' => 'Feuille de marque é.pdf', 'content' => '%PDF-1.7 test']],
        'date' => mktime(10, 0, 0, 12, 12, 2026),
        'id' => 'abc',
        'boundary' => 'B0',
    ]);

    assert_true(strpos($raw, "From: \"Arc Club des Tilleuls\" <club@gmail.com>\r\n") !== false, 'expéditeur');
    assert_true(strpos($raw, "To: alain.terrieur@exemple.fr\r\n") !== false);
    assert_true(strpos($raw, "Subject: Concours salle : votre facture\r\n") !== false, 'objet ASCII tel quel');
    assert_true(strpos($raw, "Message-ID: <abc@gmail.com>\r\n") !== false);
    assert_true(strpos($raw, 'Content-Type: multipart/mixed; boundary="B0"') !== false);
    assert_true(strpos($raw, 'filename="Feuille-de-marque-.pdf"') !== false, 'nom de fichier en ASCII');
    assert_true(strpos($raw, base64_encode('%PDF-1.7 test')) !== false, 'pièce jointe en base64');
    assert_true(strpos($raw, base64_encode("Bonjour Alain,\r\nci-joint.")) !== false, 'texte en CRLF');
    assert_same(0, preg_match("/(?<!\r)\n/", $raw), 'que des fins de ligne CRLF');
    assert_true(substr($raw, -8) === "--B0--\r\n");

    // Accents : encodés (RFC 2047), relus à l'identique
    $accent = registrarc_mail_build_message(['from' => 'a@b.fr', 'from_name' => 'Archers du Val d\'Oise — Été', 'to' => 'c@d.fr', 'subject' => 'Concours d\'été : votre feuille de marque', 'body' => 'x']);
    preg_match('/^Subject: (.*(?:\r\n .*)*)/m', $accent, $m);
    assert_same('Concours d\'été : votre feuille de marque', mb_decode_mimeheader(str_replace("\r\n", '', $m[1])));
    assert_true(strpos($accent, '=?UTF-8?B?') !== false);
    assert_true(strpos($accent, 'Content-Type: text/plain; charset=UTF-8') !== false, 'sans pièce jointe : texte seul');

    assert_same('Bonjour Alain TERRIEUR, votre facture et votre feuille de marque — Concours',
        registrarc_mail_fill('Bonjour {archer}, {pieces} — {concours}', ['archer' => 'Alain TERRIEUR', 'pieces' => registrarc_mail_pieces_label(['fdm', 'fac']), 'concours' => 'Concours']));
    assert_same(['fac', 'fdm'], registrarc_mail_parts(['fdm', 'autre', 'fac']));

    foreach (['alain@exemple.fr' => true, 'a@b' => false, "a@b.fr\r\nBcc: x@y.fr" => false, 'a b@c.fr' => false, '' => false] as $address => $valid) {
        assert_same($valid, registrarc_mail_valid_address($address), $address);
    }
});

test('envoi par e-mail : état des pièces et erreurs qui arrêtent les envois', function () {
    $sent = ['state' => 'sent'];
    $asked = ['state' => 'requested'];
    $failed = ['state' => 'failed'];

    assert_same('none', registrarc_mail_part_state(null, 'fac', 'a@b.fr', true));
    assert_same('sent', registrarc_mail_part_state($sent, 'fdm', '', false));
    assert_same('wait', registrarc_mail_part_state($asked, 'fdm', 'a@b.fr', false), 'feuille pas finie');
    assert_same('ready', registrarc_mail_part_state($asked, 'fac', 'a@b.fr', false), 'facture : pas besoin du tir');
    assert_same('noaddr', registrarc_mail_part_state($asked, 'fac', '', true));
    assert_same('failed', registrarc_mail_part_state($failed, 'fdm', 'a@b.fr', true));

    $account = registrarc_mail_normalize_account(['provider' => 'gmail']);
    assert_true(registrarc_mail_error_stops(registrarc_mail_curl_error(7, '', $account)), 'pas d\'internet');
    assert_true(registrarc_mail_error_stops(registrarc_mail_curl_error(67, '', $account)), 'identifiant refusé');
    assert_true(strpos(registrarc_mail_curl_error(67, '', $account), 'mot de passe d\'application') !== false);
    assert_same(false, registrarc_mail_error_stops(registrarc_mail_curl_error(55, '550 boîte inconnue', $account)), 'adresse refusée : on continue');
});

test('envoi par e-mail : suivi, reçu du Kiosk, feuille prête à la dernière flèche, adresse d\'I@nseo', function () {
    $alain = test_add_entry('A1', 'CLS1H', '1099000');
    $sarah = test_add_entry('A2', 'CLS2F', '1099000');
    $sam = test_add_entry('A3', 'CLU15H', '1099000');
    test_mail_hits($alain, 60);
    $GLOBALS['test_db']['emails'] = [(object)['EdId' => $alain, 'EdEmail' => 'alain@exemple.fr'], (object)['EdId' => $sam, 'EdEmail' => 'pas une adresse']];

    registrarc_record_payments(1, [$sam], 'ESP', true, 'kiosque');
    registrarc_mail_request(1, $alain, ['fac', 'fdm']);
    registrarc_mail_request(1, $sarah, ['fdm'], 'sarah@exemple.fr');

    $o = registrarc_mail_overview(1);
    $rows = [];

    foreach ($o['rows'] as $row) {
        $rows[$row['id']] = $row;
    }

    assert_same(3, count($rows));
    assert_same(['fac' => 'ready', 'fdm' => 'ready'], $rows[$alain]['states'], 'toutes les flèches saisies');
    assert_same('ianseo', $rows[$alain]['email_source']);
    assert_same(['fac' => 'none', 'fdm' => 'wait'], $rows[$sarah]['states'], 'tir pas fini');
    assert_same('typed', $rows[$sarah]['email_source']);
    assert_same(['fac' => 'noaddr', 'fdm' => 'none'], $rows[$sam]['states'], 'reçu du Kiosk, adresse I@nseo invalide');
    assert_true($rows[$sam]['kiosk']);
    assert_same(['ready' => 2, 'noaddr' => 1, 'wait' => 1, 'sent' => 0, 'failed' => 0], $o['counts']);
    assert_same(1, $o['ready_rows']);

    // Dernière flèche de Sarah saisie : sa feuille est prête
    test_mail_hits($sarah, 60);
    assert_true(registrarc_mail_list_info(1, registrarc_load_engagements(1))[$sarah]['fdm_done'], 'liste : feuille complète');

    foreach (registrarc_mail_overview(1)['rows'] as $row) {
        if ($row['id'] === $sarah) {
            assert_same(['fac' => 'none', 'fdm' => 'ready'], $row['states']);
        }
    }
});

test('envoi par e-mail : envoi, facture émise une fois, reçu fait, journal', function () {
    $alain = test_add_entry('A1', 'CLS1H', '1099000');
    test_mail_hits($alain, 60);
    registrarc_record_payments(1, [$alain], 'ESP', true, 'kiosque');
    test_mail_setup();

    $r = registrarc_mail_send_parts(1, $alain, ['fac', 'fdm'], 'alain@exemple.fr');
    assert_true($r['ok'], $r['error']);
    assert_true($r['invoice'] !== '', 'facture émise');
    assert_same(1, count(registrarc_invoices_for_tour(1)));
    assert_same(['alain@exemple.fr', 'club@gmail.com'], $GLOBALS['test_mails'][0]['to'], 'copie cachée au club');
    assert_true(strpos($GLOBALS['test_mails'][0]['message'], 'Bcc') === false, 'copie vraiment cachée');
    assert_true(strpos($GLOBALS['test_mails'][0]['message'], base64_encode('%PDF feuille')) !== false, 'feuille jointe');
    assert_same(false, registrarc_load_engagements(1, true)[$alain]['receipt_required'], 'reçu du Kiosk fait');

    $store = registrarc_load_mail_store(1);
    assert_same('sent', $store['requests'][(string)$alain]['fac']['state']);
    assert_same($r['invoice'], $store['requests'][(string)$alain]['fac']['invoice']);
    assert_same(1, count($store['log']));
    assert_same(['fac', 'fdm'], $store['log'][0]['parts']);
    assert_same('Testeur', $store['log'][0]['by']);

    // Renvoi : même facture, pas de nouveau numéro
    $again = registrarc_mail_send_parts(1, $alain, ['fac'], 'alain@exemple.fr');
    assert_same($r['invoice'], $again['invoice']);
    assert_same(1, count(registrarc_invoices_for_tour(1)));

    // Objet et texte remplis
    $message = $GLOBALS['test_mails'][1]['message'];
    preg_match('/^Subject: (.*(?:\r\n .*)*)/m', $message, $m);
    assert_same('Concours test : votre facture', mb_decode_mimeheader(str_replace("\r\n", '', $m[1])));
});

test('envoi par e-mail : échec noté, réglage absent ou adresse invalide sans trace', function () {
    $alain = test_add_entry('A1', 'CLS1H', '1099000');
    test_mail_hits($alain, 60);

    // Pas de compte : rien ne part, rien n'est noté
    $r = registrarc_mail_send_parts(1, $alain, ['fdm'], 'alain@exemple.fr');
    assert_same(false, $r['ok']);
    assert_same(false, $r['recorded']);
    assert_same([], registrarc_load_mail_store(1)['log']);

    test_mail_setup(false, 'pas de connexion à internet, ou serveur d\'envoi injoignable (smtp.gmail.com:587)');
    assert_same(false, registrarc_mail_send_parts(1, $alain, ['fdm'], 'pas-une-adresse')['recorded'], 'adresse invalide');

    $r = registrarc_mail_send_parts(1, $alain, ['fdm'], 'alain@exemple.fr');
    assert_same(false, $r['ok']);
    $store = registrarc_load_mail_store(1);
    assert_same('failed', $store['requests'][(string)$alain]['fdm']['state']);
    assert_true(strpos($store['log'][0]['error'], 'pas de connexion') === 0);
    assert_same(['fac' => 'none', 'fdm' => 'failed'], registrarc_mail_overview(1)['rows'][0]['states'], 'à renvoyer');
});

test('envoi par e-mail : facture jointe, individuelle puis groupée, jamais émise concours clôturé', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('A2', 'CLS1H', '1099000');
    registrarc_load_engagements(1, true);
    $error = '';

    $group = registrarc_issue_invoice(1, [$a, $b], ['rows' => [], 'total' => 0]);
    assert_same($group, registrarc_mail_invoice_for(1, $b, $error)['number'], 'facture groupée qui le contient');
    $single = registrarc_issue_invoice(1, [$b], ['rows' => [], 'total' => 0]);
    assert_same($single, registrarc_mail_invoice_for(1, $b, $error)['number'], 'l\'individuelle d\'abord');
    $numbers = registrarc_mail_invoice_numbers(1);
    ksort($numbers);
    assert_same([$a => $group, $b => $single], $numbers);

    $c = test_add_entry('A3', 'CLS1H', '1099000');
    registrarc_load_engagements(1, true);
    registrarc_set_closed(1, true);
    assert_same(null, registrarc_mail_invoice_for(1, $c, $error));
    assert_true(strpos($error, 'clôturé') !== false);
    registrarc_set_closed(1, false);
    assert_true(registrarc_mail_invoice_for(1, $c, $error)['number'] !== '', 'émise');
});

test('envoi par e-mail : facture depuis sa page, groupée ou individuelle, échec au journal seulement', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('A2', 'CLS1H', '1099000');
    registrarc_load_engagements(1, true);
    registrarc_record_payments(1, [$a, $b], 'ESP', true, 'kiosque');
    $modes = registrarc_load_payment_modes(1);
    $group = registrarc_find_invoice(1, registrarc_issue_invoice(1, [$a, $b], ['rows' => registrarc_invoice_rows(1, [$a, $b], $modes), 'total' => 0]));
    $maker = function ($TourId, $invoice) { return '%PDF ' . $invoice['number']; };

    // Pas de compte : rien ne part, rien n'est noté
    assert_same(false, registrarc_mail_send_invoice(1, $group, 'club@exemple.fr')['ok']);
    assert_same([], registrarc_load_mail_store(1)['log']);

    test_mail_setup();
    $GLOBALS['registrarc_mail_invoice_pdf_maker'] = $maker;
    assert_same(false, registrarc_mail_send_invoice(1, $group, 'pas-une-adresse')['ok'], 'adresse invalide');
    assert_same(0, count($GLOBALS['test_mails']));

    // Facture groupée : envoyée pour chacun de ses engagements, une ligne au journal, reçus faits
    $r = registrarc_mail_send_invoice(1, $group, 'club@exemple.fr');
    assert_true($r['ok'], $r['error']);
    assert_same(['club@exemple.fr', 'club@gmail.com'], $GLOBALS['test_mails'][0]['to']);
    assert_true(strpos($GLOBALS['test_mails'][0]['message'], base64_encode('%PDF ' . $group['number'])) !== false, 'facture jointe');
    $store = registrarc_load_mail_store(1);
    assert_same('sent', $store['requests'][(string)$a]['fac']['state']);
    assert_same($group['number'], $store['requests'][(string)$b]['fac']['invoice']);
    assert_same(1, count($store['log']));
    assert_true(strpos($store['log'][0]['archer'], 'facture groupée') !== false, $store['log'][0]['archer']);
    assert_same(false, registrarc_load_engagements(1, true)[$a]['receipt_required'], 'reçu fait');
    assert_same(1, count(registrarc_invoices_for_tour(1)), 'aucune nouvelle facture');

    // Échec : au journal, sans demande créée pour l'archer
    $c = test_add_entry('A3', 'CLS1H', '1099000');
    registrarc_load_engagements(1, true);
    $single = registrarc_find_invoice(1, registrarc_issue_invoice(1, [$c], ['rows' => registrarc_invoice_rows(1, [$c], $modes), 'total' => 0]));
    test_mail_setup(false, "identifiant ou mot de passe refusé par le serveur d'envoi");
    $GLOBALS['registrarc_mail_invoice_pdf_maker'] = $maker;
    $r = registrarc_mail_send_invoice(1, $single, 'c@exemple.fr');
    assert_same(false, $r['ok']);
    assert_true(strpos($r['error'], 'identifiant') === 0);
    $store = registrarc_load_mail_store(1);
    assert_true(!isset($store['requests'][(string)$c]), 'pas de demande créée');
    assert_same([false, $c], [$store['log'][1]['ok'], $store['log'][1]['id']]);
});

test('envoi par e-mail : un e-mail pour les départs d\'un archer, jamais deux factures pour un départ', function () {
    $a1 = test_add_entry('A1', 'CLS1H', '1099000', 1);
    $a2 = test_add_entry('A1', 'CLS1H', '1099000', 2);
    $GLOBALS['test_db']['distances'] = [(object)['DiSession' => 1, 'Arrows' => 60], (object)['DiSession' => 2, 'Arrows' => 60]];
    $GLOBALS['test_db']['entries'][$a1 - 1]->hits = 60;
    $GLOBALS['test_db']['entries'][$a2 - 1]->hits = 12;
    registrarc_load_engagements(1, true);
    registrarc_record_payments(1, [$a1, $a2], 'ESP', true, 'kiosque');
    test_mail_setup();

    // Ses deux départs : un e-mail, une facture pour les deux, la feuille finie seulement
    $r = registrarc_mail_send_group(1, [$a1 => ['fac', 'fdm'], $a2 => ['fac']], 'archer@exemple.fr');
    assert_true($r['ok'], $r['error']);
    assert_same(1, count($GLOBALS['test_mails']), 'un seul e-mail');
    $invoices = registrarc_invoices_for_tour(1);
    assert_same(1, count($invoices), 'une facture pour ses deux départs');
    $invoice = reset($invoices);
    assert_same([$a1, $a2], $invoice['engagement_ids']);
    assert_same(false, registrarc_invoice_is_grouped($invoice['snapshot']['rows']), 'un archer, deux départs : facture individuelle');
    assert_same($invoice['number'], $r['invoice']);
    $message = $GLOBALS['test_mails'][0]['message'];
    assert_same(1, substr_count($message, base64_encode('%PDF facture')), 'facture jointe une fois');
    assert_true(strpos($message, 'Feuille-de-marque-' . $a1 . '.pdf') !== false && strpos($message, 'Feuille-de-marque-' . $a2 . '.pdf') === false, 'feuille finie seulement');

    $store = registrarc_load_mail_store(1);
    assert_same('sent', $store['requests'][(string)$a2]['fac']['state']);
    assert_same('sent', $store['requests'][(string)$a1]['fdm']['state']);
    assert_same(1, count($store['log']), 'une ligne au journal');
    assert_same([$a1, $a2], $store['log'][0]['ids']);
    $engagements = registrarc_load_engagements(1, true);
    assert_same([false, false], [$engagements[$a1]['receipt_required'], $engagements[$a2]['receipt_required']], 'reçus faits');

    // Facture déjà émise pour un départ : reprise telle quelle, une autre pour le reste, rien de nouveau ensuite
    $b1 = test_add_entry('B1', 'CLS1H', '1099000', 1);
    $b2 = test_add_entry('B1', 'CLS1H', '1099000', 2);
    registrarc_load_engagements(1, true);
    $old = registrarc_issue_invoice(1, [$b1], ['rows' => [], 'total' => 0]);
    $error = '';
    $list = registrarc_mail_invoices_for_ids(1, [$b1, $b2], $error);
    assert_same(2, count($list), $error);
    assert_same($old, $list[0]['number']);
    assert_same([$b2], $list[1]['engagement_ids']);
    assert_same(2, count(registrarc_mail_invoices_for_ids(1, [$b1, $b2], $error)));
    assert_same(3, count(registrarc_invoices_for_tour(1)), 'aucune facture en double');

    assert_same('votre facture et vos feuilles de marque', registrarc_mail_pieces_label(['fac', 'fdm'], 2));
    assert_same(true, registrarc_invoice_is_grouped([['licence' => 'A1', 'nom' => 'X', 'prenom' => 'Y'], ['licence' => 'B1', 'nom' => 'Z', 'prenom' => 'W']]), 'deux archers : groupée');
});

test('envoi par e-mail : sélection de plusieurs archers, une seule adresse, un seul e-mail', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $GLOBALS['test_db']['distances'] = [(object)['DiSession' => 1, 'Arrows' => 60]];
    $GLOBALS['test_db']['entries'][$a - 1]->hits = 60;
    $GLOBALS['test_db']['entries'][$b - 1]->hits = 60;
    registrarc_load_engagements(1, true);
    registrarc_record_payments(1, [$a, $b], 'ESP', true, 'kiosque');

    // Échec : au journal seulement, aucune demande à renvoyer vers l'adresse de chaque archer
    test_mail_setup(false, 'pas de connexion au serveur d\'envoi');
    $r = registrarc_mail_send_group(1, [$a => ['fac', 'fdm'], $b => ['fac', 'fdm']], 'club@exemple.fr', null, false);
    assert_same(false, $r['ok']);
    $store = registrarc_load_mail_store(1);
    assert_same([], isset($store['requests']) ? $store['requests'] : [], 'pas de demande créée');
    assert_same([false, [$a, $b]], [$store['log'][0]['ok'], $store['log'][0]['ids']]);

    // Envoyé : un e-mail, une facture groupée, les deux feuilles ; « Bonjour » au club
    test_mail_setup();
    $r = registrarc_mail_send_group(1, [$a => ['fac', 'fdm'], $b => ['fac', 'fdm']], 'club@exemple.fr', null, false);
    assert_true($r['ok'], $r['error']);
    assert_same(1, count($GLOBALS['test_mails']), 'un seul e-mail');
    assert_same(['club@exemple.fr'], array_slice($GLOBALS['test_mails'][0]['to'], 0, 1));
    $invoices = registrarc_invoices_for_tour(1);
    assert_same(1, count($invoices), 'une seule facture, émise à l\'échec puis reprise');
    $invoice = reset($invoices);
    assert_same([$a, $b], $invoice['engagement_ids']);
    assert_same(true, registrarc_invoice_is_grouped($invoice['snapshot']['rows']), 'deux archers : facture groupée');
    $message = $GLOBALS['test_mails'][0]['message'];
    assert_same(1, substr_count($message, base64_encode('%PDF facture')), 'facture jointe une fois');
    assert_true(strpos($message, 'Feuille-de-marque-' . $a . '.pdf') !== false && strpos($message, 'Feuille-de-marque-' . $b . '.pdf') !== false, 'deux feuilles');
    $store = registrarc_load_mail_store(1);
    assert_same('sent', $store['requests'][(string)$b]['fdm']['state']);
    assert_same('club@exemple.fr', $store['requests'][(string)$a]['fac']['to']);
    assert_same('Club 1099000 (envoi groupé)', $store['log'][1]['archer']);
    assert_same(['greeting' => 'Club 1099000', 'log' => 'Club 1099000 (envoi groupé)'], registrarc_mail_invoice_label(array_intersect_key(registrarc_load_engagements(1), [$a => 1, $b => 1]), 'envoi groupé'));
});

test('envoi par e-mail : feuille du module voisin en ISK-NG Lite, sinon I@nseo', function () {
    $custom = REGISTRARC_DATA_DIR . '/custom_mail';
    $dir = $custom . '/Voisin';
    @mkdir($dir . '/lib', 0775, true);
    file_put_contents($dir . '/print.php', '<?php');
    $GLOBALS['test_module_params']['ISK-NG']['Mode'] = 'ng-lite';

    assert_same('', registrarc_sc_scorecard_lib(1, $custom), 'module sans la bibliothèque (ancienne version)');

    file_put_contents($dir . '/lib/printpdf.inc.php', '<?php function autre() {}');
    assert_same('', registrarc_sc_scorecard_lib(1, $custom), 'bibliothèque sans sc_print_pdf_string()');

    file_put_contents($dir . '/lib/printpdf.inc.php', '<?php function sc_print_pdf_string($TourId, array $Ids) {}');
    assert_same($dir . '/lib/printpdf.inc.php', registrarc_sc_scorecard_lib(1, $custom), 'reconnu sans son nom');

    $GLOBALS['test_module_params']['ISK-NG']['Mode'] = 'ng-pro';
    assert_same('', registrarc_sc_scorecard_lib(1, $custom), 'hors Lite : I@nseo');

    unlink($dir . '/lib/printpdf.inc.php');
    unlink($dir . '/print.php');
    rmdir($dir . '/lib');
    rmdir($dir);
    rmdir($custom);
});
