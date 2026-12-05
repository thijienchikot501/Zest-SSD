<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'config/config.php';

$conn = getConnection();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email']);

    if (empty($email)) {
        showErrorPage("Email is required", "Please enter your email address");
        exit();
    }

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        showErrorPage("Invalid email format", "Please enter a valid email address");
        exit();
    }

    $stmt = $conn->prepare("SELECT id, fullname FROM users WHERE email = ?");
    
    if (!$stmt) {
        showErrorPage("System error", "Please try again later");
        exit();
    }

    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();

    if ($stmt->num_rows == 0) {
        showErrorPage("No account found", "No account exists with email: " . htmlspecialchars($email));
        exit();
    }

    // Get user data
    $stmt->bind_result($userId, $fullname);
    $stmt->fetch();

    // Generate reset token
    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

    // Delete any existing tokens for this email
    $deleteStmt = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
    $deleteStmt->bind_param("s", $email);
    $deleteStmt->execute();
    $deleteStmt->close();

    // Insert new token
    $stmt2 = $conn->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)");
    
    if (!$stmt2) {
        showErrorPage("System error", "Failed to generate reset link");
        exit();
    }

    $stmt2->bind_param("sss", $email, $token, $expires);

    if (!$stmt2->execute()) {
        showErrorPage("System error", "Failed to generate reset link");
        exit();
    }

    $resetLink = BASE_URL . "/reset-password.php?token=" . urlencode($token);
    
    // Show success page with reset link
    showSuccessPage($resetLink, $email, $fullname);
    
    $stmt2->close();
    $stmt->close();
}

$conn->close();

// Function to show styled error page
function showErrorPage($title, $message) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="theme-color" content="#0F47AF">
        <title>Error - ZEST SSD Password Reset</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            :root {
                --primary: #0F47AF;
                --secondary: #078930;
                --accent: #DA121A;
                --gold: #FCDD09;
                --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
                --gradient-primary: linear-gradient(135deg, #0F47AF, #078930);
            }
            body {
                font-family: 'Inter', system-ui, sans-serif;
                background: var(--gradient);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .error-container {
                max-width: 500px;
                width: 100%;
                background: white;
                border-radius: 32px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
                animation: fadeInUp 0.6s ease;
            }
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            .error-header {
                background: linear-gradient(135deg, #DA121A, #0F47AF);
                padding: 48px 32px;
                text-align: center;
                color: white;
            }
            .error-icon {
                width: 80px;
                height: 80px;
                background: rgba(255,255,255,0.2);
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px;
                font-size: 40px;
            }
            .error-header h1 {
                font-size: 28px;
                margin-bottom: 8px;
            }
            .error-content {
                padding: 48px 32px;
                text-align: center;
            }
            .error-message {
                color: #475569;
                margin-bottom: 32px;
                line-height: 1.6;
            }
            .btn {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                padding: 14px 32px;
                background: var(--gradient-primary);
                color: white;
                text-decoration: none;
                border-radius: 50px;
                font-weight: 600;
                transition: all 0.3s;
            }
            .btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 20px rgba(15, 71, 175, 0.3);
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <div class="error-header">
                <div class="error-icon">
                    <i class="fas fa-exclamation-circle"></i>
                </div>
                <h1><?php echo htmlspecialchars($title); ?></h1>
            </div>
            <div class="error-content">
                <p class="error-message"><?php echo htmlspecialchars($message); ?></p>
                <a href="forgot-password.php" class="btn">
                    <i class="fas fa-arrow-left"></i> Try Again
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

// Function to show styled success page
function showSuccessPage($resetLink, $email, $fullname) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta name="theme-color" content="#0F47AF">
        <title>Reset Link Generated - ZEST SSD</title>
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
        <style>
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            :root {
                --primary: #0F47AF;
                --secondary: #078930;
                --accent: #DA121A;
                --gold: #FCDD09;
                --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
                --gradient-primary: linear-gradient(135deg, #0F47AF, #078930);
            }
            body {
                font-family: 'Inter', system-ui, sans-serif;
                background: var(--gradient);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .success-container {
                max-width: 600px;
                width: 100%;
                background: white;
                border-radius: 32px;
                overflow: hidden;
                box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
                animation: fadeInUp 0.6s ease;
            }
            @keyframes fadeInUp {
                from {
                    opacity: 0;
                    transform: translateY(30px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
            .success-header {
                background: linear-gradient(135deg, #078930, #0F47AF);
                padding: 48px 32px;
                text-align: center;
                color: white;
            }
            .success-icon {
                width: 80px;
                height: 80px;
                background: rgba(255,255,255,0.2);
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 20px;
                font-size: 40px;
            }
            .success-header h1 {
                font-size: 28px;
                margin-bottom: 8px;
            }
            .success-content {
                padding: 48px 32px;
            }
            .info-box {
                background: #f0fdf4;
                border-left: 4px solid #078930;
                padding: 16px;
                border-radius: 12px;
                margin-bottom: 24px;
            }
            .info-box p {
                color: #166534;
                font-size: 14px;
            }
            .reset-link-box {
                background: #f8fafc;
                border: 2px solid #e2e8f0;
                border-radius: 16px;
                padding: 20px;
                margin: 20px 0;
            }
            .reset-link-label {
                font-size: 12px;
                color: #64748b;
                margin-bottom: 8px;
                font-weight: 600;
            }
            .reset-link {
                color: #0F47AF;
                word-break: break-all;
                font-size: 14px;
                font-family: monospace;
                margin-bottom: 16px;
                display: block;
            }
            .copy-btn {
                background: var(--gradient-primary);
                color: white;
                border: none;
                padding: 10px 20px;
                border-radius: 50px;
                cursor: pointer;
                font-weight: 600;
                font-size: 14px;
                display: inline-flex;
                align-items: center;
                gap: 8px;
                transition: all 0.3s;
            }
            .copy-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 5px 15px rgba(15, 71, 175, 0.3);
            }
            .note-box {
                background: #fef3c7;
                border-left: 4px solid #FCDD09;
                padding: 16px;
                border-radius: 12px;
                margin: 20px 0;
            }
            .note-box p {
                color: #92400e;
                font-size: 13px;
            }
            .btn {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                gap: 10px;
                padding: 14px 32px;
                background: var(--gradient-primary);
                color: white;
                text-decoration: none;
                border-radius: 50px;
                font-weight: 600;
                transition: all 0.3s;
                width: 100%;
                border: none;
                cursor: pointer;
            }
            .btn-secondary {
                background: #64748b;
                margin-top: 12px;
            }
            .btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 20px rgba(15, 71, 175, 0.3);
            }
            .toast {
                position: fixed;
                bottom: 20px;
                right: 20px;
                background: #078930;
                color: white;
                padding: 12px 20px;
                border-radius: 12px;
                font-size: 14px;
                animation: slideIn 0.3s ease;
                z-index: 1000;
            }
            @keyframes slideIn {
                from {
                    opacity: 0;
                    transform: translateX(100px);
                }
                to {
                    opacity: 1;
                    transform: translateX(0);
                }
            }
        </style>
    </head>
    <body>
        <div class="success-container">
            <div class="success-header">
                <div class="success-icon">
                    <i class="fas fa-check-circle"></i>
                </div>
                <h1>Reset Link Generated!</h1>
                <p>Password reset link has been created</p>
            </div>
            <div class="success-content">
                <div class="info-box">
                    <p><i class="fas fa-user"></i> <strong><?php echo htmlspecialchars($fullname); ?></strong><br>
                    <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($email); ?></p>
                </div>

                <div class="reset-link-box">
                    <div class="reset-link-label">
                        <i class="fas fa-link"></i> Your Password Reset Link:
                    </div>
                    <div class="reset-link" id="resetLink"><?php echo htmlspecialchars($resetLink); ?></div>
                    <button class="copy-btn" onclick="copyToClipboard()">
                        <i class="fas fa-copy"></i> Copy Link
                    </button>
                </div>

                <div class="note-box">
                    <p><i class="fas fa-info-circle"></i> <strong>Note:</strong> This link will expire in 1 hour. In production, this link would be sent to your email address.</p>
                </div>

                <a href="<?php echo htmlspecialchars($resetLink); ?>" class="btn">
                    <i class="fas fa-external-link-alt"></i> Proceed to Reset Password
                </a>
                
                <a href="forgot-password.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Request Another Link
                </a>
            </div>
        </div>

        <script>
            function copyToClipboard() {
                const resetLink = document.getElementById('resetLink').innerText;
                navigator.clipboard.writeText(resetLink).then(function() {
                    showToast('Link copied to clipboard!');
                }, function() {
                    alert('Failed to copy link. Please copy manually.');
                });
            }
            
            function showToast(message) {
                const toast = document.createElement('div');
                toast.className = 'toast';
                toast.innerHTML = '<i class="fas fa-check-circle"></i> ' + message;
                document.body.appendChild(toast);
                setTimeout(() => toast.remove(), 3000);
            }
        </script>
    </body>
    </html>
    <?php
    exit();
}
?>