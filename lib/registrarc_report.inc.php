<?php
// ============================================================================
// RegistrArc - lib/registrarc_report.inc.php
// Bilan de fin de concours pour le trésorier (page bilan.php) : tout ce qui
// concerne l'argent du concours sur une seule page imprimable.
//
// Aucun calcul nouveau : les montants viennent de registrarc_load_engagements(),
// la caisse du journal, les remises, clôtures et factures de leurs registres.
// ============================================================================

// Retourne le bilan complet du concours (voir les clés ci-dessous)
function registrarc_build_report($TourId) {
    $engagements = registrarc_load_engagements($TourId, true);
    $journal = registrarc_load_journal($TourId);

    $report = [
        'counts' => ['total' => 0, 'paid' => 0, 'due' => 0, 'free' => 0, 'refunded' => 0],
        'absent' => 0,           // engagements signalés absents
        'removed' => 0,          // supprimés d'I@nseo, gardés pour leur paiement
        'collected' => 0.0,
        'remaining' => 0.0,
        'expected' => 0.0,
        'by_mode' => [],         // [mode => ['count', 'amount']] engagements payés
        'refunds' => [],         // [mode de remboursement => ['count', 'amount']]
        'journal' => [],         // [mode => ['payment', 'cancel', 'refund', 'net']] mouvements de caisse
        'journal_net' => 0.0,
        'journal_gap' => 0.0,    // encaissé actuel - net du journal (paiements antérieurs au journal, tarifs changés)
        'cheques_pending' => ['count' => 0, 'amount' => 0.0],
        'deposits' => [],
        'deposits_total' => 0.0,
        'closures' => [],
        'closures_gap' => 0.0,   // somme des écarts d'espèces comptées
        'invoices' => [],
        'invoices_total' => 0.0,
        'due_by_club' => [],     // [club => ['count', 'amount']], du plus gros au plus petit
        'closed' => registrarc_is_closed($TourId),
    ];

    foreach ($engagements as $e) {
        // Supprimés d'I@nseo : comptés dans l'argent seulement, comme au tableau de bord
        $removed = !empty($e['removed']);

        if ($removed) {
            $report['removed']++;
        } else {
            $report['counts']['total']++;
            $report['counts'][$e['state']]++;
            $report['absent'] += empty($e['absent']) ? 0 : 1;
        }

        if ($e['state'] === 'paid') {
            $amount = (float)$e['amount'];
            $mode = $e['payment_method'];
            $report['collected'] += $amount;
            registrarc_report_add($report['by_mode'], $mode, $amount);

            if ($mode === 'CHQ' && $e['deposit_id'] === '') {
                $report['cheques_pending']['count']++;
                $report['cheques_pending']['amount'] += $amount;
            }
        } elseif ($e['state'] === 'due' && !$removed) {
            $report['remaining'] += (float)$e['amount_due'];
            registrarc_report_add($report['due_by_club'], $e['club'] !== '' ? $e['club'] : 'Sans club', (float)$e['amount_due']);
        } elseif ($e['state'] === 'refunded') {
            $payment = $e['payment'];
            $mode = isset($payment['refund_method']) ? (string)$payment['refund_method'] : '';
            registrarc_report_add($report['refunds'], $mode, isset($payment['refund_amount']) ? (float)$payment['refund_amount'] : 0.0);
        }
    }

    $report['expected'] = $report['collected'] + $report['remaining'];

    // Mouvements de caisse du journal, par mode
    foreach ($journal as $entry) {
        if (!isset($entry['type']) || !registrarc_journal_is_cash($entry['type'])) {
            continue;
        }

        $mode = isset($entry['method']) ? (string)$entry['method'] : '';
        $amount = isset($entry['amount']) ? (float)$entry['amount'] : 0.0;

        if (!isset($report['journal'][$mode])) {
            $report['journal'][$mode] = ['payment' => 0.0, 'cancel' => 0.0, 'refund' => 0.0, 'net' => 0.0];
        }

        // Remboursement annulé : remis dans la colonne des remboursements (montant positif)
        $type = $entry['type'] === 'refund_cancel' ? 'refund' : $entry['type'];
        $report['journal'][$mode][$type] = round($report['journal'][$mode][$type] + $amount, 2);
        $report['journal'][$mode]['net'] = round($report['journal'][$mode]['net'] + $amount, 2);
        $report['journal_net'] += $amount;
    }

    // Remboursements : sortis de la caisse, donc soustraits de l'encaissé net
    $refunded = 0.0;

    foreach ($report['refunds'] as $line) {
        $refunded += $line['amount'];
    }

    $report['journal_gap'] = round($report['collected'] - $report['journal_net'], 2);

    // Remises de chèques déposées
    $deposits = array_values(registrarc_load_deposits($TourId));
    usort($deposits, function ($a, $b) {
        return intval($a['number']) - intval($b['number']);
    });

    foreach ($deposits as $deposit) {
        $report['deposits'][] = $deposit;
        $report['deposits_total'] += (float)$deposit['total'];
    }

    // Clôtures de caisse
    foreach (registrarc_load_closures($TourId) as $closure) {
        $report['closures'][] = $closure;

        if (isset($closure['cash_difference']) && $closure['cash_difference'] !== null) {
            $report['closures_gap'] += (float)$closure['cash_difference'];
        }
    }

    // Factures émises
    foreach (registrarc_invoices_for_tour($TourId) as $number => $invoice) {
        $names = [];

        foreach ($invoice['snapshot']['rows'] as $row) {
            $names[trim($row['nom'] . ' ' . $row['prenom'])] = true;
        }

        $report['invoices'][] = [
            'number' => (string)$number,
            'issued_at' => (string)$invoice['issued_at'],
            'archers' => array_keys($names),
            'total' => (float)$invoice['snapshot']['total'],
        ];
        $report['invoices_total'] += (float)$invoice['snapshot']['total'];
    }

    uasort($report['due_by_club'], function ($a, $b) {
        return $b['amount'] <=> $a['amount'] ?: $b['count'] <=> $a['count'];
    });

    ksort($report['by_mode']);
    ksort($report['journal']);

    // Arrondis au centime une fois les sommes faites
    foreach (['collected', 'remaining', 'expected', 'journal_net', 'deposits_total', 'closures_gap', 'invoices_total'] as $key) {
        $report[$key] = round($report[$key], 2);
    }

    $report['cheques_pending']['amount'] = round($report['cheques_pending']['amount'], 2);
    $report['refunded_total'] = round($refunded, 2);

    return $report;
}

function registrarc_report_add(array &$lines, $key, $amount) {
    if (!isset($lines[$key])) {
        $lines[$key] = ['count' => 0, 'amount' => 0.0];
    }

    $lines[$key]['count']++;
    $lines[$key]['amount'] = round($lines[$key]['amount'] + $amount, 2);
}
