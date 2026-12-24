<?php
// ============================================================================
// RegistrArc - invoice.php
// Facture individuelle ou groupée
//
// Appel individuel : invoice.php?ids=123
// Appel groupé     : invoice.php?ids=123,124,125
//
// Paiements lus depuis : Modules/Custom/RegistrArc/data/payments_<TourId>.json
// Aucun paiement n'est lu ou écrit dans Qualifications.QuNotes
//
// Tarifs :
// - tarifs de base depuis data/settings_<TourId>.json
// - règles avancées cumulées si plusieurs règles correspondent
// - si aucune règle avancée ne correspond : tarif de base
//
// Visuels compétition :
// - ToLeft / ToRight via ScorePDF si disponibles
// - ToBottom via ScorePDF si disponible
// - aucune logique QRCode prise en compte ici
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');
require_once('Common/pdf/ScorePDF.inc.php');

$TourId = registrarc_page_tour_id();

// ---------------------------------------------------------------------------
// Lecture des IDs demandés
// ---------------------------------------------------------------------------
$idsParam = '';

if (isset($_GET['ids'])) {
    $idsParam = $_GET['ids'];
} elseif (isset($_GET['id'])) {
    $idsParam = $_GET['id'];
}

$invoiceParam = isset($_GET['num']) ? trim((string)$_GET['num']) : '';
$engagementIds = [];

foreach (explode(',', $idsParam) as $id) {
    $id = intval(trim($id));

    if ($id > 0) {
        $engagementIds[] = $id;
    }
}

$engagementIds = array_values(array_unique($engagementIds));

// ---------------------------------------------------------------------------
// Images
// ---------------------------------------------------------------------------
function registrarc_image_to_data_uri($path) {
    if (!$path || !is_file($path)) {
        return '';
    }

    $info = @getimagesize($path);

    if ($info === false || empty($info['mime'])) {
        return '';
    }

    $content = @file_get_contents($path);

    if ($content === false) {
        return '';
    }

    return 'data:' . $info['mime'] . ';base64,' . base64_encode($content);
}

// ---------------------------------------------------------------------------
// Visuels compétition via ScorePDF
// ---------------------------------------------------------------------------
function registrarc_get_competition_visuals(array $tournament) {
    $visuals = [
        'name' => isset($tournament['name']) ? $tournament['name'] : '',
        'where' => isset($tournament['where']) ? $tournament['where'] : '',
        'when' => isset($tournament['when_label']) ? $tournament['when_label'] : '',
        'left_logo_src' => '',
        'right_logo_src' => '',
        'bottom_image_src' => '',
        'has_left_logo' => false,
        'has_right_logo' => false,
        'has_bottom_image' => false,
    ];

    if (!class_exists('ScorePDF')) {
        return $visuals;
    }

    try {
        $pdf = new ScorePDF(true);

        if (!empty($pdf->Name)) {
            $visuals['name'] = $pdf->Name;
        }

        if (!empty($pdf->Where)) {
            $visuals['where'] = $pdf->Where;
        }

        if (!empty($pdf->WhenF) || !empty($pdf->WhenT)) {
            $dateLabel = registrarc_tournament_date_string($pdf->WhenF, $pdf->WhenT);

            if ($dateLabel !== '') {
                $visuals['when'] = $dateLabel;
            }
        }

        if (!empty($pdf->PrintLogo) && !empty($pdf->ToPaths) && is_array($pdf->ToPaths)) {
            if (!empty($pdf->ToPaths['ToLeft']) && file_exists($pdf->ToPaths['ToLeft'])) {
                $visuals['left_logo_src'] = registrarc_image_to_data_uri($pdf->ToPaths['ToLeft']);
                $visuals['has_left_logo'] = ($visuals['left_logo_src'] !== '');
            }

            if (!empty($pdf->ToPaths['ToRight']) && file_exists($pdf->ToPaths['ToRight'])) {
                $visuals['right_logo_src'] = registrarc_image_to_data_uri($pdf->ToPaths['ToRight']);
                $visuals['has_right_logo'] = ($visuals['right_logo_src'] !== '');
            }
        }

        if (!empty($pdf->BottomImage) && !empty($pdf->ToPaths) && is_array($pdf->ToPaths)) {
            if (!empty($pdf->ToPaths['ToBottom']) && file_exists($pdf->ToPaths['ToBottom'])) {
                $visuals['bottom_image_src'] = registrarc_image_to_data_uri($pdf->ToPaths['ToBottom']);
                $visuals['has_bottom_image'] = ($visuals['bottom_image_src'] !== '');
            }
        }
    } catch (Exception $e) {
        return $visuals;
    }

    return $visuals;
}

// ---------------------------------------------------------------------------
// Erreur
// ---------------------------------------------------------------------------
function registrarc_render_error($title, $message) {
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars($title); ?></title>
        <style>
            body {
                font-family: Arial, Helvetica, sans-serif;
                background: #f9fafb;
                color: #111827;
                padding: 30px;
            }

            .box {
                max-width: 700px;
                margin: 0 auto;
                background: #fff;
                border-radius: 8px;
                padding: 20px;
                box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
            }

            h1 {
                font-size: 20px;
                margin-top: 0;
            }

            .error {
                color: #c62828;
                font-weight: 700;
            }

            .btn {
                display: inline-flex;
                margin-top: 12px;
                padding: 8px 14px;
                background: #1b497c;
                color: #fff;
                text-decoration: none;
                border-radius: 999px;
                font-size: 13px;
                font-weight: 700;
            }
        </style>
    </head>

    <body>
        <div class="box">
            <h1><?php echo htmlspecialchars($title); ?></h1>
            <p class="error"><?php echo htmlspecialchars($message); ?></p>
            <a href="index.php" class="btn">Retour</a>
        </div>
    </body>
    </html>
    <?php
    exit();
}

// ---------------------------------------------------------------------------
// Données
// ---------------------------------------------------------------------------
$issuedInvoice = null;

if ($invoiceParam !== '') {
    $issuedInvoice = registrarc_find_invoice($TourId, $invoiceParam);

    if (!$issuedInvoice || intval($issuedInvoice['tour_id']) !== $TourId) {
        registrarc_render_error('Facture introuvable', 'Aucune facture n° ' . $invoiceParam . ' pour ce concours.');
    }

    $engagementIds = $issuedInvoice['engagement_ids'];
}

if (empty($engagementIds)) {
    registrarc_render_error(
        'Facture impossible',
        'Aucun engagement sélectionné pour générer la facture.'
    );
}

$tournament = registrarc_get_tournament_info($TourId);
$competitionVisuals = registrarc_get_competition_visuals($tournament);
$paymentModes = registrarc_load_payment_modes($TourId);

// Structure qui émet la facture (Paramètres, partie 3) ; sans nom, l'organisateur d'I@nseo
$structure = registrarc_load_structure($TourId);
if ($structure['name'] === '') {
    $structure['name'] = $tournament['organizer_name'] !== '' ? $tournament['organizer_name'] : $tournament['organizer_code'];
}
$structureLine = implode(' · ', array_filter([$structure['phone'] !== '' ? 'Tél. ' . $structure['phone'] : '', $structure['email']], 'strlen'));

$canWrite = registrarc_can_write($TourId);

if ($issuedInvoice) {
    // Facture émise : contenu figé au moment de l'émission
    $rows = $issuedInvoice['snapshot']['rows'];
} else {
    $rows = registrarc_invoice_rows($TourId, $engagementIds, $paymentModes);
}

if (empty($rows)) {
    registrarc_render_error(
        'Facture impossible',
        'Aucun engagement trouvé pour cette facture.'
    );
}

$total = 0;

foreach ($rows as $row) {
    $total += $row['amount'];
}

$customerGroups = registrarc_build_invoice_customer_groups($rows);
$isGroupedInvoice = registrarc_invoice_is_grouped($rows);

// ---------------------------------------------------------------------------
// Émettre la facture : numéro définitif et copie figée (bouton « Émettre la
// facture », ou envoi par e-mail d'une facture encore en aperçu)
// ---------------------------------------------------------------------------
function registrarc_invoice_page_issue($TourId, array $engagementIds, array $rows, $total) {
    $number = registrarc_issue_invoice($TourId, $engagementIds, [
        'rows' => $rows,
        'total' => $total,
    ]);

    if ($number === '') {
        registrarc_render_error('Facture non émise', "Erreur lors de l'enregistrement." . registrarc_storage_error_suffix());
    }

    // Reçu fait : la demande de reçu de ces engagements s'efface de la liste et du Kiosk
    registrarc_mark_receipts_issued($TourId, $engagementIds, $number);

    return $number;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['issue_invoice']) && !$issuedInvoice) {
    checkACL(AclParticipants, AclReadWrite);

    $formError = registrarc_check_form($TourId);

    if ($formError !== '') {
        registrarc_render_error('Facture non émise', $formError);
    }

    $number = registrarc_invoice_page_issue($TourId, $engagementIds, $rows, $total);

    header('Location: invoice.php?num=' . rawurlencode($number));
    exit();
}

$existingInvoice = $issuedInvoice ? null : registrarc_invoice_for_ids($TourId, $engagementIds);

// Facture déjà émise pour ces engagements, reçu encore demandé : « Reçu remis » indique que
// cette facture sert de reçu et efface la demande
$pendingReceipts = 0;

if ($existingInvoice) {
    $invoicePayments = registrarc_load_payments($TourId);

    foreach ($engagementIds as $id) {
        if (!empty($invoicePayments[(string)$id]['receipt_required'])) {
            $pendingReceipts++;
        }
    }
}

if ($existingInvoice && $pendingReceipts > 0 && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['receipt_done'])) {
    checkACL(AclParticipants, AclReadWrite);

    $formError = registrarc_check_form($TourId);

    if ($formError !== '') {
        registrarc_render_error('Reçu non enregistré', $formError);
    }

    if (!registrarc_mark_receipts_issued($TourId, $engagementIds, $existingInvoice['number'])) {
        registrarc_render_error('Reçu non enregistré', "Erreur lors de l'enregistrement." . registrarc_storage_error_suffix());
    }

    header('Location: invoice.php?num=' . rawurlencode($existingInvoice['number']));
    exit();
}

// ---------------------------------------------------------------------------
// Envoyer par e-mail (preview) : l'adresse est demandée dans la fenêtre. Une
// facture encore en aperçu est d'abord émise (numéro définitif) ; une facture
// déjà émise pour ces engagements part telle quelle. Rien n'est émis si le
// réglage ou l'adresse ne vont pas. Envoi : lib/registrarc_mail.inc.php
// ---------------------------------------------------------------------------
$pageUrl = $issuedInvoice
    ? 'invoice.php?num=' . rawurlencode($issuedInvoice['number'])
    : 'invoice.php?ids=' . implode(',', $engagementIds);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mail_invoice'])) {
    checkACL(AclParticipants, AclReadWrite);

    // Une facture déjà émise s'envoie même concours clôturé ; l'émettre, non
    $to = isset($_POST['mail_to']) ? trim((string)$_POST['mail_to']) : '';
    $invoice = $issuedInvoice ? $issuedInvoice : $existingInvoice;
    $problem = registrarc_check_form($TourId, true);

    if ($problem === '') {
        $problem = registrarc_mail_account_problem(registrarc_load_mail_account());
    }

    if ($problem === '' && !registrarc_mail_valid_address($to)) {
        $problem = 'adresse du destinataire invalide';
    }

    if ($problem === '' && !$invoice && registrarc_is_closed($TourId)) {
        $problem = 'le concours est clôturé : la facture ne peut plus être émise';
    }

    if ($problem === '') {
        if (!$invoice) {
            $invoice = registrarc_find_invoice($TourId, registrarc_invoice_page_issue($TourId, $engagementIds, $rows, $total));
        }

        if (count($engagementIds) === 1 && !empty($_POST['mail_keep'])) {
            registrarc_mail_set_address($TourId, $engagementIds[0], $to);
        }

        $result = registrarc_mail_send_invoice($TourId, $invoice, $to);
        $pageUrl = 'invoice.php?num=' . rawurlencode($invoice['number']);
        $problem = $result['ok'] ? '' : $result['error'];
    }

    if ($problem === '') {
        registrarc_flash('facture', 'Facture n° ' . $invoice['number'] . ' envoyée à ' . $to . '.', 'success');
    } else {
        registrarc_flash('facture', 'Facture non envoyée. ' . ucfirst(rtrim($problem, '.')) . '.', 'error');
        $_SESSION['RegistrArc_invoice_mail_to'] = $to;
    }

    header('Location: ' . $pageUrl);
    exit();
}

// Fenêtre d'envoi : adresse connue de l'archer (saisie dans RegistrArc, sinon
// I@nseo) pour une facture individuelle ; après un échec, l'adresse tapée
$mailFlash = registrarc_flash('facture');
$mailProblem = '';
$mailTo = '';
$mailReopen = false;

if ($canWrite) {
    $mailProblem = registrarc_mail_account_problem(registrarc_load_mail_account());

    if (!empty($_SESSION['RegistrArc_invoice_mail_to'])) {
        $mailTo = (string)$_SESSION['RegistrArc_invoice_mail_to'];
        $mailReopen = $mailFlash && $mailFlash['type'] === 'error';
        unset($_SESSION['RegistrArc_invoice_mail_to']);
    } elseif (count($engagementIds) === 1) {
        $mailStore = registrarc_load_mail_store($TourId);
        $mailRequest = isset($mailStore['requests'][(string)$engagementIds[0]]) && is_array($mailStore['requests'][(string)$engagementIds[0]])
            ? $mailStore['requests'][(string)$engagementIds[0]]
            : [];
        $mailTo = registrarc_mail_address_for($engagementIds[0], $mailRequest, registrarc_ianseo_emails($TourId))['email'];
    }
}

if ($issuedInvoice) {
    $invoiceNumber = $issuedInvoice['number'];
    $invoiceDate = date('d/m/Y', strtotime($issuedInvoice['issued_at']));
} else {
    $invoiceNumber = 'aperçu, non numérotée';
    $invoiceDate = date('d/m/Y');
}

// ---------------------------------------------------------------------------
// HTML
// ---------------------------------------------------------------------------
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Facture <?php echo htmlspecialchars($invoiceNumber); ?></title>

    <link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/invoice.css'); ?>">
</head>

<body>
    <?php if ($mailFlash): ?>
        <div class="notice notice-<?php echo $mailFlash['type'] === 'success' ? 'success' : 'error'; ?> no-print"><?php echo htmlspecialchars($mailFlash['message']); ?></div>
    <?php endif; ?>

    <?php if (!$issuedInvoice): ?>
        <div class="notice no-print">
            <?php if ($existingInvoice): ?>
                Une facture a déjà été émise pour ces engagements :
                <a href="invoice.php?num=<?php echo rawurlencode($existingInvoice['number']); ?>">facture n° <?php echo htmlspecialchars($existingInvoice['number']); ?></a>.

                <?php if ($pendingReceipts > 0 && $canWrite): ?>
                    <form method="POST" class="notice-receipt">
                        <?php echo registrarc_form_fields($TourId); ?>
                        Reçu demandé : si cette facture sert de reçu,
                        <button type="submit" name="receipt_done" value="1" class="btn btn-small">Reçu remis</button>
                        efface la demande.
                    </form>
                <?php endif; ?>
            <?php else: ?>
                Aperçu : cette facture n'a pas encore de numéro. « Émettre la facture » lui attribue un numéro définitif
                et l'enregistre telle quelle, pour pouvoir la réimprimer à l'identique.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="invoice-page">
        <div class="competition-header">
            <div class="competition-logo">
                <?php if (!empty($competitionVisuals['has_left_logo'])): ?>
                    <img src="<?php echo htmlspecialchars($competitionVisuals['left_logo_src']); ?>" alt="Logo gauche">
                <?php endif; ?>
            </div>

            <div class="competition-info">
                <div class="competition-name">
                    <?php echo htmlspecialchars($competitionVisuals['name']); ?>
                </div>

                <?php if (!empty($competitionVisuals['where'])): ?>
                    <div class="competition-where">
                        <?php echo htmlspecialchars($competitionVisuals['where']); ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($competitionVisuals['when'])): ?>
                    <div class="competition-date">
                        <?php echo htmlspecialchars($competitionVisuals['when']); ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="competition-logo">
                <?php if (!empty($competitionVisuals['has_right_logo'])): ?>
                    <img src="<?php echo htmlspecialchars($competitionVisuals['right_logo_src']); ?>" alt="Logo droit">
                <?php endif; ?>
            </div>
        </div>

        <div class="invoice-header">
            <div>
                <div class="brand-title">Facture</div>

                <div class="issuer">
                    <?php if ($structure['name'] !== ''): ?>
                        <div class="issuer-name"><?php echo htmlspecialchars($structure['name']); ?></div>
                    <?php endif; ?>

                    <?php if ($structure['address'] !== ''): ?>
                        <div class="issuer-line"><?php echo nl2br(htmlspecialchars($structure['address']), false); ?></div>
                    <?php endif; ?>

                    <?php if ($structureLine !== ''): ?>
                        <div class="issuer-line"><?php echo htmlspecialchars($structureLine); ?></div>
                    <?php endif; ?>

                    <?php if ($structure['contact'] !== '' || $structure['contact_phone'] !== ''): ?>
                        <div class="issuer-contact">
                            Contact :
                            <?php if ($structure['contact'] !== ''): ?>
                                <?php // Nom en gras, fonction après la virgule en texte normal ?>
                                <?php $contactParts = array_map('trim', explode(',', $structure['contact'], 2)); ?>
                                <strong><?php echo htmlspecialchars($contactParts[0]); ?></strong><?php echo isset($contactParts[1]) && $contactParts[1] !== '' ? ', ' . htmlspecialchars($contactParts[1]) : ''; ?><?php echo $structure['contact_phone'] !== '' ? ' ·' : ''; ?>
                            <?php endif; ?>
                            <?php echo htmlspecialchars($structure['contact_phone']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="invoice-meta">
                <strong>Facture n° :</strong> <?php echo htmlspecialchars($invoiceNumber); ?><br>
                <strong>Date :</strong> <?php echo htmlspecialchars($invoiceDate); ?><br>
                <strong>Type :</strong> <?php echo $isGroupedInvoice ? 'Facture groupée' : 'Facture individuelle'; ?>
            </div>
        </div>

        <div class="box-grid">
            <div class="box">
                <div class="box-title">Concours</div>
                <div class="box-content">
<?php echo htmlspecialchars($tournament['name']); ?>

<?php if ($tournament['organizer_name'] || $tournament['organizer_code']): ?>
Organisateur : <?php echo htmlspecialchars($tournament['organizer_name'] ?: $tournament['organizer_code']); ?>
<?php endif; ?>

<?php if (!empty($tournament['where'])): ?>
Lieu : <?php echo htmlspecialchars($tournament['where']); ?>
<?php endif; ?>

<?php if (!empty($tournament['when_label'])): ?>
Date : <?php echo htmlspecialchars($tournament['when_label']); ?>
<?php endif; ?>
                </div>
            </div>

            <div class="box">
                <div class="box-title">Facturé à</div>

                <?php if (!empty($customerGroups)): ?>
                    <div class="customer-groups">
                        <?php foreach ($customerGroups as $group): ?>
                            <div class="customer-group">
                                <div class="customer-club">
                                    <?php echo htmlspecialchars($group['club']); ?>
                                </div>

                                <div class="customer-archers">
                                    <?php foreach ($group['archers'] as $archer): ?>
                                        <div class="customer-archer">
                                            <?php echo htmlspecialchars($archer); ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="box-content">—</div>
                <?php endif; ?>
            </div>
        </div>

        <table>
            <thead>
                <tr>
                    <th style="width:7%;">Eng.</th>
                    <th style="width:11%;">Licence</th>
                    <th style="width:18%;">Archer</th>
                    <th style="width:9%;">Catégorie</th>
                    <th style="width:10%;">Départ</th>
                    <th style="width:10%;">Cible</th>
                    <th style="width:9%;" class="right">Montant</th>
                    <th style="width:12%;">Tarif</th>
                    <th style="width:7%;">Statut</th>
                    <th style="width:7%;">Paiement</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td class="center">n° <?php echo intval($row['numero_engagement']); ?></td>
                        <td><?php echo htmlspecialchars($row['licence']); ?></td>
                        <td>
                            <?php echo htmlspecialchars(trim($row['nom'] . ' ' . $row['prenom'])); ?>
                            <?php if (!empty($row['absent'])): ?>
                                <br><span class="mention-absent">Absent</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars($row['categorie']); ?></td>
                        <td><?php echo htmlspecialchars($row['session_label']); ?></td>
                        <td><?php echo htmlspecialchars($row['target_label']); ?></td>
                        <td class="right"><?php echo registrarc_format_montant($row['amount']); ?> €</td>
                        <td>
                            <span class="<?php echo htmlspecialchars($row['tarif_type_class']); ?>">
                                <?php echo htmlspecialchars($row['tarif_type_label']); ?>
                            </span>
                        </td>
                        <td>
                            <span class="<?php echo ($row['payment_status_label'] !== 'Non payé') ? 'status-paid' : 'status-unpaid'; ?>">
                                <?php echo htmlspecialchars($row['payment_status_label']); ?>
                            </span>
                        </td>
                        <td><?php echo htmlspecialchars($row['payment_method_label']); ?></td>
                    </tr>
                <?php endforeach; ?>

                <tr class="total-row">
                    <td colspan="6" class="right">Total</td>
                    <td class="right"><?php echo registrarc_format_montant($total); ?> €</td>
                    <td colspan="3"></td>
                </tr>
            </tbody>
        </table>

        <?php if (!empty($competitionVisuals['has_bottom_image'])): ?>
            <div class="bottom-image-wrapper">
                <img src="<?php echo htmlspecialchars($competitionVisuals['bottom_image_src']); ?>" alt="Logo / sponsors" class="bottom-image">
            </div>
        <?php endif; ?>

        <div class="invoice-foot">Facture éditée avec Registr'Arc, le module de greffe pour I@nseo</div>
    </div>

    <div class="actions">
        <button type="button" class="btn btn-ghost" onclick="closeInvoiceTab();">
            Retour
        </button>

        <?php if (!$issuedInvoice && !$existingInvoice && $canWrite): ?>
            <form method="POST" style="display:inline;" onsubmit="return confirm('Émettre la facture ? Elle recevra un numéro définitif.');">
                <?php echo registrarc_form_fields($TourId); ?>
                <button type="submit" name="issue_invoice" value="1" class="btn btn-success">Émettre la facture</button>
            </form>
        <?php endif; ?>

        <?php if ($canWrite): ?>
            <button type="button" class="btn btn-mail" onclick="return openInvoiceMail();">
                Envoyer par e-mail… <?php echo registrarc_mail_preview_badge(); ?>
            </button>
        <?php endif; ?>

        <button type="button" class="btn btn-primary" onclick="window.print();">
            Imprimer / Enregistrer en PDF
        </button>
    </div>

    <?php // Envoyer par e-mail : l'adresse est toujours demandée avant l'envoi ?>
    <?php if ($canWrite): ?>
        <?php $mailWillIssue = !$issuedInvoice && !$existingInvoice; ?>
        <dialog id="mailInvoice" class="mail-dialog no-print"<?php echo $mailReopen ? ' data-open="1"' : ''; ?>>
            <form method="POST" onsubmit="return sendInvoiceMail(this);">
                <?php echo registrarc_form_fields($TourId); ?>
                <input type="hidden" name="mail_invoice" value="1">
                <h3>Envoyer la facture par e-mail <?php echo registrarc_mail_preview_badge(); ?></h3>
                <p class="mail-dialog-sub">
                    <?php if ($issuedInvoice): ?>
                        Facture n° <?php echo htmlspecialchars($issuedInvoice['number']); ?>, en PDF.
                    <?php elseif ($existingInvoice): ?>
                        La facture n° <?php echo htmlspecialchars($existingInvoice['number']); ?>, déjà émise pour ces engagements, part en PDF.
                    <?php else: ?>
                        Cette facture n'a pas encore de numéro : elle est d'abord émise (numéro définitif), comme avec « Émettre la facture », puis envoyée en PDF.
                    <?php endif; ?>
                </p>

                <?php if ($mailProblem !== ''): ?>
                    <p class="mail-dialog-problem">
                        <?php echo htmlspecialchars($mailProblem); ?>
                        <a href="config_tarifs.php#mail">Régler l'envoi</a>
                    </p>
                <?php endif; ?>

                <label class="mail-dialog-field">
                    <span>Adresse du destinataire</span>
                    <input type="email" name="mail_to" required maxlength="254" autocomplete="email" placeholder="adresse@exemple.fr" value="<?php echo htmlspecialchars($mailTo); ?>">
                </label>

                <?php if (count($engagementIds) === 1): ?>
                    <label class="mail-dialog-keep">
                        <input type="checkbox" name="mail_keep" value="1" checked>
                        Garder cette adresse pour l'archer, dans Registr'Arc (I@nseo n'est pas modifié)
                    </label>
                <?php endif; ?>

                <div class="mail-dialog-actions">
                    <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close();">Annuler</button>
                    <button type="submit" class="btn btn-success"<?php echo $mailProblem !== '' ? ' disabled' : ''; ?>>
                        <?php echo $mailWillIssue ? 'Émettre et envoyer' : 'Envoyer'; ?>
                    </button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>

    <script>
        // Envoyer par e-mail : fenêtre de l'adresse ; bouton bloqué pendant l'envoi (un seul e-mail)
        function openInvoiceMail() {
            var dialog = document.getElementById('mailInvoice');
            var input = dialog ? dialog.querySelector('input[name="mail_to"]') : null;

            if (!dialog || typeof dialog.showModal !== 'function') {
                return false;
            }

            dialog.showModal();
            input.focus();
            input.select();

            return false;
        }

        function sendInvoiceMail(form) {
            var button = form.querySelector('button[type="submit"]');

            button.disabled = true;
            button.textContent = 'Envoi en cours…';

            return true;
        }

        (function () {
            var dialog = document.getElementById('mailInvoice');

            if (dialog && dialog.getAttribute('data-open') === '1') {
                openInvoiceMail();
            }
        })();

        function closeInvoiceTab() {
            window.close();

            setTimeout(function() {
                if (!window.closed) {
                    window.location.href = 'index.php';
                }
            }, 300);

            return false;
        }
    </script>
</body>
</html>