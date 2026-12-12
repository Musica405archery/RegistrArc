<?php
// ============================================================================
// RegistrArc - config_tarifs.php
// Configuration des tarifs, moyens de paiement, classes d'âge et règles avancées
//
// Stockage principal en JSON local :
// Modules/Custom/RegistrArc/data/settings_<TourId>.json
//
// Export / Import JSON :
// - inclut le code tournoi pour faciliter l'échange entre installations
// - alerte si le fichier importé semble plus ancien
// - alerte si le code tournoi importé diffère du code tournoi courant
//
// Classes d'âge :
// - l'utilisateur définit quelles catégories sont "jeunes"
// - l'utilisateur définit quelles catégories sont "adultes"
// - les valeurs sont stockées dans age_classes.jeunes et age_classes.adultes
//
// Règles avancées :
// - Catégorie
// - Région : 2 premiers chiffres du code club
// - Département : 3e et 4e chiffres du code club
// - Qualification individuelle
// - Qualification équipe
// - Finale individuelle si Events contient EvTeamEvent = 0 avec phases finales
// - Finale équipe si Events contient EvTeamEvent = 1 avec phases finales
// - Double mixte si Events contient EvTeamEvent = 1 et EvMixedTeam = 1 avec phases finales
// (phases finales : EvFinalFirstPhase différent de 0)
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');
require_once(dirname(__FILE__) . '/lib/registrarc_update.inc.php');

$TourId = registrarc_page_tour_id();

// ---------------------------------------------------------------------------
// Paramètres module avec compatibilité ancien Greffe2
// ---------------------------------------------------------------------------
function registrarc_set_module_parameter($name, $value) {
    global $ModuleName;

    setModuleParameter($ModuleName, $name, $value);
}

// ---------------------------------------------------------------------------
// Code tournoi
// ---------------------------------------------------------------------------
function registrarc_extract_tournament_code_from_settings($settings) {
    if (!is_array($settings)) {
        return '';
    }

    if (!empty($settings['tournament_code'])) {
        return trim((string)$settings['tournament_code']);
    }

    if (!empty($settings['tournament']) && is_array($settings['tournament']) && !empty($settings['tournament']['code'])) {
        return trim((string)$settings['tournament']['code']);
    }

    return '';
}

// ---------------------------------------------------------------------------
// Détection des phases finales via Events
// ---------------------------------------------------------------------------
function registrarc_get_events_final_presence($TourId) {
    $TourId = intval($TourId);

    $presence = [
        'individual' => false,
        'team' => false,
        'mixed' => false,
    ];

    $query = "
        SELECT
            SUM(CASE WHEN EvTeamEvent = 0 THEN 1 ELSE 0 END) AS NbIndividual,
            SUM(CASE WHEN EvTeamEvent = 1 THEN 1 ELSE 0 END) AS NbTeam,
            SUM(CASE WHEN EvTeamEvent = 1 AND IFNULL(EvMixedTeam, 0) = 1 THEN 1 ELSE 0 END) AS NbMixed
        FROM Events
        WHERE EvTournament = $TourId
          AND EvFinalFirstPhase <> 0
    ";

    $rs = safe_r_sql($query);

    if ($row = safe_fetch($rs)) {
        $presence['individual'] = intval($row->NbIndividual) > 0;
        $presence['team'] = intval($row->NbTeam) > 0;
        $presence['mixed'] = intval($row->NbMixed) > 0;
    }

    return $presence;
}

function registrarc_allowed_rule_scopes(array $finalPresence) {
    $scopes = [
        'categorie'   => 'Catégorie',
        'region'      => 'Région',
        'departement' => 'Département',
        'qualif_ind'  => 'Qualification individuelle',
        'qualif_team' => 'Qualification équipe',
    ];

    if (!empty($finalPresence['individual'])) {
        $scopes['finale_ind'] = 'Finale individuelle';
    }

    if (!empty($finalPresence['team'])) {
        $scopes['finale_team'] = 'Finale équipe';
    }

    if (!empty($finalPresence['mixed'])) {
        $scopes['double_mixte'] = 'Double mixte';
    }

    return $scopes;
}

function registrarc_default_match_for_scope($scope) {
    $scope = trim((string)$scope);

    if ($scope === 'categorie') {
        return 'CL';
    }

    if ($scope === 'region') {
        return '34';
    }

    if ($scope === 'departement') {
        return '34';
    }

    return 'OUI';
}

$finalPresence = registrarc_get_events_final_presence($TourId);
$allowedRuleScopes = registrarc_allowed_rule_scopes($finalPresence);

// ---------------------------------------------------------------------------
// Catégories (Classes) existantes pour le tournoi
// ---------------------------------------------------------------------------
function registrarc_get_tournament_classes($TourId) {
    $TourId = intval($TourId);
    $classes = [];

    // On ne garde que les catégories réellement utilisées par des athlètes
    // (ClAthlete != '0') pour ce tournoi précis.
    $query = "
        SELECT ClId, ClDescription
        FROM Classes
        WHERE ClTournament = $TourId
          AND ClAthlete != '0'
        ORDER BY ClViewOrder ASC, ClId ASC
    ";

    $rs = safe_r_sql($query);

    while ($row = safe_fetch($rs)) {
        $classes[] = [
            'id' => trim((string)$row->ClId),
            'description' => trim((string)$row->ClDescription),
        ];
    }

    return $classes;
}

$tournamentClasses = registrarc_get_tournament_classes($TourId);

// Valeur d'une case de tarif : 8 pour un montant rond, 8.50 avec des centimes
function registrarc_tarif_input_value($amount) {
    $amount = round((float)$amount, 2);

    return floor($amount) == $amount ? (string)(int)$amount : number_format($amount, 2, '.', '');
}

function registrarc_render_age_card($classId, $classLabel, $group) {
    $otherGroup = ($group === 'jeunes') ? 'adultes' : 'jeunes';
    $arrow = ($group === 'jeunes') ? '→' : '←';
    $otherLabelText = ($otherGroup === 'jeunes') ? 'Jeunes' : 'Adultes';

    // Code finissant par F ou W : rose pastel ; par H ou M : bleu pastel ; autres : arc-en-ciel
    $classCode = trim((string)$classId);
    $genderClass = preg_match('/[FW]$/i', $classCode) ? 'is-women' : (preg_match('/[HM]$/i', $classCode) ? 'is-men' : 'is-other');

    $html = '<div class="age-card ' . $genderClass . '" draggable="true" data-class-id="' . htmlspecialchars($classId) . '" data-group="' . htmlspecialchars($group) . '"';
    $html .= ' ondragstart="handleAgeCardDragStart(event);" ondragend="handleAgeCardDragEnd(event);">';
    $html .= '<span class="age-card-label" title="' . htmlspecialchars($classLabel) . '">' . htmlspecialchars($classLabel) . '</span>';
    $html .= '<button type="button" class="age-card-move" data-target="' . htmlspecialchars($otherGroup) . '"';
    $html .= ' title="Déplacer vers ' . htmlspecialchars($otherLabelText) . '" onclick="handleAgeCardMoveClick(this);">' . $arrow . '</button>';
    $html .= '</div>';

    return $html;
}

// ---------------------------------------------------------------------------
// Valeurs par défaut
// ---------------------------------------------------------------------------
function registrarc_default_settings($TourId) {
    return [
        'module' => 'RegistrArc',
        'version' => 2,
        'tour_id' => intval($TourId),
        'tournament_code' => registrarc_current_tournament_code(),
        'exported_at' => null,
        'saved_at' => null,
        'age_classes' => registrarc_default_age_classes(),
        'tarifs' => registrarc_default_tarifs(),
        'payment_modes' => registrarc_default_payment_modes(),
        'rules' => [],
        'options' => registrarc_default_pricing_options(),
        'greffe' => registrarc_default_greffe_options(),
        // Structure qui émet les factures : null tant qu'elle n'est pas enregistrée
        // pour ce concours (registrarc_load_structure() propose alors une valeur)
        'structure' => null,
    ];
}

// ---------------------------------------------------------------------------
// Normalisation
// ---------------------------------------------------------------------------
function registrarc_legacy_scope_to_current($scope, array $allowedRuleScopes) {
    $scope = trim((string)$scope);

    $map = [
        'finales_ind' => 'finale_ind',
        'finales_team' => 'finale_team',
        'finales_mix' => 'double_mixte',
    ];

    if (isset($map[$scope])) {
        $scope = $map[$scope];
    }

    if ($scope === 'finales') {
        if (isset($allowedRuleScopes['finale_ind'])) {
            return 'finale_ind';
        }

        if (isset($allowedRuleScopes['finale_team'])) {
            return 'finale_team';
        }

        return '';
    }

    return $scope;
}

function registrarc_normalize_rules($rules, array $allowedRuleScopes) {
    if (!is_array($rules)) {
        return [];
    }

    $clean = [];

    foreach ($rules as $idx => $r) {
        if (!is_array($r)) {
            continue;
        }

        $label = isset($r['label']) ? trim((string)$r['label']) : '';
        $scope = isset($r['scope']) ? registrarc_legacy_scope_to_current($r['scope'], $allowedRuleScopes) : '';
        $match = isset($r['match']) && is_array($r['match']) ? $r['match'] : [];
        $active = !empty($r['active']);
        $value = isset($r['action']['value']) ? (float)$r['action']['value'] : 0;

        $match = array_values(array_filter(array_map('trim', $match)));

        if ($label === '' || $scope === '') {
            continue;
        }

        if (!isset($allowedRuleScopes[$scope])) {
            continue;
        }

        if (empty($match)) {
            $match = [registrarc_default_match_for_scope($scope)];
        }

        $clean[] = [
            'id' => isset($r['id']) && trim((string)$r['id']) !== '' ? trim((string)$r['id']) : 'R' . ($idx + 1),
            'label' => $label,
            'active' => $active,
            'scope' => $scope,
            'match' => $match,
            'action' => [
                'type' => 'fixed_price',
                'value' => $value,
            ],
        ];
    }

    return $clean;
}

function registrarc_config_normalize_settings($TourId, $settings, array $allowedRuleScopes) {
    $default = registrarc_default_settings($TourId);

    if (!is_array($settings)) {
        return $default;
    }

    $out = $default;

    $out['module'] = isset($settings['module']) ? trim((string)$settings['module']) : 'RegistrArc';
    $out['version'] = isset($settings['version']) ? (int)$settings['version'] : 2;
    $out['tour_id'] = intval($TourId);
    $out['tournament_code'] = registrarc_extract_tournament_code_from_settings($settings);
    $out['exported_at'] = isset($settings['exported_at']) ? $settings['exported_at'] : null;
    $out['saved_at'] = isset($settings['saved_at']) ? $settings['saved_at'] : null;

    if ($out['tournament_code'] === '') {
        $out['tournament_code'] = registrarc_current_tournament_code();
    }

    $out['age_classes'] = registrarc_normalize_age_classes(isset($settings['age_classes']) ? $settings['age_classes'] : null);
    $out['tarifs'] = registrarc_normalize_tarifs(isset($settings['tarifs']) ? $settings['tarifs'] : null);
    $out['payment_modes'] = registrarc_normalize_payment_modes(isset($settings['payment_modes']) ? $settings['payment_modes'] : null);
    $out['rules'] = registrarc_normalize_rules(isset($settings['rules']) ? $settings['rules'] : [], $allowedRuleScopes);
    $out['options'] = registrarc_normalize_pricing_options(isset($settings['options']) ? $settings['options'] : null);
    $out['greffe'] = registrarc_normalize_greffe_options(isset($settings['greffe']) ? $settings['greffe'] : null);
    $out['structure'] = isset($settings['structure']) && is_array($settings['structure']) ? registrarc_normalize_structure($settings['structure']) : null;

    return $out;
}

// ---------------------------------------------------------------------------
// Chargement / sauvegarde
// ---------------------------------------------------------------------------
function registrarc_config_load_settings($TourId, array $allowedRuleScopes) {
    $data = registrarc_storage_read(registrarc_settings_file_path($TourId));

    if (!empty($data)) {
        return registrarc_config_normalize_settings($TourId, $data, $allowedRuleScopes);
    }

    return registrarc_default_settings($TourId);
}

function registrarc_save_settings($TourId, array $settings, array $allowedRuleScopes) {
    if (!registrarc_ensure_data_dir()) {
        return false;
    }

    $settings = registrarc_config_normalize_settings($TourId, $settings, $allowedRuleScopes);
    $settings['saved_at'] = date('Y-m-d H:i:s');

    return registrarc_storage_replace(registrarc_settings_file_path($TourId), $settings);
}

// ---------------------------------------------------------------------------
// Import du concours (partie 4) : tout ce que contient le fichier remplace les
// données du concours. Les paramètres, puis tout le concours à l'identique (même
// concours, même ordinateur), sinon les paiements reconnus par licence,
// catégorie, départ et cible. Retourne ['ok', 'message', 'type']
// ---------------------------------------------------------------------------
function registrarc_config_import_concours($TourId, array $read, array $allowedRuleScopes) {
    $summary = registrarc_exchange_summary($read, $TourId);
    $wantSettings = $summary['has_settings'];
    $wantRestore = $summary['restore_allowed'];
    $wantPayments = !$wantRestore && $summary['has_payments'];
    $done = [];
    $errors = [];
    $warning = !empty($summary['warnings']);

    if (!$wantSettings && !$wantRestore && !$wantPayments) {
        return ['ok' => true, 'message' => "Ce fichier ne contient rien à reprendre : rien n'a été importé.", 'type' => 'warning'];
    }

    if ($wantSettings) {
        $settingsFile = registrarc_settings_file_path($TourId);
        $hadSettings = is_file($settingsFile);

        if (registrarc_save_settings($TourId, registrarc_config_normalize_settings($TourId, $read['settings'], $allowedRuleScopes), $allowedRuleScopes)) {
            $done[] = "paramètres remplacés (catégories, tarifs, règles, moyens de paiement, options du greffe"
                . ($hadSettings ? ", les anciens sont gardés dans data/" . basename($settingsFile) . ".bak" : '') . ")";
        } else {
            $errors[] = "paramètres non enregistrés" . registrarc_storage_error_suffix();
        }
    }

    $paymentsFile = registrarc_payments_file_path($TourId);
    $hadPayments = is_file($paymentsFile);

    if ($wantRestore) {
        $restored = registrarc_restore_backup($TourId, $read['backup'], ['settings']);

        if ($restored['ok']) {
            $done[] = "concours remis tel qu'il était à l'export : paiements, caisse, remises, clôtures, fond de caisse, notes, pointages et factures (les anciens fichiers sont gardés en .bak)";
        } else {
            $errors[] = $restored['message'];
        }
    } elseif ($wantPayments) {
        $plan = registrarc_exchange_apply_payments($TourId, $read['registrations']);

        if ($plan['ok']) {
            $done[] = ($plan['partial']
                    ? "paiements des " . $plan['matched'] . " engagement(s) du fichier (export filtré) remplacés"
                    : "paiements de ce poste remplacés par ceux du fichier")
                . " : " . $plan['paid'] . " payé(s), " . $plan['refunded'] . " remboursé(s), " . $plan['unpaid'] . " non payé(s)"
                . ($plan['reset'] > 0 ? ", " . $plan['reset'] . " absent(s) du fichier remis à non payé" : '')
                . ($plan['unmatched'] > 0 ? ", " . $plan['unmatched'] . " ligne(s) sans engagement correspondant dans I@nseo" : '')
                . ($hadPayments ? " ; l'ancienne liste est gardée dans data/" . basename($paymentsFile) . ".bak" : '');

            $skippedMessage = registrarc_skipped_message($TourId, $plan['skipped']);

            if ($skippedMessage !== '') {
                $done[count($done) - 1] .= ' ;' . $skippedMessage;
                $warning = true;
            }
        } else {
            $errors[] = "paiements non enregistrés" . registrarc_storage_error_suffix();
        }

        if ($summary['has_backup']) {
            $done[] = "caisse, remises, clôtures, notes, pointages et factures non repris (fichier d'un autre ordinateur ou d'un autre concours)";
        }
    }

    return [
        'ok' => empty($errors),
        'message' => (empty($errors) ? "Import terminé : " : "Import incomplet : ")
            . implode(' ; ', array_merge($done, $errors)) . '.'
            . (!empty($summary['warnings']) ? " Attention : " . implode(' ; ', $summary['warnings']) . "." : ''),
        'type' => !empty($errors) ? 'error' : ($warning ? 'warning' : 'success'),
    ];
}

// ---------------------------------------------------------------------------
// Infos tournoi
// ---------------------------------------------------------------------------
$tournament = registrarc_get_tournament_info($TourId);
$organizerClubCode = $tournament['organizer_code'];
$organizerClubName = $tournament['organizer_name'];
$tournamentName = $tournament['name'];
$tournamentCode = registrarc_current_tournament_code();

$dataDirStatus = registrarc_data_dir_status();
$canWrite = registrarc_can_write($TourId);

// ---------------------------------------------------------------------------
// Export du concours : un seul fichier .zip avec les paramètres, les paiements des
// engagements et la sauvegarde complète (lib/registrarc_exchange.inc.php)
// ---------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'export') {
    $settings = registrarc_config_load_settings($TourId, $allowedRuleScopes);
    $settings['exported_at'] = date('Y-m-d H:i:s');
    $settings['tournament_code'] = $tournamentCode;
    $settings['tournament'] = [
        'id' => $TourId,
        'code' => $tournamentCode,
        'name' => $tournamentName,
        'organizer_code' => $organizerClubCode,
        'organizer_name' => $organizerClubName,
    ];

    $files = registrarc_exchange_build($TourId, $settings);
    $codePart = registrarc_safe_filename_part($tournamentCode);
    $base = 'RegistrArc_' . ($codePart !== '' ? $codePart . '_' : '') . intval($TourId) . '_' . date('Ymd_His');
    $zipFile = registrarc_data_dir() . '/export_' . intval($TourId) . '.tmp';

    if (registrarc_exchange_write_zip($zipFile, $files)) {
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $base . '.zip"');
        header('Content-Length: ' . filesize($zipFile));
        header('Cache-Control: no-store');
        readfile($zipFile);
        @unlink($zipFile);
        exit();
    }

    @unlink($zipFile);

    // Sans ZipArchive sur ce serveur : le même contenu en un seul .json
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $base . '.json"');
    header('Cache-Control: no-store');
    echo registrarc_exchange_json_bundle($files);
    exit();
}

// ---------------------------------------------------------------------------
// POST
// ---------------------------------------------------------------------------
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkACL(AclParticipants, AclReadWrite);

    $formError = registrarc_check_form($TourId);

    if ($formError !== '') {
        $message = $formError;
        $messageType = 'error';
    } elseif (isset($_POST['exchange_upload'])) {
        // Import : fait tout de suite. Un fichier d'un autre concours attend d'abord
        // la confirmation (« Importer quand même » ou « Annuler »).
        if (!$dataDirStatus['ok']) {
            $message = "Import impossible : le dossier JSON n'est pas accessible en écriture.";
            $messageType = 'error';
        } elseif (empty($_FILES['exchange_file']['tmp_name']) || !is_uploaded_file($_FILES['exchange_file']['tmp_name'])) {
            $message = "Aucun fichier sélectionné.";
            $messageType = 'error';
        } else {
            $read = registrarc_exchange_read($_FILES['exchange_file']['tmp_name']);

            if (!$read['ok']) {
                $message = "Import impossible : " . $read['error'];
                $messageType = 'error';
            } elseif (!registrarc_exchange_summary($read, $TourId)['same_code']) {
                if (registrarc_exchange_store_upload($TourId, $_FILES['exchange_file']['tmp_name'], isset($_FILES['exchange_file']['name']) ? $_FILES['exchange_file']['name'] : '')) {
                    $message = "Ce fichier vient d'un autre concours : rien n'a été importé. Choisissez « Importer quand même » ou « Annuler » dans la partie 4.";
                    $messageType = 'warning';
                } else {
                    $message = "Import impossible : le fichier n'a pas pu être gardé." . registrarc_storage_error_suffix();
                    $messageType = 'error';
                }
            } else {
                $result = registrarc_config_import_concours($TourId, $read, $allowedRuleScopes);
                $message = $result['message'];
                $messageType = $result['type'];
            }
        }
    } elseif (isset($_POST['exchange_cancel'])) {
        registrarc_exchange_clear($TourId);
        $message = "Import annulé : rien n'a été modifié.";
        $messageType = 'success';
    } elseif (isset($_POST['exchange_apply'])) {
        // « Importer quand même » : fichier d'un autre concours, confirmé
        $pending = registrarc_exchange_pending($TourId);
        $read = $pending ? registrarc_exchange_read($pending['path']) : ['ok' => false, 'error' => "aucun fichier en attente, choisissez-le à nouveau."];

        if (!$read['ok']) {
            $message = "Import impossible : " . $read['error'];
            $messageType = 'error';
        } else {
            $result = registrarc_config_import_concours($TourId, $read, $allowedRuleScopes);

            if ($result['ok']) {
                registrarc_exchange_clear($TourId);
            }

            $message = $result['message'];
            $messageType = $result['type'];
        }
    } elseif (isset($_POST['mail_test'])) {
        // E-mail de test (bouton de la carte Envoi par e-mail) : réglage enregistré, rien n'est modifié
        $problem = registrarc_mail_account_problem(registrarc_load_mail_account());

        if ($problem !== '') {
            $message = 'E-mail de test non envoyé : ' . $problem;
            $messageType = 'error';
        } else {
            $test = registrarc_mail_send_test($TourId);
            $testTo = registrarc_load_mail_account()['from'];
            $message = $test['ok']
                ? 'E-mail de test envoyé à ' . $testTo . ' : vérifiez votre boîte de réception.'
                : "L'e-mail de test n'est pas parti : " . $test['error'] . '.';
            $messageType = $test['ok'] ? 'success' : 'error';
        }
    } elseif (isset($_POST['mail_forget'])) {
        // Oublier le mot de passe d'envoi enregistré sur ce poste (copie de secours comprise)
        $wasGmail = registrarc_load_mail_account()['provider'] === 'gmail';

        if (!$dataDirStatus['ok'] || !registrarc_forget_mail_password()) {
            $message = 'Mot de passe non effacé.' . registrarc_storage_error_suffix();
            $messageType = 'error';
        } else {
            $message = "Mot de passe d'envoi effacé de cet ordinateur : aucun e-mail ne part tant qu'un nouveau n'est pas enregistré."
                . ($wasGmail ? " Supprimez-le aussi dans votre compte Google, page Mots de passe des applications." : '');
            $messageType = 'success';
        }
    } elseif (isset($_POST['save_settings'])) {
        if (!$dataDirStatus['ok']) {
            $message = "Enregistrement impossible : le dossier JSON n'est pas accessible en écriture.";
            $messageType = 'error';
        } else {
            // Tarifs saisis : prix du 1er départ puis supplément de chaque départ suivant,
            // enregistrés en totaux cumulés (1 départ, 2 départs…)
            $tiersLimit = min(registrarc_tarif_max_tiers(), max(1, $tournament['sessions'], registrarc_tarif_tiers_count(registrarc_load_settings($TourId)['tarifs'])));
            $tiers = isset($_POST['tarif_tiers']) ? max(1, min($tiersLimit, (int)$_POST['tarif_tiers'])) : 1;
            $posted = isset($_POST['tarif']) && is_array($_POST['tarif']) ? $_POST['tarif'] : [];
            $tarifs = [];

            foreach (['clubs_autres', 'organizer'] as $group) {
                foreach (['jeunes', 'adultes'] as $age) {
                    $total = 0;

                    for ($i = 1; $i <= $tiers; $i++) {
                        // Montants au centime près ; la virgule est acceptée (8,50)
                        $amount = isset($posted[$group][$age][$i]) ? registrarc_parse_cash_amount($posted[$group][$age][$i]) : null;
                        $total = round($total + ($amount === null ? 0 : $amount), 2);
                        $tarifs[$group][$age][$i] = registrarc_tarif_amount($total);
                    }
                }
            }

            $ageClasses = [
                'jeunes' => isset($_POST['age_classes_jeunes']) ? registrarc_split_age_class_string($_POST['age_classes_jeunes']) : [],
                'adultes' => isset($_POST['age_classes_adultes']) ? registrarc_split_age_class_string($_POST['age_classes_adultes']) : [],
            ];

            $modesCodes = isset($_POST['pm_code']) && is_array($_POST['pm_code']) ? $_POST['pm_code'] : [];
            $modesLabels = isset($_POST['pm_label']) && is_array($_POST['pm_label']) ? $_POST['pm_label'] : [];

            $modes = [];

            foreach ($modesCodes as $idx => $code) {
                $code = registrarc_normalize_payment_code($code);
                $label = isset($modesLabels[$idx]) ? trim((string)$modesLabels[$idx]) : '';

                if ($code === '') {
                    continue;
                }

                $modes[$code] = $label !== '' ? $label : $code;
            }

            if (!isset($modes['GRA'])) {
                $modes['GRA'] = 'Gratuit';
            }

            if (trim((string)$modes['GRA']) === '') {
                $modes['GRA'] = 'Gratuit';
            }

            $rules = [];

            if (!empty($_POST['rule_label']) && is_array($_POST['rule_label'])) {
                $labels = $_POST['rule_label'];
                $actives = isset($_POST['rule_active']) ? $_POST['rule_active'] : [];
                $scopes = isset($_POST['rule_scope']) ? $_POST['rule_scope'] : [];
                $matches = isset($_POST['rule_match']) ? $_POST['rule_match'] : [];
                $values = isset($_POST['rule_value']) ? $_POST['rule_value'] : [];

                foreach ($labels as $idx => $label) {
                    $label = trim((string)$label);

                    if ($label === '') {
                        continue;
                    }

                    $scope = isset($scopes[$idx]) ? trim((string)$scopes[$idx]) : '';
                    $matchStr = isset($matches[$idx]) ? trim((string)$matches[$idx]) : '';
                    $matchArr = array_values(array_filter(array_map('trim', explode(',', $matchStr))));
                    $value = isset($values[$idx]) ? round((float)str_replace(',', '.', (string)$values[$idx]), 2) : 0;

                    if ($scope === '') {
                        continue;
                    }

                    if (!isset($allowedRuleScopes[$scope])) {
                        continue;
                    }

                    if (empty($matchArr)) {
                        $matchArr = [registrarc_default_match_for_scope($scope)];
                    }

                    $rules[] = [
                        'id' => 'R' . ($idx + 1),
                        'label' => $label,
                        'active' => !empty($actives[$idx]),
                        'scope' => $scope,
                        'match' => $matchArr,
                        'action' => [
                            'type' => 'fixed_price',
                            'value' => $value,
                        ],
                    ];
                }
            }

            $settings = [
                'module' => 'RegistrArc',
                'version' => 2,
                'tour_id' => $TourId,
                'tournament_code' => $tournamentCode,
                'exported_at' => null,
                'age_classes' => $ageClasses,
                'tarifs' => $tarifs,
                'payment_modes' => $modes,
                'rules' => $rules,
                'options' => [
                    'cap_per_archer' => isset($_POST['cap_per_archer']) ? str_replace(',', '.', $_POST['cap_per_archer']) : 0,
                ],
                'greffe' => [
                    'checkin_on_payment' => !empty($_POST['checkin_on_payment']),
                ],
                'structure' => [
                    'name' => isset($_POST['structure_name']) ? $_POST['structure_name'] : '',
                    'address' => isset($_POST['structure_address']) ? $_POST['structure_address'] : '',
                    'phone' => isset($_POST['structure_phone']) ? $_POST['structure_phone'] : '',
                    'email' => isset($_POST['structure_email']) ? $_POST['structure_email'] : '',
                    'contact' => isset($_POST['structure_contact']) ? $_POST['structure_contact'] : '',
                    'contact_phone' => isset($_POST['structure_contact_phone']) ? $_POST['structure_contact_phone'] : '',
                ],
            ];

            $settings = registrarc_config_normalize_settings($TourId, $settings, $allowedRuleScopes);

            if (registrarc_save_settings($TourId, $settings, $allowedRuleScopes)) {
                $message = "Paramètres enregistrés dans le JSON.";
                $messageType = 'success';

                // Envoi par e-mail : compte de ce poste, à part (data/mail_account.json)
                if (!registrarc_save_mail_account(registrarc_mail_posted_account($_POST))) {
                    $message = "Paramètres enregistrés, sauf l'envoi par e-mail." . registrarc_storage_error_suffix();
                    $messageType = 'error';
                }
            } else {
                $message = "Erreur lors de l'écriture du fichier JSON." . registrarc_storage_error_suffix();
                $messageType = 'error';
            }
        }
    }
}

// ---------------------------------------------------------------------------
// Valeurs actuelles
// ---------------------------------------------------------------------------
$currentSettings = registrarc_config_load_settings($TourId, $allowedRuleScopes);
$currentAgeClasses = isset($currentSettings['age_classes']) ? registrarc_normalize_age_classes($currentSettings['age_classes']) : registrarc_default_age_classes();
$currentTarifs = $currentSettings['tarifs'];
$currentModes = $currentSettings['payment_modes'];
$currentRules = $currentSettings['rules'];
$currentOptions = registrarc_normalize_pricing_options(isset($currentSettings['options']) ? $currentSettings['options'] : null);
$currentGreffe = registrarc_normalize_greffe_options(isset($currentSettings['greffe']) ? $currentSettings['greffe'] : null);
// Enregistrée pour ce concours, sinon proposée (dernier concours de ce poste, ou organisateur I@nseo)
$currentStructure = registrarc_load_structure($TourId);
// Envoi par e-mail : compte de ce poste (mot de passe jamais affiché)
$mailAccount = registrarc_load_mail_account();
$mailProviders = registrarc_mail_providers();

// Fichier d'un autre concours en attente de confirmation (partie 4)
$exchangePending = $canWrite ? registrarc_exchange_pending($TourId) : null;
$exchangeRead = $exchangePending ? registrarc_exchange_read($exchangePending['path']) : null;
$exchangeSummary = $exchangeRead && $exchangeRead['ok'] ? registrarc_exchange_summary($exchangeRead, $TourId) : null;

$ageClassesJeunesText = implode(', ', $currentAgeClasses['jeunes']);
$ageClassesAdultesText = implode(', ', $currentAgeClasses['adultes']);

$currentTarifs = registrarc_normalize_tarifs($currentTarifs);
$tarifTiers = registrarc_tarif_tiers_count($currentTarifs);
// Le bouton + ajoute des départs jusqu'au nombre de départs déclarés dans I@nseo
$tarifMaxTiers = min(registrarc_tarif_max_tiers(), max(1, $tournament['sessions'], $tarifTiers));
$tarifGroups = ['clubs_autres' => 'Clubs extérieurs', 'organizer' => 'Club organisateur'];

// ---------------------------------------------------------------------------
// Affichage
// ---------------------------------------------------------------------------
$PAGE_TITLE = "RegistrArc - Paramètres";
$IncludeJquery = true;
include('Common/Templates/head.php');
?>

<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/config_tarifs.css'); ?>">
<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/mail.css'); ?>">

<div class="registrarc-container">
    <div class="registrarc-header">
        <div>
            <div class="registrarc-header-title">Paramètres</div>
            <div class="registrarc-header-sub"><?php echo htmlspecialchars($tournamentName ?: "RegistrArc, le module de greffe pour I@nseo"); ?></div>
            <!-- Numéro du concours : c'est lui qui figure dans le nom des fichiers JSON (data/settings_<n°>.json…) -->
            <div class="registrarc-header-id">
                Concours n° <strong><?php echo intval($TourId); ?></strong><?php echo $tournamentCode !== '' ? ' · code ' . htmlspecialchars($tournamentCode) : ''; ?>
            </div>
        </div>

        <div class="header-actions">
            <a href="index.php">Liste</a>
            <a href="dashboard.php">Tableau de bord</a>
            <a href="kiosk.php">Kiosk</a>
            <a href="config_tarifs.php" class="is-active">⚙ Paramètres</a>
            <a href="aide.php#2-préparer-le-concours">? Aide</a>
        </div>
    </div>

    <?php if (!$dataDirStatus['ok']): ?>
        <div class="alert alert-warning">
            <strong>Attention :</strong>
            <?php echo htmlspecialchars($dataDirStatus['message']); ?>
        </div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo htmlspecialchars($messageType); ?>">
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <form method="POST" id="mainSettingsForm">
        <?php echo registrarc_form_fields($TourId); ?>
        <div class="settings-section" data-section="categories">
        <div class="settings-banner" id="categories" role="button" tabindex="0" aria-expanded="true" title="Replier / déplier cette partie">
            <span class="settings-banner-num">1</span>
            <div>
                <div class="settings-banner-title">Catégories</div>
                <div class="settings-banner-sub">Quelles catégories paient le tarif jeunes, lesquelles le tarif adultes</div>
            </div>
            <span class="settings-banner-chevron" aria-hidden="true"></span>
        </div>
        <div class="settings-section-body">

        <div class="card">
            <div class="card-title">Jeunes et adultes</div>
            <div class="card-help">
                Les catégories du concours, dans la colonne de leur tarif. Pour en changer une de colonne,
                faites-la <strong>glisser</strong> ou cliquez sur sa <strong>flèche</strong>.
            </div>

            <!-- Ces deux champs cachés contiennent la liste finale (jeunes / adultes), reconstruite automatiquement
                 à partir du contenu des deux colonnes ci-dessous. Ils sont utilisés tels quels par le reste du code (sauvegarde). -->
            <input type="hidden" name="age_classes_jeunes" id="age_classes_jeunes" value="<?php echo htmlspecialchars($ageClassesJeunesText); ?>">
            <input type="hidden" name="age_classes_adultes" id="age_classes_adultes" value="<?php echo htmlspecialchars($ageClassesAdultesText); ?>">

            <?php if (empty($tournamentClasses)): ?>
                <div class="card-help" style="color:#a33;">
                    Aucune catégorie avec engagement (ClAthlete ≠ 0) n'a été trouvée dans la table <code>Classes</code> pour ce tournoi.
                </div>
            <?php else: ?>
                <input
                    type="text"
                    class="age-search-input"
                    placeholder="Filtrer les catégories…"
                    oninput="filterAgeCards(this.value);"
                >

                <div class="age-transfer">
                    <div class="age-transfer-col">
                        <div class="age-transfer-col-header">
                            <span class="age-transfer-col-title">Jeunes</span>
                            <span class="age-transfer-count" id="jeunesCount">0</span>
                        </div>
                        <div
                            class="age-dropzone"
                            data-group="jeunes"
                            id="jeunesZone"
                            ondragover="handleZoneDragOver(event);"
                            ondragleave="handleZoneDragLeave(event);"
                            ondrop="handleZoneDrop(event);"
                        >
                            <?php foreach ($tournamentClasses as $class):
                                $classId = $class['id'];
                                $classLabel = $classId . ($class['description'] !== '' ? ' — ' . $class['description'] : '');
                                $isJeune = registrarc_age_category($classId, $currentAgeClasses) === 'jeunes';

                                if (!$isJeune) {
                                    continue;
                                }

                                echo registrarc_render_age_card($classId, $classLabel, 'jeunes');
                            endforeach; ?>
                        </div>
                    </div>

                    <div class="age-transfer-col">
                        <div class="age-transfer-col-header">
                            <span class="age-transfer-col-title">Adultes</span>
                            <span class="age-transfer-count" id="adultesCount">0</span>
                        </div>
                        <div
                            class="age-dropzone"
                            data-group="adultes"
                            id="adultesZone"
                            ondragover="handleZoneDragOver(event);"
                            ondragleave="handleZoneDragLeave(event);"
                            ondrop="handleZoneDrop(event);"
                        >
                            <?php foreach ($tournamentClasses as $class):
                                $classId = $class['id'];
                                $classLabel = $classId . ($class['description'] !== '' ? ' — ' . $class['description'] : '');
                                $isJeune = registrarc_age_category($classId, $currentAgeClasses) === 'jeunes';

                                if ($isJeune) {
                                    continue;
                                }

                                echo registrarc_render_age_card($classId, $classLabel, 'adultes');
                            endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        </div>
        </div>

        <div class="settings-section" data-section="tarifs">
        <div class="settings-banner" id="tarifs" role="button" tabindex="0" aria-expanded="true" title="Replier / déplier cette partie">
            <span class="settings-banner-num">2</span>
            <div>
                <div class="settings-banner-title">Tarifs d'inscription</div>
                <div class="settings-banner-sub">Le tarif simple pour tout le monde, puis les tarifs personnalisés pour certains archers</div>
            </div>
            <span class="settings-banner-chevron" aria-hidden="true"></span>
        </div>
        <div class="settings-section-body">

        <div class="card">
            <div class="card-title">Tarif simple <span class="card-title-tag">pour tous les archers</span></div>
            <div class="card-help">
                Montants en euros, centimes possibles (8,50). Avec un seul prix, <strong>chaque départ coûte ce prix</strong>.
                Pour un tarif dégressif, le bouton <strong>+</strong> ajoute le 2e départ avec son propre supplément, puis le 3e…,
                jusqu'au nombre de départs du concours dans I@nseo (<?php echo intval($tarifMaxTiers); ?> ici) ; le bouton <strong>−</strong> retire le dernier.
                Au-delà du dernier départ du tableau, chaque départ coûte le dernier supplément.
            </div>

            <input type="hidden" name="tarif_tiers" id="tarif_tiers" value="<?php echo intval($tarifTiers); ?>" data-max="<?php echo intval($tarifMaxTiers); ?>">

            <div class="grid-2" id="tarifTables">
                <?php foreach ($tarifGroups as $group => $groupLabel): ?>
                    <div class="tarif-scroll">
                        <strong><?php echo $groupLabel; ?></strong>
                        <table class="tarif-table">
                            <thead>
                                <tr>
                                    <th>Classe d'âge</th>
                                    <?php for ($i = 1; $i <= $tarifMaxTiers; $i++): ?>
                                        <th data-tier="<?php echo $i; ?>" <?php echo $i > $tarifTiers ? 'hidden' : ''; ?>>
                                            <?php if ($i === 1): ?>
                                                <span data-tier-one-label>Chaque départ</span><span data-tier-many-label hidden>1er départ</span>
                                            <?php else: ?>
                                                <?php echo 'Suppl. ' . $i . 'e départ'; ?>
                                            <?php endif; ?>
                                        </th>
                                    <?php endfor; ?>
                                    <th class="tarif-tier-buttons">
                                        <button type="button" class="tarif-tier-btn" data-tier-add title="Ajouter un départ" aria-label="Ajouter un départ">+</button>
                                        <button type="button" class="tarif-tier-btn" data-tier-remove title="Retirer le dernier départ" aria-label="Retirer le dernier départ">−</button>
                                    </th>
                                    <th data-tier-total>Total <span data-tier-count><?php echo intval($tarifTiers); ?></span> départs</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (['jeunes' => 'Jeunes', 'adultes' => 'Adultes'] as $age => $ageLabel): ?>
                                    <?php
                                    // Prix de chaque départ ; les cases au-delà des départs enregistrés
                                    // reprennent le dernier supplément (prêtes si on ajoute un départ)
                                    $steps = [];
                                    $total = 0;

                                    for ($i = 1; $i <= $tarifMaxTiers; $i++) {
                                        $steps[$i] = round(registrarc_tarif_step($currentTarifs[$group][$age], $i), 2);

                                        if ($i <= $tarifTiers) {
                                            $total = round($total + $steps[$i], 2);
                                        }
                                    }
                                    ?>
                                    <tr data-tarif-row>
                                        <td><?php echo $ageLabel; ?></td>
                                        <?php for ($i = 1; $i <= $tarifMaxTiers; $i++): ?>
                                            <td data-tier="<?php echo $i; ?>" <?php echo $i > $tarifTiers ? 'hidden' : ''; ?>>
                                                <input type="number" name="tarif[<?php echo $group; ?>][<?php echo $age; ?>][<?php echo $i; ?>]" value="<?php echo registrarc_tarif_input_value($steps[$i]); ?>" min="0" step="0.01" inputmode="decimal" class="tarif-input" aria-label="<?php echo htmlspecialchars($groupLabel . ', ' . mb_strtolower($ageLabel) . ', ' . ($i === 1 ? '1er départ' : 'supplément du ' . $i . 'e départ')); ?>">
                                            </td>
                                        <?php endfor; ?>
                                        <td></td>
                                        <td class="tarif-row-total" data-tier-total><span data-tarif-total><?php echo registrarc_format_montant($total); ?></span> €</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-title">Plafond par archer</div>
            <div class="card-help">
                Laisser à 0 pour ne pas l'utiliser. Il s'applique après le tarif normal ou la règle avancée.
            </div>

            <table>
                <tbody>
                    <tr>
                        <td style="width:34%;"><strong>Plafond par archer</strong></td>
                        <td style="width:16%;"><input type="number" name="cap_per_archer" value="<?php echo htmlspecialchars((string)$currentOptions['cap_per_archer']); ?>" min="0" step="0.01" inputmode="decimal" class="tarif-input"> €</td>
                        <td>Montant maximal payé par un archer pour l'ensemble de ses départs.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="card-title">Tarifs personnalisés <span class="card-title-tag">règles pour certains archers</span></div>
            <div class="card-help">
                Un prix spécial qui remplace le tarif simple pour les archers concernés (tarif découverte, finales, gratuité…).
                Valeurs possibles pour les portées liées aux engagements : <strong>OUI</strong> ou <strong>NON</strong>.
                <?php if (empty($finalPresence['individual']) && empty($finalPresence['team']) && empty($finalPresence['mixed'])): ?>
                    <br><strong>Aucune phase finale détectée :</strong> les règles liées aux finales ne sont pas proposées.
                <?php elseif (empty($finalPresence['individual'])): ?>
                    <br><strong>Pas de finale individuelle détectée :</strong> la règle finale individuelle n'est pas proposée.
                <?php elseif (empty($finalPresence['team'])): ?>
                    <br><strong>Pas de finale équipe détectée :</strong> la règle finale équipe n'est pas proposée.
                <?php endif; ?>
                <?php if (empty($finalPresence['mixed'])): ?>
                    <br><strong>Pas de double mixte détecté :</strong> la règle double mixte n'est pas proposée.
                <?php endif; ?>
            </div>

            <table>
                <thead>
                    <tr>
                        <th style="width:50px;">Actif</th>
                        <th>Nom</th>
                        <th style="width:210px;">Portée</th>
                        <th>Valeur</th>
                        <th style="width:100px;">Prix fixe</th>
                        <th style="width:40px;">Suppr.</th>
                    </tr>
                </thead>

                <tbody id="rulesTableBody">
                    <?php
                    $rulesRows = $currentRules;
                    $rulesRows[] = [
                        'label' => '',
                        'active' => false,
                        'scope' => 'categorie',
                        'match' => [registrarc_default_match_for_scope('categorie')],
                        'action' => ['type' => 'fixed_price', 'value' => 0],
                    ];

                    foreach ($rulesRows as $idx => $r):
                        $label = isset($r['label']) ? $r['label'] : '';
                        $active = !empty($r['active']);
                        $scope = isset($r['scope']) ? $r['scope'] : 'categorie';
                        $match = isset($r['match']) && is_array($r['match']) ? implode(',', $r['match']) : registrarc_default_match_for_scope($scope);
                        $value = isset($r['action']['value']) ? $r['action']['value'] : 0;

                        if (!isset($allowedRuleScopes[$scope])) {
                            $scope = 'categorie';
                            $match = registrarc_default_match_for_scope($scope);
                        }

                        if (trim((string)$match) === '') {
                            $match = registrarc_default_match_for_scope($scope);
                        }
                    ?>
                        <tr>
                            <td style="text-align:center;">
                                <input type="checkbox" name="rule_active[<?php echo $idx; ?>]" value="1" <?php echo $active ? 'checked' : ''; ?>>
                            </td>

                            <td>
                                <input type="text" name="rule_label[<?php echo $idx; ?>]" value="<?php echo htmlspecialchars($label); ?>" placeholder="ex : Tarif finale">
                            </td>

                            <td>
                                <select name="rule_scope[<?php echo $idx; ?>]" onchange="updateRuleDefaultValue(this)">
                                    <?php foreach ($allowedRuleScopes as $scopeCode => $scopeLabel): ?>
                                        <option
                                            value="<?php echo htmlspecialchars($scopeCode); ?>"
                                            data-default="<?php echo htmlspecialchars(registrarc_default_match_for_scope($scopeCode)); ?>"
                                            <?php echo ($scope === $scopeCode ? 'selected' : ''); ?>
                                        >
                                            <?php echo htmlspecialchars($scopeLabel); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>

                            <td>
                                <input
                                    type="text"
                                    name="rule_match[<?php echo $idx; ?>]"
                                    value="<?php echo htmlspecialchars($match); ?>"
                                    data-auto-value="1"
                                >
                            </td>

                            <td>
                                <input type="number" name="rule_value[<?php echo $idx; ?>]" value="<?php echo htmlspecialchars($value); ?>" step="0.01">
                            </td>

                            <td style="text-align:center;">
                                <button type="button" class="delete-btn" onclick="deleteRuleRow(this)">🗑</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="form-footer">
                <button type="button" class="btn-ghost" onclick="addRuleRow()">+ Ajouter une règle</button>
            </div>
        </div>

        </div>
        </div>

        <div class="settings-section" data-section="paiements">
        <div class="settings-banner" id="paiements" role="button" tabindex="0" aria-expanded="true" title="Replier / déplier cette partie">
            <span class="settings-banner-num">3</span>
            <div>
                <div class="settings-banner-title">Paiements et factures</div>
                <div class="settings-banner-sub">Les moyens de paiement acceptés, ce que fait la validation d'un paiement, la structure qui émet les factures et leur envoi par e-mail</div>
            </div>
            <span class="settings-banner-chevron" aria-hidden="true"></span>
        </div>
        <div class="settings-section-body">

        <div class="card">
            <div class="card-title">Modes de paiement</div>
            <div class="card-help">
                Le logo se choisit tout seul d'après le code. Codes recommandés :
                <?php foreach (['ESP' => 'Espèces', 'CHQ' => 'Chèque', 'VIR' => 'Virement', 'CB' => 'Carte bancaire', 'HA' => 'HelloAsso', 'ANCV' => 'Chèques-vacances', 'GRA' => 'Gratuit'] as $pmCode => $pmLabel): ?>
                    <span class="pm-chip"><?php echo registrarc_payment_icon($pmCode); ?><strong><?php echo $pmCode; ?></strong> <?php echo $pmLabel; ?></span>
                <?php endforeach; ?>
            </div>

            <!-- Logos par famille, pour le code saisi dans une ligne (assets/js/config_tarifs.js) -->
            <script type="application/json" id="pmIcons"><?php
                $pmFamilies = [];
                foreach (['ESP', 'ESPECES', 'LIQ', 'CASH', 'CHQ', 'CHEQUE', 'CHEQ', 'CH', 'VIR', 'VIREMENT', 'VIRT', 'SEPA', 'CB', 'CARTE', 'TPE', 'CARD', 'SUMUP', 'GRA', 'GRATUIT', 'OFFERT', 'HA', 'HELLOASSO', 'PAYPAL', 'WEB', 'LIGNE', 'EN_LIGNE', 'ANCV', 'CV', 'CHQV', 'BON', 'PASS', 'COUPON'] as $knownCode) {
                    $pmFamilies[$knownCode] = registrarc_payment_icon_family($knownCode);
                }
                echo json_encode(['svgs' => registrarc_payment_icon_svgs(), 'codes' => $pmFamilies], JSON_HEX_TAG | JSON_HEX_AMP);
            ?></script>

            <table class="pm-table">
                <thead>
                    <tr>
                        <th style="width:46px;"></th>
                        <th style="width:25%;">Code</th>
                        <th>Libellé</th>
                        <th style="width:40px;">Suppr.</th>
                    </tr>
                </thead>

                <tbody id="pmTableBody">
                    <?php
                    $rows = $currentModes;

                    if (!isset($rows['GRA'])) {
                        $rows['GRA'] = 'Gratuit';
                    }

                    $rows[''] = '';

                    foreach ($rows as $code => $label):
                        $code = trim((string)$code);
                        $label = trim((string)$label);
                        $isProtectedGra = ($code === 'GRA');
                    ?>
                        <tr>
                            <td class="pm-icon-cell"><?php echo registrarc_payment_icon($code); ?></td>
                            <td>
                                <input
                                    type="text"
                                    name="pm_code[]"
                                    value="<?php echo htmlspecialchars($code); ?>"
                                    placeholder="ESP"
                                    <?php echo $isProtectedGra ? 'readonly data-protected-code="GRA"' : ''; ?>
                                >
                            </td>
                            <td>
                                <input
                                    type="text"
                                    name="pm_label[]"
                                    value="<?php echo htmlspecialchars($label); ?>"
                                    placeholder="Espèces"
                                >
                            </td>
                            <td style="text-align:center;">
                                <?php if ($isProtectedGra): ?>
                                    <button type="button" class="delete-btn" disabled title="Le mode GRA / Gratuit est protégé">🔒</button>
                                <?php else: ?>
                                    <button type="button" class="delete-btn" onclick="deletePaymentModeRow(this)">🗑</button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <div class="form-footer">
                <button type="button" class="btn-ghost" onclick="addPaymentModeRow()">+ Ajouter un mode</button>
            </div>
        </div>

        <div class="card">
            <div class="card-title">Validation d'un paiement et passage au greffe</div>
            <div class="card-help">
                Le passage au greffe se pointe dans la liste des engagements, vue <strong>Par archer</strong>.
            </div>

            <label class="greffe-option">
                <input type="checkbox" name="checkin_on_payment" value="1" <?php echo $currentGreffe['checkin_on_payment'] ? 'checked' : ''; ?>>
                <span>
                    <strong>Valider un paiement pointe aussi l'archer au greffe</strong><br>
                    <span class="greffe-option-help">Quand un paiement est validé depuis la liste ou le Kiosk, l'archer est noté comme présenté au greffe pour ce départ.
                    Un paiement importé (HelloAsso, autre poste) ne pointe personne : l'archer n'est pas forcément venu. Supprimer le paiement retire aussi le pointage.</span>
                </span>
            </label>
        </div>

        <?php // Structure qui émet les factures : registrarc_load_structure(), reprise par invoice.php ?>
        <div class="card" id="structure">
            <div class="card-title">Structure qui émet les factures</div>
            <div class="card-help">
                Reprise en haut de chaque facture, avant le concours et le client. Ce qui reste vide n'apparaît pas.
            </div>

            <div class="structure-grid">
                <label class="structure-field is-wide">
                    <span>Nom de la structure</span>
                    <input type="text" name="structure_name" maxlength="120" value="<?php echo htmlspecialchars($currentStructure['name']); ?>" placeholder="Arc Club…">
                    <small>Pré-rempli avec celui du dernier concours, ou l'organisateur saisi dans I@nseo ; modifiable. Vide : l'organisateur d'I@nseo.</small>
                </label>
                <label class="structure-field is-wide">
                    <span>Adresse</span>
                    <textarea name="structure_address" rows="2" maxlength="300" placeholder="Rue&#10;Code postal Ville"><?php echo htmlspecialchars($currentStructure['address']); ?></textarea>
                </label>
                <label class="structure-field">
                    <span>Téléphone</span>
                    <input type="text" inputmode="tel" name="structure_phone" maxlength="40" value="<?php echo htmlspecialchars($currentStructure['phone']); ?>">
                </label>
                <label class="structure-field">
                    <span>Email</span>
                    <input type="text" inputmode="email" name="structure_email" maxlength="120" value="<?php echo htmlspecialchars($currentStructure['email']); ?>">
                </label>
                <label class="structure-field">
                    <span>Contact (nom, fonction)</span>
                    <input type="text" name="structure_contact" maxlength="120" value="<?php echo htmlspecialchars($currentStructure['contact']); ?>" placeholder="Nom, trésorier">
                </label>
                <label class="structure-field">
                    <span>Téléphone du contact <em>(si différent)</em></span>
                    <input type="text" inputmode="tel" name="structure_contact_phone" maxlength="40" value="<?php echo htmlspecialchars($currentStructure['contact_phone']); ?>">
                </label>
            </div>
        </div>

        <?php // Envoi par e-mail : compte de ce poste (data/mail_account.json, jamais exporté), lib/registrarc_mail.inc.php ?>
        <div class="card" id="mail">
            <div class="card-title">Envoi par e-mail <?php echo registrarc_mail_preview_badge(); ?></div>
            <div class="card-help">
                Pour envoyer les factures et les feuilles de marque depuis le module, avec <strong>votre</strong> boîte mail : rien à payer.
                Réglage propre à ce poste et commun à tous ses concours ; il n'est jamais exporté. Suivi des envois : Tableau de bord, vue Envois.
            </div>

            <div class="mail-grid">
                <label class="mail-field is-wide">
                    <span>Votre messagerie</span>
                    <select name="mail_provider" id="mailProvider" data-presets="<?php echo htmlspecialchars(json_encode($mailProviders, JSON_UNESCAPED_UNICODE)); ?>">
                        <?php foreach ($mailProviders as $code => $provider): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>" <?php echo $mailAccount['provider'] === $code ? 'selected' : ''; ?>><?php echo htmlspecialchars($provider['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="mail-field">
                    <span>Serveur d'envoi</span>
                    <input type="text" name="mail_host" id="mailHost" maxlength="120" value="<?php echo htmlspecialchars($mailAccount['host']); ?>" placeholder="ssl0.ovh.net" autocomplete="off">
                </label>
                <label class="mail-field">
                    <span>Port</span>
                    <input type="text" inputmode="numeric" name="mail_port" id="mailPort" maxlength="5" value="<?php echo intval($mailAccount['port']); ?>">
                </label>
                <label class="mail-field">
                    <span>Sécurité</span>
                    <select id="mailSecurity">
                        <option value="ssl" <?php echo $mailAccount['security'] === 'ssl' ? 'selected' : ''; ?>>SSL/TLS</option>
                        <option value="starttls" <?php echo $mailAccount['security'] === 'starttls' ? 'selected' : ''; ?>>STARTTLS</option>
                    </select>
                    <input type="hidden" name="mail_security" id="mailSecurityValue" value="<?php echo htmlspecialchars($mailAccount['security']); ?>">
                </label>
                <div class="mail-pair">
                    <label class="mail-field">
                        <span>Adresse d'envoi <em>(votre identifiant)</em></span>
                        <input type="email" name="mail_from" maxlength="120" value="<?php echo htmlspecialchars($mailAccount['from']); ?>" placeholder="adresse@exemple.fr" autocomplete="off">
                    </label>
                    <label class="mail-field">
                        <span id="mailPasswordLabel">Mot de passe</span>
                        <?php // Jamais renvoyé à la page : vide = garder celui enregistré ?>
                        <input type="password" name="mail_password" maxlength="200" autocomplete="new-password" placeholder="<?php echo $mailAccount['password'] !== '' ? 'Enregistré : laisser vide pour le garder' : ''; ?>">
                    </label>
                </div>
                <label class="mail-field is-wide">
                    <span>Nom affiché chez le destinataire</span>
                    <input type="text" name="mail_from_name" maxlength="120" value="<?php echo htmlspecialchars($mailAccount['from_name']); ?>" placeholder="<?php echo htmlspecialchars($currentStructure['name']); ?>">
                    <small>Vide : le nom de la structure qui émet les factures.</small>
                </label>
            </div>

            <div class="mail-help" id="mailHelp"><span id="mailHelpText"><?php echo htmlspecialchars($mailProviders[$mailAccount['provider']]['help']); ?></span>
                <a href="aide.php#obtenir-un-mot-de-passe-dapplication" target="_blank" rel="noopener" id="mailHelpGuide"<?php echo empty($mailProviders[$mailAccount['provider']]['guide']) ? ' hidden' : ''; ?>>Comment obtenir ce mot de passe ?</a></div>

            <label class="mail-option">
                <input type="checkbox" name="mail_bcc" value="1" <?php echo $mailAccount['bcc'] ? 'checked' : ''; ?>>
                <span><strong>M'envoyer une copie de chaque e-mail</strong><br><span>Copie cachée à l'adresse d'envoi : les archives du club.</span></span>
            </label>

            <div class="mail-subtitle">Message envoyé</div>
            <div class="mail-grid">
                <label class="mail-field is-wide">
                    <span>Objet</span>
                    <input type="text" name="mail_subject" maxlength="200" value="<?php echo htmlspecialchars($mailAccount['subject']); ?>">
                </label>
                <label class="mail-field is-wide">
                    <span>Texte</span>
                    <textarea name="mail_body" rows="7" maxlength="4000"><?php echo htmlspecialchars($mailAccount['body']); ?></textarea>
                </label>
            </div>
            <div class="mail-vars">
                Remplacés à l'envoi : <code>{archer}</code> prénom et nom (plusieurs archers : leur club, sinon « Madame, Monsieur »), <code>{concours}</code> nom du concours,
                <code>{pieces}</code> « votre facture », « votre feuille de marque » ou les deux, <code>{structure}</code> nom affiché.
            </div>

            <?php // Test et oubli : formulaire à part (#mailActionsForm), jamais déclenchés par Entrée ni par Enregistrer ?>
            <?php if ($canWrite): ?>
                <div class="mail-test">
                    <button type="submit" form="mailActionsForm" name="mail_test" value="1" class="btn-ghost" id="mailTestButton" data-ready="<?php echo $mailAccount['saved'] && registrarc_mail_account_problem($mailAccount) === '' ? '1' : '0'; ?>">Envoyer un e-mail de test</button>
                    <?php if ($mailAccount['password'] !== ''): ?>
                        <button type="submit" form="mailActionsForm" name="mail_forget" value="1" class="btn-ghost mail-forget" onclick="return confirm('Effacer le mot de passe d\'envoi enregistré sur cet ordinateur ? Aucun e-mail ne partira tant qu\'un nouveau ne sera pas enregistré.');">Oublier le mot de passe</button>
                    <?php endif; ?>
                    <span class="mail-vars" id="mailTestHint" data-text="Avec le réglage enregistré : un e-mail part vers l'adresse d'envoi, rien n'est modifié.">Avec le réglage enregistré : un e-mail part vers l'adresse d'envoi, rien n'est modifié.</span>
                </div>
            <?php endif; ?>
        </div>

        </div>
        </div>

    </form>

    <?php if ($canWrite): ?>
        <?php // Envoi par e-mail : e-mail de test, oubli du mot de passe (boutons de la carte, attribut form) ?>
        <form method="POST" action="#mail" id="mailActionsForm"><?php echo registrarc_form_fields($TourId); ?></form>
    <?php endif; ?>

    <div class="settings-section" data-section="export"<?php echo $exchangePending ? ' data-force-open="1"' : ''; ?>>
    <div class="settings-banner" id="export" role="button" tabindex="0" aria-expanded="true" title="Replier / déplier cette partie">
        <span class="settings-banner-num">4</span>
        <div>
            <div class="settings-banner-title">Export / Import du concours</div>
            <div class="settings-banner-sub">Un seul fichier .zip : paramètres, paiements des engagements et sauvegarde complète</div>
        </div>
        <span class="settings-banner-chevron" aria-hidden="true"></span>
    </div>
    <div class="settings-section-body">

    <?php if ($exchangePending): ?>
        <!-- Fichier d'un autre concours : rien n'est importé sans confirmation -->
        <div class="card exchange-preview">
            <div class="card-title">Ce fichier ne correspond pas au concours ouvert</div>
            <div class="alert alert-warning">
                <?php if ($exchangeSummary): ?>
                    « <?php echo htmlspecialchars($exchangePending['name']); ?> » vient du concours
                    <strong><?php echo htmlspecialchars($exchangeSummary['code'] !== '' ? $exchangeSummary['code'] : '?'); ?></strong><?php echo $exchangeSummary['exported_at'] !== '' ? ', exporté le ' . htmlspecialchars(date('d/m/Y à H:i', strtotime($exchangeSummary['exported_at']))) : ''; ?> ;
                    le concours ouvert est <strong><?php echo htmlspecialchars($tournamentCode); ?></strong>.
                    L'importer remplacera les paramètres et les paiements de ce concours.
                <?php else: ?>
                    <?php echo htmlspecialchars($exchangeRead ? $exchangeRead['error'] : 'Fichier illisible.'); ?>
                <?php endif; ?>
            </div>

            <form method="POST" action="#export" class="form-footer">
                <?php echo registrarc_form_fields($TourId); ?>
                <?php if ($exchangeSummary): ?>
                    <button type="submit" name="exchange_apply" value="1" class="btn-warning">Importer quand même</button>
                <?php endif; ?>
                <button type="submit" name="exchange_cancel" value="1" class="btn-ghost">Annuler</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-title">Fichier du concours</div>

        <div class="exchange-buttons">
            <a href="?action=export" class="btn-primary">Exporter</a>

            <?php if ($canWrite && !$exchangePending): ?>
                <!-- Importer : choisir le fichier lance l'import tout de suite -->
                <form method="POST" action="#export" enctype="multipart/form-data">
                    <?php echo registrarc_form_fields($TourId); ?>
                    <input type="hidden" name="exchange_upload" value="1">
                    <input type="file" name="exchange_file" id="exchange_file" accept=".zip,.json,application/zip,application/json" class="exchange-file" onchange="if (this.files.length) { this.form.submit(); }">
                    <label for="exchange_file" class="btn-warning">Importer</label>
                </form>
            <?php endif; ?>
        </div>
    </div>

    </div>
    </div>

    <!-- Toujours en dernier et toujours visible ; relié au formulaire principal par form= -->
    <div class="form-footer settings-save-bar">
        <?php if ($canWrite): ?>
            <button type="submit" form="mainSettingsForm" name="save_settings" value="1" class="btn-success">
                Enregistrer les paramètres
            </button>
        <?php else: ?>
            <span class="chip">Lecture seule : modification réservée aux droits en écriture</span>
        <?php endif; ?>

        <a href="index.php" class="back-link">← Retour à la liste des engagements</a>
    </div>

    <div class="settings-version">RegistrArc <?php echo htmlspecialchars(registrarc_local_version_number()); ?></div>
</div>

<script>const registrarcAllowedRuleScopes = <?php echo json_encode($allowedRuleScopes, JSON_UNESCAPED_UNICODE); ?>;</script>
<script src="<?php echo registrarc_asset_url('assets/js/config_tarifs.js'); ?>"></script>
<script src="<?php echo registrarc_asset_url('assets/js/mail.js'); ?>"></script>

<?php include('Common/Templates/tail.php'); ?>