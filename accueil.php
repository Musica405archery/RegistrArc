<?php
// ============================================================================
// RegistrArc - accueil.php
// Feuille d'accueil du greffe en PDF (bouton « Accueil greffe » de la liste) :
// un départ par feuille, les archers par ordre alphabétique comme la liste
// alphabétique d'I@nseo (Partecipants/PrnAlphabetical.php?Session=1&tf=1),
// avec le tarif appliqué, le prix, le paiement et la case Présent.
// Dessin : lib/registrarc_accueil.inc.php.
// Lecture seule : rien n'est écrit, ni dans I@nseo ni dans RegistrArc.
//
// accueil.php?session=1 : le départ 1 ; sans paramètre : tous les départs
// ============================================================================

require_once(dirname(__FILE__) . '/lib/registrarc_page.inc.php');

$TourId = registrarc_page_tour_id();

require_once('Common/pdf/ResultPDF.inc.php');
require_once(dirname(__FILE__) . '/lib/registrarc_accueil.inc.php');

// Même nom de paramètre qu'I@nseo (Session) ou celui de RegistrArc (session)
$session = isset($_GET['session']) ? (string)$_GET['session'] : (isset($_GET['Session']) ? (string)$_GET['Session'] : '');
$session = preg_replace('/[^0-9]/', '', $session);

$data = registrarc_accueil_data(
    registrarc_load_engagements($TourId),
    registrarc_load_target_faces($TourId),
    registrarc_load_payment_modes($TourId),
    $session
);

$pdf = new ResultPDF('Accueil greffe');
registrarc_accueil_draw($pdf, $data);
$pdf->Output('Accueil-greffe' . ($session !== '' ? '-depart-' . $session : '') . '.pdf', 'I');
