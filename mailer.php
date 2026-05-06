<?php
// PHPMailer Gmail SMTP wrapper - requires composer vendor/autoload.php

$gmailUser = 'linkbpc@gmail.com';      // <- replace
$gmailPass = 'aiwi hcqz gqip qaue'; // <- replace (App Password)

if (!file_exists(__DIR__ . '/vendor/autoload.php')) {
    throw new RuntimeException('PHPMailer not installed. Run composer require phpmailer/phpmailer');
}
require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

function sendVerificationEmail($toEmail, $subject, $bodyHtml, $bodyText = '')
{
    global $gmailUser, $gmailPass;
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $gmailUser;
        $mail->Password   = $gmailPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // enable for debugging if needed:
        // $mail->SMTPDebug = 2;
        // $mail->Debugoutput = function($str, $level){ error_log("SMTP: $str"); };

        $mail->setFrom($gmailUser, 'BPC Link');
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $bodyHtml;
        $mail->AltBody = $bodyText ?: strip_tags($bodyHtml);

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('PHPMailer error: ' . $e->getMessage());
        return false;
    }
}
?>
