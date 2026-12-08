<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Encaissement, annulation, remboursement, journal, remises et clôtures

test('encaissement : paiement enregistré et journalisé', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');

    $r = registrarc_record_payments(1, [$id], 'ESP', true, 'liste');
    assert_true($r['ok']);
    assert_same([$id], $r['done']);

    $e = registrarc_load_engagements(1, true)[$id];
    assert_same('paid', $e['state']);
    assert_same('ESP', $e['payment_method']);
    assert_true($e['receipt_required']);
    assert_amount(10, $e['payment']['amount']);
    assert_same('Testeur', $e['payment']['operator']);

    $journal = registrarc_load_journal(1);
    assert_same(1, count($journal));
    assert_same('payment', $journal[0]['type']);
    assert_amount(10, $journal[0]['amount']);
    assert_same('liste', $journal[0]['source']);
    assert_same('Testeur', $journal[0]['operator']);
});

test('mode Gratuit : montant à 0 dans la caisse et à l\'affichage', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$id], 'GRA', false, 'liste');

    $e = registrarc_load_engagements(1, true)[$id];
    assert_same('paid', $e['state']);
    assert_same(0, $e['amount']);
    assert_same(0.0, registrarc_cash_summary(1)['total']);
});

test('changement de mode : annulation de l\'ancien puis nouvel encaissement', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$id], 'ESP', false, 'liste');
    registrarc_record_payments(1, [$id], 'CHQ', false, 'kiosque');

    $types = array_column(registrarc_load_journal(1), 'type');
    assert_same(['payment', 'cancel', 'payment'], $types);

    $summary = registrarc_cash_summary(1);
    assert_same(['CHQ' => 10.0, 'ESP' => 0.0], $summary['totals']);
    assert_same(10.0, $summary['total']);
});

test('même mode une seconde fois : seul le reçu change, rien au journal', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$id], 'ESP', false, 'liste');
    registrarc_record_payments(1, [$id], 'ESP', true, 'liste');

    assert_same(1, count(registrarc_load_journal(1)));
    assert_true(registrarc_load_engagements(1, true)[$id]['receipt_required']);
});

test('un paiement n\'efface jamais une demande de reçu en attente', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$id], 'ESP', true, 'liste');

    // Validation en lot de la liste, case Reçu non cochée : même mode, puis autre mode
    registrarc_record_payments(1, [$id], 'ESP', false, 'liste');
    assert_true(registrarc_load_engagements(1, true)[$id]['receipt_required'], 'même mode');

    registrarc_record_payments(1, [$id], 'CB', false, 'liste');
    assert_true(registrarc_load_engagements(1, true)[$id]['receipt_required'], 'changement de mode');
});

test('reçu demandé après coup : hors caisse, possible sur un chèque déposé, retiré au besoin', function () {
    $chq = test_add_entry('A1', 'CLS1H', '1099000');
    $due = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$chq], 'CHQ', false, 'kiosque');
    registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq]]]);
    $journalBefore = count(registrarc_load_journal(1));

    $r = registrarc_set_receipt_requests(1, [$chq, $due], true);
    assert_true($r['ok']);
    assert_same([$chq], $r['done']);
    assert_true(isset($r['skipped'][$due]), 'non payé : pas de reçu');

    $payment = registrarc_load_payments(1)[(string)$chq];
    assert_true($payment['receipt_required'], 'chèque déjà remis en banque');
    assert_same('Testeur', $payment['receipt_requested_by']);
    assert_same($journalBefore, count(registrarc_load_journal(1)), 'rien au journal de caisse');
    assert_same('R1', registrarc_load_engagements(1, true)[$chq]['deposit_id'], 'la remise ne bouge pas');

    registrarc_set_receipt_requests(1, [$chq], false);
    $payment = registrarc_load_payments(1)[(string)$chq];
    assert_same(false, $payment['receipt_required']);
    assert_true(!isset($payment['receipt_requested_at']), 'demande retirée');
});

test('facture émise : la demande de reçu s\'efface et garde le numéro de la facture', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a, $b], 'ESP', false, 'kiosque');
    registrarc_set_receipt_requests(1, [$a], true);

    assert_true(registrarc_mark_receipts_issued(1, [$a, $b], 'T-001'));

    $payments = registrarc_load_payments(1);
    assert_same(false, $payments[(string)$a]['receipt_required']);
    assert_same('T-001', $payments[(string)$a]['receipt_invoice']);
    assert_true(!isset($payments[(string)$b]['receipt_invoice']), 'pas de reçu demandé : rien noté');
    assert_same(false, registrarc_load_engagements(1, true)[$a]['receipt_required']);
});

test('annulation et remboursement', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a, $b], 'ESP', false, 'liste');

    registrarc_cancel_payments(1, [$a], 'liste');
    registrarc_refund_payments(1, [$b], 'VIR', 'liste', 'Désistement');

    $e = registrarc_load_engagements(1, true);
    assert_same('due', $e[$a]['state']);
    assert_same('refunded', $e[$b]['state']);
    assert_same('VIR', $e[$b]['payment']['refund_method']);
    assert_amount(10, $e[$b]['payment']['refund_amount']);

    $summary = registrarc_cash_summary(1);
    assert_same(['ESP' => 10.0, 'VIR' => -10.0], $summary['totals'], 'ESP : +10 +10 -10 ; VIR : -10');
    assert_same(0.0, $summary['total']);
});

test('opérations refusées : rien à annuler ou à rembourser, engagement inconnu', function () {
    $id = test_add_entry('A1', 'CLS1H', '1099000');

    $r = registrarc_cancel_payments(1, [$id], 'liste');
    assert_same([], $r['done']);
    assert_true(isset($r['skipped'][$id]));

    $r = registrarc_refund_payments(1, [$id], 'ESP', 'liste', 'Blessure');
    assert_true(isset($r['skipped'][$id]));

    $r = registrarc_record_payments(1, [999], 'ESP', false, 'liste');
    assert_same('engagement introuvable dans ce concours', $r['skipped'][999]);
    assert_same([], registrarc_load_journal(1));
});

test('remboursement : seulement un paiement supérieur à 0 €, hors mode Gratuit', function () {
    assert_same(true, registrarc_payment_refundable(10, 'ESP'));
    assert_same(true, registrarc_payment_refundable(0.5, 'CB'));
    assert_same(false, registrarc_payment_refundable(0, 'ESP'), '0 € : rien à rembourser');
    assert_same(false, registrarc_payment_refundable(10, 'GRA'), 'mode Gratuit');

    test_settings(['tarifs' => ['clubs_autres' => ['jeunes' => [1 => 8], 'adultes' => [1 => 10]], 'organizer' => ['jeunes' => [1 => 0], 'adultes' => [1 => 0]]]]);
    $free =test_add_entry('A1', 'CLS1H', '1099000');
    $zero = test_add_entry('B1', 'CLS1H', '1034000');
    $paid = test_add_entry('C1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$free], 'GRA', false, 'liste');
    registrarc_record_payments(1, [$zero, $paid], 'ESP', false, 'liste');

    $r = registrarc_refund_payments(1, [$free, $zero, $paid], 'ESP', 'liste', 'Désistement');
    assert_same([$paid], $r['done']);
    assert_same('rien à rembourser (gratuit ou 0 €)', $r['skipped'][$free]);
    assert_same('rien à rembourser (gratuit ou 0 €)', $r['skipped'][$zero], 'club organisateur payé 0 €');

    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'paid', 'refunded'], [$e[$free]['state'], $e[$zero]['state'], $e[$paid]['state']]);
});

test('remboursement : jamais en mode Gratuit, d\'où que vienne la demande', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $c = test_add_entry('C1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a, $b, $c], 'ESP', false, 'liste');

    foreach (['liste' => $a, 'kiosque' => $b, 'import' => $c] as $source => $id) {
        $r = registrarc_refund_payments(1, [$id], 'GRA', $source, 'Désistement');
        assert_same([], $r['done'], $source);
        assert_same('un remboursement ne peut pas se faire en mode Gratuit', $r['skipped'][$id], $source);
    }

    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'paid', 'paid'], [$e[$a]['state'], $e[$b]['state'], $e[$c]['state']]);
    assert_same([], array_filter(registrarc_load_journal(1), function ($line) { return $line['type'] === 'refund'; }));

    // Archer absent remboursé : jamais en Gratuit non plus
    $r = registrarc_report_absent(1, [$a], true, 'GRA', 'kiosque');
    assert_same([], $r['refunded']);
    assert_same('paid', registrarc_load_engagements(1, true)[$a]['state']);

    // Fichier d'un poste d'une ancienne version, remboursé « en Gratuit » : repris
    // dans le mode du paiement
    $e = registrarc_load_engagements(1, true);
    $key = registrarc_registration_key($e[$b]['licence'], $e[$b]['categorie'], $e[$b]['session'], $e[$b]['target'], $e[$b]['letter']);
    $file = ['registrations' => [['key' => $key, 'payment' => ['status' => 'REMBOURSE', 'method' => 'ESP', 'refund_method' => 'GRA', 'refund_reason' => 'Forfait']]]];
    $plan = registrarc_import_registrations_plan($file, [$key => $b], $e, registrarc_load_payment_modes(1));
    assert_same('ESP', end($plan['changes'])['method']);
    assert_true(registrarc_apply_payment_changes(1, $plan['changes'], 'import')['ok']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['refunded', 'ESP', 'Forfait'], [$e[$b]['state'], $e[$b]['payment']['refund_method'], $e[$b]['payment']['refund_reason']]);
});

test('Gratuit saisi par erreur : changer de mode, ou repasser en non payé', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    $c = test_add_entry('C1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a], 'GRA', true, 'liste');
    registrarc_record_payments(1, [$b], 'GRA', false, 'liste');
    registrarc_record_payments(1, [$c], 'ESP', false, 'liste');
    $e = registrarc_load_engagements(1, true);
    assert_true($e[$a]['checked_in'] !== '' && $e[$b]['checked_in'] !== '', 'pointés au paiement');

    // L'archer a payé : son tarif est encaissé dans le nouveau mode
    $r = registrarc_change_free_payment(1, $a, 'CHQ', 'liste');
    assert_same([$a], $r['done']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'CHQ'], [$e[$a]['state'], $e[$a]['payment_method']]);
    assert_amount(10, $e[$a]['amount']);
    assert_true(!empty($e[$a]['receipt_required']), 'demande de reçu gardée');
    assert_true($e[$a]['checked_in'] !== '', 'pointage gardé');
    $journal = array_values(array_filter(registrarc_load_journal(1), function ($l) use ($a) { return $l['engagement_id'] === $a; }));
    assert_same([['payment', 'GRA'], ['cancel', 'GRA'], ['payment', 'CHQ']], array_map(function ($l) { return [$l['type'], $l['method']]; }, $journal));

    // Il n'a pas encore payé : non payé, plus pointé, la caisse note le Gratuit annulé
    $r = registrarc_change_free_payment(1, $b, '', 'liste');
    assert_same([$b], $r['done']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['due', ''], [$e[$b]['state'], $e[$b]['checked_in']]);
    $last = array_values(array_filter(registrarc_load_journal(1), function ($l) use ($b) { return $l['engagement_id'] === $b; }));
    assert_same(['cancel', 'GRA', 'Gratuit saisi par erreur'], [end($last)['type'], end($last)['method'], end($last)['label']]);

    // Seulement un paiement gratuit (Gratuit ou 0 €), et jamais vers Gratuit
    assert_same('pas un paiement gratuit (mode Gratuit ou 0 €)', registrarc_change_free_payment(1, $c, 'CHQ', 'liste')['skipped'][$c]);
    assert_same('pas un paiement gratuit (mode Gratuit ou 0 €)', registrarc_change_free_payment(1, $b, 'CHQ', 'liste')['skipped'][$b], 'non payé');
    registrarc_record_payments(1, [$b], 'GRA', false, 'liste');
    assert_same('choisir un autre mode que Gratuit', registrarc_change_free_payment(1, $b, 'GRA', 'liste')['skipped'][$b]);
    assert_same('paid', registrarc_load_engagements(1, true)[$b]['state']);

    // Annuler le paiement reste refusé : seule cette correction retire un Gratuit
    assert_same('paiement gratuit : il ne se supprime pas', registrarc_cancel_payments(1, [$b], 'liste')['skipped'][$b]);
});

test('paiement à 0 € saisi par erreur : non payé, autre mode, ou tarif réencaissé', function () {
    test_settings(['tarifs' => ['clubs_autres' => ['jeunes' => [1 => 8], 'adultes' => [1 => 10]], 'organizer' => ['jeunes' => [1 => 0], 'adultes' => [1 => 0]]]]);
    // Club organisateur (1034000) : tarif 0 €, validé en espèces
    $a = test_add_entry('A1', 'CLS1H', '1034000');
    $b = test_add_entry('B1', 'CLS1H', '1034000');
    $c = test_add_entry('C1', 'CLS1H', '1034000');
    registrarc_record_payments(1, [$a, $b, $c], 'ESP', true, 'liste');
    $e = registrarc_load_engagements(1, true);
    assert_amount(0, registrarc_paid_amount($e[$a]));
    assert_same('paiement gratuit : il ne se supprime pas', registrarc_cancel_payments(1, [$a], 'liste')['skipped'][$a]);

    // Il n'a pas encore payé : de nouveau à valider (rien à payer), plus pointé
    $r = registrarc_change_free_payment(1, $a, '', 'liste');
    assert_same([$a], $r['done']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['free', ''], [$e[$a]['state'], $e[$a]['checked_in']]);
    $last = array_values(array_filter(registrarc_load_journal(1), function ($l) use ($a) { return $l['engagement_id'] === $a; }));
    assert_same(['cancel', 'ESP', 'Paiement à 0 € saisi par erreur'], [end($last)['type'], end($last)['method'], end($last)['label']]);

    // Autre mode : 0 € en chèque ; le même mode sans rien à payer ne change rien
    assert_same('même mode et rien à payer : rien à changer', registrarc_change_free_payment(1, $b, 'ESP', 'liste')['skipped'][$b]);
    assert_same([$b], registrarc_change_free_payment(1, $b, 'CHQ', 'liste')['done']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'CHQ'], [$e[$b]['state'], $e[$b]['payment_method']]);
    assert_amount(0, registrarc_paid_amount($e[$b]));

    // Club corrigé dans I@nseo depuis : le tarif (10 €) est réencaissé dans le même mode,
    // reçu et pointage gardés
    foreach ($GLOBALS['test_db']['entries'] as $row) {
        if ($row->engagement_id === $c) {
            $row->country_code = '1099000';
        }
    }
    $e = registrarc_load_engagements(1, true);
    assert_amount(10, $e[$c]['amount_due']);
    assert_amount(0, registrarc_paid_amount($e[$c]), 'encaissé 0 € : ni remboursé ni annulé');
    $r = registrarc_change_free_payment(1, $c, 'ESP', 'liste');
    assert_same([$c], $r['done']);
    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'ESP'], [$e[$c]['state'], $e[$c]['payment_method']]);
    assert_amount(10, registrarc_paid_amount($e[$c]));
    assert_true(!empty($e[$c]['receipt_required']), 'demande de reçu gardée');
    assert_true($e[$c]['checked_in'] !== '', 'pointage gardé');
    $journal = array_values(array_filter(registrarc_load_journal(1), function ($l) use ($c) { return $l['engagement_id'] === $c; }));
    assert_same([['payment', 'ESP', 0.0], ['cancel', 'ESP', -0.0], ['payment', 'ESP', 10.0]], array_map(function ($l) { return [$l['type'], $l['method'], (float)$l['amount']]; }, $journal));
});

test('paiement gratuit : ne se supprime pas, à l\'unité comme en masse', function () {
    test_settings(['tarifs' => ['clubs_autres' => ['jeunes' => [1 => 8], 'adultes' => [1 => 10]], 'organizer' => ['jeunes' => [1 => 0], 'adultes' => [1 => 0]]]]);
    $free = test_add_entry('A1', 'CLS1H', '1099000');
    $zero = test_add_entry('B1', 'CLS1H', '1034000');
    $paid = test_add_entry('C1', 'CLS1H', '1099000');
    $gone = test_add_entry('D1', 'CLS1H', '1099000');
    $back = test_add_entry('E1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$free, $gone, $back], 'GRA', false, 'liste');
    registrarc_record_payments(1, [$zero, $paid], 'ESP', false, 'liste');

    $r = registrarc_cancel_payments(1, [$free, $zero, $paid], 'liste');
    assert_same([$paid], $r['done']);
    assert_same('paiement gratuit : il ne se supprime pas', $r['skipped'][$free]);
    assert_same('paiement gratuit : il ne se supprime pas', $r['skipped'][$zero], 'club organisateur payé 0 €');

    // Un import reprend l'état de l'autre poste
    assert_same([$back], registrarc_cancel_payments(1, [$back], 'import')['done']);

    // Supprimé d'I@nseo : son paiement gratuit peut être supprimé
    $GLOBALS['test_db']['entries'] = array_values(array_filter($GLOBALS['test_db']['entries'], function ($row) use ($gone) {
        return $row->engagement_id !== $gone;
    }));
    assert_true(registrarc_load_engagements(1, true)[$gone]['removed']);
    assert_same([$gone], registrarc_cancel_payments(1, [$gone], 'liste')['done']);

    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'paid', 'due', 'due'], [$e[$free]['state'], $e[$zero]['state'], $e[$paid]['state'], $e[$back]['state']]);
});

test('remise de chèques : chèque déposé verrouillé sauf remboursement', function () {
    $chq = test_add_entry('A1', 'CLS1H', '1099000');
    $esp = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$chq], 'CHQ', false, 'liste');
    registrarc_record_payments(1, [$esp], 'ESP', false, 'liste');

    $depositId = registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq, $esp]]]);
    assert_same('R1', $depositId);

    $deposit = registrarc_load_deposits(1)['R1'];
    assert_same(1, $deposit['count'], 'les espèces ne vont pas dans la remise');
    assert_amount(10, $deposit['total']);
    assert_same('R1', registrarc_load_engagements(1, true)[$chq]['deposit_id']);

    $r = registrarc_cancel_payments(1, [$chq], 'liste');
    assert_true(isset($r['skipped'][$chq]), 'annulation refusée');

    $r = registrarc_refund_payments(1, [$chq], 'CHQ', 'liste', 'Erreur d\'inscription');
    assert_same([$chq], $r['done'], 'remboursement accepté');

    assert_same('', registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq]]]), 'déjà déposé');
});

test('annulation d\'une remise : chèques de nouveau à déposer', function () {
    $chq = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$chq], 'CHQ', false, 'liste');
    registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq]]]);

    assert_true(registrarc_cancel_deposit(1, 'R1'));
    assert_same('', registrarc_load_engagements(1, true)[$chq]['deposit_id']);
    assert_same([], registrarc_load_deposits(1));
    assert_same('R1', registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq]]]), 'numéro réutilisable');
});

test('clôtures de caisse découpées par position dans le journal', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a], 'ESP', false, 'liste');

    assert_same('C1', registrarc_close_cash(1, 12.5, 'fin de matinée'));

    $c1 = registrarc_load_closures(1)[0];
    assert_same(0, $c1['journal_from']);
    assert_same(1, $c1['journal_to']);
    assert_amount(10, $c1['cash_expected']);
    assert_amount(2.5, $c1['cash_difference']);

    registrarc_record_payments(1, [$b], 'ESP', false, 'liste');

    $period = registrarc_current_cash_period(1);
    $summary = registrarc_cash_summary(1, $period['index']);
    assert_same(1, $summary['count'], 'seul le 2e paiement est dans la période en cours');
    assert_same(10.0, $summary['total']);

    assert_same('C2', registrarc_close_cash(1, null, ''));
    $c2 = registrarc_load_closures(1)[1];
    assert_same(null, $c2['cash_difference']);
    assert_same(1, $c2['count']);
});

test('fond de caisse : détail par pièces et billets, valeurs inconnues écartées', function () {
    assert_same([], registrarc_load_cash_float(1)['detail'], 'aucun fond par défaut');
    assert_amount(0, registrarc_load_cash_float(1)['total']);

    assert_true(registrarc_save_cash_float(1, ['1000' => '3', '200' => '5', '50' => '4', '300' => '9', '500' => '-2', '100' => 'x', '20' => '0']));

    $float = registrarc_load_cash_float(1);
    assert_same([50 => 4, 200 => 5, 1000 => 3], $float['detail']);
    assert_amount(42, $float['total'], '3 × 10 € + 5 × 2 € + 4 × 0,50 €');
    assert_same('0,05 €', registrarc_cash_denomination_label(5));
    assert_same('20 €', registrarc_cash_denomination_label(2000));
    assert_amount(0.3, registrarc_cash_detail_total([10 => 1, 20 => 1]), 'pas d\'erreur d\'arrondi');
});

test('clôture : fond compris dans les espèces attendues, comptage détaillé', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_save_cash_float(1, [1000 => 3, 200 => 5, 50 => 4]);
    registrarc_record_payments(1, [$a], 'ESP', false, 'liste');

    assert_same('C1', registrarc_close_cash(1, 999, '', [2000 => 2, 1000 => 1, 200 => 1]));

    $c1 = registrarc_load_closures(1)[0];
    assert_amount(42, $c1['cash_float']);
    assert_amount(10, $c1['cash_takings']);
    assert_amount(52, $c1['cash_expected'], '42 € de fond + 10 € encaissés');
    assert_amount(52, $c1['cash_counted'], 'le comptage détaillé l\'emporte sur le total saisi');
    assert_amount(0, $c1['cash_difference']);
    assert_same([200 => 1, 1000 => 1, 2000 => 2], registrarc_normalize_cash_detail($c1['cash_counted_detail']));

    // Le fond modifié ensuite ne change pas la clôture passée
    registrarc_save_cash_float(1, []);
    assert_amount(42, registrarc_load_closures(1)[0]['cash_float']);

    assert_true(in_array(registrarc_cash_float_file_path(1), registrarc_backup_files(1), true), 'fond de caisse sauvegardé');
});

test('clôture simplifiée (un seul montant) avec un fond de caisse détaillé', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_save_cash_float(1, [1000 => 3, 200 => 5, 50 => 4]);
    registrarc_record_payments(1, [$a], 'ESP', false, 'liste');

    // Comptage simplifié : seul le montant saisi, aucun détail
    assert_same('C1', registrarc_close_cash(1, registrarc_parse_cash_amount('51,50'), '', []));

    $c1 = registrarc_load_closures(1)[0];
    assert_same('detail', $c1['cash_float_mode'], 'le fond reste détaillé');
    assert_amount(52, $c1['cash_expected']);
    assert_amount(51.5, $c1['cash_counted']);
    assert_amount(-0.5, $c1['cash_difference']);
    assert_same([], registrarc_normalize_cash_detail($c1['cash_counted_detail']));
});

test('fond de caisse simplifié : un seul montant, sans détail', function () {
    assert_same('simple', registrarc_load_cash_float(1)['mode'], 'simplifié par défaut');

    // Ancien fichier sans mode, saisi en pièces et billets : reste détaillé
    file_put_contents(registrarc_cash_float_file_path(1), json_encode(['detail' => ['1000' => 2]]));
    assert_same('detail', registrarc_load_cash_float(1)['mode'], 'ancien fond détaillé conservé');
    assert_amount(20, registrarc_load_cash_float(1)['total']);
    file_put_contents(registrarc_cash_float_file_path(1), json_encode(['detail' => []]));
    assert_same('simple', registrarc_load_cash_float(1)['mode'], 'ancien fichier vide : simplifié');

    assert_true(registrarc_save_cash_float(1, [1000 => 3], 'simple', '75,50 €'));

    $float = registrarc_load_cash_float(1);
    assert_same('simple', $float['mode']);
    assert_same([], $float['detail'], 'le détail saisi est ignoré');
    assert_amount(75.5, $float['total']);

    assert_same(null, registrarc_parse_cash_amount('-3'));
    assert_same(null, registrarc_parse_cash_amount('abc'));
    assert_same(null, registrarc_parse_cash_amount(''));
    assert_amount(1250, registrarc_parse_cash_amount('1 250,00'));

    $a = test_add_entry('A1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a], 'ESP', false, 'liste');
    assert_same('C1', registrarc_close_cash(1, 85, ''));

    $c1 = registrarc_load_closures(1)[0];
    assert_same('simple', $c1['cash_float_mode']);
    assert_amount(85.5, $c1['cash_expected'], '75,50 € de fond + 10 € encaissés');
    assert_amount(-0.5, $c1['cash_difference']);

    // Retour au détaillé : le montant simplifié n'est plus compté
    registrarc_save_cash_float(1, [500 => 2], 'detail', '75,50');
    assert_amount(10, registrarc_load_cash_float(1)['total']);
});

test('concours clôturé : plus de droit d\'écriture', function () {
    assert_true(registrarc_can_write(1));
    registrarc_set_closed(1, true);
    assert_same(false, registrarc_can_write(1));
    assert_true(registrarc_is_closed(1));
    registrarc_set_closed(1, false);
    assert_true(registrarc_can_write(1));
});

test('archer absent : départ remboursé ou non, au choix', function () {
    $esp = test_add_entry('A1', 'CLS1H', '1099000', 1);
    $chq = test_add_entry('B1', 'CLS1H', '1099000', 1);
    $due = test_add_entry('C1', 'CLS1H', '1099000', 1);
    $free = test_add_entry('D1', 'CLS1H', '1099000', 1);

    registrarc_record_payments(1, [$esp], 'ESP', false, 'liste');
    registrarc_record_payments(1, [$chq], 'CHQ', false, 'liste');
    registrarc_record_payments(1, [$free], 'GRA', false, 'liste');

    // Sans remboursement : signalés, paiements gardés
    $r = registrarc_report_absent(1, [$esp], false, '', 'kiosque');
    assert_true($r['ok']);
    assert_same([], $r['refunded']);
    $e = registrarc_load_engagements(1, true);
    assert_true($e[$esp]['absent'] !== '');
    assert_same('paid', $e[$esp]['state']);

    // Avec remboursement dans le mode de chaque paiement : seuls les départs payés
    // plus de 0 € sont remboursés
    $r = registrarc_report_absent(1, [$esp, $chq, $due, $free], true, '', 'kiosque');
    assert_true($r['ok']);
    sort($r['refunded']);
    assert_same([$esp, $chq], $r['refunded']);
    assert_amount(20, $r['amount']);

    $e = registrarc_load_engagements(1, true);
    assert_same(['refunded', 'refunded', 'due', 'paid'], [$e[$esp]['state'], $e[$chq]['state'], $e[$due]['state'], $e[$free]['state']]);
    assert_same(['ESP', 'CHQ'], [$e[$esp]['payment']['refund_method'], $e[$chq]['payment']['refund_method']]);
    assert_same('Archer absent', $e[$chq]['payment']['refund_reason']);
    assert_true($e[$due]['absent'] !== '' && $e[$free]['absent'] !== '', 'tous signalés');

    // Mode imposé : virement pour tout le monde
    $f = test_add_entry('E1', 'CLS1H', '1099000', 1);
    registrarc_record_payments(1, [$f], 'CB', false, 'liste');
    registrarc_report_absent(1, [$f], true, 'VIR', 'kiosque');
    assert_same('VIR', registrarc_load_engagements(1, true)[$f]['payment']['refund_method']);
});

test('import des paiements d\'un autre poste : le fichier remplace ceux de ce poste', function () {
    $a = test_add_entry('A1', 'CLS1H', '1099000', 1, '1', 'A');
    $b = test_add_entry('B1', 'CLS1H', '1099000', 1, '2', 'A');
    $c = test_add_entry('C1', 'CLS1H', '1099000', 1, '3', 'A');
    $d = test_add_entry('D1', 'CLS1H', '1099000', 1, '4', 'A');
    registrarc_record_payments(1, [$a, $b, $c], 'ESP', false, 'liste');

    $e = registrarc_load_engagements(1, true);
    $key = function ($id) use (&$e) {
        return registrarc_registration_key($e[$id]['licence'], $e[$id]['categorie'], $e[$id]['session'], $e[$id]['target'], $e[$id]['letter']);
    };
    $localMap = [];

    foreach (array_keys($e) as $id) {
        $localMap[$key($id)] = $id;
    }

    // Export complet de l'autre poste : C n'y est pas
    $file = [
        'filters' => ['club' => 'all', 'category' => 'all', 'payment' => 'all', 'session' => 'all', 'search' => ''],
        'registrations' => [
            ['key' => $key($a), 'payment' => ['status' => 'PAYE', 'method' => 'CHQ']],
            ['key' => $key($b), 'payment' => ['status' => 'REMBOURSE', 'method' => 'ESP', 'refund_method' => 'VIR', 'refund_reason' => 'Forfait']],
            ['key' => $key($d), 'payment' => ['status' => 'REMBOURSE', 'method' => 'CHQ', 'refund_method' => 'CHQ']],
            ['key' => 'INCONNU|CLS1H|1|9|Z', 'payment' => ['status' => 'PAYE', 'method' => 'ESP']],
        ],
    ];

    $plan = registrarc_import_registrations_plan($file, $localMap, $e, registrarc_load_payment_modes(1));
    assert_same(false, $plan['partial']);
    assert_same([3, 1, 1, 2, 1], [$plan['matched'], $plan['unmatched'], $plan['paid'], $plan['refunded'], $plan['reset']]);
    assert_true(registrarc_apply_payment_changes(1, $plan['changes'], 'import')['ok']);

    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'refunded', 'due', 'refunded'], [$e[$a]['state'], $e[$b]['state'], $e[$c]['state'], $e[$d]['state']], 'remplacés par le fichier');
    assert_same('CHQ', $e[$a]['payment_method'], 'mode du fichier');
    assert_same(['VIR', 'Forfait'], [$e[$b]['payment']['refund_method'], $e[$b]['payment']['refund_reason']]);
    assert_same('Remboursement importé', $e[$d]['payment']['refund_reason'], 'motif par défaut');

    // Export filtré : seuls ses engagements changent ; un remboursement déjà fait reste
    $file['filters']['club'] = 'Club X';
    $file['registrations'] = [
        ['key' => $key($a), 'payment' => ['status' => 'NON_PAYE']],
        ['key' => $key($b), 'payment' => ['status' => 'REMBOURSE', 'method' => 'ESP', 'refund_method' => 'VIR']],
    ];

    $plan = registrarc_import_registrations_plan($file, $localMap, $e, registrarc_load_payment_modes(1));
    assert_true($plan['partial']);
    assert_same([0, 1], [$plan['reset'], count($plan['changes'])], 'B déjà remboursé : rien à refaire');
    registrarc_apply_payment_changes(1, $plan['changes'], 'import');

    $e = registrarc_load_engagements(1, true);
    assert_same(['due', 'refunded', 'refunded'], [$e[$a]['state'], $e[$b]['state'], $e[$d]['state']]);

    // Sans filtres connus (ancien fichier) : considéré comme filtré
    assert_true(registrarc_registrations_export_is_partial(['registrations' => []]));
});
