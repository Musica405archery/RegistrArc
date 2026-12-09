<?php
// ============================================================================
// RegistrArc - lib/registrarc_mail_view.inc.php
// Affichage de l'envoi par e-mail : fenêtre « Envoyer par e-mail » (liste des
// engagements et Tableau de bord) et vue Envois du Tableau de bord (en bref,
// demandes, journal). Styles : assets/css/mail.css ; script : assets/js/mail.js ;
// formulaires traités par mail.php. Données : lib/registrarc_mail.inc.php.
// ============================================================================

// Heure d'un envoi : « 14:05 » aujourd'hui, sinon « 12/12 14:05 »
function registrarc_mail_time_label($datetime) {
    $time = strtotime((string)$datetime);

    if ($time === false) {
        return '';
    }

    return date('Y-m-d', $time) === date('Y-m-d') ? date('H:i', $time) : date('d/m H:i', $time);
}

// Pastille d'état d'une pièce
function registrarc_mail_state_chip($state, $record) {
    $labels = [
        'ready' => 'Prête',
        'noaddr' => 'Adresse manquante',
        'wait' => 'Attend la fin du tir',
        'sent' => 'Envoyée',
        'failed' => 'Échec',
    ];

    if (!isset($labels[$state])) {
        return '<span class="rg-mail-none">—</span>';
    }

    $label = $labels[$state];
    $title = '';

    if ($state === 'sent' || $state === 'failed') {
        $label .= ' ' . registrarc_mail_time_label(isset($record['at']) ? $record['at'] : '');
        $label .= isset($record['by']) && $record['by'] !== '' ? ' · ' . $record['by'] : '';
        $title = isset($record['to']) ? 'À ' . $record['to'] : '';
    }

    if ($state === 'sent' && !empty($record['invoice'])) {
        $title .= ' · facture n° ' . $record['invoice'];
    }

    $html = '<span class="rg-mail-chip is-' . $state . '"' . ($title !== '' ? ' title="' . htmlspecialchars($title) . '"' : '') . '>' . htmlspecialchars($label) . '</span>';

    if ($state === 'failed' && !empty($record['error'])) {
        $html .= '<div class="rg-mail-error">' . htmlspecialchars($record['error']) . '</div>';
    }

    return $html;
}

// Attributs du bouton qui ouvre la fenêtre (lus par openMailDialog, assets/js/mail.js)
function registrarc_mail_button_data(array $e, array $info, $facChecked, $fdmChecked) {
    $attrs = [
        'data-mail-id' => intval($e['engagement_id']),
        'data-mail-archer' => trim($e['nom'] . ' ' . $e['prenom']) . ($e['club'] !== '' ? ' · ' . $e['club'] : '') . ((string)$e['session'] !== '' ? ' · Départ ' . $e['session'] : ''),
        'data-mail-email' => $info['email'],
        'data-mail-session' => (string)$e['session'] !== '' ? '1' : '0',
        'data-mail-done' => !empty($info['fdm_done']) ? '1' : '0',
        'data-mail-invoice' => isset($info['invoice']) ? $info['invoice'] : '',
        'data-mail-fac' => $facChecked ? '1' : '0',
        'data-mail-fdm' => $fdmChecked ? '1' : '0',
        // Sélection de la liste : archers comptés par licence, départs, adresses connues
        'data-mail-licence' => isset($e['licence']) ? $e['licence'] : '',
        'data-mail-name' => trim($e['nom'] . ' ' . $e['prenom']),
        'data-mail-club' => $e['club'],
        'data-mail-dep' => (string)$e['session'] !== '' ? 'Départ ' . $e['session'] : '',
    ];
    $out = '';

    foreach ($attrs as $name => $value) {
        $out .= ' ' . $name . '="' . htmlspecialchars((string)$value) . '"';
    }

    return $out;
}

// Fenêtre « Envoyer par e-mail » ; $back : index ou dashboard (page de retour), $backQuery : filtres de la liste
function registrarc_render_mail_dialog($TourId, $back, $backQuery = '') {
    $account = registrarc_load_mail_account();
    $problem = registrarc_mail_account_problem($account);
    ?>
    <dialog class="rg-mail-dialog" id="mailDialog">
        <form method="POST" action="mail.php">
            <?php echo registrarc_form_fields($TourId); ?>
            <input type="hidden" name="mail_action" value="send">
            <input type="hidden" name="back" value="<?php echo htmlspecialchars($back); ?>">
            <input type="hidden" name="back_query" value="<?php echo htmlspecialchars($backQuery); ?>">
            <input type="hidden" name="engagement_id" id="mailId" value="">
            <h3>Envoyer par e-mail <?php echo registrarc_mail_preview_badge(); ?></h3>
            <p class="rg-mail-sub" id="mailArcher"></p>

            <label class="rg-mail-field">
                À
                <input type="email" name="mail_to" id="mailTo" maxlength="254" autocomplete="off" placeholder="adresse de l'archer ou de son club">
            </label>
            <label class="rg-mail-check">
                <input type="checkbox" name="mail_keep" value="1" checked>
                <span>Garder cette adresse pour l'archer, dans Registr'Arc (I@nseo n'est pas modifié)</span>
            </label>

            <div class="rg-mail-label">Pièces jointes</div>
            <label class="rg-mail-att" id="mailFacBox">
                <input type="checkbox" name="mail_parts[]" value="fac" id="mailFac">
                <span><strong>Facture</strong> (PDF)<small id="mailFacInfo"></small></span>
            </label>
            <label class="rg-mail-att" id="mailFdmBox">
                <input type="checkbox" name="mail_parts[]" value="fdm" id="mailFdm">
                <span><strong>Feuille de marque</strong> (PDF)<small id="mailFdmInfo"></small></span>
            </label>

            <?php if ($problem !== ''): ?>
                <p class="rg-mail-warn"><?php echo htmlspecialchars($problem); ?> La demande est gardée dans le Tableau de bord, vue Envois.</p>
            <?php endif; ?>

            <div class="rg-mail-actions">
                <button type="button" class="rg-mail-btn" onclick="this.closest('dialog').close();">Annuler</button>
                <button type="submit" class="rg-mail-btn is-success" id="mailGo" data-ready="<?php echo $problem === '' ? '1' : '0'; ?>">Envoyer</button>
            </div>
        </form>
    </dialog>
    <?php
}

// Sélection de la liste (bouton « Envoyer par e-mail… » des actions groupées) : un seul
// e-mail, à une seule adresse, pour tous les engagements cochés ; rempli par
// assets/js/mail.js (openMailBulk()), envoyé à mail.php (send_selection).
function registrarc_render_mail_bulk_dialog($TourId, $backQuery = '') {
    $account = registrarc_load_mail_account();
    $problem = registrarc_mail_account_problem($account);
    ?>
    <dialog class="rg-mail-dialog rg-mail-bulk" id="mailBulkDialog" data-ready="<?php echo $problem === '' ? '1' : '0'; ?>" data-bcc="<?php echo $account['bcc'] ? '1' : '0'; ?>">
        <form method="POST" action="mail.php" id="mailBulkForm">
            <?php echo registrarc_form_fields($TourId); ?>
            <input type="hidden" name="mail_action" value="send_selection">
            <input type="hidden" name="back" value="index">
            <input type="hidden" name="back_query" value="<?php echo htmlspecialchars($backQuery); ?>">
            <input type="hidden" name="mail_ids" id="mailBulkIds" value="">
            <h3>Envoyer par e-mail <?php echo registrarc_mail_preview_badge(); ?></h3>
            <p class="rg-mail-sub" id="mailBulkSub"></p>
            <ul class="rg-mail-bulk-list" id="mailBulkList"></ul>

            <label class="rg-mail-field">
                À
                <input type="email" name="mail_to" id="mailBulkTo" maxlength="254" autocomplete="off" list="mailBulkKnown" placeholder="une seule adresse : club, parent, archer…">
            </label>
            <datalist id="mailBulkKnown"></datalist>
            <label class="rg-mail-check" id="mailBulkKeepBox">
                <input type="checkbox" name="mail_keep" value="1" id="mailBulkKeep" checked>
                <span id="mailBulkKeepText"></span>
            </label>

            <div class="rg-mail-label">Pièces jointes</div>
            <label class="rg-mail-att" id="mailBulkFacBox">
                <input type="checkbox" name="mail_parts[]" value="fac" id="mailBulkFac" checked>
                <span><strong>Facture</strong> (PDF)<small id="mailBulkFacInfo"></small></span>
            </label>
            <label class="rg-mail-att" id="mailBulkFdmBox">
                <input type="checkbox" name="mail_parts[]" value="fdm" id="mailBulkFdm">
                <span><strong id="mailBulkFdmTitle">Feuilles de marque</strong> (PDF)<small id="mailBulkFdmInfo"></small></span>
            </label>

            <?php if ($problem !== ''): ?>
                <p class="rg-mail-warn"><?php echo htmlspecialchars($problem); ?></p>
            <?php endif; ?>

            <p class="rg-mail-bulk-summary" id="mailBulkSummary"></p>

            <div class="rg-mail-actions">
                <button type="button" class="rg-mail-btn" onclick="this.closest('dialog').close();">Annuler</button>
                <button type="submit" class="rg-mail-btn is-success" id="mailBulkGo">Envoyer</button>
            </div>
        </form>
    </dialog>
    <?php
}

// ---------------------------------------------------------------------------
// Vue Envois du Tableau de bord
// ---------------------------------------------------------------------------
function registrarc_render_mail_summary(array $overview, array $account, $problem) {
    $counts = $overview['counts'];
    $providers = registrarc_mail_providers();
    $tiles = [
        ['À envoyer', $counts['ready'], 'prêtes, avec une adresse', false],
        ['Adresse manquante', $counts['noaddr'], 'à compléter ci-dessous', $counts['noaddr'] > 0],
        ['Attendent le tir', $counts['wait'], 'feuilles de marque pas finies', false],
        ['Envoyées', $counts['sent'], 'factures et feuilles', false],
        ['Échecs', $counts['failed'], 'à renvoyer', $counts['failed'] > 0],
    ];
    ?>
    <div class="rg-card rg-mail-status">
        <?php if ($problem === ''): ?>
            <span class="rg-mail-chip is-sent">Envoi réglé</span>
            <span><?php echo htmlspecialchars($account['from'] . ' · ' . $providers[$account['provider']]['label']); ?></span>
            <a class="rg-btn" href="config_tarifs.php#mail">Modifier</a>
        <?php else: ?>
            <span class="rg-mail-chip is-noaddr">Envoi non réglé</span>
            <span><?php echo htmlspecialchars($problem); ?> Les demandes sont gardées, rien ne part.</span>
            <a class="rg-btn rg-btn-primary" href="config_tarifs.php#mail">Régler dans les Paramètres</a>
        <?php endif; ?>
    </div>

    <div class="rg-viz-tiles">
        <?php foreach ($tiles as $t): ?>
            <div class="rg-viz-tile<?php echo $t[3] ? ' is-warn' : ''; ?>">
                <div class="rg-viz-tile-label"><?php echo htmlspecialchars($t[0]); ?></div>
                <div class="rg-viz-tile-value num"><?php if ($t[3]): ?><span class="rg-viz-warn-icon" aria-label="À vérifier" title="À vérifier">⚠</span><?php endif; ?><?php echo intval($t[1]); ?></div>
                <div class="rg-viz-tile-sub"><?php echo htmlspecialchars($t[2]); ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
}

function registrarc_render_mail_requests($TourId, array $overview, $problem, $canWrite) {
    $filters = ['all' => 'Toutes', 'todo' => 'À faire', 'wait' => 'Attendent le tir', 'sent' => 'Envoyées', 'failed' => 'Échecs'];
    $invoiceByEngagement = registrarc_mail_invoice_numbers($TourId);
    ?>
    <div class="rg-card">
        <div class="rg-mail-filters" role="group" aria-label="Filtrer les demandes">
            <?php foreach ($filters as $key => $label): ?>
                <button type="button" class="rg-mail-filter<?php echo $key === 'all' ? ' is-on' : ''; ?>" data-mail-filter="<?php echo $key; ?>"><?php echo htmlspecialchars($label); ?></button>
            <?php endforeach; ?>
        </div>

        <?php if (empty($overview['rows'])): ?>
            <p class="rg-help">Aucune demande pour l'instant. Une demande arrive ici quand un reçu est demandé au Kiosk, ou depuis la liste des engagements (Actions, « Envoyer par e-mail… »).</p>
        <?php else: ?>
            <div class="rg-table-wrap">
                <table class="rg-table rg-mail-table">
                    <thead><tr><th>Archer</th><th>Départ</th><th>Facture</th><th>Feuille de marque</th><th>Adresse</th><th></th></tr></thead>
                    <tbody id="rgMailRows">
                        <?php foreach ($overview['rows'] as $row): ?>
                            <?php
                            $states = $row['states'];
                            $todo = array_intersect($states, ['ready', 'noaddr', 'failed']) ? ' todo' : '';
                            $anySent = in_array('sent', $states, true);
                            $e = ['engagement_id' => $row['id'], 'nom' => $row['nom'], 'prenom' => $row['prenom'], 'club' => $row['club'], 'session' => $row['session']];
                            $info = ['email' => $row['email'], 'fdm_done' => $row['fdm_done'], 'invoice' => isset($invoiceByEngagement[$row['id']]) ? $invoiceByEngagement[$row['id']] : ''];
                            ?>
                            <tr data-mail-states="<?php echo htmlspecialchars(implode(' ', $states) . $todo); ?>" data-session="<?php echo htmlspecialchars($row['session']); ?>">
                                <td>
                                    <strong><?php echo htmlspecialchars($row['nom']); ?></strong> <?php echo htmlspecialchars($row['prenom']); ?>
                                    <div class="rg-mail-muted"><?php echo htmlspecialchars($row['club']); ?><?php echo $row['kiosk'] ? ' · reçu demandé au Kiosk' : ''; ?></div>
                                </td>
                                <td>
                                    <?php echo $row['session'] !== '' ? 'Départ ' . htmlspecialchars($row['session']) : '—'; ?>
                                    <div class="rg-mail-muted"><?php echo $row['fdm_done'] ? 'toutes les flèches saisies' : 'tir pas fini'; ?></div>
                                </td>
                                <td><?php echo registrarc_mail_state_chip($states['fac'], $row['records']['fac']); ?></td>
                                <td><?php echo registrarc_mail_state_chip($states['fdm'], $row['records']['fdm']); ?></td>
                                <td>
                                    <?php if ($row['email'] === '' && $canWrite): ?>
                                        <form method="POST" action="mail.php" class="rg-mail-address">
                                            <?php echo registrarc_form_fields($TourId); ?>
                                            <input type="hidden" name="mail_action" value="address">
                                            <input type="hidden" name="engagement_id" value="<?php echo intval($row['id']); ?>">
                                            <input type="email" name="mail_to" maxlength="254" required placeholder="adresse e-mail" aria-label="Adresse e-mail de <?php echo htmlspecialchars($row['nom'] . ' ' . $row['prenom']); ?>">
                                            <button type="submit" class="rg-btn">OK</button>
                                        </form>
                                    <?php else: ?>
                                        <?php echo $row['email'] !== '' ? htmlspecialchars($row['email']) : '—'; ?>
                                        <?php if ($row['email_source'] === 'ianseo'): ?><div class="rg-mail-muted">saisie dans I@nseo</div><?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="rg-mail-row-actions">
                                    <?php if ($canWrite && !empty($row['sendable'])): ?>
                                        <form method="POST" action="mail.php">
                                            <?php echo registrarc_form_fields($TourId); ?>
                                            <input type="hidden" name="mail_action" value="send_ready">
                                            <input type="hidden" name="engagement_id" value="<?php echo intval($row['id']); ?>">
                                            <button type="submit" class="rg-btn rg-btn-success" <?php echo $problem !== '' ? 'disabled title="' . htmlspecialchars($problem) . '"' : ''; ?>>Envoyer</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canWrite && $anySent): ?>
                                        <button type="button" class="rg-btn" onclick="openMailDialog(this);"<?php echo registrarc_mail_button_data($e, $info, $states['fac'] === 'sent', $states['fdm'] === 'sent'); ?>>Renvoyer…</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="rg-help rg-mail-empty" id="rgMailEmpty" hidden>Aucune demande pour ce filtre.</p>
        <?php endif; ?>

        <div class="rg-mail-foot">
            <span class="rg-mail-muted">Un reçu demandé au Kiosk arrive ici comme demande de facture. Une feuille de marque est prête quand toutes les flèches de l'archer sont saisies.</span>
            <?php if ($canWrite): ?>
                <form method="POST" action="mail.php" onsubmit="return confirm('Envoyer toutes les demandes prêtes ?');">
                    <?php echo registrarc_form_fields($TourId); ?>
                    <input type="hidden" name="mail_action" value="send_all">
                    <button type="submit" class="rg-btn rg-btn-success" <?php echo $problem !== '' || !$overview['ready_rows'] ? 'disabled' : ''; ?>>Envoyer les demandes prêtes (<?php echo intval($overview['ready_rows']); ?>)</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
}

function registrarc_render_mail_log(array $overview) {
    $partLabels = ['fac' => 'Facture', 'fdm' => 'Feuille de marque'];
    ?>
    <div class="rg-card">
        <?php if (empty($overview['log'])): ?>
            <p class="rg-help">Aucun envoi pour l'instant.</p>
        <?php else: ?>
            <div class="rg-table-wrap">
                <table class="rg-table">
                    <thead><tr><th>Heure</th><th>Archer</th><th>Envoyé</th><th>À</th><th>Opérateur</th><th>Résultat</th></tr></thead>
                    <tbody>
                        <?php foreach ($overview['log'] as $entry): ?>
                            <?php
                            $what = [];

                            foreach ((array)$entry['parts'] as $part) {
                                $what[] = $part === 'fac' && !empty($entry['invoice']) ? 'Facture n° ' . $entry['invoice'] : (isset($partLabels[$part]) ? $partLabels[$part] : $part);
                            }
                            ?>
                            <tr>
                                <td class="num"><?php echo htmlspecialchars(registrarc_mail_time_label($entry['at'])); ?></td>
                                <td><?php echo htmlspecialchars($entry['archer']); ?></td>
                                <td><?php echo htmlspecialchars(implode(' + ', $what)); ?></td>
                                <td><?php echo htmlspecialchars($entry['to']); ?></td>
                                <td><?php echo htmlspecialchars($entry['by']); ?></td>
                                <td>
                                    <?php if (!empty($entry['ok'])): ?>
                                        <span class="rg-mail-chip is-sent">envoyé</span>
                                    <?php else: ?>
                                        <span class="rg-mail-chip is-failed">échec</span>
                                        <div class="rg-mail-error"><?php echo htmlspecialchars($entry['error']); ?></div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <?php
}
