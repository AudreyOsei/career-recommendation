
<?php


use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer installed through Composer
require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Send an email using Gmail SMTP.
 */
function sendMail($recipientEmail, $recipientName, $subject, $message)
{
    $mail = new PHPMailer(true);

    try {
        // SMTP configuration
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;

        // Replace with your Gmail address
        $mail->Username   = 'olympioaudrey@gmail.com';

        // Replace with your 16-character Google App Password
        $mail->Password   = 'jcayhddlzbllyykh';

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Sender details
        $mail->setFrom(
            'olympioaudrey@gmail.com',
            'Career Recommendation System'
        );

        // Recipient details
        $mail->addAddress($recipientEmail, $recipientName);

        // Email content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $message;

        // Plain-text alternative
        $mail->AltBody = strip_tags($message);

        $mail->send();

        return true;

   } catch (Exception $e) {

    error_log('Email sending failed: ' . $mail->ErrorInfo);


    return false;
}
}

?>
