<?php
// ==============================================
// /dashboards/university/profile.php
// STUDENT PROFILE PAGE
// ==============================================

require_once __DIR__ . '/../../config/config.php';

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ========== AUTHENTICATION CHECK ==========
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    $_SESSION['login_error'] = "Please login to access your profile";
    header('Location: /login.php');
    exit();
}

if ($_SESSION['role'] !== 'student') {
    if ($_SESSION['role'] === 'teacher') {
        header('Location: /dashboards/teacher/dashboard.php');
    } elseif ($_SESSION['role'] === 'admin') {
        header('Location: /dashboards/admin/dashboard.php');
    } else {
        header('Location: /index.php');
    }
    exit();
}

$educationLevel = strtolower($_SESSION['education_level'] ?? '');
if ($educationLevel !== 'university') {
    if ($educationLevel === 'primary8' || $educationLevel === 'primary') {
        header('Location: /dashboards/primary/dashboard.php');
    } elseif ($educationLevel === 'secondary') {
        header('Location: /dashboards/secondary/dashboard.php');
    } else {
        header('Location: /dashboards/primary/dashboard.php');
    }
    exit();
}

// Get user ID
$userId = $_SESSION['user_id'];
$successMessage = '';
$errorMessage = '';

try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    error_log("Database connection error: " . $e->getMessage());
    die("Database connection error. Please try again later.");
}

// ========== HANDLE PROFILE UPDATE ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $courseName = trim($_POST['course_name'] ?? '');
        $customUniversity = trim($_POST['custom_university'] ?? '');
        $bio = trim($_POST['bio'] ?? '');
        
        $errors = [];
        
        if (empty($fullName)) $errors[] = "Full name is required";
        if (empty($email)) $errors[] = "Email is required";
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format";
        
        // Handle profile picture upload
        $profilePicture = null;
        if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] == 0) {
            $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
            $fileType = $_FILES['profile_picture']['type'];
            $fileSize = $_FILES['profile_picture']['size'];
            
            if (!in_array($fileType, $allowedTypes)) {
                $errors[] = "Only JPG, PNG, and GIF images are allowed";
            } elseif ($fileSize > 5 * 1024 * 1024) {
                $errors[] = "Image size must be less than 5MB";
            } else {
                $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/profiles/';
                if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
                
                $fileExt = pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION);
                $fileName = 'user_' . $userId . '_' . time() . '.' . $fileExt;
                $filePath = '/uploads/profiles/' . $fileName;
                $fullPath = $uploadDir . $fileName;
                
                if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $fullPath)) {
                    $profilePicture = $filePath;
                    
                    // Delete old profile picture if exists
                    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
                    $stmt->execute([$userId]);
                    $oldPic = $stmt->fetchColumn();
                    if ($oldPic && file_exists($_SERVER['DOCUMENT_ROOT'] . $oldPic)) {
                        unlink($_SERVER['DOCUMENT_ROOT'] . $oldPic);
                    }
                } else {
                    $errors[] = "Failed to upload profile picture";
                }
            }
        }
        
        if (empty($errors)) {
            try {
                if ($profilePicture) {
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET full_name = ?, email = ?, phone = ?, course_name = ?, 
                            custom_university = ?, bio = ?, profile_picture = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $result = $stmt->execute([$fullName, $email, $phone, $courseName, $customUniversity, $bio, $profilePicture, $userId]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users 
                        SET full_name = ?, email = ?, phone = ?, course_name = ?, 
                            custom_university = ?, bio = ?, updated_at = NOW()
                        WHERE id = ?
                    ");
                    $result = $stmt->execute([$fullName, $email, $phone, $courseName, $customUniversity, $bio, $userId]);
                }
                
                if ($result) {
                    $_SESSION['name'] = $fullName;
                    $_SESSION['full_name'] = $fullName;
                    $successMessage = "Profile updated successfully!";
                    
                    // Refresh user data
                    header("Location: profile.php?success=1");
                    exit();
                } else {
                    $errorMessage = "Failed to update profile";
                }
            } catch (Exception $e) {
                $errorMessage = "Database error: " . $e->getMessage();
            }
        } else {
            $errorMessage = implode("<br>", $errors);
        }
    }
    
    // Handle password change
    if (isset($_POST['change_password'])) {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        $errors = [];
        
        if (empty($currentPassword)) $errors[] = "Current password is required";
        if (empty($newPassword)) $errors[] = "New password is required";
        if (strlen($newPassword) < 6) $errors[] = "New password must be at least 6 characters";
        if ($newPassword !== $confirmPassword) $errors[] = "New passwords do not match";
        
        if (empty($errors)) {
            try {
                // Verify current password
                $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->execute([$userId]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($user && password_verify($currentPassword, $user['password'])) {
                    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                    $result = $stmt->execute([$hashedPassword, $userId]);
                    
                    if ($result) {
                        $successMessage = "Password changed successfully!";
                        header("Location: profile.php?password_changed=1");
                        exit();
                    } else {
                        $errorMessage = "Failed to change password";
                    }
                } else {
                    $errorMessage = "Current password is incorrect";
                }
            } catch (Exception $e) {
                $errorMessage = "Database error: " . $e->getMessage();
            }
        } else {
            $errorMessage = implode("<br>", $errors);
        }
    }
}

// ========== FETCH USER DATA ==========
$userData = [];
$userStats = [
    'total_uploads' => 0,
    'total_downloads' => 0,
    'total_views' => 0,
    'member_since' => ''
];

try {
    // Get user profile data
    $stmt = $pdo->prepare("
        SELECT id, full_name, email, phone, course_name, custom_university, 
               bio, profile_picture, streak, created_at, education_level
        FROM users 
        WHERE id = ?
    ");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$userData) {
        header('Location: /logout.php');
        exit();
    }
    
    // Get user statistics
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_uploads,
            SUM(download_count) as total_downloads,
            SUM(view_count) as total_views
        FROM student_uploads 
        WHERE student_id = ? AND status = 'approved'
    ");
    $stmt->execute([$userId]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $userStats['total_uploads'] = $stats['total_uploads'] ?? 0;
    $userStats['total_downloads'] = $stats['total_downloads'] ?? 0;
    $userStats['total_views'] = $stats['total_views'] ?? 0;
    $userStats['member_since'] = date('F Y', strtotime($userData['created_at']));
    
} catch (Exception $e) {
    error_log("Error fetching user data: " . $e->getMessage());
    $errorMessage = "Error loading profile data";
}

// Get user's recent uploads
$recentUploads = [];
try {
    $stmt = $pdo->prepare("
        SELECT id, title, resource_type, download_count, view_count, created_at
        FROM student_uploads 
        WHERE student_id = ? AND status = 'approved' 
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $stmt->execute([$userId]);
    $recentUploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching recent uploads: " . $e->getMessage());
}

// Set default values
$fullName = $userData['full_name'] ?? $_SESSION['name'] ?? 'University Student';
$email = $userData['email'] ?? '';
$phone = $userData['phone'] ?? '';
$courseName = $userData['course_name'] ?? '';
$customUniversity = $userData['custom_university'] ?? '';
$bio = $userData['bio'] ?? '';
$profilePicture = $userData['profile_picture'] ?? '';
$streak = $userData['streak'] ?? 0;
$memberSince = $userStats['member_since'];
$educationLevel = $userData['education_level'] ?? 'university';

// Get initials for avatar
$nameParts = explode(' ', $fullName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$firstName = explode(' ', $fullName)[0];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - University Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-light); }
        
        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            padding: 12px 0;
            border-bottom: 1px solid var(--border);
        }
        
        .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        @media (max-width: 768px) {
            .header-content { flex-direction: column; }
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .badge {
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .avatar {
            width: 42px;
            height: 42px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }
        
        .avatar img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }
        
        /* Profile Styles */
        .profile-container {
            margin: 30px 0;
        }
        
        .profile-header {
            background: var(--surface);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
            position: relative;
            overflow: hidden;
        }
        
        .profile-header::before {
            content: "👤";
            position: absolute;
            right: 20px;
            bottom: 10px;
            font-size: 5rem;
            opacity: 0.05;
        }
        
        .profile-avatar {
            display: flex;
            align-items: center;
            gap: 30px;
            flex-wrap: wrap;
        }
        
        .avatar-large {
            width: 120px;
            height: 120px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: white;
            position: relative;
            cursor: pointer;
            overflow: hidden;
        }
        
        .avatar-large img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .avatar-overlay {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0,0,0,0.7);
            color: white;
            text-align: center;
            padding: 5px;
            font-size: 0.7rem;
            transform: translateY(100%);
            transition: transform 0.3s;
        }
        
        .avatar-large:hover .avatar-overlay {
            transform: translateY(0);
        }
        
        .profile-info h1 {
            font-size: 2rem;
            margin-bottom: 10px;
            color: var(--primary);
        }
        
        .profile-info p {
            color: var(--text-soft);
            margin: 5px 0;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin: 30px 0;
        }
        
        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow);
            transition: transform 0.2s;
        }
        
        .stat-card:hover { transform: translateY(-4px); }
        
        .stat-icon {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-label {
            color: var(--text-soft);
            font-size: 0.85rem;
            margin-top: 5px;
        }
        
        .profile-sections {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        @media (max-width: 768px) {
            .profile-sections { grid-template-columns: 1fr; }
        }
        
        .profile-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 25px;
            box-shadow: var(--shadow);
        }
        
        .card-title {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--border);
            display: flex;
            align-items: center;
            gap: 10px;
            color: var(--primary);
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 0.85rem;
            color: var(--text-soft);
        }
        
        .form-group input,
        .form-group textarea,
        .form-group select {
            width: 100%;
            padding: 12px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 0.9rem;
            font-family: inherit;
            transition: all 0.2s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15,71,175,0.1);
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.9rem;
        }
        
        .btn-primary {
            background: var(--gradient);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }
        
        .btn-secondary {
            background: var(--bg-light);
            color: var(--primary);
            border: 1px solid var(--border);
        }
        
        .btn-secondary:hover {
            background: var(--primary);
            color: white;
        }
        
        .alert-success {
            background: #d1fae5;
            color: #065f46;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #065f46;
        }
        
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            border-left: 4px solid #991b1b;
        }
        
        .recent-uploads {
            background: var(--surface);
            border-radius: 20px;
            padding: 25px;
            box-shadow: var(--shadow);
        }
        
        .upload-item {
            padding: 15px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .upload-item:last-child {
            border-bottom: none;
        }
        
        .upload-title {
            font-weight: 600;
            color: var(--primary);
        }
        
        .upload-meta {
            display: flex;
            gap: 15px;
            font-size: 0.75rem;
            color: var(--text-soft);
        }
        
        .upload-type {
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            background: var(--bg-light);
        }
        
        .streak-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: linear-gradient(135deg, #f59e0b, #ea580c);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1000;
        }
        
        .modal-overlay.active { display: flex; }
        
        .modal-container {
            background: white;
            border-radius: 20px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
        }
        
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--text-soft);
        }
        
        .modal-body { padding: 24px; }
        
        .toast-message {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: var(--gradient);
            color: white;
            padding: 12px 24px;
            border-radius: 50px;
            z-index: 9999;
            animation: slideUp 0.3s;
        }
        
        @keyframes slideUp {
            from { opacity: 0; transform: translateX(-50%) translateY(30px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
            text-decoration: none;
            margin-bottom: 20px;
            font-weight: 500;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        .file-input-label {
            display: inline-block;
            padding: 8px 16px;
            background: var(--bg-light);
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.85rem;
        }
        
        .file-input-label:hover {
            background: var(--primary);
            color: white;
        }
        
        input[type="file"] {
            display: none;
        }
        
        hr {
            margin: 20px 0;
            border: none;
            border-top: 1px solid var(--border);
        }
    </style>
</head>
<body>
<div class="dashboard-header">
    <div class="container header-content">
        <a href="/index.php" class="logo">
            <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
            <span class="logo-text">ZEST SSD</span>
            <span class="badge">University</span>
        </a>
        
        <a href="dashboard.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        
        <a href="dashboard.php" class="avatar">
            <?php if ($profilePicture): ?>
                <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile">
            <?php else: ?>
                <?php echo $initials; ?>
            <?php endif; ?>
        </a>
    </div>
</div>

<div class="container profile-container">
    <?php if ($successMessage): ?>
    <div class="alert-success">
        <i class="fas fa-check-circle"></i> <?php echo $successMessage; ?>
    </div>
    <?php endif; ?>
    
    <?php if ($errorMessage): ?>
    <div class="alert-error">
        <i class="fas fa-exclamation-circle"></i> <?php echo $errorMessage; ?>
    </div>
    <?php endif; ?>
    
    <!-- Profile Header -->
    <div class="profile-header">
        <div class="profile-avatar">
            <div class="avatar-large" onclick="document.getElementById('profilePicInput').click();">
                <?php if ($profilePicture): ?>
                    <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile Picture">
                <?php else: ?>
                    <i class="fas fa-user"></i>
                <?php endif; ?>
                <div class="avatar-overlay">
                    <i class="fas fa-camera"></i> Change
                </div>
            </div>
            <form method="POST" enctype="multipart/form-data" id="profilePicForm" style="display: none;">
                <input type="file" name="profile_picture" id="profilePicInput" accept="image/jpeg,image/png,image/jpg,image/gif" onchange="uploadProfilePic()">
            </form>
            <div class="profile-info">
                <h1><?php echo htmlspecialchars($fullName); ?></h1>
                <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($email); ?></p>
                <?php if ($courseName): ?>
                <p><i class="fas fa-book"></i> <?php echo htmlspecialchars($courseName); ?></p>
                <?php endif; ?>
                <?php if ($customUniversity): ?>
                <p><i class="fas fa-university"></i> <?php echo htmlspecialchars($customUniversity); ?></p>
                <?php endif; ?>
                <p><i class="far fa-calendar-alt"></i> Member since <?php echo $memberSince; ?></p>
                <div class="streak-badge" style="margin-top: 10px;">
                    <i class="fas fa-fire"></i> <?php echo $streak; ?> Day Streak!
                </div>
            </div>
        </div>
    </div>
    
    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-cloud-upload-alt"></i></div>
            <div class="stat-number"><?php echo $userStats['total_uploads']; ?></div>
            <div class="stat-label">Documents Shared</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-download"></i></div>
            <div class="stat-number"><?php echo $userStats['total_downloads']; ?></div>
            <div class="stat-label">Total Downloads</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-eye"></i></div>
            <div class="stat-number"><?php echo $userStats['total_views']; ?></div>
            <div class="stat-label">Total Views</div>
        </div>
        <div class="stat-card">
            <div class="stat-icon"><i class="fas fa-trophy"></i></div>
            <div class="stat-number"><?php echo $streak; ?></div>
            <div class="stat-label">Day Streak</div>
        </div>
    </div>
    
    <!-- Profile Sections -->
    <div class="profile-sections">
        <!-- Edit Profile Form -->
        <div class="profile-card">
            <div class="card-title">
                <i class="fas fa-user-edit"></i>
                Edit Profile
            </div>
            <form method="POST" action="">
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Full Name *</label>
                    <input type="text" name="full_name" required value="<?php echo htmlspecialchars($fullName); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email Address *</label>
                    <input type="email" name="email" required value="<?php echo htmlspecialchars($email); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Phone Number</label>
                    <input type="tel" name="phone" value="<?php echo htmlspecialchars($phone); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-book"></i> Course/Program</label>
                    <input type="text" name="course_name" placeholder="e.g., Computer Science, Nursing, Business" value="<?php echo htmlspecialchars($courseName); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-university"></i> University/Institution</label>
                    <input type="text" name="custom_university" placeholder="Your university name" value="<?php echo htmlspecialchars($customUniversity); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-info-circle"></i> Bio</label>
                    <textarea name="bio" rows="3" placeholder="Tell us about yourself..."><?php echo htmlspecialchars($bio); ?></textarea>
                </div>
                
                <button type="submit" name="update_profile" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </form>
        </div>
        
        <!-- Change Password -->
        <div class="profile-card">
            <div class="card-title">
                <i class="fas fa-lock"></i>
                Security
            </div>
            <form method="POST" action="" onsubmit="return validatePassword()">
                <div class="form-group">
                    <label><i class="fas fa-key"></i> Current Password</label>
                    <input type="password" name="current_password" id="currentPassword" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-lock"></i> New Password</label>
                    <input type="password" name="new_password" id="newPassword" required>
                    <small style="color: var(--text-soft);">Minimum 6 characters</small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-check-circle"></i> Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirmPassword" required>
                </div>
                
                <button type="submit" name="change_password" class="btn btn-primary">
                    <i class="fas fa-key"></i> Change Password
                </button>
            </form>
            
            <hr>
            
            <div class="card-title" style="margin-top: 10px;">
                <i class="fas fa-chart-line"></i>
                Account Summary
            </div>
            <div style="margin-top: 15px;">
                <p><strong>Education Level:</strong> <?php echo ucfirst($educationLevel); ?></p>
                <p><strong>Account Status:</strong> <span style="color: var(--secondary);">Active</span></p>
                <p><strong>Documents Shared:</strong> <?php echo $userStats['total_uploads']; ?></p>
                <p><strong>Total Contributions:</strong> <?php echo $userStats['total_uploads']; ?> resources</p>
            </div>
        </div>
    </div>
    
    <!-- Recent Uploads -->
    <?php if (!empty($recentUploads)): ?>
    <div class="recent-uploads">
        <div class="card-title">
            <i class="fas fa-history"></i>
            Recent Uploads
        </div>
        <?php foreach ($recentUploads as $upload): ?>
        <div class="upload-item">
            <div>
                <div class="upload-title"><?php echo htmlspecialchars($upload['title']); ?></div>
                <div class="upload-meta">
                    <span class="upload-type"><?php echo strtoupper(str_replace('_', ' ', $upload['resource_type'])); ?></span>
                    <span><i class="fas fa-download"></i> <?php echo $upload['download_count']; ?></span>
                    <span><i class="fas fa-eye"></i> <?php echo $upload['view_count']; ?></span>
                    <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($upload['created_at'])); ?></span>
                </div>
            </div>
            <a href="dashboard.php" class="btn btn-secondary" style="padding: 8px 16px; text-decoration: none;">
                View All <i class="fas fa-arrow-right"></i>
            </a>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script>
    function uploadProfilePic() {
        const fileInput = document.getElementById('profilePicInput');
        const file = fileInput.files[0];
        
        if (!file) return;
        
        // Validate file type
        const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
        if (!allowedTypes.includes(file.type)) {
            showToast('Only JPG, PNG, and GIF images are allowed', 'error');
            return;
        }
        
        // Validate file size (5MB)
        if (file.size > 5 * 1024 * 1024) {
            showToast('Image size must be less than 5MB', 'error');
            return;
        }
        
        const formData = new FormData();
        formData.append('profile_picture', file);
        formData.append('update_profile', '1');
        
        // Get other form data
        formData.append('full_name', document.querySelector('input[name="full_name"]').value);
        formData.append('email', document.querySelector('input[name="email"]').value);
        formData.append('phone', document.querySelector('input[name="phone"]')?.value || '');
        formData.append('course_name', document.querySelector('input[name="course_name"]')?.value || '');
        formData.append('custom_university', document.querySelector('input[name="custom_university"]')?.value || '');
        formData.append('bio', document.querySelector('textarea[name="bio"]')?.value || '');
        
        showToast('Uploading profile picture...');
        
        fetch(window.location.href, {
            method: 'POST',
            body: formData
        }).then(response => {
            if (response.ok) {
                window.location.reload();
            } else {
                showToast('Failed to upload profile picture', 'error');
            }
        }).catch(error => {
            showToast('Error uploading profile picture', 'error');
        });
    }
    
    function validatePassword() {
        const newPassword = document.getElementById('newPassword').value;
        const confirmPassword = document.getElementById('confirmPassword').value;
        
        if (newPassword.length < 6) {
            showToast('New password must be at least 6 characters', 'error');
            return false;
        }
        
        if (newPassword !== confirmPassword) {
            showToast('New passwords do not match', 'error');
            return false;
        }
        
        return true;
    }
    
    function showToast(message, type = 'success') {
        let toast = document.querySelector('.toast-message');
        if (toast) toast.remove();
        toast = document.createElement('div');
        toast.className = 'toast-message';
        const icon = type === 'error' ? 'fa-exclamation-circle' : 'fa-check-circle';
        toast.innerHTML = '<i class="fas ' + icon + '"></i> ' + message;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }
    
    // Check for URL parameters to show success message
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('success')) {
        showToast('Profile updated successfully!');
        // Remove the parameter from URL without refreshing
        window.history.replaceState({}, document.title, window.location.pathname);
    }
    if (urlParams.has('password_changed')) {
        showToast('Password changed successfully!');
        window.history.replaceState({}, document.title, window.location.pathname);
    }
</script>
</body>
</html>