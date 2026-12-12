<?php
// ============================================================================
// RegistrArc - tests/bootstrap.php
// Environnement de test sans I@nseo : fonctions SQL et droits remplacés par des
// doublures, données JSON dans un dossier temporaire vidé avant chaque test.
// ============================================================================

// Outil de développement : uniquement en ligne de commande, jamais depuis le navigateur
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!function_exists('mb_substr')) {
    fwrite(STDERR, "L'extension mbstring est nécessaire (php -d extension=mbstring tests/run.php).\n");
    exit(1);
}

define('REGISTRARC_DATA_DIR', sys_get_temp_dir() . '/registrarc_tests_' . getmypid());

define('AclRoot', 'root');
define('AclParticipants', 'participants');
define('AclReadOnly', 1);
define('AclReadWrite', 2);

$_SESSION = [];

// Configuration I@nseo : images de cibles dans un dossier factice
$CFG = (object)['ROOT_DIR' => '/', 'DOCUMENT_PATH' => REGISTRARC_DATA_DIR . '_ianseo/'];
$_POST = [];
$ModuleName = 'RegistrArc';
$LegacyModuleName = 'Greffe2';

// ---------------------------------------------------------------------------
// Base I@nseo simulée : tables Tournament et Entries (avec Countries / Qualifications)
// ---------------------------------------------------------------------------
$GLOBALS['test_db'] = ['tournament' => null, 'entries' => [], 'targetfaces' => [], 'defaultfaces' => [], 'sessions' => [], 'emails' => [], 'distances' => [], 'divisions' => [], 'ends' => [], 'isk' => []];

function test_set_tournament($organizerCode, $organizerName = 'Club organisateur', $name = 'Concours test') {
    $GLOBALS['test_db']['tournament'] = (object)[
        'ToCommitee' => $organizerCode,
        'ToComDescr' => $organizerName,
        'ToName' => $name,
        'ToWhere' => 'Salle',
        'ToWhenFrom' => '2026-10-17',
        'ToWhenTo' => '2026-10-18',
        'ToNumSession' => 3,
    ];
}

// Ajoute un départ ; retourne son EnId
function test_add_entry($licence, $categorie, $clubCode, $session = 1, $target = '1', $letter = 'A', array $events = []) {
    $id = count($GLOBALS['test_db']['entries']) + 1;
    $GLOBALS['test_db']['entries'][] = (object)($events + [
        'engagement_id' => $id,
        'licence' => strtoupper($licence),
        'nom' => 'NOM' . $id,
        'prenom' => 'Prénom' . $id,
        'categorie' => $categorie,
        'class_code' => '',
        'age_class' => '',
        'club' => 'Club ' . $clubCode,
        'club_full' => '',
        'country_code' => $clubCode,
        'session_no' => $session,
        'target' => $target,
        'letter' => $letter,
        'score' => 0,
        'hits' => 0,
        'EnIndClEvent' => '1',
        'EnTeamClEvent' => '0',
        'EnIndFEvent' => '0',
        'EnTeamFEvent' => '0',
        'EnTeamMixEvent' => '0',
    ]);

    return $id;
}

// Départ réglé dans I@nseo (table Session) : nombre de cibles, archers par cible, nom
function test_set_session($order, $targets, $perTarget, $firstTarget = 1, $name = '') {
    $GLOBALS['test_db']['sessions'][$order] = (object)[
        'SesOrder' => $order,
        'SesName' => $name,
        'SesTar4Session' => $targets,
        'SesAth4Target' => $perTarget,
        'SesFirstTarget' => $firstTarget,
    ];
}

function safe_r_sql($query) {
    // Adresses e-mail des archers (ExtraData, type E) : objets EdId, EdEmail
    if (strpos($query, 'FROM ExtraData') !== false) {
        return ['rows' => $GLOBALS['test_db']['emails']];
    }

    // Flèches par volée de la distance 1 : objets DiSession, DiArrows
    if (strpos($query, 'DiDistance = 1') !== false) {
        return ['rows' => isset($GLOBALS['test_db']['ends']) ? $GLOBALS['test_db']['ends'] : []];
    }

    // Scores de la distance 1 (départs commencés) : flèches et scores fixés sur
    // l'engagement (d1_arrows, d1_score, score), comme la condition de la requête
    if (strpos($query, 'QuD1Arrowstring') !== false) {
        $rows = [];

        foreach ($GLOBALS['test_db']['entries'] as $e) {
            $arrows = isset($e->d1_arrows) ? $e->d1_arrows : '';
            $d1 = isset($e->d1_score) ? $e->d1_score : 0;

            if (intval($e->session_no) > 0 && (intval($e->score) > 0 || $d1 > 0 || trim($arrows) !== '')) {
                $rows[] = (object)['QuSession' => $e->session_no, 'QuD1Arrowstring' => $arrows, 'QuD1Score' => $d1, 'QuScore' => $e->score];
            }
        }

        return ['rows' => $rows];
    }

    // Volées reçues de l'ISK : objets IskDtTargetNo (« départ.cible lettre »), IskDtType,
    // IskDtDistance, IskDtEndNo, IskDtArrowstring, filtrés comme la requête
    if (strpos($query, 'FROM IskData') !== false) {
        $rows = [];

        foreach (isset($GLOBALS['test_db']['isk']) ? $GLOBALS['test_db']['isk'] : [] as $d) {
            if ($d->IskDtType === 'Q' && intval($d->IskDtDistance) === 1 && intval($d->IskDtEndNo) >= 3 && trim($d->IskDtArrowstring) !== '') {
                $rows[] = (object)['IskSession' => explode('.', $d->IskDtTargetNo)[0]];
            }
        }

        return ['rows' => $rows];
    }

    // Flèches d'un départ complet : objets DiSession, Arrows
    if (strpos($query, 'FROM DistanceInformation') !== false) {
        return ['rows' => $GLOBALS['test_db']['distances']];
    }

    // Départs : cibles et archers par cible
    if (strpos($query, 'SesAth4Target') !== false) {
        $rows = $GLOBALS['test_db']['sessions'];
        ksort($rows);

        return ['rows' => array_values($rows)];
    }

    // Blasons : blasons possibles de la catégorie, triés comme I@nseo (premier = par défaut)
    if (strpos($query, 'TfDefault') !== false) {
        return ['rows' => $GLOBALS['test_db']['defaultfaces']];
    }

    // Blasons : jointure Entries / TargetFaces / Tournament
    if (strpos($query, 'TargetFaces') !== false) {
        return ['rows' => $GLOBALS['test_db']['targetfaces']];
    }

    // Arme et sexe des archers (tableau de bord) : division et sexe de l'engagement,
    // sinon les deux premières lettres de sa catégorie, femme si elle finit par F
    if (strpos($query, 'EnSex') !== false) {
        return ['rows' => array_map(function ($e) {
            return (object)[
                'EnId' => $e->engagement_id,
                'Division' => isset($e->division) ? $e->division : substr($e->categorie, 0, 2),
                'EnSex' => isset($e->sex) ? $e->sex : (substr($e->categorie, -1) === 'F' ? 1 : 0),
            ];
        }, $GLOBALS['test_db']['entries'])];
    }

    // Noms des armes du concours
    if (strpos($query, 'FROM Divisions') !== false) {
        return ['rows' => isset($GLOBALS['test_db']['divisions']) ? $GLOBALS['test_db']['divisions'] : []];
    }

    if (strpos($query, 'FROM Tournament') !== false) {
        return ['rows' => $GLOBALS['test_db']['tournament'] ? [$GLOBALS['test_db']['tournament']] : []];
    }

    if (strpos($query, 'FROM Entries') !== false) {
        $rows = $GLOBALS['test_db']['entries'];

        // Même ordre que la requête : licence, départ, cible, EnId
        usort($rows, function ($a, $b) {
            return [$a->licence, $a->session_no, $a->target, $a->letter, $a->engagement_id]
                <=> [$b->licence, $b->session_no, $b->target, $b->letter, $b->engagement_id];
        });

        return ['rows' => $rows];
    }

    return ['rows' => []];
}

function safe_fetch(&$rs) {
    return empty($rs['rows']) ? null : array_shift($rs['rows']);
}

function StrSafe_DB($value) {
    return "'" . addslashes((string)$value) . "'";
}

// Paramètres de modules d'I@nseo : $GLOBALS['test_module_params'][module][nom], sinon la valeur par défaut
function getModuleParameter($module, $name, $default = '') {
    return isset($GLOBALS['test_module_params'][$module][$name]) ? $GLOBALS['test_module_params'][$module][$name] : $default;
}

function hasACL($feature, $level) {
    return true;
}

require_once(dirname(dirname(__FILE__)) . '/lib/registrarc.inc.php');
require_once(dirname(dirname(__FILE__)) . '/lib/registrarc_update.inc.php');

// ---------------------------------------------------------------------------
// Mini lanceur de tests
// ---------------------------------------------------------------------------
$GLOBALS['test_results'] = ['passed' => 0, 'failed' => []];

function test_reset() {
    $dir = REGISTRARC_DATA_DIR;

    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) {
            if (is_file($dir . '/' . $f)) {
                unlink($dir . '/' . $f);
            }
        }
    }

    $GLOBALS['test_db'] = ['tournament' => null, 'entries' => [], 'targetfaces' => [], 'defaultfaces' => [], 'sessions' => [], 'emails' => [], 'distances' => [], 'divisions' => [], 'ends' => [], 'isk' => []];
    $GLOBALS['test_module_params'] = [];
    // Envoi par e-mail : ni réseau ni PDF dans les tests
    unset($GLOBALS['registrarc_mail_transport'], $GLOBALS['registrarc_mail_pdf_maker'], $GLOBALS['registrarc_mail_invoice_pdf_maker']);
    $_POST = ['operator' => 'Testeur'];
    $_SESSION = [];
    test_set_tournament('1034000');
}

function test($name, callable $fn) {
    test_reset();

    try {
        $fn();
        $GLOBALS['test_results']['passed']++;
        echo '.';
    } catch (Throwable $e) {
        $GLOBALS['test_results']['failed'][] = $name . "\n    " . $e->getMessage()
            . "\n    " . basename($e->getFile()) . ':' . $e->getLine();
        echo 'F';
    }
}

function assert_same($expected, $actual, $message = '') {
    if ($expected !== $actual) {
        throw new Exception(($message !== '' ? $message . ' : ' : '')
            . 'attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true));
    }
}

// Montant relu depuis le JSON : 10 et 10.0 sont le même montant
function assert_amount($expected, $actual, $message = '') {
    if (!is_numeric($actual) || abs((float)$expected - (float)$actual) > 0.001) {
        throw new Exception(($message !== '' ? $message . ' : ' : '')
            . 'montant attendu ' . var_export($expected, true) . ', obtenu ' . var_export($actual, true));
    }
}

function assert_true($value, $message = '') {
    assert_same(true, (bool)$value, $message);
}

// Écrit les paramètres du tournoi de test (tarifs par défaut sauf mention)
function test_settings(array $settings, $TourId = 1) {
    @mkdir(REGISTRARC_DATA_DIR, 0775, true);
    file_put_contents(registrarc_settings_file_path($TourId), json_encode($settings));
}

function test_cleanup() {
    test_reset();
    @rmdir(REGISTRARC_DATA_DIR);
}
