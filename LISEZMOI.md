# Site SILVER PULSE — guide de déploiement

Site statique une page + formulaire de contact fonctionnel. Aucun CMS, aucune base de données, aucune dépendance côté site : la seule dépendance (`nodemailer`) sert à la fonction d'envoi sur Vercel.

## Contenu du package

| Fichier | Rôle |
|---|---|
| `index.html` | Page unique : cabinet, engagements, chiffres clés, extranet, contact |
| `mentions-legales.html` | Mentions légales et confidentialité (page séparée, accessible depuis le pied de page) |
| `api/contact.js` | Fonction serverless (Vercel) : formulaire de contact vers **contact@silverpulse.fr** et demande de nouveau code d'accès extranet, toutes deux vers **contact@silverpulse.fr** (le second avec nom, téléphone et e-mail du demandeur), via le SMTP OVH |
| `package.json` | Déclare la dépendance `nodemailer` (installée automatiquement par Vercel) |
| `contact.php` | Variante du formulaire pour un hébergement **OVH mutualisé avec PHP** (alternative) |
| `assets/photos/` | Deux photographies générées par IA (façade et escalier), optimisées pour le web (~110 Ko) |
| `style.css`, `favicon.svg`, `robots.txt` | Style, icône d'onglet, indexation |
| `LISEZMOI.md` | Ce guide |

---

## Option A — Déploiement sur Vercel (recommandée pour démarrer)

### 1. Récupérer le mot de passe SMTP de la boîte contact@silverpulse.fr (OVH)

L'envoi d'e-mails se fait via le serveur SMTP OVH de la boîte existante :
1. Espace client OVH → **Web Cloud → Emails** → `contact@silverpulse.fr` → « Gérer le mot de passe » ;
2. Définir (ou noter) le mot de passe de la boîte. Il servira uniquement au formulaire.

### 2. Importer le site dans Vercel

1. Créer un compte / se connecter sur [vercel.com](https://vercel.com) ;
2. Créer un dépôt **GitHub** contenant les fichiers du package (tout le contenu, pas le dossier), puis dans Vercel : **Add New → Project → Import** du dépôt ;
   - ou, en ligne de commande : installer [Vercel CLI](https://vercel.com/docs/cli), puis `vercel` depuis le dossier du site ;
3. Vercel détecte automatiquement le site statique et la fonction `/api/contact` — **aucune configuration à saisir**.

### 3. Configurer les variables d'environnement (Vercel → Settings → Environment Variables)

| Variable | Valeur |
|---|---|
| `SMTP_USER` | `contact@silverpulse.fr` |
| `SMTP_PASS` | le mot de passe de la boîte (étape 1) |
| `SMTP_HOST` | `ssl0.ovh.net` (facultatif, valeur par défaut) |
| `SMTP_PORT` | `465` (facultatif, valeur par défaut) |
| `MAIL_TO` | `contact@silverpulse.fr` (facultatif, valeur par défaut) |

Puis **Redeploy** pour prendre en compte les variables.

### 4. Domaine silverpulse.fr

Dans Vercel : **Settings → Domains → Add** → saisir `silverpulse.fr` (et `www`). Vercel indique les enregistrements DNS à créer dans la zone OVH :
- `A` : `76.76.21.21` sur `@` ;
- `CNAME` : `cname.vercel-dns.com` sur `www`.
(A priori, laisser OVH gérer le reste : e-mails MX et DNS existants ne sont pas touchés, seuls A/CNAME/www sont modifiés.)

### 5. Test

1. Ouvrir `https://silverpulse.fr#contact` ;
2. Remplir et envoyer le formulaire → bandeau « Merci ! Votre message a bien été envoyé » ;
3. Vérifier la boîte `contact@silverpulse.fr` (et les indésirables la première fois).

---

## Option B — Hébergement OVH mutualisé (alternative la plus simple)

Si vous préférez tout garder chez OVH (hébergement déjà payé, PHP disponible, boîte e-mail locale) :
1. Transférer tous les fichiers dans le dossier `www/` en FTP (FileZilla ou gestionnaire OVH), **sauf** `api/` et `package.json` (inutiles chez OVH) ;
2. Dans `index.html`, remplacer `action="api/contact"` par `action="contact.php"` ;
3. Dans les mentions légales (section 3), remplacer l'hébergeur Vercel par : « OVH SAS, 2 rue Kellermann, 59100 Roubaix, France » ;
4. Aucune variable d'environnement : `contact.php` fonctionne tel quel (fonction `mail()` OVH).

---

## Ce qui est intégré

1. **Formulaire de contact → contact@silverpulse.fr** et **demande de nouveau code d'accès extranet → contact@silverpulse.fr** (section Extranet du site : nom, téléphone et e-mail du copropriétaire ; l'objet « Demande de nouveau code d'accès extranet » permet à l'assistant qui relève la boîte de traiter ces demandes en priorité). Validation serveur, consentement RGPD (formulaire de contact), anti-spam (champ leurre, délai minimal de remplissage, assainissement, destinations codées en dur côté serveur). Bandeaux de succès/erreur après envoi.
2. **Lien extranet** : bouton « Espace copropriétaires » (en-tête, section Extranet, pied de page) vers **https://estale.app**, porte de connexion de l'extranet Estale.
3. **Mentions légales complètes** : SAS Silver Pulse (capital 20 000 €, 165 rue d'Alésia, 75014 Paris, RCS Paris 802 940 064), carte CPI 7501 2016 000 014 704 (CCI Paris Île-de-France, valable jusqu'au 28/02/2027), garantie financière Galian SMABTP, RCP MMA contrat n° 120 137 405.
4. **Photographies générées par IA** dans l'esprit « petite copropriété parisienne » (façade, escalier), libres de tout droit tiers, hébergées localement avec le site (aucune dépendance à un CDN externe).

## Maintenance

Quasi nulle :
- pas de CMS, pas de base de données, pas de cron ;
- site 100 % statique + une petite fonction d'envoi ;
- pour modifier un texte : éditer directement `index.html` (sections commentées) et redéployer (push GitHub → Vercel redéploie tout seul).

## Dépannage rapide

| Symptôme | Cause probable | Solution |
|---|---|---|
| Le formulaire affiche toujours une erreur | Variables SMTP absentes dans Vercel | Settings → Environment Variables, puis Redeploy |
| E-mails dans les indésirables | Premier envoi / expéditeur inconnu | Marquer comme légitime ; vérifier SPF/DKIM dans OVH |
| Formulaire en erreur 404 (hébergement OVH) | L'action pointe vers `api/contact` | Remplacer par `action="contact.php"` (option B) |
| Le site ne répond pas sur silverpulse.fr | DNS pas encore propagé | Attendre 1 à 24 h après la modification de la zone OVH |
