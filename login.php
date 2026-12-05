<?php
// login.php - ZEST SSD Login Page with Google Sign-In
// ===== FULLY RESPONSIVE VERSION WITH OFFICIAL GOOGLE SIGN-IN =====
// UPDATED: Google icon centered exactly below "or continue with" text

// Output buffering
ob_start();

// Error reporting for debugging (disable in production)
ini_set('error_reporting', E_ALL);
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Include configuration
require_once 'config/config.php';

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ========== Helper Functions ==========

// Get correct dashboard path
function getDashboardPath() {
    $userRole = $_SESSION['role'] ?? '';
    $userLevel = strtolower($_SESSION['education_level'] ?? '');
    
    error_log("getDashboardPath - Role: $userRole, Level: $userLevel");
    
    // Primary students
    if ($userRole === 'student' && ($userLevel === 'primary8' || $userLevel === 'primary')) {
        return '/dashboards/primary/dashboard.php';
    }
    
    // Secondary students
    if ($userRole === 'student' && $userLevel === 'secondary') {
        return '/dashboards/secondary/dashboard.php';
    }
    
    // University students
    if ($userRole === 'student' && $userLevel === 'university') {
        return '/dashboards/university/dashboard.php';
    }
    
    // Vocational students
    if ($userRole === 'student' && $userLevel === 'vocational') {
        return '/dashboards/vocational/dashboard.php';
    }
    
    // Teachers - check both possible locations
    if ($userRole === 'teacher') {
        if (file_exists($_SERVER['DOCUMENT_ROOT'] . '/dashboards/teacher/dashboard.php')) {
            return '/dashboards/teacher/dashboard.php';
        }
        return '/teacher/dashboard.php';
    }
    
    // Admin
    if ($userRole === 'admin') {
        return '/dashboards/admin/dashboard.php';
    }
    
    // Default fallback
    return '/index.php';
}

// Redirect to dashboard with loading animation
function redirectToDashboard() {
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    // Check for stored redirect URL
    if (isset($_SESSION['login_redirect'])) {
        $redirect = $_SESSION['login_redirect'];
        unset($_SESSION['login_redirect']);
    } else {
        $redirect = getDashboardPath();
    }
    
    error_log("Redirecting to: $redirect");
    
    // Verify the file exists before redirecting
    $fullPath = $_SERVER['DOCUMENT_ROOT'] . $redirect;
    if (!file_exists($fullPath)) {
        error_log("WARNING: Dashboard file not found at: $fullPath");
        $redirect = '/index.php';
    }
    
    // Clean output buffer
    while (ob_get_level()) ob_end_clean();
    
    // Send redirect with loading page
    echo '<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
        <meta http-equiv="refresh" content="2;url=' . $redirect . '">
        <title>Welcome to ZEST SSD</title>
        <style>
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body {
                font-family: "Inter", system-ui, -apple-system, sans-serif;
                background: linear-gradient(135deg, #0F47AF, #078930);
                display: flex;
                justify-content: center;
                align-items: center;
                min-height: 100vh;
                color: white;
            }
            .container {
                text-align: center;
                padding: 40px;
                background: rgba(255, 255, 255, 0.1);
                border-radius: 32px;
                backdrop-filter: blur(10px);
                max-width: 90%;
                width: 400px;
                animation: fadeIn 0.5s ease;
            }
            .spinner {
                width: 50px;
                height: 50px;
                border: 4px solid rgba(255, 255, 255, 0.3);
                border-top-color: #FCDD09;
                border-radius: 50%;
                animation: spin 1s linear infinite;
                margin: 20px auto;
            }
            @keyframes spin { to { transform: rotate(360deg); } }
            @keyframes fadeIn { from { opacity: 0; transform: translateY(20px); } to { opacity: 1; transform: translateY(0); } }
            h2 { margin-bottom: 10px; font-size: clamp(1.2rem, 5vw, 1.5rem); }
            p { font-size: clamp(0.875rem, 4vw, 1rem); opacity: 0.9; }
        </style>
    </head>
    <body>
        <div class="container">
            <div class="spinner"></div>
            <h2>Welcome back, ' . htmlspecialchars($_SESSION['name'] ?? 'Student') . '! 👋</h2>
            <p>Redirecting you to your dashboard...</p>
        </div>
        <script>setTimeout(function() { window.location.href = "' . $redirect . '"; }, 1500);</script>
    </body>
    </html>';
    exit();
}

// Login function
function loginUser($email, $password, $userRole) {
    try {
        $db = getDBConnection();
        
        error_log("Login attempt - Email: $email, Role: $userRole");
        
        // Map role to database values
        $roleMap = [
            'admin' => 'admin',
            'teacher' => 'teacher',
            'primary' => 'student',
            'secondary' => 'student',
            'university' => 'student'
        ];
        
        $dbRole = $roleMap[$userRole] ?? 'student';
        
        // Build the query based on role type
        if ($userRole === 'admin') {
            $sql = "SELECT id, email, password, full_name, role, education_level, status 
                    FROM users WHERE email = ? AND role = 'admin' AND status = 'active'";
            $params = [$email];
        } elseif ($userRole === 'teacher') {
            $sql = "SELECT id, email, password, full_name, role, education_level, status 
                    FROM users WHERE email = ? AND role = 'teacher' AND status = 'active'";
            $params = [$email];
        } else {
            // For students
            $educationLevel = '';
            if ($userRole === 'primary') {
                $educationLevel = 'primary8';
            } elseif ($userRole === 'secondary') {
                $educationLevel = 'secondary';
            } elseif ($userRole === 'university') {
                $educationLevel = 'university';
            }
            
            $sql = "SELECT id, email, password, full_name, role, education_level, status 
                    FROM users WHERE email = ? AND role = 'student' 
                    AND LOWER(education_level) = LOWER(?) AND status = 'active'";
            $params = [$email, $educationLevel];
        }
        
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($user && password_verify($password, $user['password'])) {
            error_log("Login successful for user: " . $user['email']);
            
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            
            $educationLevel = strtolower($user['education_level']);
            if ($educationLevel === 'primary') {
                $educationLevel = 'primary8';
            }
            $_SESSION['education_level'] = $educationLevel;
            $_SESSION['logged_in'] = true;
            
            // Update last login time
            try {
                $updateStmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
                $updateStmt->execute([$user['id']]);
            } catch (Exception $e) {
                error_log("Failed to update last_login: " . $e->getMessage());
            }
            
            return true;
        }
        
        error_log("Login failed - User not found or password incorrect for email: $email");
        return false;
        
    } catch(PDOException $e) {
        error_log("Login error: " . $e->getMessage());
        return false;
    }
}

// ===== Process Form Data =====
$error = '';
$success = '';
$email_value = '';
$userRole_value = '';

// Handle success message from registration
if (isset($_GET['success'])) {
    $success = htmlspecialchars($_GET['success']);
}

// Handle login errors from session
if (isset($_SESSION['login_error'])) {
    $error = $_SESSION['login_error'];
    unset($_SESSION['login_error']);
}

// Restore form data if needed
if (isset($_SESSION['form_data'])) {
    $email_value = $_SESSION['form_data']['email'] ?? '';
    $userRole_value = $_SESSION['form_data']['userRole'] ?? '';
    unset($_SESSION['form_data']);
}

// Handle redirect after login
if (isset($_GET['redirect'])) {
    $_SESSION['login_redirect'] = $_GET['redirect'];
}

// If already logged in, redirect to dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
    redirectToDashboard();
    exit();
}

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['google'])) {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $userRole = $_POST['userRole'] ?? '';
    
    error_log("Processing login POST - Email: $email, Role: $userRole");
    
    // Store form data for repopulation
    $_SESSION['form_data'] = ['email' => $email, 'userRole' => $userRole];
    
    // Validation
    $errors = [];
    if (empty($email)) $errors[] = "Email is required";
    if (empty($password)) $errors[] = "Password is required";
    if (empty($userRole)) $errors[] = "Please select an account type";
    
    $allowedRoles = ['primary', 'secondary', 'university', 'teacher', 'admin'];
    if (!empty($userRole) && !in_array($userRole, $allowedRoles)) {
        $errors[] = "Invalid account type selected";
    }
    
    if (!empty($errors)) {
        $_SESSION['login_error'] = implode(", ", $errors);
        header('Location: login.php');
        exit();
    }
    
    // Attempt login
    $loginResult = loginUser($email, $password, $userRole);
    
    if ($loginResult) {
        unset($_SESSION['form_data']);
        redirectToDashboard();
        exit();
    } else {
        $_SESSION['login_error'] = "Invalid email or password. Please check your credentials and account type.";
        header('Location: login.php');
        exit();
    }
}

// Clean output buffer
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <meta name="description" content="ZEST SSD - South Sudan's Premier Digital Learning Platform">
    <title>ZEST SSD - Login to South Sudan's Premier Learning Platform</title>
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- Google Identity Services SDK -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>
    
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-primary: linear-gradient(135deg, #0F47AF, #078930);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
            --radius-sm: 0.5rem;
            --radius: 0.75rem;
            --radius-lg: 1rem;
            --radius-xl: 1.5rem;
            --radius-2xl: 2rem;
            --radius-full: 9999px;
            --font-sans: 'Inter', system-ui, -apple-system, sans-serif;
            --font-serif: 'Playfair Display', Georgia, serif;
        }

        body {
            font-family: var(--font-sans);
            background: var(--gradient);
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-image: radial-gradient(circle at 20% 40%, rgba(255,255,255,0.1) 0%, transparent 50%);
            pointer-events: none;
        }

        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 100px 16px 40px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .login-container {
                padding: 80px 12px 32px;
            }
        }

        .login-wrapper {
            width: 100%;
            max-width: 1100px;
            margin: 0 auto;
            background: rgba(255, 255, 255, 0.98);
            border-radius: 32px;
            overflow: hidden;
            box-shadow: var(--shadow-2xl);
            position: relative;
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

        .login-wrapper::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #000000, #DA121A, #078930, #0F47AF, #FCDD09);
            z-index: 2;
        }

        .login-left {
            padding: 48px;
            background: linear-gradient(135deg, #0F47AF, #078930);
            color: white;
            position: relative;
            overflow: hidden;
        }

        @media (max-width: 768px) {
            .login-left {
                padding: 32px;
                text-align: center;
            }
        }

        @media (max-width: 480px) {
            .login-left {
                padding: 24px;
            }
        }

        .login-left::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .login-flag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            background: rgba(255, 255, 255, 0.15);
            border-radius: 50px;
            margin-bottom: 32px;
            font-size: 12px;
            backdrop-filter: blur(10px);
            position: relative;
            z-index: 1;
        }

        .flag-stripe {
            width: 24px;
            height: 24px;
            background: linear-gradient(90deg, #000 20%, #DA121A 20%, #DA121A 40%, #078930 40%, #078930 60%, #0F47AF 60%, #0F47AF 80%, #FCDD09 80%);
            border-radius: 4px;
        }

        .login-logo-container {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 32px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .login-logo-container {
                justify-content: center;
            }
        }

        .login-logo {
            width: 70px;
            height: 70px;
            background: white;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 32px;
            color: var(--primary);
            box-shadow: var(--shadow-xl);
            transform: rotate(-5deg);
            transition: transform 0.3s ease;
        }

        .login-logo:hover {
            transform: rotate(0deg) scale(1.05);
        }

        .login-logo-text {
            font-family: var(--font-serif);
            font-size: 32px;
            font-weight: 800;
            background: linear-gradient(135deg, #fff, var(--gold));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        @media (max-width: 480px) {
            .login-logo {
                width: 55px;
                height: 55px;
                font-size: 24px;
            }
            .login-logo-text {
                font-size: 24px;
            }
        }

        .login-welcome-text {
            font-size: 36px;
            font-weight: 800;
            margin-bottom: 16px;
            line-height: 1.2;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .login-welcome-text {
                font-size: 28px;
            }
        }

        .login-welcome-text span {
            color: var(--gold);
            display: inline-block;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { text-shadow: 0 0 10px rgba(252,221,9,0.3); }
            50% { text-shadow: 0 0 20px rgba(252,221,9,0.6); }
        }

        .login-welcome-subtext {
            font-size: 16px;
            opacity: 0.9;
            margin-bottom: 32px;
            line-height: 1.6;
            position: relative;
            z-index: 1;
        }

        .login-features-list {
            list-style: none;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            position: relative;
            z-index: 1;
        }

        @media (max-width: 768px) {
            .login-features-list {
                justify-content: center;
            }
        }

        .login-features-list li {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            background: rgba(255,255,255,0.1);
            padding: 8px 16px;
            border-radius: 50px;
            backdrop-filter: blur(5px);
        }

        .login-right {
            padding: 48px;
            background: white;
        }

        @media (max-width: 768px) {
            .login-right {
                padding: 32px;
            }
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--text-soft);
            margin-bottom: 24px;
            font-size: 14px;
            padding: 8px 16px;
            border-radius: 50px;
            border: 1px solid var(--border);
            transition: all 0.3s;
            text-decoration: none;
        }

        .back-link:hover {
            color: var(--primary);
            border-color: var(--primary);
            transform: translateX(-5px);
        }

        .login-header h2 {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--dark);
        }

        .login-header p {
            color: var(--text-soft);
            font-size: 14px;
            margin-bottom: 24px;
        }

        .form-group {
            margin-bottom: 20px;
            position: relative;
        }

        .form-label {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 8px;
            color: var(--dark);
            font-weight: 600;
            font-size: 14px;
        }

        .form-label i {
            color: var(--primary);
            width: 18px;
        }

        .required::after {
            content: '*';
            color: var(--accent);
            margin-left: 4px;
        }

        .form-input, .form-select {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid var(--border);
            border-radius: 16px;
            background: white;
            font-size: 16px;
            font-family: var(--font-sans);
            transition: all 0.3s;
        }

        .form-input:focus, .form-select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(15, 71, 175, 0.1);
        }

        .password-wrapper {
            position: relative;
        }

        .password-toggle {
            position: absolute;
            right: 16px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-soft);
            cursor: pointer;
            font-size: 18px;
            padding: 8px;
            transition: color 0.3s;
        }

        .password-toggle:hover {
            color: var(--primary);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px 24px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            width: 100%;
        }

        .btn-primary {
            background: var(--gradient-primary);
            color: white;
            margin-top: 10px;
            box-shadow: var(--shadow);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .forgot-password-link {
            text-align: center;
            margin: 20px 0 10px;
        }

        .forgot-password-link a {
            color: var(--primary);
            text-decoration: none;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: color 0.3s;
        }

        .forgot-password-link a:hover {
            color: var(--secondary);
        }

        .social-login-section {
            margin-top: 32px;
        }

        /* ===== CRITICAL FIX: Google Icon Centered Exactly Below "or continue with" ===== */
        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 24px 0 20px 0;
            color: var(--text-soft);
            font-size: 13px;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        /* Google Sign-In Button Container - Perfect Centering */
        .google-signin-container {
            display: flex;
            justify-content: center;
            align-items: center;
            width: 100%;
            margin-top: 8px;
            margin-bottom: 8px;
        }
        
        /* Target the Google button wrapper to ensure perfect centering */
        #g_id_signin {
            display: flex;
            justify-content: center;
            width: 100%;
            min-height: 52px;
        }
        
        /* Ensure the actual Google button is centered */
        .g_id_signin {
            display: flex;
            justify-content: center;
            width: 100%;
        }
        
        /* Override any Google internal styles that might affect centering */
        .g_id_signin > div,
        #g_id_signin > div {
            margin: 0 auto !important;
            display: flex !important;
            justify-content: center !important;
        }
        
        /* For the iframe that Google injects */
        .g_id_signin iframe,
        #g_id_signin iframe {
            margin: 0 auto !important;
            display: block !important;
        }

        .notification-toast {
            padding: 14px 16px;
            background: white;
            border-radius: 16px;
            box-shadow: var(--shadow-xl);
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            border-left: 4px solid var(--primary);
            animation: slideIn 0.3s ease;
        }

        .notification-toast.error {
            border-left-color: var(--accent);
            background: #fff5f5;
            color: var(--accent);
        }

        .notification-toast.success {
            border-left-color: var(--secondary);
            background: #f0fdf4;
            color: var(--secondary);
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .login-footer {
            margin-top: 32px;
            text-align: center;
            color: var(--text-soft);
            font-size: 13px;
        }

        .login-footer a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color 0.3s;
        }

        .login-footer a:hover {
            color: var(--secondary);
        }

        .btn-primary:disabled {
            opacity: 0.7;
            cursor: not-allowed;
            transform: none;
        }

        .loader {
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.6s linear infinite;
            display: none;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-wrapper">
            <div class="login-left">
                <div class="login-flag">
                    <div class="flag-stripe"></div>
                    <span>Proudly South Sudanese</span>
                </div>

                <div class="login-logo-container">
                    <div class="login-logo">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <div class="login-logo-text">ZEST SSD</div>
                </div>
                
                <h1 class="login-welcome-text">
                    Welcome Back to <span>ZEST SSD</span>
                </h1>
                
                <p class="login-welcome-subtext">
                    South Sudan's Premier Digital Learning Platform
                </p>
                
                <ul class="login-features-list">
                    <li><i class="fas fa-book-open"></i> 5,000+ Resources</li>
                    <li><i class="fas fa-video"></i> 500+ Videos</li>
                    <li><i class="fas fa-chart-line"></i> Track Progress</li>
                    <li><i class="fas fa-chalkboard-teacher"></i> Expert Teachers</li>
                    <li><i class="fas fa-university"></i> University Programs</li>
                </ul>
            </div>
            
            <div class="login-right">
                <div class="login-header">
                    <a href="index.php" class="back-link">
                        <i class="fas fa-arrow-left"></i>
                        Back to Home
                    </a>
                    <h2>Sign In</h2>
                    <p>Enter your credentials to access your dashboard</p>
                </div>
                
                <?php if ($success): ?>
                <div class="notification-toast success">
                    <i class="fas fa-check-circle"></i>
                    <div><?php echo $success; ?></div>
                </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                <div class="notification-toast error">
                    <i class="fas fa-exclamation-circle"></i>
                    <div><?php echo htmlspecialchars($error); ?></div>
                </div>
                <?php endif; ?>
                
                <form method="POST" action="login.php" id="loginForm">
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i>
                            Email Address <span class="required"></span>
                        </label>
                        <input 
                            type="email" 
                            name="email"
                            class="form-input" 
                            placeholder="your.email@example.com"
                            value="<?php echo htmlspecialchars($email_value); ?>"
                            required
                            autofocus
                        >
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-lock"></i>
                            Password <span class="required"></span>
                        </label>
                        <div class="password-wrapper">
                            <input 
                                type="password" 
                                id="password"
                                name="password"
                                class="form-input" 
                                placeholder="Enter your password"
                                required
                            >
                            <button type="button" class="password-toggle" onclick="togglePassword()">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">
                            <i class="fas fa-user-tag"></i>
                            Account Type <span class="required"></span>
                        </label>
                        <select name="userRole" class="form-select" required>
                            <option value="">Select account type</option>
                            <option value="primary" <?php echo ($userRole_value == 'primary') ? 'selected' : ''; ?>>📚 Primary Student</option>
                            <option value="secondary" <?php echo ($userRole_value == 'secondary') ? 'selected' : ''; ?>>🏫 Secondary Student</option>
                            <option value="university" <?php echo ($userRole_value == 'university') ? 'selected' : ''; ?>>🎓 University Student</option>
                            <option value="teacher" <?php echo ($userRole_value == 'teacher') ? 'selected' : ''; ?>>👨‍🏫 Teacher</option>
                            <option value="admin" <?php echo ($userRole_value == 'admin') ? 'selected' : ''; ?>>⚙️ Admin</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn btn-primary" id="submitBtn">
                        <span>Sign In</span>
                        <div class="loader" id="submitLoader"></div>
                    </button>
                    
                    <div class="forgot-password-link">
                        <a href="forgot-password.php">
                            <i class="fas fa-key"></i> Forgot password?
                        </a>
                    </div>
                </form>

                <div class="social-login-section">
                    <div class="divider">
                        <span>or continue with</span>
                    </div>
                    
                    <!-- 
                        GOOGLE SIGN-IN BUTTON - PERFECTLY CENTERED BELOW "or continue with"
                        =================================================================
                        The container uses flexbox with justify-content: center to ensure
                        the Google icon/button is exactly centered below the divider text.
                        data-auto_select="false" prevents automatic account selection.
                    -->
                    <div class="google-signin-container">
                        <div id="g_id_onload"
                             data-client_id="1094266045961-q530gnfthbnvf549ggc5vckuh1e11n25.apps.googleusercontent.com"
                             data-callback="handleCredentialResponse"
                             data-auto_select="false"
                             data-auto_prompt="false">
                        </div>
                        
                        <div class="g_id_signin"
                             data-type="standard"
                             data-theme="outline"
                             data-size="large"
                             data-text="signin_with"
                             data-shape="rectangular"
                             data-logo_alignment="left"
                             data-width="280">
                        </div>
                    </div>
                </div>
                
                <div class="login-footer">
                    <p>
                        New to ZEST SSD? 
                        <a href="signup.php">Create an account</a>
                    </p>
                    <p style="margin-top: 8px; font-size: 11px;">
                        <i class="fas fa-shield-alt"></i> Secure learning platform
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const toggleBtn = document.querySelector('.password-toggle i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                toggleBtn.classList.remove('fa-eye');
                toggleBtn.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                toggleBtn.classList.remove('fa-eye-slash');
                toggleBtn.classList.add('fa-eye');
            }
        }
        
        // Handle Google Sign-In response
        function handleCredentialResponse(response) {
            console.log("Google Sign-In response received");
            
            if (!response || !response.credential) {
                console.error("Invalid Google response");
                showToast('Google Sign-In failed. Please try again.', true);
                return;
            }
            
            showToast('Authenticating with Google...');
            
            fetch('google-auth.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    credential: response.credential
                })
            })
            .then(res => {
                if (!res.ok) {
                    throw new Error(`Server returned ${res.status}`);
                }
                return res.json();
            })
            .then(data => {
                console.log("Server Response:", data);
                
                if (data.success) {
                    showToast('Login successful! Redirecting...');
                    setTimeout(() => {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                        } else {
                            window.location.href = '/dashboards/university/dashboard.php';
                        }
                    }, 1000);
                } else {
                    console.error("Google login failed:", data.message);
                    showToast(data.message || 'Google login failed.', true);
                    
                    if (data.requires_signup) {
                        setTimeout(() => {
                            window.location.href = `signup.php?email=${encodeURIComponent(data.email)}&name=${encodeURIComponent(data.name)}&google_id=${encodeURIComponent(data.google_id)}&google=true`;
                        }, 1500);
                    }
                }
            })
            .catch(error => {
                console.error("Google Authentication Error:", error);
                showToast('Network error during Google login. Please try again.', true);
            });
        }
        
        // Toast notification function
        function showToast(message, isError = false) {
            const existingToasts = document.querySelectorAll('.custom-toast');
            existingToasts.forEach(toast => toast.remove());
            
            const toast = document.createElement('div');
            toast.className = 'custom-toast notification-toast ' + (isError ? 'error' : 'success');
            toast.style.position = 'fixed';
            toast.style.bottom = '20px';
            toast.style.right = '20px';
            toast.style.zIndex = '9999';
            toast.style.minWidth = '250px';
            toast.style.maxWidth = '90%';
            toast.innerHTML = `
                <i class="fas ${isError ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i>
                <div style="font-size: 14px;">${message}</div>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.opacity = '0';
                toast.style.transition = 'opacity 0.3s';
                setTimeout(() => toast.remove(), 300);
            }, 4000);
        }
        
        // Form submission handler with loading state
        document.getElementById('loginForm').addEventListener('submit', function(e) {
            const submitBtn = document.getElementById('submitBtn');
            const loader = document.getElementById('submitLoader');
            const btnText = submitBtn.querySelector('span');
            
            submitBtn.disabled = true;
            btnText.textContent = 'Signing In...';
            loader.style.display = 'block';
        });
        
        // Auto-hide notification toasts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.notification-toast').forEach(toast => {
                if (!toast.classList.contains('custom-toast')) {
                    toast.style.opacity = '0';
                    toast.style.transition = 'opacity 0.3s';
                    setTimeout(() => toast.remove(), 300);
                }
            });
        }, 5000);
        
        // Prevent form resubmission on refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }
        
        // Touch feedback for mobile buttons
        document.querySelectorAll('.btn, .back-link, .password-toggle').forEach(btn => {
            btn.addEventListener('touchstart', function() {
                this.style.opacity = '0.7';
            });
            btn.addEventListener('touchend', function() {
                this.style.opacity = '1';
            });
        });
        
        // Enter key submission for password field
        document.getElementById('password').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                document.getElementById('loginForm').submit();
            }
        });
    </script>
</body>
</html>