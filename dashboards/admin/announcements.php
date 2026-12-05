<?php
// Save as: C:\xampp\htdocs\School\dashboards\Admin\announcements.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

$db = Database::getInstance()->getConnection();
$adminId = $_SESSION['user_id'];
$adminName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Admin';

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
        return '/School/assets/images/default-avatar.png';
    }
    
    $path = str_replace('/School/School/', '/School/', $path);
    
    if (strpos($path, '/School/') === 0) {
        return $path;
    }
    
    if (strpos($path, '/uploads/') === 0) {
        return '/School' . $path;
    }
    
    if (strpos($path, 'uploads/') === 0) {
        return '/School/' . $path;
    }
    
    if (strpos($path, '/') === false) {
        return '/School/uploads/profiles/' . $path;
    }
    
    return '/School/assets/images/default-avatar.png';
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

// ============== CHECK DATABASE STRUCTURE ==============
// Check if announcements table exists and create if needed
$announcementsTableExists = false;
$announcementViewsTableExists = false;

try {
    $tables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    $announcementsTableExists = in_array('announcements', $tables);
    $announcementViewsTableExists = in_array('announcement_views', $tables);
} catch (Exception $e) {
    error_log("Error checking tables: " . $e->getMessage());
}

// Create announcements table if it doesn't exist
if (!$announcementsTableExists) {
    try {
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
        $announcementsTableExists = true;
        error_log("Announcements table created successfully");
    } catch (Exception $e) {
        error_log("Error creating announcements table: " . $e->getMessage());
    }
}

// Create announcement_views table if it doesn't exist
if (!$announcementViewsTableExists) {
    try {
        $db->exec("
            CREATE TABLE IF NOT EXISTS announcement_views (
                id INT AUTO_INCREMENT PRIMARY KEY,
                announcement_id INT NOT NULL,
                user_id INT NULL,
                viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                ip_address VARCHAR(45) NULL,
                user_agent TEXT NULL,
                FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
                INDEX idx_announcement (announcement_id),
                INDEX idx_user (user_id),
                INDEX idx_viewed_at (viewed_at)
            )
        ");
        $announcementViewsTableExists = true;
        error_log("Announcement views table created successfully");
    } catch (Exception $e) {
        error_log("Error creating announcement_views table: " . $e->getMessage());
    }
}

// ============== ANNOUNCEMENT HANDLING ==============
$message = '';
$messageType = '';

// Handle Create/Edit/Delete operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // Create announcement
    if ($action === 'create') {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $targetAudience = $_POST['target_audience'] ?? 'all';
        $priority = $_POST['priority'] ?? 'normal';
        $sendEmail = isset($_POST['send_email']) ? 1 : 0;
        $expiryDate = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        
        if (empty($title) || empty($content)) {
            $message = 'Title and content are required';
            $messageType = 'error';
        } else {
            try {
                // Ensure tables exist
                if (!$announcementsTableExists) {
                    throw new Exception('Announcements table does not exist');
                }
                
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
                
                $message = 'Announcement created successfully!';
                $messageType = 'success';
                
                // Log the action
                error_log("Admin $adminName created announcement: $title");
                
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
                error_log("Announcement creation error: " . $e->getMessage());
            }
        }
    }
    
    // Update announcement
    elseif ($action === 'update') {
        $announcementId = $_POST['announcement_id'] ?? 0;
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        $targetAudience = $_POST['target_audience'] ?? 'all';
        $priority = $_POST['priority'] ?? 'normal';
        $expiryDate = !empty($_POST['expiry_date']) ? $_POST['expiry_date'] : null;
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        
        if (empty($title) || empty($content)) {
            $message = 'Title and content are required';
            $messageType = 'error';
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE announcements 
                    SET title = ?, content = ?, target_audience = ?, priority = ?, 
                        expiry_date = ?, is_active = ?, updated_at = NOW()
                    WHERE id = ? AND created_by = ?
                ");
                
                $stmt->execute([
                    $title, 
                    $content, 
                    $targetAudience, 
                    $priority, 
                    $expiryDate, 
                    $isActive,
                    $announcementId, 
                    $adminId
                ]);
                
                $message = 'Announcement updated successfully!';
                $messageType = 'success';
                
            } catch (Exception $e) {
                $message = 'Database error: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
    
    // Delete announcement
    elseif ($action === 'delete') {
        $announcementId = $_POST['announcement_id'] ?? 0;
        
        try {
            $stmt = $db->prepare("DELETE FROM announcements WHERE id = ? AND created_by = ?");
            $stmt->execute([$announcementId, $adminId]);
            
            $message = 'Announcement deleted successfully!';
            $messageType = 'success';
            
        } catch (Exception $e) {
            $message = 'Error deleting announcement';
            $messageType = 'error';
        }
    }
    
    // Toggle active status (AJAX)
    elseif ($action === 'toggle') {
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
    
    // Bulk action
    elseif ($action === 'bulk') {
        $bulkAction = $_POST['bulk_action'] ?? '';
        $selectedIds = $_POST['selected_ids'] ?? [];
        
        if (empty($selectedIds)) {
            $message = 'No announcements selected';
            $messageType = 'error';
        } else {
            $placeholders = implode(',', array_fill(0, count($selectedIds), '?'));
            
            try {
                if ($bulkAction === 'activate') {
                    $stmt = $db->prepare("UPDATE announcements SET is_active = 1 WHERE id IN ($placeholders) AND created_by = ?");
                    $params = array_merge($selectedIds, [$adminId]);
                } elseif ($bulkAction === 'deactivate') {
                    $stmt = $db->prepare("UPDATE announcements SET is_active = 0 WHERE id IN ($placeholders) AND created_by = ?");
                    $params = array_merge($selectedIds, [$adminId]);
                } elseif ($bulkAction === 'delete') {
                    $stmt = $db->prepare("DELETE FROM announcements WHERE id IN ($placeholders) AND created_by = ?");
                    $params = array_merge($selectedIds, [$adminId]);
                } else {
                    throw new Exception('Invalid bulk action');
                }
                
                $stmt->execute($params);
                $message = count($selectedIds) . ' announcements ' . $bulkAction . 'd successfully';
                $messageType = 'success';
                
            } catch (Exception $e) {
                $message = 'Error performing bulk action: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Get filter parameters
$filterAudience = $_GET['audience'] ?? '';
$filterPriority = $_GET['priority'] ?? '';
$filterStatus = $_GET['status'] ?? '';
$searchQuery = $_GET['search'] ?? '';

// Build query for announcements
$sql = "
    SELECT a.*, u.full_name as creator_name
    FROM announcements a
    LEFT JOIN users u ON a.created_by = u.id
    WHERE 1=1
";
$params = [];

if (!empty($filterAudience)) {
    $sql .= " AND a.target_audience = ?";
    $params[] = $filterAudience;
}

if (!empty($filterPriority)) {
    $sql .= " AND a.priority = ?";
    $params[] = $filterPriority;
}

if ($filterStatus === 'active') {
    $sql .= " AND a.is_active = 1 AND (a.expiry_date IS NULL OR a.expiry_date >= CURDATE())";
} elseif ($filterStatus === 'inactive') {
    $sql .= " AND a.is_active = 0";
} elseif ($filterStatus === 'expired') {
    $sql .= " AND a.expiry_date < CURDATE()";
}

if (!empty($searchQuery)) {
    $sql .= " AND (a.title LIKE ? OR a.content LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
}

$sql .= " ORDER BY a.created_at DESC";

// Get announcements
$announcements = [];
$stats = [
    'total' => 0,
    'active' => 0,
    'expired' => 0,
    'draft' => 0
];

try {
    if ($announcementsTableExists) {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get stats
        $stats['total'] = count($announcements);
        $stats['active'] = $db->query("
            SELECT COUNT(*) FROM announcements 
            WHERE is_active = 1 AND (expiry_date IS NULL OR expiry_date >= CURDATE())
        ")->fetchColumn();
        
        $stats['expired'] = $db->query("
            SELECT COUNT(*) FROM announcements 
            WHERE expiry_date < CURDATE()
        ")->fetchColumn();
        
        $stats['draft'] = $db->query("
            SELECT COUNT(*) FROM announcements 
            WHERE is_active = 0
        ")->fetchColumn();
    } else {
        $message = 'Announcements table not found. It will be created automatically.';
        $messageType = 'info';
    }
    
} catch (Exception $e) {
    $message = 'Error fetching announcements: ' . $e->getMessage();
    $messageType = 'error';
    error_log("Announcement fetch error: " . $e->getMessage());
}

// Get announcement to edit (if any)
$editAnnouncement = null;
if (isset($_GET['edit']) && $announcementsTableExists) {
    $editId = $_GET['edit'];
    try {
        $stmt = $db->prepare("SELECT * FROM announcements WHERE id = ? AND created_by = ?");
        $stmt->execute([$editId, $adminId]);
        $editAnnouncement = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error fetching edit announcement: " . $e->getMessage());
    }
}

// Get target audience counts
$audienceCounts = [
    'all' => 0,
    'teachers' => 0,
    'students' => 0,
    'primary' => 0,
    'secondary' => 0
];

if ($announcementsTableExists) {
    try {
        foreach (array_keys($audienceCounts) as $audience) {
            $stmt = $db->prepare("SELECT COUNT(*) FROM announcements WHERE target_audience = ?");
            $stmt->execute([$audience]);
            $audienceCounts[$audience] = $stmt->fetchColumn();
        }
    } catch (Exception $e) {
        error_log("Error getting audience counts: " . $e->getMessage());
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
    <title>ZEST SSD · Announcements</title>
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

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 32px 0 24px;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-header h1 {
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .page-header h1 i {
            color: var(--accent);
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
            text-decoration: none;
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

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.85rem;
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

        .stat-value {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 4px;
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.9rem;
        }

        .filter-bar {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            margin: 24px 0;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: center;
            box-shadow: var(--shadow);
        }

        .search-box {
            flex: 1;
            min-width: 250px;
            display: flex;
            align-items: center;
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            padding: 4px 4px 4px 16px;
        }

        .search-box input {
            flex: 1;
            border: none;
            padding: 10px 0;
            font-size: 0.95rem;
            outline: none;
        }

        .search-box button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .filter-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-select {
            padding: 10px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            font-size: 0.9rem;
            outline: none;
            background: white;
            cursor: pointer;
        }

        .bulk-actions {
            background: var(--surface);
            border-radius: 20px;
            padding: 16px 20px;
            margin: 16px 0;
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
            border: 1px solid #e2e8f0;
        }

        .bulk-actions select {
            padding: 8px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 40px;
            font-size: 0.9rem;
        }

        .announcements-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 24px;
            margin: 24px 0;
        }

        .announcement-card {
            background: var(--surface);
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            transition: all 0.3s;
            border: 1px solid #eef2f6;
            position: relative;
        }

        .announcement-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .announcement-card.inactive {
            opacity: 0.7;
            background: #f8fafd;
        }

        .announcement-card.expired {
            border-left: 4px solid var(--danger);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 16px;
        }

        .priority-badge {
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
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            background: var(--gradient);
            color: white;
        }

        .card-title {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 12px;
            padding-right: 30px;
        }

        .card-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 16px;
            font-size: 0.8rem;
            color: var(--text-soft);
        }

        .card-meta span {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .card-content {
            color: var(--text-dark);
            line-height: 1.6;
            margin: 16px 0;
            max-height: 100px;
            overflow: hidden;
            position: relative;
        }

        .card-content::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            height: 40px;
            background: linear-gradient(to bottom, transparent, white);
        }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #eef2f6;
        }

        .stats-badge {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .stats-badge span {
            display: flex;
            align-items: center;
            gap: 4px;
            font-size: 0.8rem;
            color: var(--text-soft);
        }

        .card-actions {
            display: flex;
            gap: 8px;
        }

        .icon-btn {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: none;
            background: #f0f0f0;
            color: var(--text-soft);
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .icon-btn:hover {
            background: var(--gradient);
            color: white;
            transform: scale(1.1);
        }

        .icon-btn.edit:hover { background: var(--info); }
        .icon-btn.delete:hover { background: var(--danger); }
        .icon-btn.view:hover { background: var(--primary); }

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

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            padding: 32px;
            max-width: 600px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-soft);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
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
            min-height: 150px;
            resize: vertical;
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            background: white;
            cursor: pointer;
        }

        .checkbox-label {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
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

        .alert-info {
            background: #dbeafe;
            border: 1px solid #3b82f6;
            color: #1e40af;
            padding: 16px 24px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .empty-state {
            text-align: center;
            padding: 60px 40px;
            background: var(--surface);
            border-radius: 32px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-dark);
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

        @media (max-width: 768px) {
            .announcements-grid {
                grid-template-columns: 1fr;
            }
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            .filter-bar {
                flex-direction: column;
                align-items: stretch;
            }
            .search-box {
                width: 100%;
            }
            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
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
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="users.php" class="nav-link">Users</a>
                <a href="announcements.php" class="nav-link active">Announcements</a>
                <a href="settings.php" class="nav-link">Settings</a>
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
        <!-- Page Header -->
        <div class="page-header">
            <h1>
                <i class="fas fa-bullhorn"></i>
                Announcements
            </h1>
            <button class="btn" onclick="openCreateModal()">
                <i class="fas fa-plus"></i>
                New Announcement
            </button>
        </div>

        <!-- Alert Messages -->
        <?php if ($message): ?>
        <div class="alert-<?php echo $messageType; ?>">
            <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 
                                     ($messageType === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'); ?>"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-bullhorn"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['total']; ?></div>
                <div class="stat-label">Total Announcements</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['active']; ?></div>
                <div class="stat-label">Active</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['expired']; ?></div>
                <div class="stat-label">Expired</div>
            </div>
            <div class="stat-card">
                <div class="stat-header">
                    <div class="stat-icon"><i class="fas fa-pause-circle"></i></div>
                </div>
                <div class="stat-value"><?php echo $stats['draft']; ?></div>
                <div class="stat-label">Inactive</div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <div class="search-box">
                <input type="text" id="searchInput" placeholder="Search announcements..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
            </div>
            
            <div class="filter-group">
                <select class="filter-select" id="audienceFilter" onchange="applyFilters()">
                    <option value="">All Audiences</option>
                    <option value="all" <?php echo $filterAudience === 'all' ? 'selected' : ''; ?>>All Users (<?php echo $audienceCounts['all']; ?>)</option>
                    <option value="teachers" <?php echo $filterAudience === 'teachers' ? 'selected' : ''; ?>>Teachers (<?php echo $audienceCounts['teachers']; ?>)</option>
                    <option value="students" <?php echo $filterAudience === 'students' ? 'selected' : ''; ?>>Students (<?php echo $audienceCounts['students']; ?>)</option>
                    <option value="primary" <?php echo $filterAudience === 'primary' ? 'selected' : ''; ?>>Primary 8 (<?php echo $audienceCounts['primary']; ?>)</option>
                    <option value="secondary" <?php echo $filterAudience === 'secondary' ? 'selected' : ''; ?>>Secondary (<?php echo $audienceCounts['secondary']; ?>)</option>
                </select>

                <select class="filter-select" id="priorityFilter" onchange="applyFilters()">
                    <option value="">All Priorities</option>
                    <option value="low" <?php echo $filterPriority === 'low' ? 'selected' : ''; ?>>Low</option>
                    <option value="normal" <?php echo $filterPriority === 'normal' ? 'selected' : ''; ?>>Normal</option>
                    <option value="high" <?php echo $filterPriority === 'high' ? 'selected' : ''; ?>>High</option>
                    <option value="urgent" <?php echo $filterPriority === 'urgent' ? 'selected' : ''; ?>>Urgent</option>
                </select>

                <select class="filter-select" id="statusFilter" onchange="applyFilters()">
                    <option value="">All Status</option>
                    <option value="active" <?php echo $filterStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                    <option value="inactive" <?php echo $filterStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    <option value="expired" <?php echo $filterStatus === 'expired' ? 'selected' : ''; ?>>Expired</option>
                </select>

                <button class="btn btn-outline btn-sm" onclick="clearFilters()">
                    <i class="fas fa-times"></i> Clear
                </button>
            </div>
        </div>

        <!-- Bulk Actions -->
        <div class="bulk-actions">
            <div style="display: flex; align-items: center; gap: 8px;">
                <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                <label for="selectAll">Select All</label>
            </div>
            
            <select id="bulkAction">
                <option value="">Bulk Actions</option>
                <option value="activate">Activate</option>
                <option value="deactivate">Deactivate</option>
                <option value="delete">Delete</option>
            </select>
            
            <button class="btn btn-sm" onclick="applyBulkAction()">Apply</button>
            
            <span style="margin-left: auto; color: var(--text-soft);" id="selectedCount">0 selected</span>
        </div>

        <!-- Announcements Grid -->
        <?php if (empty($announcements) && $announcementsTableExists): ?>
        <div class="empty-state">
            <i class="fas fa-bullhorn"></i>
            <h3>No Announcements Yet</h3>
            <p>Create your first announcement to communicate with users</p>
            <button class="btn" style="margin-top: 20px;" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Create Announcement
            </button>
        </div>
        <?php elseif (!$announcementsTableExists): ?>
        <div class="empty-state">
            <i class="fas fa-database"></i>
            <h3>Setting Up Database</h3>
            <p>The announcements table is being created. Please refresh the page in a moment.</p>
            <button class="btn" style="margin-top: 20px;" onclick="location.reload()">
                <i class="fas fa-sync-alt"></i> Refresh Page
            </button>
        </div>
        <?php else: ?>
        <div class="announcements-grid">
            <?php foreach ($announcements as $announcement): 
                $isExpired = $announcement['expiry_date'] && $announcement['expiry_date'] < date('Y-m-d');
                $cardClass = '';
                if (!$announcement['is_active']) $cardClass = 'inactive';
                elseif ($isExpired) $cardClass = 'expired';
            ?>
            <div class="announcement-card <?php echo $cardClass; ?>" data-id="<?php echo $announcement['id']; ?>">
                <div class="card-header">
                    <div style="display: flex; gap: 8px;">
                        <span class="priority-badge priority-<?php echo $announcement['priority']; ?>">
                            <?php echo ucfirst($announcement['priority']); ?>
                        </span>
                        <span class="target-badge">
                            <?php echo ucfirst($announcement['target_audience']); ?>
                        </span>
                    </div>
                    <label class="switch">
                        <input type="checkbox" <?php echo $announcement['is_active'] ? 'checked' : ''; ?> 
                               onchange="toggleAnnouncement(<?php echo $announcement['id']; ?>, this.checked)">
                        <span class="slider"></span>
                    </label>
                </div>

                <h3 class="card-title"><?php echo htmlspecialchars($announcement['title']); ?></h3>

                <div class="card-meta">
                    <span><i class="fas fa-user"></i> <?php echo htmlspecialchars($announcement['creator_name'] ?? 'Admin'); ?></span>
                    <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($announcement['created_at'])); ?></span>
                    <?php if ($announcement['expiry_date']): ?>
                    <span><i class="fas fa-hourglass-end"></i> Expires: <?php echo date('M d, Y', strtotime($announcement['expiry_date'])); ?></span>
                    <?php endif; ?>
                </div>

                <div class="card-content">
                    <?php echo nl2br(htmlspecialchars($announcement['content'])); ?>
                </div>

                <div class="card-footer">
                    <div class="stats-badge">
                        <span><i class="fas fa-eye"></i> <?php echo $announcement['view_count']; ?></span>
                        <?php if ($announcement['send_email']): ?>
                        <span><i class="fas fa-envelope"></i> Email</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="card-actions">
                        <button class="icon-btn view" onclick="viewAnnouncement(<?php echo $announcement['id']; ?>)">
                            <i class="fas fa-eye"></i>
                        </button>
                        <button class="icon-btn edit" onclick="editAnnouncement(<?php echo $announcement['id']; ?>)">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="icon-btn delete" onclick="deleteAnnouncement(<?php echo $announcement['id']; ?>)">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Create/Edit Modal -->
    <div class="modal" id="announcementModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">Create Announcement</h2>
                <button class="modal-close" onclick="closeModal()">&times;</button>
            </div>
            
            <form method="POST" action="" id="announcementForm">
                <input type="hidden" name="action" id="formAction" value="create">
                <input type="hidden" name="announcement_id" id="announcementId" value="">
                
                <div class="form-group">
                    <label class="form-label">Title</label>
                    <input type="text" name="title" id="title" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Content</label>
                    <textarea name="content" id="content" class="form-control" required></textarea>
                </div>

                <div class="form-group">
                    <label class="form-label">Target Audience</label>
                    <select name="target_audience" id="targetAudience" class="form-select" required>
                        <option value="all">All Users</option>
                        <option value="teachers">Teachers Only</option>
                        <option value="students">Students Only</option>
                        <option value="primary">Primary 8 Students</option>
                        <option value="secondary">Secondary Students</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Priority</label>
                    <select name="priority" id="priority" class="form-select" required>
                        <option value="low">Low</option>
                        <option value="normal" selected>Normal</option>
                        <option value="high">High</option>
                        <option value="urgent">Urgent</option>
                    </select>
                </div>

                <div class="form-group">
                    <label class="form-label">Expiry Date (Optional)</label>
                    <input type="date" name="expiry_date" id="expiryDate" class="form-control" min="<?php echo date('Y-m-d'); ?>">
                </div>

                <div class="form-group" id="activeCheckbox" style="display: none;">
                    <label class="checkbox-label">
                        <input type="checkbox" name="is_active" value="1" id="isActive" checked>
                        <span>Active</span>
                    </label>
                </div>

                <div class="form-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="send_email" value="1" id="sendEmail">
                        <span>Send email notification</span>
                    </label>
                </div>

                <div style="display: flex; gap: 16px; justify-content: flex-end;">
                    <button type="button" class="btn btn-outline" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn">Save Announcement</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Modal -->
    <div class="modal" id="viewModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="viewTitle"></h2>
                <button class="modal-close" onclick="closeViewModal()">&times;</button>
            </div>
            
            <div id="viewContent" style="margin: 24px 0; line-height: 1.8;"></div>
            
            <div style="display: flex; gap: 16px; justify-content: space-between; align-items: center;">
                <div id="viewMeta" style="color: var(--text-soft); font-size: 0.9rem;"></div>
                <button class="btn" onclick="closeViewModal()">Close</button>
            </div>
        </div>
    </div>

    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Modal functions
        function openCreateModal() {
            document.getElementById('formAction').value = 'create';
            document.getElementById('modalTitle').textContent = 'Create Announcement';
            document.getElementById('announcementForm').reset();
            document.getElementById('announcementId').value = '';
            document.getElementById('activeCheckbox').style.display = 'none';
            document.getElementById('announcementModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('announcementModal').classList.remove('active');
        }

        function closeViewModal() {
            document.getElementById('viewModal').classList.remove('active');
        }

        function editAnnouncement(id) {
            window.location.href = '?edit=' + id;
        }

        function viewAnnouncement(id) {
            // Find announcement data
            <?php foreach ($announcements as $a): ?>
            if (id === <?php echo $a['id']; ?>) {
                document.getElementById('viewTitle').textContent = <?php echo json_encode($a['title']); ?>;
                document.getElementById('viewContent').innerHTML = <?php echo json_encode(nl2br(htmlspecialchars($a['content']))); ?>;
                document.getElementById('viewMeta').innerHTML = `
                    <i class="fas fa-user"></i> <?php echo addslashes($a['creator_name'] ?? 'Admin'); ?> |
                    <i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($a['created_at'])); ?> |
                    <span class="priority-badge priority-<?php echo $a['priority']; ?>"><?php echo ucfirst($a['priority']); ?></span> |
                    <span class="target-badge"><?php echo ucfirst($a['target_audience']); ?></span>
                `;
                document.getElementById('viewModal').classList.add('active');
            }
            <?php endforeach; ?>
        }

        function deleteAnnouncement(id) {
            if (!confirm('Are you sure you want to delete this announcement?')) return;
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="announcement_id" value="${id}">
            `;
            document.body.appendChild(form);
            form.submit();
        }

        function toggleAnnouncement(id, isActive) {
            const formData = new FormData();
            formData.append('action', 'toggle');
            formData.append('announcement_id', id);
            formData.append('is_active', isActive ? 1 : 0);
            
            fetch('announcements.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast(`Announcement ${isActive ? 'activated' : 'deactivated'}`);
                } else {
                    showToast('Error updating announcement', 'error');
                }
            })
            .catch(() => showToast('Network error', 'error'));
        }

        // Filter functions
        function performSearch() {
            const search = document.getElementById('searchInput').value;
            const url = new URL(window.location.href);
            url.searchParams.set('search', search);
            window.location.href = url.toString();
        }

        function applyFilters() {
            const audience = document.getElementById('audienceFilter').value;
            const priority = document.getElementById('priorityFilter').value;
            const status = document.getElementById('statusFilter').value;
            
            const url = new URL(window.location.href);
            if (audience) url.searchParams.set('audience', audience);
            else url.searchParams.delete('audience');
            
            if (priority) url.searchParams.set('priority', priority);
            else url.searchParams.delete('priority');
            
            if (status) url.searchParams.set('status', status);
            else url.searchParams.delete('status');
            
            window.location.href = url.toString();
        }

        function clearFilters() {
            window.location.href = 'announcements.php';
        }

        // Bulk actions
        let selectedIds = new Set();

        function toggleSelectAll() {
            const checkboxes = document.querySelectorAll('.announcement-card input[type="checkbox"]');
            const selectAll = document.getElementById('selectAll').checked;
            
            checkboxes.forEach(cb => {
                cb.checked = selectAll;
                const id = cb.closest('.announcement-card').dataset.id;
                if (selectAll) selectedIds.add(id);
                else selectedIds.delete(id);
            });
            
            updateSelectedCount();
        }

        function updateSelectedCount() {
            document.getElementById('selectedCount').textContent = selectedIds.size + ' selected';
        }

        function applyBulkAction() {
            const action = document.getElementById('bulkAction').value;
            if (!action || selectedIds.size === 0) {
                showToast('Select an action and at least one announcement', 'warning');
                return;
            }
            
            if (!confirm(`Are you sure you want to ${action} ${selectedIds.size} announcement(s)?`)) return;
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="action" value="bulk">
                <input type="hidden" name="bulk_action" value="${action}">
                ${Array.from(selectedIds).map(id => `<input type="hidden" name="selected_ids[]" value="${id}">`).join('')}
            `;
            document.body.appendChild(form);
            form.submit();
        }

        // Toast notification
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

        // Handle edit from URL parameter
        <?php if ($editAnnouncement): ?>
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('formAction').value = 'update';
            document.getElementById('modalTitle').textContent = 'Edit Announcement';
            document.getElementById('announcementId').value = '<?php echo $editAnnouncement['id']; ?>';
            document.getElementById('title').value = '<?php echo addslashes($editAnnouncement['title']); ?>';
            document.getElementById('content').value = '<?php echo addslashes($editAnnouncement['content']); ?>';
            document.getElementById('targetAudience').value = '<?php echo $editAnnouncement['target_audience']; ?>';
            document.getElementById('priority').value = '<?php echo $editAnnouncement['priority']; ?>';
            document.getElementById('expiryDate').value = '<?php echo $editAnnouncement['expiry_date']; ?>';
            document.getElementById('sendEmail').checked = <?php echo $editAnnouncement['send_email'] ? 'true' : 'false'; ?>;
            document.getElementById('isActive').checked = <?php echo $editAnnouncement['is_active'] ? 'true' : 'false'; ?>;
            document.getElementById('activeCheckbox').style.display = 'block';
            document.getElementById('announcementModal').classList.add('active');
        });
        <?php endif; ?>
    </script>
</body>
</html>