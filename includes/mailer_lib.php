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

    $host = !empty($_SERVER['HTTP_HOST']) ? ((isset($_SERVER['HTTPS']) ? 'https://' : 'http://') . $_SERVER['HTTP_HOST']) : 'http://localhost:8000';
    $fullUrl = $linkPath ? ($host . $linkPath) : $host;

    $safeTitle = e($subject);
    $safeBody = nl2br(e($bodyText));
    $safeUrl = e($fullUrl);

    $html = <<<HTML
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px;background:#F4F6FB;font-family:'Segoe UI',Arial,sans-serif;color:#1F2937">
  <div style="max-width:600px;margin:0 auto;background:#FFFFFF;border:1px solid #E4E7EF;border-radius:14px;overflow:hidden;box-shadow:0 4px 16px rgba(45,3,11,0.08)">
    <div style="background:linear-gradient(135deg,#2D030B 0%,#5D0B1B 100%);color:#FFFFFF;padding:20px 24px;border-bottom:4px solid #E5A93C">
      <div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#F4C45E;font-weight:700">University of Camarines Norte &bull; Extension Office</div>
      <div style="font-size:20px;font-weight:800;margin-top:4px">GRACE PORTAL- EVRMS</div>
    </div>
    <div style="padding:26px 24px">
      <h2 style="margin:0 0 12px;color:#5D0B1B;font-size:19px">{$safeTitle}</h2>
      <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#374151">{$safeBody}</p>
      <div style="margin:24px 0 10px">
        <a href="{$safeUrl}" style="display:inline-block;background:#5D0B1B;color:#FFFFFF;text-decoration:none;font-weight:700;font-size:14px;padding:11px 22px;border-radius:8px">Open GRACE PORTAL- EVRMS &rarr;</a>
      </div>
    </div>
    <div style="background:#FAFBFD;border-top:1px solid #E4E7EF;padding:14px 24px;font-size:12px;color:#6B7280;text-align:center">
      Official Notification from GRACE PORTAL- EVRMS (University of Camarines Norte Extension Services Office).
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

    $errNo = 0; $errStr = '';
    $fp = @stream_socket_client('ssl://smtp.gmail.com:465', $errNo, $errStr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return [false, "Connection failed ($errNo): $errStr"];
    }
    stream_set_timeout($fp, 12);

    try {
        smtp_expect($fp, [220]);
        smtp_cmd($fp, 'EHLO localhost', [250]);
        smtp_cmd($fp, 'AUTH LOGIN', [334]);
        smtp_cmd($fp, base64_encode($smtpUser), [334]);
        smtp_cmd($fp, base64_encode($smtpPass), [235]);
        smtp_cmd($fp, 'MAIL FROM:<' . $smtpUser . '>', [250]);
        smtp_cmd($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);

        $encodedSubj = '=?UTF-8?B?' . base64_encode('[GRACE PORTAL- EVRMS] ' . $subject) . '?=';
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
        return [false, $e->getMessage()];
    }
}
