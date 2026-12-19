<?php
/**
 * SILVER PULSE — traitement des formulaires (hébergement OVH avec PHP)
 * --------------------------------------------------------------------
 * Deux usages :
 *   1. Formulaire de contact  -> envoie vers contact@silverpulse.fr ;
 *   2. Demande de nouveau code d'accès extranet (destination=cibius)
 *      -> envoie vers contact@silverpulse.fr avec nom, téléphone et e-mail
 *         du demandeur (l'assistant qui relève la boîte quotidiennement
 *         relaie ensuite la réinitialisation depuis le logiciel).
 *
 * Sécurité anti-spam : champ leurre (honeypot), délai minimal de
 * remplissage, validation et assainissement stricts, blocage des
 * injections d'en-têtes (CRLF). L'adresse d'expédition est fixée en dur
 * (DESTINATAIRE) : jamais lue depuis le client.
 *
 * Compatibilité PHP 7.4+ (hébergement mutualisé OVH).
 */

declare(strict_types=1);

/* ------------- Configuration ------------- */
const DESTINATAIRE        = 'contact@silverpulse.fr';
const DOMAINE_EMETTEUR    = 'silverpulse.fr';
const DELAI_MINI          = 4;           // secondes minimum entre affichage et envoi
const TAILLE_MAX_POST     = 20 * 1024;   // 20 Ko

/* ------------- Utilitaires ------------- */

/** Redirige vers la page d'accueil avec un statut et une ancre. */
function rediriger(string $statut, string $ancre = '#contact'): void
{
    header('Location: index.html?statut=' . rawurlencode($statut) . $ancre, true, 303);
    exit;
}

/** Supprime caractères de contrôle, balises et retours à la ligne. */
function nettoyer(string $valeur): string
{
    $valeur = strip_tags($valeur);
    $valeur = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\r\n]/u', '', $valeur) ?? '';
    return trim($valeur);
}

/* ------------- Traitements ------------- */

/* 1. Uniquement la méthode POST */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    rediriger('erreur');
}

/* 2. Taille raisonnable de la requête */
if (strlen(file_get_contents('php://input') ?: '') > TAILLE_MAX_POST) {
    rediriger('erreur');
}

/* 3. Type de demande : mot-clé « cibius » = demande de code d'accès.
      L'adresse d'expédition reste toujours DESTINATAIRE, fixée ci-dessus. */
$versCibius = nettoyer($_POST['destination'] ?? '') === 'cibius';
$ancre = $versCibius ? '#extranet' : '#contact';

/* 4. Champ leurre : tout robot qui le remplit est ignoré (fausse réussite) */
if (nettoyer($_POST['site_web'] ?? '') !== '') {
    rediriger('ok', $ancre);
}

/* 5. Délai minimal de remplissage (abs() tolère une horloge client décalée) */
$instant = (int) ($_POST['instant'] ?? 0);
if ($instant <= 0 || abs(time() * 1000 - $instant) < DELAI_MINI * 1000) {
    rediriger('erreur', $ancre);
}

/* 6. Récupération et assainissement */
$nom          = nettoyer($_POST['nom'] ?? '');
$email        = nettoyer($_POST['email'] ?? '');
$telephone    = nettoyer($_POST['telephone'] ?? '');
$objet        = nettoyer($_POST['objet'] ?? '');
$message      = nettoyer($_POST['message'] ?? '');
$consentement = isset($_POST['consentement']);

/* 7. Validation */
$telValide = preg_match('/^[+0-9 ().\/-]{6,30}$/', $telephone) === 1;

if ($versCibius) {
    /* Demande de code d'accès : nom + e-mail + téléphone obligatoires */
    if (mb_strlen($nom) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !$telValide) {
        rediriger('erreur', $ancre);
    }
} else {
    if (mb_strlen($nom) < 2 || mb_strlen($nom) > 100) {
        rediriger('erreur', $ancre);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        rediriger('erreur', $ancre);
    }
    if ($telephone !== '' && !$telValide) {
        rediriger('erreur', $ancre);
    }
    if (mb_strlen($objet) < 2 || mb_strlen($objet) > 150) {
        rediriger('erreur', $ancre);
    }
    if (mb_strlen($message) < 10 || mb_strlen($message) > 5000) {
        rediriger('erreur', $ancre);
    }
    if (!$consentement) {
        rediriger('erreur', $ancre);
    }
}

/* 8. Construction et envoi de l'e-mail */
if ($versCibius) {
    $sujet = '[Extranet Silver Pulse] Demande de nouveau code d\'accès';
    $corps = "Demande de nouveau code d'accès extranet\r\n"
           . str_repeat('-', 44) . "\r\n\r\n"
           . "Nom : " . $nom . "\r\n"
           . "Téléphone : " . $telephone . "\r\n"
           . "E-mail : " . $email . "\r\n\r\n"
           . "Relancer la procédure de réinitialisation depuis le logiciel de gestion.\r\n";
    $destinataire = DESTINATAIRE;
    $statutSucces = 'code';
} else {
    $sujet = '[Site ' . DOMAINE_EMETTEUR . '] ' . $objet;
    $corps = "Nouveau message reçu depuis le site " . DOMAINE_EMETTEUR . "\r\n"
           . str_repeat('-', 46) . "\r\n\r\n"
           . "Nom : " . $nom . "\r\n"
           . "E-mail : " . $email . "\r\n"
           . ($telephone !== '' ? "Téléphone : " . $telephone . "\r\n" : '')
           . "Objet : " . $objet . "\r\n"
           . str_repeat('-', 46) . "\r\n\r\n"
           . wordwrap($message, 72, "\r\n") . "\r\n";
    $destinataire = DESTINATAIRE;
    $statutSucces = 'ok';
}

$entetes =
      "From: Site Silver Pulse <" . DESTINATAIRE . ">\r\n"
    . "Reply-To: " . $nom . " <" . $email . ">\r\n"
    . "X-Mailer: PHP/" . PHP_VERSION . "\r\n"
    . "MIME-Version: 1.0\r\n"
    . "Content-Type: text/plain; charset=UTF-8\r\n"
    . "Content-Transfer-Encoding: 8bit\r\n";

$sujetEncode = '=?UTF-8?B?' . base64_encode($sujet) . '?=';

$envoye = mail($destinataire, $sujetEncode, $corps, $entetes);

if ($envoye) {
    rediriger($statutSucces, $ancre);
}

error_log('[Silver Pulse] Échec envoi formulaire : ' . $sujet);
rediriger('erreur', $ancre);
