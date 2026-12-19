/**
 * SILVER PULSE — traitement des formulaires (Vercel)
 * --------------------------------------------------
 * Fonction serverless /api/contact, deux usages :
 *   1. Formulaire de contact  -> envoie vers contact@silverpulse.fr ;
 *   2. Demande de nouveau code d'accès extranet (destination=cibius)
 *      -> envoie vers contact@silverpulse.fr avec nom, téléphone et e-mail
 *         du demandeur (l'assistant qui relève la boîte quotidiennement
 *         relaie ensuite la réinitialisation depuis le logiciel).
 *
 * L'e-mail part via le SMTP OVH de la boîte contact@silverpulse.fr.
 * Dépendance unique : nodemailer.
 *
 * Variables d'environnement à définir dans Vercel
 * (Projet → Settings → Environment Variables) :
 *   SMTP_USER  : contact@silverpulse.fr
 *   SMTP_PASS  : mot de passe de la boîte OVH
 *   SMTP_HOST  : ssl0.ovh.net (valeur par défaut)
 *   SMTP_PORT  : 465 (valeur par défaut)
 *   MAIL_TO    : contact@silverpulse.fr (valeur par défaut)
 * Sécurité : l'adresse d'envoi n'est jamais lue depuis le client ; le mot-clé
 * « cibius » sert uniquement à sélectionner le format du message, et
 * l'expédition se fait toujours vers contact@silverpulse.fr (ci-dessous).
 */

const nodemailer = require('nodemailer');

const DELAI_MINI_MS = 4 * 1000; // délai minimal de remplissage du formulaire

/** Supprime balises, caractères de contrôle et retours à la ligne. */
function nettoyer(valeur) {
  if (typeof valeur !== 'string') return '';
  return valeur
    .replace(/<[^>]*>/g, '')
    // eslint-disable-next-line no-control-regex
    .replace(/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\r\n]/g, '')
    .trim();
}

function rediriger(res, statut, ancre) {
  res.setHeader('Location', '/?statut=' + statut + ancre);
  res.statusCode = 303;
  res.end();
}

module.exports = async (req, res) => {
  if (req.method !== 'POST') {
    rediriger(res, 'erreur', '#contact');
    return;
  }

  const corps = typeof req.body === 'object' && req.body !== null ? req.body : {};
  const versCibius = nettoyer(corps.destination) === 'cibius';
  const ancre = versCibius ? '#extranet' : '#contact';

  /* 1. Champ leurre : tout robot qui le remplit est ignoré (fausse réussite) */
  if (nettoyer(corps.site_web) !== '') {
    rediriger(res, 'ok', ancre);
    return;
  }

  /* 2. Délai minimal de remplissage (horloge client tolérée par Math.abs) */
  const instant = Number.parseInt(corps.instant, 10) || 0;
  if (instant <= 0 || Math.abs(Date.now() - instant) < DELAI_MINI_MS) {
    rediriger(res, 'erreur', ancre);
    return;
  }

  /* 3. Récupération et assainissement */
  const nom = nettoyer(corps.nom).slice(0, 100);
  const email = nettoyer(corps.email).slice(0, 150);
  const telephone = nettoyer(corps.telephone).slice(0, 30);
  const message = nettoyer(corps.message).slice(0, 5000);
  let objet = nettoyer(corps.objet).slice(0, 150);

  /* 4. Validation (téléphone obligatoire pour une demande de code d'accès) */
  const emailValide = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(email);
  const telValide = /^[+0-9 ()./-]{6,30}$/.test(telephone);
  if (versCibius) {
    if (nom.length < 2 || !emailValide || !telValide) {
      rediriger(res, 'erreur', ancre);
      return;
    }
  } else {
    const consentement = corps.consentement === 'on' || corps.consentement === 'true';
    if (
      nom.length < 2 ||
      !emailValide ||
      (telephone !== '' && !telValide) ||
      objet.length < 2 ||
      message.length < 10 ||
      !consentement
    ) {
      rediriger(res, 'erreur', ancre);
      return;
    }
  }

  /* 5. Envoi via le SMTP OVH */
  const smtpUser = process.env.SMTP_USER || '';
  const smtpPass = process.env.SMTP_PASS || '';
  if (!smtpUser || !smtpPass) {
    console.error('Variables SMTP_USER / SMTP_PASS absentes dans Vercel.');
    rediriger(res, 'erreur', ancre);
    return;
  }

  const transporteur = nodemailer.createTransport({
    host: process.env.SMTP_HOST || 'ssl0.ovh.net',
    port: Number.parseInt(process.env.SMTP_PORT, 10) || 465,
    secure: true,
    auth: { user: smtpUser, pass: smtpPass },
  });

  let sujet, texte, statutSucces;
  if (versCibius) {
    sujet = '[Extranet Silver Pulse] Demande de nouveau code d\u2019acc\u00e8s';
    texte =
      'Demande de nouveau code d\u2019acc\u00e8s extranet\r\n' +
      '--------------------------------------------\r\n\r\n' +
      'Nom : ' + nom + '\r\n' +
      'T\u00e9l\u00e9phone : ' + telephone + '\r\n' +
      'E-mail : ' + email + '\r\n\r\n' +
      'Relancer la proc\u00e9dure de r\u00e9initialisation depuis le logiciel de gestion.\r\n';
    statutSucces = 'code';
  } else {
    sujet = '[Site silverpulse.fr] ' + objet;
    texte =
      'Nouveau message re\u00e7u depuis le site silverpulse.fr\r\n' +
      '----------------------------------------------\r\n\r\n' +
      'Nom : ' + nom + '\r\n' +
      'E-mail : ' + email + '\r\n' +
      (telephone !== '' ? 'T\u00e9l\u00e9phone : ' + telephone + '\r\n' : '') +
      'Objet : ' + objet + '\r\n' +
      '----------------------------------------------\r\n\r\n' +
      message + '\r\n';
    statutSucces = 'ok';
  }

  try {
    await transporteur.sendMail({
      from: 'Site Silver Pulse <' + smtpUser + '>',
      replyTo: nom + ' <' + email + '>',
      to: process.env.MAIL_TO || 'contact@silverpulse.fr',
      subject: sujet,
      text: texte,
    });
    rediriger(res, statutSucces, ancre);
  } catch (erreur) {
    console.error('\u00c9chec envoi formulaire :', erreur.message);
    rediriger(res, 'erreur', ancre);
  }
};
