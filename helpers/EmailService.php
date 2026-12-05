<?php
require_once 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

class EmailService {
    
    private static function getMailer() {
        $mail = new PHPMailer(true);
        
        // Server settings
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com'; // Change to your SMTP server
        $mail->SMTPAuth = true;
        $mail->Username = 'your-email@gmail.com'; // Change to your email
        $mail->Password = 'your-app-password'; // Use app password
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        
        // Sender
        $mail->setFrom('noreply@edusmart.com', APP_NAME);
        
        return $mail;
    }
    
    public static function sendWelcomeEmail($to, $name) {
        try {
            $mail = self::getMailer();
            
            // Recipient
            $mail->addAddress($to, $name);
            
            // Content
            $mail->isHTML(true);
            $mail->Subject = 'Welcome to ' . APP_NAME;
            
            $body = "
                <h1>Welcome to " . APP_NAME . "!</h1>
                <p>Dear $name,</p>
                <p>Thank you for registering with " . APP_NAME . ". Your account has been created successfully.</p>
                <p>You can now access your personalized learning dashboard and start your educational journey.</p>
                <p>If you have any questions, please don't hesitate to contact our support team.</p>
                <br>
                <p>Best regards,<br>The " . APP_NAME . " Team</p>
            ";
            
            $mail->Body = $body;
            $mail->AltBody = strip_tags($body);
            
            return $mail->send();
        } catch (Exception $e) {
            error_log("Email send failed: " . $e->getMessage());
            return false;
        }
    }
    
    public static function sendTeacherApprovalEmail($to, $name, $approved = true) {
        try {
            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            
            if ($approved) {
                $mail->Subject = 'Teacher Account Approved - ' . APP_NAME;
                $body = "
                    <h1>Congratulations, $name!</h1>
                    <p>Your teacher account has been approved.</p>
                    <p>You can now login to your teacher dashboard and start uploading educational materials.</p>
                    <p>Thank you for joining our educational community!</p>
                ";
            } else {
                $mail->Subject = 'Teacher Account Update - ' . APP_NAME;
                $body = "
                    <h1>Account Update</h1>
                    <p>Dear $name,</p>
                    <p>We regret to inform you that your teacher account application requires additional verification.</p>
                    <p>Please contact our support team for more information.</p>
                ";
            }
            
            $mail->Body = $body;
            $mail->AltBody = strip_tags($body);
            
            return $mail->send();
        } catch (Exception $e) {
            error_log("Email send failed: " . $e->getMessage());
            return false;
        }
    }
    
    public static function sendPasswordResetEmail($to, $name, $token) {
        try {
            $mail = self::getMailer();
            $mail->addAddress($to, $name);
            $mail->isHTML(true);
            $mail->Subject = 'Password Reset - ' . APP_NAME;
            
            $resetLink = APP_URL . "/reset-password.php?token=$token";
            
            $body = "
                <h1>Password Reset Request</h1>
                <p>Dear $name,</p>
                <p>You have requested to reset your password. Click the link below to proceed:</p>
                <p><a href='$resetLink'>Reset Password</a></p>
                <p>If you didn't request this, please ignore this email.</p>
                <p>This link will expire in 1 hour.</p>
            ";
            
            $mail->Body = $body;
            $mail->AltBody = "Password reset link: $resetLink";
            
            return $mail->send();
        } catch (Exception $e) {
            error_log("Email send failed: " . $e->getMessage());
            return false;
        }
    }
}
?>