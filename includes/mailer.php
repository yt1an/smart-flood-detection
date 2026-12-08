<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

/**
 * Helper to read an environment variable with a default fallback.
 */
function mail_env(string $key, string $default = ''): string
{
    $val = getenv($key);
    if ($val !== false) {
        return $val;
    }
    if (isset($_ENV[$key])) {
        return (string)$_ENV[$key];
    }
    return $default;
}

/**
 * Sends a flood alert email via configured MAIL_DRIVER ('smtp' or 'brevo_api').
 *
 * @return array{ok: bool, error: ?string}
 */
function send_flood_alert_email(
    string $toEmail,
    string $status,
    float $waterLevelM,
    string $deviceCode,
    string $recordedAt
): array {
    try {
        $toEmail = trim($toEmail);
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid recipient email address.'];
        }

        $driver      = strtolower(trim(mail_env('MAIL_DRIVER', 'smtp')));
        $fromAddress = trim(mail_env('MAIL_FROM_ADDRESS', 'noreply@floodcms.local'));
        $fromName    = trim(mail_env('MAIL_FROM_NAME', 'Smart Flood CMS'));

        if (!filter_var($fromAddress, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Invalid MAIL_FROM_ADDRESS in .env.'];
        }

        $statusUpper = strtoupper(trim($status));
        $subject = sprintf('[%s] Flood Alert: %.2f m on %s', $statusUpper, $waterLevelM, $deviceCode);

        $textBody = sprintf(
            "Smart Flood Detection and Early Warning System Alert\n\n" .
            "Status: %s\n" .
            "Water Level: %.2f m\n" .
            "Device: %s\n" .
            "Recorded At: %s\n\n" .
            "Please check the Flood CMS dashboard immediately.",
            $statusUpper,
            $waterLevelM,
            $deviceCode,
            $recordedAt
        );

        $badgeColor = $statusUpper === 'DANGER' ? '#ff3b30' : ($statusUpper === 'WARNING' ? '#f5a623' : '#38b84c');
        $htmlBody = sprintf(
            '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;border:1px solid #d7cef7;border-radius:12px;overflow:hidden;">' .
            '<div style="background:#26105c;color:#ffffff;padding:16px 20px;">' .
            '<h2 style="margin:0;font-size:18px;">Smart Flood Detection &amp; Early Warning System</h2>' .
            '</div>' .
            '<div style="padding:20px;background:#ffffff;color:#1c1936;">' .
            '<p style="margin:0 0 12px;">A flood threshold alert has been triggered:</p>' .
            '<p style="margin:0 0 14px;"><span style="display:inline-block;padding:5px 12px;border-radius:999px;background:%s;color:#ffffff;font-weight:bold;font-size:13px;">%s</span></p>' .
            '<table style="width:100%%;border-collapse:collapse;font-size:14px;">' .
            '<tr><td style="padding:6px 0;color:#5a5577;"><strong>Water Level:</strong></td><td style="padding:6px 0;">%.2f m</td></tr>' .
            '<tr><td style="padding:6px 0;color:#5a5577;"><strong>Device:</strong></td><td style="padding:6px 0;">%s</td></tr>' .
            '<tr><td style="padding:6px 0;color:#5a5577;"><strong>Recorded At:</strong></td><td style="padding:6px 0;">%s</td></tr>' .
            '</table>' .
            '</div></div>',
            $badgeColor,
            htmlspecialchars($statusUpper, ENT_QUOTES, 'UTF-8'),
            $waterLevelM,
            htmlspecialchars($deviceCode, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($recordedAt, ENT_QUOTES, 'UTF-8')
        );

        if ($driver === 'brevo_api') {
            return send_via_brevo_api($toEmail, $fromAddress, $fromName, $subject, $htmlBody, $textBody);
        }

        if ($driver === 'smtp') {
            return send_via_smtp($toEmail, $fromAddress, $fromName, $subject, $htmlBody, $textBody);
        }

        return ['ok' => false, 'error' => "Unsupported MAIL_DRIVER '{$driver}'. Use 'smtp' or 'brevo_api'."];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Sends email via Brevo Transactional Email REST API (HTTPS port 443).
 *
 * @return array{ok: bool, error: ?string}
 */
function send_via_brevo_api(
    string $toEmail,
    string $fromAddress,
    string $fromName,
    string $subject,
    string $htmlBody,
    string $textBody
): array {
    $apiKey = trim(mail_env('BREVO_API_KEY', ''));
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'BREVO_API_KEY is not configured in .env.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is required for brevo_api driver.'];
    }

    $payload = json_encode([
        'sender'      => ['name' => $fromName, 'email' => $fromAddress],
        'to'          => [['email' => $toEmail]],
        'subject'     => $subject,
        'htmlContent' => $htmlBody,
        'textContent' => $textBody,
    ]);

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => [
            'api-key: ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS     => $payload,
    ]);

    $response = curl_exec($ch);
    $curlErr  = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'error' => 'Brevo API cURL error: ' . $curlErr];
    }

    if ($httpCode >= 200 && $httpCode < 300) {
        return ['ok' => true, 'error' => null];
    }

    return ['ok' => false, 'error' => "Brevo API returned HTTP {$httpCode}: {$response}"];
}

/**
 * Sends email via PHPMailer (if vendor/autoload.php exists) or native PHP SMTP socket fallback.
 *
 * @return array{ok: bool, error: ?string}
 */
function send_via_smtp(
    string $toEmail,
    string $fromAddress,
    string $fromName,
    string $subject,
    string $htmlBody,
    string $textBody
): array {
    $host       = trim(mail_env('SMTP_HOST', 'smtp.gmail.com'));
    $port       = (int)mail_env('SMTP_PORT', '587');
    $encryption = strtolower(trim(mail_env('SMTP_ENCRYPTION', 'tls')));
    $username   = trim(mail_env('SMTP_USERNAME', ''));
    $password   = mail_env('SMTP_PASSWORD', '');

    if ($host === '' || $username === '' || $password === '') {
        return ['ok' => false, 'error' => 'SMTP credentials (SMTP_HOST, SMTP_USERNAME, SMTP_PASSWORD) are incomplete in .env.'];
    }

    $autoloadPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (is_file($autoloadPath)) {
        require_once $autoloadPath;
        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host       = $host;
            $mail->SMTPAuth   = true;
            $mail->Username   = $username;
            $mail->Password   = $password;
            $mail->Port       = $port;
            if ($encryption === 'ssl') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($encryption === 'tls') {
                $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $textBody;
            $mail->send();
            return ['ok' => true, 'error' => null];
        }
    }

    // Native PHP stream_socket_client SMTP fallback (no external Composer dependencies required)
    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['ok' => false, 'error' => "SMTP connection failed ({$errno}): {$errstr}"];
    }

    stream_set_timeout($fp, 15);

    $readResp = static function () use ($fp): array {
        $data = '';
        $code = 0;
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            $code = (int)substr($line, 0, 3);
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return [$code, trim($data)];
    };

    $sendCmd = static function (string $cmd, array $expectedCodes) use ($fp, $readResp): ?string {
        fwrite($fp, $cmd . "\r\n");
        [$code, $msg] = $readResp();
        if (!in_array($code, $expectedCodes, true)) {
            return "SMTP error after '{$cmd}': [{$code}] {$msg}";
        }
        return null;
    };

    try {
        [$greetCode, $greetMsg] = $readResp();
        if ($greetCode !== 220) {
            fclose($fp);
            return ['ok' => false, 'error' => "SMTP greeting failed: [{$greetCode}] {$greetMsg}"];
        }

        $ehloHost = gethostname() ?: 'localhost';
        if ($err = $sendCmd("EHLO {$ehloHost}", [250])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }

        if ($encryption === 'tls') {
            if ($err = $sendCmd('STARTTLS', [220])) {
                fclose($fp);
                return ['ok' => false, 'error' => $err];
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return ['ok' => false, 'error' => 'Failed to negotiate STARTTLS encryption.'];
            }
            if ($err = $sendCmd("EHLO {$ehloHost}", [250])) {
                fclose($fp);
                return ['ok' => false, 'error' => $err];
            }
        }

        if ($err = $sendCmd('AUTH LOGIN', [334])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }
        if ($err = $sendCmd(base64_encode($username), [334])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }
        if ($err = $sendCmd(base64_encode($password), [235])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }

        if ($err = $sendCmd("MAIL FROM:<{$fromAddress}>", [250])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }
        if ($err = $sendCmd("RCPT TO:<{$toEmail}>", [250, 251])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }
        if ($err = $sendCmd('DATA', [354])) {
            fclose($fp);
            return ['ok' => false, 'error' => $err];
        }

        $boundary = '=_Part_' . bin2hex(random_bytes(8));
        $headers = [
            'Date: ' . date('r'),
            'From: "' . addslashes($fromName) . '" <' . $fromAddress . '>',
            'To: <' . $toEmail . '>',
            'Subject: ' . $subject,
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ];

        $body = implode("\r\n", $headers) . "\r\n\r\n" .
            "--{$boundary}\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\n" .
            "Content-Transfer-Encoding: 8bit\r\n\r\n" .
            $textBody . "\r\n\r\n" .
            "--{$boundary}\r\n" .
            "Content-Type: text/html; charset=UTF-8\r\n" .
            "Content-Transfer-Encoding: 8bit\r\n\r\n" .
            $htmlBody . "\r\n\r\n" .
            "--{$boundary}--\r\n.";

        fwrite($fp, $body . "\r\n");
        [$dataCode, $dataMsg] = $readResp();
        $sendCmd('QUIT', [221]);
        fclose($fp);

        if ($dataCode !== 250) {
            return ['ok' => false, 'error' => "SMTP DATA rejected: [{$dataCode}] {$dataMsg}"];
        }

        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if (is_resource($fp)) {
            fclose($fp);
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}
