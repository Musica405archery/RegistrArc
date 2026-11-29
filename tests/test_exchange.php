<?php
// Export / import du concours en un seul fichier (lib/registrarc_exchange.inc.php)

// Un concours avec un payé (chèque) et un remboursé
function test_exchange_concours() {
    $a = test_add_entry('A1', 'CLS1H', '1099000', 1, '1', 'A');
    $b = test_add_entry('B1', 'CLS1H', '1099000', 1, '2', 'A');
    $c = test_add_entry('C1', 'CLS1H', '1099000', 1, '3', 'A');
    registrarc_record_payments(1, [$a], 'CHQ', false, 'liste');
    registrarc_record_payments(1, [$b], 'ESP', false, 'liste');
    registrarc_refund_payments(1, [$b], 'VIR', 'liste', 'Forfait');
    registrarc_load_engagements(1, true);

    return [$a, $b, $c];
}

test('export du concours : quatre fichiers, empreintes, chiffres clés', function () {
    test_exchange_concours();
    $files = registrarc_exchange_build(1, ['payment_modes' => ['ESP' => 'Espèces'], 'exported_at' => '2026-11-29 08:00:00']);

    assert_same(['concours.json', 'parametres.json', 'paiements.json', 'sauvegarde.json'], array_keys($files));

    $manifest = json_decode($files['concours.json'], true);
    assert_same('registrarc_concours', $manifest['type']);
    assert_same([3, 1, 1], [$manifest['counts']['engagements'], $manifest['counts']['paid'], $manifest['counts']['refunded']]);
    assert_same(hash('sha256', $files['paiements.json']), $manifest['files']['paiements.json']);

    $payments = json_decode($files['paiements.json'], true);
    $statuses = array_column(array_column($payments['registrations'], 'payment'), 'status');
    assert_same(['PAYE', 'REMBOURSE', 'NON_PAYE'], $statuses);
    assert_same('Forfait', $payments['registrations'][1]['payment']['refund_reason']);
    assert_same(false, registrarc_registrations_export_is_partial($payments), 'export complet');
});

test('fichier du concours : .zip relu, fichier modifié refusé', function () {
    if (!registrarc_exchange_zip_available()) {
        assert_true(true, 'extension zip absente : seul le .json de secours est testé');
        return;
    }

    test_exchange_concours();
    $zip = registrarc_data_dir() . '/test_concours.zip';
    $files = registrarc_exchange_build(1, ['payment_modes' => ['ESP' => 'Espèces']]);
    assert_true(registrarc_exchange_write_zip($zip, $files));

    $read = registrarc_exchange_read($zip);
    assert_true($read['ok'], $read['error']);
    assert_same('concours', $read['kind']);
    assert_same(['ESP' => 'Espèces'], $read['settings']['payment_modes']);
    assert_same(3, count($read['registrations']['registrations']));
    assert_true(!empty($read['backup']['files']['payments']), 'sauvegarde complète');

    $summary = registrarc_exchange_summary($read, 1);
    assert_same([3, 1, 1, true], [$summary['engagements'], $summary['paid'], $summary['refunded'], $summary['restore_allowed']]);
    assert_true($summary['same_code'], 'même concours : import fait tout de suite');
    assert_same(false, registrarc_exchange_summary($read, 2)['restore_allowed'], 'autre concours : pas de restauration complète');

    // Un fichier du .zip modifié : import refusé
    $z = new ZipArchive();
    $z->open($zip);
    $z->addFromString('paiements.json', '{"registrations":[]}');
    $z->close();
    $read = registrarc_exchange_read($zip);
    assert_same(false, $read['ok']);
    assert_true(strpos($read['error'], 'paiements.json') !== false, $read['error']);
    @unlink($zip);
});

test('fichier du concours : .json de secours et anciens fichiers reconnus', function () {
    test_exchange_concours();
    test_settings(['payment_modes' => ['ESP' => 'Espèces']]);
    $files = registrarc_exchange_build(1, ['payment_modes' => ['ESP' => 'Espèces']]);
    $path = registrarc_data_dir() . '/test_import.json';

    // .json de secours (serveur sans ZipArchive) : même contenu que le .zip
    file_put_contents($path, registrarc_exchange_json_bundle($files));
    $read = registrarc_exchange_read($path);
    assert_true($read['ok'] && $read['kind'] === 'concours', $read['error']);
    assert_same(3, count($read['registrations']['registrations']));

    // Ancien export des paramètres, des paiements, de la sauvegarde
    $old = [
        'settings' => ['tarifs' => [], 'payment_modes' => ['ESP' => 'Espèces'], 'exported_at' => '2026-10-01 10:00:00'],
        'registrations' => json_decode($files['paiements.json'], true),
        'backup' => json_decode($files['sauvegarde.json'], true),
    ];

    foreach ($old as $kind => $content) {
        file_put_contents($path, json_encode($content));
        $read = registrarc_exchange_read($path);
        assert_same([true, $kind], [$read['ok'], $read['kind']], $kind);
    }

    assert_true(is_array($read['settings']), 'les paramètres d\'une ancienne sauvegarde sont repris à part');

    file_put_contents($path, '{"bonjour":1}');
    assert_same(false, registrarc_exchange_read($path)['ok'], 'fichier étranger refusé');
    @unlink($path);
});

test('paiements repris sur un autre ordinateur (numéros d\'engagement différents)', function () {
    list($a, $b, $c) = test_exchange_concours();
    $export = registrarc_registrations_export(1);

    // Autre ordinateur : mêmes archers, numéros I@nseo différents, aucun paiement
    file_put_contents(registrarc_payments_file_path(1), '{}');
    file_put_contents(registrarc_journal_file_path(1), '[]');

    foreach ($GLOBALS['test_db']['entries'] as $row) {
        $row->engagement_id += 100;
    }

    registrarc_load_engagements(1, true);
    $plan = registrarc_exchange_apply_payments(1, $export);
    assert_true($plan['ok']);
    assert_same([1, 1, 1, 0], [$plan['paid'], $plan['refunded'], $plan['unpaid'], $plan['unmatched']]);

    $e = registrarc_load_engagements(1, true);
    assert_same(['paid', 'refunded', 'due'], [$e[$a + 100]['state'], $e[$b + 100]['state'], $e[$c + 100]['state']]);
    assert_same(['CHQ', 'VIR', 'Forfait'], [$e[$a + 100]['payment_method'], $e[$b + 100]['payment']['refund_method'], $e[$b + 100]['payment']['refund_reason']]);
});

test('restauration complète : paramètres laissés de côté si on ne les reprend pas', function () {
    test_exchange_concours();
    test_settings(['payment_modes' => ['ESP' => 'Espèces', 'CB' => 'Carte']]);
    $backup = registrarc_build_backup(1);
    $before = registrarc_load_settings(1)['payment_modes'];

    // Paramètres changés ensuite, puis restauration sans les paramètres
    test_settings(['payment_modes' => ['ESP' => 'Espèces', 'HA' => 'HelloAsso']]);
    registrarc_cancel_payments(1, array_keys(registrarc_load_engagements(1, true)), 'liste');
    $result = registrarc_restore_backup(1, $backup, ['settings']);

    assert_true($result['ok']);
    assert_true(isset(registrarc_load_settings(1)['payment_modes']['HA']), 'paramètres actuels gardés');
    assert_true(!isset($before['HA']));
    assert_same(['paid', 'refunded'], array_slice(array_column(registrarc_load_engagements(1, true), 'state'), 0, 2), 'paiements restaurés');
});

test('import en attente : gardé jusqu\'à la confirmation, puis effacé', function () {
    $tmp = registrarc_data_dir() . '/test_upload.json';
    file_put_contents($tmp, '{"tarifs":[]}');

    assert_same(null, registrarc_exchange_pending(1));
    assert_true(registrarc_exchange_store_upload(1, $tmp, 'C:\\Users\\moi\\RegistrArc_concours.zip'));

    $pending = registrarc_exchange_pending(1);
    assert_same('RegistrArc_concours.zip', $pending['name']);
    assert_same('settings', registrarc_exchange_read($pending['path'])['kind']);

    registrarc_exchange_clear(1);
    assert_same(null, registrarc_exchange_pending(1));
    @unlink($tmp);
});

test('fichier d\'un autre concours : à confirmer avant l\'import', function () {
    test_exchange_concours();
    $_SESSION['TourCode'] = 'SALLE-A';
    $files = registrarc_exchange_build(1, ['payment_modes' => ['ESP' => 'Espèces']]);
    $path = registrarc_data_dir() . '/test_autre.json';
    file_put_contents($path, registrarc_exchange_json_bundle($files));

    $read = registrarc_exchange_read($path);
    assert_true(registrarc_exchange_summary($read, 1)['same_code'], 'même concours');

    $_SESSION['TourCode'] = 'SALLE-B';
    $summary = registrarc_exchange_summary($read, 1);
    assert_same([false, false], [$summary['same_code'], $summary['restore_allowed']], 'autre concours : confirmation, pas de restauration complète');
    assert_true(strpos(implode(' ', $summary['warnings']), 'SALLE-A') !== false);

    unset($_SESSION['TourCode']);
    @unlink($path);
});
