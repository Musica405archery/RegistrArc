<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Stockage JSON, protection de data/, export tableur, mise à jour

test('stockage : écriture, copie .bak et protection du dossier', function () {
    $file = registrarc_payments_file_path(1);

    assert_true(registrarc_save_json_file($file, ['a' => 1]));
    assert_true(registrarc_update_json_file($file, function (array &$data) { $data['b'] = 2; }));

    assert_same(['a' => 1, 'b' => 2], registrarc_load_json_file($file));
    assert_same(['a' => 1], json_decode(file_get_contents($file . '.bak'), true));

    foreach (['.htaccess', 'web.config', 'index.html'] as $protection) {
        assert_true(is_file(REGISTRARC_DATA_DIR . '/' . $protection), $protection);
    }
});

test('stockage : refus d\'écrire par-dessus un fichier illisible', function () {
    @mkdir(REGISTRARC_DATA_DIR, 0775, true);
    $file = registrarc_payments_file_path(1);
    file_put_contents($file, '{"1": {"status": "PA');

    $ok = registrarc_update_json_file($file, function (array &$data) { $data = []; });
    assert_same(false, $ok);
    assert_true(strpos(registrarc_storage_error(), 'illisible') !== false);
    assert_same('{"1": {"status": "PA', file_get_contents($file), 'fichier laissé intact');
});

test('stockage : mutateur qui renvoie false, rien n\'est écrit', function () {
    $file = registrarc_payments_file_path(1);
    registrarc_save_json_file($file, ['a' => 1]);

    assert_true(registrarc_update_json_file($file, function (array &$data) { $data['x'] = 1; return false; }));
    assert_same(['a' => 1], registrarc_load_json_file($file));
});

test('tableur : valeurs saisies neutralisées, nombres conservés', function () {
    assert_same("'=HYPERLINK(\"x\")", registrarc_csv_cell('=HYPERLINK("x")'));
    assert_same("'+33", registrarc_csv_cell('+33'));
    assert_same("'@SOMME(A1)", registrarc_csv_cell('@SOMME(A1)'));
    assert_same("'-test", registrarc_csv_cell('-test'));
    assert_same('-12,50', registrarc_csv_cell('-12,50'));
    assert_same('10.5', registrarc_csv_cell('10.5'));
    assert_same('Dupont', registrarc_csv_cell('Dupont'));
    assert_same('', registrarc_csv_cell(''));
    assert_same(3, registrarc_csv_cell(3));
});

test('mise à jour : chemins de fichiers autorisés', function () {
    assert_true(registrarc_update_safe_path('index.php'));
    assert_true(registrarc_update_safe_path('assets/css/index.css'));
    assert_true(registrarc_update_safe_path('lib/js/qrcode.js'));

    foreach (['', '../config.php', 'lib/../../x.php', '/etc/passwd', 'data/payments_1.json', 'data', 'module.json', 'lib\\x.php', "a\0b"] as $bad) {
        assert_same(false, registrarc_update_safe_path($bad), var_export($bad, true));
    }
});

test('mise à jour : adresse brute GitHub', function () {
    assert_same(
        'https://raw.githubusercontent.com/Musica405archery/RegistrArc/main',
        registrarc_update_raw_base(['github_url' => 'https://github.com/Musica405archery/RegistrArc.git', 'github_branch' => '', 'github_path' => ''])
    );
    assert_same('', registrarc_update_raw_base(['github_url' => 'https://exemple.fr/x', 'github_branch' => 'main', 'github_path' => '']));
});

test('mise à jour : seules les notes de la dernière version, versions sautées citées', function () {
    $notes = "Version 1.5.4 :\r\n\r\n- Quatre.\r\n- Encore.\r\n\r\nVersion 1.5.3 :\r\n\r\n- Trois.\r\n\r\nVersion 1.5.2 :\r\n\r\n- Deux.\r\n\r\nVersion 1.5.1 :\r\n\r\n- Un.";

    $r = registrarc_update_latest_notes($notes, '1.5.3');
    assert_same('1.5.4', $r['version']);
    assert_same("- Quatre.\n- Encore.", $r['text']);
    assert_same([], $r['skipped']);

    assert_same(['1.5.2', '1.5.3'], registrarc_update_latest_notes($notes, '1.5.1')['skipped']);
    assert_same(['1.5.1', '1.5.2', '1.5.3'], registrarc_update_latest_notes($notes, '1.4.9')['skipped']);

    // Version installée inconnue : pas de liste
    assert_same([], registrarc_update_latest_notes($notes, '0.0.0')['skipped']);

    // Ancien format, sans « Version X : » : texte entier
    $r = registrarc_update_latest_notes("- Une ligne.\n- Deux lignes.", '1.0.0');
    assert_same('', $r['version']);
    assert_same("- Une ligne.\n- Deux lignes.", $r['text']);

    // Le mot Version au milieu d'une ligne ne coupe pas les notes
    $r = registrarc_update_latest_notes("Version 2.0.0 :\n\n- Voir la Version 1.9.0 : rien.\n\nVersion 1.9.0 :\n\n- Ancien.", '1.8.0');
    assert_same("- Voir la Version 1.9.0 : rien.", $r['text']);
    assert_same(['1.9.0'], $r['skipped']);
});

test('mise à jour : version.json à l\'ancien format accepté sans empreintes', function () {
    $r = registrarc_update_expected_hashes(['version' => '1.1.0', 'files' => ['index.php']], ['index.php']);
    assert_same(['hashes' => null, 'error' => ''], $r);
});

test('mise à jour : empreintes présentes, toutes obligatoires', function () {
    $hash = str_repeat('a', 64);

    $r = registrarc_update_expected_hashes(['sha256' => ['index.php' => $hash, 'kiosk.php' => $hash]], ['index.php', 'kiosk.php']);
    assert_same('', $r['error']);
    assert_same($hash, $r['hashes']['kiosk.php']);

    $r = registrarc_update_expected_hashes(['sha256' => ['index.php' => $hash]], ['index.php', 'kiosk.php']);
    assert_true(strpos($r['error'], 'kiosk.php') !== false, 'empreinte manquante');

    $r = registrarc_update_expected_hashes(['sha256' => ['index.php' => 'abc']], ['index.php']);
    assert_true($r['error'] !== '', 'empreinte invalide');

    $r = registrarc_update_expected_hashes(['sha256' => 'n\'importe quoi'], ['index.php']);
    assert_true($r['error'] !== '', 'sha256 qui n\'est pas une liste');
});

test('version.json : chaque fichier distribué existe et a son empreinte', function () {
    $root = dirname(dirname(__FILE__));
    $version = json_decode(file_get_contents($root . '/version.json'), true);

    foreach ($version['files'] as $rel) {
        assert_true(registrarc_update_safe_path($rel), $rel);
        assert_true(is_file($root . '/' . $rel), "$rel existe");

        if ($rel !== 'version.json') {
            assert_true(isset($version['sha256'][$rel]), "empreinte de $rel (lancer tools/version_hashes.php)");
        }
    }

    foreach (['lib/registrarc_page.inc.php', 'assets/js/index.js', 'assets/css/admin.css'] as $required) {
        assert_true(in_array($required, $version['files'], true), "$required distribué");
    }
});

test('mise à jour : dernière version lue à un commit précis', function () {
    $cfg = ['github_url' => 'https://github.com/Musica405archery/RegistrArc', 'github_branch' => 'main', 'github_path' => '', 'github_token' => '', 'github_ref' => 'latest'];
    $sha = str_repeat('ab', 20);

    assert_same('https://raw.githubusercontent.com/Musica405archery/RegistrArc/' . $sha, registrarc_update_raw_base($cfg, $sha), 'fichiers lus au commit');
    assert_same('https://raw.githubusercontent.com/Musica405archery/RegistrArc/main', registrarc_update_raw_base($cfg), 'repli sur la branche');
    assert_same(['Musica405archery', 'RegistrArc'], registrarc_update_github_repo($cfg));
    assert_same('', registrarc_update_latest_commit(['github_ref' => 'branch'] + $cfg), 'ancienne méthode : pas d\'appel à l\'API');
    assert_same('', registrarc_update_latest_commit(['github_url' => 'https://exemple.fr/x'] + $cfg), 'adresse invalide');
});

test('mise à jour : "latest" par défaut, même sans la ligne dans module.json', function () {
    $repo = json_decode(file_get_contents(dirname(dirname(__FILE__)) . '/module.json'), true);
    assert_same('latest', $repo['github_ref'], 'module.json du dépôt');
    assert_same('', registrarc_update_github_repo(['github_url' => '']) === null ? '' : 'x');

    $defaults = registrarc_update_config();
    assert_same('latest', $defaults['github_ref']);
});

test('feuilles de marque : module voisin en ISK-NG Lite, sinon I@nseo', function () {
    $custom = REGISTRARC_DATA_DIR . '/custom_test';
    $dir = $custom . '/Voisin';
    @mkdir($dir . '/lib', 0775, true);

    // Aucun module voisin : I@nseo
    $GLOBALS['test_module_params']['ISK-NG']['Mode'] = 'ng-lite';
    assert_same('', registrarc_sc_scorecards_url(1, [12], $custom));

    // Un dossier quelconque avec print.php mais sans la bibliothèque : ignoré
    file_put_contents($dir . '/print.php', "<?php \$l = \$_GET['ids'] ?? '';");
    assert_same('', registrarc_sc_scorecards_url(1, [12], $custom));

    // Module reconnu à sa bibliothèque, concours en ISK-NG Lite : un archer, puis une liste dans l'ordre donné
    file_put_contents($dir . '/lib/printpdf.inc.php', '<?php function sc_print_pdf_string($TourId, array $Ids) {}');
    assert_same('../Voisin/print.php?id=12', registrarc_sc_scorecards_url(1, [12], $custom));
    assert_same('../Voisin/print.php?ids=40,12,15', registrarc_sc_scorecards_url(1, ['40', 12, 0, 15], $custom));
    assert_same('', registrarc_sc_scorecards_url(1, [], $custom));

    // Pro, Live ou pas d'ISK : I@nseo
    foreach (['ng-pro', 'ng-live', ''] as $mode) {
        $GLOBALS['test_module_params']['ISK-NG']['Mode'] = $mode;
        assert_same('', registrarc_sc_scorecards_url(1, [12, 15], $custom), $mode);
    }

    // Version du module sans liste : un archer chez lui, plusieurs chez I@nseo
    $GLOBALS['test_module_params']['ISK-NG']['Mode'] = 'ng-lite';
    file_put_contents($dir . '/print.php', "<?php \$id = \$_GET['id'] ?? 0;");
    assert_same('../Voisin/print.php?id=12', registrarc_sc_scorecards_url(1, [12], $custom));
    assert_same('', registrarc_sc_scorecards_url(1, [12, 15], $custom));

    unlink($dir . '/lib/printpdf.inc.php');
    unlink($dir . '/print.php');
    rmdir($dir . '/lib');
    rmdir($dir);
    rmdir($custom);
});

test('structure des factures : nettoyée, enregistrée, sinon dernier concours, sinon organisateur', function () {
    $s = registrarc_normalize_structure([
        'name' => "  Arc   Club\tdes Tilleuls ",
        'address' => "12 rue des Archers  \r\n\r\n 44000   Nantes \n l2\n l3\n l4",
        'phone' => ['pas un texte'],
        'email' => ' contact@club-exemple.fr ',
        'autre' => 'ignoré',
    ]);
    assert_same('Arc Club des Tilleuls', $s['name']);
    assert_same("12 rue des Archers\n44000 Nantes\nl2\nl3", $s['address'], '4 lignes au plus');
    assert_same(['', 'contact@club-exemple.fr', '', ''], [$s['phone'], $s['email'], $s['contact'], $s['contact_phone']]);
    assert_same(['name', 'address', 'phone', 'email', 'contact', 'contact_phone'], array_keys($s));
    assert_same(120, strlen(registrarc_normalize_structure(['name' => str_repeat('a', 300)])['name']));

    // Rien d'enregistré nulle part : le nom de l'organisateur d'I@nseo
    test_set_tournament('1034000', 'Arc Club des Tilleuls');
    test_settings(['tarifs' => []], 1);
    assert_same(registrarc_normalize_structure(['name' => 'Arc Club des Tilleuls']), registrarc_load_structure(1));

    // Un autre concours de ce poste en a une : elle est reprise (la plus récente)
    test_settings(['saved_at' => '2026-10-01 10:00:00', 'structure' => ['name' => 'Ancienne', 'phone' => '01 23 45 67 89']], 2);
    test_settings(['saved_at' => '2026-11-01 10:00:00', 'structure' => ['name' => 'Récente', 'contact' => 'Alain TERRIEUR']], 3);
    test_settings(['saved_at' => '2026-12-01 10:00:00', 'structure' => ['name' => '']], 4);
    $s = registrarc_load_structure(1);
    assert_same(['Récente', 'Alain TERRIEUR'], [$s['name'], $s['contact']], 'structure vide ignorée');

    // Enregistrée pour ce concours, même vide : c'est elle
    test_settings(['structure' => ['name' => 'Mon club', 'contact_phone' => '06 12 34 56 78']], 1);
    assert_same(['Mon club', '06 12 34 56 78'], [registrarc_load_structure(1)['name'], registrarc_load_structure(1)['contact_phone']]);
    test_settings(['structure' => []], 1);
    assert_true(registrarc_structure_is_empty(registrarc_load_structure(1)), 'vidée volontairement');
});
