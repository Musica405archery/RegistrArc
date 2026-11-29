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
