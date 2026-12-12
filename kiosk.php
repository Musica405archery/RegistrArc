<?php
// ============================================================================
// RegistrArc - kiosk.php
// Interface mobile simplifiée pour validation des paiements
//
// Objectif :
// - page autonome sans menu Ianseo
// - rendu type application mobile
// - recherche et filtres dans l'entête sticky
// - validation groupée avec notion de reçu sauvegardée dans le JSON
// - places libres de chaque départ (un absent libère sa place) ; carte repliable
//   des cibles restantes par blason (registrarc_session_places)
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');

// Peu de places : à partir de ce nombre de places libres, le départ passe en orange
// et la carte des places détaille les cibles restantes
define('REGISTRARC_KIOSK_FEW_PLACES', 10);

$TourId = registrarc_page_tour_id();

// ---------------------------------------------------------------------------
// Infos tournoi
// ---------------------------------------------------------------------------
$tournament = registrarc_get_tournament_info($TourId);
$organizerClubCode = $tournament['organizer_code'];
$organizerClubName = $tournament['organizer_name'];
$tournamentName = $tournament['name'];

// ---------------------------------------------------------------------------
// Chargement données globales
// ---------------------------------------------------------------------------
$paymentModes = registrarc_load_payment_modes($TourId);
$tarifs = registrarc_load_tarifs($TourId, $organizerClubCode, $organizerClubName);
$ageClasses = registrarc_load_age_classes($TourId);
$tarifRules = registrarc_load_tarif_rules($TourId);
$dataDirStatus = registrarc_data_dir_status();
$canWrite = registrarc_can_write($TourId);
$isClosed = registrarc_is_closed($TourId);

// ---------------------------------------------------------------------------
// POST
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkACL(AclParticipants, AclReadWrite);

    $formError = registrarc_check_form($TourId);

    if ($formError !== '') {
        $_SESSION['RegistrArc_kiosk_message'] = $formError;
        $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        header('Location: kiosk.php');
        exit();
    }

    if (!$dataDirStatus['ok']) {
        $_SESSION['RegistrArc_kiosk_message'] = "Action impossible : le dossier JSON n'est pas accessible en écriture.";
        $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        header('Location: kiosk.php');
        exit();
    }

    // Absent : les archers cochés sont signalés au greffe (liste des engagements) et,
    // si on a répondu oui, leurs départs déjà payés sont remboursés ;
    // Présent : le signalement est retiré
    if (isset($_POST['absent_action']) && ($_POST['absent_action'] === 'absent' || $_POST['absent_action'] === 'present')) {
        $absent = $_POST['absent_action'] === 'absent';
        $ids = [];

        foreach ((!empty($_POST['engagements']) && is_array($_POST['engagements']) ? $_POST['engagements'] : []) as $id) {
            if (intval($id) > 0) {
                $ids[] = intval($id);
            }
        }

        $ids = array_values(array_unique($ids));

        // Mode du remboursement : '' = le mode de chaque paiement
        $refund = $absent && !empty($_POST['absent_refund']);
        $refundMethod = isset($_POST['absent_refund_method']) && trim((string)$_POST['absent_refund_method']) !== ''
            ? registrarc_clean_payment_method($_POST['absent_refund_method'], $paymentModes)
            : '';

        if (empty($ids)) {
            $_SESSION['RegistrArc_kiosk_message'] = 'Aucun archer sélectionné.';
            $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        } elseif (!$absent && registrarc_set_absent($TourId, $ids, false)) {
            $_SESSION['RegistrArc_kiosk_message'] = 'Signalement « absent » retiré pour ' . count($ids) . ' archer(s).';
            $_SESSION['RegistrArc_kiosk_message_type'] = 'success';
        } elseif ($absent && ($report = registrarc_report_absent($TourId, $ids, $refund, $refundMethod, 'kiosque')) && $report['ok']) {
            $_SESSION['RegistrArc_kiosk_message'] = count($ids) . ' archer(s) signalé(s) absent(s) : le greffe le voit en haut de la liste des engagements.'
                . (!empty($report['refunded']) ? ' ' . count($report['refunded']) . ' départ(s) remboursé(s) : ' . registrarc_format_montant($report['amount']) . ' €.' : ($refund ? ' Aucun départ payé à rembourser.' : ''));
            $_SESSION['RegistrArc_kiosk_message_type'] = 'success';

            $skippedMessage = registrarc_skipped_message($TourId, $report['skipped']);

            if ($skippedMessage !== '') {
                $_SESSION['RegistrArc_kiosk_message'] .= $skippedMessage;
                $_SESSION['RegistrArc_kiosk_message_type'] = 'warning';
            }
        } else {
            $_SESSION['RegistrArc_kiosk_message'] = "Erreur : signalement ou remboursement non enregistré." . registrarc_storage_error_suffix();
            $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        }

        header('Location: kiosk.php');
        exit();
    }

    // Reçu après coup : archers cochés déjà payés ; receipt_value 1 demande le reçu, 0 le retire.
    // Le trésorier le voit dans la liste (« Reçu demandé ») ; émettre la facture l'efface.
    if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'receipt') {
        $ids = [];

        foreach ((!empty($_POST['engagements']) && is_array($_POST['engagements']) ? $_POST['engagements'] : []) as $id) {
            if (intval($id) > 0) {
                $ids[] = intval($id);
            }
        }

        $required = !isset($_POST['receipt_value']) || $_POST['receipt_value'] !== '0';

        if (empty($ids)) {
            $_SESSION['RegistrArc_kiosk_message'] = 'Aucun archer sélectionné.';
            $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        } else {
            $receiptResult = registrarc_set_receipt_requests($TourId, $ids, $required);

            if (!$receiptResult['ok']) {
                $_SESSION['RegistrArc_kiosk_message'] = "Erreur lors de l'écriture du JSON paiements." . registrarc_storage_error_suffix();
                $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
            } else {
                $_SESSION['RegistrArc_kiosk_message'] = $required
                    ? 'Reçu demandé pour ' . count($receiptResult['done']) . ' engagement(s) : le trésorier le voit dans la liste des engagements.'
                    : 'Demande de reçu retirée pour ' . count($receiptResult['done']) . ' engagement(s).';
                $_SESSION['RegistrArc_kiosk_message_type'] = 'success';
                $skippedMessage = registrarc_skipped_message($TourId, $receiptResult['skipped']);

                if ($skippedMessage !== '') {
                    $_SESSION['RegistrArc_kiosk_message'] .= $skippedMessage;
                    $_SESSION['RegistrArc_kiosk_message_type'] = 'warning';
                }
            }
        }

        header('Location: kiosk.php');
        exit();
    }

    if (isset($_POST['bulk_action']) && $_POST['bulk_action'] === 'validate' && !empty($_POST['engagements']) && is_array($_POST['engagements'])) {
        $method = isset($_POST['bulk_payment_method'])
            ? registrarc_clean_payment_method($_POST['bulk_payment_method'], $paymentModes)
            : 'ESP';

        $receiptRequired = !empty($_POST['bulk_receipt_required']);

        $createChequeGroupAfterPayment = !empty($_POST['create_cheque_group_after_payment'])
            && $_POST['create_cheque_group_after_payment'] === '1'
            && $method === 'CHQ';

        $ids = [];

        foreach ($_POST['engagements'] as $id) {
            $id = intval($id);

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        $ids = array_values(array_unique($ids));

        // Déjà payés ou remboursés : laissés tels quels, jamais réencaissés ni changés de mode
        // (leur reçu passe par « Demander un reçu »)
        $currentEngagements = registrarc_load_engagements($TourId);
        $settledCount = 0;

        foreach ($ids as $k => $id) {
            $state = isset($currentEngagements[$id]) ? $currentEngagements[$id]['state'] : '';

            if ($state === 'paid' || $state === 'refunded') {
                unset($ids[$k]);
                $settledCount++;
            }
        }

        $ids = array_values($ids);
        $settledMessage = $settledCount > 0 ? ' ' . $settledCount . ' archer(s) déjà réglé(s), laissé(s) tel(s) quel(s).' : '';

        if (empty($ids) && $settledCount > 0) {
            $_SESSION['RegistrArc_kiosk_message'] = 'Rien à encaisser :' . $settledMessage;
            $_SESSION['RegistrArc_kiosk_message_type'] = 'warning';
        } elseif (!empty($ids)) {
            $paymentResult = registrarc_record_payments($TourId, $ids, $method, $receiptRequired, 'kiosque');
            $saved = $paymentResult['ok'];
            $skippedMessage = registrarc_skipped_message($TourId, $paymentResult['skipped']);

            if ($saved) {
                if ($createChequeGroupAfterPayment && count($paymentResult['done']) >= 2) {
                    $result = registrarc_create_cheque_group($TourId, $paymentResult['done'], registrarc_load_payments($TourId));

                    if (!empty($result['ok'])) {
                        $_SESSION['RegistrArc_kiosk_message'] = 'Paiements validés et chèque groupé créé.';
                        $_SESSION['RegistrArc_kiosk_message_type'] = 'success';
                    } else {
                        $_SESSION['RegistrArc_kiosk_message'] = 'Paiements validés, mais le chèque groupé n’a pas pu être créé : ' . $result['message'];
                        $_SESSION['RegistrArc_kiosk_message_type'] = 'warning';
                    }
                } else {
                    $_SESSION['RegistrArc_kiosk_message'] = 'Paiements validés pour ' . count($paymentResult['done']) . ' engagement(s).';
                    $_SESSION['RegistrArc_kiosk_message_type'] = 'success';
                }

                if ($skippedMessage !== '') {
                    $_SESSION['RegistrArc_kiosk_message'] .= $skippedMessage;
                    $_SESSION['RegistrArc_kiosk_message_type'] = 'warning';
                }

                $_SESSION['RegistrArc_kiosk_message'] .= $settledMessage;
            } else {
                $_SESSION['RegistrArc_kiosk_message'] = "Erreur lors de l'écriture du JSON paiements." . registrarc_storage_error_suffix();
                $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
            }
        } else {
            $_SESSION['RegistrArc_kiosk_message'] = 'Aucun engagement sélectionné.';
            $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
        }

        header('Location: kiosk.php');
        exit();
    }

    $_SESSION['RegistrArc_kiosk_message'] = 'Aucune action effectuée.';
    $_SESSION['RegistrArc_kiosk_message_type'] = 'error';
    header('Location: kiosk.php');
    exit();
}

// ---------------------------------------------------------------------------
// Chargement engagements (calcul commun à toutes les pages)
// ---------------------------------------------------------------------------
$rows = [];
$sessions = [];
$targetFaces = registrarc_load_target_faces($TourId);
$allEngagements = registrarc_load_engagements($TourId);

// Places libres par départ (cibles × archers par cible dans I@nseo) ; un départ
// réglé dans I@nseo apparaît même s'il n'a encore aucun archer
$sessionLayouts = registrarc_load_session_layouts($TourId);
$sessionPlaces = registrarc_session_places($sessionLayouts, $allEngagements, $targetFaces);

// Nom du départ saisi dans I@nseo (« Samedi - 14h ») sur les boutons et dans la carte des
// places ; « Départ N » s'il n'en a pas
$sessionName = function ($session) use ($sessionLayouts) {
    $name = isset($sessionLayouts[(string)$session]['name']) ? $sessionLayouts[(string)$session]['name'] : '';

    return $name !== '' ? $name : 'Départ ' . $session;
};

// Carte des places (bouton butte) : seulement les départs à 10 places libres ou moins ;
// pour les autres, le nombre sous le bouton du départ suffit
$fewPlaces = function ($session) use ($sessionPlaces) {
    return isset($sessionPlaces[$session]) && $sessionPlaces[$session]['free'] > 0
        && $sessionPlaces[$session]['free'] <= REGISTRARC_KIOSK_FEW_PLACES;
};
$hasFewPlaces = false;

// Départs commencés (3e volée de la distance 1 reçue de l'ISK, ou scores saisis dans
// I@nseo) : plus de bouton ni d'archers au Kiosk ; ils restent dans la liste
$startedSessions = registrarc_started_sessions($TourId);

foreach (array_keys($sessionPlaces) as $session) {
    $hasFewPlaces = $hasFewPlaces || (!isset($startedSessions[(string)$session]) && $fewPlaces((string)$session));
}

foreach (array_keys($sessionLayouts) as $session) {
    if (!isset($startedSessions[(string)$session])) {
        $sessions[(string)$session] = true;
    }
}

foreach ($allEngagements as $engagement) {
    // Engagement supprimé d'I@nseo (gardé pour son paiement) : pas au kiosque
    if (!empty($engagement['removed'])) {
        continue;
    }

    if ($engagement['session'] !== '' && isset($startedSessions[(string)$engagement['session']])) {
        continue;
    }

    if ($engagement['session'] !== '') {
        $sessions[$engagement['session']] = true;
    }

    $method = $engagement['payment_method'];
    $specialLabel = registrarc_engagement_special_label($engagement);

    $rows[] = [
        'engagement_id' => $engagement['engagement_id'],
        'numero_engagement' => $engagement['numero'],
        'licence' => $engagement['licence'],
        'nom' => $engagement['nom'],
        'prenom' => $engagement['prenom'],
        'categorie' => $engagement['categorie'],
        'age_class' => $engagement['age_class'],
        'class_code' => $engagement['class_code'],
        'is_upgraded' => $engagement['is_upgraded'],
        'club' => $engagement['club'],
        'country_code' => $engagement['country_code'],
        'session' => $engagement['session'],
        'target_label' => $engagement['target_label'],
        'target_is_unassigned' => $engagement['target_is_unassigned'],
        'payment_status' => $engagement['is_paid'] ? 'PAYE' : 'NON_PAYE',
        'state' => $engagement['state'],
        'payment_method' => $method,
        'payment_method_label' => ($method !== '' && isset($paymentModes[$method])) ? $paymentModes[$method] : $method,
        'receipt_required' => $engagement['receipt_required'],
        'amount_due' => $engagement['amount_due'],
        'tarif_label' => $specialLabel !== '' ? ($engagement['rule_count'] > 1 ? 'Cumul : ' : '') . $specialLabel : 'Standard',
        'has_special_tarif' => $specialLabel !== '',
        'is_free' => registrarc_nothing_due($engagement['amount_due']) || ($engagement['is_paid'] && $method === 'GRA'),
        'nothing_due' => registrarc_nothing_due($engagement['amount_due']),
        'note' => $engagement['note'],
        'absent' => $engagement['absent'],
        'absent_by' => $engagement['absent_by'],
        // Montant encaissé : proposé au remboursement si l'archer est signalé absent
        'amount_paid' => $engagement['state'] === 'paid' ? (float)$engagement['amount'] : 0,
        'target_face' => isset($targetFaces[$engagement['engagement_id']]) ? $targetFaces[$engagement['engagement_id']] : null,
    ];
}

// Tri final demandé : nom, prénom, numéro d'engagement
usort($rows, function($a, $b) {
    $nomCompare = strcmp(mb_strtolower((string)$a['nom']), mb_strtolower((string)$b['nom']));

    if ($nomCompare !== 0) {
        return $nomCompare;
    }

    $prenomCompare = strcmp(mb_strtolower((string)$a['prenom']), mb_strtolower((string)$b['prenom']));

    if ($prenomCompare !== 0) {
        return $prenomCompare;
    }

    return intval($a['numero_engagement']) <=> intval($b['numero_engagement']);
});

$sessions = array_keys($sessions);
sort($sessions, SORT_NUMERIC);

$message = '';
$messageType = 'success';

if (isset($_SESSION['RegistrArc_kiosk_message'])) {
    $message = $_SESSION['RegistrArc_kiosk_message'];
    $messageType = isset($_SESSION['RegistrArc_kiosk_message_type']) ? $_SESSION['RegistrArc_kiosk_message_type'] : 'success';
    unset($_SESSION['RegistrArc_kiosk_message'], $_SESSION['RegistrArc_kiosk_message_type']);
}

$paidRows = 0;
$freeRows = 0;
$unpaidRows = 0;
$receiptRows = 0;
$unpaidAmount = 0;

foreach ($rows as $r) {
    // Par état, comme la liste et le tableau de bord : un archer remboursé n'a plus
    // rien à payer et n'est compté ni dans « à encaisser » ni dans « restant dû »
    if ($r['state'] === 'paid') {
        $paidRows++;
    } elseif ($r['state'] === 'free') {
        $freeRows++;
    } elseif ($r['state'] === 'due') {
        $unpaidRows++;
        $unpaidAmount += (float)$r['amount_due'];
    }

    if (!empty($r['receipt_required'])) {
        $receiptRows++;
    }
}


?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>RegistrArc - Kiosk</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

    <link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/kiosk.css'); ?>">
</head>

<body>
    <div class="app-shell">
        <header class="topbar">
            <div class="topbar-line">
                <a href="index.php?desktop=1" class="btn-back" title="Retour à la liste complète" aria-label="Retour à la liste complète">←</a>

                <div class="topbar-title">
                    <span class="title">Kiosk</span>
                    <span class="subtitle"><?php echo htmlspecialchars($tournamentName ?: 'RegistrArc'); ?></span>
                </div>

                <?php if ($canWrite): ?>
                    <label class="operator" title="Opérateur : votre prénom, retenu sur ce téléphone">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
                        <input type="text" id="operatorName" placeholder="Prénom" maxlength="40" autocomplete="off" aria-label="Opérateur">
                    </label>
                <?php endif; ?>
            </div>

            <div class="summary num">
                <div class="tile is-unpaid"><strong><?php echo intval($unpaidRows); ?></strong><span>à encaisser</span></div>
                <div class="tile"><strong><?php echo registrarc_format_montant($unpaidAmount); ?> €</strong><span>restant dû</span></div>
                <div class="tile"><strong><?php echo intval($receiptRows); ?></strong><span>reçus</span></div>

                <!-- Payés et gratuits : l'interrupteur les affiche dans la liste -->
                <label class="tile tile-toggle" title="Afficher les payés et les gratuits dans la liste">
                    <span class="tile-toggle-text">
                        <span class="is-paid"><strong><?php echo intval($paidRows); ?></strong> payés</span>
                        <span class="is-paid"><strong><?php echo intval($freeRows); ?></strong> gratuits</span>
                    </span>
                    <input type="checkbox" id="showPaidCheckbox" autocomplete="off" onchange="filterCards();" aria-label="Afficher les payés et les gratuits">
                    <span class="toggle-track" aria-hidden="true"></span>
                </label>
            </div>
        </header>

        <div class="toolbar">
            <div class="search-row">
                <div class="search-input-wrap">
                    <input type="text" id="kioskSearch" placeholder="Nom, licence ou club" oninput="filterCards();" autocomplete="off" aria-label="Rechercher un nom, une licence, un club">
                    <button type="button" class="search-clear" onclick="clearSearch();" aria-label="Effacer la recherche">×</button>
                </div>

                <button type="button" id="selectAllBtn" class="select-all" onclick="toggleSelectAllVisible();">
                    <span id="selectAllLabel">Tout sélectionner</span>
                    <small class="num"><span id="visibleCount"><?php echo count($rows); ?></span> affichés</small>
                </button>
            </div>

            <?php if (!empty($sessions)): ?>
                <div class="sessions-row">
                    <?php if (count($sessions) > 1): ?>
                        <?php // Flèches : affichées par updateSessionArrows() quand les départs débordent ?>
                        <button type="button" class="sessions-arrow" hidden data-dir="-1" onclick="scrollSessions(-1);" aria-label="Départs précédents">‹</button>
                    <?php endif; ?>

                    <div class="sessions-scroll" id="sessionsScroll">
                        <div class="segmented" role="group" aria-label="Départs">
                            <?php foreach ($sessions as $session): ?>
                                <label class="session-pill<?php echo isset($sessionPlaces[$session]) ? ' has-places' : ''; ?>">
                                    <input
                                        type="checkbox"
                                        class="session-filter"
                                        value="<?php echo htmlspecialchars($session); ?>"
                                        checked
                                        autocomplete="off"
                                        onchange="filterCards();"
                                    >
                                    <span class="pill-name" title="<?php echo htmlspecialchars($sessionName($session)); ?>"><?php echo htmlspecialchars($sessionName($session)); ?></span>
                                    <?php if (isset($sessionPlaces[$session])): ?>
                                        <?php $free = $sessionPlaces[$session]['free']; ?>
                                        <span class="pill-free num <?php echo $free === 0 ? 'is-full' : ($free <= REGISTRARC_KIOSK_FEW_PLACES ? 'is-few' : 'is-ok'); ?>"
                                              title="<?php echo htmlspecialchars($sessionPlaces[$session]['capacity'] . ' places, ' . $sessionPlaces[$session]['taken'] . ' prises' . ($sessionPlaces[$session]['absent'] > 0 ? ', ' . $sessionPlaces[$session]['absent'] . ' libérée(s) par un absent' : '')); ?>">
                                            <?php echo $free === 0 ? 'complet' : $free . ($free > 1 ? ' libres' : ' libre'); ?>
                                        </span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <?php if (count($sessions) > 1): ?>
                        <button type="button" class="sessions-arrow" hidden data-dir="1" onclick="scrollSessions(1);" aria-label="Départs suivants">›</button>
                    <?php endif; ?>

                    <?php if ($hasFewPlaces): ?>
                        <!-- Carte des places libres des départs qui en ont peu : repliée à
                             l'ouverture ; pastille rouge si un de ces départs, sélectionné, a une
                             place libérée (absent, supprimé d'I@nseo) -->
                        <button type="button" id="placesBtn" class="places-btn" onclick="togglePlacesCard();" aria-expanded="false" aria-controls="placesCard" title="Places libres par blason">
                            <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 16 L5.2 23 M16 16 L18.8 23 M12 18 L12 23" stroke="#8a6d3b" stroke-width="1.8" stroke-linecap="round"/><circle cx="12" cy="10" r="8.6" fill="#e8cf9f" stroke="#8a6d3b" stroke-width="1.3"/><path d="M5.4 7.2 A7 7 0 0 1 8.8 3.9" stroke="#c9a96a" stroke-width="1" fill="none"/><circle cx="12" cy="10" r="5" fill="#2563eb"/><circle cx="12" cy="10" r="3.35" fill="#dc2626"/><circle cx="12" cy="10" r="1.7" fill="#facc15"/></svg>
                            <?php // Pastille rouge : place libérée par un absent ou un engagement supprimé d'I@nseo, départ avec peu de places ?>
                            <span class="places-dot" id="placesDot" hidden></span>
                        </button>
                    <?php endif; ?>
                </div>

                <?php if ($hasFewPlaces): ?>
                    <div class="places-card" id="placesCard" hidden>
                        <?php foreach ($sessions as $session): ?>
                            <?php
                            // Complet ou plus de 10 places : rien dans la carte, le nombre est
                            // sous le bouton du départ
                            if (!$fewPlaces($session)) {
                                continue;
                            }

                            $p = $sessionPlaces[$session];
                            // Places libérées (absents, supprimés d'I@nseo) : pastille rouge et ligne
                            // rouge ; au-delà du seuil, elles comptent juste dans les places libres
                            $freed = $p['absent'] + $p['removed'];
                            $freedWhy = [];

                            if ($p['absent'] > 0) {
                                $freedWhy[] = $p['absent'] . ($p['absent'] > 1 ? ' absents' : ' absent');
                            }

                            if ($p['removed'] > 0) {
                                $freedWhy[] = $p['removed'] . ($p['removed'] > 1 ? ' supprimés' : ' supprimé') . " d'I@nseo";
                            }
                            ?>
                            <div class="pc-sec is-few" data-session="<?php echo htmlspecialchars($session); ?>" data-freed="<?php echo intval($freed); ?>">
                                <div class="pc-title">
                                    <strong><?php echo htmlspecialchars($sessionName($session)); ?></strong> ·
                                    <?php echo $p['free'] === 1 ? 'plus qu\'une place' : 'plus que ' . intval($p['free']) . ' places'; ?>
                                </div>

                                <?php if ($freed > 0): ?>
                                    <div class="pc-freed"><?php echo htmlspecialchars(($freed > 1 ? $freed . ' places libérées' : '1 place libérée') . ' : ' . implode(', ', $freedWhy)); ?></div>
                                <?php endif; ?>

                                <?php // Cibles restantes : blason potentiel de chaque place libre ?>
                                <?php foreach ($p['faces'] as $group): ?>
                                    <div class="pc-row">
                                        <span class="pc-img">
                                            <?php foreach ($group['images'] as $image): ?>
                                                <img src="<?php echo htmlspecialchars($image); ?>" alt="" width="18" height="18">
                                            <?php endforeach; ?>
                                            <?php if (empty($group['images'])): ?>
                                                <span class="pc-noimg"></span>
                                            <?php endif; ?>
                                        </span>
                                        <span class="pc-n num"><?php echo intval($group['count']); ?> ×</span>
                                        <span><?php echo htmlspecialchars($group['label'] !== '' ? $group['label'] : 'Cible vide, tout blason'); ?></span>
                                        <span class="pc-targets num">· <?php echo count($group['targets']) > 1 ? 'cibles' : 'cible'; ?> <?php echo htmlspecialchars(implode(', ', $group['targets'])); ?></span>
                                    </div>
                                <?php endforeach; ?>

                                <?php if ($p['unassigned'] > 0): ?>
                                    <div class="pc-note"><?php echo intval($p['unassigned']); ?> archer(s) du départ encore sans cible</div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php // Aucun des départs choisis n'a peu de places : voir syncPlacesCard() ?>
                        <div class="pc-empty" id="placesEmpty" hidden>Les départs choisis ont plus de <?php echo intval(REGISTRARC_KIOSK_FEW_PLACES); ?> places libres, ou sont complets : le nombre est sous chaque départ.</div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <main class="app-content">
            <?php if ($isClosed): ?>
                <div class="alert alert-info">Concours clôturé : consultation seulement.</div>
            <?php endif; ?>

            <?php if (!$dataDirStatus['ok']): ?>
                <div class="alert alert-warning">
                    <strong>Attention :</strong>
                    <?php echo htmlspecialchars($dataDirStatus['message']); ?>
                </div>
            <?php endif; ?>

            <?php if ($message !== ''): ?>
                <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <div class="list">
                <?php if (empty($rows)): ?>
                    <div class="empty-state"><?php echo !empty($startedSessions) ? 'Aucun archer à afficher.' : 'Aucun engagement dans ce tournoi.'; ?></div>
                <?php else: ?>
                    <div class="empty-state" id="noResults" hidden>Aucun archer ne correspond à la recherche ou aux filtres.</div>
                <?php endif; ?>

                <?php foreach ($rows as $row): ?>
                    <?php
                    $isPaid = ($row['state'] === 'paid');
                    // Payé, gratuit ou remboursé : rien à encaisser, masqué par défaut
                    $isSettled = ($row['state'] !== 'due');
                    $amountData = number_format((float)$row['amount_due'], 2, '.', '');
                    $faceLabel = registrarc_target_face_label($row['target_face']);
                    $searchText = mb_strtolower(
                        $faceLabel . ' ' .
                        $row['licence'] . ' ' .
                        $row['nom'] . ' ' .
                        $row['prenom'] . ' ' .
                        $row['club'] . ' ' .
                        $row['country_code'] . ' ' .
                        $row['categorie'] . ' ' .
                        (!empty($row['is_upgraded']) ? 'surclassé ' : '') .
                        ($row['absent'] !== '' ? 'absent ' : '') .
                        $row['tarif_label']
                    );
                    $isAbsent = $row['absent'] !== '';
                    $absentTitle = $isAbsent
                        ? 'Signalé absent le ' . date('d/m à H:i', strtotime($row['absent'])) . ($row['absent_by'] !== '' ? ' par ' . $row['absent_by'] : '')
                        : '';
                    // Départ et catégorie d'abord : le club, souvent long, est coupé en premier
                    // Départ, catégorie (en rouge si surclassé), club ; chaque morceau échappé
                    $categoryHtml = htmlspecialchars($row['categorie']);

                    if (!empty($row['is_upgraded'])) {
                        $categoryHtml = '<span class="is-upgraded" title="'
                            . htmlspecialchars('Surclassé : ' . $row['age_class'] . ' > ' . $row['class_code']) . '">'
                            . $categoryHtml . '</span>';
                    }

                    // Nom du départ saisi dans I@nseo, comme sur les boutons (« Départ N » sinon) :
                    // sur sa propre ligne, pour ne pas couper la catégorie et le club sur téléphone
                    $rowSessionName = $row['session'] !== '' ? $sessionName($row['session']) : '';
                    $meta = array_filter([
                        $row['categorie'] !== '' ? $categoryHtml : '',
                        htmlspecialchars($row['club']),
                    ]);
                    ?>
                    <div
                        class="kiosk-card <?php echo $isSettled ? 'is-paid' : ''; ?><?php echo $isAbsent ? ' is-absent' : ''; ?>"
                        data-search="<?php echo htmlspecialchars($searchText); ?>"
                        data-session="<?php echo htmlspecialchars($row['session']); ?>"
                        data-paid="<?php echo $isSettled ? '1' : '0'; ?>"
                        data-state="<?php echo htmlspecialchars($row['state']); ?>"
                        data-receipt="<?php echo !empty($row['receipt_required']) ? '1' : '0'; ?>"
                        data-absent="<?php echo $isAbsent ? '1' : '0'; ?>"
                        data-paid-amount="<?php echo htmlspecialchars(number_format((float)$row['amount_paid'], 2, '.', '')); ?>"
                        data-amount="<?php echo htmlspecialchars($amountData); ?>"
                        onclick="toggleCardSelection(event, this);"
                    >
                        <input
                            type="checkbox"
                            name="engagements[]"
                            value="<?php echo intval($row['engagement_id']); ?>"
                            form="bulkForm"
                            class="bulk-checkbox row-check"
                            autocomplete="off"
                            aria-label="<?php echo htmlspecialchars('Sélectionner ' . trim($row['nom'] . ' ' . $row['prenom'])); ?>"
                            onchange="updateBulkSummary();"
                        >

                        <div class="row-target num <?php echo !empty($row['target_is_unassigned']) ? 'is-unassigned' : ''; ?>">
                            <?php echo !empty($row['target_is_unassigned']) ? '—' : htmlspecialchars($row['target_label']); ?>
                        </div>

                        <div class="row-main">
                            <div class="row-name">
                                <?php echo htmlspecialchars($row['nom']); ?>
                                <span><?php echo htmlspecialchars($row['prenom']); ?></span>
                            </div>

                            <?php if ($rowSessionName !== ''): ?>
                                <div class="row-session"><?php echo htmlspecialchars($rowSessionName); ?></div>
                            <?php endif; ?>
                            <div class="row-meta"><?php echo implode(' · ', $meta); ?></div>

                            <?php if ($isAbsent || !empty($row['target_is_unassigned']) || !empty($row['receipt_required']) || !empty($row['has_special_tarif'])): ?>
                                <div class="row-flags">
                                    <?php if ($isAbsent): ?>
                                        <span class="flag-absent" title="<?php echo htmlspecialchars($absentTitle); ?>"><span class="beacon" aria-hidden="true"></span>ABSENT</span>
                                    <?php endif; ?>

                                    <?php if (!empty($row['target_is_unassigned'])): ?>
                                        <span class="flag-warn">Sans cible</span>
                                    <?php endif; ?>

                                    <?php if (!empty($row['receipt_required'])): ?>
                                        <span class="flag-receipt">Reçu demandé</span>
                                    <?php endif; ?>

                                    <?php if (!empty($row['has_special_tarif'])): ?>
                                        <span class="flag-tarif"><?php echo htmlspecialchars($row['tarif_label']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Blason de l'archer (images de cibles d'I@nseo), entre le nom et le prix -->
                        <?php
                        // En rouge : blason différent du blason par défaut de la catégorie dans I@nseo
                        $faceNotDefault = $faceLabel !== '' && empty($row['target_face']['is_default']);
                        $faceTitle = $faceLabel === '' ? '' : 'Blason : ' . $faceLabel
                            . ($faceNotDefault ? ' (blason par défaut de la catégorie : ' . $row['target_face']['default_name'] . ')' : '');
                        ?>
                        <div class="row-face<?php echo $faceNotDefault ? ' is-not-default' : ''; ?>"<?php echo $faceTitle !== '' ? ' title="' . htmlspecialchars($faceTitle) . '"' : ''; ?>>
                            <?php if ($faceLabel !== ''): ?>
                                <div class="face-images">
                                    <?php foreach ($row['target_face']['faces'] as $face): ?>
                                        <?php if ($face['image'] !== ''): ?>
                                            <img src="<?php echo htmlspecialchars($face['image']); ?>" alt="" width="26" height="26" loading="lazy">
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                                <div class="face-text">
                                    <?php if ($row['target_face']['name'] !== ''): ?>
                                        <div class="face-name"><?php echo htmlspecialchars($row['target_face']['name']); ?></div>
                                    <?php endif; ?>
                                    <div class="face-size num"><?php echo htmlspecialchars(registrarc_target_face_sizes($row['target_face'])); ?></div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="row-amount">
                            <div class="amount num">
                                <?php echo registrarc_format_montant(!empty($row['is_free']) ? 0 : $row['amount_due']) . ' €'; ?>
                            </div>
                            <div class="state <?php echo $isSettled ? 'state-paid' : 'state-unpaid'; ?>">
                                <?php
                                if ($isPaid) {
                                    // Logo du mode de paiement, comme dans les paramètres
                                    echo ($row['payment_method'] !== '' ? registrarc_payment_icon($row['payment_method']) : '')
                                        . htmlspecialchars('Payé' . ($row['payment_method_label'] !== '' ? ' · ' . $row['payment_method_label'] : ''));
                                } elseif ($row['state'] === 'free') {
                                    echo 'Rien à payer';
                                } elseif ($row['state'] === 'refunded') {
                                    echo 'Remboursé';
                                } else {
                                    echo 'À payer';
                                }
                                ?>
                            </div>
                        </div>

                        <?php // Note pour le greffe : étiquette jaune sur toute la largeur de la carte ?>
                        <?php if ($row['note'] !== ''): ?>
                            <div class="flag-note"><?php echo htmlspecialchars($row['note']); ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </main>
    </div>

    <form method="POST" id="bulkForm" class="bottom-bulk-bar">
        <?php echo registrarc_form_fields($TourId); ?>
        <input type="hidden" name="create_cheque_group_after_payment" id="create_cheque_group_after_payment" value="0">
        <!-- Bouton Absent / Présent : remplis par la fenêtre « Signaler absent » -->
        <input type="hidden" name="absent_action" id="absentAction" value="">
        <input type="hidden" name="absent_refund" id="absentRefund" value="0">
        <input type="hidden" name="absent_refund_method" id="absentRefundMethod" value="">
        <!-- Reçu après coup (archers cochés tous déjà payés) : 1 demander, 0 retirer -->
        <input type="hidden" name="receipt_value" id="receiptValue" value="1">

        <select name="bulk_payment_method" id="bulk_payment_method" class="sr-only" tabindex="-1" aria-hidden="true" autocomplete="off">
            <?php foreach ($paymentModes as $code => $label): ?>
                <option value="<?php echo htmlspecialchars($code); ?>"<?php echo registrarc_is_free_method($code) ? ' data-free="1"' : ''; ?>>
                    <?php echo htmlspecialchars($label); ?>
                </option>
            <?php endforeach; ?>
        </select>

        <div class="bottom-bulk-inner">
            <div class="bulk-head num">
                <span><strong id="bulkCount">0</strong> <span id="bulkCountLabel">sélectionné(s)</span></span>
                <span class="bulk-total">Total <strong id="bulkTotal">0 €</strong></span>
                <span class="bulk-nothing">rien à encaisser</span>
            </div>

            <div class="bulk-details">
                <div class="segmented pay-modes" role="group" aria-label="Mode de paiement">
                    <?php foreach ($paymentModes as $code => $label): ?>
                        <button type="button" class="pay-mode" data-code="<?php echo htmlspecialchars($code); ?>"<?php echo registrarc_is_free_method($code) ? ' data-free="1"' : ''; ?> onclick="selectPaymentMode(this);">
                            <?php echo registrarc_payment_icon($code); ?>
                            <span class="pay-mode-label"><?php echo htmlspecialchars($label); ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="bulk-actions">
                    <label class="check pay-receipt">
                        <input type="checkbox" name="bulk_receipt_required" id="bulkReceiptRequired" value="1" autocomplete="off">
                        Reçu demandé
                    </label>

                    <?php if ($canWrite): ?>
                        <!-- Absent : signalé au greffe, avec la question du remboursement ;
                             devient « Présent » si tous les cochés sont déjà signalés -->
                        <button type="button" value="absent" id="bulkAbsent" class="btn-absent" disabled onclick="openAbsentDialog(this);">
                            <span class="beacon" aria-hidden="true"></span>
                            <span class="btn-absent-label">Absent</span>
                        </button>

                        <button type="submit" name="bulk_action" value="validate" id="bulkSubmit" class="btn-validate-wide" onclick="return confirmBulk();">
                            Valider
                        </button>

                        <!-- Archers cochés tous déjà payés : demander (ou retirer) un reçu -->
                        <button type="submit" name="bulk_action" value="receipt" id="bulkReceipt" class="btn-validate-wide btn-receipt" onclick="return confirmReceipt();">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true"><path d="M6 2.5h12v19l-2-1.4-2 1.4-2-1.4-2 1.4-2-1.4-2 1.4z"/><path d="M9 8h6M9 12h6M9 16h3.5"/></svg>
                            <span id="bulkReceiptLabel">Demander un reçu</span>
                        </button>
                    <?php else: ?>
                        <button type="button" class="btn-validate-wide" disabled title="Droits en lecture seule">
                            Lecture seule
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($canWrite): ?>
        <!-- Signaler absent : et rembourser, ou non, les départs déjà payés -->
        <dialog id="absentDialog" class="kiosk-dialog" aria-labelledby="absentDialogTitle">
            <div class="kiosk-dialog-title" id="absentDialogTitle"><span class="beacon" aria-hidden="true"></span>Signaler absent</div>
            <p class="kiosk-dialog-text" id="absentDialogText"></p>

            <div id="absentRefundBlock" hidden>
                <p class="kiosk-dialog-question" id="absentRefundText"></p>

                <label class="kiosk-dialog-choice">
                    <input type="radio" name="absentRefundChoice" value="0" checked onchange="syncAbsentRefund();">
                    <span><strong>Ne pas rembourser</strong><small>Le paiement est gardé.</small></span>
                </label>

                <label class="kiosk-dialog-choice">
                    <input type="radio" name="absentRefundChoice" value="1" onchange="syncAbsentRefund();">
                    <span><strong>Rembourser le départ</strong><small>Noté dans la caisse, motif « Archer absent ».</small></span>
                </label>

                <label class="kiosk-dialog-method" id="absentRefundMethodField" hidden>
                    Rembourser en
                    <select id="absentRefundMethodSelect">
                        <option value="">même mode que le paiement</option>
                        <?php // On ne rembourse pas « en Gratuit » : le mode Gratuit n'est pas proposé ?>
                        <?php foreach ($paymentModes as $code => $label): ?>
                            <?php if (!registrarc_is_free_method($code)): ?>
                                <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($label); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="kiosk-dialog-actions">
                <button type="button" class="kiosk-dialog-cancel" onclick="document.getElementById('absentDialog').close();">Annuler</button>
                <button type="button" class="kiosk-dialog-ok" onclick="submitAbsentDialog();">Signaler absent</button>
            </div>
        </dialog>
    <?php endif; ?>

    <script>const KIOSK_FILTERS_KEY = 'RegistrArcKioskFilters_<?php echo intval($TourId); ?>';</script>
    <script src="<?php echo registrarc_asset_url('assets/js/kiosk.js'); ?>"></script>
</body>
</html>