<?php
// Save as: /dashboards/secondary/upload.php
session_start();
require_once __DIR__ . '/../../config/config.php';

// Auth check
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// Check if user is student
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: /index.php');
    exit();
}

// Check education level
if (!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'secondary') {
    $level = $_SESSION['education_level'] ?? '';
    if ($level === 'primary8' || $level === 'primary') {
        header("Location: /dashboards/primary/dashboard.php");
    } else {
        session_destroy();
        header("Location: /login.php?error=invalid_level");
    }
    exit();
}

// Increase PHP limits
ini_set('upload_max_filesize', '50M');
ini_set('post_max_size', '50M');
ini_set('max_execution_time', '300');
ini_set('memory_limit', '256M');

$db = getDBConnection();
$userId = $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? 'Student';

// Get user's upload quota and usage
$userQuota = 104857600; // 100MB default
$uploadsThisMonth = 0;
$lastReset = date('Y-m-d');

try {
    $stmt = $db->prepare("SELECT upload_quota, uploads_this_month, last_upload_reset FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $userQuota = $userData['upload_quota'] ?? 104857600;
        $uploadsThisMonth = $userData['uploads_this_month'] ?? 0;
        $lastReset = $userData['last_upload_reset'] ?? date('Y-m-d');
        
        // Reset monthly counter if it's a new month
        $currentMonth = date('Y-m');
        $lastMonth = date('Y-m', strtotime($lastReset));
        if ($currentMonth !== $lastMonth) {
            $uploadsThisMonth = 0;
            $updateStmt = $db->prepare("UPDATE users SET uploads_this_month = 0, last_upload_reset = ? WHERE id = ?");
            $updateStmt->execute([date('Y-m-d'), $userId]);
        }
    }
} catch (Exception $e) {
    error_log("Error fetching quota: " . $e->getMessage());
}

// Get user's total uploaded size
$totalUploadedSize = 0;
try {
    $sizeStmt = $db->prepare("SELECT SUM(file_size) as total FROM student_uploads WHERE student_id = ? AND status != 'rejected'");
    $sizeStmt->execute([$userId]);
    $sizeData = $sizeStmt->fetch(PDO::FETCH_ASSOC);
    $totalUploadedSize = $sizeData['total'] ?? 0;
    
    // Also count pending uploads
    $pendingStmt = $db->prepare("SELECT SUM(file_size) as total FROM student_uploads WHERE student_id = ? AND status = 'pending'");
    $pendingStmt->execute([$userId]);
    $pendingData = $pendingStmt->fetch(PDO::FETCH_ASSOC);
    $totalUploadedSize += $pendingData['total'] ?? 0;
} catch (Exception $e) {
    error_log("Error calculating total size: " . $e->getMessage());
}

$remainingQuota = $userQuota - $totalUploadedSize;
$quotaPercentage = ($totalUploadedSize / $userQuota) * 100;
$uploadLimit = 5; // Max 5 uploads per month (can be adjusted)
$uploadsRemaining = max(0, $uploadLimit - $uploadsThisMonth);

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $subject = $_POST['subject'] ?? '';
    $form = $_POST['form'] ?? '';
    $resourceType = $_POST['resource_type'] ?? 'document';
    
    // Validation
    if (empty($title)) {
        $error = "Title is required";
    } elseif (empty($subject)) {
        $error = "Please select a subject";
    } elseif (empty($form)) {
        $error = "Please select form level";
    } elseif ($uploadsThisMonth >= $uploadLimit) {
        $error = "You have reached the maximum upload limit for this month ($uploadLimit uploads). Please try again next month.";
    } elseif ($remainingQuota <= 0) {
        $error = "You have exceeded your storage quota. Please contact admin to increase your quota.";
    } else {
        // Handle file upload
        $fileKey = 'upload_file';
        if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] === UPLOAD_ERR_NO_FILE) {
            $error = "Please select a file to upload";
        } else {
            $file = $_FILES[$fileKey];
            
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $uploadErrors = [
                    1 => "File exceeds upload_max_filesize (PHP limit)",
                    2 => "File exceeds MAX_FILE_SIZE (HTML form limit)",
                    3 => "File was only partially uploaded",
                    4 => "No file was uploaded",
                    6 => "Missing temporary folder",
                    7 => "Failed to write file to disk",
                    8 => "A PHP extension stopped the upload"
                ];
                $error = "File upload error: " . ($uploadErrors[$file['error']] ?? "Code: " . $file['error']);
            } elseif ($file['size'] > 50 * 1024 * 1024) { // 50MB max
                $error = "File size exceeds 50MB limit. Current size: " . round($file['size'] / (1024 * 1024), 2) . "MB";
            } elseif ($file['size'] > $remainingQuota) {
                $error = "File size exceeds your remaining quota. Available: " . formatFileSize($remainingQuota);
            } else {
                // Validate file type
                $allowedTypes = [
                    'application/pdf',
                    'application/msword',
                    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    'application/vnd.ms-excel',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'application/vnd.ms-powerpoint',
                    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                    'image/jpeg',
                    'image/png',
                    'image/gif',
                    'text/plain'
                ];
                
                $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $allowedExts = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'gif', 'txt'];
                
                if (!in_array($extension, $allowedExts)) {
                    $error = "Invalid file type. Allowed: " . implode(', ', $allowedExts);
                } else {
                    // Create upload directory
                    $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/student_uploads/';
                    if (!is_dir($uploadDir)) {
                        mkdir($uploadDir, 0755, true);
                    }
                    
                    // Generate unique filename
                    $filename = 'student_' . $userId . '_' . time() . '_' . uniqid() . '.' . $extension;
                    $uploadPath = $uploadDir . $filename;
                    
                    if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                        $filePath = 'uploads/student_uploads/' . $filename;
                        
                        // Determine document type
                        $type = 'document';
                        $titleLower = strtolower($title);
                        if (strpos($titleLower, 'past paper') !== false || strpos($titleLower, 'exam') !== false) {
                            $type = 'past_paper';
                        } elseif (strpos($titleLower, 'note') !== false) {
                            $type = 'note';
                        } elseif (strpos($titleLower, 'assignment') !== false) {
                            $type = 'assignment';
                        } elseif ($resourceType === 'video') {
                            $type = 'video';
                        }
                        
                        // Insert into database
                        $stmt = $db->prepare("
                            INSERT INTO student_uploads 
                            (student_id, title, description, subject, education_level, form, type, file_path, file_size, file_extension, status) 
                            VALUES (?, ?, ?, ?, 'secondary', ?, ?, ?, ?, ?, 'pending')
                        ");
                        
                        $params = [
                            $userId, $title, $description, $subject, $form, 
                            $type, $filePath, $file['size'], $extension
                        ];
                        
                        if ($stmt->execute($params)) {
                            $uploadId = $db->lastInsertId();
                            
                            // Update user's upload count
                            $updateStmt = $db->prepare("UPDATE users SET uploads_this_month = uploads_this_month + 1 WHERE id = ?");
                            $updateStmt->execute([$userId]);
                            
                            $success = "Your document has been uploaded successfully and is pending review by an administrator. You will be notified once it's approved.";
                            
                            // Log the upload
                            error_log("Student $userId uploaded file: $filename");
                        } else {
                            $error = "Failed to save upload information to database";
                            unlink($uploadPath);
                        }
                    } else {
                        $error = "Failed to move uploaded file. Check directory permissions.";
                    }
                }
            }
        }
    }
}

function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// Get user's previous uploads
$userUploads = [];
try {
    $stmt = $db->prepare("
        SELECT * FROM student_uploads 
        WHERE student_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$userId]);
    $userUploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching uploads: " . $e->getMessage());
}

// Subject list for secondary
$subjects = [
    'Mathematics' => 'fa-calculator',
    'English' => 'fa-language',
    'Kiswahili' => 'fa-language',
    'Physics' => 'fa-atom',
    'Chemistry' => 'fa-flask',
    'Biology' => 'fa-dna',
    'History' => 'fa-landmark',
    'Geography' => 'fa-mountain',
    'CRE' => 'fa-church',
    'IRE' => 'fa-mosque',
    'Business Studies' => 'fa-briefcase',
    'Agriculture' => 'fa-seedling',
    'Computer Studies' => 'fa-laptop'
];

// Get user profile picture
$profilePicture = '';
$initials = '';
try {
    $stmt = $db->prepare("SELECT profile_picture, full_name FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $profilePicture = $user['profile_picture'] ?? '';
        $userName = $user['full_name'] ?? $userName;
        $nameParts = explode(' ', $userName);
        $initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
    }
} catch (Exception $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}

function getStatusBadge($status) {
    $badges = [
        'pending' => '<span class="status-badge pending"><i class="fas fa-clock"></i> Pending Review</span>',
        'approved' => '<span class="status-badge approved"><i class="fas fa-check-circle"></i> Approved</span>',
        'rejected' => '<span class="status-badge rejected"><i class="fas fa-times-circle"></i> Rejected</span>',
        'published' => '<span class="status-badge published"><i class="fas fa-globe"></i> Published</span>'
    ];
    return $badges[$status] ?? '<span class="status-badge">' . ucfirst($status) . '</span>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Document - Student Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --gradient-hover: linear-gradient(135deg, #1e40af 0%, #059669 50%, #dc2626 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --radius-card: 24px;
            --text-dark: #0f172a;
            --text-soft: #5e6f8d;
            --surface: #ffffff;
            --bg-light: #f8fafd;
            --danger: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
            --info: #3b82f6;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-light);
            color: var(--text-dark);
            min-height: 100vh;
        }

        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 50;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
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

        .nav-links {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .nav-link {
            padding: 10px 20px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.2s;
            color: var(--text-soft);
            text-decoration: none;
        }

        .nav-link:hover, .nav-link.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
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
        }
        
        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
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

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 20px;
            text-decoration: none;
            color: var(--text-dark);
            border-bottom: 1px solid #f0f2f5;
            transition: all 0.2s;
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
        }

        .upload-card {
            background: var(--surface);
            border-radius: var(--radius-card);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin: 32px 0;
        }

        .upload-header {
            padding: 24px;
            background: var(--gradient);
            color: white;
        }

        .upload-header h1 {
            font-size: 1.8rem;
            margin-bottom: 8px;
        }

        .upload-body {
            padding: 32px;
        }

        .quota-card {
            background: linear-gradient(135deg, #f0f9ff 0%, #e6f7ff 100%);
            border-radius: 20px;
            padding: 20px;
            margin-bottom: 30px;
            border: 1px solid rgba(15,71,175,0.2);
        }

        .quota-stats {
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 15px;
        }

        .quota-stat {
            flex: 1;
            text-align: center;
        }

        .quota-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }

        .quota-label {
            color: var(--text-soft);
            font-size: 0.85rem;
            margin-top: 5px;
        }

        .progress-bar {
            height: 8px;
            background: #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
            margin: 15px 0;
        }

        .progress-fill {
            height: 100%;
            background: var(--gradient);
            width: 0%;
            transition: width 0.3s ease;
            border-radius: 10px;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
        }

        .form-group label i {
            margin-right: 8px;
            color: var(--primary);
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .file-upload-area {
            position: relative;
            border: 2px dashed var(--primary);
            border-radius: 16px;
            padding: 40px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: #f8fafd;
        }

        .file-upload-area:hover {
            background: #f1f5f9;
            border-color: var(--secondary);
        }

        .file-upload-area i {
            font-size: 3rem;
            color: var(--primary);
            margin-bottom: 16px;
        }

        .file-upload-area input {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .file-info {
            display: none;
            margin-top: 16px;
            padding: 16px;
            background: #e8f5e9;
            border-radius: 12px;
            border-left: 4px solid var(--success);
        }

        .file-info.active {
            display: block;
        }

        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 24px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 32px;
            border: none;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 1rem;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--gradient);
            color: white;
            flex: 1;
        }

        .btn-primary:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            background: #e2e8f0;
            color: var(--text-dark);
        }

        .btn-secondary:hover {
            background: #cbd5e1;
        }

        .alert {
            padding: 16px;
            border-radius: 12px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid var(--danger);
        }

        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid var(--warning);
        }

        .uploads-table {
            width: 100%;
            overflow-x: auto;
            margin-top: 32px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        th, td {
            padding: 16px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        th {
            background: #f8fafd;
            font-weight: 600;
            color: var(--text-dark);
        }

        tr:hover {
            background: #f8fafd;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-badge.pending {
            background: #fff3cd;
            color: #856404;
        }

        .status-badge.approved {
            background: #d4edda;
            color: #155724;
        }

        .status-badge.rejected {
            background: #f8d7da;
            color: #721c24;
        }

        .status-badge.published {
            background: #d1ecf1;
            color: #0c5460;
        }

        .admin-note {
            font-size: 0.8rem;
            color: var(--text-soft);
            margin-top: 4px;
        }

        .file-link {
            color: var(--primary);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .file-link:hover {
            text-decoration: underline;
        }

        @media (max-width: 768px) {
            .container { padding: 0 16px; }
            .quota-stats { flex-direction: column; }
            .btn-group { flex-direction: column; }
            th, td { padding: 12px; font-size: 0.85rem; }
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
                <span class="form-badge">Student Upload</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="upload.php" class="nav-link active">Upload</a>
                <a href="my-uploads.php" class="nav-link">My Uploads</a>
                <a href="profile.php" class="nav-link">Profile</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePicture) && file_exists($_SERVER['DOCUMENT_ROOT'] . '/' . $profilePicture)): ?>
                            <img src="/<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile">
                        <?php else: ?>
                            <?php echo htmlspecialchars($initials ?: 'S'); ?>
                        <?php endif; ?>
                    </div>
                    <div class="user-info">
                        <span class="user-name"><?php echo htmlspecialchars($userName); ?></span>
                    </div>
                    <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                </div>
                <div class="profile-dropdown-menu">
                    <div class="dropdown-header">
                        <h4><?php echo htmlspecialchars($userName); ?></h4>
                        <p>Secondary Student</p>
                    </div>
                    <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                    <a href="my-uploads.php" class="dropdown-item"><i class="fas fa-upload"></i> My Uploads</a>
                    <div style="height: 1px; background: #eef2f6;"></div>
                    <a href="/logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <div class="upload-card">
            <div class="upload-header">
                <h1><i class="fas fa-cloud-upload-alt"></i> Upload Document</h1>
                <p>Share your educational resources with the community. All uploads will be reviewed by administrators.</p>
            </div>
            <div class="upload-body">
                <!-- Quota Information -->
                <div class="quota-card">
                    <div class="quota-stats">
                        <div class="quota-stat">
                            <div class="quota-number"><?php echo formatFileSize($totalUploadedSize); ?></div>
                            <div class="quota-label">Used Storage</div>
                        </div>
                        <div class="quota-stat">
                            <div class="quota-number"><?php echo formatFileSize($remainingQuota); ?></div>
                            <div class="quota-label">Remaining Storage</div>
                        </div>
                        <div class="quota-stat">
                            <div class="quota-number"><?php echo $uploadsRemaining; ?></div>
                            <div class="quota-label">Uploads Remaining (This Month)</div>
                        </div>
                    </div>
                    <div class="progress-bar">
                        <div class="progress-fill" style="width: <?php echo min(100, $quotaPercentage); ?>%"></div>
                    </div>
                    <small style="color: var(--text-soft);">
                        <i class="fas fa-info-circle"></i> You can upload up to <?php echo formatFileSize($userQuota); ?> total and <?php echo $uploadLimit; ?> files per month.
                        All uploads require admin approval before being published.
                    </small>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                    </div>
                <?php endif; ?>

                <?php if ($uploadsRemaining <= 0): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-hourglass-end"></i> You have reached your monthly upload limit. Please wait until next month to upload more files.
                    </div>
                <?php elseif ($remainingQuota <= 0): ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-database"></i> You have exceeded your storage quota. Please contact an administrator to increase your quota.
                    </div>
                <?php else: ?>
                    <form method="POST" enctype="multipart/form-data" id="uploadForm">
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Resource Type</label>
                            <select name="resource_type" class="form-control" required>
                                <option value="document">Document</option>
                                <option value="past_paper">Past Paper</option>
                                <option value="note">Notes</option>
                                <option value="assignment">Assignment</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-book"></i> Subject *</label>
                            <select name="subject" class="form-control" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $subject => $icon): ?>
                                    <option value="<?php echo $subject; ?>"><?php echo $subject; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-layer-group"></i> Form Level *</label>
                            <select name="form" class="form-control" required>
                                <option value="">-- Select Form --</option>
                                <option value="Form 1">Form 1</option>
                                <option value="Form 2">Form 2</option>
                                <option value="Form 3">Form 3</option>
                                <option value="Form 4">Form 4</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-heading"></i> Title *</label>
                            <input type="text" name="title" class="form-control" 
                                   placeholder="e.g., Mathematics Form 2 Notes - Algebra" required>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-align-left"></i> Description</label>
                            <textarea name="description" class="form-control" 
                                      placeholder="Describe what this resource contains..."></textarea>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-file"></i> File * (Max 50MB)</label>
                            <div class="file-upload-area" id="uploadArea">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <h3>Click or drag to upload</h3>
                                <p>PDF, Word, Excel, PowerPoint, Images, Text files (Up to 50MB)</p>
                                <input type="file" name="upload_file" id="uploadFile" required
                                       accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.jpg,.jpeg,.png,.gif,.txt">
                            </div>
                            <div class="file-info" id="fileInfo">
                                <div><strong>Selected:</strong> <span id="fileName"></span></div>
                                <div><strong>Size:</strong> <span id="fileSize"></span></div>
                                <div><strong>Type:</strong> <span id="fileType"></span></div>
                            </div>
                        </div>

                        <div class="btn-group">
                            <button type="submit" class="btn btn-primary" id="submitBtn">
                                <i class="fas fa-upload"></i> Submit for Review
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="resetForm()">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                        </div>
                    </form>
                <?php endif; ?>

                <!-- Recent Uploads -->
                <?php if (!empty($userUploads)): ?>
                <div class="uploads-table">
                    <h3 style="margin: 24px 0 16px;"><i class="fas fa-history"></i> Your Recent Uploads</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Subject</th>
                                <th>Form</th>
                                <th>Status</th>
                                <th>Uploaded</th>
                                <th>File</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userUploads as $upload): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($upload['title']); ?></strong></td>
                                <td><?php echo htmlspecialchars($upload['subject']); ?></td>
                                <td><?php echo htmlspecialchars($upload['form']); ?></td>
                                <td><?php echo getStatusBadge($upload['status']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($upload['created_at'])); ?></td>
                                <td>
                                    <?php if ($upload['status'] === 'approved' || $upload['status'] === 'published'): ?>
                                        <a href="/<?php echo $upload['file_path']; ?>" class="file-link" target="_blank">
                                            <i class="fas fa-download"></i> View
                                        </a>
                                    <?php else: ?>
                                        <span style="color: var(--text-soft);"><i class="fas fa-lock"></i> Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php if (!empty($upload['admin_notes'])): ?>
                            <tr class="admin-note-row">
                                <td colspan="6" class="admin-note">
                                    <i class="fas fa-comment"></i> Admin note: <?php echo htmlspecialchars($upload['admin_notes']); ?>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        const fileInput = document.getElementById('uploadFile');
        const fileInfo = document.getElementById('fileInfo');
        const fileName = document.getElementById('fileName');
        const fileSize = document.getElementById('fileSize');
        const fileType = document.getElementById('fileType');
        const uploadArea = document.getElementById('uploadArea');
        const submitBtn = document.getElementById('submitBtn');
        const uploadForm = document.getElementById('uploadForm');

        // File input change handler
        fileInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const fileSizeMB = file.size / (1024 * 1024);
                
                if (fileSizeMB > 50) {
                    alert('File size exceeds 50MB limit. Current size: ' + fileSizeMB.toFixed(2) + 'MB');
                    this.value = '';
                    fileInfo.classList.remove('active');
                    return;
                }
                
                fileName.textContent = file.name;
                fileSize.textContent = formatBytes(file.size);
                fileType.textContent = file.type || 'unknown';
                fileInfo.classList.add('active');
            }
        });

        // Drag and drop
        uploadArea.addEventListener('dragover', (e) => {
            e.preventDefault();
            uploadArea.style.background = '#f1f5f9';
            uploadArea.style.borderColor = 'var(--secondary)';
        });

        uploadArea.addEventListener('dragleave', () => {
            uploadArea.style.background = '#f8fafd';
            uploadArea.style.borderColor = 'var(--primary)';
        });

        uploadArea.addEventListener('drop', (e) => {
            e.preventDefault();
            uploadArea.style.background = '#f8fafd';
            uploadArea.style.borderColor = 'var(--primary)';
            
            const file = e.dataTransfer.files[0];
            if (file && fileInput) {
                fileInput.files = e.dataTransfer.files;
                fileInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        // Form submission
        uploadForm.addEventListener('submit', function(e) {
            if (!fileInput.files[0]) {
                e.preventDefault();
                alert('Please select a file to upload');
                return;
            }
            
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
        });

        // Reset form
        function resetForm() {
            fileInput.value = '';
            fileInfo.classList.remove('active');
            document.querySelectorAll('input, select, textarea').forEach(field => {
                if (field.tagName !== 'BUTTON') {
                    field.value = '';
                }
            });
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-upload"></i> Submit for Review';
        }

        function formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        // Auto-hide alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>