<?php
/**
 * CodeBzh — Envoi d'e-mails
 * Utilise SMTP via socket si SMTP_HOST/USER/PASS sont configurés,
 * sinon repli sur mail() natif PHP.
 */

declare(strict_types=1);

/* ============================================================
   SMTP via socket (port 465 = SSL direct, port 587 = STARTTLS)
   ============================================================ */
function sendEmailSmtp(
    string $fromEmail,
    string $fromName,
    string $to,
    string $subject,
    string $htmlBody
): bool {
    $host   = $_ENV['SMTP_HOST'] ?? 'localhost';
    $port   = (int)($_ENV['SMTP_PORT'] ?? 587);
    $user   = $_ENV['SMTP_USER'] ?? '';
    $pass   = $_ENV['SMTP_PASS'] ?? '';

    // Port 465 = SSL natif, 587 = STARTTLS
    $useSSL = ($port === 465);
    $prefix = $useSSL ? 'ssl://' : '';

    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
            'allow_self_signed' => false,
        ],
    ]);

    $socket = @stream_socket_client(
        "{$prefix}{$host}:{$port}",
        $errno,
        $errstr,
        15,
        STREAM_CLIENT_CONNECT,
        $ctx
    );

    if (!$socket) {
        error_log("SMTP connect failed → {$host}:{$port} — {$errstr} ({$errno})");
        return false;
    }

    stream_set_timeout($socket, 10);

    // Lire le greeting
    $line = fgets($socket, 512);
    if (!str_starts_with(trim((string)$line), '220')) {
        fclose($socket);
        error_log('SMTP unexpected greeting: ' . $line);
        return false;
    }

    $domain = parse_url(defined('APP_URL') ? APP_URL : 'codebzh.fr', PHP_URL_HOST) ?: 'codebzh.fr';

    // EHLO
    $resp = smtpCmd($socket, "EHLO {$domain}");
    if (!$resp) { fclose($socket); return false; }

    // STARTTLS (seulement si port 587)
    if (!$useSSL) {
        $tls = smtpCmd($socket, 'STARTTLS');
        if (!str_starts_with(trim($tls), '220')) {
            fclose($socket);
            error_log('SMTP STARTTLS failed: ' . $tls);
            return false;
        }
        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            fclose($socket);
            error_log('SMTP TLS handshake failed');
            return false;
        }
        smtpCmd($socket, "EHLO {$domain}");
    }

    // AUTH LOGIN
    if ($user !== '' && $pass !== '') {
        fwrite($socket, "AUTH LOGIN\r\n");
        fgets($socket, 512); // 334 VXNlcm5hbWU6
        fwrite($socket, base64_encode($user) . "\r\n");
        fgets($socket, 512); // 334 UGFzc3dvcmQ6
        fwrite($socket, base64_encode($pass) . "\r\n");
        $auth = fgets($socket, 512);
        if (!str_starts_with(trim((string)$auth), '235')) {
            fclose($socket);
            error_log('SMTP AUTH failed: ' . $auth);
            return false;
        }
    }

    // MAIL FROM
    $mf = smtpCmd($socket, "MAIL FROM:<{$fromEmail}>");
    if (!str_starts_with(trim($mf), '250')) {
        fclose($socket);
        error_log('SMTP MAIL FROM failed: ' . $mf);
        return false;
    }

    // RCPT TO
    $rt = smtpCmd($socket, "RCPT TO:<{$to}>");
    if (!str_starts_with(trim($rt), '250')) {
        fclose($socket);
        error_log('SMTP RCPT TO failed: ' . $rt);
        return false;
    }

    // DATA
    fwrite($socket, "DATA\r\n");
    $dt = fgets($socket, 512);
    if (!str_starts_with(trim((string)$dt), '354')) {
        fclose($socket);
        error_log('SMTP DATA init failed: ' . $dt);
        return false;
    }

    // Construction du message
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedFrom    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $boundary       = 'CB_' . md5(uniqid('', true));
    $textBody       = strip_tags(str_replace(
        ['<br>', '<br/>', '<br />', '</p>', '</div>'],
        "\n",
        $htmlBody
    ));
    $textBody = preg_replace('/\n{3,}/', "\n\n", (string)$textBody) ?? $textBody;

    $msg  = 'Date: ' . date('r') . "\r\n";
    $msg .= "From: {$encodedFrom} <{$fromEmail}>\r\n";
    $msg .= "To: <{$to}>\r\n";
    $msg .= "Subject: {$encodedSubject}\r\n";
    $msg .= "MIME-Version: 1.0\r\n";
    $msg .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
    $msg .= "\r\n";

    // Partie text/plain
    $msg .= "--{$boundary}\r\n";
    $msg .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $msg .= chunk_split(base64_encode($textBody)) . "\r\n";

    // Partie text/html
    $msg .= "--{$boundary}\r\n";
    $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
    $msg .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $msg .= chunk_split(base64_encode($htmlBody)) . "\r\n";

    $msg .= "--{$boundary}--\r\n";
    $msg .= ".\r\n"; // Fin DATA

    fwrite($socket, $msg);
    $sent = fgets($socket, 512);

    fwrite($socket, "QUIT\r\n");
    fclose($socket);

    $ok = str_starts_with(trim((string)$sent), '250');
    if (!$ok) {
        error_log('SMTP send failed: ' . $sent);
    }
    return $ok;
}

/**
 * Envoie une commande SMTP et retourne la réponse sur une ligne.
 * (lit jusqu'à la ligne sans tiret après le code = fin de réponse multi-lignes)
 */
function smtpCmd(mixed $socket, string $cmd): string
{
    fwrite($socket, $cmd . "\r\n");
    $response = '';
    while ($line = fgets($socket, 512)) {
        $response = $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    return $response;
}

/* ============================================================
   Fonction principale : SMTP si configuré, sinon mail() natif
   ============================================================ */
function sendEmail(string $to, string $toName, string $subject, string $htmlBody): bool
{
    $fromEmail = $_ENV['SMTP_FROM']      ?? 'contact@codebzh.fr';
    $fromName  = $_ENV['SMTP_FROM_NAME'] ?? 'CodeBzh';
    $smtpHost  = $_ENV['SMTP_HOST']      ?? '';
    $smtpUser  = $_ENV['SMTP_USER']      ?? '';
    $smtpPass  = $_ENV['SMTP_PASS']      ?? '';

    // ── SMTP via socket si les identifiants sont configurés ──────────────────
    if ($smtpHost !== '' && $smtpUser !== '' && $smtpPass !== '') {
        $result = sendEmailSmtp($fromEmail, $fromName, $to, $subject, $htmlBody);
        if (!$result) {
            error_log("sendEmailSmtp failed → to:{$to} subject:{$subject}");
        }
        return $result;
    }

    // ── Repli : mail() natif PHP ──────────────────────────────────────────────
    $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $encodedSubject  = '=?UTF-8?B?' . base64_encode($subject)  . '?=';

    $textBody = strip_tags(str_replace(
        ['<br>', '<br/>', '<br />', '</p>', '</div>'],
        "\n",
        $htmlBody
    ));
    $textBody = preg_replace('/\n{3,}/', "\n\n", (string)$textBody) ?? $textBody;

    $boundary = 'CB_' . md5(uniqid((string)time(), true));

    $headers  = "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/alternative; boundary=\"{$boundary}\"\r\n";
    $headers .= "From: {$encodedFromName} <{$fromEmail}>\r\n";
    $headers .= "Reply-To: {$fromEmail}\r\n";
    $headers .= "X-Mailer: PHP/" . PHP_VERSION . "\r\n";

    $body  = "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($textBody)) . "\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($htmlBody)) . "\r\n";
    $body .= "--{$boundary}--";

    $result = @mail($to, $encodedSubject, $body, $headers);
    if (!$result) {
        error_log("mail() failed → to:{$to} subject:{$subject}");
    }
    return $result;
}

/* ============================================================
   Helpers de mise en forme inline
   Toutes les fonctions retournent du HTML avec styles inline
   pour une compatibilité maximale avec les clients mail
   (Gmail, Outlook, Apple Mail, etc.)
   ============================================================ */

/** Titre principal du corps de l'e-mail */
function _emailH2(string $text): string
{
    return '<h2 style="margin:0 0 6px;font-family:\'Plus Jakarta Sans\',Arial,Helvetica,sans-serif;'
         . 'font-size:23px;font-weight:800;color:#0b0917;letter-spacing:-0.025em;line-height:1.2;">'
         . $text . '</h2>';
}

/** Sous-titre coloré (label de section) */
function _emailLabel(string $text, string $color = '#e11d48'): string
{
    return '<p style="margin:0 0 20px;font-family:\'Plus Jakarta Sans\',Arial,Helvetica,sans-serif;'
         . "font-size:12px;font-weight:700;color:{$color};text-transform:uppercase;letter-spacing:0.1em;\">"
         . $text . '</p>';
}

/** Paragraphe standard */
function _emailP(string $text, string $extraStyle = ''): string
{
    return '<p style="margin:0 0 16px;font-family:\'Plus Jakarta Sans\',Arial,Helvetica,sans-serif;'
         . 'font-size:15px;color:#374151;line-height:1.7;' . $extraStyle . '">'
         . $text . '</p>';
}

/** Séparateur fin */
function _emailDivider(): string
{
    return '<div style="height:1px;background:#e4e2ef;margin:28px 0;"></div>';
}

/**
 * Bouton CTA (table-based pour Outlook).
 * @param string $href URL de destination
 * @param string $label Texte du bouton
 * @param string $bg Couleur de fond (#e11d48 = rose par défaut comme sur le site)
 */
function _emailBtn(string $href, string $label, string $bg = '#e11d48'): string
{
    return <<<HTML
<table cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:8px 0 24px;">
  <tr>
    <td style="background:{$bg};border-radius:12px;mso-padding-alt:0;">
      <!--[if mso]><i style="letter-spacing:28px;mso-font-width:-100%;mso-text-raise:30pt">&nbsp;</i><![endif]-->
      <a href="{$href}"
         style="display:inline-block;padding:14px 28px;color:#ffffff;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;font-size:15px;font-weight:700;text-decoration:none;letter-spacing:0.01em;white-space:nowrap;border-radius:12px;"
         target="_blank">
        {$label}&nbsp;&rarr;
      </a>
      <!--[if mso]><i style="letter-spacing:28px;mso-font-width:-100%">&nbsp;</i><![endif]-->
    </td>
  </tr>
</table>
HTML;
}

/**
 * Bloc d'informations (identifiants, résumé…)
 * @param array<array{label:string,value:string}> $rows
 * @param string $accentColor Couleur du bord gauche
 * @param string $bg Couleur de fond
 */
function _emailInfoBox(array $rows, string $accentColor = '#7c3aed', string $bg = '#f5f4fb'): string
{
    $cells = '';
    $last  = count($rows) - 1;
    foreach ($rows as $i => $row) {
        $mb = ($i < $last) ? 'margin-bottom:16px;' : '';
        $cells .= '<p style="margin:0 0 3px;font-family:\'Plus Jakarta Sans\',Arial,Helvetica,sans-serif;'
                . 'font-size:11px;color:#6b6887;text-transform:uppercase;letter-spacing:0.1em;font-weight:700;">'
                . htmlspecialchars($row['label'], ENT_QUOTES, 'UTF-8') . '</p>';
        $cells .= '<p style="' . $mb . 'font-size:17px;font-weight:700;color:#0b0917;'
                . 'font-family:\'Courier New\',Courier,monospace;line-height:1.3;">'
                . htmlspecialchars($row['value'], ENT_QUOTES, 'UTF-8') . '</p>';
    }

    return <<<HTML
<table cellpadding="0" cellspacing="0" border="0" width="100%" role="presentation" style="margin:24px 0;">
  <tr>
    <td style="background:{$bg};border-left:4px solid {$accentColor};border-radius:0 12px 12px 0;padding:22px 24px;">
      {$cells}
    </td>
  </tr>
</table>
HTML;
}

/**
 * Bloc de citation / aperçu de message
 */
function _emailQuote(string $text, string $accentColor = '#e11d48', string $bg = '#fff5f7'): string
{
    $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    return <<<HTML
<table cellpadding="0" cellspacing="0" border="0" width="100%" role="presentation" style="margin:24px 0;">
  <tr>
    <td style="background:{$bg};border-left:4px solid {$accentColor};border-radius:0 12px 12px 0;padding:20px 24px;">
      <p style="margin:0;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;font-size:14px;
                color:#4a1428;font-style:italic;line-height:1.7;">&laquo;&nbsp;{$safe}&nbsp;&raquo;</p>
    </td>
  </tr>
</table>
HTML;
}

/**
 * Ligne de réassurance avec icône check (SVG inline)
 */
function _emailCheck(string $text): string
{
    $check = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 14 14" fill="none" style="display:inline-block;vertical-align:middle;margin-right:8px;flex-shrink:0;">'
           . '<path d="M2 7l3.5 3.5L12 4" stroke="#f59e0b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>'
           . '</svg>';

    return '<p style="margin:0 0 10px;font-family:\'Plus Jakarta Sans\',Arial,Helvetica,sans-serif;'
         . 'font-size:14px;color:#374151;line-height:1.5;">'
         . $check
         . '<span style="vertical-align:middle;">' . $text . '</span></p>';
}

/* ============================================================
   Template HTML e-mail global — Design system CodeBzh
   Compatible : Gmail · Outlook · Apple Mail · Thunderbird · iOS
   ============================================================ */
function emailTemplate(string $title, string $content): string
{
    $appUrl = $_ENV['APP_URL'] ?? 'https://codebzh.fr';
    $year   = date('Y');

    // Preheader = titre tronqué pour l'aperçu dans la boîte de réception
    $preheader = htmlspecialchars($title . ' — CodeBzh, agence web à Rennes et en Bretagne', ENT_QUOTES, 'UTF-8');
    $titleSafe = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');

    return <<<HTML
<!DOCTYPE html>
<html lang="fr" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="x-apple-disable-message-reformatting">
  <title>{$titleSafe}</title>
  <!--[if mso]>
  <noscript><xml><o:OfficeDocumentSettings>
    <o:PixelsPerInch>96</o:PixelsPerInch>
  </o:OfficeDocumentSettings></xml></noscript>
  <![endif]-->
  <!-- Google Font — supporté par Gmail web, Apple Mail, Outlook.com -->
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');
    * { box-sizing: border-box; }
    body { margin: 0; padding: 0; background-color: #f5f4fb; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
    table { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
    img { border: 0; max-width: 100%; -ms-interpolation-mode: bicubic; }
    a { color: #7c3aed; }
    /* Preheader caché */
    .preheader { display: none !important; visibility: hidden; mso-hide: all; font-size: 1px; line-height: 1px; max-height: 0; max-width: 0; opacity: 0; overflow: hidden; }
    /* Responsive */
    @media only screen and (max-width: 620px) {
      .outer-td   { padding: 20px 8px !important; }
      .card-wrap  { width: 100% !important; border-radius: 0 !important; }
      .header-td,
      .body-td,
      .footer-td  { padding: 28px 20px !important; }
    }
  </style>
</head>
<body style="margin:0;padding:0;background-color:#f5f4fb;">

  <!-- Preheader texte (visible dans la liste des mails, pas dans le corps) -->
  <span class="preheader">{$preheader}</span>

  <!-- ════════════ OUTER WRAPPER ════════════ -->
  <table width="100%" cellpadding="0" cellspacing="0" border="0" role="presentation"
         style="background-color:#f5f4fb;">
    <tr>
      <td align="center" class="outer-td" style="padding:40px 16px;">

        <!-- ════ CARD ════ -->
        <table class="card-wrap" width="600" cellpadding="0" cellspacing="0" border="0" role="presentation"
               style="max-width:600px;width:100%;border-radius:18px;overflow:hidden;
                      box-shadow:0 8px 48px rgba(11,9,23,0.18);">

          <!-- ── HEADER ── -->
          <tr>
            <td class="header-td" align="center"
                style="background-color:#0b0917;padding:30px 40px;border-bottom:3px solid #7c3aed;">
              <table cellpadding="0" cellspacing="0" border="0" role="presentation" style="margin:0 auto;">
                <tr>
                  <!-- Logo mark (SVG inline — fallback : lettre "B" colorée) -->
                  <td style="vertical-align:middle;padding-right:10px;">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 44 48"
                         width="30" height="33" role="img" aria-label="CodeBzh">
                      <defs>
                        <linearGradient id="cbg" x1="0" y1="1" x2="1" y2="0">
                          <stop offset="0%"   stop-color="#541388"/>
                          <stop offset="50%"  stop-color="#D90368"/>
                          <stop offset="100%" stop-color="#FFD400"/>
                        </linearGradient>
                      </defs>
                      <path d="M3,0 L22,0 Q37,0 37,10 Q37,20 26,22 Q40,24 40,35 Q40,48 22,48 L3,48 Z"
                            fill="url(#cbg)"/>
                      <path d="M10,8 L10,36 L15,30 L18,38 L21.5,36 L18.5,28 L28,28 Z"
                            fill="rgba(20,5,35,0.82)"/>
                    </svg>
                  </td>
                  <!-- Logo text -->
                  <td style="vertical-align:middle;">
                    <span style="font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;
                                 font-size:22px;font-weight:800;color:#ffffff;
                                 letter-spacing:-0.03em;line-height:1;">CodeBzh</span>
                  </td>
                </tr>
              </table>
            </td>
          </tr>

          <!-- ── BODY ── -->
          <tr>
            <td class="body-td"
                style="background-color:#ffffff;padding:44px 48px;color:#0f0c1d;
                       font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;
                       font-size:15px;line-height:1.7;">
              {$content}
            </td>
          </tr>

          <!-- ── FOOTER ── -->
          <tr>
            <td class="footer-td" align="center"
                style="background-color:#0b0917;padding:24px 40px;border-top:1px solid #1c1838;">
              <p style="margin:0 0 6px;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;
                        font-size:13px;color:#6b6887;line-height:1.5;">
                <a href="{$appUrl}" style="color:#a78bfa;text-decoration:none;font-weight:600;">codebzh.fr</a>
                &nbsp;·&nbsp;Agence web à Rennes et en Bretagne
              </p>
              <p style="margin:0;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;
                        font-size:12px;color:#4a4766;line-height:1.5;">
                Si vous n'êtes pas à l'origine de cette demande, ignorez simplement cet e-mail.
                Conformément au RGPD, vous pouvez exercer vos droits sur vos données en contactant
                <a href="mailto:contact@codebzh.fr" style="color:#a78bfa;text-decoration:none;">contact@codebzh.fr</a>.
              </p>
            </td>
          </tr>

        </table>
        <!-- /CARD -->

        <!-- Below-card copyright -->
        <p style="margin:20px 0 0;font-family:'Plus Jakarta Sans',Arial,Helvetica,sans-serif;
                  font-size:12px;color:#9896b0;text-align:center;line-height:1.5;">
          &copy; {$year} CodeBzh &mdash; Tony Averty &middot; Rennes, Bretagne
        </p>

      </td>
    </tr>
  </table>
  <!-- /OUTER WRAPPER -->

</body>
</html>
HTML;
}

/* ============================================================
   E-mail de bienvenue client (identifiants)
   ============================================================ */
function emailWelcomeClient(string $to, string $prenom, string $username, string $password): bool
{
    $appUrl   = $_ENV['APP_URL'] ?? 'https://codebzh.fr';
    $loginUrl = $appUrl . '/client/login';
    $prenomSafe = htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8');

    $content  = _emailH2("Bienvenue, {$prenomSafe}&nbsp;!");
    $content .= _emailLabel('Votre espace client est prêt');

    $content .= _emailP(
        "Votre demande a bien été reçue par l'équipe CodeBzh. "
        . "Nous avons créé votre espace personnel pour suivre l'avancement de votre projet, "
        . "échanger avec nous et accéder à tous vos documents."
    );

    $content .= _emailInfoBox([
        ['label' => 'Identifiant',            'value' => $username],
        ['label' => 'Mot de passe temporaire', 'value' => $password],
    ]);

    $content .= _emailP('Connectez-vous dès maintenant pour accéder à votre espace :');
    $content .= _emailBtn($loginUrl, 'Accéder à mon espace client');

    $content .= _emailDivider();

    $content .= _emailCheck('Changez ce mot de passe dès votre première connexion');
    $content .= _emailCheck('Suivez l\'avancement de votre projet en temps réel');
    $content .= _emailCheck('Échangez directement avec nous via la messagerie');

    $content .= _emailDivider();

    $content .= _emailP(
        'Une question ? Répondez directement à cet e-mail ou utilisez '
        . 'la messagerie de votre espace client. Nous vous répondons rapidement.',
        'font-size:14px;color:#6b6887;'
    );

    return sendEmail(
        $to,
        $prenom,
        'Votre espace client CodeBzh — Identifiants de connexion',
        emailTemplate('Bienvenue sur votre espace client', $content)
    );
}

/* ============================================================
   E-mail de bienvenue membre d'équipe (admin / marketing)
   ============================================================ */
function emailWelcomeAdmin(string $to, string $prenom, string $username, string $password, string $role = 'developer'): bool
{
    $loginUrl   = 'https://codebzh.fr/admin/login';
    $prenomSafe = htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8');
    $roleLabel  = ($role === 'developer') ? 'Développeur' : 'Marketing';

    $content  = _emailH2("Bienvenue dans l'équipe, {$prenomSafe}&nbsp;!");
    $content .= _emailLabel("Accès administration — {$roleLabel}", '#f59e0b');

    $content .= _emailP(
        "Un compte d'accès à l'administration CodeBzh vient d'être créé pour vous. "
        . "Vous trouverez ci-dessous vos identifiants de connexion. "
        . "Gardez-les confidentiels et changez votre mot de passe dès la première connexion."
    );

    $content .= _emailInfoBox([
        ['label' => 'Identifiant',            'value' => $username],
        ['label' => 'Mot de passe temporaire', 'value' => $password],
        ['label' => 'Lien de connexion',       'value' => $loginUrl],
    ], '#f59e0b', '#fffbeb');

    $content .= _emailP('Connectez-vous à l\'interface d\'administration :');
    $content .= _emailBtn($loginUrl, 'Accéder à l\'administration', '#7c3aed');
    $content .= _emailP(
        'Ou copiez ce lien dans votre navigateur : '
        . '<a href="' . $loginUrl . '" style="color:#7c3aed;word-break:break-all;">' . $loginUrl . '</a>',
        'font-size:13px;color:#6b6887;'
    );

    $content .= _emailDivider();

    $content .= _emailCheck('Changez votre mot de passe dès la première connexion');
    $content .= _emailCheck('Ne partagez jamais vos identifiants');
    $content .= _emailCheck('En cas de problème, contactez le développeur principal');

    $content .= _emailDivider();

    $content .= _emailP(
        'Si vous n\'êtes pas à l\'origine de cette création de compte, '
        . 'contactez immédiatement l\'équipe technique.',
        'font-size:14px;color:#6b6887;'
    );

    return sendEmail(
        $to,
        $prenom,
        'Votre accès administration CodeBzh — Identifiants de connexion',
        emailTemplate('Accès administration CodeBzh', $content)
    );
}

/* ============================================================
   Notification nouveau message (client ou admin)
   ============================================================ */
function emailNotifNewMessage(string $to, string $prenom, string $senderName, string $preview): bool
{
    $appUrl      = $_ENV['APP_URL'] ?? 'https://codebzh.fr';
    $messagesUrl = $appUrl . '/client/messages';

    $previewClean = mb_substr($preview, 0, 160);
    if (mb_strlen($preview) > 160) {
        $previewClean .= '…';
    }

    $prenomSafe  = htmlspecialchars($prenom,     ENT_QUOTES, 'UTF-8');
    $senderSafe  = htmlspecialchars($senderName, ENT_QUOTES, 'UTF-8');

    $content  = _emailH2("Nouveau message de {$senderSafe}");
    $content .= _emailLabel('Messagerie espace client', '#7c3aed');

    $content .= _emailP("Bonjour {$prenomSafe},");
    $content .= _emailP(
        "Vous avez reçu un nouveau message de <strong style=\"color:#0b0917;\">{$senderSafe}</strong> "
        . "sur votre espace client CodeBzh."
    );

    $content .= _emailQuote($previewClean);

    $content .= _emailBtn($messagesUrl, 'Voir le message');

    $content .= _emailDivider();

    $content .= _emailP(
        'Vous pouvez répondre directement depuis votre espace client. '
        . 'Tous vos échanges et fichiers sont centralisés au même endroit.',
        'font-size:14px;color:#6b6887;'
    );

    return sendEmail(
        $to,
        $prenom,
        "Nouveau message de {$senderName} — CodeBzh",
        emailTemplate('Nouveau message', $content)
    );
}

/* ============================================================
   Notification interne à l'adresse admin
   ============================================================ */
function emailNotifAdmin(string $subject, string $htmlContent): bool
{
    $adminEmail = $_ENV['SMTP_FROM'] ?? 'contact@codebzh.fr';

    $content  = _emailH2(htmlspecialchars($subject, ENT_QUOTES, 'UTF-8'));
    $content .= _emailLabel('Notification interne — CodeBzh', '#7c3aed');
    $content .= _emailDivider();
    $content .= $htmlContent;

    return sendEmail(
        $adminEmail,
        'Équipe CodeBzh',
        $subject,
        emailTemplate($subject, $content)
    );
}

/* ============================================================
   E-mail de réinitialisation de mot de passe
   ============================================================ */
function emailResetPassword(string $to, string $prenom, string $resetUrl): bool
{
    $prenomSafe = htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8');

    $content  = _emailH2('Réinitialisez votre mot de passe');
    $content .= _emailLabel('Espace client — CodeBzh', '#7c3aed');

    $content .= _emailP("Bonjour {$prenomSafe},");
    $content .= _emailP(
        'Vous avez demandé à réinitialiser votre mot de passe. '
        . 'Cliquez sur le bouton ci-dessous pour choisir un nouveau mot de passe. '
        . 'Ce lien est <strong>valable 1 heure</strong> et ne peut être utilisé qu\'une seule fois.'
    );

    $content .= _emailBtn($resetUrl, 'Réinitialiser mon mot de passe', '#7c3aed');

    $content .= _emailDivider();

    $content .= _emailP(
        'Si vous n\'avez pas demandé cette réinitialisation, ignorez simplement cet e-mail — '
        . 'votre mot de passe reste inchangé et votre compte est en sécurité.',
        'font-size:14px;color:#6b6887;'
    );

    $content .= _emailP(
        'Pour des raisons de sécurité, ne transmettez jamais ce lien à quelqu\'un d\'autre.',
        'font-size:12px;color:#9ca3af;'
    );

    return sendEmail(
        $to,
        $prenom,
        'Réinitialisation de votre mot de passe — CodeBzh',
        emailTemplate('Réinitialisation de mot de passe', $content)
    );
}

/* ============================================================
   E-mail de réinitialisation de mot de passe — Espace admin
   ============================================================ */
function emailResetPasswordAdmin(string $to, string $prenom, string $resetUrl): bool
{
    $prenomSafe = htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8');

    $content  = _emailH2('Réinitialisez votre mot de passe');
    $content .= _emailLabel('Administration CodeBzh', '#f59e0b');

    $content .= _emailP("Bonjour {$prenomSafe},");
    $content .= _emailP(
        'Une demande de réinitialisation de mot de passe a été effectuée pour votre compte administrateur. '
        . 'Cliquez sur le bouton ci-dessous pour définir un nouveau mot de passe. '
        . 'Ce lien est <strong>valable 1 heure</strong> et ne peut être utilisé qu\'une seule fois.'
    );

    $content .= _emailBtn($resetUrl, 'Réinitialiser mon mot de passe', '#7c3aed');

    $content .= _emailDivider();

    $content .= _emailP(
        'Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail — '
        . 'votre mot de passe reste inchangé. Si vous pensez que votre compte est compromis, '
        . 'contactez immédiatement l\'équipe technique.',
        'font-size:14px;color:#6b6887;'
    );

    $content .= _emailP(
        'Pour des raisons de sécurité, ne transmettez jamais ce lien à une autre personne.',
        'font-size:12px;color:#9ca3af;'
    );

    return sendEmail(
        $to,
        $prenom,
        'Réinitialisation de votre mot de passe admin — CodeBzh',
        emailTemplate('Réinitialisation de mot de passe admin', $content)
    );
}

/* ============================================================
   Notification de nouvelle demande de contact (formulaire)
   ============================================================ */
function emailNotifContact(
    string $nom,
    string $email,
    string $telephone,
    string $service,
    string $message
): bool {
    $adminEmail  = $_ENV['SMTP_FROM'] ?? 'contact@codebzh.fr';
    $appUrl      = $_ENV['APP_URL']   ?? 'https://codebzh.fr';
    $clientsUrl  = $appUrl . '/admin/clients';

    $nomSafe     = htmlspecialchars($nom,       ENT_QUOTES, 'UTF-8');
    $emailSafe   = htmlspecialchars($email,     ENT_QUOTES, 'UTF-8');
    $telSafe     = htmlspecialchars($telephone, ENT_QUOTES, 'UTF-8');
    $serviceSafe = htmlspecialchars($service,   ENT_QUOTES, 'UTF-8');

    $content  = _emailH2('Nouvelle demande de contact');
    $content .= _emailLabel('Formulaire site web — CodeBzh', '#e11d48');
    $content .= _emailP("Un visiteur vient de soumettre une demande via le formulaire de contact.");

    $content .= _emailInfoBox([
        ['label' => 'Nom',      'value' => $nom],
        ['label' => 'E-mail',   'value' => $email],
        ['label' => 'Téléphone','value' => $telephone ?: 'Non renseigné'],
        ['label' => 'Service',  'value' => $service   ?: 'Non précisé'],
    ], '#e11d48', '#fff5f7');

    $content .= _emailQuote($message, '#7c3aed', '#f5f4fb');

    $content .= _emailBtn($clientsUrl, 'Voir dans le backoffice', '#7c3aed');

    $content .= _emailDivider();
    $content .= _emailP(
        "Pensez à répondre rapidement — les prospects qui reçoivent une réponse sous 24h convertissent 3× mieux.",
        'font-size:13px;color:#6b6887;'
    );

    return sendEmail(
        $adminEmail,
        'CodeBzh',
        "Nouvelle demande de contact — {$nom}",
        emailTemplate('Nouvelle demande de contact', $content)
    );
}
