<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

function send_report(array $r): bool{
    $zip_ok = $r['zip_status']['success'];
    $dl_ok  = $r['download_status']['success'];
    $rm_ok  = $r['cleanup_status']['success'];

    $zi = $zip_ok ? '[OK]' : '[FAIL]';
    $di = $dl_ok  ? '[OK]' : '[FAIL]';
    $ri = $rm_ok  ? '[OK]' : '[FAIL]';

    $body  = str_repeat('=', 60) . "\n";
    $body .= "  SERVER-TO-SERVER MONITOR — EVENT REPORT\n";
    $body .= str_repeat('=', 60) . "\n\n";
    $body .= "  Event Detected At : {$r['event_timestamp']}\n";
    $body .= "  Event Type        : Threshold Exceeded\n";
    $body .= "  Metric            : " . strtoupper(str_replace('_', ' ', $r['metric'])) . "\n";
    $body .= "  Value             : {$r['value']}%\n\n";
    $body .= str_repeat('-', 60) . "\n";
    $body .= "  ACTION STATUS\n";
    $body .= str_repeat('-', 60) . "\n\n";

    $body .= "  [{$zi}] Zip Creation      ";
    if ($zip_ok) {
        $size_kb = isset($r['zip_status']['size_bytes']) ? round($r['zip_status']['size_bytes'] / 1024) . ' KB' : 'unknown';
        $body .= "SUCCESS\n       File: {$r['zip_status']['filename']}\n       Size: {$size_kb}\n\n";
    } else {
        $body .= "FAILED — {$r['zip_status']['message']}\n\n";
    }

    $body .= "  [{$di}] Archive Download  ";
    $body .= $dl_ok
        ? "SUCCESS\n       Saved to: {$r['archive_folder']}\n\n"
        : "FAILED\n\n";

    $body .= "  [{$ri}] Remote Cleanup    ";
    $body .= $rm_ok
        ? "SUCCESS\n       ZIP deleted from Server 1\n\n"
        : "FAILED\n\n";

    $body .= str_repeat('-', 60) . "\n";
    $body .= "  This report was generated automatically by the S2S Monitor.\n";
    $body .= str_repeat('=', 60) . "\n";

    $subject = "[S2S Monitor] Event Detected — {$r['event_timestamp']}";

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';
        $mail->Encoding   = 'base64';

        $mail->setFrom(SMTP_USER, FROM_NAME);
        foreach (NOTIFY_EMAILS as $email) {
            $mail->addAddress($email);
        }

        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}
