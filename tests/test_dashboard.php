<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Données du tableau de bord : complètes, cohérentes, sans donnée personnelle

test('tableau de bord : données par engagement et opérations de caisse, sans nom ni licence', function () {
    $paid = test_add_entry('LIC001', 'CLU15F', '1099000', 1);
    $chq = test_add_entry('LIC001', 'CLU15F', '1099000', 2);
    $due = test_add_entry('LIC002', 'CLS1H', '1077000', 1, '0', '');
    file_put_contents(registrarc_archers_file_path(1), json_encode([(string)$due => ['late' => true, 'note' => 'paiera demain']]));

    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (iPhone) Mobile';
    registrarc_record_payments(1, [$paid], 'ESP', true, 'kiosque');
    registrarc_record_payments(1, [$chq], 'CHQ', false, 'kiosque');
    registrarc_create_deposit(1, [['group_id' => '', 'engagement_ids' => [$chq]]]);
    registrarc_close_cash(1, 8, '');

    $d = registrarc_dashboard_data(1);
    $r = $d['records'];

    assert_same(3, count($r));
    assert_same($r[0]['a'], $r[1]['a'], 'même archer pour les deux départs de LIC001');
    assert_true($r[0]['a'] !== $r[2]['a']);
    assert_same('jeunes', $r[0]['age']);
    assert_same(['paid', 'paid', 'due'], array_column($r, 'st'));
    assert_amount(10, $r[2]['d']);
    assert_same(1, $r[1]['dep'], 'chèque déposé');
    assert_same([1, 1], [$r[2]['u'], $r[2]['n']], 'sans cible, note');
    assert_true(!isset($r[2]['l']), 'plus d\'inscription tardive');
    assert_same([1, 1, 0], array_column($r, 'ci'), 'payés au kiosque : passés au greffe (option cochée par défaut)');
    assert_same('Standard', $r[0]['t']);

    assert_same(2, count($d['journal']));
    assert_same(['payment', 8.0, 'ESP', '1', 'Testeur'], array_slice($d['journal'][0], 1), 'sans poste ni origine depuis la fin de la page Terrain');
    assert_same(1, count($d['deposits']));
    assert_amount(0, $d['closures'][0]['diff'], '8 € comptés pour 8 € attendus');
    assert_same(['1', '2'], $d['sessions']);

    $json = json_encode($d, JSON_UNESCAPED_UNICODE);
    foreach (['LIC001', 'LIC002', 'NOM1', 'Prénom1', 'paiera demain'] as $private) {
        assert_same(false, strpos($json, $private), "« $private » ne doit pas être transmis");
    }
});

test('carte : département du club d\'après son numéro FFTA, départements utiles seulement', function () {
    assert_same('69', registrarc_club_departement('1069012'));
    assert_same('29', registrarc_club_departement('0829001'));
    assert_same('', registrarc_club_departement('1099000'), '99 n\'est pas un département');
    assert_same('', registrarc_club_departement('ESP'), 'club étranger');
    assert_same('', registrarc_club_departement(''));

    $deps = registrarc_departements();
    assert_same('Rhône', $deps['69'][0]);
    assert_true($deps['69'][1] > 45 && $deps['69'][1] < 46.5 && $deps['69'][2] > 4 && $deps['69'][2] < 5, 'centre du Rhône');

    test_add_entry('A1', 'CLS1H', '1069012');
    test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_load_engagements(1, true);  // vide le cache du test précédent
    $d = registrarc_dashboard_data(1);

    assert_same(['69', ''], $d['club_deps']);
    assert_same('{"69":["Rhône",', substr(json_encode($d['departements'], JSON_UNESCAPED_UNICODE), 0, 16), 'objet JSON');
    assert_same(['69'], array_map('strval', array_keys((array)$d['departements'])), 'seuls les départements des clubs présents');
});

test('greffe : places des départs, blasons, arme, sexe et heure de passage', function () {
    test_set_session(1, 2, 4);     // 8 places
    $a = test_add_entry('A1', 'CLS1F', '1069012', 1, '1', 'A', ['division' => 'CL', 'sex' => 1]);
    $b = test_add_entry('B1', 'COS1H', '1069012', 1, '1', 'B', ['division' => 'CO']);
    $c = test_add_entry('C1', 'CLS1H', '1069012', 1, '2', 'A', ['division' => 'CL']);
    $GLOBALS['test_db']['divisions'] = [(object)['DivId' => 'CL', 'DivDescription' => 'Arc Classique'], (object)['DivId' => 'CO', 'DivDescription' => '']];

    $face = function ($id, $name, $size) {
        $row = ['EnId' => $id, 'TfId' => $size, 'TfName' => $name, 'ToNumDist' => 1];

        for ($i = 1; $i <= 8; $i++) {
            $row['TfT' . $i] = $i === 1 ? 1 : 0;
            $row['TfW' . $i] = $i === 1 ? $size : 0;
        }

        return (object)$row;
    };
    $GLOBALS['test_db']['targetfaces'] = [$face($a, 'Blason 122 cm', 122), $face($c, 'Blason 122 cm', 122), $face($b, 'Trispot 40 cm', 40)];

    registrarc_toggle_checkin(1, $a);
    registrarc_set_absent(1, [$c], true);
    registrarc_load_engagements(1, true);
    $d = registrarc_dashboard_data(1);
    $r = $d['records'];

    assert_same([8, 2, 1], $d['places']->{'1'}, '8 places, 2 prises, l\'absent libère la sienne');
    assert_same(['Blason 122 cm', 'Trispot 40 cm'], $d['faces']);
    assert_same([0, 1, 0], array_column($r, 'f'), 'blason de chaque engagement');
    assert_same(['CL', 'CO', 'CL'], array_column($r, 'dv'));
    assert_same(['F', 'H', 'H'], array_column($r, 'sx'));
    assert_same(['Arc Classique', 'CO'], array_values((array)$d['divisions']), 'nom de l\'arme, sinon son code');
    assert_true((bool)preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $r[0]['ct']), 'heure du passage au greffe');
    assert_same(['', ''], [$r[1]['ct'], $r[2]['ct']], 'pas encore passés');
});
