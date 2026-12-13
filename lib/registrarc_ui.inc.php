<?php
// ============================================================================
// RegistrArc - lib/registrarc_ui.inc.php
// Habillage commun des pages d'administration (tableau de bord, caisse,
// import HelloAsso, QR codes) : bandeau, navigation et styles, au même style
// que la liste des engagements.
//
// Utilisation (head.php et tail.php d'I@nseo restent chargés par la page
// elle-même, au niveau principal du script) :
//   $PAGE_TITLE = 'RegistrArc - …'; include('Common/Templates/head.php');
//   registrarc_page_open(…); … registrarc_page_close();
//   include('Common/Templates/tail.php');
// ============================================================================

// Adresse d'un fichier de assets/ (relative aux pages du module), suivie de sa
// date de modification : après une mise à jour, le navigateur recharge le fichier
function registrarc_asset_url($rel) {
    $file = dirname(dirname(__FILE__)) . '/' . $rel;

    return htmlspecialchars($rel . (is_file($file) ? '?v=' . filemtime($file) : ''));
}

// Bandeau commun à toutes les pages du module (liste, tableau de bord,
// paramètres, aide…) : même taille partout, hors de la colonne de la page, et
// le bouton de la page ouverte en blanc. $subtitleHtml est déjà échappé.
// $options : 'help' = adresse du bouton Aide (partie de l'aide utile ici),
// 'before' = HTML placé avant les boutons (bouton Mise à jour de la liste)
function registrarc_page_header($title, $subtitleHtml, $active, array $options = []) {
    $links = [
        'index' => ['index.php', 'Liste'],
        'kiosk' => ['kiosk.php', 'Kiosk'],
        'dashboard' => ['dashboard.php', 'Tableau de bord'],
        'settings' => ['config_tarifs.php', '⚙ Paramètres'],
        'aide' => [isset($options['help']) ? $options['help'] : 'aide.php', '? Aide'],
    ];
    ?>
    <link rel="stylesheet" href="<?php echo registrarc_asset_url('assets/css/admin.css'); ?>">

    <div class="rg-header">
        <div class="rg-header-text">
            <h1 class="rg-title"><?php echo htmlspecialchars($title); ?></h1>
            <div class="rg-sub"><?php echo $subtitleHtml; ?></div>
        </div>

        <nav class="rg-nav" aria-label="Pages de RegistrArc">
            <?php echo isset($options['before']) ? $options['before'] : ''; ?>
            <?php foreach ($links as $key => $link): ?>
                <a href="<?php echo htmlspecialchars($link[0]); ?>"<?php echo $key === $active ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo htmlspecialchars($link[1]); ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
    <?php
}

function registrarc_page_open($title, $subtitle, $active) {
    registrarc_page_header($title, htmlspecialchars($subtitle), $active);
    ?>
    <div class="rg">
    <?php
}

function registrarc_page_close() {
    ?>
    </div>
    <script>
        // Opérateur : prénom mémorisé sur ce poste (saisi dans la liste ou le kiosque),
        // joint à chaque envoi de formulaire
        document.addEventListener('submit', function (event) {
            const form = event.target;

            if (!form || String(form.method).toUpperCase() !== 'POST') {
                return;
            }

            let name = '';

            try {
                name = localStorage.getItem('RegistrArcOperator') || '';
            } catch (e) {
                name = '';
            }

            let field = form.querySelector('input[name="operator"]');

            if (!field) {
                field = document.createElement('input');
                field.type = 'hidden';
                field.name = 'operator';
                form.appendChild(field);
            }

            field.value = name;
        }, true);
    </script>
    <?php
}

// Message passé d'une page à l'autre après une action
function registrarc_flash($key, $message = null, $type = 'success') {
    if ($message !== null) {
        $_SESSION['RegistrArc_flash_' . $key] = ['message' => $message, 'type' => $type];
        return null;
    }

    if (empty($_SESSION['RegistrArc_flash_' . $key])) {
        return null;
    }

    $flash = $_SESSION['RegistrArc_flash_' . $key];
    unset($_SESSION['RegistrArc_flash_' . $key]);

    return $flash;
}

function registrarc_render_flash($flash) {
    if ($flash) {
        echo '<div class="rg-alert rg-alert-' . htmlspecialchars($flash['type']) . '">' . htmlspecialchars($flash['message']) . '</div>';
    }
}
