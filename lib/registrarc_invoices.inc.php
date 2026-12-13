<?php
// ============================================================================
// RegistrArc - lib/registrarc_invoices.inc.php
// Factures émises : numérotation propre à chaque concours, qui repart à 001,
// et copie figée de chaque facture pour la réimprimer à l'identique.
//
// Numéro : {code du concours}-{n° d'ordre}-{AAAAMMJJ}-{HHMM}
//          ex. 26-0042-003-20261213-0745
// Les factures émises avant ce format gardent leur numéro (2026-0012).
//
// Un fichier par concours : data/invoices_{TourId}.json
// { "sequences": { "26-0042": 3 },
//   "invoices": { "26-0042-003-20261213-0745": { … } } }
// "sequences" : dernier n° d'ordre par code de concours (le code peut changer).
//
// Jusqu'à la version 1.3.0, un seul registre data/invoices.json servait à tous
// les concours : il est réparti dans les fichiers par concours au premier accès,
// puis gardé sous le nom invoices.json.migre.
// ============================================================================

function registrarc_invoices_file_path($TourId) {
    return registrarc_data_dir() . '/invoices_' . intval($TourId) . '.json';
}

function registrarc_invoices_legacy_path() {
    return registrarc_data_dir() . '/invoices.json';
}

function registrarc_load_invoice_registry($TourId) {
    registrarc_invoices_migrate_legacy();

    $data = registrarc_load_json_file(registrarc_invoices_file_path($TourId));

    return [
        'sequences' => isset($data['sequences']) && is_array($data['sequences']) ? $data['sequences'] : [],
        'invoices' => isset($data['invoices']) && is_array($data['invoices']) ? $data['invoices'] : [],
    ];
}

// Ajoute une facture au registre d'un concours si son numéro n'y est pas déjà.
// Le compteur de sa série ne redescend jamais.
function registrarc_invoice_merge(array &$registry, $number, array $invoice, $TourId) {
    foreach (['sequences', 'invoices'] as $key) {
        if (!isset($registry[$key]) || !is_array($registry[$key])) {
            $registry[$key] = [];
        }
    }

    $number = (string)$number;

    if ($number === '' || isset($registry['invoices'][$number])) {
        return false;
    }

    $seq = registrarc_invoice_sequence_of($number, $invoice);

    if ($seq !== null) {
        $current = isset($registry['sequences'][$seq['series']]) ? intval($registry['sequences'][$seq['series']]) : 0;
        $registry['sequences'][$seq['series']] = max($current, $seq['sequence']);
    }

    $invoice['tour_id'] = intval($TourId);
    $registry['invoices'][$number] = $invoice;

    return true;
}

// Répartit l'ancien registre commun dans un fichier par concours, une seule fois.
// Retourne false si l'ancien registre est illisible ou si une écriture échoue :
// il reste alors en place et la reprise sera retentée au prochain accès.
function registrarc_invoices_migrate_legacy() {
    $legacy = registrarc_invoices_legacy_path();

    if (!is_file($legacy)) {
        return true;
    }

    $lock = @fopen($legacy . '.lock', 'c');

    if ($lock === false || !flock($lock, LOCK_EX)) {
        if ($lock !== false) {
            fclose($lock);
        }

        registrarc_storage_error('Reprise de ' . basename($legacy) . ' impossible : verrouillage refusé.');
        return false;
    }

    $ok = true;
    $done = false;

    try {
        // Déjà réparti par une autre requête pendant l'attente du verrou
        if (!is_file($legacy)) {
            return true;
        }

        $data = registrarc_storage_read($legacy);

        if ($data === null) {
            registrarc_storage_error(basename($legacy) . ' est illisible : les factures ne sont pas réparties par concours.');
            return false;
        }

        $sequences = isset($data['sequences']) && is_array($data['sequences']) ? $data['sequences'] : [];
        $byTour = [];

        foreach ((isset($data['invoices']) && is_array($data['invoices']) ? $data['invoices'] : []) as $number => $invoice) {
            if (is_array($invoice)) {
                $byTour[isset($invoice['tour_id']) ? intval($invoice['tour_id']) : 0][(string)$number] = $invoice;
            }
        }

        foreach ($byTour as $tourId => $invoices) {
            $ok = registrarc_update_json_file(registrarc_invoices_file_path($tourId), function (array &$registry) use ($invoices, $sequences, $tourId) {
                foreach ($invoices as $number => $invoice) {
                    registrarc_invoice_merge($registry, $number, $invoice, $tourId);

                    // Compteur de l'ancien registre pour cette série, s'il était plus haut
                    $seq = registrarc_invoice_sequence_of($number, $invoice);

                    if ($seq !== null && isset($sequences[$seq['series']])) {
                        $registry['sequences'][$seq['series']] = max(intval($registry['sequences'][$seq['series']]), intval($sequences[$seq['series']]));
                    }
                }
            }) && $ok;
        }

        if ($ok) {
            $kept = $legacy . '.migre';

            if (file_exists($kept)) {
                $kept .= '-' . date('Ymd-His');
            }

            $done = @rename($legacy, $kept);

            if ($done) {
                @unlink($legacy . '.bak');
            } else {
                registrarc_storage_error('Factures réparties par concours, mais ' . basename($legacy) . ' n\'a pas pu être renommé.');
            }
        }
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }

    if ($done) {
        @unlink($legacy . '.lock');
    }

    return $ok;
}

// Série d'un concours : son code I@nseo réduit aux caractères sûrs, T{id} à défaut
function registrarc_invoice_series($TourId) {
    $code = registrarc_safe_filename_part(registrarc_current_tournament_code());

    return $code !== '' ? $code : 'T' . intval($TourId);
}

function registrarc_invoice_number($series, $sequence, $timestamp) {
    return $series . '-' . str_pad((string)intval($sequence), 3, '0', STR_PAD_LEFT) . '-' . date('Ymd-Hi', $timestamp);
}

// Série et n° d'ordre d'une facture : champs enregistrés, sinon lus dans le numéro.
// null pour un ancien numéro (2026-0012) ou un numéro illisible.
function registrarc_invoice_sequence_of($number, array $invoice = []) {
    if (isset($invoice['series'], $invoice['sequence']) && (string)$invoice['series'] !== '') {
        return ['series' => (string)$invoice['series'], 'sequence' => intval($invoice['sequence'])];
    }

    if (preg_match('/^(.+)-(\d{3,})-\d{8}-\d{4}$/', (string)$number, $m)) {
        return ['series' => $m[1], 'sequence' => intval($m[2])];
    }

    return null;
}

// $snapshot : contenu figé (lignes, total, destinataires, concours)
// Retourne le numéro attribué, ou '' en cas d'échec
function registrarc_issue_invoice($TourId, array $ids, array $snapshot) {
    $number = '';
    $series = registrarc_invoice_series($TourId);
    $now = time();

    // Sans la reprise de l'ancien registre, le n° d'ordre repartirait à 001
    if (!registrarc_invoices_migrate_legacy()) {
        return '';
    }

    $saved = registrarc_update_json_file(registrarc_invoices_file_path($TourId), function (array &$registry) use ($TourId, $ids, $snapshot, $series, $now, &$number) {
        foreach (['sequences', 'invoices'] as $key) {
            if (!isset($registry[$key]) || !is_array($registry[$key])) {
                $registry[$key] = [];
            }
        }

        $next = isset($registry['sequences'][$series]) ? intval($registry['sequences'][$series]) : 0;

        do {
            $next++;
            $number = registrarc_invoice_number($series, $next, $now);
        } while (isset($registry['invoices'][$number]));

        $registry['sequences'][$series] = $next;

        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        $registry['invoices'][$number] = [
            'number' => $number,
            'series' => $series,
            'sequence' => $next,
            'tour_id' => intval($TourId),
            'tour_code' => registrarc_current_tournament_code(),
            'engagement_ids' => $ids,
            'issued_at' => date('Y-m-d H:i:s', $now),
            'operator' => registrarc_operator_name(),
            'snapshot' => $snapshot,
        ];
    });

    return $saved ? $number : '';
}

function registrarc_find_invoice($TourId, $number) {
    $registry = registrarc_load_invoice_registry($TourId);
    $number = (string)$number;

    return isset($registry['invoices'][$number]) ? $registry['invoices'][$number] : null;
}

// Factures émises pour ce concours, de la plus récente à la plus ancienne
function registrarc_invoices_for_tour($TourId) {
    $out = [];

    foreach (registrarc_load_invoice_registry($TourId)['invoices'] as $number => $invoice) {
        if (is_array($invoice)) {
            $out[$number] = $invoice;
        }
    }

    uksort($out, function ($a, $b) use ($out) {
        $da = isset($out[$a]['issued_at']) ? (string)$out[$a]['issued_at'] : '';
        $db = isset($out[$b]['issued_at']) ? (string)$out[$b]['issued_at'] : '';
        $sa = registrarc_invoice_sequence_of($a, $out[$a]);
        $sb = registrarc_invoice_sequence_of($b, $out[$b]);

        return strcmp($db, $da)
            ?: (($sb ? $sb['sequence'] : 0) <=> ($sa ? $sa['sequence'] : 0))
            ?: strnatcmp((string)$b, (string)$a);
    });

    return $out;
}

// Facture déjà émise pour exactement ces engagements, ou null
function registrarc_invoice_for_ids($TourId, array $ids) {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    sort($ids);

    foreach (registrarc_invoices_for_tour($TourId) as $invoice) {
        if ($invoice['engagement_ids'] === $ids) {
            return $invoice;
        }
    }

    return null;
}

// ---------------------------------------------------------------------------
// Lignes de la facture (calcul commun : aperçu, émission, envoi par e-mail)
// ---------------------------------------------------------------------------
function registrarc_invoice_rows($TourId, array $engagementIds, array $paymentModes) {
    $wanted = array_flip(array_map('intval', $engagementIds));
    $rows = [];

    // Ordre licence / départ / cible, comme dans la liste
    foreach (registrarc_load_engagements($TourId) as $id => $e) {
        if (!isset($wanted[$id])) {
            continue;
        }

        $method = $e['payment_method'];
        $specialLabel = registrarc_engagement_special_label($e);

        $rows[] = [
            'engagement_id' => $id,
            'licence' => $e['licence'],
            'nom' => $e['nom'],
            'prenom' => $e['prenom'],
            'categorie' => $e['categorie'],
            'club' => $e['club'],
            'country_code' => $e['country_code'],
            'session_no' => $e['session'],
            'numero_engagement' => $e['numero'],
            'session_label' => $e['session'] !== '' ? 'Départ ' . $e['session'] : '—',
            'target_label' => $e['target_label'],
            'payment_status_label' => registrarc_state_label($e['state']),
            'payment_method' => $method,
            'payment_method_label' => $method !== '' ? (isset($paymentModes[$method]) ? $paymentModes[$method] : $method) : '—',
            'tarif_rule_label' => $specialLabel,
            'tarif_type_label' => $specialLabel !== '' ? ($e['rule_count'] > 1 ? 'Cumul : ' : '') . $specialLabel : 'Standard',
            'tarif_type_class' => $specialLabel !== '' ? 'tarif-rule' : 'tarif-standard',
            'amount' => $e['amount'],
            // Signalé absent (Kiosk ou liste) et pas passé au greffe, comme dans la liste
            'absent' => $e['absent'] !== '' && $e['checked_in'] === '',
        ];
    }

    return $rows;
}

// Facture groupée : plusieurs archers. Un archer et ses départs : facture individuelle.
function registrarc_invoice_is_grouped(array $rows) {
    $archers = [];

    foreach ($rows as $row) {
        $licence = trim((string)$row['licence']);
        $archers[$licence !== '' ? $licence : 'n:' . $row['nom'] . '|' . $row['prenom']] = true;
    }

    return count($archers) > 1;
}

// ---------------------------------------------------------------------------
// Destinataire groupé par club
// ---------------------------------------------------------------------------
function registrarc_build_invoice_customer_groups(array $rows) {
    $groups = [];

    foreach ($rows as $row) {
        $club = trim((string)$row['club']);

        if ($club === '') {
            $club = 'Sans club';
        }

        $archer = trim($row['nom'] . ' ' . $row['prenom']);

        if ($archer === '') {
            continue;
        }

        if (!isset($groups[$club])) {
            $groups[$club] = [];
        }

        $groups[$club][$archer] = true;
    }

    $out = [];

    foreach ($groups as $club => $archers) {
        $list = array_keys($archers);
        sort($list, SORT_NATURAL | SORT_FLAG_CASE);

        $out[] = [
            'club' => $club,
            'archers' => $list,
        ];
    }

    usort($out, function($a, $b) {
        return strcmp($a['club'], $b['club']);
    });

    return $out;
}
