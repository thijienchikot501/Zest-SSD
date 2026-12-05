<?php
// Primary Dashboard - Profile Page
// Updated with secondary profile style (simple back button instead of dropdown)

session_start();

// Include configuration
require_once __DIR__ . '/../../config/config.php';

// Simple auth check (no AuthController needed)
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// Check if user is student
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: /index.php');
    exit();
}

// Check education level - accept both primary and primary8
$educationLevel = $_SESSION['education_level'] ?? '';
if ($educationLevel !== 'primary8' && $educationLevel !== 'primary') {
    if ($educationLevel === 'secondary') {
        header('Location: /dashboards/Secondary/dashboard.php');
    } else {
        header('Location: /login.php?error=invalid_level');
    }
    exit();
}

// Get user data
$userId = $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? '';
$profilePicture = '';
$phone = '';
$country = '';
$streak = 0;
$error = '';
$success = '';
$createdAt = date('Y-m-d H:i:s');
$role = 'student';
$status = 'active';

// Database connection
try {
    $pdo = getDBConnection();
    
    // Get user details
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $userName = $userData['full_name'] ?? $userName;
        $userEmail = $userData['email'] ?? $userEmail;
        $profilePicture = $userData['profile_picture'] ?? '';
        $phone = $userData['phone'] ?? '';
        $country = $userData['country'] ?? '';
        $streak = $userData['streak'] ?? 0;
        $createdAt = $userData['created_at'] ?? date('Y-m-d H:i:s');
        $role = $userData['role'] ?? 'student';
        $status = $userData['status'] ?? 'active';
        $educationLevel = $userData['education_level'] ?? 'primary8';
    }
    
} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
}

// Function to get profile picture path
function getProfilePicturePath($profilePicture) {
    if (empty($profilePicture)) {
        return '/assets/images/default-avatar.png';
    }
    
    // Remove any /School references
    $profilePicture = str_replace('/School/', '/', $profilePicture);
    $profilePicture = str_replace('/School/School/', '/', $profilePicture);
    
    // If path starts with uploads, add slash
    if (strpos($profilePicture, 'uploads/') === 0) {
        return '/' . $profilePicture;
    }
    
    // If path starts with /uploads, keep as is
    if (strpos($profilePicture, '/uploads/') === 0) {
        return $profilePicture;
    }
    
    // If just a filename
    if (strpos($profilePicture, '/') === false && !empty($profilePicture)) {
        return '/uploads/profiles/' . $profilePicture;
    }
    
    return '/assets/images/default-avatar.png';
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $phone = trim($_POST['phone'] ?? '');
        $country = trim($_POST['country'] ?? '');
        
        try {
            $pdo = getDBConnection();
            $stmt = $pdo->prepare("UPDATE users SET phone = ?, country = ? WHERE id = ?");
            $stmt->execute([$phone, $country, $userId]);
            $success = "Profile updated successfully!";
            
        } catch (Exception $e) {
            $error = "Update failed: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error = "All password fields are required";
        } elseif ($new_password !== $confirm_password) {
            $error = "New passwords do not match";
        } elseif (strlen($new_password) < 6) {
            $error = "Password must be at least 6 characters";
        } else {
            try {
                $pdo = getDBConnection();
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch();
                
                if ($user && password_verify($current_password, $user['password'])) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $updateStmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $updateStmt->execute([$hashed_password, $userId]);
                    $success = "Password changed successfully!";
                } else {
                    $error = "Current password is incorrect";
                }
            } catch (Exception $e) {
                $error = "Password update failed: " . $e->getMessage();
            }
        }
    }
    
    // Handle profile picture upload
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $file = $_FILES['profile_picture'];
        
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $fileType = mime_content_type($file['tmp_name']);
        
        if (in_array($fileType, $allowedTypes)) {
            if ($file['size'] <= 2 * 1024 * 1024) {
                $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                
                $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $filename = 'profile_' . $userId . '_' . time() . '.' . $extension;
                $uploadPath = $uploadDir . $filename;
                
                if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                    $profilePath = '/uploads/profiles/' . $filename;
                    
                    $pdo = getDBConnection();
                    $updateStmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                    if ($updateStmt->execute([$profilePath, $userId])) {
                        $success = "Profile picture updated successfully!";
                        $profilePicture = $profilePath;
                    }
                } else {
                    $error = "Failed to upload file";
                }
            } else {
                $error = "File size must be less than 2MB";
            }
        } else {
            $error = "Only JPG, PNG, and GIF files are allowed";
        }
    }
}

// Get initials for avatar
$nameParts = explode(' ', $userName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$profilePicturePath = getProfilePicturePath($profilePicture);
$firstName = explode(' ', $userName)[0];

// Format education level for display
$educationDisplay = '';
switch ($educationLevel) {
    case 'primary8':
    case 'primary':
        $educationDisplay = 'Primary 8';
        break;
    case 'secondary':
        $educationDisplay = 'Secondary School';
        break;
    case 'university':
        $educationDisplay = 'University/College';
        break;
    default:
        $educationDisplay = ucfirst($educationLevel);
}

// Countries list
$countries = [
    'Kenya', 'Uganda', 'Tanzania', 'Rwanda', 'South Sudan', 
    'Nigeria', 'South Africa', 'Ghana', 'Ethiopia', 'Somalia',
    'Sudan', 'Mozambique', 'Madagascar', 'Angola', 'Cameroon',
    'Zimbabwe', 'Zambia', 'Malawi', 'Botswana', 'Namibia',
    'Other'
];

// Get download stats
$downloadStats = ['total_downloads' => 0, 'active_days' => 0];
$recentDownloads = [];

try {
    $pdo = getDBConnection();
    $tablesExist = $pdo->query("SHOW TABLES LIKE 'user_downloads'")->rowCount() > 0;
    
    if ($tablesExist) {
        $downloadStmt = $pdo->prepare("
            SELECT COUNT(*) as total_downloads,
                   COUNT(DISTINCT DATE(downloaded_at)) as active_days
            FROM user_downloads 
            WHERE user_id = ?
        ");
        $downloadStmt->execute([$userId]);
        $stats = $downloadStmt->fetch(PDO::FETCH_ASSOC);
        if ($stats) {
            $downloadStats = $stats;
        }
        
        $recentStmt = $pdo->prepare("
            SELECT resource_title as title, downloaded_at 
            FROM user_downloads 
            WHERE user_id = ?
            ORDER BY downloaded_at DESC
            LIMIT 5
        ");
        $recentStmt->execute([$userId]);
        $recentDownloads = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    // Ignore
}

$motivationalQuotes = [
    "Your profile is your learning identity! 🌟",
    "Track your progress, celebrate your growth! 📈",
    "Every day is a chance to learn something new! ✨",
    "Knowledge is the only treasure that grows when shared! 📚",
    "Your journey in education is unique - own it! 🚀"
];
$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <title>My Profile · ZEST SSD Primary</title>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-hover: linear-gradient(135deg, #1e40af 0%, #059669 50%, #dc2626 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --radius-card: 24px;
            --radius-lg: 32px;
            --text-soft: #64748b;
            --surface: #ffffff;
            --bg-light: #f8fafd;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background: var(--light);
            color: var(--dark);
            min-height: 100vh;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 24px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
        }

        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 50;
            padding: 16px 0;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
        }

        @media (max-width: 768px) {
            .header-content {
                flex-direction: column;
                text-align: center;
            }
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .logo-icon {
            width: 48px;
            height: 48px;
            background: var(--gradient);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
        }

        .logo:hover .logo-icon {
            transform: rotate(10deg) scale(1.05);
        }

        .logo-text {
            font-size: 1.75rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.5px;
        }

        @media (max-width: 640px) {
            .logo-text {
                font-size: 1.3rem;
            }
            .logo-icon {
                width: 40px;
                height: 40px;
                font-size: 1.2rem;
            }
        }

        .form-badge {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 12px;
        }

        .back-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 20px;
            background: var(--light);
            border-radius: 40px;
            text-decoration: none;
            color: var(--dark);
            font-weight: 500;
            transition: all 0.2s;
            border: 1px solid #e2e8f0;
        }

        .back-btn:hover {
            background: #eef2f6;
            transform: translateX(-4px);
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }

        @media (max-width: 640px) {
            .back-btn {
                padding: 6px 16px;
                font-size: 0.85rem;
            }
        }

        .profile-header {
            background: white;
            border-radius: var(--radius-lg);
            padding: 32px;
            margin: 32px 0;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 32px;
            flex-wrap: wrap;
            border: 1px solid rgba(0,0,0,0.02);
        }

        @media (max-width: 768px) {
            .profile-header {
                flex-direction: column;
                text-align: center;
                padding: 24px;
            }
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 3rem;
            font-weight: 700;
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            position: relative;
            cursor: pointer;
            transition: all 0.3s ease;
            flex-shrink: 0;
        }

        .profile-avatar:hover {
            transform: scale(1.05);
            box-shadow: 0 15px 30px rgba(15,71,175,0.3);
        }

        .profile-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: all 0.3s ease;
        }

        .profile-avatar:hover img {
            filter: brightness(0.8);
        }

        .avatar-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1rem;
            opacity: 0;
            transition: opacity 0.3s;
            backdrop-filter: blur(2px);
        }

        .profile-avatar:hover .avatar-overlay {
            opacity: 1;
        }

        .profile-info {
            flex: 1;
        }

        .profile-info h1 {
            font-size: 2.2rem;
            margin-bottom: 8px;
        }

        @media (max-width: 640px) {
            .profile-info h1 {
                font-size: 1.6rem;
            }
        }

        .profile-info p {
            color: var(--text-soft);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        @media (max-width: 768px) {
            .profile-info p {
                justify-content: center;
            }
        }

        .badge {
            display: inline-block;
            padding: 4px 16px;
            background: var(--gradient);
            color: white;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 24px;
            margin: 32px 0;
        }

        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 16px;
            }
        }

        .stat-card {
            background: white;
            border-radius: var(--radius-card);
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            background: var(--gradient);
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.8rem;
        }

        .stat-content h3 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            line-height: 1.2;
        }

        .stat-content p {
            color: var(--text-soft);
            font-size: 0.9rem;
        }

        .profile-tabs {
            display: flex;
            gap: 12px;
            margin: 32px 0;
            border-bottom: 2px solid #eef2f6;
            padding-bottom: 12px;
            flex-wrap: wrap;
        }

        @media (max-width: 500px) {
            .profile-tabs {
                gap: 8px;
                justify-content: center;
            }
        }

        .tab-btn {
            padding: 10px 24px;
            border: none;
            background: none;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            color: var(--text-soft);
            transition: all 0.2s;
        }

        @media (max-width: 500px) {
            .tab-btn {
                padding: 6px 16px;
                font-size: 0.85rem;
            }
        }

        .tab-btn:hover {
            background: #eef2f6;
            color: var(--primary);
        }

        .tab-btn.active {
            background: var(--gradient);
            color: white;
        }

        .tab-pane {
            display: none;
        }

        .tab-pane.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin: 32px 0 60px;
        }

        @media (max-width: 768px) {
            .profile-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }

        .card {
            background: white;
            border-radius: var(--radius-card);
            padding: 28px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card h2 {
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            color: var(--primary);
        }

        @media (max-width: 640px) {
            .card {
                padding: 20px;
            }
            .card h2 {
                font-size: 1.1rem;
            }
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--text-soft);
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #eef2f6;
            border-radius: 16px;
            font-size: 1rem;
            transition: all 0.2s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }

        .form-control[readonly] {
            background: #f8fafd;
            cursor: not-allowed;
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 16px center;
            background-size: 16px;
        }

        .btn {
            padding: 14px 32px;
            background: var(--gradient);
            color: white;
            border: none;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 1rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            background: white;
            color: var(--dark);
            border: 2px solid #e2e8f0;
        }

        .btn-secondary:hover {
            background: #f8fafd;
            border-color: var(--primary);
        }

        .alert {
            padding: 16px 24px;
            border-radius: 16px;
            margin-bottom: 20px;
            animation: slideDown 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 500;
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid var(--secondary);
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid var(--accent);
        }

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 20px;
        }

        @media (max-width: 640px) {
            .info-grid {
                grid-template-columns: 1fr;
                gap: 12px;
            }
        }

        .info-item {
            padding: 16px;
            background: #f8fafd;
            border-radius: 16px;
            border: 1px solid #eef2f6;
        }

        .info-label {
            font-size: 0.85rem;
            color: var(--text-soft);
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .download-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 0;
            border-bottom: 1px solid #eef2f6;
            transition: all 0.2s;
        }

        .download-item:last-child {
            border-bottom: none;
        }

        .download-item:hover {
            background: #f8fafd;
            padding: 12px;
            border-radius: 12px;
            margin: 0 -12px;
        }

        .download-title {
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .download-date {
            font-size: 0.8rem;
            color: var(--text-soft);
            margin-top: 4px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 3rem;
            opacity: 0.3;
            margin-bottom: 16px;
        }

        .progress-item {
            margin-bottom: 20px;
        }

        .progress-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 0.95rem;
        }

        .progress-bar {
            height: 8px;
            background: #eef2f6;
            border-radius: 8px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: var(--gradient);
            border-radius: 8px;
            transition: width 0.5s ease;
        }

        .edit-mode {
            display: none;
        }

        .edit-mode.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .view-mode {
            display: block;
        }

        .view-mode.hide {
            display: none;
        }

        /* Modal */
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 999;
            display: none;
            backdrop-filter: blur(4px);
            animation: fadeIn 0.3s ease;
        }

        .overlay.active {
            display: block;
        }

        .avatar-upload-form {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: white;
            padding: 32px;
            border-radius: var(--radius-lg);
            box-shadow: 0 20px 40px rgba(0,0,0,0.2);
            z-index: 1000;
            display: none;
            max-width: 400px;
            width: 90%;
            animation: modalPop 0.3s ease;
        }

        @keyframes modalPop {
            from {
                opacity: 0;
                transform: translate(-50%, -50%) scale(0.9);
            }
            to {
                opacity: 1;
                transform: translate(-50%, -50%) scale(1);
            }
        }

        .avatar-upload-form.active {
            display: block;
        }

        .file-input-wrapper {
            position: relative;
            margin: 20px 0;
        }

        .file-input-wrapper input {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
            z-index: 10;
        }

        .file-input-label {
            display: block;
            padding: 30px 20px;
            border: 2px dashed var(--primary);
            border-radius: 16px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            background: #f8fafd;
        }

        .file-input-label:hover {
            background: #eef2f6;
        }

        .file-input-label i {
            font-size: 3rem;
            color: var(--primary);
            margin-bottom: 10px;
        }

        .preview-image {
            max-width: 100%;
            max-height: 200px;
            margin: 20px 0;
            border-radius: 16px;
            display: none;
            border: 3px solid var(--primary);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .preview-image.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        .small-note {
            font-size: 0.8rem;
            color: var(--text-soft);
            margin-top: 4px;
        }

        .icon-spin {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        .toast-message {
            position: fixed;
            bottom: 40px;
            left: 50%;
            transform: translateX(-50%);
            background: var(--gradient);
            color: white;
            padding: 14px 28px;
            border-radius: 50px;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            animation: slideUp 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateX(-50%) translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateX(-50%) translateY(0);
            }
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Primary 8</span>
            </a>
            
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </header>

    <div class="container">
        <?php if (!empty($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Profile Header with Clickable Avatar -->
        <div class="profile-header">
            <div class="profile-avatar" onclick="showAvatarUpload()">
                <?php if (!empty($profilePicturePath) && $profilePicturePath != '/assets/images/default-avatar.png'): ?>
                    <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" 
                         alt="Profile Picture"
                         onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                <?php else: ?>
                    <?php echo htmlspecialchars($initials); ?>
                <?php endif; ?>
                <div class="avatar-overlay">
                    <i class="fas fa-camera"></i> Change
                </div>
            </div>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($userName); ?></h1>
                <p><i class="fas fa-envelope" style="color: var(--primary);"></i> <?php echo htmlspecialchars($userEmail); ?></p>
                <p><i class="fas fa-phone" style="color: var(--secondary);"></i> <?php echo !empty($phone) ? htmlspecialchars($phone) : 'Not set'; ?></p>
                <p><i class="fas fa-globe-africa" style="color: var(--accent);"></i> <?php echo !empty($country) ? htmlspecialchars($country) : 'Not set'; ?></p>
                <p><i class="fas fa-graduation-cap" style="color: var(--gold);"></i> <?php echo $educationDisplay; ?></p>
                <p><i class="fas fa-calendar" style="color: var(--text-soft);"></i> Joined <?php echo date('F Y', strtotime($createdAt)); ?></p>
                <span class="badge"><?php echo ucfirst($role); ?></span>
                <?php if ($status !== 'active'): ?>
                    <span class="badge" style="background: #f59e0b;"><?php echo ucfirst($status); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-download"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo $downloadStats['total_downloads'] ?? 0; ?></h3>
                    <p>Downloads</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-fire"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo $streak; ?></h3>
                    <p>Day Streak</p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo $downloadStats['active_days'] ?? 0; ?></h3>
                    <p>Active Days</p>
                </div>
            </div>
        </div>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="tab-btn active" onclick="switchTab('profile')">Profile Info</button>
            <button class="tab-btn" onclick="switchTab('security')">Security</button>
            <button class="tab-btn" onclick="switchTab('activity')">Activity</button>
            <button class="tab-btn" onclick="switchTab('achievements')">Achievements</button>
        </div>

        <!-- Profile Info Tab -->
        <div class="tab-pane active" id="profileTab">
            <div class="profile-grid">
                <!-- Edit Profile Form -->
                <div class="card">
                    <h2>
                        <i class="fas fa-user-edit" style="color: var(--primary);"></i>
                        Personal Information
                    </h2>
                    
                    <!-- View Mode -->
                    <div id="viewMode" class="view-mode">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Full Name</div>
                                <div class="info-value"><?php echo htmlspecialchars($userName); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Email</div>
                                <div class="info-value"><?php echo htmlspecialchars($userEmail); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Phone</div>
                                <div class="info-value"><?php echo htmlspecialchars($phone ?? 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Country</div>
                                <div class="info-value"><?php echo htmlspecialchars($country ?? 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Education Level</div>
                                <div class="info-value"><?php echo $educationDisplay; ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Account Status</div>
                                <div class="info-value"><?php echo ucfirst($status); ?></div>
                            </div>
                        </div>
                        
                        <button class="btn" onclick="enableEdit()">
                            <i class="fas fa-pen"></i> Edit Profile
                        </button>
                    </div>

                    <!-- Edit Mode -->
                    <div id="editMode" class="edit-mode">
                        <form method="POST">
                            <input type="hidden" name="update_profile" value="1">
                            
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($userName); ?>" readonly>
                                <small class="small-note">Contact admin to change name</small>
                            </div>
                            
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($userEmail); ?>" readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($phone ?? ''); ?>" placeholder="e.g., 0712345678">
                            </div>
                            
                            <div class="form-group">
                                <label>Country</label>
                                <select name="country" class="form-control">
                                    <option value="">Select Country</option>
                                    <?php foreach ($countries as $c): ?>
                                        <option value="<?php echo htmlspecialchars($c); ?>" <?php echo ($country == $c) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($c); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="form-group">
                                <label>Education Level</label>
                                <input type="text" class="form-control" value="<?php echo $educationDisplay; ?>" readonly>
                            </div>
                            
                            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                                <button type="submit" class="btn">
                                    <i class="fas fa-save"></i> Save Changes
                                </button>
                                <button type="button" class="btn btn-secondary" onclick="cancelEdit()">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Recent Downloads -->
                <div class="card">
                    <h2>
                        <i class="fas fa-history" style="color: var(--primary);"></i>
                        Recent Downloads
                    </h2>
                    <?php if (empty($recentDownloads)): ?>
                        <div class="empty-state">
                            <i class="fas fa-download"></i>
                            <p>No downloads yet. Start downloading resources!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentDownloads as $download): ?>
                            <div class="download-item">
                                <div>
                                    <div class="download-title">
                                        <i class="fas fa-file"></i>
                                        <?php echo htmlspecialchars($download['title'] ?? 'Resource'); ?>
                                    </div>
                                    <div class="download-date">
                                        <?php echo date('M d, Y', strtotime($download['downloaded_at'])); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Security Tab -->
        <div class="tab-pane" id="securityTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-lock" style="color: var(--primary);"></i>
                        Change Password
                    </h2>
                    <form method="POST">
                        <input type="hidden" name="change_password" value="1">
                        
                        <div class="form-group">
                            <label>Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label>New Password</label>
                            <input type="password" name="new_password" class="form-control" required>
                            <small class="small-note">Minimum 6 characters</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                        
                        <button type="submit" class="btn">
                            <i class="fas fa-key"></i> Update Password
                        </button>
                    </form>
                </div>

                <div class="card">
                    <h2>
                        <i class="fas fa-shield-alt" style="color: var(--primary);"></i>
                        Account Security
                    </h2>
                    <div class="empty-state">
                        <i class="fas fa-check-circle" style="color: var(--secondary); font-size: 4rem;"></i>
                        <h3 style="margin: 16px 0;">Your account is secure</h3>
                        <p style="color: var(--text-soft);">Remember to log out on shared devices</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Activity Tab -->
        <div class="tab-pane" id="activityTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-chart-line" style="color: var(--primary);"></i>
                        Study Statistics
                    </h2>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding: 20px;">
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $streak; ?>
                            </div>
                            <div style="color: var(--text-soft);">Day Streak</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $downloadStats['active_days'] ?? 0; ?>
                            </div>
                            <div style="color: var(--text-soft);">Active Days</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $downloadStats['total_downloads'] ?? 0; ?>
                            </div>
                            <div style="color: var(--text-soft);">Downloads</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <h2>
                        <i class="fas fa-clock" style="color: var(--primary);"></i>
                        Account Info
                    </h2>
                    <div style="padding: 20px;">
                        <p style="margin-bottom: 12px;"><strong>Member since:</strong> <?php echo date('F j, Y', strtotime($createdAt)); ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Achievements Tab -->
        <div class="tab-pane" id="achievementsTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-trophy" style="color: var(--gold);"></i>
                        My Achievements
                    </h2>
                    <div class="empty-state">
                        <i class="fas fa-trophy" style="color: var(--gold);"></i>
                        <p>Complete tasks to earn achievements!</p>
                    </div>
                </div>

                <div class="card">
                    <h2>
                        <i class="fas fa-star" style="color: var(--gold);"></i>
                        Next Achievements
                    </h2>
                    <div style="padding: 20px;">
                        <div class="progress-item">
                            <div class="progress-header">
                                <strong>Download 10 resources</strong>
                                <span><?php echo min($downloadStats['total_downloads'] ?? 0, 10); ?>/10</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(($downloadStats['total_downloads'] ?? 0) * 10, 100); ?>%;"></div>
                            </div>
                        </div>
                        <div class="progress-item">
                            <div class="progress-header">
                                <strong>7-day study streak</strong>
                                <span><?php echo min($streak, 7); ?>/7</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min($streak * 14.28, 100); ?>%;"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Avatar Upload Modal -->
    <div class="overlay" id="overlay" onclick="hideAvatarUpload()"></div>
    <div class="avatar-upload-form" id="avatarUploadForm">
        <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 12px;">
            <i class="fas fa-camera" style="color: var(--primary);"></i>
            Update Profile Picture
        </h3>
        <form method="POST" enctype="multipart/form-data" id="avatarForm">
            <div class="file-input-wrapper">
                <div class="file-input-label" id="fileInputLabel">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p>Click to select or drag image</p>
                    <small style="color: var(--text-soft);">JPG, PNG, GIF (Max 2MB)</small>
                </div>
                <input type="file" name="profile_picture" id="profilePicture" accept="image/jpeg,image/png,image/gif" onchange="previewImage(this)" required>
            </div>
            
            <img class="preview-image" id="imagePreview" src="" alt="Preview">
            
            <div style="display: flex; gap: 12px; margin-top: 20px; flex-wrap: wrap;">
                <button type="submit" class="btn" style="flex: 1;" id="uploadBtn">
                    <i class="fas fa-upload"></i> Upload
                </button>
                <button type="button" class="btn btn-secondary" onclick="hideAvatarUpload()">Cancel</button>
            </div>
        </form>
    </div>

    <script>
        // Tab switching
        function switchTab(tab) {
            const tabs = ['profile', 'security', 'activity', 'achievements'];
            tabs.forEach(t => {
                const tabElement = document.getElementById(t + 'Tab');
                const btn = document.querySelector(`[onclick="switchTab('${t}')"]`);
                if (tabElement) tabElement.classList.remove('active');
                if (btn) btn.classList.remove('active');
            });
            
            const activeTab = document.getElementById(tab + 'Tab');
            const activeBtn = document.querySelector(`[onclick="switchTab('${tab}')"]`);
            if (activeTab) activeTab.classList.add('active');
            if (activeBtn) activeBtn.classList.add('active');
        }

        // Edit mode
        function enableEdit() {
            document.getElementById('viewMode').classList.add('hide');
            document.getElementById('editMode').classList.add('active');
        }

        function cancelEdit() {
            document.getElementById('viewMode').classList.remove('hide');
            document.getElementById('editMode').classList.remove('active');
        }

        // Avatar upload
        function showAvatarUpload() {
            document.getElementById('overlay').classList.add('active');
            document.getElementById('avatarUploadForm').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function hideAvatarUpload() {
            document.getElementById('overlay').classList.remove('active');
            document.getElementById('avatarUploadForm').classList.remove('active');
            document.getElementById('imagePreview').classList.remove('active');
            document.getElementById('fileInputLabel').style.display = 'block';
            document.getElementById('profilePicture').value = '';
            document.body.style.overflow = 'auto';
        }

        function previewImage(input) {
            const preview = document.getElementById('imagePreview');
            const label = document.getElementById('fileInputLabel');
            const uploadBtn = document.getElementById('uploadBtn');
            
            if (input.files && input.files[0]) {
                const file = input.files[0];
                
                if (file.size > 2 * 1024 * 1024) {
                    showToast('File size must be less than 2MB', 'error');
                    input.value = '';
                    return;
                }
                
                const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                if (!validTypes.includes(file.type)) {
                    showToast('Please upload a valid image file (JPG, PNG, GIF)', 'error');
                    input.value = '';
                    return;
                }
                
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.classList.add('active');
                    label.style.display = 'none';
                    uploadBtn.innerHTML = '<i class="fas fa-upload"></i> Upload New Picture';
                }
                
                reader.readAsDataURL(file);
            }
        }

        function showToast(message, type = 'success') {
            let toast = document.querySelector('.toast-message');
            if (toast) toast.remove();
            
            toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = type === 'error' ? '#dc2626' : 'var(--gradient)';
            toast.innerHTML = `<i class="fas ${type === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle'}"></i> ${message}`;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideUp 0.3s reverse';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Drag and drop for avatar
        const dropZone = document.querySelector('.file-input-label');
        if (dropZone) {
            dropZone.addEventListener('dragover', (e) => {
                e.preventDefault();
                dropZone.style.borderColor = '#0F47AF';
                dropZone.style.background = '#f0f7ff';
            });

            dropZone.addEventListener('dragleave', (e) => {
                e.preventDefault();
                dropZone.style.borderColor = 'var(--primary)';
                dropZone.style.background = '#f8fafd';
            });

            dropZone.addEventListener('drop', (e) => {
                e.preventDefault();
                dropZone.style.borderColor = 'var(--primary)';
                dropZone.style.background = '#f8fafd';
                
                const file = e.dataTransfer.files[0];
                if (file && file.type.startsWith('image/')) {
                    const input = document.getElementById('profilePicture');
                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(file);
                    input.files = dataTransfer.files;
                    previewImage(input);
                } else {
                    showToast('Please drop an image file', 'error');
                }
            });
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && document.getElementById('avatarUploadForm').classList.contains('active')) {
                hideAvatarUpload();
            }
        });

        // Add loading state to upload button
        document.getElementById('avatarForm').addEventListener('submit', function(e) {
            const btn = document.getElementById('uploadBtn');
            btn.innerHTML = '<i class="fas fa-spinner icon-spin"></i> Uploading...';
            btn.disabled = true;
        });

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            const urlParams = new URLSearchParams(window.location.search);
            const tab = urlParams.get('tab');
            if (tab && ['profile', 'security', 'activity', 'achievements'].includes(tab)) {
                switchTab(tab);
            }
        });
    </script>
</body>
</html>