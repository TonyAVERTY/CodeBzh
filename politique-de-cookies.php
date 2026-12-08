<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8" />
  <link rel="icon" type="image/svg+xml" href="/favicon.svg" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Politique de cookies — CodeBzh</title>
  <meta name="description" content="Politique de cookies du site CodeBzh : quels cookies sont utilisés, leur rôle et comment les gérer." />
  <meta name="robots" content="index, follow" />
  <link rel="canonical" href="https://codebzh.fr/politique-de-cookies" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="/style.css" />
  <link rel="manifest" href="/site.webmanifest" />
</head>
<body class="legal-page">

  <div class="legal-orb legal-orb-1" aria-hidden="true"></div>
  <div class="legal-orb legal-orb-2" aria-hidden="true"></div>
  <div class="legal-topbar" aria-hidden="true"></div>

  <header class="legal-header">
    <div class="legal-header__inner">
      <a href="/" class="logo" aria-label="CodeBzh — retour à l'accueil">
        <svg viewBox="0 0 44 48" width="28" height="30" aria-hidden="true">
          <defs>
            <linearGradient id="lg-ck" x1="0" y1="1" x2="1" y2="0" gradientUnits="objectBoundingBox">
              <stop offset="0%" stop-color="#541388"/>
              <stop offset="50%" stop-color="#D90368"/>
              <stop offset="100%" stop-color="#FFD400"/>
            </linearGradient>
          </defs>
          <path d="M3,0 L22,0 Q37,0 37,10 Q37,20 26,22 Q40,24 40,35 Q40,48 22,48 L3,48 Z" fill="url(#lg-ck)"/>
          <path d="M10,8 L10,36 L15,30 L18,38 L21.5,36 L18.5,28 L28,28 Z" fill="rgba(20,5,35,0.82)"/>
        </svg>
        <span class="logo__text">CodeBzh</span>
      </a>
      <a href="/" class="legal-back">
        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M10 3L5 8l5 5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Retour à l'accueil
      </a>
    </div>
  </header>

  <main class="legal-main" id="main-content">

    <h1 class="legal-title">Politique de cookies</h1>
    <span class="legal-updated">Dernière mise à jour : <?= date('d/m/Y') ?></span>

    <div class="legal-section">
      <h2>1. Qu'est-ce qu'un cookie ?</h2>
      <p>Un cookie est un petit fichier texte déposé sur votre terminal (ordinateur, tablette, smartphone) lors de la visite d'un site web. Il permet au site de mémoriser certaines informations relatives à votre navigation afin de vous offrir une expérience cohérente lors de vos prochaines visites.</p>
    </div>

    <div class="legal-section">
      <h2>2. Cookies utilisés sur codebzh.fr</h2>

      <table class="cookie-table" aria-label="Liste des cookies utilisés sur codebzh.fr">
        <thead>
          <tr>
            <th>Nom</th>
            <th>Type</th>
            <th>Finalité</th>
            <th>Durée</th>
            <th>Tiers ?</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><code>PHPSESSID</code></td>
            <td><span class="cookie-essential">Essentiel</span></td>
            <td>Gestion de la session PHP (authentification espace client, jeton CSRF de sécurité). Strictement nécessaire au fonctionnement du site.</td>
            <td>Session (supprimé à la fermeture du navigateur)</td>
            <td>Non</td>
          </tr>
          <tr>
            <td>Polices de caractères (requête HTTP)</td>
            <td><span class="cookie-functional">Fonctionnel</span></td>
            <td>Le site charge les polices <em>Plus Jakarta Sans</em> depuis les serveurs de Google Fonts (fonts.googleapis.com). Aucun cookie n'est déposé, mais une requête HTTP est envoyée à Google, pouvant impliquer le transfert de votre adresse IP.</td>
            <td>Non applicable (requête HTTP, pas de cookie)</td>
            <td>Google Inc. (USA)</td>
          </tr>
        </tbody>
      </table>

      <p><strong>Ce site n'utilise pas :</strong></p>
      <ul>
        <li>Google Analytics ni aucun autre outil de tracking publicitaire</li>
        <li>Pixels de réseaux sociaux (Facebook, LinkedIn, Twitter, etc.)</li>
        <li>Cookies de remarketing ou de ciblage publicitaire</li>
        <li>Chatbots ou outils de support tiers</li>
      </ul>
    </div>

    <div class="legal-section">
      <h2>3. Mesures d'audience (statistiques internes)</h2>
      <p>Le site collecte des statistiques de fréquentation via un système de première partie (directement sur nos serveurs). Ces mesures sont effectuées <strong>sans cookie</strong> et sans traçabilité individuelle :</p>
      <ul>
        <li>L'adresse IP est hachée de manière irréversible (SHA-256 + sel unique) avant stockage</li>
        <li>Aucune donnée permettant d'identifier une personne physique n'est conservée</li>
        <li>Les données ne sont pas transmises à des tiers</li>
      </ul>
      <p>Conformément aux <a href="https://www.cnil.fr/fr/cookies-et-autres-traceurs/regles/cookies-solutions-pour-les-outils-de-mesure-daudience" rel="noopener noreferrer" target="_blank">recommandations de la CNIL</a> sur les outils de mesure d'audience exemptés de consentement, cette collecte ne nécessite pas votre accord préalable.</p>
    </div>

    <div class="legal-section">
      <h2>4. Cookie de session (PHPSESSID)</h2>
      <p>Le cookie <code>PHPSESSID</code> est un cookie technique strictement nécessaire au fonctionnement de l'espace client et à la sécurité du formulaire de contact (protection CSRF). Il ne peut pas être refusé si vous souhaitez utiliser ces fonctionnalités.</p>
      <p>Ce cookie est déposé uniquement lors d'une interaction avec le formulaire de contact ou lors de la connexion à votre espace client. Il est supprimé à la fermeture de votre navigateur.</p>
    </div>

    <div class="legal-section">
      <h2>5. Gérer vos cookies</h2>
      <p>Vous pouvez à tout moment gérer, bloquer ou supprimer les cookies via les paramètres de votre navigateur :</p>
      <ul>
        <li><a href="https://support.google.com/chrome/answer/95647" rel="noopener noreferrer" target="_blank">Google Chrome</a></li>
        <li><a href="https://support.mozilla.org/fr/kb/activer-desactiver-cookies-preferences" rel="noopener noreferrer" target="_blank">Mozilla Firefox</a></li>
        <li><a href="https://support.apple.com/fr-fr/guide/safari/sfri11471/mac" rel="noopener noreferrer" target="_blank">Safari</a></li>
        <li><a href="https://support.microsoft.com/fr-fr/topic/supprimer-et-g%C3%A9rer-les-cookies-168dab11-0753-043d-7c16-ede5947fc64d" rel="noopener noreferrer" target="_blank">Microsoft Edge</a></li>
      </ul>
      <p>Attention : la suppression ou le blocage des cookies essentiels peut perturber le fonctionnement de votre espace client.</p>
    </div>

    <div class="legal-section">
      <h2>6. Contact</h2>
      <p>Pour toute question concernant l'utilisation des cookies sur ce site, contactez-nous à : <a href="mailto:contact@codebzh.fr">contact@codebzh.fr</a></p>
    </div>

  </main>

  <footer class="legal-footer" role="contentinfo">
    &copy; <?= date('Y') ?> CodeBzh &mdash; Tony Averty
    <nav aria-label="Liens légaux">
      <a href="/mentions-legales">Mentions légales</a>
      <a href="/politique-de-confidentialite">Confidentialité</a>
      <a href="/politique-de-cookies">Cookies</a>
      <a href="/cgu">CGU</a>
      <a href="/cgv">CGV</a>
    </nav>
  </footer>

</body>
</html>
