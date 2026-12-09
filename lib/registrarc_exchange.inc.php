<?php
// ============================================================================
// RegistrArc - lib/registrarc_exchange.inc.php
// Export / import du concours en un seul fichier (Paramètres, partie 4).
//
// Le fichier .zip contient :
// - concours.json   : fiche d'identité (module, version, concours, date, opérateur,
//                     chiffres clés et empreinte SHA-256 de chaque fichier)
// - parametres.json : catégories, tarifs, règles, moyens de paiement, options du greffe, structure des factures
// - paiements.json  : paiements des engagements (payé, remboursé, non payé), reconnus
//                     par licence, catégorie, départ et cible : repris sur un autre
//                     ordinateur
// - sauvegarde.json : tout le concours tel quel (paiements, caisse, remises, clôtures,
//                     fond de caisse, notes, pointages, factures) : restauré sur le
//                     même concours du même ordinateur
// - LISEZMOI.txt
//
// Le .zip est écrit et lu avec ZipArchive, comme les exports ODS d'I@nseo
// (Common/ods/ods.php). Sans ZipArchive, le même contenu part en un seul .json.
// Les anciens fichiers .json (paramètres, paiements, sauvegarde) restent lisibles.
//
// Import fait tout de suite. Un fichier d'un autre concours est d'abord gardé dans
// data/ (import_<n°>.tmp) jusqu'à « Importer quand même » ou « Annuler ».
// ============================================================================

function registrarc_exchange_zip_available() {
    return class_exists('ZipArchive');
}

// ---------------------------------------------------------------------------
// Paiements des engagements, reconnus par licence, catégorie, départ et cible
// ---------------------------------------------------------------------------
// Tous les engagements du concours présents dans I@nseo, avec leur paiement
function registrarc_registrations_export($TourId) {
    $rows = [];

    foreach (registrarc_load_engagements($TourId) as $e) {
        // Supprimé d'I@nseo : introuvable sur un autre ordinateur (il reste dans la sauvegarde)
        if (!empty($e['removed'])) {
            continue;
        }

        $payment = isset($e['payment']) && is_array($e['payment']) ? $e['payment'] : [];
        $settled = in_array($e['state'], ['paid', 'refunded'], true);

        $rows[] = [
            'key' => registrarc_registration_key($e['licence'], $e['categorie'], $e['session'], $e['target'], $e['letter']),
            'licence' => $e['licence'],
            'nom' => $e['nom'],
            'prenom' => $e['prenom'],
            'categorie' => $e['categorie'],
            'club' => $e['club'],
            'country_code' => $e['country_code'],
            'session' => $e['session'],
            'target' => $e['target'],
            'letter' => $e['letter'],
            'payment' => [
                'status' => $e['state'] === 'paid' ? 'PAYE' : ($e['state'] === 'refunded' ? 'REMBOURSE' : 'NON_PAYE'),
                'method' => $settled ? $e['payment_method'] : '',
                'receipt_required' => !empty($e['receipt_required']),
                'refund_method' => $e['state'] === 'refunded' && isset($payment['refund_method']) ? (string)$payment['refund_method'] : '',
                'refund_reason' => $e['state'] === 'refunded' && isset($payment['refund_reason']) ? (string)$payment['refund_reason'] : '',
            ],
        ];
    }

    return [
        'module' => 'RegistrArc',
        'type' => 'registrations_export',
        'version' => 2,
        'tour_id' => intval($TourId),
        'tournament_code' => registrarc_current_tournament_code(),
        'exported_at' => date('Y-m-d H:i:s'),
        // Export complet : à l'import, il remplace tous les paiements du poste
        'filters' => ['club' => 'all', 'category' => 'all', 'payment' => 'all', 'session' => 'all', 'search' => ''],
        'registrations_count' => count($rows),
        'registrations' => $rows,
    ];
}

// [clé d'inscription => EnId] des engagements présents dans I@nseo
function registrarc_registration_local_map($TourId) {
    $map = [];

    foreach (registrarc_load_engagements($TourId) as $id => $e) {
        if (empty($e['removed'])) {
            $map[registrarc_registration_key($e['licence'], $e['categorie'], $e['session'], $e['target'], $e['letter'])] = intval($id);
        }
    }

    return $map;
}

// Remplace les paiements du poste par ceux du fichier (voir registrarc_import_registrations_plan())
// Retourne le plan complété de 'ok' et 'skipped'
function registrarc_exchange_apply_payments($TourId, array $registrations) {
    $plan = registrarc_import_registrations_plan(
        $registrations,
        registrarc_registration_local_map($TourId),
        registrarc_load_engagements($TourId, true),
        registrarc_load_payment_modes($TourId)
    );
    $result = registrarc_apply_payment_changes($TourId, $plan['changes'], 'import');
    $plan['ok'] = $result['ok'];
    $plan['skipped'] = $result['skipped'];

    return $plan;
}

// ---------------------------------------------------------------------------
// Export : un seul fichier
// ---------------------------------------------------------------------------
// $settingsExport : paramètres tels que la page Paramètres les exporte
// Retourne [nom du fichier dans le .zip => contenu JSON], concours.json en premier
function registrarc_exchange_build($TourId, array $settingsExport) {
    $registrations = registrarc_registrations_export($TourId);
    $backup = registrarc_build_backup($TourId);
    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    $files = [
        'parametres.json' => json_encode($settingsExport, $flags),
        'paiements.json' => json_encode($registrations, $flags),
        'sauvegarde.json' => json_encode($backup, $flags),
    ];

    $counts = ['engagements' => 0, 'paid' => 0, 'refunded' => 0];

    foreach ($registrations['registrations'] as $row) {
        $counts['engagements']++;
        $counts['paid'] += $row['payment']['status'] === 'PAYE' ? 1 : 0;
        $counts['refunded'] += $row['payment']['status'] === 'REMBOURSE' ? 1 : 0;
    }

    $tournament = registrarc_get_tournament_info($TourId);
    $manifest = [
        'module' => 'RegistrArc',
        'type' => 'registrarc_concours',
        'format' => 1,
        'module_version' => function_exists('registrarc_local_version_number') ? registrarc_local_version_number() : '',
        'exported_at' => $backup['exported_at'],
        'operator' => registrarc_operator_name(),
        'tournament' => [
            'id' => intval($TourId),
            'code' => registrarc_current_tournament_code(),
            'name' => isset($tournament['name']) ? (string)$tournament['name'] : '',
        ],
        'counts' => $counts + [
            'operations' => count(isset($backup['files']['journal']) ? $backup['files']['journal'] : []),
            'deposits' => count(isset($backup['files']['deposits']) ? $backup['files']['deposits'] : []),
            'closures' => count(isset($backup['files']['closures']) ? $backup['files']['closures'] : []),
            'invoices' => count(isset($backup['invoices']) ? $backup['invoices'] : []),
        ],
        'files' => [],
    ];

    foreach ($files as $name => $content) {
        $manifest['files'][$name] = hash('sha256', $content);
    }

    return ['concours.json' => json_encode($manifest, $flags)] + $files;
}

function registrarc_exchange_readme(array $manifest) {
    $label = trim($manifest['tournament']['code'] !== '' ? $manifest['tournament']['code'] : $manifest['tournament']['name']);

    return "RegistrArc - export du concours " . ($label !== '' ? $label . ' ' : '') . "(n° " . $manifest['tournament']['id'] . ")\r\n"
        . "Exporté le " . date('d/m/Y à H:i', strtotime($manifest['exported_at']))
        . ($manifest['module_version'] !== '' ? " avec RegistrArc " . $manifest['module_version'] : '') . ".\r\n\r\n"
        . "Ce fichier se réimporte tel quel, sans le décompresser : page Paramètres de RegistrArc,\r\n"
        . "partie « Export / Import du concours ».\r\n\r\n"
        . "- concours.json   : fiche d'identité du fichier\r\n"
        . "- parametres.json : catégories, tarifs, règles, moyens de paiement, options du greffe, structure des factures\r\n"
        . "- paiements.json  : paiements des engagements (repris aussi sur un autre ordinateur)\r\n"
        . "- sauvegarde.json : tout le concours (caisse, remises, clôtures, notes, factures…)\r\n";
}

// Écrit le .zip ; false si ZipArchive manque ou si l'écriture échoue
function registrarc_exchange_write_zip($file, array $files) {
    if (!registrarc_exchange_zip_available()) {
        return false;
    }

    $zip = new ZipArchive();

    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        return false;
    }

    foreach ($files as $name => $content) {
        $zip->addFromString($name, $content);
    }

    $manifest = json_decode($files['concours.json'], true);
    $zip->addFromString('LISEZMOI.txt', registrarc_exchange_readme($manifest));

    return $zip->close();
}

// Même contenu en un seul .json, quand ZipArchive n'est pas disponible
function registrarc_exchange_json_bundle(array $files) {
    $bundle = ['module' => 'RegistrArc', 'type' => 'registrarc_concours_json'];

    foreach ($files as $name => $content) {
        $bundle[basename($name, '.json')] = json_decode($content, true);
    }

    return json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ---------------------------------------------------------------------------
// Import : lecture du fichier
// ---------------------------------------------------------------------------
// Lit un fichier exporté par RegistrArc : .zip du concours, .json de secours, ou
// ancien fichier (paramètres, paiements, sauvegarde).
// Retourne ['ok', 'error', 'kind', 'manifest', 'settings', 'registrations', 'backup']
// kind : 'concours' (.zip ou .json complet), 'settings', 'registrations', 'backup'
function registrarc_exchange_read($path) {
    $out = ['ok' => false, 'error' => '', 'kind' => '', 'manifest' => null, 'settings' => null, 'registrations' => null, 'backup' => null];
    $raw = is_file($path) ? (string)file_get_contents($path) : '';

    if ($raw === '') {
        $out['error'] = 'Fichier vide ou illisible.';
        return $out;
    }

    // .zip du concours
    if (substr($raw, 0, 4) === "PK\x03\x04") {
        if (!registrarc_exchange_zip_available()) {
            $out['error'] = "Ce serveur ne sait pas ouvrir les fichiers .zip (extension PHP zip absente).";
            return $out;
        }

        $zip = new ZipArchive();

        if ($zip->open($path) !== true) {
            $out['error'] = "Le fichier .zip est abîmé ou illisible.";
            return $out;
        }

        $contents = [];

        foreach (['concours.json', 'parametres.json', 'paiements.json', 'sauvegarde.json'] as $name) {
            $content = $zip->getFromName($name);
            $contents[$name] = $content === false ? null : $content;
        }

        $zip->close();
        $manifest = $contents['concours.json'] !== null ? json_decode($contents['concours.json'], true) : null;

        if (!is_array($manifest) || (isset($manifest['type']) ? $manifest['type'] : '') !== 'registrarc_concours') {
            $out['error'] = "Ce .zip n'est pas un export de concours RegistrArc.";
            return $out;
        }

        // Chaque fichier doit correspondre à son empreinte : un fichier modifié est refusé
        foreach (isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : [] as $name => $hash) {
            if (!array_key_exists($name, $contents) || $contents[$name] === null || hash('sha256', $contents[$name]) !== $hash) {
                $out['error'] = "Le fichier « $name » du .zip a été modifié ou manque : import refusé.";
                return $out;
            }
        }

        $out['kind'] = 'concours';
        $out['manifest'] = $manifest;
        $out['settings'] = $contents['parametres.json'] !== null ? json_decode($contents['parametres.json'], true) : null;
        $out['registrations'] = $contents['paiements.json'] !== null ? json_decode($contents['paiements.json'], true) : null;
        $out['backup'] = $contents['sauvegarde.json'] !== null ? json_decode($contents['sauvegarde.json'], true) : null;
        $out['ok'] = true;

        return $out;
    }

    $data = json_decode($raw, true);

    if (!is_array($data)) {
        $out['error'] = "Ce fichier n'est ni un .zip ni un .json RegistrArc.";
        return $out;
    }

    $type = isset($data['type']) ? (string)$data['type'] : '';

    if ($type === 'registrarc_concours_json') {
        // .json de secours : même contenu que le .zip
        $out['kind'] = 'concours';
        $out['manifest'] = isset($data['concours']) && is_array($data['concours']) ? $data['concours'] : null;
        $out['settings'] = isset($data['parametres']) && is_array($data['parametres']) ? $data['parametres'] : null;
        $out['registrations'] = isset($data['paiements']) && is_array($data['paiements']) ? $data['paiements'] : null;
        $out['backup'] = isset($data['sauvegarde']) && is_array($data['sauvegarde']) ? $data['sauvegarde'] : null;
    } elseif ($type === 'registrations_export' || (isset($data['registrations']) && is_array($data['registrations']))) {
        // Ancien export des paiements (liste des engagements)
        $out['kind'] = 'registrations';
        $out['registrations'] = $data;
    } elseif ((isset($data['module']) ? $data['module'] : '') === 'RegistrArc' && isset($data['files']) && is_array($data['files'])) {
        // Ancienne sauvegarde du tableau de bord : ses paramètres sont repris à part
        $out['kind'] = 'backup';
        $out['backup'] = $data;
        $out['settings'] = isset($data['files']['settings']) && is_array($data['files']['settings']) && !empty($data['files']['settings']) ? $data['files']['settings'] : null;
    } elseif (isset($data['tarifs']) || isset($data['payment_modes']) || isset($data['age_classes']) || isset($data['rules'])) {
        // Ancien export des paramètres
        $out['kind'] = 'settings';
        $out['settings'] = $data;
    } else {
        $out['error'] = "Ce .json n'est pas un fichier RegistrArc.";
        return $out;
    }

    $out['ok'] = true;

    return $out;
}

// Ce que contient le fichier lu, pour l'écran de confirmation :
// ['code', 'tour_id', 'name', 'exported_at', 'version', 'parts' => [...], 'restore_allowed', 'warnings' => [...]]
function registrarc_exchange_summary(array $read, $TourId) {
    $manifest = is_array($read['manifest']) ? $read['manifest'] : [];
    $backup = is_array($read['backup']) ? $read['backup'] : [];
    $registrations = is_array($read['registrations']) ? $read['registrations'] : [];
    $settings = is_array($read['settings']) ? $read['settings'] : [];

    $code = isset($manifest['tournament']['code']) ? (string)$manifest['tournament']['code']
        : (isset($backup['tour_code']) ? (string)$backup['tour_code']
        : (isset($registrations['tournament_code']) ? (string)$registrations['tournament_code']
        : (isset($settings['tournament_code']) ? (string)$settings['tournament_code'] : '')));
    $tourId = isset($manifest['tournament']['id']) ? intval($manifest['tournament']['id'])
        : (isset($backup['tour_id']) ? intval($backup['tour_id']) : (isset($registrations['tour_id']) ? intval($registrations['tour_id']) : 0));
    $exportedAt = isset($manifest['exported_at']) ? (string)$manifest['exported_at']
        : (isset($backup['exported_at']) ? (string)$backup['exported_at']
        : (isset($registrations['exported_at']) ? (string)$registrations['exported_at']
        : (isset($settings['exported_at']) ? (string)$settings['exported_at'] : '')));

    $paid = 0;
    $refunded = 0;

    foreach (isset($registrations['registrations']) && is_array($registrations['registrations']) ? $registrations['registrations'] : [] as $row) {
        $status = isset($row['payment']['status']) ? strtoupper((string)$row['payment']['status']) : '';
        $paid += $status === 'PAYE' ? 1 : 0;
        $refunded += $status === 'REMBOURSE' ? 1 : 0;
    }

    $currentCode = registrarc_current_tournament_code();
    $sameCode = $code === '' || $currentCode === '' || strtoupper($code) === strtoupper($currentCode);
    $warnings = [];

    if (!$sameCode) {
        $warnings[] = "le fichier vient du concours $code, le concours ouvert est $currentCode";
    }

    $localVersion = function_exists('registrarc_local_version_number') ? registrarc_local_version_number() : '';

    if (!empty($manifest['module_version']) && $localVersion !== '' && version_compare($manifest['module_version'], $localVersion, '>')) {
        $warnings[] = "le fichier vient d'une version plus récente de RegistrArc (" . $manifest['module_version'] . ')';
    }

    // Plus ancien que les paiements ou les paramètres de ce poste
    $latest = 0;

    foreach ([registrarc_payments_file_path($TourId), registrarc_settings_file_path($TourId)] as $file) {
        $latest = max($latest, is_file($file) ? filemtime($file) : 0);
    }

    if ($exportedAt !== '' && $latest > 0 && strtotime($exportedAt) > 0 && strtotime($exportedAt) < $latest) {
        $warnings[] = 'le fichier est plus ancien que les paramètres ou les paiements de ce poste';
    }

    return [
        'code' => $code,
        'tour_id' => $tourId,
        'name' => isset($manifest['tournament']['name']) ? (string)$manifest['tournament']['name'] : '',
        'exported_at' => $exportedAt,
        'version' => isset($manifest['module_version']) ? (string)$manifest['module_version'] : '',
        'operator' => isset($manifest['operator']) ? (string)$manifest['operator'] : '',
        'has_settings' => !empty($settings),
        'has_payments' => !empty($registrations['registrations']),
        'has_backup' => !empty($backup['files']),
        'engagements' => isset($registrations['registrations']) && is_array($registrations['registrations']) ? count($registrations['registrations']) : 0,
        'paid' => $paid,
        'refunded' => $refunded,
        'operations' => isset($backup['files']['journal']) && is_array($backup['files']['journal']) ? count($backup['files']['journal']) : 0,
        'invoices' => isset($backup['invoices']) && is_array($backup['invoices']) ? count($backup['invoices']) : 0,
        // Restauration complète : seulement sur le même concours de cet ordinateur,
        // car les paiements y sont rangés par numéro d'engagement I@nseo
        'restore_allowed' => !empty($backup['files']) && $sameCode && ($tourId === 0 || $tourId === intval($TourId)),
        // Même concours (même code, ou code inconnu) : import fait tout de suite ;
        // sinon, RegistrArc demande « Importer quand même » ou « Annuler »
        'same_code' => $sameCode,
        'warnings' => $warnings,
    ];
}

// ---------------------------------------------------------------------------
// Import : fichier en attente de confirmation
// ---------------------------------------------------------------------------
function registrarc_exchange_pending_path($TourId) {
    return registrarc_data_dir() . '/import_' . intval($TourId) . '.tmp';
}

function registrarc_exchange_pending_meta_path($TourId) {
    return registrarc_data_dir() . '/import_' . intval($TourId) . '.json';
}

// Garde le fichier choisi jusqu'à la confirmation (ou l'annulation)
function registrarc_exchange_store_upload($TourId, $tmpFile, $originalName) {
    $path = registrarc_exchange_pending_path($TourId);

    if (!@copy($tmpFile, $path)) {
        return false;
    }

    return registrarc_storage_replace(registrarc_exchange_pending_meta_path($TourId), [
        'name' => mb_substr(basename((string)$originalName), 0, 120),
        'uploaded_at' => date('Y-m-d H:i:s'),
        'operator' => registrarc_operator_name(),
    ]);
}

// ['path', 'name', 'uploaded_at', 'operator'] du fichier en attente, ou null
function registrarc_exchange_pending($TourId) {
    $path = registrarc_exchange_pending_path($TourId);

    if (!is_file($path)) {
        return null;
    }

    $meta = registrarc_load_json_file(registrarc_exchange_pending_meta_path($TourId));

    return [
        'path' => $path,
        'name' => isset($meta['name']) ? (string)$meta['name'] : basename($path),
        'uploaded_at' => isset($meta['uploaded_at']) ? (string)$meta['uploaded_at'] : '',
        'operator' => isset($meta['operator']) ? (string)$meta['operator'] : '',
    ];
}

function registrarc_exchange_clear($TourId) {
    foreach ([registrarc_exchange_pending_path($TourId), registrarc_exchange_pending_meta_path($TourId)] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }

        if (is_file($file . '.bak')) {
            @unlink($file . '.bak');
        }
    }
}
