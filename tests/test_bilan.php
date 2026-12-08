<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Bilan de fin de concours : chaque total recoupe les autres pages

test('bilan : encaissements, remboursements, caisse, remises, clôtures, factures, reste dû', function () {
    $esp = test_add_entry('A1', 'CLS1H', '1099000');   // 10 € espèces
    $chq1 = test_add_entry('B1', 'CLS1H', '1099000');  // 10 € chèque, déposé
    $chq2 = test_add_entry('C1', 'CLU15F', '1099000'); // 8 € chèque, pas encore déposé
    $ref = test_add_entry('D1', 'CLS1H', '1099000');   // 10 € espèces puis remboursé par virement
    $due1 = test_add_entry('E1', 'CLS1H', '1077000');  // 10 € à payer
    $due2 = test_add_entry('F1', 'CLU15F', '1099000'); // 8 € à payer

    registrarc_record_payments(1, [$esp, $ref], 'ESP', false, 'liste');
    registrarc_record_payments(1, [$chq1, $chq2], 'CHQ', false, 'kiosque');
    registrarc_refund_payments(1, [$ref], 'VIR', 'liste', 'Désistement');
    registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq1]]]);
    registrarc_close_cash(1, 9.5, 'midi');
    registrarc_issue_invoice(1, [$esp], ['rows' => [['nom' => 'NOM1', 'prenom' => 'Prénom1']], 'total' => 10]);

    $r = registrarc_build_report(1);

    assert_same(['total' => 6, 'paid' => 3, 'due' => 2, 'free' => 0, 'refunded' => 1], $r['counts']);
    assert_amount(28, $r['collected'], 'encaissé : 10 + 10 + 8');
    assert_amount(18, $r['remaining'], 'reste dû : 10 + 8');
    assert_amount(46, $r['expected']);

    assert_same(1, $r['by_mode']['ESP']['count']);
    assert_amount(18, $r['by_mode']['CHQ']['amount']);
    assert_amount(10, $r['refunds']['VIR']['amount']);
    assert_amount(10, $r['refunded_total']);

    // Journal : espèces +20 (2 encaissements), virement -10 (remboursement)
    assert_amount(20, $r['journal']['ESP']['payment']);
    assert_amount(-10, $r['journal']['VIR']['refund']);
    assert_amount(28, $r['journal_net']);
    assert_amount(0, $r['journal_gap'], 'journal et encaissé concordent');

    assert_same(1, count($r['deposits']));
    assert_amount(10, $r['deposits_total']);
    assert_same(1, $r['cheques_pending']['count'], 'un chèque reste à déposer');
    assert_amount(8, $r['cheques_pending']['amount']);

    assert_same(1, count($r['closures']));
    assert_amount(-10.5, $r['closures_gap'], '9,50 € comptés pour 20 € attendus');

    assert_same(1, count($r['invoices']));
    assert_same(['NOM1 Prénom1'], $r['invoices'][0]['archers']);
    assert_amount(10, $r['invoices_total']);

    assert_same(['Club 1077000', 'Club 1099000'], array_keys($r['due_by_club']), 'reste dû trié par montant');
    assert_same(false, $r['closed']);
    assert_same(0, $r['removed']);
    assert_same(0, $r['absent']);
});

test('bilan : engagement supprimé d\'I@nseo, absent, remboursement annulé', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $c = test_add_entry('C1', 'CLS1H', '1099000');

    registrarc_record_payments(1, [$a, $b, $c], 'ESP', false, 'liste');
    registrarc_refund_payments(1, [$c], 'ESP', 'liste', 'Erreur');
    registrarc_set_absent(1, [$b], true);

    // A1 supprimé d'I@nseo après paiement : gardé pour son paiement
    $GLOBALS['test_db']['entries'] = array_values(array_filter($GLOBALS['test_db']['entries'], function ($row) use ($a) {
        return $row->engagement_id !== $a;
    }));
    registrarc_load_engagements(1, true);

    $r = registrarc_build_report(1);

    assert_same(1, $r['removed']);
    assert_same(['total' => 2, 'paid' => 1, 'due' => 0, 'free' => 0, 'refunded' => 1], $r['counts'], 'le supprimé n\'est plus compté dans les engagements');
    assert_same(1, $r['absent']);
    assert_amount(20, $r['collected'], 'son paiement reste encaissé');
    assert_amount(-10, $r['journal']['ESP']['refund']);
    assert_amount(20, $r['journal_net']);
});

test('facture : numéro avec le code du concours, repart à 001 pour chaque concours, horodaté', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $snap = ['rows' => [['nom' => 'NOM1', 'prenom' => 'Prénom1']], 'total' => 10];

    $_SESSION['TourCode'] = '26-0042';
    $n1 = registrarc_issue_invoice(1, [$a], $snap);
    $n2 = registrarc_issue_invoice(1, [$b], $snap);

    assert_true((bool)preg_match('/^26-0042-001-\d{8}-\d{4}$/', $n1), 'numéro : ' . $n1);
    assert_true((bool)preg_match('/^26-0042-002-\d{8}-\d{4}$/', $n2), 'numéro : ' . $n2);
    assert_same(substr($n1, -13), date('Ymd-Hi', strtotime(registrarc_find_invoice(1, $n1)['issued_at'])), 'horodatage = date d\'émission');
    assert_same([$n2, $n1], array_keys(registrarc_invoices_for_tour(1)), 'plus récente en premier');

    // Autre concours : la numérotation repart à 001
    $_SESSION['TourCode'] = 'Salle Ville 2026';
    $n3 = registrarc_issue_invoice(2, [$a], $snap);
    assert_true((bool)preg_match('/^Salle_Ville_2026-001-\d{8}-\d{4}$/', $n3), 'numéro : ' . $n3);

    // Sans code de concours : T{id}
    unset($_SESSION['TourCode']);
    assert_true(strpos(registrarc_issue_invoice(3, [$a], $snap), 'T3-001-') === 0);

    // Un fichier par concours, chacun avec ses seules factures
    foreach ([1 => 2, 2 => 1, 3 => 1] as $tourId => $count) {
        assert_true(is_file(registrarc_invoices_file_path($tourId)), 'fichier du concours ' . $tourId);
        assert_same($count, count(registrarc_invoices_for_tour($tourId)), 'factures du concours ' . $tourId);
    }

    assert_true(!is_file(registrarc_invoices_legacy_path()), 'plus de registre commun');
    assert_true(registrarc_find_invoice(2, $n1) === null, 'facture d\'un autre concours introuvable');
});

test('facture : l\'ancien registre commun est réparti dans un fichier par concours', function () {
    $snap = ['rows' => [['nom' => 'NOM1', 'prenom' => 'Prénom1']], 'total' => 10];
    $legacy = [
        'sequences' => ['26-0042' => 2, 'SALLE25' => 5],
        'counters' => ['2025' => 7],
        'invoices' => [
            '2025-0007' => ['number' => '2025-0007', 'tour_id' => 1, 'engagement_ids' => [1], 'issued_at' => '2025-03-01 10:00:00', 'snapshot' => $snap],
            '26-0042-001-20261212-0912' => ['number' => '26-0042-001-20261212-0912', 'series' => '26-0042', 'sequence' => 1, 'tour_id' => 1, 'engagement_ids' => [2], 'issued_at' => '2026-12-12 09:12:00', 'snapshot' => $snap],
            '26-0042-002-20261212-1047' => ['number' => '26-0042-002-20261212-1047', 'series' => '26-0042', 'sequence' => 2, 'tour_id' => 1, 'engagement_ids' => [3], 'issued_at' => '2026-12-12 10:47:00', 'snapshot' => $snap],
            'SALLE25-005-20251115-1600' => ['number' => 'SALLE25-005-20251115-1600', 'series' => 'SALLE25', 'sequence' => 5, 'tour_id' => 2, 'engagement_ids' => [4], 'issued_at' => '2025-11-15 16:00:00', 'snapshot' => $snap],
        ],
    ];
    @mkdir(REGISTRARC_DATA_DIR, 0775, true);
    file_put_contents(registrarc_invoices_legacy_path(), json_encode($legacy));

    // Premier accès : répartition, l'ancien fichier est gardé à part
    assert_same(['26-0042-002-20261212-1047', '26-0042-001-20261212-0912', '2025-0007'], array_keys(registrarc_invoices_for_tour(1)));
    assert_same(['SALLE25-005-20251115-1600'], array_keys(registrarc_invoices_for_tour(2)));
    assert_true(!is_file(registrarc_invoices_legacy_path()), 'ancien registre renommé');
    assert_true(is_file(registrarc_invoices_legacy_path() . '.migre'), 'ancien registre gardé');
    assert_same(2, registrarc_find_invoice(2, 'SALLE25-005-20251115-1600')['tour_id']);

    // La numérotation continue dans chaque concours
    $_SESSION['TourCode'] = '26-0042';
    assert_true(strpos(registrarc_issue_invoice(1, [5], $snap), '26-0042-003-') === 0);
    $_SESSION['TourCode'] = 'SALLE25';
    assert_true(strpos(registrarc_issue_invoice(2, [6], $snap), 'SALLE25-006-') === 0);
    assert_same(4, count(registrarc_invoices_for_tour(1)), 'concours 1 : trois anciennes factures et une nouvelle');
    assert_same(2, count(registrarc_invoices_for_tour(2)), 'concours 2 : une ancienne facture et une nouvelle');
});

test('facture : la restauration reprend le compteur du concours et les anciens numéros', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $snap = ['rows' => [['nom' => 'NOM1', 'prenom' => 'Prénom1']], 'total' => 10];

    $_SESSION['TourCode'] = '26-0042';
    $n1 = registrarc_issue_invoice(1, [$a], $snap);
    $n2 = registrarc_issue_invoice(1, [$b], $snap);
    $backup = registrarc_build_backup(1);
    $backup['invoices']['2025-0007'] = ['number' => '2025-0007', 'tour_id' => 1, 'engagement_ids' => [], 'issued_at' => '2025-03-01 10:00:00', 'snapshot' => $snap];

    // Autre poste : registre vide, puis restauration
    unlink(registrarc_invoices_file_path(1));
    registrarc_restore_backup(1, $backup);

    assert_true(registrarc_find_invoice(1, $n2) !== null && registrarc_find_invoice(1, '2025-0007') !== null);
    $n3 = registrarc_issue_invoice(1, [$a, $b], $snap);
    assert_true(strpos($n3, '26-0042-003-') === 0, 'suite après la restauration : ' . $n3);
});
