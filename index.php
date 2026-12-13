<?php
// ============================================================================
// RegistrArc - index.php
// Gestion des engagements / paiements
// Paiements stockés uniquement en JSON local.
// Rien n'est écrit dans Qualifications.QuNotes.
//
// Fichiers JSON :
// - Paiements        : Modules/Custom/RegistrArc/data/payments_<TourId>.json
// - Paramètres       : Modules/Custom/RegistrArc/data/settings_<TourId>.json
// - Groupes chèques  : Modules/Custom/RegistrArc/data/cheque_groups_<TourId>.json
//
// Tarification :
// - tarifs de base jeunes/adultes, club extérieur/organisateur
// - règles avancées JSON cumulatives définies dans config_tarifs.php
// - règles possibles sur Entries :
//   EnIndClEvent, EnTeamClEvent, EnIndFEvent, EnTeamFEvent, EnTeamMixEvent
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');
require_once(dirname(__FILE__) . '/lib/registrarc_mail_view.inc.php');

$TourId = registrarc_page_tour_id();

// ---------------------------------------------------------------------------
// Reset filtres
// ---------------------------------------------------------------------------
$filtersKey = 'RegistrArc_filters_' . $TourId;

if (isset($_GET['reset'])) {
    unset($_SESSION[$filtersKey]);
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// ---------------------------------------------------------------------------
// Filtres / tri
// ---------------------------------------------------------------------------
$filters = [
    'club'     => isset($_GET['club_filter'])     ? $_GET['club_filter']     : (isset($_SESSION[$filtersKey]['club'])     ? $_SESSION[$filtersKey]['club']     : 'all'),
    'category' => isset($_GET['category_filter']) ? $_GET['category_filter'] : (isset($_SESSION[$filtersKey]['category']) ? $_SESSION[$filtersKey]['category'] : 'all'),
    'payment'  => isset($_GET['payment_filter'])  ? $_GET['payment_filter']  : (isset($_SESSION[$filtersKey]['payment'])  ? $_SESSION[$filtersKey]['payment']  : 'all'),
    'session'  => isset($_GET['session_filter'])  ? $_GET['session_filter']  : (isset($_SESSION[$filtersKey]['session'])  ? $_SESSION[$filtersKey]['session']  : 'all'),
    'search'   => isset($_GET['search'])          ? trim($_GET['search'])    : (isset($_SESSION[$filtersKey]['search'])   ? $_SESSION[$filtersKey]['search']   : ''),
    // Vue : 'engagement' (une ligne par départ), 'archer' (une ligne par archer) ou 'fdm' (feuilles de marque)
    'view'     => isset($_GET['view'])            ? $_GET['view']            : (isset($_SESSION[$filtersKey]['view'])     ? $_SESSION[$filtersKey]['view']     : 'engagement'),
];

$filters['view'] = in_array($filters['view'], ['archer', 'fdm'], true) ? $filters['view'] : 'engagement';

$_SESSION[$filtersKey] = $filters;

$sortColumn = isset($_GET['sort']) ? $_GET['sort'] : 'nom';
$sortDirection = (isset($_GET['dir']) && strtolower($_GET['dir']) === 'desc') ? 'desc' : 'asc';

// ---------------------------------------------------------------------------
// Redirection filtres
// ---------------------------------------------------------------------------
function registrarc_redirect_params($filters, $sortColumn, $sortDirection) {
    $params = [];

    foreach ($filters as $key => $value) {
        $value = trim((string)$value);

        if ($value === '' || $value === 'all' || ($key === 'view' && $value === 'engagement')) {
            continue;
        }

        if ($key === 'search' || $key === 'view') {
            $params[$key] = $value;
        } elseif ($key === 'session') {
            $params['session_filter'] = $value;
        } else {
            $params[$key . '_filter'] = $value;
        }
    }

    $sortColumn = trim((string)$sortColumn);
    $sortDirection = strtolower(trim((string)$sortDirection)) === 'desc' ? 'desc' : 'asc';

    if ($sortColumn !== '') {
        $params['sort'] = $sortColumn;
        $params['dir'] = $sortDirection;
    }

    return http_build_query($params);
}

// ---------------------------------------------------------------------------
// Infos tournoi
// ---------------------------------------------------------------------------
$tournament = registrarc_get_tournament_info($TourId);
$organizerClubCode = $tournament['organizer_code'];
$organizerClubName = $tournament['organizer_name'];
$tournamentName = $tournament['name'];

$tarifs = registrarc_load_tarifs($TourId, $organizerClubCode, $organizerClubName);
$ageClasses = registrarc_load_age_classes($TourId);
$paymentModes = registrarc_load_payment_modes($TourId);
$tarifRules = registrarc_load_tarif_rules($TourId);
$dataDirStatus = registrarc_data_dir_status();
$canWrite = registrarc_can_write($TourId);
$isClosed = registrarc_is_closed($TourId);

// ---------------------------------------------------------------------------
// POST : paiements (l'import des paiements d'un autre poste est dans Paramètres,
// « Export / Import du concours »)
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkACL(AclParticipants, AclReadWrite);

    $redirectQuery = registrarc_redirect_params($filters, $sortColumn, $sortDirection);

    $formError = registrarc_check_form($TourId);

    if ($formError !== '') {
        $_SESSION['RegistrArc_payment_message'] = $formError;
        $_SESSION['RegistrArc_message_type'] = 'error';
        header('Location: ' . $_SERVER['PHP_SELF'] . ($redirectQuery ? '?' . $redirectQuery : ''));
        exit();
    }

    if (!$dataDirStatus['ok']) {
        $_SESSION['RegistrArc_payment_message'] = "Action impossible : le dossier JSON n'est pas accessible en écriture.";
        $_SESSION['RegistrArc_message_type'] = 'error';
        header('Location: ' . $_SERVER['PHP_SELF'] . ($redirectQuery ? '?' . $redirectQuery : ''));
        exit();
    }

    $redirect = function () use ($redirectQuery) {
        header('Location: ' . $_SERVER['PHP_SELF'] . ($redirectQuery ? '?' . $redirectQuery : ''));
        exit();
    };

    $setMessage = function ($message, $type) {
        $_SESSION['RegistrArc_payment_message'] = $message;
        $_SESSION['RegistrArc_message_type'] = $type;
    };

    // Message après une opération de paiement (avec les engagements non traités)
    $reportPayment = function (array $result, $okMessage) use ($TourId, $setMessage) {
        if (!$result['ok']) {
            $setMessage("Erreur : impossible d'écrire le fichier JSON de paiements." . registrarc_storage_error_suffix(), 'error');
            return;
        }

        $skippedMessage = registrarc_skipped_message($TourId, $result['skipped']);
        $setMessage((empty($result['done']) ? 'Aucune modification.' : $okMessage) . $skippedMessage, $skippedMessage !== '' ? 'warning' : 'success');
    };

    $postedIds = [];

    if (!empty($_POST['engagements']) && is_array($_POST['engagements'])) {
        foreach ($_POST['engagements'] as $id) {
            if (intval($id) > 0) {
                $postedIds[] = intval($id);
            }
        }
    }

    $postedIds = array_values(array_unique($postedIds));

    if (isset($_POST['bulk_action'])) {
        $action = (string)$_POST['bulk_action'];

        if (empty($postedIds)) {
            $setMessage('Aucun engagement sélectionné.', 'error');
            $redirect();
        }

        $bulkMethod = isset($_POST['bulk_payment_method'])
            ? registrarc_clean_payment_method($_POST['bulk_payment_method'], $paymentModes)
            : 'ESP';

        if ($action === 'validate') {
            $result = registrarc_record_payments($TourId, $postedIds, $bulkMethod, false, 'liste');
            $reportPayment($result, 'Paiement validé pour les engagements sélectionnés.');

            $createGroup = !empty($_POST['create_cheque_group_after_payment'])
                && $_POST['create_cheque_group_after_payment'] === '1'
                && $bulkMethod === 'CHQ';

            if ($result['ok'] && $createGroup && count($result['done']) >= 2) {
                $groupResult = registrarc_create_cheque_group($TourId, $result['done'], registrarc_load_payments($TourId));

                if (!empty($groupResult['ok'])) {
                    $setMessage('Paiement validé et chèque groupé créé. Il sera visible dans la remise de chèque.', 'success');
                } else {
                    $setMessage("Paiement validé, mais le chèque groupé n'a pas pu être créé : " . $groupResult['message'], 'warning');
                }
            }
        } elseif ($action === 'unvalidate') {
            $reportPayment(registrarc_cancel_payments($TourId, $postedIds, 'liste'), 'Paiement supprimé : les engagements sélectionnés sont non payés, plus pointés au greffe (remboursements annulés le cas échéant).');
        } elseif ($action === 'refund') {
            $reason = isset($_POST['refund_reason']) ? trim((string)$_POST['refund_reason']) : '';

            if ($reason === '') {
                $setMessage('Remboursement non enregistré : le motif du remboursement est obligatoire.', 'error');
            } else {
                // Mode choisi dans la fenêtre Rembourser (la même que pour un seul engagement)
                $refundMethod = isset($_POST['refund_method']) ? registrarc_clean_payment_method($_POST['refund_method'], $paymentModes) : $bulkMethod;
                $reportPayment(registrarc_refund_payments($TourId, $postedIds, $refundMethod, 'liste', $reason), 'Remboursement enregistré pour les engagements sélectionnés.');
            }
        }

        $redirect();
    }

    if (isset($_POST['validate_payment']) && isset($_POST['engagement_id'])) {
        $engagementId = intval($_POST['engagement_id']);
        $action = (string)$_POST['validate_payment'];

        if ($engagementId > 0) {
            if ($action === 'validate') {
                $method = isset($_POST['payment_method']) ? registrarc_clean_payment_method($_POST['payment_method'], $paymentModes) : 'ESP';
                $reportPayment(registrarc_record_payments($TourId, [$engagementId], $method, !empty($_POST['receipt_required']), 'liste'), 'Paiement de cet engagement validé.');
            } elseif ($action === 'refund') {
                $method = isset($_POST['refund_method']) ? registrarc_clean_payment_method($_POST['refund_method'], $paymentModes) : 'ESP';
                $reason = isset($_POST['refund_reason']) ? trim((string)$_POST['refund_reason']) : '';

                if ($reason === '') {
                    $setMessage('Remboursement non enregistré : le motif du remboursement est obligatoire.', 'error');
                } else {
                    $reportPayment(registrarc_refund_payments($TourId, [$engagementId], $method, 'liste', $reason), 'Remboursement enregistré.');
                }
            } elseif ($action === 'change_mode') {
                // Paiement gratuit (Gratuit ou 0 €) saisi par erreur : nouveau mode (l'archer a
                // payé) ou non payé (il paiera plus tard)
                $before = registrarc_load_engagements($TourId);
                $archer = isset($before[$engagementId]) ? trim($before[$engagementId]['nom'] . ' ' . $before[$engagementId]['prenom']) : '';
                $prevCode = isset($before[$engagementId]) ? $before[$engagementId]['payment_method'] : '';
                $from = registrarc_is_free_method($prevCode) ? 'Gratuit'
                    : (isset($paymentModes[$prevCode]) ? $paymentModes[$prevCode] : $prevCode) . ' à 0 €';
                $unpaid = isset($_POST['change_choice']) && $_POST['change_choice'] === 'unpaid';
                $method = $unpaid ? '' : registrarc_clean_payment_method(isset($_POST['change_method']) ? $_POST['change_method'] : '', $paymentModes);
                $amount = isset($before[$engagementId]) ? $before[$engagementId]['amount_due'] : 0;

                if ($unpaid) {
                    $okMessage = 'Paiement ' . $from . ' retiré pour ' . $archer . ' : '
                        . (registrarc_nothing_due($amount) ? 'de nouveau à valider (rien à payer)' : 'de nouveau à payer') . ', plus pointé au greffe.';
                } else {
                    $okMessage = 'Mode de paiement changé pour ' . $archer . ' : ' . $from . ' → '
                        . (isset($paymentModes[$method]) ? $paymentModes[$method] : $method) . ', '
                        . registrarc_format_montant($amount) . ' € encaissés.';
                }

                $reportPayment(registrarc_change_free_payment($TourId, $engagementId, $method, 'liste'), $okMessage);
            } else {
                $reportPayment(registrarc_cancel_payments($TourId, [$engagementId], 'liste'), 'Paiement supprimé : cet engagement est maintenant non payé et plus pointé au greffe.');
            }
        }

        $redirect();
    }

    if (isset($_POST['save_archer_info']) && isset($_POST['engagement_id'])) {
        $saved = registrarc_set_archer_note($TourId, $_POST['engagement_id'], isset($_POST['note']) ? $_POST['note'] : '');

        $setMessage($saved ? 'Note enregistrée.' : "Erreur : impossible d'enregistrer la note." . registrarc_storage_error_suffix(), $saved ? 'success' : 'error');
        $redirect();
    }

    // Vue par archer : présenté au greffe pour un départ (croix rouge / coche verte)
    if (isset($_POST['toggle_checkin'])) {
        if (!registrarc_toggle_checkin($TourId, $_POST['toggle_checkin'])) {
            $setMessage("Erreur : impossible d'enregistrer le passage au greffe." . registrarc_storage_error_suffix(), 'error');
        }

        $redirect();
    }

    // Signalement « absent » fait depuis le Kiosk : retiré depuis la liste (menu Actions,
    // « Présent : retirer l'absence », ou badge ABSENT)
    if (isset($_POST['clear_absent'])) {
        $presentId = intval($_POST['clear_absent']);
        $present = registrarc_load_engagements($TourId);

        if (!registrarc_set_absent($TourId, [$presentId], false)) {
            $setMessage("Erreur : impossible de retirer le signalement." . registrarc_storage_error_suffix(), 'error');
        } elseif (isset($present[$presentId])) {
            $setMessage(trim($present[$presentId]['nom'] . ' ' . $present[$presentId]['prenom']) . ' est présent : signalement « absent » retiré.', 'success');
        }

        $redirect();
    }

    // Bandeau « Signalés absents » : un clic sur l'archer vaut prise en compte par le
    // greffe ; il quitte le bandeau mais reste signalé absent
    if (isset($_POST['ack_absent'])) {
        if (!registrarc_ack_absent($TourId, [intval($_POST['ack_absent'])])) {
            $setMessage("Erreur : impossible d'enregistrer la prise en compte de l'absence." . registrarc_storage_error_suffix(), 'error');
        }

        $redirect();
    }
}

// ---------------------------------------------------------------------------
// Engagements et montants (calcul commun à toutes les pages)
// ---------------------------------------------------------------------------
$engagementsData = [];

foreach (registrarc_load_engagements($TourId) as $engagement) {
    $engagementsData[] = [
        'engagement_id'        => $engagement['engagement_id'],
        'key'                  => registrarc_registration_key(
            $engagement['licence'],
            $engagement['categorie'],
            $engagement['session'],
            $engagement['target'],
            $engagement['letter']
        ),
        'licence'              => $engagement['licence'],
        'nom'                  => $engagement['nom'],
        'prenom'               => $engagement['prenom'],
        'categorie'            => $engagement['categorie'],
        'age_class'            => $engagement['age_class'],
        'class_code'           => $engagement['class_code'],
        'is_upgraded'          => $engagement['is_upgraded'],
        'club'                 => $engagement['club'],
        'country_code'         => $engagement['country_code'],
        'session'              => $engagement['session'],
        'target'               => $engagement['target'],
        'letter'               => $engagement['letter'],
        'target_no'            => $engagement['target_no'],
        'target_label'         => $engagement['target_label'],
        'target_is_unassigned' => $engagement['target_is_unassigned'],
        'score'                => $engagement['score'],
        'hits'                 => $engagement['hits'],
        'payment_status'       => $engagement['is_paid'] ? 1 : 0,
        'payment_method'       => $engagement['payment_method'],
        'receipt_required'     => $engagement['receipt_required'],
        'numero_engagement'    => $engagement['numero'],
        'montant_base'         => $engagement['amount_due'],
        'montant'              => $engagement['amount'],
        // Montant encaissé (caisse) : décide Rembourser, Annuler et Changer le mode
        'paid_amount'          => $engagement['is_paid'] ? registrarc_paid_amount($engagement) : 0.0,
        'tarif_rule_label'     => registrarc_engagement_special_label($engagement),
        'state'                => $engagement['state'],
        'is_free'              => registrarc_nothing_due($engagement['amount_due']),
        'note'                 => $engagement['note'],
        'checked_in'           => $engagement['checked_in'],
        'checked_in_by'        => $engagement['checked_in_by'],
        'absent'               => $engagement['absent'],
        'absent_by'            => $engagement['absent_by'],
        'absent_seen'          => $engagement['absent_seen'],
        // Supprimé d'I@nseo, gardé pour son paiement
        'removed'              => !empty($engagement['removed']),
        'EnIndClEvent'         => $engagement['EnIndClEvent'],
        'EnTeamClEvent'        => $engagement['EnTeamClEvent'],
        'EnIndFEvent'          => $engagement['EnIndFEvent'],
        'EnTeamFEvent'         => $engagement['EnTeamFEvent'],
        'EnTeamMixEvent'       => $engagement['EnTeamMixEvent'],
        'deposit_id'           => $engagement['deposit_id'],
        'refund_method'        => isset($engagement['payment']['refund_method']) ? (string)$engagement['payment']['refund_method'] : '',
        'refund_reason'        => isset($engagement['payment']['refund_reason']) ? (string)$engagement['payment']['refund_reason'] : '',
        // Ordre du tri par statut : non payé, gratuit ou remboursé, payé
        'status_rank'          => $engagement['is_paid'] ? 2 : ($engagement['state'] === 'due' ? 0 : 1),
    ];
}

// Reçus demandés (au paiement ou depuis le Kiosk), regroupés par archer : le bouton
// « Reçu demandé » ouvre une seule facture pour tous ses départs en attente de reçu ;
// l'émettre efface la demande (registrarc_mark_receipts_issued())
$receiptKey = function (array $e) {
    return $e['licence'] !== '' ? 'L' . strtoupper($e['licence']) : 'E' . $e['engagement_id'];
};
$pendingReceiptIds = [];

foreach ($engagementsData as $e) {
    if ($e['state'] === 'paid' && !empty($e['receipt_required'])) {
        $pendingReceiptIds[$receiptKey($e)][] = intval($e['engagement_id']);
    }
}

// ---------------------------------------------------------------------------
// Listes filtres
// ---------------------------------------------------------------------------
$clubs = [];
$categories = [];
$sessions = [];

foreach ($engagementsData as $e) {
    // Clubs repérés par leur numéro de structure (CoCode), libellé pour l'affichage
    $clubCode = trim((string)$e['country_code']);

    if ($clubCode !== '' && !isset($clubs[$clubCode])) {
        $clubs[$clubCode] = trim((string)$e['club']) !== '' ? trim((string)$e['club']) : $clubCode;
    }

    if (!empty($e['categorie'])) {
        $categories[$e['categorie']] = true;
    }

    if ($e['session'] !== '') {
        $sessions[$e['session']] = true;
    }
}

// Par libellé, puis par numéro (deux structures peuvent avoir le même libellé)
uksort($clubs, function ($a, $b) use ($clubs) {
    return strnatcasecmp($clubs[$a], $clubs[$b]) ?: strcmp((string)$a, (string)$b);
});

// Filtre Club : un numéro de structure. Un ancien filtre gardé en session
// (libellé du club, versions précédentes) est converti, sinon remis à « Tous les clubs »
$filters['club'] = is_string($filters['club']) ? trim($filters['club']) : 'all';

if ($filters['club'] !== 'all' && !isset($clubs[$filters['club']])) {
    $byLabel = array_keys($clubs, $filters['club'], true);
    $filters['club'] = count($byLabel) === 1 ? (string)$byLabel[0] : 'all';
    $_SESSION[$filtersKey]['club'] = $filters['club'];
}

$categories = array_keys($categories);
sort($categories, SORT_NATURAL | SORT_FLAG_CASE);

$sessions = array_keys($sessions);
sort($sessions, SORT_NUMERIC);

// Envoi par e-mail (menu Actions) : adresse connue, feuille de marque complète, facture déjà émise
$mailInfo = $canWrite ? registrarc_mail_list_info($TourId, registrarc_load_engagements($TourId)) : [];

// ---------------------------------------------------------------------------
// Filtrage affiché
// ---------------------------------------------------------------------------
$displayEngagements = [];
// « ; » sépare plusieurs recherches : un engagement est affiché s'il correspond à l'une d'elles
$searchTerms = array_values(array_filter(array_map('trim', explode(';', mb_strtolower($filters['search']))), 'strlen'));

foreach ($engagementsData as $e) {
    if ($filters['club'] !== 'all' && trim((string)$e['country_code']) !== $filters['club']) {
        continue;
    }

    if ($filters['category'] !== 'all' && $filters['category'] !== '' && stripos((string)$e['categorie'], $filters['category']) === false) {
        continue;
    }

    $stateFilters = ['paid' => 'paid', 'unpaid' => 'due', 'free' => 'free', 'refunded' => 'refunded'];

    if (isset($stateFilters[$filters['payment']]) && $e['state'] !== $stateFilters[$filters['payment']]) {
        continue;
    }

    // Statut « Absents » : archers signalés absents (Kiosk) et engagements payés
    // mais supprimés d'I@nseo. Ces derniers ne sont affichés qu'avec ce statut.
    if ($filters['payment'] === 'absent') {
        if (!$e['removed'] && ($e['absent'] === '' || $e['checked_in'] !== '')) {
            continue;
        }
    } elseif ($e['removed']) {
        continue;
    }

    if ($filters['session'] !== 'all' && (string)$e['session'] !== (string)$filters['session']) {
        continue;
    }

    if (!empty($searchTerms)) {
        $haystack = mb_strtolower(
            $e['licence'] . ' ' .
            $e['nom'] . ' ' .
            $e['prenom'] . ' ' .
            $e['club'] . ' ' .
            $e['country_code'] . ' ' .
            $e['categorie']
        );
        $found = false;

        foreach ($searchTerms as $term) {
            if (strpos($haystack, $term) !== false) {
                $found = true;
                break;
            }
        }

        if (!$found) {
            continue;
        }
    }

    $displayEngagements[] = $e;
}

// ---------------------------------------------------------------------------
// Tri
// ---------------------------------------------------------------------------
usort($displayEngagements, function($a, $b) use ($sortColumn, $sortDirection) {
    $dir = ($sortDirection === 'desc') ? -1 : 1;

    switch ($sortColumn) {
        case 'engagement':
            return $dir * ($a['numero_engagement'] <=> $b['numero_engagement']);

        case 'licence':
            return $dir * strcmp($a['licence'], $b['licence']);

        case 'nom':
            return $dir * strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom']));

        case 'prenom':
            return $dir * strcmp(mb_strtolower($a['prenom']), mb_strtolower($b['prenom']));

        case 'club':
            return $dir * strcmp(mb_strtolower((string)$a['club']), mb_strtolower((string)$b['club']));

        case 'categorie':
            return $dir * strcmp(mb_strtolower((string)$a['categorie']), mb_strtolower((string)$b['categorie']));

        case 'depart':
            return $dir * strcmp((string)$a['session'], (string)$b['session']);

        case 'cible':
            return $dir * strcmp((string)$a['target_no'], (string)$b['target_no']);

        case 'tarif':
            return $dir * strcmp(mb_strtolower((string)$a['tarif_rule_label']), mb_strtolower((string)$b['tarif_rule_label']));

        case 'montant':
            return $dir * ($a['montant'] <=> $b['montant']);

        case 'statut':
            return $dir * ($a['status_rank'] <=> $b['status_rank']);

        case 'paiement':
            return $dir * strcmp((string)$a['payment_method'], (string)$b['payment_method']);

        default:
            return $dir * strcmp(mb_strtolower($a['nom']), mb_strtolower($b['nom']));
    }
});

// ---------------------------------------------------------------------------
// Vue par archer : une ligne par licence, une colonne par départ. Un archer est
// affiché si l'un de ses engagements passe les filtres ; ses colonnes montrent
// tous ses départs.
// ---------------------------------------------------------------------------
$displayArchers = [];

if ($filters['view'] === 'archer') {
    $archerKey = function (array $e) {
        return $e['licence'] !== '' ? 'L' . strtoupper($e['licence']) : 'E' . $e['engagement_id'];
    };

    $allByArcher = [];

    // Engagements supprimés d'I@nseo : plus personne à pointer, absents de cette vue
    foreach ($engagementsData as $e) {
        if (!$e['removed']) {
            $allByArcher[$archerKey($e)][] = $e;
        }
    }

    // Ordre du tri choisi : celui du premier engagement affiché de l'archer
    foreach ($displayEngagements as $e) {
        $key = $archerKey($e);

        if ($e['removed'] || isset($displayArchers[$key])) {
            continue;
        }

        $bySession = [];
        $categoriesOfArcher = [];

        // Une catégorie par valeur distincte, gardée avec un engagement surclassé s'il y en a un
        foreach ($allByArcher[$key] as $item) {
            $bySession[(string)$item['session']][] = $item;

            if (!isset($categoriesOfArcher[$item['categorie']]) || (!empty($item['is_upgraded']) && empty($categoriesOfArcher[$item['categorie']]['is_upgraded']))) {
                $categoriesOfArcher[$item['categorie']] = $item;
            }
        }

        $displayArchers[$key] = [
            'archer' => $e,
            'categories' => array_values($categoriesOfArcher),
            'sessions' => $bySession,
        ];
    }

    $archerTargetFaces = registrarc_load_target_faces($TourId);
}

// ---------------------------------------------------------------------------
// Affichage
// ---------------------------------------------------------------------------
$PAGE_TITLE = "RegistrArc - Paiements des engagements";
$IncludeJquery = true;
include('Common/Templates/head.php');
?>

<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/index.css'); ?>">
<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/mail.css'); ?>">

<?php
// Lien de tri d'une colonne
$sortLink = function ($key, $label) use ($sortColumn, $sortDirection) {
    $dir = ($sortColumn == $key && $sortDirection == 'asc') ? 'desc' : 'asc';
    $arrow = $sortColumn == $key ? ($sortDirection == 'asc' ? ' ▲' : ' ▼') : '';

    return '<a href="?' . htmlspecialchars(http_build_query(array_merge($_GET, ['sort' => $key, 'dir' => $dir]))) . '">' . htmlspecialchars($label) . $arrow . '</a>';
};

// Catégorie, en rouge si l'archer est surclassé (EnAgeClass différente de EnClass), comme dans le kiosque
$categoryHtml = function (array $e) {
    $html = htmlspecialchars($e['categorie']);

    if (empty($e['is_upgraded'])) {
        return $html;
    }

    return '<span class="is-upgraded" title="' . htmlspecialchars('Surclassé : ' . $e['age_class'] . ' > ' . $e['class_code']) . '">' . $html . '</span>';
};
?>

<div class="registrarc-container">
    <div class="registrarc-header">
        <div>
            <div class="registrarc-header-title">Gestion des engagements</div>
            <div class="registrarc-header-sub"><?php echo htmlspecialchars($tournamentName ?: "RegistrArc, le module de greffe pour I@nseo"); ?></div>
        </div>

        <div class="header-actions">
            <a href="update.php" id="registrarcUpdateBtn" class="btn-update" hidden>⬆ Mise à jour</a>
            <a href="dashboard.php">Tableau de bord</a>
            <a href="kiosk.php">Kiosk</a>
            <a href="config_tarifs.php">⚙ Paramètres</a>
            <a href="aide.php">? Aide</a>
        </div>
    </div>

    <?php if ($isClosed): ?>
        <div class="alert alert-info">
            <strong>Concours clôturé :</strong> la liste est en lecture seule. Il peut être rouvert depuis le <a href="dashboard.php">tableau de bord</a>.
        </div>
    <?php endif; ?>

    <?php if (!$dataDirStatus['ok']): ?>
        <div class="alert alert-warning">
            <strong>Attention :</strong>
            <?php echo htmlspecialchars($dataDirStatus['message']); ?><br>
            Les paiements ne pourront pas être enregistrés tant que ce problème n'est pas corrigé.<br>
            Dossier concerné :
            <span class="storage-path"><?php echo htmlspecialchars($dataDirStatus['path']); ?></span><br>
            Commande Ubuntu possible :
            <span class="storage-path">mkdir -p Modules/Custom/RegistrArc/data && chmod 775 Modules/Custom/RegistrArc/data</span>
        </div>
    <?php endif; ?>

    <?php if (isset($_SESSION['RegistrArc_payment_message'])): ?>
        <?php
        $type = isset($_SESSION['RegistrArc_message_type']) ? $_SESSION['RegistrArc_message_type'] : 'success';
        $msg = $_SESSION['RegistrArc_payment_message'];
        unset($_SESSION['RegistrArc_payment_message'], $_SESSION['RegistrArc_message_type']);
        ?>
        <div class="alert alert-<?php echo htmlspecialchars($type); ?>">
            <?php echo htmlspecialchars($msg); ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-title">Filtres</div>

        <form method="GET" id="filterForm">
            <div class="filters-row">
                <div class="filter-group">
                    <label for="club_filter">Club</label>
                    <select name="club_filter" id="club_filter">
                        <!-- Liste personnalisable (Chrome, Edge) : le club choisi s'affiche avec son numéro en petit -->
                        <button type="button"><selectedcontent></selectedcontent></button>
                        <option value="all">Tous les clubs</option>
                        <?php foreach ($clubs as $clubCode => $clubName): ?>
                            <option value="<?php echo htmlspecialchars((string)$clubCode); ?>" <?php echo ($filters['club'] === (string)$clubCode ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($clubName); ?> <span class="club-code"><?php echo htmlspecialchars((string)$clubCode); ?></span>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="category_filter">Catégorie</label>
                    <select name="category_filter" id="category_filter">
                        <option value="all">Toutes catégories</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo ($filters['category'] === $cat ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($cat); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="session_filter">Départ</label>
                    <select name="session_filter" id="session_filter">
                        <option value="all">Tous les départs</option>
                        <?php foreach ($sessions as $sess): ?>
                            <option value="<?php echo htmlspecialchars($sess); ?>" <?php echo ($filters['session'] === (string)$sess ? 'selected' : ''); ?>>
                                Départ <?php echo htmlspecialchars($sess); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="payment_filter">Statut paiement</label>
                    <select name="payment_filter" id="payment_filter">
                        <option value="all" <?php echo ($filters['payment'] === 'all') ? 'selected' : ''; ?>>Tous</option>
                        <option value="paid" <?php echo ($filters['payment'] === 'paid') ? 'selected' : ''; ?>>Payés</option>
                        <option value="unpaid" <?php echo ($filters['payment'] === 'unpaid') ? 'selected' : ''; ?>>Non payés</option>
                        <option value="free" <?php echo ($filters['payment'] === 'free') ? 'selected' : ''; ?>>Gratuits</option>
                        <option value="refunded" <?php echo ($filters['payment'] === 'refunded') ? 'selected' : ''; ?>>Remboursés</option>
                        <option value="absent" <?php echo ($filters['payment'] === 'absent') ? 'selected' : ''; ?>>Absents</option>
                    </select>
                </div>

                <div class="filter-group">
                    <label for="search">Recherche</label>
                    <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($filters['search']); ?>" placeholder="Licence, nom, prénom, club..." autocomplete="off">
                </div>

                <div class="filter-actions">
                    <a href="?reset=1" id="filterReset" class="btn-reset" title="Réinitialiser les filtres" aria-label="Réinitialiser les filtres">✕</a>
                </div>
            </div>
        </form>
    </div>

    <div class="card">
        <!-- À gauche : titre et barre d'action ; à droite : choix de la vue (à la hauteur du titre), l'opérateur dessous -->
        <div class="actions-layout">
        <div class="actions-main">
        <div class="card-title">Actions sur les engagements sélectionnés</div>

        <form method="POST" id="bulkForm">
            <?php echo registrarc_form_fields($TourId); ?>
            <input type="hidden" name="create_cheque_group_after_payment" id="create_cheque_group_after_payment" value="0">

            <div class="filters-row bulk-row">
                <div class="filter-group">
                    <label for="bulk_payment_method">Mode de paiement</label>
                    <select name="bulk_payment_method" id="bulk_payment_method">
                        <?php foreach ($paymentModes as $code => $label): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>"<?php echo registrarc_is_free_method($code) ? ' data-free="1"' : ''; ?>>
                                <?php echo htmlspecialchars($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="filter-actions bulk-actions">
                    <!-- Nombre d'engagements cochés : affiché une seule fois, pour garder la barre compacte -->
                    <span class="bulk-count" id="bulkCount" hidden></span>

                    <?php if ($canWrite): ?>
                        <!-- Valider, Supprimer le paiement, Rembourser : actifs à partir de 2 engagements cochés (un seul : boutons de la ligne) -->
                        <button type="submit" name="bulk_action" value="validate" class="btn-success" data-bulk-min="2" data-title="Valider le paiement des engagements cochés" disabled onclick="return confirmBulkAction('validate');">Valider</button>
                        <button type="submit" name="bulk_action" value="unvalidate" class="btn-danger" data-bulk-min="2" data-title="Supprimer le paiement des engagements cochés" disabled onclick="return confirmBulkAction('unvalidate');">Supprimer le paiement</button>
                        <button type="button" class="btn-ghost" data-bulk-min="2" data-title="Rembourser les engagements cochés" disabled onclick="return openBulkRefundDialog();">Rembourser</button>
                    <?php endif; ?>

                    <button type="button" id="bulk_invoice_btn" class="btn-invoice bulk-invoice-button" onclick="return factureGroupePrompt();">Facture groupée</button>

                    <?php // Sélection : un seul e-mail, à une seule adresse (fenêtre de registrarc_render_mail_bulk_dialog()) ; affiché à partir de 2 engagements cochés, comme Facture groupée ?>
                    <?php if ($canWrite): ?>
                        <button type="button" class="btn-invoice bulk-mail-button" style="display:none" title="Envoyer par e-mail les engagements cochés" aria-label="Envoyer par e-mail les engagements cochés" onclick="return openMailBulk();"><span class="bulk-mail-icon" aria-hidden="true"></span><?php echo registrarc_mail_preview_badge(); ?></button>
                    <?php endif; ?>
                </div>

                <div class="filter-actions bulk-tools">
                    <button type="button" class="btn-cheque" onclick="return openChequeDeposit();">Remise de chèque</button>
                    <!-- Feuille d'accueil du greffe en PDF (accueil.php) : départ choisi dans le filtre Départ, ou tous -->
                    <button type="button" class="btn-print-list" title="Feuille d'accueil du greffe (PDF) : le départ choisi dans le filtre Départ, ou tous les départs" onclick="return printGreffeList();">Accueil greffe</button>
                </div>
            </div>

        </form>
        </div>

        <div class="actions-side">
            <!-- Vue de la liste : rattachée au formulaire des filtres (recherche en direct) -->
            <div class="view-switch" role="radiogroup" aria-label="Vue de la liste">
                <label><input type="radio" name="view" value="engagement" form="filterForm" <?php echo $filters['view'] === 'engagement' ? 'checked' : ''; ?>><span>Par engagement</span></label>
                <label><input type="radio" name="view" value="archer" form="filterForm" <?php echo $filters['view'] === 'archer' ? 'checked' : ''; ?>><span>Par archer</span></label>
                <label title="Feuilles de marque"><input type="radio" name="view" value="fdm" form="filterForm" <?php echo $filters['view'] === 'fdm' ? 'checked' : ''; ?>><span>FdM</span></label>
            </div>

            <?php if ($canWrite): ?>
                <div class="filter-group operator-field">
                    <label for="operatorName">Opérateur</label>
                    <input type="text" id="operatorName" placeholder="Votre prénom" maxlength="40" autocomplete="off">
                </div>
            <?php endif; ?>
        </div>
        </div>

        <?php if ($canWrite): ?>
        <!-- Pointage au greffe (vue par archer) : les boutons ✕ / ✓ de la liste envoient ce formulaire -->
        <form method="POST" id="checkinForm" hidden>
            <?php echo registrarc_form_fields($TourId); ?>
        </form>
        <?php endif; ?>
    </div>

    <?php
    $total = 0;
    $displayCount = count($displayEngagements);

    foreach ($displayEngagements as $e) {
        $total += $e['montant'];
    }

    $statusClasses = ['paid' => 'status-paid', 'due' => 'status-unpaid', 'free' => 'status-free', 'refunded' => 'status-refunded'];

    // Archers signalés absents depuis le Kiosk : tous, quels que soient les
    // filtres, le plus récent en premier ; sauf ceux que le greffe a déjà pris en
    // compte (clic dans le bandeau), qui restent signalés absents dans la liste
    $absentEngagements = array_values(array_filter($engagementsData, function ($e) {
        return !$e['removed'] && $e['absent'] !== '' && $e['checked_in'] === '' && empty($e['absent_seen']);
    }));

    usort($absentEngagements, function ($a, $b) {
        return strcmp($b['absent'], $a['absent']);
    });
    ?>

    <!-- Remplacé pendant la recherche en direct (assets/js/index.js) -->
    <div id="engagementsList">
    <?php if (!empty($absentEngagements)): ?>
        <!-- Un bouton par archer signalé absent : un clic l'affiche dans la liste et,
             avec le droit d'écriture, le retire du bandeau (pris en compte par le greffe) -->
        <div class="absent-strip" role="region" aria-label="Archers signalés absents">
            <span class="absent-strip-title">Signalés absents</span>
            <?php foreach ($absentEngagements as $e): ?>
                <?php
                $absentName = trim($e['nom'] . ' ' . $e['prenom']);
                $absentTarget = !empty($e['target_is_unassigned']) ? 'Sans cible' : 'Cible ' . $e['target_label'];
                ?>
                <button type="button" class="absent-chip" data-id="<?php echo intval($e['engagement_id']); ?>" data-search="<?php echo htmlspecialchars($e['licence'] !== '' ? $e['licence'] : $absentName); ?>" title="<?php echo htmlspecialchars('Signalé absent le ' . date('d/m à H:i', strtotime($e['absent'])) . ($e['absent_by'] !== '' ? ' par ' . $e['absent_by'] : '') . ($e['session'] !== '' ? ', départ ' . $e['session'] : '') . ($canWrite ? ' : cliquer pour l\'afficher dans la liste et le retirer du bandeau (il reste signalé absent)' : ' : cliquer pour l\'afficher dans la liste')); ?>">
                    <span class="beacon" aria-hidden="true"></span>
                    <span class="absent-chip-label">ABSENT</span>
                    <span class="absent-chip-name is-struck"><?php echo htmlspecialchars($absentName); ?></span>
                    <span class="absent-chip-target num"><?php echo htmlspecialchars($absentTarget); ?></span>
                </button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($filters['view'] === 'fdm'): ?>
        <?php
        // Feuilles de marque : une ligne par départ d'un archer ; la feuille est
        // imprimée par fdm.php (dessin I@nseo, flèches saisies, totaux et cumul)
        $fdmPrintable = 0;
        // Pas de feuille de marque pour un engagement supprimé d'I@nseo
        $fdmEngagements = array_values(array_filter($displayEngagements, function ($e) {
            return !$e['removed'];
        }));

        foreach ($fdmEngagements as $e) {
            $fdmPrintable += $e['session'] !== '' ? 1 : 0;
        }
        ?>
        <div class="fdm-bar">
            <button type="button" class="btn-primary" id="fdmPrintSelected" disabled>Imprimer les feuilles cochées</button>
            <span class="fdm-help">Feuille de marque avec les flèches saisies dans I@nseo, le total de chaque volée et le cumul. Cochez un ou plusieurs archers : leurs feuilles sont réunies dans un seul PDF.</span>
        </div>

        <div class="table-wrapper">
            <div class="table-responsive">
                <table class="fdm-view">
                    <thead>
                        <tr>
                            <th class="col-check">
                                <input type="checkbox" id="fdmSelectAll" title="Tout sélectionner" <?php echo $fdmPrintable ? '' : 'disabled'; ?>>
                            </th>
                            <th><?php echo $sortLink('licence', 'Licence'); ?></th>
                            <th><?php echo $sortLink('nom', 'Nom'); ?></th>
                            <th><?php echo $sortLink('prenom', 'Prénom'); ?></th>
                            <th><?php echo $sortLink('club', 'Club'); ?></th>
                            <th><?php echo $sortLink('categorie', 'Catégorie'); ?></th>
                            <th><?php echo $sortLink('depart', 'Départ'); ?></th>
                            <th><?php echo $sortLink('cible', 'Cible'); ?></th>
                            <th style="text-align:right;">Score saisi</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($fdmEngagements as $e): ?>
                            <?php $printable = $e['session'] !== ''; ?>
                            <tr>
                                <td class="col-check">
                                    <input type="checkbox" class="fdm-checkbox" value="<?php echo intval($e['engagement_id']); ?>" <?php echo $printable ? '' : 'disabled title="Archer sans départ : pas de feuille de marque"'; ?>>
                                </td>
                                <td class="num"><?php echo htmlspecialchars($e['licence']); ?></td>
                                <td><strong><?php echo htmlspecialchars($e['nom']); ?></strong></td>
                                <td><?php echo htmlspecialchars($e['prenom']); ?></td>
                                <td><?php echo htmlspecialchars($e['club']); ?></td>
                                <td><?php echo $categoryHtml($e); ?></td>
                                <td><?php echo $printable ? 'Départ ' . htmlspecialchars($e['session']) : '—'; ?></td>
                                <td class="<?php echo !empty($e['target_is_unassigned']) ? 'target-unassigned' : ''; ?>"><?php echo htmlspecialchars($e['target_label']); ?></td>
                                <td class="num" style="text-align:right;">
                                    <?php if ($e['hits'] > 0): ?>
                                        <strong><?php echo intval($e['score']); ?></strong> <span class="fdm-hits">(<?php echo intval($e['hits']); ?> flèches)</span>
                                    <?php else: ?>
                                        <span class="fdm-hits">pas encore saisi</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($printable): ?>
                                        <a class="btn-small" href="fdm.php?ids=<?php echo intval($e['engagement_id']); ?>" target="_blank" rel="noopener">Imprimer</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (empty($fdmEngagements)): ?>
                            <tr>
                                <td colspan="10" style="text-align:center;padding:20px;color:var(--muted);">Aucun engagement trouvé.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="summary-footer num">
            <div>Feuilles affichées : <strong><?php echo intval($fdmPrintable); ?></strong></div>
        </div>
    <?php elseif ($filters['view'] === 'archer'): ?>
        <?php
        // Colonnes : les départs du concours (et « Sans départ » s'il y en a)
        $archerSessions = $sessions;

        foreach ($engagementsData as $e) {
            if ($e['session'] === '') {
                $archerSessions[] = '';
                break;
            }
        }

        // Reste à passer au greffe, par départ, parmi les archers affichés :
        // archers attendus sur le départ / archers pas encore pointés
        $sessionExpected = array_fill_keys(array_map('strval', $archerSessions), 0);
        $sessionRemaining = $sessionExpected;

        foreach ($displayArchers as $row) {
            foreach ($row['sessions'] as $sess => $items) {
                if (!isset($sessionExpected[(string)$sess])) {
                    continue;
                }

                $sessionExpected[(string)$sess]++;

                foreach ($items as $item) {
                    if ($item['checked_in'] === '') {
                        $sessionRemaining[(string)$sess]++;
                        break;
                    }
                }
            }
        }
        ?>

        <div class="table-wrapper">
            <div class="table-responsive">
                <table class="archer-view">
                    <thead>
                        <tr>
                            <th><?php echo $sortLink('licence', 'Licence'); ?></th>
                            <th><?php echo $sortLink('nom', 'Nom'); ?></th>
                            <th><?php echo $sortLink('prenom', 'Prénom'); ?></th>
                            <th><?php echo $sortLink('club', 'Club'); ?></th>
                            <th><?php echo $sortLink('categorie', 'Catégorie'); ?></th>
                            <?php foreach ($archerSessions as $sess): ?>
                                <?php
                                $expected = $sessionExpected[(string)$sess];
                                $remaining = $sessionRemaining[(string)$sess];
                                ?>
                                <th class="col-session">
                                    <?php echo $sess !== '' ? 'Départ ' . htmlspecialchars($sess) : 'Sans départ'; ?>
                                    <?php if ($expected > 0): ?>
                                        <?php if ($remaining > 0): ?>
                                            <span class="session-left num" title="<?php echo intval($remaining); ?> archer(s) à passer au greffe sur <?php echo intval($expected); ?> attendu(s)"><?php echo intval($remaining); ?>/<?php echo intval($expected); ?></span>
                                        <?php else: ?>
                                            <span class="session-left is-complete num" title="Les <?php echo intval($expected); ?> archer(s) attendu(s) sont passés au greffe">✓ <?php echo intval($expected); ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($displayArchers as $row): ?>
                            <?php
                            $a = $row['archer'];
                            // Signalé absent sur tous ses départs : nom et prénom barrés
                            $allAbsent = true;

                            foreach ($row['sessions'] as $items) {
                                foreach ($items as $item) {
                                    if ($item['absent'] === '' || $item['checked_in'] !== '') {
                                        $allAbsent = false;
                                    }
                                }
                            }

                            $struck = $allAbsent ? ' class="is-struck"' : '';
                            ?>
                            <tr>
                                <td class="num"><?php echo htmlspecialchars($a['licence']); ?></td>
                                <td<?php echo $struck; ?>><strong><?php echo htmlspecialchars($a['nom']); ?></strong></td>
                                <td<?php echo $struck; ?>><?php echo htmlspecialchars($a['prenom']); ?></td>
                                <td><?php echo htmlspecialchars($a['club']); ?></td>
                                <td><?php echo implode(', ', array_map($categoryHtml, $row['categories'])); ?></td>
                                <?php foreach ($archerSessions as $sess): ?>
                                    <td class="col-session">
                                        <?php if (empty($row['sessions'][(string)$sess])): ?>
                                            <span class="checkin-none" title="Pas inscrit sur ce départ">-</span>
                                        <?php else: ?>
                                            <?php foreach ($row['sessions'][(string)$sess] as $item): ?>
                                                <?php
                                                $done = $item['checked_in'] !== '';
                                                $face = isset($archerTargetFaces[$item['engagement_id']]) ? $archerTargetFaces[$item['engagement_id']] : null;
                                                $faceLabel = registrarc_target_face_label($face);
                                                $faceNotDefault = $faceLabel !== '' && empty($face['is_default']);
                                                // Signalé absent depuis le Kiosk : girophare au lieu de la croix ;
                                                // le pointer (il est finalement arrivé) retire le signalement
                                                $isAbsent = !$done && $item['absent'] !== '';
                                                $checkinTitle = $done
                                                    ? 'Passé au greffe le ' . date('d/m à H:i', strtotime($item['checked_in'])) . ($item['checked_in_by'] !== '' ? ' (' . $item['checked_in_by'] . ')' : '')
                                                    : ($isAbsent
                                                        ? 'Signalé absent le ' . date('d/m à H:i', strtotime($item['absent'])) . ($item['absent_by'] !== '' ? ' (' . $item['absent_by'] . ')' : '')
                                                        : 'Pas encore passé au greffe');
                                                $checkinClass = $done ? 'is-done' : ($isAbsent ? 'is-absent' : 'is-todo');
                                                $checkinMark = $done ? '✓' : ($isAbsent ? '<span class="beacon" aria-hidden="true"></span>' : '✕');
                                                ?>
                                                <div class="checkin">
                                                    <?php if ($canWrite): ?>
                                                        <button type="submit" form="checkinForm" name="toggle_checkin" value="<?php echo intval($item['engagement_id']); ?>" class="checkin-btn <?php echo $checkinClass; ?>" title="<?php echo htmlspecialchars($checkinTitle . ($done ? ' : cliquer pour annuler' : ($isAbsent ? ' : cliquer quand il arrive pour le pointer' : ' : cliquer pour le pointer'))); ?>" aria-label="<?php echo htmlspecialchars($checkinTitle); ?>"><?php echo $checkinMark; ?></button>
                                                    <?php else: ?>
                                                        <span class="checkin-btn <?php echo $checkinClass; ?>" title="<?php echo htmlspecialchars($checkinTitle); ?>"><?php echo $checkinMark; ?></span>
                                                    <?php endif; ?>

                                                    <?php if ($isAbsent): ?>
                                                        <div class="checkin-info">
                                                            <div class="checkin-absent">ABSENT</div>
                                                            <div class="checkin-target is-struck<?php echo !empty($item['target_is_unassigned']) ? ' target-unassigned' : ''; ?>">
                                                                <?php echo !empty($item['target_is_unassigned']) ? htmlspecialchars($item['target_label']) : 'Cible ' . htmlspecialchars($item['target_label']); ?>
                                                            </div>
                                                        </div>
                                                    <?php endif; ?>

                                                    <?php if ($done): ?>
                                                        <div class="checkin-info">
                                                            <div class="checkin-target<?php echo !empty($item['target_is_unassigned']) ? ' target-unassigned' : ''; ?>">
                                                                <?php echo !empty($item['target_is_unassigned']) ? htmlspecialchars($item['target_label']) : 'Cible ' . htmlspecialchars($item['target_label']); ?>
                                                            </div>
                                                            <?php if ($faceLabel !== ''): ?>
                                                                <!-- Blason, comme dans le kiosque : en rouge s'il n'est pas celui de la catégorie -->
                                                                <div class="checkin-face<?php echo $faceNotDefault ? ' is-not-default' : ''; ?>" title="<?php echo htmlspecialchars('Blason : ' . $faceLabel . ($faceNotDefault ? ' (blason par défaut de la catégorie : ' . $face['default_name'] . ')' : '')); ?>">
                                                                    <?php foreach ($face['faces'] as $faceImage): ?>
                                                                        <?php if ($faceImage['image'] !== ''): ?>
                                                                            <img src="<?php echo htmlspecialchars($faceImage['image']); ?>" alt="" width="20" height="20" loading="lazy">
                                                                        <?php endif; ?>
                                                                    <?php endforeach; ?>
                                                                    <span><?php echo htmlspecialchars($face['name'] !== '' ? $face['name'] . ' · ' . registrarc_target_face_sizes($face) : registrarc_target_face_sizes($face)); ?></span>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (empty($displayArchers)): ?>
                            <tr>
                                <td colspan="<?php echo 5 + count($archerSessions); ?>" style="text-align:center;padding:20px;color:var(--muted);">Aucun archer trouvé.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="summary-footer num">
            <div>Archers affichés : <strong><?php echo count($displayArchers); ?></strong></div>
        </div>
    <?php else: ?>
    <div class="table-wrapper">
        <div class="table-responsive">
            <table class="engagement-view">
                <thead>
                    <tr>
                        <th class="col-check">
                            <input type="checkbox" onclick="toggleSelectAll(this)" title="Tout sélectionner">
                        </th>
                        <th><?php echo $sortLink('engagement', 'Engagement'); ?></th>
                        <th><?php echo $sortLink('licence', 'Licence'); ?></th>
                        <th><?php echo $sortLink('nom', 'Nom'); ?></th>
                        <th><?php echo $sortLink('prenom', 'Prénom'); ?></th>
                        <th><?php echo $sortLink('club', 'Club'); ?></th>
                        <th><?php echo $sortLink('categorie', 'Catégorie'); ?></th>
                        <th><?php echo $sortLink('depart', 'Départ'); ?></th>
                        <th><?php echo $sortLink('cible', 'Cible'); ?></th>
                        <th class="col-tarif"><?php echo $sortLink('tarif', 'Tarif'); ?></th>
                        <th style="text-align:right;"><?php echo $sortLink('montant', 'Montant'); ?></th>
                        <th><?php echo $sortLink('statut', 'Statut'); ?></th>
                        <th><?php echo $sortLink('paiement', 'Paiement / Actions'); ?></th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($displayEngagements as $e): ?>
                        <?php
                        $state = $e['state'];
                        $archerLabel = trim($e['nom'] . ' ' . $e['prenom']);
                        // Signalé absent (Kiosk) : nom et prénom barrés
                        $isAbsentRow = $e['absent'] !== '' && $e['checked_in'] === '';
                        // Nom barré : signalé absent, ou supprimé d'I@nseo (classé dans les absents)
                        $isStruck = $isAbsentRow || $e['removed'];
                        $methodLabel = isset($paymentModes[$e['payment_method']]) ? $paymentModes[$e['payment_method']] : $e['payment_method'];
                        ?>
                        <tr<?php echo $e['removed'] ? ' class="is-removed"' : ''; ?>>
                            <td class="col-check">
                                <input
                                    type="checkbox"
                                    name="engagements[]"
                                    value="<?php echo intval($e['engagement_id']); ?>"
                                    class="engagement-checkbox"
                                    form="bulkForm"
                                    data-refund="<?php echo ($state === 'paid' && registrarc_payment_refundable($e['paid_amount'], $e['payment_method'])) ? htmlspecialchars((string)round((float)$e['paid_amount'], 2)) : ''; ?>"
                                    data-amount="<?php echo htmlspecialchars((string)round((float)$e['montant'], 2)); ?>"
                                    onchange="updateBulkInvoiceButton();"
                                >
                            </td>

                            <td><span class="chip chip-engagement">n° <?php echo intval($e['numero_engagement']); ?></span></td>
                            <td class="num"><?php echo htmlspecialchars($e['licence']); ?></td>
                            <td>
                                <div class="row-name<?php echo $isStruck ? ' is-struck' : ''; ?>"><?php echo htmlspecialchars($e['nom']); ?></div>
                                <?php if ($e['removed']): ?>
                                    <span class="removed-badge" title="Cet archer n'est plus dans les participants d'I@nseo. L'engagement est gardé parce qu'il a été payé : remboursez-le ou supprimez le paiement si besoin.">Absent · supprimé d'I@nseo</span>
                                <?php endif; ?>
                                <?php if ($isAbsentRow): ?>
                                    <?php $absentTitle = 'Signalé absent le ' . date('d/m à H:i', strtotime($e['absent'])) . ($e['absent_by'] !== '' ? ' par ' . $e['absent_by'] : ''); ?>
                                    <?php if ($canWrite): ?>
                                        <button type="submit" form="checkinForm" name="clear_absent" value="<?php echo intval($e['engagement_id']); ?>" class="absent-badge" title="<?php echo htmlspecialchars($absentTitle . ' : cliquer pour retirer le signalement'); ?>" onclick="return confirm(<?php echo htmlspecialchars(json_encode('Retirer le signalement « absent » de ' . $archerLabel . ' ?'), ENT_QUOTES); ?>);"><span class="beacon" aria-hidden="true"></span>ABSENT</button>
                                    <?php else: ?>
                                        <span class="absent-badge" title="<?php echo htmlspecialchars($absentTitle); ?>"><span class="beacon" aria-hidden="true"></span>ABSENT</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if ($e['note'] !== ''): ?>
                                    <div class="row-extra">
                                        <span class="row-note"><?php echo htmlspecialchars($e['note']); ?></span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td<?php echo $isStruck ? ' class="is-struck"' : ''; ?>><?php echo htmlspecialchars($e['prenom']); ?></td>
                            <td><?php echo htmlspecialchars(trim($e['country_code'] . ' - ' . $e['club'])); ?></td>
                            <td>
                                <?php echo $categoryHtml($e); ?>
                            </td>
                            <td><?php echo ($e['session'] !== '') ? 'Départ ' . htmlspecialchars($e['session']) : '—'; ?></td>
                            <td>
                                <?php if (!empty($e['target_is_unassigned'])): ?>
                                    <span class="target-unassigned"><?php echo htmlspecialchars($e['target_label']); ?></span>
                                <?php else: ?>
                                    <?php echo htmlspecialchars($e['target_label']); ?>
                                <?php endif; ?>
                            </td>
                            <!-- Tarif : « Standard », ou le libellé de la règle personnalisée et des ajustements -->
                            <td class="col-tarif">
                                <?php if (!empty($e['tarif_rule_label'])): ?>
                                    <span class="chip chip-rule" title="Prix spécial appliqué"><?php echo htmlspecialchars($e['tarif_rule_label']); ?></span>
                                <?php else: ?>
                                    <span class="tarif-standard">Standard</span>
                                <?php endif; ?>
                            </td>
                            <td class="num" style="text-align:right;"><?php echo registrarc_format_montant($e['montant']); ?> €</td>
                            <td>
                                <span class="<?php echo $statusClasses[$state]; ?>"><?php echo registrarc_state_label($state); ?></span>
                            </td>
                            <td>
                                <?php
                                // Fin de ligne : mode de paiement et Valider (ou le paiement fait, dans un
                                // champ gris), menu Actions (facture, note, rembourser, annuler), puis le tag
                                // Reçu demandé. Le menu ne propose que ce qui est possible pour la ligne.
                                $engagementId = intval($e['engagement_id']);
                                $isPaid = $state === 'paid';
                                $isRefunded = $state === 'refunded';
                                $isDeposited = $e['deposit_id'] !== '';
                                // Payé en mode Gratuit ou à 0 € : rien à rembourser ni à annuler, le menu
                                // ne propose que Facture et Note (sauf engagement supprimé d'I@nseo, qu'on
                                // retire de la liste en supprimant son paiement)
                                // (montant encaissé, celui que la caisse rembourserait ou annulerait)
                                $isFreePayment = $isPaid && !registrarc_payment_refundable($e['paid_amount'], $e['payment_method']);
                                $canRefund = $canWrite && $isPaid && !$isFreePayment;
                                // Annuler (payé) ou Supprimer le paiement (remboursé, ou engagement supprimé d'I@nseo)
                                $hasCancel = $canWrite && ($isRefunded || ($isPaid && (!$isFreePayment || $e['removed'])));
                                $cancelLabel = ($isRefunded || $e['removed']) ? 'Supprimer le paiement' : 'Annuler le paiement';
                                // Paiement gratuit (Gratuit ou 0 €) saisi par erreur : changer de mode,
                                // ou repasser en non payé
                                $canChangeMode = $canWrite && $isFreePayment;
                                $changeFrom = registrarc_is_free_method($e['payment_method']) ? 'Gratuit' : $methodLabel . ' à 0 €';

                                if ($isRefunded) {
                                    $cancelConfirm = 'Supprimer le paiement et le remboursement de ' . $archerLabel . ' ?';
                                    $cancelTitle = "Annule le remboursement et supprime le paiement : l'engagement redevient non payé et n'est plus pointé au greffe";
                                } elseif ($e['removed']) {
                                    $cancelConfirm = 'Supprimer le paiement de ' . $archerLabel . " ? Cet engagement n'est plus dans I@nseo : il disparaîtra de la liste.";
                                    $cancelTitle = "Cet engagement n'est plus dans I@nseo : il disparaîtra de la liste";
                                } else {
                                    $cancelConfirm = 'Annuler le paiement de ' . $archerLabel . ' ? Son pointage au greffe sera aussi retiré.';
                                    $cancelTitle = "L'engagement redevient non payé et n'est plus pointé au greffe";
                                }
                                ?>
                                <div class="payment-actions">
                                    <?php if ($isPaid): ?>
                                        <span class="payment-static">
                                            <span class="payment-method-label"><?php echo htmlspecialchars($methodLabel ?: '—'); ?></span>
                                            <?php if ($isDeposited): ?>
                                                <span class="payment-deposit-label" title="Chèque déposé à la banque">Déposé (<?php echo htmlspecialchars($e['deposit_id']); ?>)</span>
                                            <?php endif; ?>
                                        </span>
                                    <?php elseif ($isRefunded): ?>
                                        <?php
                                        $refundMethod = isset($e['refund_method']) ? $e['refund_method'] : '';
                                        $refundLabel = isset($paymentModes[$refundMethod]) ? $paymentModes[$refundMethod] : $refundMethod;
                                        ?>
                                        <span class="payment-static is-muted"<?php echo $e['refund_reason'] !== '' ? ' title="' . htmlspecialchars('Motif : ' . $e['refund_reason']) . '"' : ''; ?>>
                                            <?php echo htmlspecialchars('Remboursé' . ($refundLabel !== '' ? ' · ' . $refundLabel : '')); ?>
                                        </span>
                                    <?php elseif ($state === 'free'): ?>
                                        <span class="payment-static is-free">Rien à payer</span>
                                    <?php elseif ($canWrite): ?>
                                        <form method="POST" class="payment-slot">
                                            <?php echo registrarc_form_fields($TourId); ?>
                                            <input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>">
                                            <input type="hidden" name="validate_payment" value="validate">

                                            <select name="payment_method" aria-label="Mode de paiement">
                                                <?php foreach ($paymentModes as $code => $label): ?>
                                                    <option value="<?php echo htmlspecialchars($code); ?>"<?php echo registrarc_is_free_method($code) ? ' data-free="1"' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                                <?php endforeach; ?>
                                            </select>

                                            <button type="submit" class="btn-small btn-success" data-archer="<?php echo htmlspecialchars($archerLabel); ?>" data-amount="<?php echo htmlspecialchars(registrarc_format_montant($e['montant'])); ?>" onclick="return confirmRowPayment(this);">Valider</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="payment-static is-muted">—</span>
                                    <?php endif; ?>

                                    <div class="row-menu">
                                        <button type="button" class="btn-small row-menu-btn" aria-haspopup="true" aria-expanded="false" onclick="toggleRowMenu(this);">
                                            Actions <span aria-hidden="true">▾</span>
                                        </button>

                                        <div class="row-menu-panel" role="menu" hidden>
                                            <button type="button" role="menuitem" class="row-menu-item icon-invoice" onclick="closeRowMenus(); return factureEngagementPrompt('<?php echo $engagementId; ?>');">
                                                Facture
                                            </button>

                                            <?php // Facture et / ou feuille de marque par e-mail : fenêtre de registrarc_render_mail_dialog(), envoi par mail.php ?>
                                            <?php if ($canWrite && !$e['removed'] && isset($mailInfo[$engagementId])): ?>
                                                <button type="button" role="menuitem" class="row-menu-item icon-mail" onclick="closeRowMenus(); return openMailDialog(this);"<?php echo registrarc_mail_button_data($e, $mailInfo[$engagementId], $isPaid || !empty($e['receipt_required']), (string)$e['session'] !== '' && !empty($mailInfo[$engagementId]['fdm_done'])); ?>>
                                                    Envoyer par e-mail… <?php echo registrarc_mail_preview_badge(); ?>
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($canWrite): ?>
                                                <button type="button" role="menuitem" class="row-menu-item icon-note" data-id="<?php echo $engagementId; ?>" data-archer="<?php echo htmlspecialchars($archerLabel); ?>" data-note="<?php echo htmlspecialchars($e['note']); ?>" onclick="closeRowMenus(); openNoteDialog(this);">
                                                    <?php echo $e['note'] !== '' ? 'Modifier la note' : 'Note pour le greffe'; ?>
                                                </button>

                                                <?php // Archer signalé absent (Kiosk) : il est finalement là ; le paiement ne change pas ?>
                                                <?php if ($isAbsentRow): ?>
                                                    <button type="submit" form="checkinForm" name="clear_absent" value="<?php echo $engagementId; ?>" role="menuitem" class="row-menu-item icon-present" onclick="closeRowMenus(); return confirm(<?php echo htmlspecialchars(json_encode($archerLabel . " est présent : retirer le signalement « absent » ? Son paiement ne change pas."), ENT_QUOTES); ?>);">
                                                        Présent : retirer l'absence
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <?php if ($canRefund || $hasCancel || $canChangeMode): ?>
                                                <div class="row-menu-sep" role="separator"></div>
                                            <?php endif; ?>

                                            <?php if ($canChangeMode): ?>
                                                <button type="button" role="menuitem" class="row-menu-item icon-swap" data-id="<?php echo $engagementId; ?>" data-archer="<?php echo htmlspecialchars($archerLabel); ?>" data-where="<?php echo htmlspecialchars('Départ ' . $e['session'] . (!empty($e['target_is_unassigned']) ? ' · sans cible' : ' · cible ' . $e['target_label'])); ?>" data-amount="<?php echo htmlspecialchars(registrarc_format_montant($e['montant_base'])); ?>" data-method="<?php echo htmlspecialchars($e['payment_method']); ?>" data-from="<?php echo htmlspecialchars($changeFrom); ?>" onclick="closeRowMenus(); openChangeModeDialog(this);">
                                                    Changer le mode de paiement…
                                                </button>
                                            <?php endif; ?>

                                            <?php // Rembourser : seulement un paiement supérieur à 0 €, hors mode Gratuit ?>
                                            <?php if ($canRefund): ?>
                                                <button type="button" role="menuitem" class="row-menu-item icon-refund" data-id="<?php echo $engagementId; ?>" data-archer="<?php echo htmlspecialchars($archerLabel); ?>" data-amount="<?php echo htmlspecialchars(registrarc_format_montant($e['paid_amount'])); ?>" onclick="closeRowMenus(); openRefundDialog(this);">
                                                    Rembourser…
                                                </button>
                                            <?php endif; ?>

                                            <?php if ($hasCancel && $isDeposited): ?>
                                                <?php // Chèque déjà déposé à la banque : plus modifiable, seulement remboursable ?>
                                                <span class="row-menu-item icon-cancel is-off" role="menuitem" aria-disabled="true" title="Chèque déjà déposé à la banque : il ne peut plus être annulé, seulement remboursé">
                                                    <?php echo htmlspecialchars($cancelLabel); ?>
                                                    <small>chèque déposé</small>
                                                </span>
                                            <?php elseif ($hasCancel): ?>
                                                <form method="POST" class="row-menu-form">
                                                    <?php echo registrarc_form_fields($TourId); ?>
                                                    <input type="hidden" name="engagement_id" value="<?php echo $engagementId; ?>">
                                                    <input type="hidden" name="validate_payment" value="unvalidate">
                                                    <button type="submit" role="menuitem" class="row-menu-item icon-cancel is-danger" title="<?php echo htmlspecialchars($cancelTitle); ?>" onclick="return confirm(<?php echo htmlspecialchars(json_encode($cancelConfirm), ENT_QUOTES); ?>);">
                                                        <?php echo htmlspecialchars($cancelLabel); ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <?php if ($isPaid && !empty($e['receipt_required'])): ?>
                                        <?php
                                        $receiptIds = isset($pendingReceiptIds[$receiptKey($e)]) ? $pendingReceiptIds[$receiptKey($e)] : [$engagementId];
                                        $receiptTitle = count($receiptIds) > 1
                                            ? 'Reçu demandé : ouvre la facture de ses ' . count($receiptIds) . ' départs en attente de reçu ; l\'émettre efface la demande'
                                            : 'Reçu demandé : ouvre la facture ; l\'émettre efface la demande';
                                        ?>
                                        <button type="button" class="btn-receipt" title="<?php echo htmlspecialchars($receiptTitle); ?>" onclick="return factureEngagementPrompt('<?php echo implode(',', $receiptIds); ?>');">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M6 2.5h12v19l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4-2 1.4z"/><path d="M9 8h6M9 12h6M9 16h3.5"/></svg>
                                            Reçu demandé
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <?php if ($isRefunded && $e['refund_reason'] !== ''): ?>
                                    <span class="refund-reason" title="Motif du remboursement"><?php echo htmlspecialchars($e['refund_reason']); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if ($displayCount === 0): ?>
                        <tr>
                            <td class="col-check"></td>
                            <td colspan="12" style="text-align:center;padding:20px;color:var(--muted);">Aucun engagement trouvé.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>

                <?php if ($displayCount > 0): ?>
                    <tfoot>
                        <tr>
                            <td class="col-check"></td>
                            <?php // Avec une sélection : total des engagements cochés (assets/js/index.js, updateSelectionTotals()) ?>
                            <td colspan="9" style="text-align:right;font-weight:600;"><span class="js-sel-label" data-shown-label="Total affiché :" data-selected-label="Total sélectionné :">Total affiché :</span></td>
                            <td class="num" style="text-align:right;font-weight:600;"><span class="js-sel-amount" data-shown="<?php echo htmlspecialchars((string)registrarc_format_montant($total)); ?>"><?php echo registrarc_format_montant($total); ?></span> €</td>
                            <td colspan="2"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <div class="summary-footer num">
        <div><span class="js-sel-label" data-shown-label="Engagements affichés :" data-selected-label="Engagements sélectionnés :">Engagements affichés :</span> <strong class="js-sel-count" data-shown="<?php echo intval($displayCount); ?>"><?php echo intval($displayCount); ?></strong></div>
        <div><span class="js-sel-label" data-shown-label="Montant total affiché :" data-selected-label="Montant total sélectionné :">Montant total affiché :</span> <strong><span class="js-sel-amount" data-shown="<?php echo htmlspecialchars((string)registrarc_format_montant($total)); ?>"><?php echo registrarc_format_montant($total); ?></span> €</strong></div>
    </div>
    <?php endif; ?>
    </div>
</div>

<?php if ($canWrite): ?>
<dialog class="rg-dialog" id="noteDialog">
    <form method="POST">
        <?php echo registrarc_form_fields($TourId); ?>
        <input type="hidden" name="save_archer_info" value="1">
        <input type="hidden" name="engagement_id" id="noteEngagementId" value="">
        <h3>Note</h3>
        <p class="dialog-sub" id="noteArcher"></p>
        <label>
            Note visible par le greffe
            <textarea name="note" id="noteText" rows="3" maxlength="200" placeholder="Ex. : paiera dimanche, chèque à l'ordre du club…"></textarea>
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn-ghost" onclick="this.closest('dialog').close();">Annuler</button>
            <button type="submit" class="btn-primary">Enregistrer</button>
        </div>
    </form>
</dialog>

<dialog class="rg-dialog" id="refundDialog">
    <form method="POST">
        <?php echo registrarc_form_fields($TourId); ?>
        <!-- Un engagement (bouton de la ligne) ou plusieurs (engagements cochés) : voir openRefundDialog() -->
        <input type="hidden" name="validate_payment" id="refundSingleAction" value="refund">
        <input type="hidden" name="engagement_id" id="refundEngagementId" value="">
        <input type="hidden" name="bulk_action" id="refundBulkAction" value="refund" disabled>
        <h3>Rembourser</h3>
        <p class="dialog-sub" id="refundArcher"></p>
        <p class="dialog-sub" id="refundNote" hidden></p>
        <label>
            Remboursé en
            <select name="refund_method">
                <?php // On ne rembourse pas « en Gratuit » : le mode Gratuit n'est pas proposé ?>
                <?php foreach ($paymentModes as $code => $label): ?>
                    <?php if (!registrarc_is_free_method($code)): ?>
                        <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($label); ?></option>
                    <?php endif; ?>
                <?php endforeach; ?>
            </select>
        </label>
        <label>
            Motif du remboursement (obligatoire)
            <textarea name="refund_reason" id="refundReason" rows="2" maxlength="200" required placeholder="Ex. : blessure, désistement avant le concours, erreur d'inscription…"></textarea>
        </label>
        <div class="dialog-actions">
            <button type="button" class="btn-ghost" onclick="this.closest('dialog').close();">Annuler</button>
            <button type="submit" class="btn-danger">Enregistrer le remboursement</button>
        </div>
    </form>
</dialog>

<?php // Paiement gratuit (Gratuit ou 0 €) saisi par erreur : voir openChangeModeDialog() et registrarc_change_free_payment() ?>
<dialog class="rg-dialog" id="changeModeDialog">
    <form method="POST">
        <?php echo registrarc_form_fields($TourId); ?>
        <input type="hidden" name="validate_payment" value="change_mode">
        <input type="hidden" name="engagement_id" id="changeModeId" value="">
        <h3>Changer le mode de paiement</h3>
        <p class="dialog-sub" id="changeModeArcher"></p>
        <p class="dialog-sub">Validé en <strong id="changeModeFrom">Gratuit</strong>. Tarif de l'archer : <strong id="changeModeTarif"></strong>.</p>
        <label class="mode-choice is-on">
            <input type="radio" name="change_choice" value="paid" checked onchange="syncChangeModeDialog();">
            <span class="mode-choice-body">
                L'archer a payé : nouveau mode
                <select name="change_method" id="changeModeMethod" aria-label="Nouveau mode de paiement">
                    <?php // Pas de mode Gratuit : la correction en sort. Le mode d'un paiement à 0 € reste proposé (tarif réencaissé) ?>
                    <?php foreach ($paymentModes as $code => $label): ?>
                        <?php if (!registrarc_is_free_method($code)): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($label); ?></option>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </select>
                <span class="mode-total"><span>Encaissé</span><span id="changeModeAmount"></span></span>
            </span>
        </label>
        <label class="mode-choice">
            <input type="radio" name="change_choice" value="unpaid" onchange="syncChangeModeDialog();">
            <span class="mode-choice-body">
                Il n'a pas encore payé
                <small>Repasser en « Non payé » : il paiera plus tard, au Kiosk ou à l'ordinateur. Son pointage au greffe est retiré.</small>
            </span>
        </label>
        <p class="mode-caisse" id="changeModeCaisse"></p>
        <div class="dialog-actions">
            <button type="button" class="btn-ghost" onclick="this.closest('dialog').close();">Annuler</button>
            <button type="submit" class="btn-success">Valider le changement</button>
        </div>
    </form>
</dialog>

<?php registrarc_render_mail_dialog($TourId, 'index', registrarc_redirect_params($filters, $sortColumn, $sortDirection)); ?>
<?php registrarc_render_mail_bulk_dialog($TourId, registrarc_redirect_params($filters, $sortColumn, $sortDirection)); ?>
<?php endif; ?>

<script src="<?php echo registrarc_asset_url('assets/js/index.js'); ?>"></script>
<script src="<?php echo registrarc_asset_url('assets/js/mail.js'); ?>"></script>

<?php include('Common/Templates/tail.php'); ?>