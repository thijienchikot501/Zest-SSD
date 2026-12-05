<?php
// Save as: C:\xampp\htdocs\School\dashboards\Teacher\profile.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('teacher');

$db = Database::getInstance()->getConnection();
$teacherId = $_SESSION['user_id'];
$error = '';
$success = '';

// ===== GET TEACHER DATA =====
$teacherData = [];
try {
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$teacherId]);
    $teacherData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$teacherData) {
        throw new Exception("Teacher not found");
    }
    
    // Set teacher data for display
    $fullName = $teacherData['full_name'] ?? $teacherData['name'] ?? 'Teacher';
    $email = $teacherData['email'] ?? '';
    $phone = $teacherData['phone'] ?? '';
    $bio = $teacherData['bio'] ?? '';
    $profilePicture = $teacherData['profile_picture'] ?? '';
    $createdAt = $teacherData['created_at'] ?? date('Y-m-d H:i:s');
    $role = $teacherData['role'] ?? 'teacher';
    $status = $teacherData['status'] ?? 'active';
    
} catch (Exception $e) {
    error_log("Error fetching teacher: " . $e->getMessage());
    $error = "Error loading profile";
    // Set default values
    $fullName = 'Teacher';
    $email = '';
    $phone = '';
    $bio = '';
    $profilePicture = '';
    $createdAt = date('Y-m-d H:i:s');
    $role = 'teacher';
    $status = 'active';
}

// ===== GET TEACHER DETAILS =====
$teacherDetails = [];
try {
    $detailsStmt = $db->prepare("SELECT * FROM teacher_details WHERE user_id = ?");
    $detailsStmt->execute([$teacherId]);
    $teacherDetails = $detailsStmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$teacherDetails) {
        // Create default teacher details
        $insertStmt = $db->prepare("INSERT INTO teacher_details (user_id) VALUES (?)");
        $insertStmt->execute([$teacherId]);
        $teacherDetails = [
            'institution' => '',
            'role' => 'teacher',
            'years_experience' => 0,
            'qualification' => '',
            'subjects' => '',
            'department' => '',
            'office_hours' => '',
            'specialization' => '',
            'achievements' => ''
        ];
    }
} catch (Exception $e) {
    error_log("Error fetching teacher details: " . $e->getMessage());
    $teacherDetails = [
        'institution' => '',
        'role' => 'teacher',
        'years_experience' => 0,
        'qualification' => '',
        'subjects' => '',
        'department' => '',
        'office_hours' => '',
        'specialization' => '',
        'achievements' => ''
    ];
}

// Ensure all array keys exist with defaults
$teacherDetails = array_merge([
    'institution' => '',
    'role' => 'teacher',
    'years_experience' => 0,
    'qualification' => '',
    'subjects' => '',
    'department' => '',
    'office_hours' => '',
    'specialization' => '',
    'achievements' => ''
], $teacherDetails);

// Get initials for avatar
$nameParts = explode(' ', trim($fullName));
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
if (empty($initials)) {
    $initials = 'T';
}

// Format role for display
$roleDisplay = ucfirst(str_replace('_', ' ', $teacherDetails['role'] ?? 'Teacher'));

// ===== FIXED: PROFILE PICTURE UPLOAD HANDLER =====
// This now saves the path in the format your dashboard expects
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['profile_picture'];
    
    // Validate file type
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
    $fileType = mime_content_type($file['tmp_name']);
    
    if (in_array($fileType, $allowedTypes)) {
        // Validate file size (max 2MB)
        if ($file['size'] <= 2 * 1024 * 1024) {
            // Create upload directory
            $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/School/uploads/profiles/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            // Generate unique filename
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'profile_' . $teacherId . '_' . time() . '.' . $extension;
            $uploadPath = $uploadDir . $filename;
            
            // Delete old profile picture if exists
            if (!empty($profilePicture)) {
                // Try to delete the old file
                $oldFile = $_SERVER['DOCUMENT_ROOT'] . '/School' . $profilePicture;
                if (!file_exists($oldFile)) {
                    $oldFile = $_SERVER['DOCUMENT_ROOT'] . $profilePicture;
                }
                if (!file_exists($oldFile)) {
                    $oldFile = $_SERVER['DOCUMENT_ROOT'] . '/School/uploads/profiles/' . basename($profilePicture);
                }
                if (file_exists($oldFile)) {
                    unlink($oldFile);
                }
            }
            
            // Move uploaded file
            if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                // FIXED: Store path in the format your dashboard expects
                // Your dashboard expects: /uploads/profiles/filename.jpg
                // Because getProfilePictureUrl() will convert it to /School/uploads/profiles/filename.jpg
                $profilePath = '/uploads/profiles/' . $filename;
                
                // Update database
                $updateStmt = $db->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
                if ($updateStmt->execute([$profilePath, $teacherId])) {
                    $success = "Profile picture updated successfully!";
                    
                    // Update session with the same path format
                    $_SESSION['profile_picture'] = $profilePath;
                    
                    // Also update any other session variables that might store user data
                    if (isset($_SESSION['user'])) {
                        $_SESSION['user']['profile_picture'] = $profilePath;
                    }
                    
                    // Refresh teacher data
                    $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
                    $stmt->execute([$teacherId]);
                    $teacherData = $stmt->fetch(PDO::FETCH_ASSOC);
                    $profilePicture = $teacherData['profile_picture'] ?? '';
                } else {
                    $error = "Failed to update database";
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

// ===== HANDLE PROFILE UPDATE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $phone = trim($_POST['phone'] ?? '');
    $bio = trim($_POST['bio'] ?? '');
    
    // Teacher details
    $institution = trim($_POST['institution'] ?? '');
    $teacher_role = $_POST['teacher_role'] ?? 'teacher';
    $years_experience = (int)($_POST['years_experience'] ?? 0);
    $qualification = trim($_POST['qualification'] ?? '');
    $subjects = trim($_POST['subjects'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $office_hours = trim($_POST['office_hours'] ?? '');
    $specialization = trim($_POST['specialization'] ?? '');
    $achievements = trim($_POST['achievements'] ?? '');
    
    try {
        // Update users table (phone and bio only)
        $updateUser = $db->prepare("UPDATE users SET phone = ?, bio = ? WHERE id = ?");
        $updateUser->execute([$phone, $bio, $teacherId]);
        
        // Check if teacher_details record exists
        $checkDetails = $db->prepare("SELECT id FROM teacher_details WHERE user_id = ?");
        $checkDetails->execute([$teacherId]);
        
        if ($checkDetails->fetch()) {
            // Update existing record
            $updateDetails = $db->prepare("
                UPDATE teacher_details 
                SET institution = ?, role = ?, years_experience = ?, 
                    qualification = ?, subjects = ?, department = ?, 
                    office_hours = ?, specialization = ?, achievements = ?,
                    updated_at = NOW()
                WHERE user_id = ?
            ");
            $updateDetails->execute([
                $institution, $teacher_role, $years_experience,
                $qualification, $subjects, $department, 
                $office_hours, $specialization, $achievements,
                $teacherId
            ]);
        } else {
            // Insert new record
            $insertDetails = $db->prepare("
                INSERT INTO teacher_details 
                (user_id, institution, role, years_experience, qualification, subjects, department, office_hours, specialization, achievements, created_at, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
            ");
            $insertDetails->execute([
                $teacherId, $institution, $teacher_role, $years_experience,
                $qualification, $subjects, $department, 
                $office_hours, $specialization, $achievements
            ]);
        }
        
        $success = "Profile updated successfully!";
        
        // Refresh teacher details
        $detailsStmt = $db->prepare("SELECT * FROM teacher_details WHERE user_id = ?");
        $detailsStmt->execute([$teacherId]);
        $teacherDetails = $detailsStmt->fetch(PDO::FETCH_ASSOC);
        
        // Ensure all array keys exist after refresh
        $teacherDetails = array_merge([
            'institution' => '',
            'role' => 'teacher',
            'years_experience' => 0,
            'qualification' => '',
            'subjects' => '',
            'department' => '',
            'office_hours' => '',
            'specialization' => '',
            'achievements' => ''
        ], $teacherDetails ?: []);
        
        // Refresh phone and bio
        $phone = $phone;
        $bio = $bio;
        
    } catch (Exception $e) {
        $error = "Update failed: " . $e->getMessage();
    }
}

// ===== HANDLE PASSWORD CHANGE =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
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
        // Verify current password
        if (password_verify($current_password, $teacherData['password'])) {
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);
            $updateStmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
            if ($updateStmt->execute([$hashedPassword, $teacherId])) {
                $success = "Password changed successfully!";
            } else {
                $error = "Failed to update password";
            }
        } else {
            $error = "Current password is incorrect";
        }
    }
}

// ===== GET RESOURCE STATISTICS =====
$stats = [
    'total_resources' => 0,
    'total_views' => 0,
    'total_downloads' => 0,
    'total_textbooks' => 0,
    'total_videos' => 0,
    'total_pastpapers' => 0
];

try {
    // Resources from both tables
    $resStmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM resources WHERE teacher_id = ?) as secondary_count,
            (SELECT COUNT(*) FROM primary8_resources WHERE teacher_id = ?) as primary_count
    ");
    $resStmt->execute([$teacherId, $teacherId]);
    $counts = $resStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_resources'] = ($counts['secondary_count'] ?? 0) + ($counts['primary_count'] ?? 0);
    
    // Total views
    $viewStmt = $db->prepare("
        SELECT 
            COALESCE((SELECT SUM(view_count) FROM resources WHERE teacher_id = ?), 0) as secondary_views,
            COALESCE((SELECT SUM(view_count) FROM primary8_resources WHERE teacher_id = ?), 0) as primary_views
    ");
    $viewStmt->execute([$teacherId, $teacherId]);
    $views = $viewStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_views'] = ($views['secondary_views'] ?? 0) + ($views['primary_views'] ?? 0);
    
    // Total downloads
    $downloadStmt = $db->prepare("
        SELECT 
            COALESCE((SELECT SUM(download_count) FROM resources WHERE teacher_id = ?), 0) as secondary_downloads,
            COALESCE((SELECT SUM(download_count) FROM primary8_resources WHERE teacher_id = ?), 0) as primary_downloads
    ");
    $downloadStmt->execute([$teacherId, $teacherId]);
    $downloads = $downloadStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_downloads'] = ($downloads['secondary_downloads'] ?? 0) + ($downloads['primary_downloads'] ?? 0);
    
    // Textbooks
    $textbookStmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM resources WHERE teacher_id = ? AND is_textbook = 1) as secondary_textbooks,
            (SELECT COUNT(*) FROM primary8_resources WHERE teacher_id = ? AND is_textbook = 1) as primary_textbooks
    ");
    $textbookStmt->execute([$teacherId, $teacherId]);
    $textbooks = $textbookStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_textbooks'] = ($textbooks['secondary_textbooks'] ?? 0) + ($textbooks['primary_textbooks'] ?? 0);
    
    // Videos
    $videoStmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM resources WHERE teacher_id = ? AND type = 'video') as secondary_videos,
            (SELECT COUNT(*) FROM primary8_resources WHERE teacher_id = ? AND type = 'video') as primary_videos
    ");
    $videoStmt->execute([$teacherId, $teacherId]);
    $videos = $videoStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_videos'] = ($videos['secondary_videos'] ?? 0) + ($videos['primary_videos'] ?? 0);
    
    // Past papers
    $pastPaperStmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM resources WHERE teacher_id = ? AND type = 'past_paper') as secondary_pastpapers,
            (SELECT COUNT(*) FROM primary8_resources WHERE teacher_id = ? AND type = 'past_paper') as primary_pastpapers
    ");
    $pastPaperStmt->execute([$teacherId, $teacherId]);
    $pastpapers = $pastPaperStmt->fetch(PDO::FETCH_ASSOC);
    $stats['total_pastpapers'] = ($pastpapers['secondary_pastpapers'] ?? 0) + ($pastpapers['primary_pastpapers'] ?? 0);
    
} catch (Exception $e) {
    error_log("Stats error: " . $e->getMessage());
}

// ===== Helper function to get profile picture URL (same as dashboard) =====
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/School/assets/images/default-avatar.png';
    }
    
    // Clean the path - remove any duplicate slashes and /School repetitions
    $path = str_replace('//', '/', $path);
    $path = str_replace('/School/School/', '/School/', $path);
    $path = ltrim($path, '/');
    
    // Case 1: Path already has full URL with /School
    if (strpos($path, 'School/') === 0) {
        return '/' . $path;
    }
    
    // Case 2: Path starts with uploads/
    if (strpos($path, 'uploads/') === 0) {
        return '/School/' . $path;
    }
    
    // Case 3: Path starts with /uploads/
    if (strpos($path, '/uploads/') === 0) {
        return '/School' . $path;
    }
    
    // Case 4: Just a filename
    if (strpos($path, '/') === false) {
        return '/School/uploads/profiles/' . $path;
    }
    
    // Case 5: Any other path, try to make it work
    return '/School/' . ltrim($path, '/');
}

// ===== Get the correct profile picture URL =====
$profilePictureUrl = getProfilePictureUrl($profilePicture);
$firstName = explode(' ', $fullName)[0];

// List of countries for dropdown
$countries = [
    'Kenya', 'Uganda', 'Tanzania', 'Rwanda', 'South Sudan', 
    'Nigeria', 'South Africa', 'Ghana', 'Ethiopia', 'Somalia',
    'Sudan', 'Mozambique', 'Madagascar', 'Angola', 'Cameroon',
    'Zimbabwe', 'Zambia', 'Malawi', 'Botswana', 'Namibia',
    'Other'
];

// Accessibility settings
$fontSize = isset($_GET['font']) ? $_GET['font'] : 'normal';
$highContrast = isset($_GET['contrast']) && $_GET['contrast'] == 'high';

$fontSizeClass = '';
if ($fontSize == 'large') {
    $fontSizeClass = 'font-large';
} elseif ($fontSize == 'xlarge') {
    $fontSizeClass = 'font-xlarge';
}

$contrastClass = $highContrast ? 'high-contrast' : '';

$motivationalQuotes = [
    "Your profile is your teaching identity! 🌟",
    "Track your resources, celebrate your impact! 📈",
    "Every day is a chance to inspire young minds! ✨",
    "Knowledge is the only treasure that grows when shared! 📚",
    "Your journey in education is unique - own it! 🚀"
];

$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · Teacher Profile</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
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
            --danger: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
        }

        /* High Contrast Mode */
        .high-contrast {
            --primary: #000000;
            --secondary: #006600;
            --accent: #cc0000;
            --gold: #ffaa00;
            --dark: #000000;
            --light: #ffffff;
            --text-soft: #222222;
            --surface: #ffffff;
            --bg-light: #eeeeee;
        }

        /* Font Size Classes */
        .font-large {
            font-size: 110%;
        }
        
        .font-large .stat-number {
            font-size: 2.2rem;
        }
        
        .font-xlarge {
            font-size: 120%;
        }
        
        .font-xlarge .stat-number {
            font-size: 2.4rem;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }

        body {
            background: var(--bg-light);
            color: var(--dark);
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 0 24px;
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

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .logo-icon {
            width: 80px;
            height: 79px;
            background: white;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
            overflow: hidden;
            padding: 4px;
        }

        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.1));
        }

        .logo:hover .logo-icon {
            transform: rotate(5deg) scale(1.05);
        }

        .logo-text {
            font-size: 1.75rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.5px;
        }

        .form-badge {
            display: inline-block;
            background: var(--accent);
            color: black;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-left: 12px;
        }

        .accessibility-bar {
            display: flex;
            gap: 8px;
            align-items: center;
            margin-left: 20px;
            padding-left: 20px;
            border-left: 1px solid #e2e8f0;
        }

        .accessibility-btn {
            background: transparent;
            border: 1px solid #e2e8f0;
            border-radius: 30px;
            padding: 6px 12px;
            font-size: 0.8rem;
            cursor: pointer;
            color: var(--text-soft);
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .accessibility-btn:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .accessibility-btn.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 6px 20px 6px 12px;
            background: white;
            border-radius: 50px;
            cursor: pointer;
            border: 2px solid #e2e8f0;
            transition: all 0.3s;
        }

        .profile-trigger:hover {
            border-color: var(--primary);
            box-shadow: var(--shadow);
        }

        .avatar {
            width: 38px;
            height: 38px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            overflow: hidden;
            font-size: 1rem;
        }
        
        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .user-email {
            font-size: 0.7rem;
            color: var(--text-soft);
        }

        .profile-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 10px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            min-width: 240px;
            display: none;
            z-index: 1000;
            overflow: hidden;
        }

        .profile-dropdown:hover .profile-dropdown-menu {
            display: block;
            animation: slideDown 0.2s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .dropdown-header {
            padding: 20px;
            background: var(--gradient);
            color: white;
        }

        .dropdown-header h4 {
            margin-bottom: 4px;
            font-size: 1rem;
        }

        .dropdown-header p {
            font-size: 0.8rem;
            opacity: 0.9;
        }

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--dark);
            border-bottom: 1px solid #f0f2f5;
            transition: all 0.2s;
            font-size: 0.9rem;
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
            padding-left: 24px;
        }

        .dropdown-item i {
            width: 20px;
            color: var(--primary);
        }

        .dropdown-item.active {
            background: rgba(15,71,175,0.05);
            color: var(--primary);
            font-weight: 600;
        }

        .dropdown-item.text-danger i {
            color: #ef4444;
        }

        .welcome-banner {
            background: var(--gradient);
            color: white;
            border-radius: 24px;
            padding: 32px;
            margin: 32px 0;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(15,71,175,0.2);
        }

        .welcome-banner::before {
            content: "👨‍🏫";
            position: absolute;
            right: 30px;
            bottom: 10px;
            font-size: 6rem;
            opacity: 0.1;
        }

        .welcome-content {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 15px;
        }

        .welcome-avatar {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 3px solid white;
            background: rgba(255,255,255,0.2);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
            font-weight: 600;
        }

        .welcome-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .welcome-text {
            flex: 1;
        }

        .welcome-text h1 {
            font-size: 1.8rem;
            margin-bottom: 5px;
        }

        .welcome-text p {
            font-size: 1.1rem;
            opacity: 0.95;
            font-style: italic;
        }

        .streak-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.15);
            padding: 8px 20px;
            border-radius: 40px;
            margin-top: 16px;
            font-size: 0.9rem;
            backdrop-filter: blur(10px);
        }

        /* Profile Header */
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
            box-shadow: 0 10px 20px rgba(15,71,175,0.2);
            overflow: hidden;
            position: relative;
            cursor: pointer;
            transition: all 0.3s ease;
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
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            display: inline-block;
        }

        .profile-info p {
            color: var(--text-soft);
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .badge {
            display: inline-block;
            padding: 4px 16px;
            background: var(--primary);
            color: white;
            border-radius: 40px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        .badge-warning {
            background: var(--warning);
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 24px;
            margin: 32px 0;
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
            width: 60px;
            height: 60px;
            border-radius: 18px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.8rem;
            transition: all 0.3s;
        }

        .stat-card:hover .stat-icon {
            transform: scale(1.1) rotate(5deg);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1.2;
            color: var(--primary);
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.9rem;
        }

        /* Profile Tabs */
        .profile-tabs {
            display: flex;
            gap: 12px;
            margin: 32px 0;
            border-bottom: 2px solid #eef2f6;
            padding-bottom: 12px;
            flex-wrap: wrap;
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
            font-size: 0.95rem;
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

        /* Profile Grid */
        .profile-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin: 32px 0 60px;
        }

        @media (max-width: 768px) {
            .profile-grid {
                grid-template-columns: 1fr;
            }
        }

        .card {
            background: white;
            border-radius: var(--radius-card);
            padding: 24px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .card:hover {
            box-shadow: var(--shadow-lg);
        }

        .card h2 {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            color: var(--primary);
        }

        /* Form Styles */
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
            box-shadow: 0 0 0 3px rgba(15,71,175,0.1);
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

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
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
            box-shadow: 0 10px 20px rgba(15,71,175,0.3);
        }

        .btn-secondary {
            background: #eef2f6;
            color: var(--dark);
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.9rem;
        }

        .btn-danger {
            background: var(--danger);
        }

        .btn-danger:hover {
            background: #dc2626;
        }

        /* Alerts */
        .alert {
            padding: 16px 24px;
            border-radius: 16px;
            margin: 20px 0;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
            font-weight: 500;
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid var(--danger);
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

        /* View/Edit Modes */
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

        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
            margin-bottom: 20px;
        }

        .info-item {
            padding: 16px;
            background: #f8fafd;
            border-radius: 16px;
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

        /* Modal Styles */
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
            border-color: var(--primary-dark);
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

        /* Download Items */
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

        /* Empty State */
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

        /* Progress Bars */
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

        /* Responsive */
        @media (max-width: 768px) {
            .profile-header {
                flex-direction: column;
                text-align: center;
            }
            
            .profile-info p {
                justify-content: center;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .accessibility-bar {
                margin-left: 0;
                padding-left: 0;
                border-left: none;
            }
            
            .header-content {
                flex-direction: column;
            }
            
            .user-menu {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body class="<?php echo $fontSizeClass . ' ' . $contrastClass; ?>">
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="../../index.php" class="logo">
                <div class="logo-icon">
                   <img src="../../assests/Images/ty.png" alt="ZEST SSD Logo">
                </div>
                <span class="logo-text"></span>
                <span class="form-badge">Teacher Profile</span>
            </a>
            
            <div class="user-menu">
                <div class="accessibility-bar">
                    <button class="accessibility-btn <?php echo $fontSize == 'large' ? 'active' : ''; ?>" onclick="setFontSize('large')" title="Large Text">
                        <i class="fas fa-font"></i> A
                    </button>
                    <button class="accessibility-btn <?php echo $fontSize == 'xlarge' ? 'active' : ''; ?>" onclick="setFontSize('xlarge')" title="Extra Large Text">
                        <i class="fas fa-font"></i> A+
                    </button>
                    <button class="accessibility-btn <?php echo $highContrast ? 'active' : ''; ?>" onclick="toggleHighContrast()" title="High Contrast">
                        <i class="fas fa-adjust"></i>
                    </button>
                    <button class="accessibility-btn" onclick="resetAccessibility()" title="Reset">
                        <i class="fas fa-undo-alt"></i>
                    </button>
                </div>
                
                <div class="profile-dropdown">
                    <div class="profile-trigger">
                        <div class="avatar">
                            <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                                <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                     alt="Profile" 
                                     onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                            <?php else: ?>
                                <?php echo htmlspecialchars($initials); ?>
                            <?php endif; ?>
                        </div>
                        <div class="user-info">
                            <span class="user-name"><?php echo htmlspecialchars($fullName); ?></span>
                            <span class="user-email"><?php echo htmlspecialchars($email); ?></span>
                        </div>
                        <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                    </div>
                    
                    <div class="profile-dropdown-menu">
                        <div class="dropdown-header">
                            <div style="display: flex; align-items: center; gap: 15px;">
                                <div class="avatar" style="width: 50px; height: 50px; font-size: 1.3rem;">
                                    <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                                        <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                             alt="Profile"
                                             onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($initials); ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($fullName); ?></h4>
                                    <p style="font-size: 0.8rem; opacity: 0.9;">Teacher</p>
                                </div>
                            </div>
                        </div>
                        <a href="dashboard.php" class="dropdown-item"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="upload-resource.php" class="dropdown-item"><i class="fas fa-upload"></i> Upload</a>
                        <a href="my-resources.php" class="dropdown-item"><i class="fas fa-cloud"></i> My Cloud</a>
                        <a href="announcements.php" class="dropdown-item"><i class="fas fa-bullhorn"></i> Announcements</a>
                        <a href="profile.php" class="dropdown-item active"><i class="fas fa-user-circle"></i> My Profile</a>
                        <div style="height: 1px; background: #eef2f6;"></div>
                        <a href="../../logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <div class="welcome-content">
                <div class="welcome-avatar">
                    <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                        <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                             alt="Profile"
                             onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                    <?php else: ?>
                        <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                <div class="welcome-text">
                    <h1>Welcome to Your Profile, <?php echo htmlspecialchars($firstName); ?>! 👨‍🏫</h1>
                    <p><?php echo $randomQuote; ?></p>
                </div>
            </div>
            <div class="streak-badge">
                <i class="fas fa-chart-line"></i> Impacting <?php echo $stats['total_views']; ?> student views
            </div>
        </div>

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
                <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/School/assets/images/default-avatar.png'): ?>
                    <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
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
                <h1><?php echo htmlspecialchars($fullName); ?></h1>
                <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($email); ?></p>
                <p><i class="fas fa-phone"></i> <?php echo !empty($phone) ? htmlspecialchars($phone) : 'Not set'; ?></p>
                <?php if (!empty($teacherDetails['institution'])): ?>
                    <p><i class="fas fa-building"></i> <?php echo htmlspecialchars($teacherDetails['institution']); ?></p>
                <?php endif; ?>
                <p><i class="fas fa-calendar"></i> Joined <?php echo date('F Y', strtotime($createdAt)); ?></p>
                <span class="badge"><?php echo $roleDisplay; ?></span>
                <?php if ($status !== 'active'): ?>
                    <span class="badge badge-warning"><?php echo ucfirst($status); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-book"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['total_resources']; ?></div>
                    <div class="stat-label">Resources</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-eye"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['total_views']; ?></div>
                    <div class="stat-label">Views</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-download"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['total_downloads']; ?></div>
                    <div class="stat-label">Downloads</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div>
                    <div class="stat-number"><?php echo $teacherDetails['years_experience'] ?? 0; ?></div>
                    <div class="stat-label">Years Exp</div>
                </div>
            </div>
        </div>

        <!-- Profile Tabs -->
        <div class="profile-tabs">
            <button class="tab-btn active" onclick="switchTab('profile')"><i class="fas fa-user"></i> Profile Info</button>
            <button class="tab-btn" onclick="switchTab('security')"><i class="fas fa-lock"></i> Security</button>
            <button class="tab-btn" onclick="switchTab('stats')"><i class="fas fa-chart-line"></i> Statistics</button>
            <button class="tab-btn" onclick="switchTab('achievements')"><i class="fas fa-trophy"></i> Achievements</button>
        </div>

        <!-- Profile Info Tab -->
        <div class="tab-pane active" id="profileTab">
            <div class="profile-grid">
                <!-- Edit Profile Form -->
                <div class="card">
                    <h2>
                        <i class="fas fa-user-edit"></i>
                        Professional Information
                    </h2>
                    
                    <!-- View Mode -->
                    <div id="viewMode" class="view-mode">
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label">Full Name</div>
                                <div class="info-value"><?php echo htmlspecialchars($fullName); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Email</div>
                                <div class="info-value"><?php echo htmlspecialchars($email); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Phone</div>
                                <div class="info-value"><?php echo htmlspecialchars($phone ?? 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Institution</div>
                                <div class="info-value"><?php echo htmlspecialchars($teacherDetails['institution'] ?: 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Role</div>
                                <div class="info-value"><?php echo ucfirst(str_replace('_', ' ', $teacherDetails['role'] ?? 'Teacher')); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Experience</div>
                                <div class="info-value"><?php echo $teacherDetails['years_experience'] ?? 0; ?> years</div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Qualification</div>
                                <div class="info-value"><?php echo htmlspecialchars($teacherDetails['qualification'] ?: 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Subjects</div>
                                <div class="info-value"><?php echo htmlspecialchars($teacherDetails['subjects'] ?: 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Department</div>
                                <div class="info-value"><?php echo htmlspecialchars($teacherDetails['department'] ?: 'Not set'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label">Office Hours</div>
                                <div class="info-value"><?php echo htmlspecialchars($teacherDetails['office_hours'] ?: 'Not set'); ?></div>
                            </div>
                        </div>
                        
                        <?php if (!empty($bio)): ?>
                            <div class="info-item" style="grid-column: span 2; margin-top: 16px;">
                                <div class="info-label">Bio</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($bio)); ?></div>
                            </div>
                        <?php endif; ?>
                        
                        <button class="btn" onclick="enableEdit()" style="margin-top: 20px;">
                            <i class="fas fa-pen"></i> Edit Profile
                        </button>
                    </div>

                    <!-- Edit Mode -->
                    <div id="editMode" class="edit-mode">
                        <form method="POST">
                            <input type="hidden" name="update_profile" value="1">
                            
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" class="form-control" value="<?php echo htmlspecialchars($fullName); ?>" readonly>
                                <small class="small-note">Contact admin to change name</small>
                            </div>
                            
                            <div class="form-group">
                                <label>Email</label>
                                <input type="email" class="form-control" value="<?php echo htmlspecialchars($email); ?>" readonly>
                            </div>
                            
                            <div class="form-group">
                                <label>Phone Number</label>
                                <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($phone ?? ''); ?>" placeholder="e.g., 0712345678">
                            </div>
                            
                            <div class="form-group">
                                <label>Institution</label>
                                <input type="text" name="institution" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['institution'] ?? ''); ?>" placeholder="School/University name">
                            </div>
                            
                            <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div class="form-group">
                                    <label>Role</label>
                                    <select name="teacher_role" class="form-control">
                                        <option value="teacher" <?php echo ($teacherDetails['role'] ?? '') === 'teacher' ? 'selected' : ''; ?>>Teacher</option>
                                        <option value="senior_teacher" <?php echo ($teacherDetails['role'] ?? '') === 'senior_teacher' ? 'selected' : ''; ?>>Senior Teacher</option>
                                        <option value="head_teacher" <?php echo ($teacherDetails['role'] ?? '') === 'head_teacher' ? 'selected' : ''; ?>>Head Teacher</option>
                                        <option value="lecturer" <?php echo ($teacherDetails['role'] ?? '') === 'lecturer' ? 'selected' : ''; ?>>Lecturer</option>
                                    </select>
                                </div>
                                
                                <div class="form-group">
                                    <label>Years Experience</label>
                                    <input type="number" name="years_experience" class="form-control" value="<?php echo $teacherDetails['years_experience'] ?? 0; ?>" min="0" max="50">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>Qualification</label>
                                <input type="text" name="qualification" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['qualification'] ?? ''); ?>" placeholder="e.g., B.Ed, M.Sc, PhD">
                            </div>
                            
                            <div class="form-row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                                <div class="form-group">
                                    <label>Subjects</label>
                                    <input type="text" name="subjects" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['subjects'] ?? ''); ?>" placeholder="e.g., Mathematics, Physics">
                                </div>
                                
                                <div class="form-group">
                                    <label>Department</label>
                                    <input type="text" name="department" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['department'] ?? ''); ?>" placeholder="e.g., Science Department">
                                </div>
                            </div>
                            
                            <div class="form-group">
                                <label>Office Hours</label>
                                <input type="text" name="office_hours" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['office_hours'] ?? ''); ?>" placeholder="e.g., Mon-Wed 2-4 PM">
                            </div>
                            
                            <div class="form-group">
                                <label>Specialization</label>
                                <input type="text" name="specialization" class="form-control" value="<?php echo htmlspecialchars($teacherDetails['specialization'] ?? ''); ?>" placeholder="e.g., Pure Mathematics, Quantum Physics">
                            </div>
                            
                            <div class="form-group">
                                <label>Achievements</label>
                                <textarea name="achievements" class="form-control" rows="2" placeholder="e.g., Best Teacher Award 2023"><?php echo htmlspecialchars($teacherDetails['achievements'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="form-group">
                                <label>Bio</label>
                                <textarea name="bio" class="form-control" rows="3" placeholder="Tell us about yourself..."><?php echo htmlspecialchars($bio); ?></textarea>
                            </div>
                            
                            <div style="display: flex; gap: 12px;">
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

                <!-- Quick Stats Card -->
                <div class="card">
                    <h2>
                        <i class="fas fa-chart-pie"></i>
                        Resource Breakdown
                    </h2>
                    
                    <div style="padding: 20px;">
                        <div class="progress-item">
                            <div class="progress-header">
                                <span>Textbooks</span>
                                <strong><?php echo $stats['total_textbooks']; ?></strong>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $stats['total_resources'] > 0 ? ($stats['total_textbooks'] / $stats['total_resources'] * 100) : 0; ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="progress-item">
                            <div class="progress-header">
                                <span>Videos</span>
                                <strong><?php echo $stats['total_videos']; ?></strong>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $stats['total_resources'] > 0 ? ($stats['total_videos'] / $stats['total_resources'] * 100) : 0; ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="progress-item">
                            <div class="progress-header">
                                <span>Past Papers</span>
                                <strong><?php echo $stats['total_pastpapers']; ?></strong>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo $stats['total_resources'] > 0 ? ($stats['total_pastpapers'] / $stats['total_resources'] * 100) : 0; ?>%;"></div>
                            </div>
                        </div>
                        
                        <?php if (!empty($teacherDetails['specialization'])): ?>
                            <div style="margin-top: 30px;">
                                <h3 style="margin-bottom: 16px; font-size: 1.1rem;">Specialization</h3>
                                <p style="color: var(--text-soft);"><?php echo htmlspecialchars($teacherDetails['specialization']); ?></p>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($teacherDetails['achievements'])): ?>
                            <div style="margin-top: 20px;">
                                <h3 style="margin-bottom: 16px; font-size: 1.1rem;">Achievements</h3>
                                <p style="color: var(--text-soft);"><?php echo htmlspecialchars($teacherDetails['achievements']); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Security Tab -->
        <div class="tab-pane" id="securityTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-lock"></i>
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
                        <i class="fas fa-shield-alt"></i>
                        Account Security
                    </h2>
                    <div class="empty-state">
                        <i class="fas fa-check-circle" style="color: #10b981; font-size: 4rem;"></i>
                        <h3 style="margin: 16px 0;">Your account is secure</h3>
                        <p style="color: var(--text-soft);">Remember to log out on shared devices</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Tab -->
        <div class="tab-pane" id="statsTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-chart-line"></i>
                        Teaching Impact
                    </h2>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; padding: 20px;">
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $stats['total_resources']; ?>
                            </div>
                            <div style="color: var(--text-soft);">Total Resources</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $stats['total_views']; ?>
                            </div>
                            <div style="color: var(--text-soft);">Student Views</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $stats['total_downloads']; ?>
                            </div>
                            <div style="color: var(--text-soft);">Downloads</div>
                        </div>
                        <div style="text-align: center;">
                            <div style="font-size: 2.5rem; font-weight: 700; color: var(--primary);">
                                <?php echo $stats['total_resources'] > 0 ? round(($stats['total_views'] + $stats['total_downloads']) / $stats['total_resources']) : 0; ?>
                            </div>
                            <div style="color: var(--text-soft);">Avg Engagement</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <h2>
                        <i class="fas fa-clock"></i>
                        Account Info
                    </h2>
                    <div style="padding: 20px;">
                        <p style="margin-bottom: 12px;"><strong>Member since:</strong> <?php echo date('F j, Y', strtotime($createdAt)); ?></p>
                        <p><strong>Last updated:</strong> <?php echo isset($teacherData['updated_at']) ? date('F j, Y', strtotime($teacherData['updated_at'])) : 'Today'; ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Achievements Tab -->
        <div class="tab-pane" id="achievementsTab">
            <div class="profile-grid">
                <div class="card">
                    <h2>
                        <i class="fas fa-trophy" style="color: #fbbf24;"></i>
                        My Achievements
                    </h2>
                    <div style="padding: 20px;">
                        <?php if ($stats['total_resources'] >= 100): ?>
                            <div class="achievement-item" style="margin-bottom: 20px; padding: 16px; background: #fef3c7; border-radius: 16px;">
                                <i class="fas fa-crown" style="color: #f59e0b; font-size: 2rem; margin-bottom: 8px;"></i>
                                <h3>Master Educator</h3>
                                <p>Uploaded 100+ resources</p>
                            </div>
                        <?php elseif ($stats['total_resources'] >= 50): ?>
                            <div class="achievement-item" style="margin-bottom: 20px; padding: 16px; background: #e0f2fe; border-radius: 16px;">
                                <i class="fas fa-medal" style="color: #0284c7; font-size: 2rem; margin-bottom: 8px;"></i>
                                <h3>Expert Teacher</h3>
                                <p>Uploaded 50+ resources</p>
                            </div>
                        <?php elseif ($stats['total_resources'] >= 25): ?>
                            <div class="achievement-item" style="margin-bottom: 20px; padding: 16px; background: #dcfce7; border-radius: 16px;">
                                <i class="fas fa-award" style="color: #16a34a; font-size: 2rem; margin-bottom: 8px;"></i>
                                <h3>Dedicated Educator</h3>
                                <p>Uploaded 25+ resources</p>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <i class="fas fa-trophy" style="color: #fbbf24; font-size: 3rem;"></i>
                                <p style="margin-top: 16px;">Upload more resources to earn achievements!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <h2>
                        <i class="fas fa-star" style="color: #fbbf24;"></i>
                        Next Achievements
                    </h2>
                    <div style="padding: 20px;">
                        <div class="progress-item">
                            <div class="progress-header">
                                <strong>Upload 25 resources</strong>
                                <span><?php echo min($stats['total_resources'], 25); ?>/25</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(($stats['total_resources'] / 25) * 100, 100); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="progress-item">
                            <div class="progress-header">
                                <strong>Reach 1000 views</strong>
                                <span><?php echo min($stats['total_views'], 1000); ?>/1000</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(($stats['total_views'] / 1000) * 100, 100); ?>%;"></div>
                            </div>
                        </div>
                        
                        <div class="progress-item">
                            <div class="progress-header">
                                <strong>Get 500 downloads</strong>
                                <span><?php echo min($stats['total_downloads'], 500); ?>/500</span>
                            </div>
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?php echo min(($stats['total_downloads'] / 500) * 100, 100); ?>%;"></div>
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
            
            <div style="display: flex; gap: 12px; margin-top: 20px;">
                <button type="submit" class="btn" style="flex: 1;" id="uploadBtn">
                    <i class="fas fa-upload"></i> Upload
                </button>
                <button type="button" class="btn btn-secondary" onclick="hideAvatarUpload()">Cancel</button>
            </div>
        </form>
    </div>

    <script>
        // Accessibility Functions
        function setFontSize(size) {
            const url = new URL(window.location.href);
            url.searchParams.set('font', size);
            window.location.href = url.toString();
        }

        function toggleHighContrast() {
            const url = new URL(window.location.href);
            const currentContrast = url.searchParams.get('contrast');
            if (currentContrast === 'high') {
                url.searchParams.delete('contrast');
            } else {
                url.searchParams.set('contrast', 'high');
            }
            window.location.href = url.toString();
        }

        function resetAccessibility() {
            const url = new URL(window.location.href);
            url.searchParams.delete('font');
            url.searchParams.delete('contrast');
            window.location.href = url.toString();
        }

        // Tab switching
        function switchTab(tab) {
            const tabs = ['profile', 'security', 'stats', 'achievements'];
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
            
            // Update URL with tab parameter
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.pushState({}, '', url);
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
                
                // Check file size
                if (file.size > 2 * 1024 * 1024) {
                    alert('File size must be less than 2MB');
                    input.value = '';
                    return;
                }
                
                // Check file type
                const validTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
                if (!validTypes.includes(file.type)) {
                    alert('Please upload a valid image file (JPG, PNG, GIF)');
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
                    alert('Please drop an image file');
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
            // Check if URL has tab parameter
            const urlParams = new URLSearchParams(window.location.search);
            const tab = urlParams.get('tab');
            if (tab && ['profile', 'security', 'stats', 'achievements'].includes(tab)) {
                switchTab(tab);
            }
        });
    </script>
</body>
</html>