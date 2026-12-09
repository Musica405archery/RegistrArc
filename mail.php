<?php
// ============================================================================
// RegistrArc - mail.php
// Envoi par e-mail des factures et des feuilles de marque : formulaires de la
// liste des engagements et du Tableau de bord (vue Envois). POST seulement ;
// retour à la page d'où vient le formulaire, avec un message.
//   mail_action=send        fenêtre « Envoyer par e-mail » : engagement_id,
//                           mail_to, mail_keep, mail_parts[] ; une feuille de
//                           marque pas encore complète reste demandée
//   mail_action=send_ready  une ligne du suivi : ses pièces prêtes
//   mail_action=send_all    toutes les demandes prêtes
//   mail_action=address     adresse saisie pour un archer
//   mail_action=send_selection  sélection de la liste (bouton « Envoyer par
//                           e-mail… » des actions groupées) : mail_ids, mail_to
//                           (une seule adresse), mail_keep (un seul archer),
//                           mail_parts[] ; un seul e-mail pour toute la sélection
// Détails : lib/registrarc_mail.inc.php (envoi, demandes) et
// lib/registrarc_pdf.inc.php (PDF joints). I@nseo n'est jamais modifié.
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');

$TourId = registrarc_page_tour_id();
$back = isset($_POST['back']) && $_POST['back'] === 'index' ? 'index' : 'dashboard';

// Retour à la page du formulaire, avec le message
$finish = function ($message, $type) use ($back) {
    if ($back === 'index') {
        // Filtres de la liste : seulement des paramètres GET reconstruits
        parse_str(isset($_POST['back_query']) ? (string)$_POST['back_query'] : '', $params);
        $query = http_build_query(is_array($params) ? $params : []);

        $_SESSION['RegistrArc_payment_message'] = $message;
        $_SESSION['RegistrArc_message_type'] = $type;
        header('Location: index.php' . ($query !== '' ? '?' . $query : ''));
    } else {
        registrarc_flash('envois', $message, $type);
        header('Location: dashboard.php?page=envois');
    }

    exit();
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php?page=envois');
    exit();
}

checkACL(AclParticipants, AclReadWrite);

// Concours clôturé : envoyer reste possible (une facture n'est alors plus émise)
$formError = registrarc_check_form($TourId, true);

if ($formError === '' && !registrarc_data_dir_status()['ok']) {
    $formError = "Envoi impossible : le dossier JSON n'est pas accessible en écriture.";
}

if ($formError !== '') {
    $finish($formError, 'error');
}

@set_time_limit(300);

$action = isset($_POST['mail_action']) ? (string)$_POST['mail_action'] : '';
$id = isset($_POST['engagement_id']) ? intval($_POST['engagement_id']) : 0;
$to = isset($_POST['mail_to']) ? trim((string)$_POST['mail_to']) : '';
$account = registrarc_load_mail_account();
$problem = registrarc_mail_account_problem($account);
$engagements = registrarc_load_engagements($TourId);
$known = $id > 0 && isset($engagements[$id]) && empty($engagements[$id]['removed']);
$name = $known ? trim($engagements[$id]['nom'] . ' ' . $engagements[$id]['prenom']) : '';

// « facture n° … et feuille de marque »
$sentLabel = function (array $parts, array $result) {
    $labels = [];

    if (in_array('fac', $parts, true)) {
        $labels[] = !empty($result['invoice']) ? 'facture n° ' . $result['invoice'] : 'facture';
    }

    if (in_array('fdm', $parts, true)) {
        $labels[] = 'feuille de marque';
    }

    return implode(' et ', $labels);
};

$plural = function ($n, $one, $many) {
    return $n . ' ' . ($n > 1 ? $many : $one);
};

// ---------------------------------------------------------------------------
// Sélection de la liste : un seul e-mail, à une seule adresse, pour tous les
// engagements cochés (une facture pour ceux qui n'en ont pas encore, groupée
// s'ils sont de plusieurs archers ; les feuilles de marque des tirs finis).
// Une feuille pas finie n'est pas jointe ni demandée ; un échec va au journal
// seulement : rien ne partira plus tard vers une autre adresse.
// ---------------------------------------------------------------------------
if ($action === 'send_selection') {
    $ids = [];

    foreach (explode(',', isset($_POST['mail_ids']) ? (string)$_POST['mail_ids'] : '') as $raw) {
        $one = intval($raw);

        if ($one > 0 && isset($engagements[$one]) && empty($engagements[$one]['removed'])) {
            $ids[$one] = $one;
        }
    }

    $ids = array_values($ids);
    $parts = registrarc_mail_parts(isset($_POST['mail_parts']) && is_array($_POST['mail_parts']) ? $_POST['mail_parts'] : []);

    if (!$ids) {
        $finish('Engagement introuvable.', 'error');
    }

    if (!$parts) {
        $finish('Rien à envoyer : cochez la facture et / ou les feuilles de marque.', 'error');
    }

    $info = registrarc_mail_list_info($TourId, array_intersect_key($engagements, array_flip($ids)));
    $plan = [];
    $notDone = 0;
    $people = [];

    foreach ($ids as $one) {
        $e = $engagements[$one];
        $licence = isset($e['licence']) ? trim((string)$e['licence']) : '';
        $people[$licence !== '' ? 'l:' . $licence : 'n:' . $e['nom'] . '|' . $e['prenom']] = trim($e['nom'] . ' ' . $e['prenom']);
        $now = in_array('fac', $parts, true) ? ['fac'] : [];

        if (in_array('fdm', $parts, true) && (string)$e['session'] !== '') {
            if (!empty($info[$one]['fdm_done'])) {
                $now[] = 'fdm';
            } else {
                $notDone++;
            }
        }

        if ($now) {
            $plan[$one] = $now;
        }
    }

    $notDoneText = $notDone ? ' ' . $plural($notDone, 'feuille de marque pas jointe', 'feuilles de marque pas jointes') . ' : tir pas encore fini.' : '';

    if (!$plan) {
        $finish('Rien à envoyer : aucune des feuilles de marque cochées n\'est finie.', 'info');
    }

    if ($to === '') {
        $finish('Adresse du destinataire manquante.', 'error');
    }

    if (!registrarc_mail_valid_address($to)) {
        $finish('Adresse e-mail invalide : « ' . $to . ' ».', 'error');
    }

    if ($problem !== '') {
        $finish($problem . ' Rien n\'est parti.', 'warning');
    }

    // Un seul archer : son adresse peut être gardée (comme dans la fenêtre d'une ligne)
    if (count($people) === 1 && !empty($_POST['mail_keep'])) {
        foreach ($ids as $one) {
            registrarc_mail_set_address($TourId, $one, $to);
        }
    }

    $result = registrarc_mail_send_group($TourId, $plan, $to, $account, false);
    $fdmCount = count(array_filter($plan, function ($p) { return in_array('fdm', $p, true); }));
    $what = [];

    if (in_array('fac', $parts, true)) {
        $what[] = !empty($result['invoice'])
            ? (strpos($result['invoice'], ',') !== false ? 'factures n° ' : 'facture n° ') . $result['invoice']
            : 'facture';
    }

    if ($fdmCount) {
        $what[] = $plural($fdmCount, 'feuille de marque', 'feuilles de marque');
    }

    $whose = count($people) === 1
        ? 'de ' . reset($people)
        : 'pour ' . $plural(count($people), 'archer', 'archers') . ' (' . $plural(count($plan), 'départ', 'départs') . ')';

    if ($result['ok']) {
        $finish('E-mail envoyé à ' . $to . ' : ' . implode(' et ', $what) . ' ' . $whose . '.' . $notDoneText, 'success');
    }

    $finish('Échec de l\'envoi à ' . $to . ' : ' . $result['error'] . '. Rien n\'est parti ; vous pouvez réessayer.' . $notDoneText, 'error');
}

// ---------------------------------------------------------------------------
// Adresse saisie pour un archer
// ---------------------------------------------------------------------------
if ($action === 'address') {
    if (!$known) {
        $finish('Engagement introuvable.', 'error');
    }

    if (!registrarc_mail_valid_address($to)) {
        $finish('Adresse e-mail invalide : « ' . $to . ' ».', 'error');
    }

    if (!registrarc_mail_set_address($TourId, $id, $to)) {
        $finish("Adresse non enregistrée." . registrarc_storage_error_suffix(), 'error');
    }

    $finish('Adresse de ' . $name . ' enregistrée dans Registr\'Arc (I@nseo n\'est pas modifié).', 'success');
}

// ---------------------------------------------------------------------------
// Fenêtre « Envoyer par e-mail »
// ---------------------------------------------------------------------------
if ($action === 'send') {
    $parts = registrarc_mail_parts(isset($_POST['mail_parts']) && is_array($_POST['mail_parts']) ? $_POST['mail_parts'] : []);

    if (!$known) {
        $finish('Engagement introuvable.', 'error');
    }

    if (empty($parts)) {
        $finish('Rien à envoyer : cochez la facture et / ou la feuille de marque.', 'error');
    }

    if ($to !== '' && !registrarc_mail_valid_address($to)) {
        $finish('Adresse e-mail invalide : « ' . $to . ' ».', 'error');
    }

    // Feuille de marque pas encore complète : elle reste demandée
    $info = registrarc_mail_list_info($TourId, [$id => $engagements[$id]]);
    $waitFdm = in_array('fdm', $parts, true) && (string)$engagements[$id]['session'] !== '' && empty($info[$id]['fdm_done']);
    $now = $waitFdm ? array_values(array_diff($parts, ['fdm'])) : $parts;
    $keep = !empty($_POST['mail_keep']) && $to !== '' ? $to : '';

    if ($to === '' && $now) {
        $finish('Adresse du destinataire manquante.', 'error');
    }

    if ($waitFdm || ($now && $problem !== '')) {
        $requested = $waitFdm ? ['fdm'] : [];
        $requested = $problem !== '' ? array_merge($now, $requested) : $requested;

        if (!registrarc_mail_request($TourId, $id, $requested, $keep)) {
            $finish("Demande non enregistrée." . registrarc_storage_error_suffix(), 'error');
        }
    } elseif ($keep !== '') {
        registrarc_mail_set_address($TourId, $id, $keep);
    }

    $waitText = $waitFdm ? ' La feuille de marque de ' . $name . ' sera prête à envoyer dans le Tableau de bord (vue Envois) quand toutes ses flèches seront saisies.' : '';

    if (empty($now)) {
        $finish('Demande enregistrée.' . $waitText, 'info');
    }

    if ($problem !== '') {
        $finish($problem . ' La demande est gardée dans le Tableau de bord, vue Envois.' . $waitText, 'warning');
    }

    $result = registrarc_mail_send_parts($TourId, $id, $now, $to, $account);

    if ($result['ok']) {
        $finish('E-mail envoyé à ' . $to . ' : ' . $sentLabel($now, $result) . ' de ' . $name . '.' . $waitText, 'success');
    }

    $finish('Échec de l\'envoi à ' . $to . ' : ' . $result['error'] . '. La demande reste dans le Tableau de bord, vue Envois.' . $waitText, 'error');
}

// ---------------------------------------------------------------------------
// Vue Envois : une ligne, ou toutes les demandes prêtes
// ---------------------------------------------------------------------------
if ($action === 'send_ready' || $action === 'send_all') {
    if ($problem !== '') {
        $finish($problem, 'warning');
    }

    $rows = array_filter(registrarc_mail_overview($TourId)['rows'], function ($row) use ($action, $id) {
        return !empty($row['sendable']) && ($action === 'send_all' || $row['id'] === $id);
    });

    if (empty($rows)) {
        $finish('Rien à envoyer pour l\'instant.', 'info');
    }

    $sent = 0;
    $failures = [];
    $stopped = false;

    foreach ($rows as $row) {
        $result = registrarc_mail_send_parts($TourId, $row['id'], $row['sendable'], $row['email'], $account);

        if ($result['ok']) {
            $sent++;
            continue;
        }

        $failures[] = trim($row['nom'] . ' ' . $row['prenom']) . ' : ' . $result['error'];

        // Pas d'internet, identifiant refusé… : inutile d'essayer les suivants
        if (registrarc_mail_error_stops($result['error'])) {
            $stopped = count($rows) > $sent + count($failures);
            break;
        }
    }

    if ($action === 'send_ready') {
        $row = reset($rows);
        $finish($sent
            ? 'E-mail envoyé à ' . $row['email'] . ' : ' . $sentLabel($row['sendable'], []) . ' de ' . trim($row['nom'] . ' ' . $row['prenom']) . '.'
            : 'Échec de l\'envoi à ' . $row['email'] . ' — ' . $failures[0] . '.', $sent ? 'success' : 'error');
    }

    $message = $sent . ' e-mail' . ($sent > 1 ? 's' : '') . ' envoyé' . ($sent > 1 ? 's' : '') . '.';

    if ($failures) {
        $message .= ' Échec : ' . implode(' ; ', $failures) . '.';
    }

    if ($stopped) {
        $message .= ' Envoi arrêté : les autres demandes attendent.';
    }

    $finish($message, $failures ? ($sent ? 'warning' : 'error') : 'success');
}

$finish('Action inconnue.', 'error');
