<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Feuille d'accueil du greffe : un départ par feuille, archers par initiale
require_once(dirname(__DIR__) . '/lib/registrarc_accueil.inc.php');

// Nom et prénom d'un archer de la base simulée
function test_accueil_name($id, $nom, $prenom) {
    $GLOBALS['test_db']['entries'][$id - 1]->nom = $nom;
    $GLOBALS['test_db']['entries'][$id - 1]->prenom = $prenom;
}

test('accueil greffe : initiales, tri sans accents, tarif appliqué, paiement et présence', function () {
    test_settings([
        'tarifs' => ['clubs_autres' => ['jeunes' => [1 => 8, 2 => 14], 'adultes' => [1 => 10, 2 => 17]], 'organizer' => ['jeunes' => [1 => 0], 'adultes' => [1 => 0]]],
        'rules' => [['active' => true, 'scope' => 'categorie', 'match' => ['BB'], 'label' => 'Bare bow', 'action' => ['type' => 'fixed_price', 'value' => 6]]],
    ]);

    $a = test_add_entry('A1', 'CLS1H', '1099000', 1, '3', 'A');
    $b = test_add_entry('B1', 'CLU15F', '1099000', 1, '2', 'B');
    $c = test_add_entry('C1', 'CLS1H', '1034000', 1, '1', 'C');
    $d = test_add_entry('A1', 'CLS1H', '1099000', 2, '4', 'A');
    $e = test_add_entry('D1', 'CLS1H', '1077000', 1, '5', 'A');
    $f = test_add_entry('F1', 'BBS1H', '1077000', 1, '6', 'A');
    test_accueil_name($a, 'ÉMONE', 'Anne');
    test_accueil_name($d, 'ÉMONE', 'Anne');
    test_accueil_name($b, 'ENSIEUX', 'Cécile');
    test_accueil_name($c, 'TERRIEUR', 'Alain');
    test_accueil_name($e, "D'ARC", 'Jeanne');
    test_accueil_name($f, 'TATOUILLE', 'Sacha');

    registrarc_record_payments(1, [$a], 'CHQ', false, 'liste');
    registrarc_set_absent(1, [$e], true);

    $modes = registrarc_load_payment_modes(1);
    $build = function ($session) use ($modes) {
        return registrarc_accueil_data(registrarc_load_engagements(1, true), [], $modes, $session);
    };

    assert_same(['1', '2'], array_map('strval', array_keys($build(''))), 'un départ par feuille, dans l\'ordre');

    $all = $build('1');
    assert_same(['1'], array_map('strval', array_keys($all)), 'filtre sur le départ demandé');

    $s = $all['1'];
    assert_same(['D', 'E', 'T'], array_map('strval', array_keys($s['letters'])), 'bandeaux par initiale, « É » rangé sous E');
    assert_same(['ÉMONE Anne', 'ENSIEUX Cécile'], array_column($s['letters']['E'], 'name'), 'tri sans tenir compte des accents');

    $emone = $s['letters']['E'][0];
    assert_same('Standard', $emone['tarif'], 'pas de règle personnalisée');
    assert_same(false, $emone['tarif_special']);
    assert_same('paid', $emone['state']);
    assert_same('Chèque', $emone['method']);
    assert_amount(10, $emone['price']);
    assert_same('1099000', $emone['club_code']);
    assert_same('3A', $emone['target']);
    assert_same(true, $emone['checked_in'], 'payé, donc déjà pointé : case Présent cochée d\'avance');

    $ensieux = $s['letters']['E'][1];
    assert_same('Standard', $ensieux['tarif']);
    assert_same('due', $ensieux['state']);
    assert_amount(8, $ensieux['price']);
    assert_same(false, $ensieux['checked_in']);

    $terrieur = $s['letters']['T'][1];
    assert_same('Standard', $terrieur['tarif'], 'club organisateur : tarif standard à 0 €');
    assert_same('free', $terrieur['state']);

    $bb = $s['letters']['T'][0];
    assert_same('Bare bow', $bb['tarif'], 'règle personnalisée : son libellé');
    assert_same(true, $bb['tarif_special']);
    assert_amount(6, $bb['price']);

    assert_same(true, $s['letters']['D'][0]['absent']);
    assert_same('due', $s['letters']['D'][0]['state']);
    assert_amount(10, $s['letters']['D'][0]['price']);

    // Deuxième départ du même archer : tarif dégressif
    $second = $build('2')['2']['letters']['E'][0];
    assert_same('Standard', $second['tarif']);
    assert_amount(7, $second['price']);
    assert_same('due', $second['state']);
});

test('accueil greffe : initiale sans lettre, engagement supprimé écarté', function () {
    assert_same('E', registrarc_accueil_letter('Élise'));
    assert_same('#', registrarc_accueil_letter('123'));

    $a = test_add_entry('A1', 'CLS1H', '1099000');
    $b = test_add_entry('B1', 'CLS1H', '1099000');
    registrarc_record_payments(1, [$a, $b], 'ESP', false, 'liste');

    $GLOBALS['test_db']['entries'] = array_values(array_filter($GLOBALS['test_db']['entries'], function ($row) use ($a) {
        return $row->engagement_id !== $a;
    }));

    $data = registrarc_accueil_data(registrarc_load_engagements(1, true), [], registrarc_load_payment_modes(1));
    assert_same(['B1'], array_column(array_merge(...array_values($data['1']['letters'])), 'licence'));
});
