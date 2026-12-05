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
// Fichier : data/invoices.json
// { "sequences": { "26-0042": 3 }, "counters": { "2026": 12 },
//   "invoices": { "26-0042-003-20261213-0745": { … } } }
// "counters" : ancien compteur par année, gardé pour les anciennes factures.
// ============================================================================

function registrarc_invoices_file_path() {
    return registrarc_data_dir() . '/invoices.json';
}

function registrarc_load_invoice_registry() {
    $data = registrarc_load_json_file(registrarc_invoices_file_path());

    return [
        'sequences' => isset($data['sequences']) && is_array($data['sequences']) ? $data['sequences'] : [],
        'counters' => isset($data['counters']) && is_array($data['counters']) ? $data['counters'] : [],
        'invoices' => isset($data['invoices']) && is_array($data['invoices']) ? $data['invoices'] : [],
    ];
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

    $saved = registrarc_update_json_file(registrarc_invoices_file_path(), function (array &$registry) use ($TourId, $ids, $snapshot, $series, $now, &$number) {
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

function registrarc_find_invoice($number) {
    $registry = registrarc_load_invoice_registry();

    return isset($registry['invoices'][$number]) ? $registry['invoices'][$number] : null;
}

// Factures émises pour ce concours, de la plus récente à la plus ancienne
function registrarc_invoices_for_tour($TourId) {
    $out = [];

    foreach (registrarc_load_invoice_registry()['invoices'] as $number => $invoice) {
        if (intval($invoice['tour_id']) === intval($TourId)) {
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
