<?php
// Direct Gmail SMTP TLS mailer for EVRMS notifications.

function smtp_expect($fp, array $codes): string {
    $resp = '';
    while (($line = fgets($fp, 515)) !== false) {
        $resp .= $line;
        if (isset($line[3]) && $line[3] === ' ') break;
    }
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $codes, true)) {
        throw new RuntimeException("SMTP Error ($code): " . trim($resp));
    }
    return $resp;
}

function smtp_cmd($fp, string $cmd, array $codes): string {
    fwrite($fp, $cmd . "\r\n");
    return smtp_expect($fp, $codes);
}

/**
 * Send an HTML email through Gmail SMTP (ssl://smtp.gmail.com:465).
 * @return array{0:bool,1:?string} [success, errorMessage]
 */
function send_gmail_notification(string $toEmail, string $subject, string $bodyText, ?string $linkPath = null): array {
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Recipient does not have a valid email address: ' . $toEmail];
    }
    $s = site_settings();
    $smtpUser = trim((string)($s['smtp_email'] ?? ''));
    $smtpPass = preg_replace('/\s+/', '', (string)($s['smtp_app_password'] ?? ''));
    $fromName = trim((string)($s['smtp_from_name'] ?? 'GRACE PORTAL- EVRMS (UCN Extension)'));

    if ($smtpUser === '' || $smtpPass === '') {
        return [false, 'Gmail SMTP is not configured yet. Configure it in Admin -> Notifications & Email.'];
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $reqHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
    $isLocal = ($reqHost === '' || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $reqHost));
    $cfgSiteUrl = rtrim(trim((string)($s['site_url'] ?? '')), '/');

    if (!$isLocal) {
        $baseUrl = ($isHttps ? 'https://' : 'http://') . $reqHost;
    } elseif ($cfgSiteUrl !== '' && preg_match('#^https?://#i', $cfgSiteUrl)) {
        $baseUrl = $cfgSiteUrl;
    } else {
        $baseUrl = 'http://ucngraceportal.rf.gd';
    }

    if ($linkPath && preg_match('#^https?://#i', $linkPath)) {
        $fullUrl = $linkPath;
    } else {
        $relPath = $linkPath ? ('/' . ltrim($linkPath, '/')) : '/';
        $fullUrl = $baseUrl . $relPath;
    }

    $safeTitle = e($subject);
    $safeBody = nl2br(e($bodyText));
    $safeUrl = e($fullUrl);

    $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#F4F6FB;font-family:'Segoe UI',Arial,sans-serif;color:#1F2937">
  <div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E4E7EF;border-radius:14px;overflow:hidden;box-shadow:0 4px 16px rgba(45,3,11,0.08)">
    <div style="background:#4A0714;color:#FFFFFF;padding:20px 24px;border-bottom:4px solid #E5A93C">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#F4C45E;font-weight:700">University of Camarines Norte &bull; Extension Office</div>
      <div style="font-size:19px;font-weight:800;margin-top:4px;color:#FFFFFF">GRACE PORTAL</div>
      <div style="font-size:12px;color:#FDE68A;margin-top:2px">Extension Volunteer Registration for Students and Non-Teaching Personnel</div>
    </div>
    <div style="padding:26px 24px">
      <h2 style="margin:0 0 12px;color:#5D0B1B;font-size:19px">{$safeTitle}</h2>
      <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#374151">{$safeBody}</p>
      <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:22px 0 14px">
        <tr>
          <td bgcolor="#5D0B1B" style="border-radius:8px">
            <a href="{$safeUrl}" target="_blank" rel="noopener noreferrer" style="display:inline-block;padding:12px 24px;font-family:'Segoe UI',Arial,sans-serif;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:8px">Open GRACE PORTAL &rarr;</a>
          </td>
        </tr>
      </table>
      <p style="margin:0;font-size:12px;color:#6B7280;word-break:break-all">
        Direct link: <a href="{$safeUrl}" target="_blank" rel="noopener noreferrer" style="color:#5D0B1B;text-decoration:underline">{$safeUrl}</a>
      </p>
    </div>
    <div style="background:#FAFBFD;border-top:1px solid #E4E7EF;padding:14px 24px;font-size:12px;color:#6B7280;text-align:center">
      Official Notification from GRACE PORTAL: Extension Volunteer Registration for Students and Non-Teaching Personnel (University of Camarines Norte).
    </div>
  </div>
</body>
</html>
HTML;

    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ],
    ]);

    // Try Port 587 (STARTTLS — works on InfinityFree & XAMPP) first, fallback to Port 465 (SSL)
    $attempts = [
        ['host' => 'tcp://smtp.gmail.com:587', 'starttls' => true],
        ['host' => 'ssl://smtp.gmail.com:465', 'starttls' => false],
    ];
    $lastErr = 'Unable to connect to Gmail SMTP.';

    foreach ($attempts as $att) {
        $errNo = 0; $errStr = '';
        $fp = @stream_socket_client($att['host'], $errNo, $errStr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            $lastErr = "Connection failed on {$att['host']} ($errNo): $errStr";
            continue;
        }
        stream_set_timeout($fp, 12);

        try {
            smtp_expect($fp, [220]);
            smtp_cmd($fp, 'EHLO localhost', [250]);
            if ($att['starttls']) {
                smtp_cmd($fp, 'STARTTLS', [220]);
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('STARTTLS handshake failed on port 587.');
                }
                smtp_cmd($fp, 'EHLO localhost', [250]);
            }
            smtp_cmd($fp, 'AUTH LOGIN', [334]);
            smtp_cmd($fp, base64_encode($smtpUser), [334]);
            smtp_cmd($fp, base64_encode($smtpPass), [235]);
            smtp_cmd($fp, 'MAIL FROM:<' . $smtpUser . '>', [250]);
            smtp_cmd($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
            smtp_cmd($fp, 'DATA', [354]);

            $encodedSubj = '=?UTF-8?B?' . base64_encode('[GRACE PORTAL] ' . $subject) . '?=';
            $encodedFrom = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $encodedFrom . ' <' . $smtpUser . '>',
                'To: <' . $toEmail . '>',
                'Subject: ' . $encodedSubj,
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: base64',
            ];
            $msg = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($html)) . "\r\n.";
            smtp_cmd($fp, $msg, [250]);
            @fwrite($fp, "QUIT\r\n");
            fclose($fp);
            return [true, null];
        } catch (Throwable $e) {
            @fclose($fp);
            $lastErr = $e->getMessage();
        }
    }
    return [false, $lastErr];
}
