<?php
// Save as: /dashboards/admin/dashboard.php
session_start();

// ===== FIXED PATHS - Use absolute paths =====
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

$db = Database::getInstance()->getConnection();
$adminId = $_SESSION['user_id'];
$adminName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin';

// ============== NOTIFICATION SYSTEM ==============
// Create notifications table if it doesn't exist
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS admin_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            type VARCHAR(50) NOT NULL,
            title VARCHAR(255) NOT NULL,
            message TEXT NOT NULL,
            data TEXT,
            is_read TINYINT DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_is_read (is_read),
            INDEX idx_type (type),
            INDEX idx_created (created_at)
        )
    ");
    
    // Check if trigger exists (MySQL doesn't have IF NOT EXISTS for triggers)
    $triggerCheck = $db->query("SHOW TRIGGERS LIKE 'teacher_registration_notification'");
    if ($triggerCheck->rowCount() == 0) {
        // Create trigger for new teacher registrations
        $db->exec("
            CREATE TRIGGER teacher_registration_notification 
            AFTER INSERT ON users
            FOR EACH ROW
            BEGIN
                IF NEW.role = 'teacher' AND NEW.status = 'pending' THEN
                    INSERT INTO admin_notifications (type, title, message, data)
                    VALUES (
                        'teacher_registration',
                        'New Teacher Registration',
                        CONCAT('A new teacher \"', NEW.full_name, '\" has registered and needs approval.'),
                        CONCAT('{\"user_id\":', NEW.id, ',\"name\":\"', NEW.full_name, '\",\"email\":\"', NEW.email, '\"}')
                    );
                END IF;
            END
        ");
    }
} catch (Exception $e) {
    error_log("Notification setup error: " . $e->getMessage());
}

// Get unread notifications count
$unreadCount = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) FROM admin_notifications WHERE is_read = 0");
    $stmt->execute();
    $unreadCount = $stmt->fetchColumn();
} catch (Exception $e) {
    error_log("Error fetching notification count: " . $e->getMessage());
}

// Get recent notifications
$notifications = [];
try {
    $stmt = $db->prepare("
        SELECT * FROM admin_notifications 
        ORDER BY created_at DESC 
        LIMIT 20
    ");
    $stmt->execute();
    $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching notifications: " . $e->getMessage());
}

// Get admin's profile picture
$profilePicture = '';
try {
    $stmt = $db->prepare("SELECT profile_picture, full_name, email FROM users WHERE id = ?");
    $stmt->execute([$adminId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $adminName = $userData['full_name'] ?? $adminName;
        $profilePicture = $userData['profile_picture'] ?? '';
    }
} catch (Exception $e) {
    error_log("Error fetching profile: " . $e->getMessage());
}

// Function to get profile picture URL
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/assets/images/default-avatar.png';
    }
    
    // Remove any /School references
    $path = str_replace('/School/', '/', $path);
    $path = str_replace('/School/School/', '/', $path);
    
    // If path starts with uploads, add slash
    if (strpos($path, 'uploads/') === 0) {
        return '/' . $path;
    }
    
    // If path starts with /uploads, keep as is
    if (strpos($path, '/uploads/') === 0) {
        return $path;
    }
    
    // If just a filename
    if (strpos($path, '/') === false && !empty($path)) {
        return '/uploads/profiles/' . $path;
    }
    
    // Default
    return '/assets/images/default-avatar.png';
}

$profilePictureUrl = getProfilePictureUrl($profilePicture);

// Get initials for avatar
$nameParts = explode(' ', trim($adminName));
$initials = '';
foreach ($nameParts as $part) {
    if (!empty($part)) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
$initials = substr($initials, 0, 2);
if (empty($initials)) {
    $initials = 'A';
}

// Helper function for time elapsed
function time_elapsed_string($datetime, $full = false) {
    $now = new DateTime();
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);
    
    $diff->w = floor($diff->d / 7);
    $diff->d -= $diff->w * 7;
    
    $string = array(
        'y' => 'year',
        'm' => 'month',
        'w' => 'week',
        'd' => 'day',
        'h' => 'hour',
        'i' => 'minute',
        's' => 'second',
    );
    
    foreach ($string as $k => &$v) {
        if ($diff->$k) {
            $v = $diff->$k . ' ' . $v . ($diff->$k > 1 ? 's' : '');
        } else {
            unset($string[$k]);
        }
    }
    
    if (!$full) $string = array_slice($string, 0, 1);
    return $string ? implode(', ', $string) . ' ago' : 'just now';
}

function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// ============== ANNOUNCEMENT SYSTEM ==============
$announcementError = '';
$announcementSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'create_announcement') {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $targetAudience = $_POST['target_audience'] ?? 'all';
        $priority = $_POST['priority'] ?? 'normal';
        $sendEmail = isset($_POST['send_email']) ? 1 : 0;
        $expiryDate = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        
        if (empty($title) || empty($content)) {
            $announcementError = 'Title and content are required';
        } else {
            try {
                // Create announcements table if it doesn't exist
                $db->exec("
                    CREATE TABLE IF NOT EXISTS announcements (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        title VARCHAR(255) NOT NULL,
                        content TEXT NOT NULL,
                        target_audience ENUM('all', 'teachers', 'students', 'primary', 'secondary') DEFAULT 'all',
                        priority ENUM('low', 'normal', 'high', 'urgent') DEFAULT 'normal',
                        created_by INT NOT NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        expiry_date DATE NULL,
                        send_email BOOLEAN DEFAULT FALSE,
                        is_active BOOLEAN DEFAULT TRUE,
                        view_count INT DEFAULT 0,
                        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
                    )
                ");
                
                // Insert announcement
                $stmt = $db->prepare("
                    INSERT INTO announcements 
                    (title, content, target_audience, priority, created_by, expiry_date, send_email, is_active) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)
                ");
                
                $stmt->execute([
                    $title, 
                    $content, 
                    $targetAudience, 
                    $priority, 
                    $adminId, 
                    $expiryDate, 
                    $sendEmail
                ]);
                
                $announcementId = $db->lastInsertId();
                $announcementSuccess = 'Announcement created successfully!';
                
                error_log("Admin $adminName created announcement ID: $announcementId");
                
                if ($sendEmail) {
                    error_log("Email notification queued for announcement ID: $announcementId");
                }
                
            } catch (Exception $e) {
                $announcementError = 'Database error: ' . $e->getMessage();
                error_log("Announcement creation error: " . $e->getMessage());
            }
        }
    } elseif ($_POST['action'] === 'delete_announcement') {
        $announcementId = $_POST['announcement_id'] ?? 0;
        try {
            $stmt = $db->prepare("DELETE FROM announcements WHERE id = ? AND created_by = ?");
            $stmt->execute([$announcementId, $adminId]);
            $announcementSuccess = 'Announcement deleted successfully!';
        } catch (Exception $e) {
            $announcementError = 'Error deleting announcement';
        }
    } elseif ($_POST['action'] === 'toggle_announcement') {
        $announcementId = $_POST['announcement_id'] ?? 0;
        $isActive = $_POST['is_active'] ?? 0;
        try {
            $stmt = $db->prepare("UPDATE announcements SET is_active = ? WHERE id = ? AND created_by = ?");
            $stmt->execute([$isActive, $announcementId, $adminId]);
            echo json_encode(['success' => true]);
            exit;
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

// Get all announcements
$announcements = [];
try {
    $stmt = $db->prepare("
        SELECT a.*, u.full_name as creator_name 
        FROM announcements a
        LEFT JOIN users u ON a.created_by = u.id
        ORDER BY a.created_at DESC
        LIMIT 20
    ");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching announcements: " . $e->getMessage());
}

// Get active announcements count
$activeAnnouncementsCount = 0;
try {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM announcements WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())");
    $stmt->execute();
    $activeAnnouncementsCount = $stmt->fetch(PDO::FETCH_ASSOC)['count'] ?? 0;
} catch (Exception $e) {
    error_log("Error counting announcements: " . $e->getMessage());
}

// ============== STATISTICS ==============
$totalUsers = 0;
$totalTeachers = 0;
$totalStudents = 0;
$pendingTeachers = 0;

try {
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    if (in_array('users', $tables)) {
        $totalUsers = $db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $totalTeachers = $db->query("SELECT COUNT(*) FROM users WHERE role = 'teacher'")->fetchColumn();
        $totalStudents = $db->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
        $pendingTeachers = $db->query("
            SELECT COUNT(*) FROM users u 
            LEFT JOIN teacher_details td ON u.id = td.user_id 
            WHERE u.role = 'teacher' AND u.status = 'pending'
        ")->fetchColumn();
    }
} catch (Exception $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Get recent users
$recentUsers = [];
try {
    if (in_array('users', $tables)) {
        $stmt = $db->prepare("
            SELECT u.id, u.full_name as name, u.email, u.role, u.created_at,
                   td.institution, td.subjects
            FROM users u
            LEFT JOIN teacher_details td ON u.id = td.user_id
            ORDER BY u.created_at DESC
            LIMIT 10
        ");
        $stmt->execute();
        $recentUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Error fetching recent users: " . $e->getMessage());
}

// Get pending teacher approvals
$pendingApprovals = [];
try {
    if (in_array('users', $tables) && in_array('teacher_details', $tables)) {
        $stmt = $db->prepare("
            SELECT u.id, u.full_name as name, u.email, u.created_at,
                   td.institution, td.role as teacher_role, td.years_experience, td.subjects
            FROM users u
            INNER JOIN teacher_details td ON u.id = td.user_id
            WHERE u.role = 'teacher' AND u.status = 'pending'
            ORDER BY u.created_at DESC
            LIMIT 10
        ");
        $stmt->execute();
        $pendingApprovals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Error fetching pending approvals: " . $e->getMessage());
}

// ============== STUDENT UPLOADS ==============
$pendingStudentUploads = [];
try {
    if (in_array('student_uploads', $tables)) {
        $stmt = $db->prepare("
            SELECT u.*, s.full_name as student_name, s.email as student_email
            FROM student_uploads u
            LEFT JOIN users s ON u.student_id = s.id
            WHERE u.status = 'pending'
            ORDER BY u.created_at ASC
            LIMIT 10
        ");
        $stmt->execute();
        $pendingStudentUploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Error fetching student uploads: " . $e->getMessage());
}

$pendingUploadsCount = count($pendingStudentUploads);

// Get system logs
$systemLogs = [];
$logFile = $_SERVER['DOCUMENT_ROOT'] . '/logs/system.log';
if (file_exists($logFile)) {
    $lines = file($logFile);
    $lines = array_reverse($lines);
    $count = 0;
    foreach ($lines as $line) {
        if ($count >= 10) break;
        $line = trim($line);
        if (empty($line)) continue;
        
        if (preg_match('/\[(.*?)\] (.*?) \| (.*)/', $line, $matches)) {
            $systemLogs[] = [
                'type' => strtolower($matches[1]),
                'message' => $matches[2],
                'time' => $matches[3]
            ];
        } else {
            $systemLogs[] = [
                'type' => 'info',
                'message' => $line,
                'time' => date('H:i')
            ];
        }
        $count++;
    }
}

$greeting = '';
$hour = date('G');
if ($hour < 12) $greeting = "Good Morning";
elseif ($hour < 17) $greeting = "Good Afternoon";
else $greeting = "Good Evening";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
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
            --radius-lg: 32px;
            --text-dark: #0f172a;
            --text-soft: #5e6f8d;
            --surface: #ffffff;
            --bg-light: #f8fafd;
            --danger: #ef4444;
            --warning: #f59e0b;
            --success: #10b981;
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
            cursor: pointer;
            text-decoration: none;
        }

        .logo-icon {
            width: 80px;
            height: 79px;
            background: transparent;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: var(--shadow);
            transition: transform 0.3s ease;
            overflow: hidden;
        }

        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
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

        .nav-link:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .nav-link.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        /* Notification Bell Styles */
        .notification-bell {
            position: relative;
            cursor: pointer;
            margin-right: 15px;
        }
        
        .notification-bell .bell-icon {
            font-size: 1.3rem;
            color: var(--text-soft);
            transition: all 0.3s;
        }
        
        .notification-bell:hover .bell-icon {
            color: var(--primary);
            transform: scale(1.1);
        }
        
        .notification-badge {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--accent);
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 0.7rem;
            font-weight: bold;
            min-width: 18px;
            text-align: center;
            animation: pulse 1.5s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        .notifications-dropdown {
            position: absolute;
            top: 100%;
            right: 0;
            width: 380px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            display: none;
            z-index: 1000;
            overflow: hidden;
            margin-top: 10px;
        }
        
        .notification-bell:hover .notifications-dropdown {
            display: block;
            animation: slideDown 0.3s ease;
        }
        
        .notifications-header {
            padding: 15px 20px;
            background: var(--gradient);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .notifications-header h4 {
            margin: 0;
            font-size: 1rem;
        }
        
        .mark-all-read {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .mark-all-read:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .notifications-list {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .notification-item {
            padding: 15px 20px;
            border-bottom: 1px solid #eef2f6;
            transition: all 0.3s;
            cursor: pointer;
            position: relative;
        }
        
        .notification-item:hover {
            background: #f8fafd;
            transform: translateX(4px);
        }
        
        .notification-item.unread {
            background: #fef3e8;
            border-left: 3px solid var(--warning);
        }
        
        .notification-item.unread::before {
            content: "●";
            position: absolute;
            left: 8px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--warning);
            font-size: 0.8rem;
        }
        
        .notification-title {
            font-weight: 600;
            margin-bottom: 5px;
            font-size: 0.9rem;
            color: var(--text-dark);
        }
        
        .notification-message {
            font-size: 0.8rem;
            color: var(--text-soft);
            margin-bottom: 5px;
        }
        
        .notification-time {
            font-size: 0.7rem;
            color: var(--text-soft);
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .notification-action {
            margin-top: 10px;
            display: flex;
            gap: 10px;
        }
        
        .notification-btn {
            padding: 5px 12px;
            font-size: 0.7rem;
            border-radius: 20px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .notification-btn.approve {
            background: var(--success);
            color: white;
        }
        
        .notification-btn.reject {
            background: var(--danger);
            color: white;
        }
        
        .notification-btn.view {
            background: var(--primary);
            color: white;
        }
        
        .empty-notifications {
            text-align: center;
            padding: 40px;
            color: var(--text-soft);
        }
        
        .empty-notifications i {
            font-size: 3rem;
            margin-bottom: 10px;
            opacity: 0.5;
        }
        
        .sound-alert {
            position: fixed;
            bottom: 20px;
            left: 20px;
            background: var(--gradient);
            color: white;
            padding: 12px 20px;
            border-radius: 50px;
            z-index: 10000;
            animation: slideInLeft 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
        
        @keyframes slideInLeft {
            from { transform: translateX(-100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        @keyframes slideOutLeft {
            from { transform: translateX(0); opacity: 1; }
            to { transform: translateX(-100%); opacity: 0; }
        }

        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 20px;
            background: var(--bg-light);
            border-radius: 40px;
            cursor: pointer;
            border: 1px solid #e2e8f0;
        }

        .profile-trigger:hover {
            background: #eef2f6;
            box-shadow: var(--shadow);
        }

        .avatar {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            overflow: hidden;
            position: relative;
            font-size: 1rem;
        }

        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            font-size: 0.95rem;
        }

        .user-role {
            font-size: 0.75rem;
            color: var(--text-soft);
        }

        .profile-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 10px;
            background: white;
            border-radius: 24px;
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
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
        }

        .dropdown-item.text-danger {
            color: var(--danger);
        }

        .welcome-banner {
            background: var(--gradient);
            color: white;
            border-radius: var(--radius-lg);
            padding: 32px;
            margin: 32px 0;
            position: relative;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(15,71,175,0.2);
            display: flex;
            align-items: center;
            gap: 24px;
            flex-wrap: wrap;
        }

        .welcome-banner::before {
            content: "📢";
            position: absolute;
            right: 30px;
            bottom: 10px;
            font-size: 6rem;
            opacity: 0.1;
        }

        .welcome-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            border: 4px solid rgba(255,255,255,0.3);
            overflow: hidden;
            background: rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: 700;
            color: white;
            position: relative;
        }

        .welcome-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .welcome-text {
            flex: 1;
        }

        .welcome-text h1 {
            font-size: 1.8rem;
            margin-bottom: 5px;
        }

        .welcome-text .greeting {
            font-size: 1rem;
            opacity: 0.9;
            margin-bottom: 5px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 32px 0;
        }

        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 24px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            cursor: pointer;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-header {
            display: flex;
            align-items: center;
            gap: 16px;
            margin-bottom: 16px;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }

        .stat-label {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .stat-trend {
            font-size: 0.85rem;
            color: var(--text-soft);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .admin-sections {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(600px, 1fr));
            gap: 24px;
            margin: 32px 0;
        }

        .section-card {
            background: var(--surface);
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            max-height: 500px;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            border: 1px solid #eef2f6;
        }

        .section-card h2 {
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 3px solid;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            font-weight: 700;
        }

        .section-card.pending-approvals h2 { border-color: var(--warning); color: var(--warning); }
        .section-card.recent-users h2 { border-color: var(--primary); color: var(--primary); }
        .section-card.system-logs h2 { border-color: var(--success); color: var(--success); }
        .section-card.announcements h2 { border-color: var(--accent); color: var(--accent); }
        .section-card.student-uploads h2 { border-color: var(--warning); color: var(--warning); }

        .section-content {
            flex: 1;
            overflow-y: auto;
            padding-right: 8px;
        }

        .section-content::-webkit-scrollbar {
            width: 6px;
        }

        .section-content::-webkit-scrollbar-track {
            background: #eef2f6;
            border-radius: 10px;
        }

        .section-content::-webkit-scrollbar-thumb {
            background: var(--gradient);
            border-radius: 10px;
        }

        .list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px;
            border-bottom: 1px solid #eef2f6;
            transition: all 0.2s;
            border-radius: 12px;
        }

        .list-item:hover {
            background: #f8fafd;
            transform: translateX(4px);
        }

        .user-info h4 {
            margin-bottom: 4px;
            font-weight: 600;
        }

        .user-email {
            font-size: 0.85rem;
            color: var(--text-soft);
            margin-bottom: 4px;
        }

        .institution-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            background: #eef2f6;
            border-radius: 20px;
            font-size: 0.7rem;
            color: var(--text-soft);
        }

        .user-actions {
            display: flex;
            gap: 8px;
        }

        .btn-small {
            padding: 8px 16px;
            font-size: 0.8rem;
            border-radius: 30px;
            border: none;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .btn-approve {
            background: var(--success);
            color: white;
        }

        .btn-approve:hover {
            background: #0d9488;
            transform: translateY(-2px);
        }

        .btn-reject {
            background: var(--danger);
            color: white;
        }

        .btn-reject:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-view {
            background: var(--primary);
            color: white;
        }

        .btn-view:hover {
            background: #1e3a7a;
            transform: translateY(-2px);
        }

        .btn-edit {
            background: var(--info);
            color: white;
        }

        .btn-delete {
            background: var(--danger);
            color: white;
        }

        .log-entry {
            padding: 12px;
            border-bottom: 1px solid #eef2f6;
            font-family: monospace;
            font-size: 0.85rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.2s;
        }

        .log-entry:hover {
            background: #f8fafd;
        }

        .log-time {
            color: var(--text-soft);
            font-size: 0.75rem;
            white-space: nowrap;
        }

        .log-info { color: var(--info); }
        .log-warning { color: var(--warning); }
        .log-error { color: var(--danger); }
        .log-success { color: var(--success); }

        .empty-state {
            text-align: center;
            padding: 40px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 3rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        /* Announcement Form Styles */
        .announcement-form {
            background: linear-gradient(135deg, #f8fafd 0%, #ffffff 100%);
            border-radius: 24px;
            padding: 32px;
            margin: 32px 0;
            border: 1px solid #eef2f6;
            box-shadow: var(--shadow);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group.full-width {
            grid-column: span 2;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            transition: all 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-family: 'Inter', sans-serif;
            font-size: 0.95rem;
            background: white;
            cursor: pointer;
        }

        .priority-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .priority-low { background: #e2e8f0; color: #475569; }
        .priority-normal { background: var(--info); color: white; }
        .priority-high { background: var(--warning); color: white; }
        .priority-urgent { background: var(--danger); color: white; }

        .target-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            background: var(--gradient);
            color: white;
        }

        .announcement-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 16px;
            border: 1px solid #eef2f6;
            transition: all 0.3s;
            position: relative;
        }

        .announcement-card:hover {
            transform: translateX(4px);
            box-shadow: var(--shadow);
            border-color: var(--primary);
        }

        .announcement-card.inactive {
            opacity: 0.6;
            background: #f8fafd;
        }

        .announcement-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
        }

        .announcement-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: var(--text-dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .announcement-meta {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin: 12px 0;
            font-size: 0.8rem;
            color: var(--text-soft);
        }

        .announcement-content {
            color: var(--text-dark);
            line-height: 1.6;
            margin: 16px 0;
            font-size: 0.95rem;
        }

        .announcement-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #eef2f6;
        }

        /* Student Uploads Styles */
        .badge-pending {
            background: var(--warning);
            color: white;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.7rem;
            margin-left: 10px;
        }

        .upload-card {
            background: white;
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 16px;
            border: 1px solid #eef2f6;
            transition: all 0.3s;
        }

        .upload-card:hover {
            transform: translateX(4px);
            box-shadow: var(--shadow);
            border-color: var(--warning);
        }

        .upload-title {
            font-weight: 700;
            margin-bottom: 8px;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        .upload-meta {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 0.75rem;
            color: var(--text-soft);
            margin: 10px 0;
        }

        .upload-meta span {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .upload-actions {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            flex-wrap: wrap;
        }

        .file-preview-link {
            color: var(--primary);
            text-decoration: none;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            background: rgba(15,71,175,0.1);
            border-radius: 20px;
        }

        .file-preview-link:hover {
            background: var(--primary);
            color: white;
            text-decoration: none;
        }

        .no-uploads {
            text-align: center;
            padding: 40px;
            color: var(--text-soft);
        }

        .no-uploads i {
            font-size: 3rem;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        .alert-success {
            background: #d1fae5;
            border: 1px solid #10b981;
            color: #065f46;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-error {
            background: #fee2e2;
            border: 1px solid #ef4444;
            color: #b91c1c;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .btn {
            padding: 12px 30px;
            border-radius: 40px;
            border: none;
            background: var(--gradient);
            color: white;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
        }

        .btn:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(15,71,175,0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }

        .toast-message {
            position: fixed;
            bottom: 40px;
            right: 40px;
            padding: 16px 24px;
            border-radius: 50px;
            background: var(--gradient);
            color: white;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 15px 35px rgba(0,0,0,0.2);
            animation: slideInRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        @keyframes slideInRight {
            from { transform: translateX(100%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 50px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .3s;
            border-radius: 34px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 2px;
            bottom: 2px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background: var(--gradient);
        }

        input:checked + .slider:before {
            transform: translateX(26px);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            max-width: 500px;
            width: 90%;
            padding: 24px;
        }

        .modal-content h3 {
            margin-bottom: 16px;
        }

        .modal-content textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            margin: 16px 0;
            font-family: inherit;
            resize: vertical;
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            .form-group.full-width {
                grid-column: span 1;
            }
            .admin-sections {
                grid-template-columns: 1fr;
            }
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .header-content {
                flex-direction: column;
            }
            .nav-links {
                justify-content: center;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <img src="/School/assests/Images/ty.png" alt="ZEST SSD Logo">
                </div>
                <span class="logo-text"></span>
                <span class="form-badge">Admin</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link active">Dashboard</a>
                <a href="users.php" class="nav-link">Users</a>
                <a href="announcements.php" class="nav-link">Announcements</a>
                <a href="student-uploads.php" class="nav-link">Student Uploads</a>
                <a href="settings.php" class="nav-link">Settings</a>
            </div>

            <!-- Notification Bell - Single Instance -->
            <div class="notification-bell">
                <i class="fas fa-bell bell-icon"></i>
                <span class="notification-badge" id="notificationCount"><?php echo $unreadCount; ?></span>
                
                <div class="notifications-dropdown" id="notificationsDropdown">
                    <div class="notifications-header">
                        <h4><i class="fas fa-bell"></i> Notifications</h4>
                        <button class="mark-all-read" onclick="markAllNotificationsRead()">Mark all as read</button>
                    </div>
                    <div class="notifications-list" id="notificationsList">
                        <?php if (empty($notifications)): ?>
                            <div class="empty-notifications">
                                <i class="fas fa-bell-slash"></i>
                                <p>No new notifications</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($notifications as $notification): ?>
                                <?php $data = json_decode($notification['data'] ?? '{}', true); ?>
                                <div class="notification-item <?php echo $notification['is_read'] ? '' : 'unread'; ?>" onclick="markNotificationRead(<?php echo $notification['id']; ?>)">
                                    <div class="notification-title">
                                        <i class="fas <?php echo $notification['type'] === 'teacher_registration' ? 'fa-chalkboard-teacher' : 'fa-bell'; ?>"></i>
                                        <?php echo htmlspecialchars($notification['title']); ?>
                                    </div>
                                    <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                                    <div class="notification-time">
                                        <i class="far fa-clock"></i> <?php echo time_elapsed_string($notification['created_at']); ?>
                                    </div>
                                    <?php if ($notification['type'] === 'teacher_registration' && isset($data['user_id'])): ?>
                                        <div class="notification-action">
                                            <button class="notification-btn approve" onclick="event.stopPropagation(); approveTeacherFromNotification(<?php echo $data['user_id']; ?>)">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                            <button class="notification-btn reject" onclick="event.stopPropagation(); rejectTeacherFromNotification(<?php echo $data['user_id']; ?>)">
                                                <i class="fas fa-times"></i> Reject
                                            </button>
                                            <button class="notification-btn view" onclick="event.stopPropagation(); viewTeacherDetails(<?php echo $data['user_id']; ?>)">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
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
                        <span class="user-name"><?php echo htmlspecialchars($adminName); ?></span>
                        <span class="user-role">Administrator</span>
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
                                <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($adminName); ?></h4>
                                <p style="font-size: 0.8rem; opacity: 0.9;">Administrator</p>
                            </div>
                        </div>
                    </div>
                    <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                    <a href="settings.php" class="dropdown-item"><i class="fas fa-cog"></i> Settings</a>
                    <div style="height: 1px; background: #eef2f6;"></div>
                    <a href="../../logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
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
                <div class="greeting"><?php echo $greeting; ?>,</div>
                <h1><?php echo htmlspecialchars(explode(' ', $adminName)[0]); ?>! 👋</h1>
                <p style="opacity: 0.9; margin-top: 8px;">
                    Welcome to your admin dashboard. You have <?php echo $activeAnnouncementsCount; ?> active announcements 
                    and <?php echo $pendingUploadsCount; ?> pending student uploads.
                </p>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <span class="stat-label">Total Users</span>
                </div>
                <div class="stat-value"><?php echo number_format($totalUsers); ?></div>
                <div class="stat-trend"><i class="fas fa-arrow-up trend-up"></i> All time</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                    <span class="stat-label">Teachers</span>
                </div>
                <div class="stat-value"><?php echo number_format($totalTeachers); ?></div>
                <div class="stat-trend"><i class="fas fa-user-check"></i> <?php echo $pendingTeachers; ?> pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
                    <span class="stat-label">Students</span>
                </div>
                <div class="stat-value"><?php echo number_format($totalStudents); ?></div>
                <div class="stat-trend"><i class="fas fa-chart-line trend-up"></i> Active learners</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-upload"></i></div>
                    <span class="stat-label">Student Uploads</span>
                </div>
                <div class="stat-value"><?php echo $pendingUploadsCount; ?></div>
                <div class="stat-trend"><i class="fas fa-clock"></i> Pending review</div>
            </div>
        </div>

        <!-- Announcement Creation Form -->
        <div class="announcement-form" data-aos="fade-up">
            <h2 style="margin-bottom: 24px; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-bullhorn" style="color: var(--accent);"></i>
                Create New Announcement
            </h2>

            <?php if ($announcementSuccess): ?>
                <div class="alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($announcementSuccess); ?>
                </div>
            <?php endif; ?>

            <?php if ($announcementError): ?>
                <div class="alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo htmlspecialchars($announcementError); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="action" value="create_announcement">
                
                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Title</label>
                        <input type="text" name="title" class="form-control" placeholder="e.g., System Maintenance" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Target Audience</label>
                        <select name="target_audience" class="form-select" required>
                            <option value="all">All Users</option>
                            <option value="teachers">Teachers Only</option>
                            <option value="students">Students Only</option>
                            <option value="primary">Primary 8 Students</option>
                            <option value="secondary">Secondary Students</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Priority</label>
                        <select name="priority" class="form-select" required>
                            <option value="low">Low</option>
                            <option value="normal" selected>Normal</option>
                            <option value="high">High</option>
                            <option value="urgent">Urgent</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Expiry Date (Optional)</label>
                        <input type="date" name="expiry_date" class="form-control" min="<?php echo date('Y-m-d'); ?>">
                    </div>

                    <div class="form-group full-width">
                        <label class="form-label">Content</label>
                        <textarea name="content" class="form-control" placeholder="Write your announcement here..." required></textarea>
                    </div>

                    <div class="form-group">
                        <label style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                            <input type="checkbox" name="send_email" value="1">
                            <span><i class="fas fa-envelope"></i> Send email notification</span>
                        </label>
                    </div>
                </div>

                <div style="margin-top: 24px; display: flex; gap: 16px;">
                    <button type="submit" class="btn">
                        <i class="fas fa-paper-plane"></i>
                        Publish Announcement
                    </button>
                    <button type="reset" class="btn btn-outline">
                        <i class="fas fa-undo"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <!-- Dashboard Sections -->
        <div class="admin-sections">
            <!-- Student Uploads Review Section -->
            <div class="section-card student-uploads" data-aos="fade-right">
                <h2><i class="fas fa-upload"></i> Student Uploads <span class="badge-pending" id="pendingUploadsCount"><?php echo $pendingUploadsCount; ?></span></h2>
                <div class="section-content" id="studentUploadsContent">
                    <?php if (empty($pendingStudentUploads)): ?>
                        <div class="no-uploads">
                            <i class="fas fa-check-circle"></i>
                            <p>No pending student uploads</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($pendingStudentUploads as $upload): ?>
                        <div class="upload-card" id="upload-<?php echo $upload['id']; ?>">
                            <div class="upload-title">
                                <div>
                                    <i class="fas fa-file-alt"></i>
                                    <?php echo htmlspecialchars($upload['title']); ?>
                                    <span class="priority-badge priority-normal" style="margin-left: 10px;">
                                        <?php echo strtoupper($upload['type'] ?? 'document'); ?>
                                    </span>
                                </div>
                                <small style="color: var(--text-soft);">
                                    <i class="fas fa-clock"></i>
                                    <?php echo time_elapsed_string($upload['created_at']); ?>
                                </small>
                            </div>
                            <div class="upload-meta">
                                <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($upload['student_name']); ?></span>
                                <span><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($upload['student_email']); ?></span>
                                <span><i class="fas fa-book"></i> <?php echo htmlspecialchars($upload['subject']); ?></span>
                                <span><i class="fas fa-layer-group"></i> <?php echo htmlspecialchars($upload['form']); ?></span>
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($upload['file_size']); ?></span>
                            </div>
                            
                            <?php if (!empty($upload['description'])): ?>
                            <div style="font-size: 0.85rem; color: var(--text-soft); margin: 8px 0;">
                                <i class="fas fa-align-left"></i>
                                <?php echo htmlspecialchars(substr($upload['description'], 0, 100)) . (strlen($upload['description']) > 100 ? '...' : ''); ?>
                            </div>
                            <?php endif; ?>
                            
                            <div class="upload-actions">
                                <a href="/<?php echo $upload['file_path']; ?>" target="_blank" class="btn-small btn-view file-preview-link">
                                    <i class="fas fa-eye"></i> Preview
                                </a>
                                <button class="btn-small btn-approve" onclick="approveStudentUpload(<?php echo $upload['id']; ?>, '<?php echo htmlspecialchars($upload['title']); ?>')">
                                    <i class="fas fa-check"></i> Approve
                                </button>
                                <button class="btn-small btn-reject" onclick="showRejectModal(<?php echo $upload['id']; ?>, '<?php echo htmlspecialchars($upload['title']); ?>')">
                                    <i class="fas fa-times"></i> Reject
                                </button>
                                <button class="btn-small btn-view" onclick="viewStudentUpload(<?php echo $upload['id']; ?>)">
                                    <i class="fas fa-info-circle"></i> Details
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Pending Teacher Approvals -->
            <div class="section-card pending-approvals" data-aos="fade-right">
                <h2><i class="fas fa-user-clock"></i> Pending Teacher Approvals</h2>
                <div class="section-content">
                    <?php if (empty($pendingApprovals)): ?>
                        <div class="empty-state">
                            <i class="fas fa-check-circle"></i>
                            <p>No pending teacher approvals</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($pendingApprovals as $teacher): ?>
                        <div class="list-item" id="teacher-<?php echo $teacher['id'] ?? 0; ?>">
                            <div class="user-info">
                                <h4><?php echo htmlspecialchars($teacher['name'] ?? 'Unknown'); ?></h4>
                                <div class="user-email"><?php echo htmlspecialchars($teacher['email'] ?? ''); ?></div>
                                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px;">
                                    <span class="institution-badge">
                                        <i class="fas fa-university"></i>
                                        <?php echo htmlspecialchars($teacher['institution'] ?? 'N/A'); ?>
                                    </span>
                                    <?php if (!empty($teacher['subjects'])): ?>
                                    <span class="institution-badge">
                                        <i class="fas fa-book"></i>
                                        <?php echo htmlspecialchars(substr($teacher['subjects'], 0, 20)) . '...'; ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="user-actions">
                                <button class="btn-small btn-approve" onclick="approveTeacher(<?php echo $teacher['id']; ?>)">
                                    <i class="fas fa-check"></i> Approve
                                </button>
                                <button class="btn-small btn-reject" onclick="rejectTeacher(<?php echo $teacher['id']; ?>)">
                                    <i class="fas fa-times"></i> Reject
                                </button>
                                <button class="btn-small btn-view" onclick="viewTeacher(<?php echo $teacher['id']; ?>)">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Users -->
            <div class="section-card recent-users" data-aos="fade-left">
                <h2><i class="fas fa-user-plus"></i> Recent Users</h2>
                <div class="section-content">
                    <?php if (empty($recentUsers)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <p>No recent users</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($recentUsers as $user): ?>
                        <div class="list-item">
                            <div class="user-info">
                                <h4><?php echo htmlspecialchars($user['name'] ?? 'Unknown'); ?></h4>
                                <div class="user-email"><?php echo htmlspecialchars($user['email'] ?? ''); ?></div>
                                <small>
                                    <span class="institution-badge" style="background: <?php 
                                        echo $user['role'] === 'teacher' ? 'var(--warning)' : 
                                            ($user['role'] === 'student' ? 'var(--success)' : 'var(--primary)'); 
                                    ?>; color: white;">
                                        <?php echo ucfirst($user['role'] ?? 'user'); ?>
                                    </span>
                                    <span style="margin-left: 8px; color: var(--text-soft);">
                                        <i class="fas fa-calendar"></i>
                                        <?php echo isset($user['created_at']) ? date('M d, H:i', strtotime($user['created_at'])) : 'Just now'; ?>
                                    </span>
                                </small>
                            </div>
                            <div class="user-actions">
                                <button class="btn-small btn-view" onclick="viewUser(<?php echo $user['id']; ?>)">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Recent Announcements -->
            <div class="section-card announcements" data-aos="fade-right">
                <h2><i class="fas fa-bullhorn"></i> Recent Announcements</h2>
                <div class="section-content">
                    <?php if (empty($announcements)): ?>
                        <div class="empty-state">
                            <i class="fas fa-bullhorn"></i>
                            <p>No announcements yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach (array_slice($announcements, 0, 5) as $announcement): ?>
                        <div class="announcement-card <?php echo !$announcement['is_active'] ? 'inactive' : ''; ?>">
                            <div class="announcement-header">
                                <div class="announcement-title">
                                    <span class="priority-badge priority-<?php echo $announcement['priority']; ?>">
                                        <?php echo ucfirst($announcement['priority']); ?>
                                    </span>
                                    <?php echo htmlspecialchars($announcement['title']); ?>
                                </div>
                                <label class="switch">
                                    <input type="checkbox" <?php echo $announcement['is_active'] ? 'checked' : ''; ?> 
                                           onchange="toggleAnnouncement(<?php echo $announcement['id']; ?>, this.checked)">
                                    <span class="slider"></span>
                                </label>
                            </div>
                            <div class="announcement-meta">
                                <span><i class="fas fa-bullseye"></i> <?php echo ucfirst($announcement['target_audience']); ?></span>
                                <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($announcement['created_at'])); ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $announcement['view_count']; ?> views</span>
                            </div>
                            <div class="announcement-content">
                                <?php echo nl2br(htmlspecialchars(substr($announcement['content'], 0, 100))) . (strlen($announcement['content']) > 100 ? '...' : ''); ?>
                            </div>
                            <div class="announcement-footer">
                                <small style="color: var(--text-soft);">
                                    By: <?php echo htmlspecialchars($announcement['creator_name'] ?? 'Admin'); ?>
                                </small>
                                <div class="user-actions">
                                    <button class="btn-small btn-edit" onclick="editAnnouncement(<?php echo $announcement['id']; ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <button class="btn-small btn-delete" onclick="deleteAnnouncement(<?php echo $announcement['id']; ?>)">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- System Logs -->
            <div class="section-card system-logs" data-aos="fade-left">
                <h2><i class="fas fa-history"></i> System Logs</h2>
                <div class="section-content">
                    <?php if (empty($systemLogs)): ?>
                        <div class="empty-state">
                            <i class="fas fa-clipboard-list"></i>
                            <p>No system logs</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($systemLogs as $log): ?>
                        <div class="log-entry">
                            <span class="log-<?php echo $log['type']; ?>">
                                [<?php echo strtoupper($log['type']); ?>] <?php echo htmlspecialchars($log['message']); ?>
                            </span>
                            <span class="log-time"><?php echo $log['time']; ?></span>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <h3><i class="fas fa-times-circle" style="color: var(--danger);"></i> Reject Upload</h3>
            <p>Please provide a reason for rejection (optional):</p>
            <textarea id="rejectReason" rows="4" placeholder="e.g., Copyright issues, Incorrect format, Duplicate content..."></textarea>
            <div class="modal-actions">
                <button onclick="closeRejectModal()" class="btn-small btn-outline">Cancel</button>
                <button onclick="confirmReject()" class="btn-small btn-reject">Confirm Reject</button>
            </div>
            <input type="hidden" id="rejectUploadId" value="">
            <input type="hidden" id="rejectUploadTitle" value="">
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Toast notification function
        function showToast(message, type = 'success') {
            const toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = type === 'error' ? 'linear-gradient(135deg, #ef4444 0%, #dc2626 100%)' :
                                   type === 'warning' ? 'linear-gradient(135deg, #f59e0b 0%, #d97706 100%)' :
                                   'var(--gradient)';
            toast.innerHTML = `
                <i class="fas ${type === 'success' ? 'fa-check-circle' : 
                               type === 'error' ? 'fa-exclamation-circle' : 
                               'fa-exclamation-triangle'}"></i>
                <span>${message}</span>
            `;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideOutRight 0.3s ease';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Play notification sound
        function playNotificationSound() {
            try {
                const AudioContext = window.AudioContext || window.webkitAudioContext;
                if (AudioContext) {
                    const audioCtx = new AudioContext();
                    const oscillator = audioCtx.createOscillator();
                    const gainNode = audioCtx.createGain();
                    
                    oscillator.connect(gainNode);
                    gainNode.connect(audioCtx.destination);
                    
                    oscillator.frequency.value = 880;
                    gainNode.gain.value = 0.3;
                    
                    oscillator.start();
                    gainNode.gain.exponentialRampToValueAtTime(0.00001, audioCtx.currentTime + 0.5);
                    oscillator.stop(audioCtx.currentTime + 0.5);
                }
            } catch (e) {
                console.log('Audio not supported');
            }
        }

        // Load notifications
        function loadNotifications() {
            fetch('get-notifications.php')
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        updateNotificationUI(data.notifications, data.unreadCount);
                        if (data.newCount > 0) {
                            playNotificationSound();
                        }
                    }
                })
                .catch(error => console.error('Error loading notifications:', error));
        }

        // Update notification UI
        function updateNotificationUI(notifications, unreadCount) {
            const notificationList = document.getElementById('notificationsList');
            const notificationCount = document.getElementById('notificationCount');
            
            if (notificationCount) {
                notificationCount.textContent = unreadCount;
                if (unreadCount > 0) {
                    notificationCount.style.display = 'inline-block';
                } else {
                    notificationCount.style.display = 'none';
                }
            }
            
            if (notifications && notifications.length > 0) {
                notificationList.innerHTML = notifications.map(notification => {
                    let data = {};
                    try {
                        data = JSON.parse(notification.data || '{}');
                    } catch(e) {}
                    
                    let actionButtons = '';
                    if (notification.type === 'teacher_registration' && data.user_id) {
                        actionButtons = `
                            <div class="notification-action">
                                <button class="notification-btn approve" onclick="event.stopPropagation(); approveTeacherFromNotification(${data.user_id})">
                                    <i class="fas fa-check"></i> Approve
                                </button>
                                <button class="notification-btn reject" onclick="event.stopPropagation(); rejectTeacherFromNotification(${data.user_id})">
                                    <i class="fas fa-times"></i> Reject
                                </button>
                                <button class="notification-btn view" onclick="event.stopPropagation(); viewTeacherDetails(${data.user_id})">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        `;
                    }
                    
                    return `
                        <div class="notification-item ${notification.is_read ? '' : 'unread'}" onclick="markNotificationRead(${notification.id})">
                            <div class="notification-title">
                                <i class="fas ${notification.type === 'teacher_registration' ? 'fa-chalkboard-teacher' : 'fa-bell'}"></i>
                                ${escapeHtml(notification.title)}
                            </div>
                            <div class="notification-message">${escapeHtml(notification.message)}</div>
                            <div class="notification-time">
                                <i class="far fa-clock"></i> ${timeAgo(notification.created_at)}
                            </div>
                            ${actionButtons}
                        </div>
                    `;
                }).join('');
            } else {
                notificationList.innerHTML = `
                    <div class="empty-notifications">
                        <i class="fas fa-bell-slash"></i>
                        <p>No new notifications</p>
                    </div>
                `;
            }
        }

        // Mark notification as read
        function markNotificationRead(notificationId) {
            fetch('mark-notification-read.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'notification_id=' + notificationId
            })
            .then(() => loadNotifications())
            .catch(error => console.error('Error marking notification read:', error));
        }

        // Mark all as read
        function markAllNotificationsRead() {
            fetch('mark-notification-read.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'mark_all=true'
            })
            .then(() => {
                loadNotifications();
                showToast('All notifications marked as read', 'success');
            })
            .catch(error => console.error('Error marking all read:', error));
        }

        // Approve teacher from notification
        function approveTeacherFromNotification(teacherId) {
            if (!confirm('Approve this teacher?')) return;
            
            fetch('approve-teacher.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({teacher_id: teacherId, action: 'approve'})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Teacher approved successfully!', 'success');
                    loadNotifications();
                    location.reload();
                } else {
                    showToast('Error approving teacher', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        // Reject teacher from notification
        function rejectTeacherFromNotification(teacherId) {
            const reason = prompt('Please provide a reason for rejection (optional):');
            
            fetch('approve-teacher.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({
                    teacher_id: teacherId, 
                    action: 'reject',
                    reason: reason
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Teacher rejected', 'warning');
                    loadNotifications();
                    location.reload();
                } else {
                    showToast('Error rejecting teacher', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        // View teacher details
        function viewTeacherDetails(teacherId) {
            window.location.href = `teacher-details.php?id=${teacherId}`;
        }

        // Helper functions
        function timeAgo(dateString) {
            const date = new Date(dateString);
            const now = new Date();
            const seconds = Math.floor((now - date) / 1000);
            
            if (seconds < 60) return 'just now';
            const minutes = Math.floor(seconds / 60);
            if (minutes < 60) return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
            const hours = Math.floor(minutes / 60);
            if (hours < 24) return `${hours} hour${hours > 1 ? 's' : ''} ago`;
            const days = Math.floor(hours / 24);
            if (days < 7) return `${days} day${days > 1 ? 's' : ''} ago`;
            return date.toLocaleDateString();
        }

        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Student Upload Functions
        function approveStudentUpload(uploadId, title) {
            if (!confirm(`Approve "${title}"? This will publish it to the dashboard.`)) return;
            
            const formData = new FormData();
            formData.append('action', 'approve_upload');
            formData.append('upload_id', uploadId);
            
            fetch('process-student-upload.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(`"${title}" approved and published!`, 'success');
                    document.getElementById(`upload-${uploadId}`).remove();
                    updatePendingUploadsCount();
                } else {
                    showToast(data.message || 'Error approving upload', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        let currentRejectId = null;
        let currentRejectTitle = null;

        function showRejectModal(uploadId, title) {
            currentRejectId = uploadId;
            currentRejectTitle = title;
            document.getElementById('rejectReason').value = '';
            document.getElementById('rejectModal').style.display = 'flex';
        }

        function closeRejectModal() {
            document.getElementById('rejectModal').style.display = 'none';
            currentRejectId = null;
            currentRejectTitle = null;
        }

        function confirmReject() {
            if (!currentRejectId) return;
            
            const reason = document.getElementById('rejectReason').value;
            
            const formData = new FormData();
            formData.append('action', 'reject_upload');
            formData.append('upload_id', currentRejectId);
            formData.append('reason', reason);
            
            fetch('process-student-upload.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(`"${currentRejectTitle}" rejected`, 'warning');
                    document.getElementById(`upload-${currentRejectId}`).remove();
                    updatePendingUploadsCount();
                    closeRejectModal();
                } else {
                    showToast(data.message || 'Error rejecting upload', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        function viewStudentUpload(uploadId) {
            window.location.href = `student-upload-details.php?id=${uploadId}`;
        }

        function updatePendingUploadsCount() {
            const remaining = document.querySelectorAll('.upload-card').length;
            const badge = document.getElementById('pendingUploadsCount');
            if (badge) {
                badge.textContent = remaining;
                if (remaining === 0) {
                    document.getElementById('studentUploadsContent').innerHTML = `
                        <div class="no-uploads">
                            <i class="fas fa-check-circle"></i>
                            <p>No pending student uploads</p>
                        </div>
                    `;
                }
            }
        }

        // Teacher approval functions
        function approveTeacher(teacherId) {
            if (!confirm('Are you sure you want to approve this teacher?')) return;
            
            fetch('approve-teacher.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({teacher_id: teacherId, action: 'approve'})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Teacher approved successfully!', 'success');
                    document.getElementById(`teacher-${teacherId}`).remove();
                    updatePendingCount();
                } else {
                    showToast('Error approving teacher', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        function rejectTeacher(teacherId) {
            if (!confirm('Are you sure you want to reject this teacher?')) return;
            
            fetch('approve-teacher.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({teacher_id: teacherId, action: 'reject'})
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Teacher rejected', 'warning');
                    document.getElementById(`teacher-${teacherId}`).remove();
                    updatePendingCount();
                } else {
                    showToast('Error rejecting teacher', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        function viewTeacher(teacherId) {
            window.location.href = `teacher-details.php?id=${teacherId}`;
        }

        function viewUser(userId) {
            window.location.href = `user-details.php?id=${userId}`;
        }

        function updatePendingCount() {
            const count = document.querySelectorAll('[id^="teacher-"]').length;
            const statElement = document.querySelector('.stat-card:nth-child(2) .stat-value');
            if (statElement) {
                statElement.textContent = count;
            }
        }

        // Announcement functions
        function toggleAnnouncement(announcementId, isActive) {
            fetch('dashboard.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams({
                    action: 'toggle_announcement',
                    announcement_id: announcementId,
                    is_active: isActive ? 1 : 0
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(`Announcement ${isActive ? 'activated' : 'deactivated'}`, 'success');
                }
            })
            .catch(() => showToast('Error updating announcement', 'error'));
        }

        function editAnnouncement(announcementId) {
            window.location.href = `edit-announcement.php?id=${announcementId}`;
        }

        function deleteAnnouncement(announcementId) {
            if (!confirm('Are you sure you want to delete this announcement?')) return;
            
            const formData = new FormData();
            formData.append('action', 'delete_announcement');
            formData.append('announcement_id', announcementId);
            
            fetch('dashboard.php', {
                method: 'POST',
                body: formData
            })
            .then(() => {
                showToast('Announcement deleted', 'success');
                location.reload();
            })
            .catch(() => showToast('Error deleting announcement', 'error'));
        }

        // Start notification checking
        function startNotificationChecking() {
            setInterval(() => {
                fetch('check-new-notifications.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.hasNew) {
                            loadNotifications();
                            playNotificationSound();
                            
                            if (Notification.permission === 'granted') {
                                new Notification('New Teacher Registration', {
                                    body: 'A new teacher has registered and needs approval',
                                    icon: '/assets/images/logo.png'
                                });
                            }
                        }
                    })
                    .catch(error => console.error('Error checking notifications:', error));
            }, 10000);
        }

        // Request notification permission
        if (Notification.permission === 'default') {
            Notification.requestPermission();
        }

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            loadNotifications();
            startNotificationChecking();
        });

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('rejectModal');
            if (event.target === modal) {
                closeRejectModal();
            }
        }
    </script>
</body>
</html>