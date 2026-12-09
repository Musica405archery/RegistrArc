<?php
// ============================================================================
// RegistrArc - lib/registrarc_caisse.inc.php
// Opérations de caisse et leur suivi
//
// - Encaisser, annuler, rembourser : toujours par registrarc_apply_payment_changes,
//   qui met à jour les paiements et ajoute une ligne au journal (montant, mode,
//   heure, opérateur, poste). Le journal ne fait que grandir.
// - Remises de chèques déposées à la banque
// - Clôtures de caisse (totaux par mode depuis la clôture précédente)
// - Concours clôturé : plus aucune modification possible jusqu'à réouverture
//
// Fichiers JSON propres au tournoi :
// journal_<id>.json, deposits_<id>.json, closures_<id>.json, state_<id>.json
// ============================================================================

// ---------------------------------------------------------------------------
// Opérateur et poste
// ---------------------------------------------------------------------------
// Prénom saisi sur le poste (mémorisé par le navigateur et envoyé avec chaque
// formulaire), sinon le compte I@nseo s'il y en a un
function registrarc_operator_name() {
    $name = isset($_POST['operator']) ? trim((string)$_POST['operator']) : '';

    if ($name === '' && !empty($_SESSION['AUTH_User'])) {
        $name = trim((string)$_SESSION['AUTH_User']);
    }

    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name);

    return mb_substr((string)$name, 0, 40);
}

function registrarc_operator_device() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string)$_SERVER['HTTP_USER_AGENT'] : '';
    $ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : '';

    if (preg_match('/iPad|Tablet/i', $ua)) {
        $kind = 'Tablette';
    } elseif (preg_match('/Mobile|Android|iPhone/i', $ua)) {
        $kind = 'Téléphone';
    } else {
        $kind = 'Ordinateur';
    }

    return trim($kind . ($ip !== '' ? ' ' . $ip : ''));
}

// ---------------------------------------------------------------------------
// Journal
// ---------------------------------------------------------------------------
function registrarc_journal_file_path($TourId) {
    return registrarc_data_dir() . '/journal_' . intval($TourId) . '.json';
}

function registrarc_load_journal($TourId) {
    return array_values(registrarc_load_json_file(registrarc_journal_file_path($TourId)));
}

function registrarc_journal_append($TourId, array $entries) {
    if (empty($entries)) {
        return true;
    }

    $base = [
        'at' => date('Y-m-d H:i:s'),
        'operator' => registrarc_operator_name(),
        'device' => registrarc_operator_device(),
    ];

    return registrarc_update_json_file(registrarc_journal_file_path($TourId), function (array &$journal) use ($entries, $base) {
        $journal = array_values($journal);

        foreach ($entries as $entry) {
            $journal[] = $base + $entry;
        }
    });
}

function registrarc_journal_type_label($type) {
    $labels = [
        'payment' => 'Encaissement',
        'cancel' => 'Annulation',
        'refund' => 'Remboursement',
        'refund_cancel' => 'Remboursement annulé',
        'deposit' => 'Remise de chèques',
        'deposit_cancel' => 'Remise annulée',
        'closure' => 'Clôture de caisse',
        'closed' => 'Concours clôturé',
        'reopened' => 'Concours rouvert',
        'restore' => 'Restauration',
    ];

    return isset($labels[$type]) ? $labels[$type] : $type;
}

// Opérations qui font bouger la caisse
function registrarc_journal_is_cash($type) {
    return in_array($type, ['payment', 'cancel', 'refund', 'refund_cancel'], true);
}

// ---------------------------------------------------------------------------
// Opérations de paiement
// ---------------------------------------------------------------------------
// $changes : liste de ['id' => EnId, 'action' => 'pay'|'cancel'|'refund',
//                      'method' => code, 'receipt' => bool, 'reason' => motif du remboursement]
// 'cancel' supprime le paiement ; sur un engagement remboursé, il annule aussi le
// remboursement (deux opérations de caisse, chacune dans son mode).
// 'refund' exige un motif.
// $source : 'liste', 'kiosque', 'import', 'helloasso'
// Retourne ['ok' => bool, 'done' => [ids], 'skipped' => [id => raison]]
function registrarc_apply_payment_changes($TourId, array $changes, $source) {
    $engagements = registrarc_load_engagements($TourId, true);
    $journal = [];
    $done = [];
    $skipped = [];
    $now = date('Y-m-d H:i:s');
    $operator = registrarc_operator_name();

    $ok = registrarc_update_payments($TourId, function (array &$payments) use ($changes, $engagements, $source, $now, $operator, &$journal, &$done, &$skipped) {
        foreach ($changes as $change) {
            $id = intval($change['id']);

            if (!isset($engagements[$id])) {
                $skipped[$id] = "engagement introuvable dans ce concours";
                continue;
            }

            $e = $engagements[$id];
            $prev = isset($payments[(string)$id]) && is_array($payments[(string)$id]) ? $payments[(string)$id] : [];
            $prevStatus = isset($prev['status']) ? strtoupper((string)$prev['status']) : 'NON_PAYE';
            $prevMethod = isset($prev['method']) ? registrarc_normalize_payment_code($prev['method']) : '';
            $prevAmount = isset($prev['amount']) ? (float)$prev['amount'] : (registrarc_is_free_method($prevMethod) ? 0.0 : (float)$e['amount_due']);
            $archer = trim($e['nom'] . ' ' . $e['prenom']);
            $line = ['engagement_id' => $id, 'archer' => $archer, 'source' => $source];

            // Un chèque déjà déposé à la banque ne peut plus être modifié, seulement remboursé
            if ($prevStatus === 'PAYE' && !empty($prev['deposit_id']) && $change['action'] !== 'refund') {
                $skipped[$id] = "chèque déjà déposé (remise " . $prev['deposit_id'] . ")";
                continue;
            }

            if ($change['action'] === 'pay') {
                $method = registrarc_normalize_payment_code($change['method']);
                $amount = registrarc_is_free_method($method) ? 0.0 : (float)$e['amount_due'];
                // Un paiement n'efface jamais une demande de reçu en attente : seule
                // registrarc_set_receipt_requests() la retire, ou l'émission de la facture
                $receipt = !empty($change['receipt']) || ($prevStatus === 'PAYE' && !empty($prev['receipt_required']));

                if ($prevStatus === 'PAYE') {
                    if ($prevMethod === $method) {
                        // Déjà payé de la même façon : seul le reçu peut changer
                        $payments[(string)$id]['receipt_required'] = $receipt;
                        $payments[(string)$id]['updated_at'] = $now;
                        $done[] = $id;
                        continue;
                    }

                    $journal[] = $line + ['type' => 'cancel', 'amount' => -$prevAmount, 'method' => $prevMethod, 'label' => 'Changement de mode de paiement'];
                }

                $payments[(string)$id] = [
                    'status' => 'PAYE',
                    'method' => $method,
                    'receipt_required' => $receipt,
                    'amount' => $amount,
                    'paid_at' => $now,
                    'updated_at' => $now,
                    'operator' => $operator,
                ];
                $journal[] = $line + ['type' => 'payment', 'amount' => $amount, 'method' => $method];
                $done[] = $id;
            } elseif ($change['action'] === 'cancel') {
                if ($prevStatus !== 'PAYE' && $prevStatus !== 'REMBOURSE') {
                    $skipped[$id] = "pas de paiement à supprimer";
                    continue;
                }

                // Un paiement gratuit (mode Gratuit ou 0 €) ne se supprime pas au comptoir, à
                // l'unité comme en masse ; sauf un engagement supprimé d'I@nseo, un import,
                // qui reprend l'état de l'autre poste, et un Gratuit saisi par erreur
                // ou à 0 € (registrarc_change_free_payment(), 'free_fix')
                $freeFix = !empty($change['free_fix']);

                if ($prevStatus === 'PAYE' && $source !== 'import' && empty($e['removed']) && !$freeFix
                    && !registrarc_payment_refundable($prevAmount, $prevMethod)) {
                    $skipped[$id] = "paiement gratuit : il ne se supprime pas";
                    continue;
                }

                if ($prevStatus === 'REMBOURSE') {
                    // Chèque déposé puis remboursé : la remise à la banque reste telle quelle
                    if (!empty($prev['deposit_id'])) {
                        $skipped[$id] = "chèque déjà déposé (remise " . $prev['deposit_id'] . ")";
                        continue;
                    }

                    // Le remboursement est annulé : son montant revient dans son mode
                    $refundAmount = isset($prev['refund_amount']) ? (float)$prev['refund_amount'] : $prevAmount;
                    $refundMethod = isset($prev['refund_method']) ? registrarc_normalize_payment_code($prev['refund_method']) : '';
                    $journal[] = $line + ['type' => 'refund_cancel', 'amount' => $refundAmount, 'method' => $refundMethod];
                }

                $payments[(string)$id] = ['status' => 'NON_PAYE', 'method' => '', 'receipt_required' => false, 'updated_at' => $now];
                $journal[] = $line + ['type' => 'cancel', 'amount' => -$prevAmount, 'method' => $prevMethod]
                    + (!empty($change['label']) ? ['label' => (string)$change['label']] : []);
                $done[] = $id;
            } elseif ($change['action'] === 'refund') {
                if ($prevStatus !== 'PAYE') {
                    $skipped[$id] = "pas de paiement à rembourser";
                    continue;
                }

                if (!registrarc_payment_refundable($prevAmount, $prevMethod)) {
                    $skipped[$id] = "rien à rembourser (gratuit ou 0 €)";
                    continue;
                }

                $reason = isset($change['reason']) ? mb_substr(trim((string)$change['reason']), 0, 200) : '';

                if ($reason === '') {
                    $skipped[$id] = "motif du remboursement manquant";
                    continue;
                }

                $refundMethod = registrarc_normalize_payment_code($change['method']);

                // On rend de l'argent : jamais « en Gratuit », d'où que vienne la demande
                // (un import remplace un tel mode par celui du paiement, voir
                // registrarc_import_registrations_plan())
                if (registrarc_is_free_method($refundMethod)) {
                    $skipped[$id] = "un remboursement ne peut pas se faire en mode Gratuit";
                    continue;
                }

                $payments[(string)$id] = $prev;
                $payments[(string)$id]['status'] = 'REMBOURSE';
                $payments[(string)$id]['refund_method'] = $refundMethod;
                $payments[(string)$id]['refund_amount'] = $prevAmount;
                $payments[(string)$id]['refund_reason'] = $reason;
                $payments[(string)$id]['refunded_at'] = $now;
                $payments[(string)$id]['updated_at'] = $now;
                $journal[] = $line + ['type' => 'refund', 'amount' => -$prevAmount, 'method' => $refundMethod, 'label' => $reason];
                $done[] = $id;
            }
        }
    });

    if ($ok) {
        registrarc_journal_append($TourId, $journal);
    }

    registrarc_load_engagements($TourId, true);

    return ['ok' => $ok, 'done' => $done, 'skipped' => $skipped];
}

// Demande de reçu après coup, sur des engagements déjà payés (Kiosk) : $required vrai la
// pose, faux la retire. Ne touche pas à la caisse (rien au journal) ; possible aussi pour
// un chèque déjà remis en banque. Un engagement non payé est laissé de côté.
// Retourne ['ok' => bool, 'done' => [ids], 'skipped' => [id => raison]]
function registrarc_set_receipt_requests($TourId, array $ids, $required) {
    $done = [];
    $skipped = [];
    $now = date('Y-m-d H:i:s');
    $operator = registrarc_operator_name();

    $ok = registrarc_update_payments($TourId, function (array &$payments) use ($ids, $required, $now, $operator, &$done, &$skipped) {
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $key = (string)$id;
            $status = isset($payments[$key]['status']) ? strtoupper((string)$payments[$key]['status']) : 'NON_PAYE';

            if ($status !== 'PAYE') {
                $skipped[$id] = "pas de paiement : reçu impossible";
                continue;
            }

            $payments[$key]['receipt_required'] = (bool)$required;

            if ($required) {
                $payments[$key]['receipt_requested_at'] = $now;
                $payments[$key]['receipt_requested_by'] = $operator;
            } else {
                unset($payments[$key]['receipt_requested_at'], $payments[$key]['receipt_requested_by']);
            }

            $payments[$key]['updated_at'] = $now;
            $done[] = $id;
        }

        return !empty($done);
    });

    registrarc_load_engagements($TourId, true);

    return ['ok' => $ok, 'done' => $done, 'skipped' => $skipped];
}

// Reçu fait : la facture $number émise pour ces engagements efface leur demande de reçu
// (« Reçu demandé » disparaît de la liste et du Kiosk) et garde le numéro de la facture.
// Retourne vrai si rien n'était en attente ou si l'écriture a réussi.
function registrarc_mark_receipts_issued($TourId, array $ids, $number) {
    $now = date('Y-m-d H:i:s');

    $ok = registrarc_update_payments($TourId, function (array &$payments) use ($ids, $number, $now) {
        $changed = false;

        foreach (array_unique(array_map('intval', $ids)) as $id) {
            $key = (string)$id;

            if (empty($payments[$key]['receipt_required'])) {
                continue;
            }

            $payments[$key]['receipt_required'] = false;
            $payments[$key]['receipt_invoice'] = (string)$number;
            $payments[$key]['receipt_issued_at'] = $now;
            $changed = true;
        }

        return $changed;
    });

    registrarc_load_engagements($TourId, true);

    return $ok;
}

function registrarc_record_payments($TourId, array $ids, $method, $receipt, $source) {
    $changes = [];

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $changes[] = ['id' => $id, 'action' => 'pay', 'method' => $method, 'receipt' => $receipt];
    }

    $result = registrarc_apply_payment_changes($TourId, $changes, $source);

    // Paiement au comptoir (liste ou Kiosk) : l'archer est là, il est pointé
    // au greffe si l'option est cochée. Pas pour un paiement en ligne ou importé.
    if ($result['ok'] && !empty($result['done']) && in_array($source, ['liste', 'kiosque'], true)
        && registrarc_load_greffe_options($TourId)['checkin_on_payment']) {
        registrarc_mark_checked_in($TourId, $result['done']);
    }

    return $result;
}

function registrarc_cancel_payments($TourId, array $ids, $source) {
    $changes = [];

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $changes[] = ['id' => $id, 'action' => 'cancel'];
    }

    $result = registrarc_apply_payment_changes($TourId, $changes, $source);

    // Supprimer le paiement au comptoir (liste ou Kiosk) défait tout :
    // l'engagement redevient à payer et l'archer n'est plus pointé au greffe
    if ($result['ok'] && !empty($result['done']) && in_array($source, ['liste', 'kiosque'], true)) {
        registrarc_clear_checked_in($TourId, $result['done']);
    }

    return $result;
}

// Un paiement se rembourse seulement s'il a rapporté quelque chose :
// montant supérieur à 0 et mode autre que Gratuit
function registrarc_payment_refundable($amount, $method) {
    return round((float)$amount, 2) > 0 && !registrarc_is_free_method($method);
}

// Montant réellement encaissé pour un engagement payé (celui de la caisse), qui peut
// différer du tarif du moment si le tarif a changé depuis ; même règle que
// registrarc_apply_payment_changes() pour un paiement sans montant enregistré
function registrarc_paid_amount(array $e) {
    $payment = isset($e['payment']) && is_array($e['payment']) ? $e['payment'] : [];

    if (isset($payment['amount'])) {
        return (float)$payment['amount'];
    }

    return registrarc_is_free_method(isset($e['payment_method']) ? $e['payment_method'] : '') ? 0.0 : (float)$e['amount_due'];
}

// $reason : motif du remboursement, obligatoire (sans motif, rien n'est remboursé)
// Un engagement gratuit ou payé 0 € n'est pas remboursé (voir registrarc_payment_refundable())
function registrarc_refund_payments($TourId, array $ids, $refundMethod, $source, $reason = '') {
    $changes = [];

    foreach (array_unique(array_map('intval', $ids)) as $id) {
        $changes[] = ['id' => $id, 'action' => 'refund', 'method' => $refundMethod, 'reason' => $reason];
    }

    return registrarc_apply_payment_changes($TourId, $changes, $source);
}

// Paiement gratuit saisi par erreur (liste, Actions, « Changer le mode de paiement… ») :
// seulement pour un engagement payé en mode Gratuit ou à 0 € (tarif du club
// organisateur, par exemple), celui qu'« Annuler le paiement » refuse.
// $method : nouveau mode (pas Gratuit) : l'archer a payé, son tarif du moment est
// encaissé (la caisse note l'ancien paiement annulé puis le nouveau ; pointage et
// demande de reçu gardés). Le même mode qu'un paiement à 0 € réencaisse le tarif,
// s'il y a quelque chose à payer. '' : il n'a pas encore payé, l'engagement redevient
// non payé, comme « Annuler le paiement » (pointage au greffe retiré) : c'est le
// seul cas où un paiement gratuit s'annule.
// Retourne ['ok', 'done' => [ids], 'skipped' => [id => raison]]
function registrarc_change_free_payment($TourId, $id, $method, $source) {
    $id = intval($id);
    $method = registrarc_normalize_payment_code($method);
    $engagements = registrarc_load_engagements($TourId, true);

    if (!isset($engagements[$id])) {
        return ['ok' => true, 'done' => [], 'skipped' => [$id => "engagement introuvable dans ce concours"]];
    }

    $e = $engagements[$id];
    $prevMethod = registrarc_normalize_payment_code($e['payment_method']);

    if ($e['state'] !== 'paid' || registrarc_payment_refundable(registrarc_paid_amount($e), $prevMethod)) {
        return ['ok' => true, 'done' => [], 'skipped' => [$id => "pas un paiement gratuit (mode Gratuit ou 0 €)"]];
    }

    $label = registrarc_is_free_method($prevMethod) ? 'Gratuit saisi par erreur' : 'Paiement à 0 € saisi par erreur';

    if ($method === '') {
        $result = registrarc_apply_payment_changes($TourId, [['id' => $id, 'action' => 'cancel', 'free_fix' => true, 'label' => $label]], $source);

        if ($result['ok'] && !empty($result['done']) && in_array($source, ['liste', 'kiosque'], true)) {
            registrarc_clear_checked_in($TourId, $result['done']);
        }

        return $result;
    }

    if (registrarc_is_free_method($method)) {
        return ['ok' => true, 'done' => [], 'skipped' => [$id => "choisir un autre mode que Gratuit"]];
    }

    if ($method !== $prevMethod) {
        return registrarc_record_payments($TourId, [$id], $method, false, $source);
    }

    // Même mode qu'un paiement à 0 € : un paiement dans le même mode ne change que le
    // reçu, d'où l'annulation puis le nouveau paiement, au tarif du moment
    if (registrarc_nothing_due($e['amount_due'])) {
        return ['ok' => true, 'done' => [], 'skipped' => [$id => "même mode et rien à payer : rien à changer"]];
    }

    $result = registrarc_apply_payment_changes($TourId, [
        ['id' => $id, 'action' => 'cancel', 'free_fix' => true, 'label' => $label],
        ['id' => $id, 'action' => 'pay', 'method' => $method, 'receipt' => !empty($e['receipt_required'])],
    ], $source);
    $result['done'] = array_values(array_unique($result['done']));

    return $result;
}

// Archers signalés absents (Kiosk) et, si on le demande, départs déjà payés
// remboursés, motif « Archer absent ». $refundMethod : mode du remboursement, ou ''
// pour rembourser chacun dans le mode de son paiement. Un départ payé 0 € (Gratuit)
// n'a rien à rembourser.
// Retourne ['ok', 'refunded' => [ids], 'amount' => total remboursé, 'skipped' => [id => motif]]
function registrarc_report_absent($TourId, array $ids, $refund, $refundMethod, $source) {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $out = ['ok' => registrarc_set_absent($TourId, $ids, true), 'refunded' => [], 'amount' => 0.0, 'skipped' => []];

    if (!$out['ok'] || !$refund) {
        return $out;
    }

    $engagements = registrarc_load_engagements($TourId, true);
    $groups = [];

    foreach ($ids as $id) {
        if (!isset($engagements[$id]) || $engagements[$id]['state'] !== 'paid' || !registrarc_payment_refundable($engagements[$id]['amount'], $engagements[$id]['payment_method'])) {
            continue;
        }

        $method = $refundMethod !== '' ? $refundMethod : $engagements[$id]['payment_method'];
        $groups[$method][] = $id;
    }

    foreach ($groups as $method => $groupIds) {
        $result = registrarc_refund_payments($TourId, $groupIds, $method, $source, 'Archer absent');
        $out['ok'] = $out['ok'] && $result['ok'];
        $out['skipped'] += $result['skipped'];

        foreach ($result['done'] as $id) {
            $out['refunded'][] = $id;
            $out['amount'] = round($out['amount'] + (float)$engagements[$id]['amount'], 2);
        }
    }

    return $out;
}

// ---------------------------------------------------------------------------
// Import des paiements d'un autre poste (fichier exporté depuis la liste)
// ---------------------------------------------------------------------------
// Clé stable d'une inscription, commune aux postes : licence, catégorie, départ, cible
function registrarc_registration_key($licence, $categorie, $session, $target, $letter) {
    return strtoupper(trim((string)$licence))
        . '|'
        . strtoupper(trim((string)$categorie))
        . '|'
        . trim((string)$session)
        . '|'
        . trim((string)$target)
        . '|'
        . strtoupper(trim((string)$letter));
}

// Export filtré (club, catégorie, statut, départ ou recherche) : il ne contient
// qu'une partie des engagements. Sans filtres connus, on le considère filtré.
function registrarc_registrations_export_is_partial(array $data) {
    if (!isset($data['filters']) || !is_array($data['filters'])) {
        return true;
    }

    foreach (['club', 'category', 'payment', 'session'] as $key) {
        if (isset($data['filters'][$key]) && !in_array((string)$data['filters'][$key], ['', 'all'], true)) {
            return true;
        }
    }

    return isset($data['filters']['search']) && trim((string)$data['filters']['search']) !== '';
}

// Changements qui font REMPLACER les paiements de ce poste par ceux du fichier :
// payé, remboursé (mode et motif) ou non payé, comme dans le fichier. Export
// complet : un engagement payé ici mais absent du fichier redevient non payé ;
// export filtré : seuls les engagements du fichier changent.
// $localMap : [clé d'inscription => EnId] ; $engagements : registrarc_load_engagements()
// Retourne ['changes', 'partial', 'matched', 'unmatched', 'paid', 'refunded', 'unpaid', 'reset']
function registrarc_import_registrations_plan(array $data, array $localMap, array $engagements, array $paymentModes) {
    $plan = [
        'changes' => [],
        'partial' => registrarc_registrations_export_is_partial($data),
        'matched' => 0,
        'unmatched' => 0,
        'paid' => 0,
        'refunded' => 0,
        'unpaid' => 0,
        'reset' => 0,
    ];
    $state = function ($id) use ($engagements) {
        return isset($engagements[$id]) ? $engagements[$id]['state'] : 'due';
    };
    $seen = [];

    foreach ((isset($data['registrations']) && is_array($data['registrations']) ? $data['registrations'] : []) as $reg) {
        if (!is_array($reg)) {
            $plan['unmatched']++;
            continue;
        }

        $key = isset($reg['key']) ? trim((string)$reg['key']) : '';

        if ($key === '') {
            $key = registrarc_registration_key(
                isset($reg['licence']) ? $reg['licence'] : '',
                isset($reg['categorie']) ? $reg['categorie'] : '',
                isset($reg['session']) ? $reg['session'] : '',
                isset($reg['target']) ? $reg['target'] : '',
                isset($reg['letter']) ? $reg['letter'] : ''
            );
        }

        if (!isset($localMap[$key])) {
            $plan['unmatched']++;
            continue;
        }

        $id = intval($localMap[$key]);
        $seen[$id] = true;
        $payment = isset($reg['payment']) && is_array($reg['payment']) ? $reg['payment'] : [];
        $status = isset($payment['status']) ? strtoupper(trim((string)$payment['status'])) : 'NON_PAYE';
        $method = !empty($payment['method']) ? registrarc_clean_payment_method($payment['method'], $paymentModes) : 'ESP';
        $receipt = !empty($payment['receipt_required']);
        $local = $state($id);

        if ($status === 'PAYE') {
            $plan['changes'][] = ['id' => $id, 'action' => 'pay', 'method' => $method, 'receipt' => $receipt];
            $plan['paid']++;
        } elseif ($status === 'REMBOURSE') {
            // Remboursé dans le fichier : payé (si besoin) puis remboursé ici aussi
            if ($local !== 'refunded') {
                if ($local !== 'paid') {
                    $plan['changes'][] = ['id' => $id, 'action' => 'pay', 'method' => $method, 'receipt' => $receipt];
                }

                $reason = isset($payment['refund_reason']) ? trim((string)$payment['refund_reason']) : '';
                $refundMethod = !empty($payment['refund_method']) ? registrarc_clean_payment_method($payment['refund_method'], $paymentModes) : $method;

                // Remboursé « en Gratuit » sur un poste d'une ancienne version : jamais
                // de remboursement en Gratuit, il est repris dans le mode du paiement
                if (registrarc_is_free_method($refundMethod)) {
                    $refundMethod = $method;
                }

                $plan['changes'][] = [
                    'id' => $id,
                    'action' => 'refund',
                    'method' => $refundMethod,
                    'reason' => $reason !== '' ? $reason : 'Remboursement importé',
                ];
            }

            $plan['refunded']++;
        } else {
            if ($local === 'paid' || $local === 'refunded') {
                $plan['changes'][] = ['id' => $id, 'action' => 'cancel'];
            }

            $plan['unpaid']++;
        }

        $plan['matched']++;
    }

    if (!$plan['partial']) {
        foreach ($localMap as $id) {
            $id = intval($id);

            if (!isset($seen[$id]) && in_array($state($id), ['paid', 'refunded'], true)) {
                $plan['changes'][] = ['id' => $id, 'action' => 'cancel'];
                $plan['reset']++;
            }
        }
    }

    return $plan;
}

// Message lisible pour les engagements non traités
function registrarc_skipped_message($TourId, array $skipped) {
    if (empty($skipped)) {
        return '';
    }

    $engagements = registrarc_load_engagements($TourId);
    $parts = [];

    foreach ($skipped as $id => $reason) {
        $name = isset($engagements[$id]) ? trim($engagements[$id]['nom'] . ' ' . $engagements[$id]['prenom']) : 'engagement ' . $id;
        $parts[] = $name . ' : ' . $reason;
    }

    return ' Non traité(s) : ' . implode(' ; ', $parts) . '.';
}

// ---------------------------------------------------------------------------
// Remises de chèques déposées
// ---------------------------------------------------------------------------
function registrarc_deposits_file_path($TourId) {
    return registrarc_data_dir() . '/deposits_' . intval($TourId) . '.json';
}

function registrarc_load_deposits($TourId) {
    return registrarc_load_json_file(registrarc_deposits_file_path($TourId));
}

// $cheques : liste de ['group_id' => id ou '', 'engagement_ids' => [...], 'amount' => total]
// Retourne l'identifiant de la remise, ou '' si rien n'a pu être enregistré
function registrarc_create_deposit($TourId, array $cheques) {
    $engagements = registrarc_load_engagements($TourId, true);
    $kept = [];

    // Seuls les chèques encore payés et pas encore déposés
    foreach ($cheques as $cheque) {
        $ids = [];

        foreach ($cheque['engagement_ids'] as $id) {
            $id = intval($id);

            if (isset($engagements[$id]) && $engagements[$id]['is_paid'] && $engagements[$id]['payment_method'] === 'CHQ' && $engagements[$id]['deposit_id'] === '') {
                $ids[] = $id;
            }
        }

        if (!empty($ids)) {
            $amount = 0;

            foreach ($ids as $id) {
                $amount += $engagements[$id]['amount'];
            }

            $kept[] = ['group_id' => (string)$cheque['group_id'], 'engagement_ids' => $ids, 'amount' => round($amount, 2)];
        }
    }

    if (empty($kept)) {
        return '';
    }

    $depositId = '';
    $total = 0;

    foreach ($kept as $cheque) {
        $total += $cheque['amount'];
    }

    $saved = registrarc_update_json_file(registrarc_deposits_file_path($TourId), function (array &$deposits) use ($kept, $total, &$depositId) {
        $number = 1;

        foreach ($deposits as $deposit) {
            $number = max($number, intval(isset($deposit['number']) ? $deposit['number'] : 0) + 1);
        }

        $depositId = 'R' . $number;
        $deposits[$depositId] = [
            'id' => $depositId,
            'number' => $number,
            'created_at' => date('Y-m-d H:i:s'),
            'operator' => registrarc_operator_name(),
            'cheques' => $kept,
            'count' => count($kept),
            'total' => round($total, 2),
        ];
    });

    if (!$saved) {
        return '';
    }

    registrarc_update_payments($TourId, function (array &$payments) use ($kept, $depositId) {
        foreach ($kept as $cheque) {
            foreach ($cheque['engagement_ids'] as $id) {
                if (isset($payments[(string)$id])) {
                    $payments[(string)$id]['deposit_id'] = $depositId;
                }
            }
        }
    });

    registrarc_journal_append($TourId, [[
        'type' => 'deposit',
        'amount' => round($total, 2),
        'method' => 'CHQ',
        'label' => 'Remise ' . $depositId . ' : ' . count($kept) . ' chèque(s)',
    ]]);

    registrarc_load_engagements($TourId, true);

    return $depositId;
}

// Annule une remise enregistrée par erreur : les chèques redeviennent à déposer
function registrarc_cancel_deposit($TourId, $depositId) {
    $depositId = (string)$depositId;
    $deposits = registrarc_load_deposits($TourId);

    if (!isset($deposits[$depositId])) {
        return false;
    }

    registrarc_update_payments($TourId, function (array &$payments) use ($depositId) {
        foreach ($payments as $id => $payment) {
            if (is_array($payment) && isset($payment['deposit_id']) && (string)$payment['deposit_id'] === $depositId) {
                unset($payments[$id]['deposit_id']);
            }
        }
    });

    registrarc_update_json_file(registrarc_deposits_file_path($TourId), function (array &$all) use ($depositId) {
        unset($all[$depositId]);
    });

    registrarc_journal_append($TourId, [[
        'type' => 'deposit_cancel',
        'amount' => (float)$deposits[$depositId]['total'],
        'method' => 'CHQ',
        'label' => 'Remise ' . $depositId . ' annulée',
    ]]);

    registrarc_load_engagements($TourId, true);

    return true;
}

// ---------------------------------------------------------------------------
// Clôtures de caisse
// ---------------------------------------------------------------------------
function registrarc_closures_file_path($TourId) {
    return registrarc_data_dir() . '/closures_' . intval($TourId) . '.json';
}

function registrarc_load_closures($TourId) {
    return array_values(registrarc_load_json_file(registrarc_closures_file_path($TourId)));
}

// Opérations de caisse du journal entre deux positions : de $fromIndex (inclus)
// à $toIndex (exclu, null = jusqu'à la fin). Découper par position plutôt que
// par heure : une opération enregistrée pendant une clôture, ou par un appareil
// dont l'heure est fausse, ne peut être ni perdue ni comptée deux fois.
// Retourne ['operations' => [...], 'totals' => [mode => montant], 'count' => n,
//           'total' => x, 'end' => position de fin]
function registrarc_cash_summary($TourId, $fromIndex = 0, $toIndex = null, $journal = null) {
    if ($journal === null) {
        $journal = registrarc_load_journal($TourId);
    }

    $end = $toIndex === null ? count($journal) : min(intval($toIndex), count($journal));
    $operations = [];
    $totals = [];
    $total = 0;

    for ($i = max(0, intval($fromIndex)); $i < $end; $i++) {
        $entry = $journal[$i];

        if (!isset($entry['type']) || !registrarc_journal_is_cash($entry['type'])) {
            continue;
        }

        $method = isset($entry['method']) && $entry['method'] !== '' ? (string)$entry['method'] : '?';
        $amount = isset($entry['amount']) ? (float)$entry['amount'] : 0;

        $totals[$method] = round((isset($totals[$method]) ? $totals[$method] : 0) + $amount, 2);
        $total = round($total + $amount, 2);
        $operations[] = $entry;
    }

    ksort($totals);

    return ['operations' => $operations, 'totals' => $totals, 'count' => count($operations), 'total' => $total, 'end' => $end];
}

// Période en cours : ['index' => position de départ dans le journal, 'since' => date de la dernière clôture]
function registrarc_current_cash_period($TourId) {
    $closures = registrarc_load_closures($TourId);

    if (empty($closures)) {
        return ['index' => 0, 'since' => ''];
    }

    $last = $closures[count($closures) - 1];

    return ['index' => intval($last['journal_to']), 'since' => (string)$last['to']];
}

// ---------------------------------------------------------------------------
// Fond de caisse et comptage par pièces et billets
// Un détail est une liste [valeur en centimes => quantité] : les centimes
// évitent les arrondis des nombres à virgule.
// ---------------------------------------------------------------------------
function registrarc_cash_denominations() {
    return [
        'coins' => [1, 2, 5, 10, 20, 50, 100, 200],
        'notes' => [500, 1000, 2000, 5000, 10000, 20000],
    ];
}

function registrarc_cash_denomination_label($cents) {
    $cents = intval($cents);

    return ($cents % 100 === 0 ? (string)($cents / 100) : number_format($cents / 100, 2, ',', '')) . ' €';
}

// Garde les valeurs connues et les quantités entières positives
function registrarc_normalize_cash_detail($detail) {
    $out = [];

    if (!is_array($detail)) {
        return $out;
    }

    $denominations = registrarc_cash_denominations();

    foreach (array_merge($denominations['coins'], $denominations['notes']) as $cents) {
        $count = isset($detail[$cents]) ? trim((string)$detail[$cents]) : '';

        if ($count !== '' && ctype_digit($count) && intval($count) > 0) {
            $out[$cents] = min(intval($count), 100000);
        }
    }

    return $out;
}

function registrarc_cash_detail_total(array $detail) {
    $cents = 0;

    foreach (registrarc_normalize_cash_detail($detail) as $value => $count) {
        $cents += $value * $count;
    }

    return round($cents / 100, 2);
}

function registrarc_cash_float_file_path($TourId) {
    return registrarc_data_dir() . '/cash_float_' . intval($TourId) . '.json';
}

// Montant saisi ("12,50", "12.5") : nombre positif arrondi au centime, null si vide ou invalide
function registrarc_parse_cash_amount($value) {
    $value = trim(str_replace([',', ' ', "\xC2\xA0", '€'], ['.', '', '', ''], (string)$value));

    if ($value === '' || !is_numeric($value) || (float)$value < 0) {
        return null;
    }

    return round(min((float)$value, 1000000), 2);
}

// Fond de caisse :
// ['mode' => 'detail' (pièces et billets) ou 'simple' (un seul montant),
//  'detail' => [...], 'amount' => montant simplifié, 'total' => x, 'updated_at' => ..., 'operator' => ...]
function registrarc_load_cash_float($TourId) {
    $data = registrarc_load_json_file(registrarc_cash_float_file_path($TourId));
    // Simplifié par défaut ; un ancien fond saisi en pièces et billets, sans mode, reste détaillé
    if (isset($data['mode']) && ($data['mode'] === 'simple' || $data['mode'] === 'detail')) {
        $mode = $data['mode'];
    } else {
        $mode = registrarc_normalize_cash_detail(isset($data['detail']) ? $data['detail'] : []) ? 'detail' : 'simple';
    }

    $detail = $mode === 'detail' ? registrarc_normalize_cash_detail(isset($data['detail']) ? $data['detail'] : []) : [];
    $amount = $mode === 'simple' && isset($data['amount']) ? (float)registrarc_parse_cash_amount($data['amount']) : 0;

    return [
        'mode' => $mode,
        'detail' => $detail,
        'amount' => $amount,
        'total' => $mode === 'simple' ? $amount : registrarc_cash_detail_total($detail),
        'updated_at' => isset($data['updated_at']) ? (string)$data['updated_at'] : '',
        'operator' => isset($data['operator']) ? (string)$data['operator'] : '',
    ];
}

// $mode 'detail' : $detail = quantités par valeur ; $mode 'simple' : $amount = montant global
function registrarc_save_cash_float($TourId, $detail, $mode = 'detail', $amount = null) {
    $mode = $mode === 'simple' ? 'simple' : 'detail';
    $detail = $mode === 'detail' ? registrarc_normalize_cash_detail($detail) : [];
    $amount = $mode === 'simple' ? (float)registrarc_parse_cash_amount($amount) : 0;

    return registrarc_update_json_file(registrarc_cash_float_file_path($TourId), function (array &$data) use ($mode, $detail, $amount) {
        $data = [
            'mode' => $mode,
            'detail' => $detail,
            'amount' => $amount,
            'updated_at' => date('Y-m-d H:i:s'),
            'operator' => registrarc_operator_name(),
        ];
    });
}

// $countedCash : espèces comptées dans la caisse, fond compris (null si non compté).
// $countedDetail : comptage par pièces et billets ; s'il est rempli, il donne le total.
// Les espèces attendues comprennent le fond de caisse, figé dans la clôture.
function registrarc_close_cash($TourId, $countedCash, $comment, $countedDetail = null) {
    $period = registrarc_current_cash_period($TourId);
    $journal = registrarc_load_journal($TourId);
    $summary = registrarc_cash_summary($TourId, $period['index'], null, $journal);
    $takings = isset($summary['totals']['ESP']) ? $summary['totals']['ESP'] : 0;
    $float = registrarc_load_cash_float($TourId);
    $cash = round($float['total'] + $takings, 2);
    $countedDetail = registrarc_normalize_cash_detail($countedDetail);
    $closureId = '';

    if (!empty($countedDetail)) {
        $countedCash = registrarc_cash_detail_total($countedDetail);
    }

    $saved = registrarc_update_json_file(registrarc_closures_file_path($TourId), function (array &$closures) use ($period, $summary, $countedCash, $countedDetail, $cash, $takings, $float, $comment, &$closureId) {
        $closures = array_values($closures);
        $closureId = 'C' . (count($closures) + 1);
        $closures[] = [
            'id' => $closureId,
            'from' => $period['since'],
            'to' => date('Y-m-d H:i:s'),
            'journal_from' => $period['index'],
            'journal_to' => $summary['end'],
            'totals' => $summary['totals'],
            'total' => $summary['total'],
            'count' => $summary['count'],
            'cash_float_mode' => $float['mode'],
            'cash_float' => (float)$float['total'],
            'cash_float_detail' => $float['detail'],
            'cash_takings' => (float)$takings,
            'cash_expected' => (float)$cash,
            'cash_counted' => $countedCash === null ? null : (float)$countedCash,
            'cash_counted_detail' => $countedDetail,
            'cash_difference' => $countedCash === null ? null : (float)round($countedCash - $cash, 2),
            'operator' => registrarc_operator_name(),
            'comment' => mb_substr(trim((string)$comment), 0, 200),
        ];
    });

    if ($saved) {
        registrarc_journal_append($TourId, [[
            'type' => 'closure',
            'amount' => $summary['total'],
            'method' => '',
            'label' => 'Clôture ' . $closureId . ' : ' . $summary['count'] . ' opération(s)',
        ]]);
    }

    return $saved ? $closureId : '';
}

// ---------------------------------------------------------------------------
// Concours clôturé
// ---------------------------------------------------------------------------
function registrarc_state_file_path($TourId) {
    return registrarc_data_dir() . '/state_' . intval($TourId) . '.json';
}

function registrarc_load_state($TourId) {
    return registrarc_load_json_file(registrarc_state_file_path($TourId));
}

function registrarc_is_closed($TourId) {
    $state = registrarc_load_state($TourId);

    return !empty($state['closed']);
}

function registrarc_set_closed($TourId, $closed) {
    $saved = registrarc_save_json_file(registrarc_state_file_path($TourId), [
        'closed' => (bool)$closed,
        'changed_at' => date('Y-m-d H:i:s'),
        'operator' => registrarc_operator_name(),
    ]);

    if ($saved) {
        registrarc_journal_append($TourId, [['type' => $closed ? 'closed' : 'reopened', 'amount' => 0, 'method' => '']]);
    }

    return $saved;
}

// Droit de modifier : écriture sur les participants, et concours non clôturé
function registrarc_can_write($TourId) {
    return hasACL(AclParticipants, AclReadWrite) && !registrarc_is_closed($TourId);
}
