<?php
// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Blasons : lecture de TargetFaces, images d'I@nseo, libellé du kiosque

test('blasons : un type par cible / diamètre distinct, image d\'I@nseo ou générique', function () {
    global $CFG;

    $images = $CFG->DOCUMENT_PATH . 'Common/Images/Targets';
    @mkdir($images, 0775, true);
    file_put_contents($images . '/5.svg', '<svg/>');
    file_put_contents($images . '/99.svg', '<svg/>');

    $face = function ($id, $name, $numDist, array $t) {
        $row = ['EnId' => $id, 'TfId' => $id, 'TfName' => $name, 'ToNumDist' => $numDist];

        for ($i = 1; $i <= 8; $i++) {
            $row['TfT' . $i] = isset($t[$i - 1]) ? $t[$i - 1][0] : 0;
            $row['TfW' . $i] = isset($t[$i - 1]) ? $t[$i - 1][1] : 0;
        }

        return (object)$row;
    };

    $GLOBALS['test_db']['targetfaces'] = [
        $face(1, 'Piquet Bleu', 2, [[5, 80], [5, 80], [7, 122]]),   // 3e distance hors concours : ignorée
        $face(2, 'Mixte', 2, [[5, 40], [42, 60]]),                  // pas d'image 42 : image générique
        $face(3, '', 1, [[0, 0]]),                                   // aucune cible
    ];

    try {
        $faces = registrarc_load_target_faces(1);

        assert_same(1, count($faces[1]['faces']), 'mêmes cible et diamètre sur les deux distances');
        assert_same(['target' => 5, 'size' => 80, 'image' => '/Common/Images/Targets/5.svg'], $faces[1]['faces'][0]);
        assert_same('Piquet Bleu · 80 cm', registrarc_target_face_label($faces[1]));

        assert_same('/Common/Images/Targets/99.svg', $faces[2]['faces'][1]['image'], 'image générique');
        assert_same('Mixte · 40 cm / 60 cm', registrarc_target_face_label($faces[2]));
        assert_same('Blason 60cm', registrarc_target_face_label(['name' => 'Blason 60cm', 'faces' => [['target' => 1, 'size' => 60, 'image' => '']]]), 'diamètre déjà dans le nom : pas répété');

        assert_same([], $faces[3]['faces']);
        assert_same('', registrarc_target_face_label($faces[3]));
        assert_same('', registrarc_target_face_label(null), 'archer sans blason');
    } finally {
        @unlink($images . '/5.svg');
        @unlink($images . '/99.svg');
        @rmdir($images);
        @rmdir(dirname($images));
        @rmdir(dirname(dirname($images)));
        @rmdir($CFG->DOCUMENT_PATH);
    }
});

test('blasons : rouge seulement si la catégorie a un blason par défaut et que l\'archer en a un autre', function () {
    $face = function ($id, $tfId, $name) {
        $row = ['EnId' => $id, 'TfId' => $tfId, 'TfName' => $name, 'ToNumDist' => 1];

        for ($i = 1; $i <= 8; $i++) {
            $row['TfT' . $i] = $i === 1 ? 5 : 0;
            $row['TfW' . $i] = $i === 1 ? 80 : 0;
        }

        return (object)$row;
    };
    $candidate = function ($id, $tfId, $name, $default) {
        return (object)['EnId' => $id, 'TfId' => $tfId, 'TfName' => $name, 'TfDefault' => $default];
    };

    $GLOBALS['test_db']['targetfaces'] = [
        $face(1, 2, 'Piquet Bleu'),   // blason par défaut de sa catégorie
        $face(2, 3, 'Piquet Blanc'),  // autre que le défaut (Piquet Bleu)
        $face(3, 4, 'Spécial'),       // catégorie sans blason marqué par défaut
    ];

    // Déjà triés comme la requête : par archer, le premier est celui d'I@nseo
    $GLOBALS['test_db']['defaultfaces'] = [
        $candidate(1, 2, 'Piquet Bleu', 1),
        $candidate(1, 3, 'Piquet Blanc', 0),
        $candidate(2, 2, 'Piquet Bleu', 1),
        $candidate(2, 3, 'Piquet Blanc', 0),
        $candidate(3, 4, 'Spécial', 0),
        $candidate(3, 5, 'Autre', 0),
    ];

    $faces = registrarc_load_target_faces(1);

    assert_true($faces[1]['is_default'], 'blason par défaut');
    assert_same(false, $faces[2]['is_default'], 'blason changé');
    assert_same('Piquet Bleu', $faces[2]['default_name']);
    assert_true($faces[3]['is_default'], 'pas de blason par défaut défini : pas de rouge');
});

test('places des départs : un absent libère sa place, blason potentiel de chaque place libre', function () {
    // Départ 1 : 3 cibles de 4 archers à partir de la cible 1 ; départ 2 non réglé dans I@nseo
    test_set_session(1, 3, 4, 1, ' Samedi - 14h ');
    test_set_session(2, 0, 4, 1);

    // Nom du départ saisi dans I@nseo, pour les boutons du Kiosk
    assert_same('Samedi - 14h', registrarc_load_session_layouts(1)['1']['name']);

    $t1 = [test_add_entry('A1', 'CLS1H', '1099000', 1, '1', 'A'), test_add_entry('A2', 'CLS1H', '1099000', 1, '1', 'B'), test_add_entry('A3', 'CLS1H', '1099000', 1, '1', 'C')];
    $t2a = test_add_entry('B1', 'CLS1H', '1099000', 1, '2', 'A');
    $t2b = test_add_entry('B2', 'CLS1H', '1099000', 1, '2', 'B');
    test_add_entry('C1', 'CLS1H', '1099000', 1, '0', '');   // non affecté
    test_add_entry('D1', 'CLS1H', '1099000', 2, '1', 'A');

    $face = function ($id, $name, $size) {
        $row = ['EnId' => $id, 'TfId' => $size, 'TfName' => $name, 'ToNumDist' => 1];

        for ($i = 1; $i <= 8; $i++) {
            $row['TfT' . $i] = $i === 1 ? 5 : 0;
            $row['TfW' . $i] = $i === 1 ? $size : 0;
        }

        return (object)$row;
    };

    $GLOBALS['test_db']['targetfaces'] = [
        $face($t1[0], 'Trispot', 40), $face($t1[1], 'Trispot', 40), $face($t1[2], 'Trispot', 40),
        $face($t2a, 'Blason', 60), $face($t2b, 'Blason', 60),
    ];

    registrarc_set_absent(1, [$t2b], true);

    $engagements = registrarc_load_engagements(1, true);
    // Engagement supprimé d'I@nseo, gardé pour son paiement : n'occupe pas de place
    $engagements[] = ['engagement_id' => 99, 'session' => '1', 'removed' => true, 'absent' => '', 'target' => '3', 'letter' => 'A', 'target_is_unassigned' => false];

    $places = registrarc_session_places(registrarc_load_session_layouts(1), $engagements, registrarc_load_target_faces(1));

    assert_same([1], array_keys($places), 'départ non réglé : pas de places');
    assert_same(12, $places['1']['capacity']);
    assert_same(5, $places['1']['taken'], '3 + 1 placés et 1 non affecté');
    assert_same(1, $places['1']['absent']);
    assert_same(1, $places['1']['removed'], 'engagement supprimé d\'I@nseo : place libérée, signalée en rouge');
    assert_same(1, $places['1']['unassigned']);
    assert_same(7, $places['1']['free'], '12 - 5 : la place de l\'absent est libre');

    $faces = $places['1']['faces'];
    assert_same(['Blason · 60 cm', 'Trispot · 40 cm', ''], array_column($faces, 'label'), 'les plus nombreuses d\'abord, cible vide en dernier');
    assert_same([3, 1, 4], array_column($faces, 'count'), 'cible 2 : C, D et la place de l\'absent');
    assert_same([[2], [1], [3]], array_column($faces, 'targets'));
});

test('départs commencés : 3e volée de la distance 1 (ISK ou flèches), ou score en total', function () {
    $GLOBALS['test_db']['ends'] = [(object)['DiSession' => 1, 'DiArrows' => 3], (object)['DiSession' => 2, 'DiArrows' => 6]];

    // Départ 1 : deux volées seulement ; départ 2 (6 flèches) : deux volées aussi
    test_add_entry('A1', 'CLS1H', '1069012', 1, '1', 'A', ['d1_arrows' => 'AA9' . '987' . str_repeat(' ', 54)]);
    test_add_entry('B1', 'CLS1H', '1069012', 2, '1', 'A', ['d1_arrows' => str_repeat('9', 12) . str_repeat(' ', 48)]);
    assert_same([], registrarc_started_sessions(1), 'pas encore la 3e volée');

    // Départ 1 : 3e volée saisie à la flèche (ISK importé ou saisie dans I@nseo)
    $GLOBALS['test_db']['entries'][0]->d1_arrows = 'AA9987' . '876' . str_repeat(' ', 51);
    assert_same(['1'], array_map('strval', array_keys(registrarc_started_sessions(1))));

    // Départ 3 : score saisi en total dans I@nseo, sans flèche
    test_add_entry('C1', 'CLS1H', '1069012', 3, '1', 'A', ['d1_score' => 280]);
    // Départ 4 : 3e volée reçue de l'ISK, pas encore importée ; 2e volée seulement au départ 5
    test_add_entry('D1', 'CLS1H', '1069012', 4);
    $isk = function ($target, $end, $arrows, $distance = 1) {
        return (object)['IskDtTargetNo' => $target, 'IskDtType' => 'Q', 'IskDtDistance' => $distance, 'IskDtEndNo' => $end, 'IskDtArrowstring' => $arrows];
    };
    $GLOBALS['test_db']['isk'] = [$isk('4.001A', 3, '987'), $isk('5.002B', 2, '999'), $isk('5.002B', 3, '999', 2)];

    $started = array_map('strval', array_keys(registrarc_started_sessions(1)));
    sort($started);
    assert_same(['1', '3', '4'], $started, 'départ 2 : 2 volées de 6 flèches ; départ 5 : 3e volée de la distance 2 seulement');
});
