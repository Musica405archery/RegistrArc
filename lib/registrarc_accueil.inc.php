<?php
// ============================================================================
// RegistrArc - lib/registrarc_accueil.inc.php
// Feuille d'accueil du greffe (page accueil.php) : un départ par feuille, les
// archers par ordre alphabétique, groupés par initiale, comme la liste
// alphabétique des participants d'I@nseo (Partecipants/PrnAlphabetical.php,
// dessin dans Common/pdf/chunks/Alphabetical.inc.php), avec la même classe PDF
// (ResultPDF) et le même en-tête de concours. RegistrArc y ajoute le tarif
// appliqué, le prix, le paiement et une case Présent à cocher au greffe.
//
// registrarc_accueil_data() prépare les données (sans base : testable avec
// des engagements fictifs), registrarc_accueil_draw() dessine le PDF.
// ============================================================================

// Départs => initiales => archers, à partir de registrarc_load_engagements().
// $session : numéro du départ, ou '' pour tous les départs (une feuille chacun).
function registrarc_accueil_data(array $engagements, array $faces, array $paymentModes, $session = '') {
    $sessions = [];

    foreach ($engagements as $id => $e) {
        // Supprimé d'I@nseo : plus à accueillir
        if (!empty($e['removed'])) {
            continue;
        }

        $sesNo = (string)$e['session'];

        if ($session !== '' && $sesNo !== (string)$session) {
            continue;
        }

        if (!isset($sessions[$sesNo])) {
            $sessions[$sesNo] = ['session' => $sesNo, 'letters' => []];
        }

        $state = (string)$e['state'];
        $method = (string)$e['payment_method'];
        $face = isset($faces[$id]) ? $faces[$id] : null;
        $price = round((float)($state === 'due' ? $e['amount_due'] : $e['amount']), 2);

        // Réglé en mode Gratuit : affiché « Gratuit », comme un engagement à 0 €
        if ($state === 'paid' && registrarc_is_free_method($method)) {
            $state = 'free';
        }

        $row = [
            'licence' => (string)$e['licence'],
            'nom' => (string)$e['nom'],
            'prenom' => (string)$e['prenom'],
            'name' => trim(mb_strtoupper((string)$e['nom']) . ' ' . (string)$e['prenom']),
            'club_code' => trim((string)$e['country_code']),
            'club' => trim((string)($e['club_full'] !== '' ? $e['club_full'] : $e['club'])),
            'session' => $sesNo,
            'target' => $e['target_is_unassigned'] ? '' : (string)$e['target_no'],
            'categorie' => (string)$e['categorie'],
            'upgraded' => !empty($e['is_upgraded']),
            'face' => $face ? (string)$face['name'] : '',
            'face_other' => $face ? empty($face['is_default']) : false,
            // « Standard », ou le libellé de la règle personnalisée (en italique)
            'tarif' => registrarc_engagement_tarif_label($e),
            'tarif_special' => (string)$e['rule_label'] !== '',
            'price' => $price,
            'state' => $state,
            'method' => (string)$e['state'] === 'paid' ? (isset($paymentModes[$method]) ? (string)$paymentModes[$method] : $method) : '',
            'checked_in' => (string)$e['checked_in'] !== '',
            'absent' => (string)$e['absent'] !== '',
        ];

        $sessions[$sesNo]['letters'][registrarc_accueil_letter($row['nom'])][] = $row;
    }

    // Initiales dans l'ordre, archers par nom puis prénom (sans tenir compte des accents)
    foreach ($sessions as &$s) {
        ksort($s['letters'], SORT_STRING);

        foreach ($s['letters'] as &$rows) {
            usort($rows, function ($a, $b) {
                return strcasecmp(registrarc_accueil_sort_key($a['nom'] . ' ' . $a['prenom']), registrarc_accueil_sort_key($b['nom'] . ' ' . $b['prenom']))
                    ?: strcmp($a['licence'], $b['licence']);
            });
        }
        unset($rows);
    }
    unset($s);

    uksort($sessions, function ($a, $b) {
        return intval($a) - intval($b);
    });

    return $sessions;
}

// Texte sans accents ni signes, pour le tri et l'initiale
function registrarc_accueil_sort_key($text) {
    $text = (string)$text;
    $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;

    // Selon le système, « É » devient « E » ou « 'E » : on ne garde que lettres, chiffres et espaces
    return $ascii !== false ? trim(preg_replace('/[^A-Za-z0-9 ]/', '', $ascii)) : $text;
}

// Initiale du nom, comme les bandeaux A, B, C… d'I@nseo ; « # » sans lettre
function registrarc_accueil_letter($nom) {
    $key = strtoupper(registrarc_accueil_sort_key($nom));

    return preg_match('/[A-Z]/', $key, $m) ? $m[0] : '#';
}

// Dessine la feuille sur un ResultPDF d'I@nseo (première page déjà ouverte)
function registrarc_accueil_draw($pdf, array $sessions, array $options = []) {
    $printedAt = isset($options['printed_at']) ? (string)$options['printed_at'] : date('d/m/Y') . ' à ' . date('H:i');
    $euro = function ($amount) {
        return registrarc_format_montant($amount) . ' €';
    };

    // Colonnes de la maquette A (mm, pour 190 mm), ajustées à la largeur de la page
    $usable = $pdf->getPageWidth() - 2 * IanseoPdf::sideMargin;
    $cols = [
        'licence' => ['Licence', 12, 'C'],
        'name' => ['Archer', 33, 'L'],
        'club' => ['Club', 34, 'L'],
        'session' => ['Dép.', 7, 'C'],
        'target' => ['Cible', 9, 'C'],
        'categorie' => ['Cat.', 11, 'C'],
        'face' => ['Blason', 17, 'C'],
        'tarif' => ['Tarif appliqué', 23, 'L'],
        'price' => ['Prix', 9, 'R'],
        'payment' => ['Paiement', 21, 'L'],
        'present' => ['Prés.', 7, 'C'],
        'receipt' => ['Reçu', 7, 'C'],
    ];
    $scale = $usable / 190;

    foreach ($cols as &$c) {
        $c[1] *= $scale;
    }
    unset($c);

    $codeW = 11 * $scale;
    $rowH = 4.5;
    $first = true;

    $drawHeader = function () use ($pdf, $cols, $usable) {
        $pdf->SetDefaultColor();
        $pdf->SetFont($pdf->FontStd, 'B', 6.5);

        foreach ($cols as $c) {
            $pdf->Cell($c[1], 4.5, $c[0], 1, 0, $c[2] === 'L' ? 'L' : 'C', 1);
        }

        $pdf->Ln();
        $pdf->SetFont($pdf->FontStd, '', 1);
        $pdf->Cell($usable, 0.5, '', 1, 1, 'C', 0);
    };

    // Bandeau de l'initiale ; « Suite » quand elle continue sur une nouvelle page
    $drawLetter = function ($letter, $continued) use ($pdf, $usable) {
        $pdf->SetDefaultColor();
        $pdf->SetFont($pdf->FontStd, 'B', 10);
        $pdf->Cell($usable, 6, $letter, 1, 1, 'C', 1);

        if ($continued) {
            $pdf->SetXY($pdf->GetX() + $usable - 30, $pdf->GetY() - 6);
            $pdf->SetFont($pdf->FontStd, 'I', 6);
            $pdf->Cell(30, 6, 'Suite', 0, 1, 'R', 0);
        }
    };

    // Case à cocher, cochée (V tracé) si l'archer est déjà pointé
    $drawBox = function ($w, $checked) use ($pdf, $rowH) {
        $size = 2.6;
        $bx = $pdf->GetX() + ($w - $size) / 2;
        $by = $pdf->GetY() + ($rowH - $size) / 2;

        $pdf->Cell($w, $rowH, '', 1, 0, 'C', 0);
        $pdf->Rect($bx, $by, $size, $size, 'D');

        if ($checked) {
            $pdf->SetLineWidth(0.35);
            $pdf->Line($bx + 0.5, $by + $size * 0.55, $bx + $size * 0.4, $by + $size * 0.85);
            $pdf->Line($bx + $size * 0.4, $by + $size * 0.85, $bx + $size - 0.4, $by + 0.5);
            $pdf->SetLineWidth(0.1);
        }
    };

    foreach ($sessions as $s) {
        if (!$first) {
            $pdf->AddPage();
        }

        $first = false;

        // Titre du départ
        $pdf->SetDefaultColor();
        $pdf->SetFont($pdf->FontStd, 'B', 12);
        $pdf->Cell($usable * 0.65, 7, 'Accueil greffe - ' . (intval($s['session']) > 0 ? 'Départ ' . $s['session'] : 'Sans départ'), 0, 0, 'L', 0);
        $pdf->SetFont($pdf->FontStd, '', 7);
        $pdf->Cell($usable * 0.35, 7, 'Imprimé le ' . $printedAt, 0, 1, 'R', 0);
        $pdf->Ln(1.5);

        foreach ($s['letters'] as $letter => $rows) {
            // Bandeau, en-tête et au moins deux lignes sur la même page
            if (!$pdf->SamePage(6 + 5 + 2 * $rowH)) {
                $pdf->AddPage();
            }

            $drawLetter($letter, false);
            $drawHeader();

            foreach ($rows as $row) {
                if (!$pdf->SamePage($rowH)) {
                    $pdf->AddPage();
                    $drawLetter($letter, true);
                    $drawHeader();
                }

                // Absent ou remboursé : ligne en gris
                $grey = $row['absent'] || $row['state'] === 'refunded';
                $ink = function () use ($pdf, $grey) {
                    $grey ? $pdf->SetTextColor(0x88, 0x88, 0x88) : $pdf->SetTextColor(0, 0, 0);
                };
                $red = function () use ($pdf, $grey) {
                    if (!$grey) {
                        $pdf->SetTextColor(0xB9, 0x1C, 0x1C);
                    }
                };

                $ink();
                $pdf->SetFont($pdf->FontStd, '', 7);
                $pdf->Cell($cols['licence'][1], $rowH, $row['licence'], 1, 0, 'R', 0, '', 1);

                // Nom barré : archer absent
                $pdf->SetFont($pdf->FontStd, $row['absent'] ? 'BD' : 'B', 7);
                $pdf->Cell($cols['name'][1], $rowH, $row['name'], 1, 0, 'L', 0, '', 1);

                $pdf->SetFont($pdf->FontStd, '', 7);
                $pdf->Cell($codeW, $rowH, $row['club_code'], 'LTB', 0, 'C', 0, '', 1);
                $pdf->Cell($cols['club'][1] - $codeW, $rowH, $row['club'], 'RTB', 0, 'L', 0, '', 1);
                $pdf->Cell($cols['session'][1], $rowH, $row['session'], 1, 0, 'R', 0);
                $pdf->Cell($cols['target'][1], $rowH, $row['target'], 1, 0, 'R', 0);

                // Catégorie en rouge : archer surclassé
                if ($row['upgraded']) {
                    $red();
                }

                $pdf->Cell($cols['categorie'][1], $rowH, $row['categorie'], 1, 0, 'C', 0, '', 1);
                $ink();

                // Blason en rouge : pas celui de sa catégorie
                if ($row['face_other']) {
                    $red();
                }

                $pdf->SetFont($pdf->FontStd, '', 6.5);
                $pdf->Cell($cols['face'][1], $rowH, $row['face'], 1, 0, 'C', 0, '', 1);
                $ink();

                // Tarif spécial en italique
                $pdf->SetFont($pdf->FontStd, $row['tarif_special'] ? 'I' : '', 6.5);
                $pdf->Cell($cols['tarif'][1], $rowH, $row['tarif'], 1, 0, 'L', 0, '', 1);

                $pdf->SetFont($pdf->FontStd, $row['state'] === 'due' ? 'B' : '', 7);
                $pdf->Cell($cols['price'][1], $rowH, $euro($row['price']), 1, 0, 'R', 0, '', 1);

                // Paiement : payé (vert), gratuit, remboursé ; vide s'il reste à payer
                $pdf->SetFont($pdf->FontStd, '', 6.8);

                if ($row['state'] === 'paid') {
                    $grey ? $ink() : $pdf->SetTextColor(0x15, 0x80, 0x3D);
                    $pdf->Cell($cols['payment'][1], $rowH, 'Payé · ' . $row['method'], 1, 0, 'L', 0, '', 1);
                } elseif ($row['state'] === 'due') {
                    $pdf->Cell($cols['payment'][1], $rowH, '', 1, 0, 'L', 0);
                } else {
                    $grey ? $ink() : $pdf->SetTextColor(0x44, 0x44, 0x44);
                    $pdf->Cell($cols['payment'][1], $rowH, $row['state'] === 'free' ? 'Gratuit' : 'Remboursé', 1, 0, 'L', 0);
                }

                // Présent : case à cocher au passage, cochée d'avance si déjà pointé ; ABS si absent
                $ink();

                if ($row['absent']) {
                    $pdf->SetFont($pdf->FontStd, 'B', 5.5);
                    $pdf->Cell($cols['present'][1], $rowH, 'ABS', 1, 0, 'C', 0);
                } else {
                    $drawBox($cols['present'][1], $row['checked_in']);
                }

                // Reçu : case vide, à cocher à la main
                $drawBox($cols['receipt'][1], false);

                $pdf->Ln();
                $pdf->SetDefaultColor();
            }

            $pdf->SetY($pdf->GetY() + 3);
        }
    }

    if (empty($sessions)) {
        $pdf->SetFont($pdf->FontStd, '', 10);
        $pdf->Cell(0, 10, 'Aucun archer pour ce départ.', 0, 1, 'L', 0);
    }
}
