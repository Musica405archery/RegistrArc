<?php
// ============================================================================
// RegistrArc - lib/registrarc_pdf.inc.php
// PDF du module, faits en mémoire avec les classes d'I@nseo (TCPDF, ScorePDF) :
// - facture émise (même contenu que invoice.php), pour l'envoi par e-mail ;
// - feuille de marque d'un archer : celle du module Custom voisin s'il y en a un
//   (registrarc_sc_scorecard_lib()) et le concours en ISK-NG Lite, sinon, sans rien dire, celle d'I@nseo
//   (même règle que fdm.php) ;
// - réglages de l'impression des feuilles de marque d'I@nseo, partagés avec fdm.php.
// Chargé seulement quand il sert (fdm.php, envoi par e-mail). Lecture seule.
// ============================================================================

require_once('Common/pdf/ScorePDF.inc.php');
require_once('Common/Fun_FormatText.inc.php');
require_once('Common/Fun_Sessions.inc.php');
require_once('Common/Lib/ScorecardsLib.php');

// Réglages de la page d'impression des feuilles de marque d'I@nseo
// (Qualification/PrintScore.php), avec ses choix par défaut pour l'en-tête ;
// toutes les distances du concours sur la même feuille
function registrarc_fdm_options($TourId) {
    $numDist = 1;
    $rs = safe_r_sql("SELECT ToNumDist FROM Tournament WHERE ToId = " . intval($TourId));

    if ($row = safe_fetch($rs)) {
        $numDist = max(1, min(8, intval($row->ToNumDist)));
    }

    $options = [
        'ScoreDraw' => 'CompleteTotals',    // feuille complète (schéma + données) + colonne des totaux progressifs
        'PersonalScore' => '1',             // toutes les distances de l'archer sur une seule page
        'ScoreFilled' => '1',               // avec les résultats des flèches
        'ScoreDist' => range(1, $numDist),
        'ScoreFlags' => '1',                // drapeau / logo du club
        'ScorePageHeaderFooter' => '1',     // en-tête et pied de page sur la page entière…
        'ScoreHeader' => '0',               // …qui remplace l'en-tête et le logo de la compétition
        'ScoreLogos' => '0',
        'ScoreBarcode' => '0',
    ];

    if (!empty($_SESSION['TourField3D'])) {
        $options['TourField3D'] = $_SESSION['TourField3D'];
    }

    return $options;
}

// ---------------------------------------------------------------------------
// Feuille de marque d'un archer
// ---------------------------------------------------------------------------
function registrarc_mail_scorecard_pdf($TourId, array $engagement) {
    $id = intval($engagement['engagement_id']);

    if ((string)$engagement['session'] === '') {
        return ['ok' => false, 'error' => 'archer sans départ : pas de feuille de marque'];
    }

    $content = null;
    $scLib = registrarc_sc_scorecard_lib($TourId);

    if ($scLib !== '') {
        require_once($scLib);

        if (function_exists('sc_print_pdf_string')) {
            $content = (string)sc_print_pdf_string($TourId, [$id]);
        }
    }

    if ($content === null) {
        $content = CreateSessionScorecard(intval($engagement['session']), 1, 999, registrarc_fdm_options($TourId) + ['Entry' => $id])->Output('', 'S');
    }

    if ((string)$content === '') {
        return ['ok' => false, 'error' => 'feuille de marque introuvable'];
    }

    return [
        'ok' => true,
        'error' => '',
        'name' => 'Feuille-de-marque-' . registrarc_safe_filename_part($engagement['nom'] . '-' . $engagement['prenom']) . '.pdf',
        'content' => $content,
    ];
}

// ---------------------------------------------------------------------------
// Facture émise, en PDF (pièce jointe : registrarc_mail_invoice_attachment())
// ---------------------------------------------------------------------------
// Facture émise en PDF (chaîne) : même contenu et même ordre que invoice.php
function registrarc_invoice_pdf_content($TourId, array $invoice) {
    $h = function ($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    };

    $tournament = registrarc_get_tournament_info($TourId);
    $visual = ['name' => $tournament['name'], 'where' => $tournament['where'], 'when' => $tournament['when_label']];
    $images = ['ToLeft' => '', 'ToRight' => '', 'ToBottom' => ''];

    // Nom, lieu, dates et logos du concours, comme les impressions d'I@nseo
    try {
        $score = new ScorePDF(true);

        if (!empty($score->Name)) {
            $visual['name'] = $score->Name;
        }

        if (!empty($score->Where)) {
            $visual['where'] = $score->Where;
        }

        if (!empty($score->WhenF) || !empty($score->WhenT)) {
            $when = registrarc_tournament_date_string($score->WhenF, $score->WhenT);
            $visual['when'] = $when !== '' ? $when : $visual['when'];
        }

        foreach (['ToLeft' => !empty($score->PrintLogo), 'ToRight' => !empty($score->PrintLogo), 'ToBottom' => !empty($score->BottomImage)] as $key => $wanted) {
            if ($wanted && !empty($score->ToPaths[$key]) && is_file($score->ToPaths[$key])) {
                $images[$key] = $score->ToPaths[$key];
            }
        }
    } catch (Exception $ex) {
        // visuels d'I@nseo indisponibles : ceux du concours suffisent
    }

    $structure = registrarc_load_structure($TourId);

    if ($structure['name'] === '') {
        $structure['name'] = $tournament['organizer_name'] !== '' ? $tournament['organizer_name'] : $tournament['organizer_code'];
    }

    $rows = $invoice['snapshot']['rows'];
    $total = $invoice['snapshot']['total'];
    $groups = registrarc_build_invoice_customer_groups($rows);

    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->setPrintHeader(false);
    $pdf->setPrintFooter(false);
    $pdf->SetMargins(12, 12, 12);
    $pdf->SetAutoPageBreak(true, 14);
    $pdf->SetCreator("Registr'Arc");
    $pdf->SetTitle('Facture ' . $invoice['number']);
    $pdf->AddPage();
    $pdf->SetFont('dejavusans', '', 9);

    // En-tête du concours : logos aux coins, nom, lieu et dates au milieu
    foreach (['ToLeft' => 12, 'ToRight' => 168] as $key => $x) {
        if ($images[$key] !== '') {
            $pdf->Image($images[$key], $x, 10, 30, 18, '', '', '', true, 300, '', false, false, 0, true);
        }
    }

    $head = '<div style="text-align:center;"><span style="font-size:13pt;font-weight:bold;">' . $h($visual['name']) . '</span>'
        . ($visual['where'] !== '' ? '<br><span style="font-size:8.5pt;color:#444444;">' . $h($visual['where']) . '</span>' : '')
        . ($visual['when'] !== '' ? '<br><span style="font-size:8.5pt;color:#444444;">' . $h($visual['when']) . '</span>' : '')
        . '</div>';
    $pdf->writeHTMLCell(120, 0, 45, 11, $head, 0, 1);
    $pdf->SetY(max($pdf->GetY(), 30) + 2);

    // Structure qui émet la facture, numéro, date et type
    $issuer = '<span style="font-size:20pt;font-weight:bold;">Facture</span>';

    if ($structure['name'] !== '') {
        $issuer .= '<br><b>' . $h($structure['name']) . '</b>';
    }

    if ($structure['address'] !== '') {
        $issuer .= '<br>' . nl2br($h($structure['address']), false);
    }

    $line = implode(' · ', array_filter([$structure['phone'] !== '' ? 'Tél. ' . $structure['phone'] : '', $structure['email']], 'strlen'));

    if ($line !== '') {
        $issuer .= '<br>' . $h($line);
    }

    if ($structure['contact'] !== '' || $structure['contact_phone'] !== '') {
        $parts = array_map('trim', explode(',', $structure['contact'], 2));
        $issuer .= '<br>Contact : ' . ($structure['contact'] !== '' ? '<b>' . $h($parts[0]) . '</b>' . (isset($parts[1]) && $parts[1] !== '' ? ', ' . $h($parts[1]) : '') : '')
            . ($structure['contact'] !== '' && $structure['contact_phone'] !== '' ? ' · ' : '') . $h($structure['contact_phone']);
    }

    $meta = '<b>Facture n° :</b> ' . $h($invoice['number'])
        . '<br><b>Date :</b> ' . $h(date('d/m/Y', strtotime($invoice['issued_at'])))
        . '<br><b>Type :</b> ' . (registrarc_invoice_is_grouped($rows) ? 'Facture groupée' : 'Facture individuelle');

    $html = '<table cellpadding="0" cellspacing="0"><tr><td width="62%">' . $issuer . '</td><td width="38%" align="right">' . $meta . '</td></tr></table>'
        . '<hr style="height:1.5px;color:#111111;"><br>';

    // Concours et client
    $concours = $h($tournament['name']);
    $organizer = $tournament['organizer_name'] ?: $tournament['organizer_code'];

    if ($organizer) {
        $concours .= '<br>Organisateur : ' . $h($organizer);
    }

    if (!empty($tournament['where'])) {
        $concours .= '<br>Lieu : ' . $h($tournament['where']);
    }

    if (!empty($tournament['when_label'])) {
        $concours .= '<br>Date : ' . $h($tournament['when_label']);
    }

    $customer = '';

    foreach ($groups as $group) {
        $customer .= ($customer !== '' ? '<br>' : '') . '<b>' . $h($group['club']) . '</b>';

        foreach ($group['archers'] as $archer) {
            $customer .= '<br>' . $h($archer);
        }
    }

    $box = 'border:0.3px solid #c9ced6;';
    $html .= '<table cellpadding="6" cellspacing="0"><tr>'
        . '<td width="49%" style="' . $box . '"><span style="font-size:7.5pt;color:#6b7280;">CONCOURS</span><br>' . $concours . '</td>'
        . '<td width="2%"></td>'
        . '<td width="49%" style="' . $box . '"><span style="font-size:7.5pt;color:#6b7280;">FACTURÉ À</span><br>' . ($customer !== '' ? $customer : '—') . '</td>'
        . '</tr></table><br><br>';

    // Lignes
    $th = 'background-color:#eef1f6;font-weight:bold;border-bottom:0.3px solid #9aa3b2;';
    $td = 'border-bottom:0.3px solid #e3e7ee;';
    $columns = [['Eng.', 6, 'C'], ['Licence', 11, 'L'], ['Archer', 19, 'L'], ['Catégorie', 9, 'L'], ['Départ', 9, 'L'], ['Cible', 8, 'L'], ['Montant', 9, 'R'], ['Tarif', 11, 'L'], ['Statut', 7, 'L'], ['Paiement', 11, 'L']];
    $html .= '<table cellpadding="3" cellspacing="0" style="font-size:7.5pt;"><tr>';

    foreach ($columns as $c) {
        $html .= '<td width="' . $c[1] . '%" align="' . $c[2] . '" style="' . $th . '">' . $c[0] . '</td>';
    }

    $html .= '</tr>';

    foreach ($rows as $row) {
        $cells = [
            'n° ' . intval($row['numero_engagement']),
            $h($row['licence']),
            $h(trim($row['nom'] . ' ' . $row['prenom']))
                . (!empty($row['absent']) ? '<br><span style="font-size:6.5pt;font-weight:bold;color:#991b1b;">ABSENT</span>' : ''),
            $h($row['categorie']),
            $h($row['session_label']),
            $h($row['target_label']),
            registrarc_format_montant($row['amount']) . ' €',
            $h($row['tarif_type_label']),
            $h($row['payment_status_label']),
            $h($row['payment_method_label']),
        ];
        $html .= '<tr>';

        foreach ($cells as $i => $cell) {
            $html .= '<td width="' . $columns[$i][1] . '%" align="' . $columns[$i][2] . '" style="' . $td . '">' . $cell . '</td>';
        }

        $html .= '</tr>';
    }

    $html .= '<tr><td width="62%" align="right" style="font-weight:bold;">Total</td><td width="9%" align="right" style="font-weight:bold;">' . registrarc_format_montant($total) . ' €</td><td width="29%"></td></tr></table>';
    $pdf->writeHTML($html, true, false, true, false, '');

    if ($images['ToBottom'] !== '') {
        $pdf->Ln(4);
        $pdf->Image($images['ToBottom'], 12, $pdf->GetY(), 186, 25, '', '', 'N', true, 300, 'C', false, false, 0, true);
    }

    $pdf->Ln(6);
    $pdf->SetFont('dejavusans', '', 7);
    $pdf->SetTextColor(107, 114, 128);
    $pdf->Cell(0, 4, "Facture éditée avec Registr'Arc, le module de greffe pour I@nseo", 'T', 1, 'C');

    return $pdf->Output('', 'S');
}
