<?php
// ============================================================================
// RegistrArc - bilan.php
// Bilan financier de fin de concours, pour le trésorier : tout l'argent du
// concours sur une seule page, à imprimer ou enregistrer en PDF.
// Les chiffres viennent de registrarc_build_report() (lib/registrarc_report.inc.php).
// Ouvert depuis le tableau de bord, vue Trésorier, partie « Fin du concours ».
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');

$TourId = registrarc_page_tour_id();

$tournament = registrarc_get_tournament_info($TourId);
$report = registrarc_build_report($TourId);
$paymentModes = registrarc_load_payment_modes($TourId);
$backUrl = 'dashboard.php?page=tresorier#t-fin';

$modeLabel = function ($code) use ($paymentModes) {
    if ($code === '') {
        return 'Non précisé';
    }

    return isset($paymentModes[$code]) ? $paymentModes[$code] : $code;
};

$euro = function ($amount) {
    return registrarc_format_montant($amount) . ' €';
};

$formatDate = function ($value, $withTime = true) {
    $time = $value !== '' ? strtotime((string)$value) : false;

    return $time ? date($withTime ? 'd/m/Y H:i' : 'd/m/Y', $time) : '—';
};

$infos = array_values(array_filter([$tournament['where'], $tournament['when_label'], $tournament['organizer_name']], function ($v) {
    return trim((string)$v) !== '';
}));

// Totaux des mouvements de caisse
$journalTotals = ['payment' => 0.0, 'cancel' => 0.0, 'refund' => 0.0];

foreach ($report['journal'] as $line) {
    foreach (array_keys($journalTotals) as $key) {
        $journalTotals[$key] = round($journalTotals[$key] + $line[$key], 2);
    }
}

$sumLines = function (array $lines) {
    $count = 0;
    $amount = 0.0;

    foreach ($lines as $line) {
        $count += $line['count'];
        $amount += $line['amount'];
    }

    return ['count' => $count, 'amount' => round($amount, 2)];
};

$byModeTotal = $sumLines($report['by_mode']);
$refundsTotal = $sumLines($report['refunds']);
$dueTotal = $sumLines($report['due_by_club']);
$depositCheques = 0;

foreach ($report['deposits'] as $deposit) {
    $depositCheques += isset($deposit['count']) ? intval($deposit['count']) : 0;
}

$counts = $report['counts'];

$PAGE_TITLE = 'RegistrArc - Bilan du concours';
include('Common/Templates/head.php');
registrarc_page_open('Bilan du concours', $tournament['name'], 'dashboard');
?>
<link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/bilan.css'); ?>">

<div class="rg-form rg-noprint rg-bilan-actions">
    <button type="button" class="rg-btn rg-btn-primary" onclick="window.print();">Imprimer / Enregistrer en PDF</button>
    <a class="rg-btn" href="<?php echo $backUrl; ?>">← Tableau de bord</a>
</div>

<div class="rg-card rg-bilan-head">
    <h2>Bilan financier : <?php echo htmlspecialchars($tournament['name']); ?></h2>
    <p class="rg-help">
        <?php if (!empty($infos)): ?>
            <?php echo htmlspecialchars(implode(' · ', $infos)); ?><br>
        <?php endif; ?>
        Édité le <?php echo date('d/m/Y'); ?> à <?php echo date('H:i'); ?> ·
        <?php if ($report['closed']): ?>
            concours clôturé
        <?php else: ?>
            <strong>concours non clôturé</strong> : les chiffres peuvent encore changer
        <?php endif; ?>
    </p>

    <div class="rg-figures">
        <div class="rg-figure"><strong><?php echo $euro($report['expected']); ?></strong><span>attendu</span></div>
        <div class="rg-figure"><strong><?php echo $euro($report['collected']); ?></strong><span>encaissé</span></div>
        <div class="rg-figure"><strong class="<?php echo $report['remaining'] > 0 ? 'rg-bilan-warn' : ''; ?>"><?php echo $euro($report['remaining']); ?></strong><span>reste dû</span></div>
        <div class="rg-figure"><strong><?php echo $euro($report['refunded_total']); ?></strong><span>remboursé</span></div>
    </div>

    <p class="rg-help rg-bilan-counts">
        <?php echo intval($counts['total']); ?> engagement(s) :
        <?php echo intval($counts['paid']); ?> payé(s),
        <?php echo intval($counts['free']); ?> gratuit(s),
        <?php echo intval($counts['refunded']); ?> remboursé(s),
        <?php echo intval($counts['due']); ?> à payer<?php echo $report['absent'] > 0 ? ', dont ' . intval($report['absent']) . ' archer(s) absent(s)' : ''; ?>.
        <?php if ($report['removed'] > 0): ?>
            <br><?php echo intval($report['removed']); ?> engagement(s) supprimé(s) d'I@nseo, gardé(s) pour leur paiement : compté(s) dans l'encaissé et les remboursements.
        <?php endif; ?>
    </p>
</div>

<div class="rg-grid">
    <div class="rg-card">
        <h2>Encaissé par mode de paiement</h2>
        <table class="rg-table">
            <thead><tr><th>Mode</th><th class="right">Engagements</th><th class="right">Montant</th></tr></thead>
            <tbody>
                <?php foreach ($report['by_mode'] as $code => $line): ?>
                    <tr><td><?php echo htmlspecialchars($modeLabel((string)$code)); ?></td><td class="right num"><?php echo intval($line['count']); ?></td><td class="right num"><?php echo $euro($line['amount']); ?></td></tr>
                <?php endforeach; ?>
                <?php if (empty($report['by_mode'])): ?>
                    <tr><td colspan="3" class="rg-muted">Aucun engagement payé.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot><tr><td>Total</td><td class="right num"><?php echo intval($byModeTotal['count']); ?></td><td class="right num"><?php echo $euro($report['collected']); ?></td></tr></tfoot>
        </table>
    </div>

    <div class="rg-card">
        <h2>Remboursements</h2>
        <table class="rg-table">
            <thead><tr><th>Remboursé en</th><th class="right">Engagements</th><th class="right">Montant</th></tr></thead>
            <tbody>
                <?php foreach ($report['refunds'] as $code => $line): ?>
                    <tr><td><?php echo htmlspecialchars($modeLabel((string)$code)); ?></td><td class="right num"><?php echo intval($line['count']); ?></td><td class="right num"><?php echo $euro($line['amount']); ?></td></tr>
                <?php endforeach; ?>
                <?php if (empty($report['refunds'])): ?>
                    <tr><td colspan="3" class="rg-muted">Aucun remboursement.</td></tr>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($report['refunds'])): ?>
                <tfoot><tr><td>Total</td><td class="right num"><?php echo intval($refundsTotal['count']); ?></td><td class="right num"><?php echo $euro($report['refunded_total']); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="rg-card">
    <h2>Mouvements de caisse</h2>
    <p class="rg-help">D'après le journal de caisse : chaque encaissement, annulation et remboursement, par mode de paiement.</p>
    <div class="rg-table-wrap">
        <table class="rg-table">
            <thead><tr><th>Mode</th><th class="right">Encaissements</th><th class="right">Annulations</th><th class="right">Remboursements</th><th class="right">Solde</th></tr></thead>
            <tbody>
                <?php foreach ($report['journal'] as $code => $line): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($modeLabel((string)$code)); ?></td>
                        <td class="right num"><?php echo $euro($line['payment']); ?></td>
                        <td class="right num"><?php echo $euro($line['cancel']); ?></td>
                        <td class="right num"><?php echo $euro($line['refund']); ?></td>
                        <td class="right num"><strong><?php echo $euro($line['net']); ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($report['journal'])): ?>
                    <tr><td colspan="5" class="rg-muted">Aucune opération.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td>Total</td>
                    <td class="right num"><?php echo $euro($journalTotals['payment']); ?></td>
                    <td class="right num"><?php echo $euro($journalTotals['cancel']); ?></td>
                    <td class="right num"><?php echo $euro($journalTotals['refund']); ?></td>
                    <td class="right num"><?php echo $euro($report['journal_net']); ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php if (abs($report['journal_gap']) >= 0.01): ?>
        <p class="rg-help rg-bilan-warn" style="margin-top:8px;">
            Écart de <?php echo $euro($report['journal_gap']); ?> entre l'encaissé (<?php echo $euro($report['collected']); ?>) et le journal (<?php echo $euro($report['journal_net']); ?>) :
            paiements enregistrés avant le journal, ou importés d'un autre poste.
        </p>
    <?php endif; ?>
</div>

<div class="rg-grid">
    <div class="rg-card">
        <h2>Remises de chèques</h2>
        <table class="rg-table">
            <thead><tr><th>Remise</th><th>Date</th><th class="right">Chèques</th><th class="right">Montant</th></tr></thead>
            <tbody>
                <?php foreach ($report['deposits'] as $deposit): ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)(isset($deposit['id']) ? $deposit['id'] : $deposit['number'])); ?></td>
                        <td class="num"><?php echo htmlspecialchars($formatDate(isset($deposit['created_at']) ? $deposit['created_at'] : '')); ?></td>
                        <td class="right num"><?php echo intval(isset($deposit['count']) ? $deposit['count'] : 0); ?></td>
                        <td class="right num"><?php echo $euro($deposit['total']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($report['deposits'])): ?>
                    <tr><td colspan="4" class="rg-muted">Aucune remise de chèques.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot><tr><td colspan="2">Total déposé</td><td class="right num"><?php echo intval($depositCheques); ?></td><td class="right num"><?php echo $euro($report['deposits_total']); ?></td></tr></tfoot>
        </table>
        <p class="rg-help <?php echo $report['cheques_pending']['count'] > 0 ? 'rg-bilan-warn' : ''; ?>" style="margin-top:8px;">
            <?php if ($report['cheques_pending']['count'] > 0): ?>
                Reste à déposer : <?php echo intval($report['cheques_pending']['count']); ?> engagement(s) payé(s) par chèque, <?php echo $euro($report['cheques_pending']['amount']); ?>.
            <?php else: ?>
                Tous les chèques sont déposés.
            <?php endif; ?>
        </p>
    </div>

    <div class="rg-card">
        <h2>Clôtures de caisse</h2>
        <table class="rg-table">
            <thead><tr><th>Clôture</th><th>Jusqu'au</th><th class="right">Espèces attendues</th><th class="right">Comptées</th><th class="right">Écart</th></tr></thead>
            <tbody>
                <?php foreach ($report['closures'] as $closure): ?>
                    <?php $diff = isset($closure['cash_difference']) ? $closure['cash_difference'] : null; ?>
                    <tr>
                        <td><?php echo htmlspecialchars((string)$closure['id']); ?></td>
                        <td class="num"><?php echo htmlspecialchars($formatDate(isset($closure['to']) ? $closure['to'] : '')); ?></td>
                        <td class="right num"><?php echo $euro(isset($closure['cash_expected']) ? $closure['cash_expected'] : 0); ?></td>
                        <td class="right num"><?php echo isset($closure['cash_counted']) && $closure['cash_counted'] !== null ? $euro($closure['cash_counted']) : '—'; ?></td>
                        <td class="right num <?php echo $diff !== null && abs((float)$diff) >= 0.01 ? 'rg-unpaid' : ''; ?>"><?php echo $diff === null ? '—' : ((float)$diff > 0 ? '+' : '') . $euro($diff); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($report['closures'])): ?>
                    <tr><td colspan="5" class="rg-muted">Aucune clôture de caisse.</td></tr>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($report['closures'])): ?>
                <tfoot><tr><td colspan="4">Écart total des espèces</td><td class="right num"><?php echo ($report['closures_gap'] > 0 ? '+' : '') . $euro($report['closures_gap']); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="rg-grid">
    <div class="rg-card">
        <h2>Factures émises</h2>
        <table class="rg-table">
            <thead><tr><th>Numéro</th><th>Date</th><th>Archers</th><th class="right">Montant</th></tr></thead>
            <tbody>
                <?php foreach ($report['invoices'] as $invoice): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($invoice['number']); ?></td>
                        <td class="num"><?php echo htmlspecialchars($formatDate($invoice['issued_at'], false)); ?></td>
                        <td class="wrap"><?php echo htmlspecialchars(implode(', ', $invoice['archers'])); ?></td>
                        <td class="right num"><?php echo $euro($invoice['total']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($report['invoices'])): ?>
                    <tr><td colspan="4" class="rg-muted">Aucune facture.</td></tr>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($report['invoices'])): ?>
                <tfoot><tr><td colspan="3">Total facturé</td><td class="right num"><?php echo $euro($report['invoices_total']); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>

    <div class="rg-card">
        <h2>Reste dû par club</h2>
        <table class="rg-table">
            <thead><tr><th>Club</th><th class="right">Engagements</th><th class="right">Montant</th></tr></thead>
            <tbody>
                <?php foreach ($report['due_by_club'] as $club => $line): ?>
                    <tr><td class="wrap"><?php echo htmlspecialchars((string)$club); ?></td><td class="right num"><?php echo intval($line['count']); ?></td><td class="right num"><?php echo $euro($line['amount']); ?></td></tr>
                <?php endforeach; ?>
                <?php if (empty($report['due_by_club'])): ?>
                    <tr><td colspan="3" class="rg-muted">Tout est réglé.</td></tr>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($report['due_by_club'])): ?>
                <tfoot><tr><td>Total</td><td class="right num"><?php echo intval($dueTotal['count']); ?></td><td class="right num"><?php echo $euro($report['remaining']); ?></td></tr></tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<div class="rg-card rg-bilan-sign">
    <span>Établi par : ..........................................</span>
    <span>Le : ........................</span>
    <span>Signature :</span>
</div>
<?php
registrarc_page_close();
include('Common/Templates/tail.php');
