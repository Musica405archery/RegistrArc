<?php
// ============================================================================
// RegistrArc - lib/registrarc_dashboard.inc.php
// Données du tableau de bord (dashboard.php), mises en forme dans le navigateur
// par assets/js/dashboard.js : pages Greffe et Trésorier.
//
// Aucun calcul de montant ici : tout vient de registrarc_load_engagements(),
// du journal de caisse, des remises et des clôtures. Aucun nom d'archer ni
// numéro de licence n'est transmis : chaque archer devient un simple numéro.
// ============================================================================

function registrarc_dashboard_data($TourId) {
    $engagements = registrarc_load_engagements($TourId);
    $ageClasses = registrarc_load_age_classes($TourId);
    $targetFaces = registrarc_load_target_faces($TourId);
    $people = registrarc_dashboard_people($TourId);
    $faces = [];
    $faceIndex = [];

    $clubs = [];
    $clubDeps = [];
    $clubPlaces = [];
    $clubCities = registrarc_load_club_cities();
    $clubIndex = [];
    $archerIndex = [];
    $sessions = [];
    $records = [];

    foreach ($engagements as $e) {
        $club = $e['club'] !== '' ? $e['club'] : 'Sans club';

        if (!isset($clubIndex[$club])) {
            $clubIndex[$club] = count($clubs);
            $clubs[] = $club;
            $clubDeps[] = registrarc_club_departement($e['country_code']);

            // Ville du club (corrigée, détectée dans son nom, ou centre du département)
            $place = registrarc_club_location($e['country_code'], [$club, $e['club_full']], $clubCities);
            $clubPlaces[] = $place ? [$place['city'], round($place['lat'], 4), round($place['lon'], 4), $place['source']] : null;
        }

        if (!isset($archerIndex[$e['licence']])) {
            $archerIndex[$e['licence']] = count($archerIndex);
        }

        $sessions[$e['session']] = true;
        $special = registrarc_engagement_special_label($e);
        $id = intval($e['engagement_id']);
        $person = isset($people[$id]) ? $people[$id] : ['', ''];

        // Blason de l'archer dans I@nseo, par son libellé (« Blason 40 cm »)
        $face = isset($targetFaces[$id]) ? registrarc_target_face_label($targetFaces[$id]) : '';

        if ($face !== '' && !isset($faceIndex[$face])) {
            $faceIndex[$face] = count($faces);
            $faces[] = $face;
        }

        $records[] = [
            's' => (string)$e['session'],
            'c' => $clubIndex[$club],
            'a' => $archerIndex[$e['licence']],
            'st' => $e['state'],                                            // paid, due, free, refunded
            'm' => $e['state'] === 'paid' ? $e['payment_method'] : '',
            'p' => $e['state'] === 'paid' ? round((float)$e['amount'], 2) : 0,           // encaissé
            'd' => $e['state'] === 'due' ? round((float)$e['amount_due'], 2) : 0,        // reste dû
            'cat' => $e['categorie'],
            'age' => registrarc_age_category($e['categorie'], $ageClasses),            // jeunes, adultes
            't' => $special !== '' ? $special : 'Standard',                            // tarif
            'u' => $e['target_is_unassigned'] ? 1 : 0,                                 // sans cible
            'up' => !empty($e['is_upgraded']) ? 1 : 0,                                 // surclassé
            'n' => $e['note'] !== '' ? 1 : 0,                                          // note
            'dep' => $e['deposit_id'] !== '' ? 1 : 0,                                  // chèque déposé
            'ci' => $e['checked_in'] !== '' ? 1 : 0,                                   // passé au greffe
            'ct' => (string)substr((string)$e['checked_in'], 0, 16),                         // heure du passage (AAAA-MM-JJ HH:MM)
            'f' => $face !== '' ? $faceIndex[$face] : -1,                              // blason (data.faces)
            'dv' => $person[0],                                                        // arme (division I@nseo)
            'sx' => $person[1],                                                        // F, H, '' si inconnu
            'ab' => $e['absent'] !== '' ? 1 : 0,                                       // signalé absent
            'rm' => !empty($e['removed']) ? 1 : 0,                                     // supprimé d'I@nseo, gardé pour son paiement
        ];
    }

    $sessions = array_map('strval', array_keys($sessions));
    sort($sessions, SORT_NATURAL);

    // Places des départs réglés dans I@nseo : [capacité, prises, absents]
    $places = [];

    foreach (registrarc_session_places(registrarc_load_session_layouts($TourId), $engagements, $targetFaces) as $session => $p) {
        $places[(string)$session] = [$p['capacity'], $p['taken'], $p['absent']];
    }

    // Opérations de caisse : [date, type, montant, mode, départ, opérateur]
    $journal = [];

    foreach (registrarc_load_journal($TourId) as $entry) {
        if (!isset($entry['type']) || !registrarc_journal_is_cash($entry['type'])) {
            continue;
        }

        $id = isset($entry['engagement_id']) ? intval($entry['engagement_id']) : 0;

        $journal[] = [
            isset($entry['at']) ? (string)$entry['at'] : '',
            (string)$entry['type'],
            round(isset($entry['amount']) ? (float)$entry['amount'] : 0, 2),
            isset($entry['method']) ? (string)$entry['method'] : '',
            isset($engagements[$id]) ? (string)$engagements[$id]['session'] : '',
            isset($entry['operator']) && trim((string)$entry['operator']) !== '' ? trim((string)$entry['operator']) : '',
        ];
    }

    $deposits = [];

    foreach (registrarc_load_deposits($TourId) as $deposit) {
        $deposits[] = [
            'id' => (string)$deposit['id'],
            'number' => intval($deposit['number']),
            'at' => (string)$deposit['created_at'],
            'count' => intval($deposit['count']),
            'total' => round((float)$deposit['total'], 2),
        ];
    }

    usort($deposits, function ($a, $b) {
        return $a['number'] - $b['number'];
    });

    $closures = [];

    foreach (registrarc_load_closures($TourId) as $closure) {
        $closures[] = [
            'id' => (string)$closure['id'],
            'to' => (string)$closure['to'],
            'expected' => round((float)$closure['cash_expected'], 2),
            'counted' => $closure['cash_counted'] === null ? null : round((float)$closure['cash_counted'], 2),
            'diff' => $closure['cash_difference'] === null ? null : round((float)$closure['cash_difference'], 2),
        ];
    }

    // Carte : seulement les départements des clubs présents
    $allDeps = registrarc_departements();
    $departements = [];

    foreach (array_unique(array_filter($clubDeps)) as $code) {
        $departements[$code] = $allDeps[$code];
    }

    return [
        'records' => $records,
        'clubs' => $clubs,
        'club_deps' => $clubDeps,          // département de chaque club ('' si inconnu)
        'club_places' => $clubPlaces,      // [commune, latitude, longitude, manual|auto|departement] ou null
        'departements' => (object)$departements,   // code => [nom, latitude, longitude], toujours un objet JSON
        'sessions' => $sessions,
        'places' => (object)$places,       // départ => [capacité, places prises, absents], toujours un objet JSON
        'faces' => $faces,                 // libellés des blasons
        'divisions' => (object)registrarc_dashboard_divisions($TourId),   // code de l'arme => nom dans I@nseo
        'modes' => registrarc_load_payment_modes($TourId),
        'journal' => $journal,
        'deposits' => $deposits,
        'closures' => $closures,
    ];
}

// Arme (division) et sexe de chaque archer d'I@nseo (lecture seule) :
// [EnId => [code de l'arme, 'F' ou 'H']]
function registrarc_dashboard_people($TourId) {
    $TourId = intval($TourId);
    $out = [];

    $rs = safe_r_sql("
        SELECT EnId, TRIM(EnDivision) AS Division, EnSex
        FROM Entries
        WHERE EnTournament = $TourId
          AND EnAthlete = 1
    ");

    while ($rs && ($row = safe_fetch($rs))) {
        $out[intval($row->EnId)] = [(string)$row->Division, intval($row->EnSex) === 1 ? 'F' : 'H'];
    }

    return $out;
}

// Noms des armes du concours, dans l'ordre d'I@nseo : [code => nom]
function registrarc_dashboard_divisions($TourId) {
    $TourId = intval($TourId);
    $out = [];

    $rs = safe_r_sql("
        SELECT TRIM(DivId) AS DivId, DivDescription
        FROM Divisions
        WHERE DivTournament = $TourId
        ORDER BY DivViewOrder, DivId
    ");

    while ($rs && ($row = safe_fetch($rs))) {
        $name = trim((string)$row->DivDescription);
        $out[(string)$row->DivId] = $name !== '' ? $name : (string)$row->DivId;
    }

    return $out;
}

// Département d'un club d'après son numéro FFTA (3e et 4e chiffres, comme les
// règles de tarif par département) ; '' si le numéro ne correspond à aucun département
function registrarc_club_departement($clubCode) {
    $digits = preg_replace('/\D+/', '', (string)$clubCode);

    if (strlen($digits) < 4) {
        return '';
    }

    $code = substr($digits, 2, 2);
    $departements = registrarc_departements();

    return isset($departements[$code]) ? $code : '';
}
