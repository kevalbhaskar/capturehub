<?php
/**
 * CaptureHub Email Service
 * 
 * Provides SMTP socket email delivery with automatic graceful fallback to logging.
 * Supports:
 * - Direct SMTP (STARTTLS on 587, SSL on 465, or plain on 25)
 * - Standard PHP mail() fallback
 * - File-based mail logging (uploads/mail_logs/) for offline testing and dev inspection
 * - Responsive HTML email templates matching CaptureHub design
 */

if (!defined('CAPTUREHUB_MAIL_INCLUDED')) {
    define('CAPTUREHUB_MAIL_INCLUDED', true);
}

/**
 * Get application base URL for email links
 */
function get_app_base_url() {
    if (!empty(getenv('APP_URL'))) {
        return rtrim(getenv('APP_URL'), '/');
    }

    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                (!empty($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443) ||
                (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    
    $protocol = $is_https ? 'https://' : 'http://';
    $host = $_SERVER['HTTP_HOST'] ?? '';

    if (!empty($host)) {
        // Detect subfolder if running in XAMPP (e.g. /capturehub)
        $script_dir = dirname($_SERVER['SCRIPT_NAME'] ?? '');
        $script_dir = str_replace('\\', '/', $script_dir);
        $parts = explode('/', trim($script_dir, '/'));
        
        $base_folder = '';
        if (isset($parts[0]) && $parts[0] === 'capturehub') {
            $base_folder = '/capturehub';
        }
        return $protocol . $host . $base_folder;
    }

    // Default fallback to live production URL
    return 'https://capturehub.wasmer.app';
}

/**
 * Generates a branded CaptureHub responsive HTML email template
 */
function get_app_email_template($title, $heading, $body_html, $cta_text = '', $cta_url = '') {
    $base_url = get_app_base_url();
    $year = date('Y');
    
    $cta_btn = '';
    if (!empty($cta_text) && !empty($cta_url)) {
        $cta_btn = '
        <div style="text-align: center; margin: 30px 0 20px 0;">
            <a href="' . htmlspecialchars($cta_url) . '" 
               style="background: #111111; color: #ffffff; text-decoration: none; padding: 14px 28px; font-size: 14px; font-weight: 700; border-radius: 6px; display: inline-block; letter-spacing: 0.3px; box-shadow: 0 4px 12px rgba(0,0,0,0.15);">
                ' . htmlspecialchars($cta_text) . '
            </a>
        </div>';
    }

    return '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . htmlspecialchars($title) . '</title>
    <style>
        body { margin: 0; padding: 0; background-color: #f4f4f5; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; color: #18181b; }
        table { border-collapse: collapse; }
        .wrapper { width: 100%; background-color: #f4f4f5; padding: 30px 15px; }
        .main-card { max-width: 600px; margin: 0 auto; background: #ffffff; border-radius: 10px; border: 1px solid #e4e4e7; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06); }
        .header { background: #111111; padding: 24px 30px; text-align: center; }
        .header-title { color: #ffffff; margin: 0; font-size: 20px; font-weight: 800; letter-spacing: 0.5px; }
        .header-tag { color: #a1a1aa; font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-top: 4px; display: block; }
        .content { padding: 32px 30px; }
        .heading { font-size: 20px; font-weight: 800; color: #09090b; margin: 0 0 16px 0; }
        .paragraph { font-size: 14px; line-height: 1.6; color: #3f3f46; margin: 0 0 16px 0; }
        .footer { background: #fafafa; border-top: 1px solid #f4f4f5; padding: 20px 30px; text-align: center; font-size: 12px; color: #71717a; }
        .footer a { color: #18181b; text-decoration: underline; }
    </style>
</head>
<body>
    <div class="wrapper">
        <table class="main-card" width="100%" cellpadding="0" cellspacing="0" align="center">
            <tr>
                <td class="header">
                    <h1 class="header-title">CAPTUREHUB</h1>
                    <span class="header-tag">Creative Services Marketplace</span>
                </td>
            </tr>
            <tr>
                <td class="content">
                    <h2 class="heading">' . htmlspecialchars($heading) . '</h2>
                    ' . $body_html . '
                    ' . $cta_btn . '
                </td>
            </tr>
            <tr>
                <td class="footer">
                    <p style="margin: 0 0 6px 0;">This email was sent by <strong>CaptureHub</strong>.</p>
                    <p style="margin: 0;">&copy; ' . $year . ' CaptureHub. All rights reserved. &bull; <a href="' . htmlspecialchars($base_url) . '">Visit CaptureHub</a></p>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>';
}

/**
 * Sends an email using SMTP socket or fallback
 * 
 * @param string $to Recipient email address
 * @param string $to_name Recipient full name
 * @param string $subject Subject line
 * @param string $html_content HTML body
 * @param string $text_content Plain-text alternative (optional)
 * @return array ['success' => bool, 'message' => string, 'mode' => string]
 */
function send_app_mail($to, $to_name, $subject, $html_content, $text_content = '') {
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid recipient email address.', 'mode' => 'validation_error'];
    }

    $smtp_host = trim(getenv('SMTP_HOST') ?: 'smtp.gmail.com');
    $smtp_port = (int)(getenv('SMTP_PORT') ?: 587);
    $smtp_user = trim(getenv('SMTP_USER') ?: '');
    $smtp_pass = trim(getenv('SMTP_PASS') ?: '');
    $smtp_enc  = strtolower(trim(getenv('SMTP_ENCRYPTION') ?: 'tls'));
    
    $from_email = trim(getenv('SMTP_FROM_EMAIL') ?: $smtp_user);
    $from_name  = trim(getenv('SMTP_FROM_NAME') ?: 'CaptureHub');

    if (empty($text_content)) {
        $text_content = strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $html_content));
    }

    $delivered = false;
    $delivery_mode = 'none';
    $err_details = '';

    // 1. If SMTP is configured, attempt direct socket SMTP delivery
    if (!empty($smtp_host) && !empty($smtp_user) && !empty($smtp_pass)) {
        $smtp_res = send_smtp_socket($smtp_host, $smtp_port, $smtp_user, $smtp_pass, $smtp_enc, $from_email, $from_name, $to, $to_name, $subject, $html_content, $text_content);
        if ($smtp_res['success']) {
            $delivered = true;
            $delivery_mode = 'smtp';
        } else {
            $err_details = 'SMTP error: ' . $smtp_res['message'];
        }
    }

    // 2. If SMTP not used/failed and standard mail() has a sendmail path, attempt mail()
    if (!$delivered && !empty(ini_get('sendmail_path'))) {
        $headers  = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: =?UTF-8?B?" . base64_encode($from_name) . "?= <{$from_email}>\r\n";
        $headers .= "Reply-To: {$from_email}\r\n";
        $headers .= "X-Mailer: PHP/" . phpversion() . "\r\n";

        if (@mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html_content, $headers)) {
            $delivered = true;
            $delivery_mode = 'php_mail';
        }
    }

    // 3. Fallback / Dev Logger: Always log email to uploads/mail_logs/ so no email is ever lost
    $log_dir = dirname(__DIR__) . '/uploads/mail_logs';
    if (!is_dir($log_dir)) {
        @mkdir($log_dir, 0777, true);
    }

    $timestamp = date('Y-m-d H:i:s');
    $log_file = $log_dir . '/emails.log';
    $log_entry = "[{$timestamp}] To: {$to_name} <{$to}> | Subject: {$subject} | Mode: {$delivery_mode} " . ($err_details ? "| Info: {$err_details}" : "") . "\n";
    @file_put_contents($log_file, $log_entry, FILE_APPEND);

    // Also write latest HTML output for quick browser preview/inspection
    $latest_html_file = $log_dir . '/latest_mail.html';
    $preview_wrapper = "<!-- CAPTUREHUB EMAIL LOG: To: {$to} | Subject: {$subject} | Date: {$timestamp} -->\n" . $html_content;
    @file_put_contents($latest_html_file, $preview_wrapper);

    // Store in session for dev feedback if running interactively
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['last_email_log'] = [
            'to' => $to,
            'subject' => $subject,
            'mode' => $delivery_mode ?: 'logged',
            'time' => $timestamp
        ];
    }

    return [
        'success' => true,
        'mode' => $delivery_mode ?: 'logged',
        'message' => $delivered ? "Email successfully delivered to {$to} via {$delivery_mode}." : "Email queued/logged to system file ({$to})."
    ];
}

/**
 * Pure PHP SMTP Client over streams/sockets
 */
function send_smtp_socket($host, $port, $username, $password, $encryption, $from_email, $from_name, $to_email, $to_name, $subject, $html_body, $text_body) {
    $timeout = 8;
    $remote = ($encryption === 'ssl' ? 'ssl://' : '') . $host . ':' . $port;
    
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true
        ]
    ]);

    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$socket) {
        return ['success' => false, 'message' => "Socket connection to {$remote} failed: {$errstr} ({$errno})"];
    }

    stream_set_timeout($socket, $timeout);

    $read = function() use ($socket) {
        $data = "";
        while (!feof($socket)) {
            $line = fgets($socket, 512);
            $data .= $line;
            if (empty($line) || (isset($line[3]) && $line[3] === ' ')) {
                break;
            }
        }
        return $data;
    };

    $write = function($cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
    };

    $greeting = $read();
    if (substr($greeting, 0, 3) !== '220') {
        fclose($socket);
        return ['success' => false, 'message' => "Server did not return 220: {$greeting}"];
    }

    $write("EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    $ehlo_res = $read();

    if ($encryption === 'tls') {
        $write("STARTTLS");
        $tls_res = $read();
        if (substr($tls_res, 0, 3) !== '220') {
            fclose($socket);
            return ['success' => false, 'message' => "STARTTLS failed: {$tls_res}"];
        }

        if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
            fclose($socket);
            return ['success' => false, 'message' => "TLS crypto handshake failed."];
        }

        $write("EHLO " . ($_SERVER['SERVER_NAME'] ?? 'localhost'));
        $read();
    }

    // Authenticate
    $write("AUTH LOGIN");
    $auth_res = $read();
    if (substr($auth_res, 0, 3) !== '334') {
        fclose($socket);
        return ['success' => false, 'message' => "AUTH LOGIN rejected: {$auth_res}"];
    }

    $write(base64_encode($username));
    $user_res = $read();
    if (substr($user_res, 0, 3) !== '334') {
        fclose($socket);
        return ['success' => false, 'message' => "Username rejected: {$user_res}"];
    }

    $write(base64_encode($password));
    $pass_res = $read();
    if (substr($pass_res, 0, 3) !== '235') {
        fclose($socket);
        return ['success' => false, 'message' => "Password rejected / Auth failed: {$pass_res}"];
    }

    // Envelope
    $write("MAIL FROM:<{$from_email}>");
    $mail_res = $read();
    if (substr($mail_res, 0, 3) !== '250') {
        fclose($socket);
        return ['success' => false, 'message' => "MAIL FROM rejected: {$mail_res}"];
    }

    $write("RCPT TO:<{$to_email}>");
    $rcpt_res = $read();
    if (substr($rcpt_res, 0, 3) !== '250') {
        fclose($socket);
        return ['success' => false, 'message' => "RCPT TO rejected: {$rcpt_res}"];
    }

    $write("DATA");
    $data_res = $read();
    if (substr($data_res, 0, 3) !== '354') {
        fclose($socket);
        return ['success' => false, 'message' => "DATA rejected: {$data_res}"];
    }

    // MIME Construction
    $boundary = "----=_Part_" . md5(uniqid(microtime(true), true));
    $headers = [];
    $headers[] = "Date: " . date('r');
    $headers[] = "From: =?UTF-8?B?" . base64_encode($from_name) . "?= <{$from_email}>";
    $headers[] = "To: =?UTF-8?B?" . base64_encode($to_name) . "?= <{$to_email}>";
    $headers[] = "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=";
    $headers[] = "MIME-Version: 1.0";
    $headers[] = "Content-Type: multipart/alternative; boundary=\"{$boundary}\"";
    $headers[] = "X-Mailer: CaptureHub SMTP Client";

    $body = implode("\r\n", $headers) . "\r\n\r\n";
    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($text_body)) . "\r\n";

    $body .= "--{$boundary}\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\n";
    $body .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($html_body)) . "\r\n";

    $body .= "--{$boundary}--\r\n";
    $body .= ".";

    $write($body);
    $send_res = $read();
    $write("QUIT");
    fclose($socket);

    if (substr($send_res, 0, 3) === '250') {
        return ['success' => true, 'message' => 'Message sent successfully.'];
    }

    return ['success' => false, 'message' => "Message body rejected: {$send_res}"];
}
