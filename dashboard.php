<?php
// ============================================================================
// RegistrArc - dashboard.php
// Tableau de bord du concours : chiffres, répartition par mode / départ / club,
// caisse (page Trésorier), factures émises, exports pour le tableur, clôture du concours (la sauvegarde se fait dans les paramètres).
//
// dashboard.php?page=tresorier : ouvre directement la page Trésorier
// dashboard.php?page=envois : la vue Envois (factures et feuilles de marque par e-mail)
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');
require_once(dirname(__FILE__) . '/lib/registrarc_caisse_view.inc.php');
require_once(dirname(__FILE__) . '/lib/registrarc_mail_view.inc.php');

$TourId = registrarc_page_tour_id();

$hasWriteRight = hasACL(AclParticipants, AclReadWrite);
$isClosed = registrarc_is_closed($TourId);

// ---------------------------------------------------------------------------
// Actions : clôturer / rouvrir le concours, restaurer une sauvegarde
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkACL(AclParticipants, AclReadWrite);

    $reopening = isset($_POST['reopen']);
    $formError = registrarc_check_form($TourId, $reopening);

    if ($formError !== '') {
        registrarc_flash('dashboard', $formError, 'error');
    } elseif (isset($_POST['close_tournament'])) {
        registrarc_set_closed($TourId, true);
        registrarc_flash('dashboard', 'Concours clôturé : plus aucune modification n\'est possible.', 'info');
    } elseif ($reopening) {
        registrarc_set_closed($TourId, false);
        registrarc_flash('dashboard', 'Concours rouvert.', 'success');
    }

    header('Location: dashboard.php');
    exit();
}

// ---------------------------------------------------------------------------
// Données du tableau de bord : lib/registrarc_dashboard.inc.php. Deux vues,
// Greffe et Trésorier, chacune en parties numérotées et repliables (comme les
// paramètres). Les chiffres et graphiques sont dessinés dans les emplacements
// data-viz-tiles / data-viz-cards par assets/js/dashboard.js, sans bibliothèque
// externe. Aucun nom d'archer n'est transmis.
// ---------------------------------------------------------------------------
$tournament = registrarc_get_tournament_info($TourId);
$vizData = registrarc_dashboard_data($TourId);

$invoices = registrarc_invoices_for_tour($TourId);
$flash = registrarc_flash('dashboard');

// Vue Envois : demandes, états et journal (lib/registrarc_mail.inc.php), formulaires vers mail.php
$mailOverview = registrarc_mail_overview($TourId);
$mailAccount = registrarc_load_mail_account();
$mailProblem = registrarc_mail_account_problem($mailAccount);
$mailFlash = registrarc_flash('envois');

$PAGE_TITLE = 'RegistrArc - Tableau de bord';
include('Common/Templates/head.php');
registrarc_page_open('Tableau de bord', $tournament['name'], 'dashboard');
registrarc_render_flash($flash);
?>
<link rel="stylesheet" href="<?php echo registrarc_asset_url('lib/js/leaflet/leaflet.css'); ?>">
<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/dashboard.css'); ?>">
<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/mail.css'); ?>">

<?php if ($isClosed): ?>
    <div class="rg-alert rg-alert-info"><strong>Concours clôturé :</strong> plus aucune modification n'est possible. Il peut être rouvert dans la vue Trésorier, partie « Sauvegarde et fin du concours ».</div>
<?php endif; ?>

<?php
// Partie repliable de la page, sous un bandeau numéroté (comme les paramètres)
function registrarc_dash_section_open($id, $num, $title, $sub) {
    ?>
    <section class="rg-dash-section" data-section="<?php echo htmlspecialchars($id); ?>" id="<?php echo htmlspecialchars($id); ?>">
        <div class="rg-dash-banner" role="button" tabindex="0" aria-expanded="true" title="Replier / déplier cette partie">
            <span class="rg-dash-banner-num"><?php echo intval($num); ?></span>
            <div>
                <div class="rg-dash-banner-title"><?php echo htmlspecialchars($title); ?></div>
                <div class="rg-dash-banner-sub"><?php echo htmlspecialchars($sub); ?></div>
            </div>
            <span class="rg-dash-banner-chevron" aria-hidden="true"></span>
        </div>
        <div class="rg-dash-section-body">
    <?php
}

function registrarc_dash_section_close() {
    echo "        </div>\n    </section>\n";
}
?>

<div class="rg-viz rg-dash" id="rgViz">
    <div class="rg-dash-bar rg-noprint">
        <div class="rg-dash-switch" role="tablist" aria-label="Vue du tableau de bord">
            <button type="button" role="tab" data-page="greffe" aria-selected="true">
                <span class="rg-dash-switch-title">Greffe</span>
                <span class="rg-dash-switch-sub">Les archers : qui est passé, qui vient</span>
            </button>
            <button type="button" role="tab" data-page="tresorier" aria-selected="false">
                <span class="rg-dash-switch-title">Trésorier</span>
                <span class="rg-dash-switch-sub">L'argent : caisse, recettes, banque</span>
            </button>
            <button type="button" role="tab" data-page="envois" aria-selected="false">
                <span class="rg-dash-switch-title">Envois <?php echo registrarc_mail_preview_badge(); ?></span>
                <span class="rg-dash-switch-sub">Factures et feuilles de marque par e-mail</span>
            </button>
        </div>
        <div class="rg-field rg-dash-session">
            <label for="rgVizSession">Départ</label>
            <select id="rgVizSession">
                <option value="*">Tous les départs</option>
                <?php foreach ($vizData['sessions'] as $session): ?>
                    <option value="<?php echo htmlspecialchars($session); ?>"><?php echo htmlspecialchars($session !== '' ? 'Départ ' . $session : 'Sans départ'); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <noscript><div class="rg-card"><p class="rg-help">Les chiffres et graphiques ont besoin de JavaScript.</p></div></noscript>

    <!-- ================= Vue Greffe ================= -->
    <div class="rg-dash-page" data-dashboard-page="greffe">
        <?php registrarc_dash_section_open('g-bref', 1, 'En bref', 'Archers, passage au greffe, places, non payés et ce qu\'il faut vérifier'); ?>
            <div data-viz-tiles="greffe"></div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('g-passage', 2, 'Passage au greffe', 'Combien d\'archers sont passés, départ par départ, et à quelle heure'); ?>
            <div class="rg-viz-cards" data-viz-cards="g-checkin,g-affluence"></div>
            <p class="rg-help rg-dash-hint rg-noprint">Le pointage se fait dans la <a href="index.php?view=archer">liste des engagements, vue Par archer</a>.</p>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('g-departs', 3, 'Départs et blasons', 'Places prises et libres de chaque départ, blasons à préparer'); ?>
            <div class="rg-viz-cards" data-viz-cards="g-places,g-faces"></div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('g-qui', 4, 'Qui vient ?', 'Armes, catégories, clubs et carte des clubs'); ?>
            <div class="rg-viz-cards" data-viz-cards="g-armes,g-categories,g-clubs,g-map"></div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('g-outils', 5, 'Outils du greffe', 'Étiquettes, villes des clubs et liste pour le tableur'); ?>
            <div class="rg-card">
                <div class="rg-form">
                    <a class="rg-btn" href="qrcodes.php">Imprimer les QR codes</a>
                    <a class="rg-btn" href="clubs.php">Villes des clubs (carte)</a>
                    <a class="rg-btn" href="export.php?type=engagements">Liste des engagements (tableur)</a>
                </div>
            </div>
        <?php registrarc_dash_section_close(); ?>
    </div>

    <!-- ================= Vue Trésorier ================= -->
    <div class="rg-dash-page" data-dashboard-page="tresorier" hidden>
        <?php registrarc_dash_section_open('t-bref', 1, 'En bref', 'Encaissé, reste dû, chèques à déposer et écart de caisse'); ?>
            <div data-viz-tiles="tresorier"></div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('caisse', 2, 'Caisse', 'Fond de caisse, opérations et clôture'); ?>
            <div class="rg-caisse-panel">
                <?php registrarc_render_flash(registrarc_flash('caisse')); ?>
                <?php registrarc_render_caisse($TourId, null, 'panel'); ?>
            </div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('t-recettes', 3, 'Recettes', 'Par mode de paiement, par départ, au fil du temps, et ce qui reste dû'); ?>
            <div class="rg-viz-cards" data-viz-cards="t-modes,t-sessions,t-timeline,t-due-clubs"></div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('t-banque', 4, 'Banque et factures', 'Remises de chèques, clôtures, factures émises et fichiers pour le tableur'); ?>
            <div class="rg-viz-cards" data-viz-cards="t-bank"></div>

            <div class="rg-card rg-dash-card-gap">
                <h2>Factures émises</h2>
                <?php if (empty($invoices)): ?>
                    <p class="rg-help">Aucune facture émise pour ce concours. Une facture reçoit un numéro quand on clique sur « Émettre la facture » depuis son aperçu.</p>
                <?php else: ?>
                    <div class="rg-table-wrap">
                        <table class="rg-table">
                            <thead><tr><th>Numéro</th><th>Date</th><th>Archers</th><th class="right">Total</th><th>Émise par</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($invoices as $number => $invoice): ?>
                                    <?php
                                    $names = [];

                                    foreach ($invoice['snapshot']['rows'] as $row) {
                                        $names[trim($row['nom'] . ' ' . $row['prenom'])] = true;
                                    }
                                    ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($number); ?></strong></td>
                                        <td class="num"><?php echo htmlspecialchars(date('d/m/Y H:i', strtotime($invoice['issued_at']))); ?></td>
                                        <td><?php echo htmlspecialchars(implode(', ', array_keys($names))); ?></td>
                                        <td class="right num"><?php echo registrarc_format_montant($invoice['snapshot']['total']); ?> €</td>
                                        <td><?php echo htmlspecialchars(isset($invoice['operator']) ? $invoice['operator'] : ''); ?></td>
                                        <td><a href="invoice.php?num=<?php echo rawurlencode($number); ?>" target="_blank">Voir / réimprimer</a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <div class="rg-card">
                <h2>Fichiers et paiements en ligne</h2>
                <p class="rg-help">Fichiers à ouvrir dans un tableur (Excel, LibreOffice), et import des paiements faits en ligne.</p>
                <div class="rg-form">
                    <a class="rg-btn" href="export.php?type=engagements">Liste des engagements</a>
                    <a class="rg-btn" href="export.php?type=journal">Journal des opérations</a>
                    <a class="rg-btn" href="bankchequedeposite.php" target="_blank">Remises de chèques</a>
                    <a class="rg-btn" href="helloasso.php">Importer des paiements HelloAsso</a>
                </div>
            </div>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('t-fin', 5, 'Fin du concours', 'Le bilan financier, puis la clôture du concours'); ?>
            <!-- La sauvegarde se fait dans les paramètres (Export / Import du concours) -->
            <div class="rg-grid">
                <div class="rg-card">
                    <h2>Bilan financier</h2>
                    <p class="rg-help">Tout l'argent du concours sur une page : encaissé par mode de paiement, remboursements, mouvements de caisse, remises de chèques, clôtures, factures et reste dû par club. À imprimer ou enregistrer en PDF pour les comptes du club.</p>
                    <a class="rg-btn rg-btn-primary" href="bilan.php" target="_blank">Ouvrir le bilan</a>
                </div>

                <div class="rg-card">
                    <h2>Fin du concours</h2>
                    <?php if ($isClosed): ?>
                        <p class="rg-help">Le concours est clôturé. Le rouvrir permet de nouveau d'encaisser et de modifier.</p>
                        <?php if ($hasWriteRight): ?>
                            <form method="POST">
                                <?php echo registrarc_form_fields($TourId); ?>
                                <button type="submit" name="reopen" value="1" class="rg-btn">Rouvrir le concours</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="rg-help">Une fois les comptes faits, clôturez le concours : plus personne ne pourra encaisser ni modifier, jusqu'à sa réouverture.</p>
                        <?php if ($hasWriteRight): ?>
                            <form method="POST" onsubmit="return confirm('Clôturer le concours ? Plus aucune modification ne sera possible jusqu\'à sa réouverture.');">
                                <?php echo registrarc_form_fields($TourId); ?>
                                <button type="submit" name="close_tournament" value="1" class="rg-btn rg-btn-danger">Clôturer le concours</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php registrarc_dash_section_close(); ?>
    </div>

    <!-- ================= Vue Envois : factures et feuilles de marque par e-mail ================= -->
    <div class="rg-dash-page" data-dashboard-page="envois" hidden>
        <?php registrarc_render_flash($mailFlash); ?>

        <?php registrarc_dash_section_open('e-bref', 1, 'En bref', 'Demandes à envoyer, en attente, envoyées et échecs'); ?>
            <?php registrarc_render_mail_summary($mailOverview, $mailAccount, $mailProblem); ?>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('e-demandes', 2, 'Demandes', 'Une ligne par engagement (archer et départ) : facture et feuille de marque, adresse, état'); ?>
            <?php registrarc_render_mail_requests($TourId, $mailOverview, $mailProblem, $hasWriteRight); ?>
        <?php registrarc_dash_section_close(); ?>

        <?php registrarc_dash_section_open('e-journal', 3, 'Journal des envois', 'Qui a envoyé quoi, à qui, quand (les 100 derniers)'); ?>
            <?php registrarc_render_mail_log($mailOverview); ?>
        <?php registrarc_dash_section_close(); ?>
    </div>
</div>

<?php if ($hasWriteRight): ?>
    <?php registrarc_render_mail_dialog($TourId, 'dashboard'); ?>
<?php endif; ?>

<script type="application/json" id="rgVizData"><?php echo json_encode($vizData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?></script>
<!-- Carte des clubs : Leaflet 1.9.4 (BSD-2-Clause), fond OpenStreetMap chargé en ligne -->
<script src="<?php echo registrarc_asset_url('lib/js/leaflet/leaflet.js'); ?>"></script>
<script src="<?php echo registrarc_asset_url('assets/js/dashboard.js'); ?>"></script>
<script src="<?php echo registrarc_asset_url('assets/js/mail.js'); ?>"></script>

<?php
registrarc_page_close();
include('Common/Templates/tail.php');
