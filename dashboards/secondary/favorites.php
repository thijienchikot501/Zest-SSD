<?php
// Save as: C:\xampp\htdocs\School\dashboards\secondary\favorites.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$auth = new AuthController();
$auth->requireLogin();

// Check if user is student
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: ../../index.php");
    exit();
}

// Check education level
if (!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'secondary') {
    $level = $_SESSION['education_level'] ?? 'secondary';
    $dashboardPaths = [
        'primary' => '/School/dashboards/primary/dashboard.php',
        'secondary' => '/School/dashboards/secondary/dashboard.php',
        'university' => '/School/dashboards/university/dashboard.php'
    ];
    
    if (isset($dashboardPaths[$level])) {
        header("Location: " . $dashboardPaths[$level]);
        exit();
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        $userId = $_SESSION['user_id'];
        
        // Check if favorites table exists, if not create it
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS user_favorites (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                resource_id INT NOT NULL,
                resource_type VARCHAR(50),
                resource_title VARCHAR(255),
                resource_subject VARCHAR(100),
                file_path VARCHAR(500),
                file_size BIGINT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_user (user_id),
                INDEX idx_resource (resource_id),
                UNIQUE KEY unique_favorite (user_id, resource_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        
        // Handle adding to favorites
        if (isset($_POST['add_favorite'])) {
            $resourceId = $_POST['resource_id'] ?? 0;
            $resourceType = $_POST['resource_type'] ?? 'document';
            $resourceTitle = $_POST['resource_title'] ?? 'Untitled';
            $resourceSubject = $_POST['resource_subject'] ?? '';
            $filePath = $_POST['file_path'] ?? '';
            $fileSize = $_POST['file_size'] ?? 0;
            
            // Check if already favorited
            $checkStmt = $pdo->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND resource_id = ?");
            $checkStmt->execute([$userId, $resourceId]);
            
            if ($checkStmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Already in favorites']);
                exit();
            }
            
            // Insert into favorites
            $stmt = $pdo->prepare("
                INSERT INTO user_favorites (user_id, resource_id, resource_type, resource_title, resource_subject, file_path, file_size)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([$userId, $resourceId, $resourceType, $resourceTitle, $resourceSubject, $filePath, $fileSize]);
            
            echo json_encode(['success' => true, 'message' => 'Added to favorites']);
            exit();
        }
        
        // Handle removing from favorites
        if (isset($_POST['remove_favorite']) || isset($_POST['remove_favorite_ajax'])) {
            $resourceId = $_POST['resource_id'] ?? 0;
            
            $stmt = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND resource_id = ?");
            $stmt->execute([$userId, $resourceId]);
            
            if ($stmt->rowCount() > 0) {
                echo json_encode(['success' => true, 'message' => 'Removed from favorites']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Favorite not found']);
            }
            exit();
        }
        
        // Handle bulk remove
        if (isset($_POST['bulk_remove']) && isset($_POST['resource_ids'])) {
            $resourceIds = json_decode($_POST['resource_ids'], true);
            if (!empty($resourceIds)) {
                $placeholders = implode(',', array_fill(0, count($resourceIds), '?'));
                $stmt = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND resource_id IN ($placeholders)");
                $params = array_merge([$userId], $resourceIds);
                $stmt->execute($params);
                
                echo json_encode(['success' => true, 'message' => 'Removed ' . $stmt->rowCount() . ' items']);
            } else {
                echo json_encode(['success' => false, 'message' => 'No items selected']);
            }
            exit();
        }
        
    } catch (Exception $e) {
        error_log("Favorites error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        exit();
    }
}

// Get user data
$userName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? 'student@edusmart.com';
$userId = $_SESSION['user_id'];
$profilePicture = '';
$streak = 0;

try {
    $db = Database::getInstance();
    $pdo = $db->getConnection();
    
    // Get user's profile picture and details from database
    $stmt = $pdo->prepare("SELECT profile_picture, full_name, email, streak FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $userName = $userData['full_name'] ?? $userName;
        $userEmail = $userData['email'] ?? $userEmail;
        $profilePicture = $userData['profile_picture'] ?? '';
        $streak = $userData['streak'] ?? 0;
    }
    
    // Get user's favorites
    $favoritesStmt = $pdo->prepare("
        SELECT f.*, 
               CASE 
                   WHEN f.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 
                   ELSE 0 
               END as is_new
        FROM user_favorites f
        WHERE f.user_id = ?
        ORDER BY f.created_at DESC
    ");
    $favoritesStmt->execute([$userId]);
    $favorites = $favoritesStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get additional details from original tables if needed
    foreach ($favorites as &$favorite) {
        // Try to get updated view/download counts from original resource
        if ($favorite['resource_type'] === 'video') {
            $resourceStmt = $pdo->prepare("SELECT view_count, download_count FROM videos WHERE id = ?");
        } else {
            // Check both tables
            $resourceStmt = $pdo->prepare("
                SELECT view_count, download_count FROM secondary_resources WHERE id = ?
                UNION
                SELECT view_count, download_count FROM resources WHERE id = ? AND education_level = 'secondary'
            ");
        }
        $resourceStmt->execute([$favorite['resource_id'], $favorite['resource_id']]);
        $resourceData = $resourceStmt->fetch(PDO::FETCH_ASSOC);
        
        if ($resourceData) {
            $favorite['view_count'] = $resourceData['view_count'] ?? 0;
            $favorite['download_count'] = $resourceData['download_count'] ?? 0;
        } else {
            $favorite['view_count'] = 0;
            $favorite['download_count'] = 0;
        }
    }
    
} catch (Exception $e) {
    error_log("Error fetching favorites: " . $e->getMessage());
    $favorites = [];
}

// Function to get profile picture path
function getProfilePicturePath($profilePicture) {
    if (empty($profilePicture)) {
        return '/School/assets/images/default-avatar.png';
    }
    
    $profilePicture = str_replace('/School/School/', '/School/', $profilePicture);
    
    if (strpos($profilePicture, '/School/') === 0) {
        return $profilePicture;
    }
    
    if (strpos($profilePicture, '/uploads/') === 0) {
        return '/School' . $profilePicture;
    }
    
    if (strpos($profilePicture, 'uploads/') === 0) {
        return '/School/' . $profilePicture;
    }
    
    if (strpos($profilePicture, '/') === false) {
        return '/School/uploads/profiles/' . $profilePicture;
    }
    
    return '/School/assets/images/default-avatar.png';
}

// Function to get direct file URL
function getDirectFileUrl($filePath) {
    if (empty($filePath)) {
        return '#';
    }
    
    $filePath = str_replace('/School/School/', '/School/', $filePath);
    $filePath = str_replace('//', '/', $filePath);
    
    if (strpos($filePath, '/School/') === 0) {
        return $filePath;
    }
    
    if (strpos($filePath, 'uploads/') === 0) {
        return '/School/' . $filePath;
    }
    
    if (strpos($filePath, '/uploads/') === 0) {
        return '/School' . $filePath;
    }
    
    return '/School/uploads/' . ltrim($filePath, '/');
}

// Function to get document icon
function getDocumentIcon($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi'])) {
        return 'fa-video';
    } elseif ($type === 'past_paper' || $fileExt === 'pdf') {
        return 'fa-file-pdf';
    } elseif (in_array($fileExt, ['doc', 'docx']) || strpos($type, 'word') !== false) {
        return 'fa-file-word';
    } elseif (in_array($fileExt, ['xls', 'xlsx']) || strpos($type, 'excel') !== false) {
        return 'fa-file-excel';
    } elseif (in_array($fileExt, ['ppt', 'pptx']) || strpos($type, 'powerpoint') !== false) {
        return 'fa-file-powerpoint';
    } elseif ($type === 'link') {
        return 'fa-link';
    } elseif ($type === 'textbook') {
        return 'fa-book';
    } else {
        return 'fa-file-alt';
    }
}

// Function to get document color
function getDocumentColor($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi'])) {
        return '#078930';
    } elseif ($type === 'past_paper' || $fileExt === 'pdf') {
        return '#DA121A';
    } elseif (in_array($fileExt, ['doc', 'docx']) || strpos($type, 'word') !== false) {
        return '#0F47AF';
    } elseif (in_array($fileExt, ['xls', 'xlsx']) || strpos($type, 'excel') !== false) {
        return '#1e7145';
    } elseif (in_array($fileExt, ['ppt', 'pptx']) || strpos($type, 'powerpoint') !== false) {
        return '#d24726';
    } elseif ($type === 'link') {
        return '#FCDD09';
    } elseif ($type === 'textbook') {
        return '#8B4513';
    } else {
        return '#607d8b';
    }
}

// Function to format file size
function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// Get initials for avatar
$nameParts = explode(' ', $userName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$profilePicturePath = getProfilePicturePath($profilePicture);
$firstName = explode(' ', $userName)[0];

// Group favorites by type
$groupedFavorites = [
    'videos' => [],
    'past_papers' => [],
    'textbooks' => [],
    'documents' => [],
    'others' => []
];

foreach ($favorites as $fav) {
    $type = strtolower($fav['resource_type'] ?? '');
    $filePath = strtolower($fav['file_path'] ?? '');
    $fileExt = pathinfo($filePath, PATHINFO_EXTENSION);
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi'])) {
        $groupedFavorites['videos'][] = $fav;
    } elseif ($type === 'past_paper' || $type === 'pastpaper' || strpos($type, 'past') !== false) {
        $groupedFavorites['past_papers'][] = $fav;
    } elseif ($type === 'textbook' || ($fileExt === 'pdf' && ($fav['file_size'] ?? 0) > 10 * 1024 * 1024)) {
        $groupedFavorites['textbooks'][] = $fav;
    } elseif (in_array($fileExt, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt'])) {
        $groupedFavorites['documents'][] = $fav;
    } else {
        $groupedFavorites['others'][] = $fav;
    }
}

// Get counts
$totalFavorites = count($favorites);
$videoCount = count($groupedFavorites['videos']);
$pastPaperCount = count($groupedFavorites['past_papers']);
$textbookCount = count($groupedFavorites['textbooks']);
$documentCount = count($groupedFavorites['documents']);

// Get filter from URL
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';

// Filter favorites based on search and type
$filteredFavorites = $favorites;
if ($filter !== 'all') {
    $filteredFavorites = array_filter($filteredFavorites, function($fav) use ($filter) {
        $type = strtolower($fav['resource_type'] ?? '');
        $filePath = strtolower($fav['file_path'] ?? '');
        $fileExt = pathinfo($filePath, PATHINFO_EXTENSION);
        
        if ($filter === 'videos') {
            return $type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi']);
        } elseif ($filter === 'past_papers') {
            return $type === 'past_paper' || $type === 'pastpaper' || strpos($type, 'past') !== false;
        } elseif ($filter === 'textbooks') {
            return $type === 'textbook' || ($fileExt === 'pdf' && ($fav['file_size'] ?? 0) > 10 * 1024 * 1024);
        } elseif ($filter === 'documents') {
            return in_array($fileExt, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt']) && 
                   !($fileExt === 'pdf' && ($fav['file_size'] ?? 0) > 10 * 1024 * 1024);
        }
        return true;
    });
}

if (!empty($searchQuery)) {
    $filteredFavorites = array_filter($filteredFavorites, function($fav) use ($searchQuery) {
        $titleMatch = stripos($fav['resource_title'] ?? '', $searchQuery) !== false;
        $subjectMatch = stripos($fav['resource_subject'] ?? '', $searchQuery) !== false;
        return $titleMatch || $subjectMatch;
    });
}

// Sort by newest first
usort($filteredFavorites, function($a, $b) {
    return strtotime($b['created_at'] ?? 0) - strtotime($a['created_at'] ?? 0);
});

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

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · My Favorites</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- PDF.js library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    
    <!-- HLS.js for streaming -->
    <script src="https://cdn.jsdelivr.net/npm/hls.js@latest"></script>
    
    <!-- Video.js -->
    <link href="https://vjs.zencdn.net/8.10.0/video-js.css" rel="stylesheet" />
    <script src="https://vjs.zencdn.net/8.10.0/video.min.js"></script>
    
    <!-- Document viewer libraries -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.4.2/mammoth.browser.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
    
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
            --favorite: #fbbf24;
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
        
        .font-large .resource-title {
            font-size: 1.2rem;
        }
        
        .font-large .stat-number {
            font-size: 2.2rem;
        }
        
        .font-xlarge {
            font-size: 120%;
        }
        
        .font-xlarge .resource-title {
            font-size: 1.3rem;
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
            max-width: 1400px;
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

        .search-bar {
            flex: 1;
            max-width: 400px;
            display: flex;
            align-items: center;
            background: white;
            border-radius: 50px;
            padding: 6px 6px 6px 20px;
            border: 2px solid #e2e8f0;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .search-bar:focus-within {
            border-color: var(--primary);
            box-shadow: 0 20px 60px -15px rgba(15, 71, 175, 0.4);
        }

        .search-bar input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 10px 0;
            font-size: 0.95rem;
            outline: none;
        }

        .search-bar button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 10px 24px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            font-size: 0.9rem;
        }

        .search-bar button:hover {
            transform: scale(1.05);
            box-shadow: 0 10px 30px rgba(15, 71, 175, 0.3);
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
            content: "⭐";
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

        .page-header {
            margin: 32px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-title {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-title h1 {
            font-size: 2rem;
            font-weight: 700;
        }

        .favorite-count {
            background: var(--gradient);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
        }

        .action-buttons {
            display: flex;
            gap: 12px;
        }

        .btn {
            padding: 12px 24px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            border: none;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--gradient);
            color: white;
        }

        .btn-primary:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(15,71,175,0.2);
        }

        .btn-outline {
            background: white;
            border: 2px solid #e2e8f0;
            color: var(--dark);
        }

        .btn-outline:hover {
            border-color: var(--primary);
            color: var(--primary);
            transform: translateY(-2px);
        }

        .btn-danger {
            background: #ef4444;
            color: white;
        }

        .btn-danger:hover:not(:disabled) {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-danger:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 32px 0;
        }

        .stat-card {
            background: var(--surface);
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 16px;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
        }

        .stat-card.active {
            border: 2px solid var(--primary);
            background: rgba(15,71,175,0.02);
        }

        .stat-icon {
            width: 56px;
            height: 56px;
            border-radius: 18px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: white;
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

        .filter-tabs {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin: 24px 0;
            padding: 20px 0;
            border-bottom: 1px solid #e2e8f0;
        }

        .filter-tab {
            padding: 10px 24px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
            color: var(--text-soft);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-tab:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .filter-tab.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .filter-tab .count {
            background: rgba(255,255,255,0.2);
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.75rem;
            margin-left: 4px;
        }

        .filter-tab.active .count {
            background: rgba(255,255,255,0.3);
        }

        .selection-bar {
            background: white;
            border-radius: 50px;
            padding: 12px 24px;
            margin: 20px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
            border: 1px solid #e2e8f0;
        }

        .selection-info {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .checkbox-all {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
        }

        .checkbox-all input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
            margin: 24px 0 40px;
        }

        .resource-card {
            background: var(--surface);
            border-radius: 24px;
            padding: 20px;
            box-shadow: var(--shadow);
            border-left: 6px solid;
            cursor: pointer;
            display: flex;
            flex-direction: column;
            height: 100%;
            transition: all 0.3s ease;
            position: relative;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .resource-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .resource-card.selected {
            background: rgba(15,71,175,0.02);
            border: 2px solid var(--primary);
        }

        .resource-checkbox {
            position: absolute;
            top: 16px;
            right: 16px;
            z-index: 2;
        }

        .resource-checkbox input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }

        .resource-icon {
            font-size: 2rem;
            margin-bottom: 12px;
        }

        .resource-title {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 8px;
            padding-right: 30px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .type-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.65rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #475569;
        }

        .new-badge {
            background: var(--accent);
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.65rem;
            font-weight: 600;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.7; }
            100% { opacity: 1; }
        }

        .resource-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            color: var(--text-soft);
            font-size: 0.8rem;
            margin: 12px 0;
        }

        .resource-meta span {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .favorite-date {
            font-size: 0.75rem;
            color: var(--text-soft);
            margin: 8px 0;
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .button-group {
            display: flex;
            gap: 8px;
            margin-top: auto;
            flex-wrap: wrap;
        }

        .button-group .btn-view,
        .button-group .btn-watch,
        .button-group .btn-download,
        .button-group .btn-remove,
        .button-group .btn-textbook {
            flex: 1;
            min-width: 70px;
            padding: 10px 8px;
            font-size: 0.75rem;
            border-radius: 30px;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .button-group .btn-view {
            background: rgba(15,71,175,0.1);
            color: var(--primary);
        }

        .button-group .btn-view:hover {
            background: var(--primary);
            color: white;
        }

        .button-group .btn-watch {
            background: rgba(7,137,48,0.1);
            color: var(--secondary);
        }

        .button-group .btn-watch:hover {
            background: var(--secondary);
            color: white;
        }

        .button-group .btn-download {
            background: rgba(218,18,26,0.1);
            color: var(--accent);
        }

        .button-group .btn-download:hover {
            background: var(--accent);
            color: white;
        }

        .button-group .btn-textbook {
            background: rgba(139,69,19,0.1);
            color: #8B4513;
        }

        .button-group .btn-textbook:hover {
            background: #8B4513;
            color: white;
        }

        .button-group .btn-remove {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
        }

        .button-group .btn-remove:hover {
            background: #ef4444;
            color: white;
        }

        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 40px;
            background: var(--surface);
            border-radius: 24px;
            color: var(--text-soft);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
            color: var(--favorite);
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--dark);
        }

        .empty-state p {
            margin-bottom: 30px;
        }

        .empty-state .btn {
            display: inline-block;
            text-decoration: none;
        }

        .search-results-info {
            background: white;
            padding: 16px 24px;
            border-radius: 50px;
            margin: 20px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
            font-size: 0.9rem;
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
            from { opacity: 0; transform: translateX(-50%) translateY(30px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        /* Modal Styles */
        .video-modal, .pdf-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.9);
            z-index: 10000;
            justify-content: center;
            align-items: center;
        }

        .video-modal.active, .pdf-modal.active {
            display: flex;
        }

        .video-modal-content, .pdf-modal-content {
            width: 90%;
            max-width: 1200px;
            height: 90vh;
            background: #1a1a1a;
            border-radius: 24px;
            overflow: hidden;
            position: relative;
            display: flex;
            flex-direction: column;
        }

        .video-modal video {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .video-modal-close, .pdf-modal-close {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 1.2rem;
            z-index: 10;
            transition: background 0.3s;
        }

        .video-modal-close:hover, .pdf-modal-close:hover {
            background: rgba(255,255,255,0.3);
        }

        .pdf-toolbar {
            background: #2d2d2d;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 20px;
            color: white;
            border-bottom: 1px solid #404040;
            flex-wrap: wrap;
        }

        .pdf-toolbar button {
            background: transparent;
            border: none;
            color: white;
            cursor: pointer;
            font-size: 1rem;
            padding: 8px 16px;
            border-radius: 8px;
            transition: background 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .pdf-toolbar button:hover:not(:disabled) {
            background: #404040;
        }

        .pdf-toolbar button:disabled {
            opacity: 0.3;
            cursor: not-allowed;
        }

        .pdf-page-info {
            margin-left: auto;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .pdf-page-input {
            width: 60px;
            padding: 6px 10px;
            border-radius: 6px;
            border: 1px solid #404040;
            background: #1a1a1a;
            color: white;
            text-align: center;
        }

        .pdf-zoom-controls {
            display: flex;
            gap: 8px;
            margin-left: 20px;
        }

        .pdf-container {
            flex: 1;
            overflow: auto;
            background: #1a1a1a;
            display: flex;
            justify-content: center;
            padding: 20px;
            position: relative;
        }

        .pdf-canvas {
            box-shadow: 0 5px 20px rgba(0,0,0,0.3);
            background: white;
            max-width: 100%;
            height: auto;
        }

        .pdf-loading {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: white;
            font-size: 1.2rem;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 16px;
        }

        .pdf-loading i {
            font-size: 2rem;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* Confirmation Dialog */
        .confirm-dialog {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .confirm-content {
            background: white;
            padding: 32px;
            border-radius: 32px;
            max-width: 400px;
            text-align: center;
            box-shadow: 0 30px 60px rgba(0,0,0,0.3);
        }

        .confirm-content i {
            font-size: 3rem;
            color: #ef4444;
            margin-bottom: 16px;
        }

        .confirm-content h3 {
            font-size: 1.3rem;
            margin-bottom: 8px;
            color: var(--dark);
        }

        .confirm-content p {
            color: var(--text-soft);
            margin-bottom: 24px;
        }

        .confirm-buttons {
            display: flex;
            gap: 12px;
            justify-content: center;
        }

        .confirm-btn {
            padding: 12px 30px;
            border-radius: 40px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.9rem;
        }

        .confirm-btn.cancel {
            background: #e2e8f0;
            color: var(--dark);
        }

        .confirm-btn.cancel:hover {
            background: #d1d5db;
            transform: translateY(-2px);
        }

        .confirm-btn.confirm {
            background: #ef4444;
            color: white;
        }

        .confirm-btn.confirm:hover {
            background: #dc2626;
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(239,68,68,0.2);
        }

        /* Responsive */
        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .resource-grid { grid-template-columns: 1fr; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .search-bar { max-width: 100%; }
            .selection-bar { flex-direction: column; gap: 12px; }
            .accessibility-bar { margin-left: 0; padding-left: 0; border-left: none; }
            .pdf-toolbar { flex-direction: column; align-items: stretch; }
        }

        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="<?php echo $fontSizeClass . ' ' . $contrastClass; ?>">
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="../../index.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-heart" style="color: #fbbf24;"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Favorites</span>
            </a>
            
            <div class="search-bar">
                <input type="text" id="searchInput" placeholder="Search in favorites..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
            </div>
            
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
                            <?php if (!empty($profilePicturePath) && $profilePicturePath != '/School/assets/images/default-avatar.png'): ?>
                                <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" 
                                     alt="Profile" 
                                     onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                            <?php else: ?>
                                <?php echo htmlspecialchars($initials); ?>
                            <?php endif; ?>
                        </div>
                        <div class="user-info">
                            <span class="user-name"><?php echo htmlspecialchars($userName); ?></span>
                            <span class="user-email"><?php echo htmlspecialchars($userEmail); ?></span>
                        </div>
                        <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                    </div>
                    
                    <div class="profile-dropdown-menu">
                        <div class="dropdown-header">
                            <div style="display: flex; align-items: center; gap: 15px;">
                                <div class="avatar" style="width: 50px; height: 50px; font-size: 1.3rem;">
                                    <?php if (!empty($profilePicturePath) && $profilePicturePath != '/School/assets/images/default-avatar.png'): ?>
                                        <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" 
                                             alt="Profile"
                                             onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($initials); ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($userName); ?></h4>
                                    <p style="font-size: 0.8rem; opacity: 0.9;">Secondary Student</p>
                                </div>
                            </div>
                        </div>
                        <a href="dashboard.php" class="dropdown-item"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                        <a href="favorites.php" class="dropdown-item active"><i class="fas fa-heart"></i> Favorites</a>
                        <a href="downloads.php" class="dropdown-item"><i class="fas fa-download"></i> Downloads</a>
                        <div style="height: 1px; background: #eef2f6;"></div>
                        <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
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
                    <?php if (!empty($profilePicturePath) && $profilePicturePath != '/School/assets/images/default-avatar.png'): ?>
                        <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" 
                             alt="Profile"
                             onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                    <?php else: ?>
                        <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                <div class="welcome-text">
                    <h1>Your Favorite Resources, <?php echo htmlspecialchars($firstName); ?>! ⭐</h1>
                    <p>Quick access to all your saved learning materials</p>
                </div>
            </div>
            <div class="streak-badge">
                <i class="fas fa-fire"></i> <?php echo $streak; ?> day study streak
            </div>
        </div>

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <h1><i class="fas fa-heart" style="color: #fbbf24; margin-right: 12px;"></i> My Favorites</h1>
                <span class="favorite-count"><?php echo $totalFavorites; ?> items</span>
            </div>
            <div class="action-buttons">
                <button class="btn btn-outline" onclick="selectAll()" id="selectAllBtn">
                    <i class="fas fa-check-double"></i> Select All
                </button>
                <button class="btn btn-danger" onclick="bulkRemove()" id="bulkRemoveBtn" disabled>
                    <i class="fas fa-trash"></i> Remove Selected
                </button>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Browse Resources
                </a>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card <?php echo $filter == 'all' ? 'active' : ''; ?>" onclick="filterBy('all')">
                <div class="stat-icon"><i class="fas fa-heart"></i></div>
                <div>
                    <div class="stat-number"><?php echo $totalFavorites; ?></div>
                    <div class="stat-label">All Favorites</div>
                </div>
            </div>
            <?php if ($videoCount > 0): ?>
            <div class="stat-card <?php echo $filter == 'videos' ? 'active' : ''; ?>" onclick="filterBy('videos')">
                <div class="stat-icon"><i class="fas fa-video"></i></div>
                <div>
                    <div class="stat-number"><?php echo $videoCount; ?></div>
                    <div class="stat-label">Videos</div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($pastPaperCount > 0): ?>
            <div class="stat-card <?php echo $filter == 'past_papers' ? 'active' : ''; ?>" onclick="filterBy('past_papers')">
                <div class="stat-icon"><i class="fas fa-file-pdf"></i></div>
                <div>
                    <div class="stat-number"><?php echo $pastPaperCount; ?></div>
                    <div class="stat-label">Past Papers</div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($textbookCount > 0): ?>
            <div class="stat-card <?php echo $filter == 'textbooks' ? 'active' : ''; ?>" onclick="filterBy('textbooks')">
                <div class="stat-icon"><i class="fas fa-book"></i></div>
                <div>
                    <div class="stat-number"><?php echo $textbookCount; ?></div>
                    <div class="stat-label">Textbooks</div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($documentCount > 0): ?>
            <div class="stat-card <?php echo $filter == 'documents' ? 'active' : ''; ?>" onclick="filterBy('documents')">
                <div class="stat-icon"><i class="fas fa-file-word"></i></div>
                <div>
                    <div class="stat-number"><?php echo $documentCount; ?></div>
                    <div class="stat-label">Documents</div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <span class="filter-tab <?php echo $filter == 'all' ? 'active' : ''; ?>" onclick="filterBy('all')">
                <i class="fas fa-layer-group"></i> All <span class="count"><?php echo $totalFavorites; ?></span>
            </span>
            <span class="filter-tab <?php echo $filter == 'videos' ? 'active' : ''; ?>" onclick="filterBy('videos')">
                <i class="fas fa-video"></i> Videos <span class="count"><?php echo $videoCount; ?></span>
            </span>
            <span class="filter-tab <?php echo $filter == 'past_papers' ? 'active' : ''; ?>" onclick="filterBy('past_papers')">
                <i class="fas fa-file-pdf"></i> Past Papers <span class="count"><?php echo $pastPaperCount; ?></span>
            </span>
            <span class="filter-tab <?php echo $filter == 'textbooks' ? 'active' : ''; ?>" onclick="filterBy('textbooks')">
                <i class="fas fa-book"></i> Textbooks <span class="count"><?php echo $textbookCount; ?></span>
            </span>
            <span class="filter-tab <?php echo $filter == 'documents' ? 'active' : ''; ?>" onclick="filterBy('documents')">
                <i class="fas fa-file-word"></i> Documents <span class="count"><?php echo $documentCount; ?></span>
            </span>
        </div>

        <?php if (!empty($searchQuery)): ?>
        <div class="search-results-info">
            <span><i class="fas fa-search"></i> Search results for: <strong>"<?php echo htmlspecialchars($searchQuery); ?>"</strong></span>
            <span>Found <?php echo count($filteredFavorites); ?> items</span>
            <a href="favorites.php?filter=<?php echo $filter; ?>" style="color: var(--primary);"><i class="fas fa-times"></i> Clear</a>
        </div>
        <?php endif; ?>

        <!-- Selection Bar -->
        <div class="selection-bar" id="selectionBar" style="display: none;">
            <div class="selection-info">
                <label class="checkbox-all">
                    <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll(this)">
                    <span>Select All</span>
                </label>
                <span id="selectedCount">0 items selected</span>
            </div>
            <div>
                <button class="btn btn-danger" onclick="bulkRemove()" style="padding: 8px 20px;">
                    <i class="fas fa-trash"></i> Remove Selected
                </button>
            </div>
        </div>

        <!-- Resources Grid -->
        <div class="resource-grid">
            <?php if (empty($filteredFavorites)): ?>
                <div class="empty-state">
                    <i class="fas fa-heart"></i>
                    <h3>No favorites yet</h3>
                    <p>Start adding resources to your favorites to see them here.</p>
                    <a href="dashboard.php" class="btn btn-primary" style="text-decoration: none; display: inline-block; padding: 12px 30px;">
                        <i class="fas fa-compass"></i> Browse Resources
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($filteredFavorites as $fav): 
                    $filePath = $fav['file_path'] ?? '';
                    $fileExt = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                    $fileSize = $fav['file_size'] ?? 0;
                    $formattedSize = formatFileSize($fileSize);
                    $fileUrl = getDirectFileUrl($filePath);
                    $isNew = !empty($fav['is_new']);
                    
                    // Determine icon and color
                    $icon = getDocumentIcon($fav['resource_type'] ?? '', $fileExt);
                    $color = getDocumentColor($fav['resource_type'] ?? '', $fileExt);
                    
                    // Determine view action
                    $isVideo = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi']) || $fav['resource_type'] == 'video';
                    $isPDF = $fileExt === 'pdf';
                    $isTextbook = $fav['resource_type'] == 'textbook' || ($fileExt === 'pdf' && $fileSize > 10 * 1024 * 1024);
                    $isWord = in_array($fileExt, ['doc', 'docx']);
                    $isExcel = in_array($fileExt, ['xls', 'xlsx']);
                    $isPowerPoint = in_array($fileExt, ['ppt', 'pptx']);
                    
                    $typeLabel = 'Document';
                    if ($isVideo) $typeLabel = 'Video';
                    elseif ($fav['resource_type'] == 'past_paper' || $fav['resource_type'] == 'pastpaper') $typeLabel = 'Past Paper';
                    elseif ($isTextbook) $typeLabel = 'Textbook';
                    elseif ($isPDF) $typeLabel = 'PDF';
                    elseif ($isWord) $typeLabel = 'Word';
                    elseif ($isExcel) $typeLabel = 'Excel';
                    elseif ($isPowerPoint) $typeLabel = 'Presentation';
                ?>
                <div class="resource-card" data-id="<?php echo $fav['id']; ?>" data-resource-id="<?php echo $fav['resource_id']; ?>" style="border-left-color: <?php echo $color; ?>;" onclick="handleCardClick(event, <?php echo $fav['resource_id']; ?>)">
                    <div class="resource-checkbox" onclick="event.stopPropagation()">
                        <input type="checkbox" class="resource-checkbox-input" value="<?php echo $fav['resource_id']; ?>" onchange="updateSelection(this)">
                    </div>
                    
                    <div class="resource-icon"><i class="fas <?php echo $icon; ?>" style="color: <?php echo $color; ?>;"></i></div>
                    
                    <div class="resource-title">
                        <?php echo htmlspecialchars($fav['resource_title'] ?? 'Untitled'); ?>
                        <span class="type-badge"><?php echo $typeLabel; ?></span>
                        <?php if ($isNew): ?>
                            <span class="new-badge">NEW</span>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($fav['resource_subject'])): ?>
                    <div style="font-size: 0.8rem; color: var(--primary); margin-bottom: 4px;">
                        <i class="fas fa-book"></i> <?php echo htmlspecialchars($fav['resource_subject']); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="resource-meta">
                        <?php if ($fileSize > 0): ?>
                        <span><i class="fas fa-weight-hanging"></i> <?php echo $formattedSize; ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-download"></i> <?php echo $fav['download_count'] ?? 0; ?></span>
                        <span><i class="fas fa-eye"></i> <?php echo $fav['view_count'] ?? 0; ?></span>
                    </div>
                    
                    <div class="favorite-date">
                        <i class="far fa-clock"></i> Saved on <?php echo date('M d, Y', strtotime($fav['created_at'])); ?>
                    </div>
                    
                    <div class="button-group" onclick="event.stopPropagation()">
                        <?php if ($isVideo): ?>
                        <button class="btn-watch" onclick="playVideoStream('<?php echo htmlspecialchars($fileUrl); ?>', <?php echo $fav['resource_id']; ?>)">
                            <i class="fas fa-play"></i> Watch
                        </button>
                        <?php elseif ($isPDF): ?>
                        <button class="btn-view" onclick="viewPDF('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', <?php echo $fav['resource_id']; ?>)">
                            <i class="fas fa-book-open"></i> Read
                        </button>
                        <?php elseif ($isTextbook): ?>
                        <button class="btn-textbook" onclick="viewLargeDocument('<?php echo htmlspecialchars($fileUrl); ?>', 'pdf', '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', <?php echo $fav['resource_id']; ?>)">
                            <i class="fas fa-book"></i> Read
                        </button>
                        <?php elseif ($isWord || $isExcel || $isPowerPoint): ?>
                        <button class="btn-view" onclick="viewLocalDocument('<?php echo htmlspecialchars($fileUrl); ?>', '<?php 
                            if ($isWord) echo 'word';
                            elseif ($isExcel) echo 'excel';
                            elseif ($isPowerPoint) echo 'powerpoint';
                        ?>', '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', <?php echo $fav['resource_id']; ?>)">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <?php else: ?>
                        <button class="btn-view" onclick="viewDocument('<?php echo htmlspecialchars($fileUrl); ?>', <?php echo $fav['resource_id']; ?>, '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', '<?php echo $fileExt; ?>')">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <?php endif; ?>
                        
                        <button class="btn-download" onclick="downloadResource(<?php echo $fav['resource_id']; ?>, '<?php echo $fav['resource_type']; ?>', '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', '<?php echo $fileExt; ?>')">
                            <i class="fas fa-download"></i> DL
                        </button>
                        
                        <button class="btn-remove" onclick="removeFavorite(<?php echo $fav['resource_id']; ?>, this)">
                            <i class="fas fa-trash"></i> Remove
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Video Modal -->
    <div class="video-modal" id="videoModal">
        <div class="video-modal-content">
            <button class="video-modal-close" onclick="closeVideo()"><i class="fas fa-times"></i></button>
            <video id="videoPlayer" class="video-js vjs-default-skin" controls preload="auto" data-setup='{"fluid": true}'>
                <source src="" type="video/mp4">
                <p class="vjs-no-js">Your browser doesn't support video playback.</p>
            </video>
        </div>
    </div>

    <!-- PDF Modal -->
    <div class="pdf-modal" id="pdfModal">
        <div class="pdf-modal-content">
            <button class="pdf-modal-close" onclick="closePDF()"><i class="fas fa-times"></i></button>
            <div class="pdf-toolbar">
                <button onclick="previousPage()" id="prevPage" disabled>
                    <i class="fas fa-chevron-left"></i> Prev
                </button>
                <button onclick="nextPage()" id="nextPage" disabled>
                    Next <i class="fas fa-chevron-right"></i>
                </button>
                <div class="pdf-page-info">
                    <span>Page</span>
                    <input type="number" id="pageNum" class="pdf-page-input" value="1" min="1" onchange="goToPage()">
                    <span>of <span id="pageCount">-</span></span>
                </div>
                <div class="pdf-zoom-controls">
                    <button onclick="zoomOut()" title="Zoom Out">
                        <i class="fas fa-search-minus"></i>
                    </button>
                    <span id="zoomLevel">100%</span>
                    <button onclick="zoomIn()" title="Zoom In">
                        <i class="fas fa-search-plus"></i>
                    </button>
                </div>
                <button onclick="downloadCurrentPDF()" title="Download PDF">
                    <i class="fas fa-download"></i>
                </button>
            </div>
            <div class="pdf-container" id="pdfContainer">
                <div class="pdf-loading" id="pdfLoading">
                    <i class="fas fa-spinner"></i>
                    <span>Loading PDF...</span>
                </div>
                <canvas id="pdfCanvas" class="pdf-canvas"></canvas>
            </div>
        </div>
    </div>

    <script>
        const baseUrl = '/School';
        
        // PDF Viewer Variables
        let pdfDoc = null;
        let pageNum = 1;
        let pageCount = 0;
        let pageRendering = false;
        let pageNumPending = null;
        let scale = 1.0;
        let currentPDFUrl = '';
        let currentPDFTitle = '';
        let currentResourceId = null;
        
        // Video Player
        let videoPlayer = null;
        let videoInitialized = false;
        
        // Selection variables
        let selectedItems = new Set();
        
        // Set up PDF.js worker
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        // Initialize video player
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                initVideoPlayer();
            }, 500);
        });

        window.addEventListener('load', function() {
            if (!videoInitialized) {
                initVideoPlayer();
            }
        });

        function initVideoPlayer() {
            const videoElement = document.getElementById('videoPlayer');
            if (!videoElement) return false;
            
            try {
                if (typeof videojs === 'undefined') return false;
                
                if (videoPlayer && typeof videoPlayer.dispose === 'function') {
                    videoPlayer.dispose();
                }
                
                videoPlayer = videojs('videoPlayer', {
                    controls: true,
                    autoplay: false,
                    preload: 'auto',
                    fluid: true
                });
                
                videoInitialized = true;
                return true;
            } catch (e) {
                console.error('Error initializing video player:', e);
                return false;
            }
        }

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

        // Search function
        function performSearch() {
            const searchTerm = document.getElementById('searchInput').value;
            const url = new URL(window.location.href);
            url.searchParams.set('search', searchTerm);
            window.location.href = url.toString();
        }

        document.getElementById('searchInput').addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                performSearch();
            }
        });

        // Filter function
        function filterBy(type) {
            const url = new URL(window.location.href);
            url.searchParams.set('filter', type);
            window.location.href = url.toString();
        }

        // Handle card click (prevent when clicking checkbox or buttons)
        function handleCardClick(event, resourceId) {
            // Don't navigate if clicking on checkbox or button
            if (event.target.closest('.resource-checkbox') || event.target.closest('button')) {
                return;
            }
            
            // Find the resource and determine type to open appropriate view
            const card = event.currentTarget;
            const fileUrl = card.querySelector('.btn-view')?.getAttribute('onclick')?.match(/'([^']+)'/)?.[1] ||
                           card.querySelector('.btn-watch')?.getAttribute('onclick')?.match(/'([^']+)'/)?.[1] ||
                           card.querySelector('.btn-textbook')?.getAttribute('onclick')?.match(/'([^']+)'/)?.[1];
            
            if (card.querySelector('.btn-watch')) {
                // It's a video
                const watchBtn = card.querySelector('.btn-watch');
                if (watchBtn) watchBtn.click();
            } else if (card.querySelector('.btn-textbook')) {
                // It's a textbook
                const textbookBtn = card.querySelector('.btn-textbook');
                if (textbookBtn) textbookBtn.click();
            } else if (card.querySelector('.btn-view')) {
                // It's a document
                const viewBtn = card.querySelector('.btn-view');
                if (viewBtn) viewBtn.click();
            }
        }

        // Selection functions
        function updateSelection(checkbox) {
            const resourceId = checkbox.value;
            const card = checkbox.closest('.resource-card');
            
            if (checkbox.checked) {
                selectedItems.add(resourceId);
                card.classList.add('selected');
            } else {
                selectedItems.delete(resourceId);
                card.classList.remove('selected');
            }
            
            updateSelectionUI();
        }

        function toggleSelectAll(checkbox) {
            const checkboxes = document.querySelectorAll('.resource-checkbox-input');
            checkboxes.forEach(cb => {
                cb.checked = checkbox.checked;
                const resourceId = cb.value;
                const card = cb.closest('.resource-card');
                
                if (checkbox.checked) {
                    selectedItems.add(resourceId);
                    card.classList.add('selected');
                } else {
                    selectedItems.delete(resourceId);
                    card.classList.remove('selected');
                }
            });
            
            updateSelectionUI();
        }

        function selectAll() {
            const selectAllCheckbox = document.getElementById('selectAllCheckbox');
            if (selectAllCheckbox) {
                selectAllCheckbox.checked = true;
                toggleSelectAll(selectAllCheckbox);
            } else {
                // First time - show selection bar and select all
                document.getElementById('selectionBar').style.display = 'flex';
                const checkboxes = document.querySelectorAll('.resource-checkbox-input');
                checkboxes.forEach(cb => {
                    cb.checked = true;
                    selectedItems.add(cb.value);
                    cb.closest('.resource-card').classList.add('selected');
                });
                updateSelectionUI();
            }
        }

        function updateSelectionUI() {
            const selectionBar = document.getElementById('selectionBar');
            const selectedCount = document.getElementById('selectedCount');
            const bulkRemoveBtn = document.getElementById('bulkRemoveBtn');
            const selectAllBtn = document.getElementById('selectAllBtn');
            const selectAllCheckbox = document.getElementById('selectAllCheckbox');
            
            const count = selectedItems.size;
            
            if (count > 0) {
                selectionBar.style.display = 'flex';
                selectedCount.textContent = `${count} item${count > 1 ? 's' : ''} selected`;
                bulkRemoveBtn.disabled = false;
                
                if (selectAllCheckbox) {
                    const totalCheckboxes = document.querySelectorAll('.resource-checkbox-input').length;
                    selectAllCheckbox.checked = count === totalCheckboxes;
                    selectAllCheckbox.indeterminate = count > 0 && count < totalCheckboxes;
                }
            } else {
                selectionBar.style.display = 'none';
                bulkRemoveBtn.disabled = true;
                if (selectAllBtn) {
                    selectAllBtn.innerHTML = '<i class="fas fa-check-double"></i> Select All';
                }
            }
        }

        // Bulk remove function
        function bulkRemove() {
            if (selectedItems.size === 0) return;
            
            showConfirmDialog(
                `Remove ${selectedItems.size} item${selectedItems.size > 1 ? 's' : ''}?`,
                'This action cannot be undone.',
                async () => {
                    const resourceIds = Array.from(selectedItems);
                    
                    const formData = new FormData();
                    formData.append('bulk_remove', 'true');
                    formData.append('resource_ids', JSON.stringify(resourceIds));
                    
                    try {
                        const response = await fetch('favorites.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const result = await response.json();
                        
                        if (result.success) {
                            showToast(result.message, 'success');
                            // Remove cards from UI
                            resourceIds.forEach(id => {
                                const card = document.querySelector(`.resource-card[data-resource-id="${id}"]`);
                                if (card) card.remove();
                            });
                            selectedItems.clear();
                            updateSelectionUI();
                            
                            // Reload if no items left
                            if (document.querySelectorAll('.resource-card').length === 0) {
                                setTimeout(() => location.reload(), 1500);
                            }
                        } else {
                            showToast(result.message, 'error');
                        }
                    } catch (error) {
                        console.error('Bulk remove error:', error);
                        showToast('Network error. Please try again.', 'error');
                    }
                }
            );
        }

        // Remove single favorite
        async function removeFavorite(resourceId, btn) {
            showConfirmDialog(
                'Remove from favorites?',
                'This item will be removed from your favorites.',
                async () => {
                    // Show loading state
                    const originalHtml = btn.innerHTML;
                    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
                    btn.disabled = true;
                    
                    const formData = new FormData();
                    formData.append('remove_favorite', 'true');
                    formData.append('resource_id', resourceId);
                    
                    try {
                        const response = await fetch('favorites.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const result = await response.json();
                        
                        if (result.success) {
                            showToast('Removed from favorites', 'success');
                            // Remove card with animation
                            const card = btn.closest('.resource-card');
                            card.style.transition = 'all 0.3s';
                            card.style.opacity = '0';
                            card.style.transform = 'scale(0.8)';
                            
                            setTimeout(() => {
                                card.remove();
                                selectedItems.delete(resourceId);
                                updateSelectionUI();
                                
                                // Reload if no items left
                                if (document.querySelectorAll('.resource-card').length === 0) {
                                    location.reload();
                                }
                            }, 300);
                        } else {
                            showToast(result.message, 'error');
                            btn.innerHTML = originalHtml;
                            btn.disabled = false;
                        }
                    } catch (error) {
                        console.error('Remove error:', error);
                        showToast('Network error. Please try again.', 'error');
                        btn.innerHTML = originalHtml;
                        btn.disabled = false;
                    }
                }
            );
        }

        // Download resource
        async function downloadResource(resourceId, type, title, fileExt) {
            showToast('Preparing download...', 'info');
            
            try {
                // Find the resource in the page
                const card = document.querySelector(`.resource-card[data-resource-id="${resourceId}"]`);
                const viewBtn = card.querySelector('.btn-view, .btn-watch, .btn-textbook');
                const onclickAttr = viewBtn?.getAttribute('onclick') || '';
                const filePathMatch = onclickAttr.match(/'([^']+)'/);
                const filePath = filePathMatch ? filePathMatch[1] : '';
                
                if (filePath) {
                    const fullUrl = filePath.startsWith('http') ? filePath : baseUrl + (filePath.startsWith('/') ? filePath : '/' + filePath);
                    
                    const a = document.createElement('a');
                    a.href = fullUrl;
                    a.download = title + '.' + (fileExt || 'pdf');
                    a.style.display = 'none';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    
                    showToast('Download started!');
                    
                    // Update download count in UI
                    const downloadSpan = card.querySelector('.resource-meta span i.fa-download')?.parentElement;
                    if (downloadSpan) {
                        const count = parseInt(downloadSpan.textContent.match(/\d+/)?.[0] || '0');
                        downloadSpan.innerHTML = `<i class="fas fa-download"></i> ${count + 1}`;
                    }
                } else {
                    showToast('File not found', 'error');
                }
            } catch (error) {
                console.error('Download error:', error);
                showToast('Download failed. Please try again.', 'error');
            }
        }

        // PDF Functions
        function viewPDF(filePath, title, resourceId) {
            if (!filePath || filePath === '#') {
                showToast('PDF file not found', 'error');
                return;
            }
            
            const modal = document.getElementById('pdfModal');
            const loadingEl = document.getElementById('pdfLoading');
            const canvas = document.getElementById('pdfCanvas');
            const pageInput = document.getElementById('pageNum');
            
            pageNum = 1;
            scale = 1.0;
            currentPDFUrl = filePath;
            currentPDFTitle = title;
            currentResourceId = resourceId;
            
            loadingEl.style.display = 'flex';
            canvas.style.display = 'none';
            
            let cleanPath = filePath;
            cleanPath = cleanPath.replace(/\/School\/School\//g, '/School/');
            
            let fullUrl;
            if (cleanPath.startsWith('http://') || cleanPath.startsWith('https://')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/School/')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/')) {
                fullUrl = baseUrl + cleanPath;
            } else {
                fullUrl = baseUrl + '/' + cleanPath;
            }
            
            pdfjsLib.getDocument(fullUrl).promise.then(function(pdfDoc_) {
                pdfDoc = pdfDoc_;
                pageCount = pdfDoc.numPages;
                document.getElementById('pageCount').textContent = pageCount;
                pageInput.max = pageCount;
                
                loadingEl.style.display = 'none';
                canvas.style.display = 'block';
                
                document.getElementById('prevPage').disabled = true;
                document.getElementById('nextPage').disabled = pageCount <= 1;
                
                renderPage(pageNum);
                modal.classList.add('active');
                
                trackView(resourceId);
            }).catch(function(error) {
                console.error('Error loading PDF:', error);
                loadingEl.innerHTML = '<i class="fas fa-exclamation-circle"></i> Error loading PDF. Please try downloading instead.';
                setTimeout(() => {
                    modal.classList.remove('active');
                }, 2000);
            });
        }

        function renderPage(num) {
            pageRendering = true;
            
            pdfDoc.getPage(num).then(function(page) {
                const canvas = document.getElementById('pdfCanvas');
                const ctx = canvas.getContext('2d');
                
                const viewport = page.getViewport({ scale: scale });
                canvas.height = viewport.height;
                canvas.width = viewport.width;
                
                const renderContext = {
                    canvasContext: ctx,
                    viewport: viewport
                };
                
                const renderTask = page.render(renderContext);
                
                renderTask.promise.then(function() {
                    pageRendering = false;
                    document.getElementById('zoomLevel').textContent = Math.round(scale * 100) + '%';
                    
                    if (pageNumPending !== null) {
                        renderPage(pageNumPending);
                        pageNumPending = null;
                    }
                });
            });
            
            document.getElementById('pageNum').value = num;
        }

        function queueRenderPage(num) {
            if (pageRendering) {
                pageNumPending = num;
            } else {
                renderPage(num);
            }
        }

        function previousPage() {
            if (pageNum <= 1) return;
            pageNum--;
            queueRenderPage(pageNum);
            updateNavButtons();
        }

        function nextPage() {
            if (pageNum >= pageCount) return;
            pageNum++;
            queueRenderPage(pageNum);
            updateNavButtons();
        }

        function goToPage() {
            const input = document.getElementById('pageNum');
            const pageNumber = parseInt(input.value);
            
            if (pageNumber >= 1 && pageNumber <= pageCount) {
                pageNum = pageNumber;
                queueRenderPage(pageNum);
                updateNavButtons();
            } else {
                input.value = pageNum;
            }
        }

        function updateNavButtons() {
            document.getElementById('prevPage').disabled = pageNum <= 1;
            document.getElementById('nextPage').disabled = pageNum >= pageCount;
        }

        function zoomIn() {
            scale += 0.2;
            if (scale > 3) scale = 3;
            queueRenderPage(pageNum);
        }

        function zoomOut() {
            scale -= 0.2;
            if (scale < 0.5) scale = 0.5;
            queueRenderPage(pageNum);
        }

        function downloadCurrentPDF() {
            const cleanPath = currentPDFUrl.startsWith('/') ? currentPDFUrl : '/' + currentPDFUrl;
            window.open(baseUrl + cleanPath, '_blank');
        }

        function closePDF() {
            const modal = document.getElementById('pdfModal');
            modal.classList.remove('active');
            
            if (pdfDoc) {
                pdfDoc.destroy();
                pdfDoc = null;
            }
        }

        // Video Functions
        function playVideoStream(filePath, videoId) {
            if (!filePath || filePath === '#') {
                showToast('Video file not found', 'error');
                return;
            }
            
            const modal = document.getElementById('videoModal');
            
            let cleanPath = filePath;
            cleanPath = cleanPath.replace(/\/School\/School\//g, '/School/');
            
            let fullUrl;
            if (cleanPath.startsWith('http://') || cleanPath.startsWith('https://')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/School/')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/')) {
                fullUrl = baseUrl + cleanPath;
            } else {
                fullUrl = baseUrl + '/' + cleanPath;
            }
            
            const isYouTube = fullUrl.includes('youtube.com') || fullUrl.includes('youtu.be');
            
            modal.classList.add('active');
            
            const videoContainer = document.querySelector('#videoModal .video-modal-content');
            
            if (isYouTube) {
                let youtubeId = '';
                if (fullUrl.includes('youtube.com/watch')) {
                    try {
                        const urlParams = new URLSearchParams(new URL(fullUrl).search);
                        youtubeId = urlParams.get('v');
                    } catch (e) {}
                } else if (fullUrl.includes('youtu.be/')) {
                    youtubeId = fullUrl.split('youtu.be/')[1].split('?')[0];
                }
                
                if (youtubeId) {
                    videoContainer.innerHTML = `
                        <button class="video-modal-close" onclick="closeVideo()"><i class="fas fa-times"></i></button>
                        <iframe width="100%" height="100%" src="https://www.youtube.com/embed/${youtubeId}" 
                                frameborder="0" allowfullscreen style="position: absolute; top: 0; left: 0;"></iframe>
                    `;
                } else {
                    showToast('Invalid YouTube URL', 'error');
                    modal.classList.remove('active');
                }
            } else {
                videoContainer.innerHTML = `
                    <button class="video-modal-close" onclick="closeVideo()"><i class="fas fa-times"></i></button>
                    <video id="nativeVideoPlayer" controls style="width: 100%; height: 100%; background: black;" autoplay>
                        <source src="${fullUrl}" type="video/mp4">
                        Your browser does not support the video tag.
                    </video>
                `;
                
                const nativeVideo = document.getElementById('nativeVideoPlayer');
                if (nativeVideo) {
                    nativeVideo.addEventListener('error', function() {
                        showToast('Error loading video. Try downloading instead.', 'error');
                    });
                    
                    nativeVideo.play().catch(function() {
                        showToast('Video playback failed. Try downloading instead.', 'error');
                    });
                }
                
                trackView(videoId);
            }
        }

        function closeVideo() {
            const modal = document.getElementById('videoModal');
            const videoContainer = document.querySelector('#videoModal .video-modal-content');
            
            videoContainer.innerHTML = `
                <button class="video-modal-close" onclick="closeVideo()"><i class="fas fa-times"></i></button>
                <video id="videoPlayer" class="video-js vjs-default-skin" controls preload="auto" data-setup='{"fluid": true}'>
                    <source src="" type="video/mp4">
                    <p class="vjs-no-js">Your browser doesn't support video playback.</p>
                </video>
            `;
            
            setTimeout(initVideoPlayer, 100);
            modal.classList.remove('active');
        }

        // Document Viewer Functions
        function viewDocument(filePath, resourceId, title, fileExt) {
            if (!filePath || filePath === '#') {
                showToast('Document path is missing', 'error');
                return;
            }
            
            let cleanPath = filePath;
            cleanPath = cleanPath.replace(/\/School\/School\//g, '/School/');
            
            let fullUrl;
            if (cleanPath.startsWith('http://') || cleanPath.startsWith('https://')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/School/')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/')) {
                fullUrl = baseUrl + cleanPath;
            } else {
                fullUrl = baseUrl + '/' + cleanPath;
            }
            
            let ext = (fileExt || cleanPath.split('.').pop() || '').toLowerCase();
            
            showToast('Opening document...', 'info');
            
            fetch(fullUrl, { method: 'HEAD' })
                .then(response => {
                    if (!response.ok) {
                        showToast(`File not found (${response.status})`, 'error');
                        return;
                    }
                    
                    if (ext === 'pdf') {
                        viewPDF(cleanPath, title, resourceId);
                    } 
                    else if (['doc', 'docx'].includes(ext)) {
                        viewLocalDocument(cleanPath, 'word', title, resourceId);
                    }
                    else if (['xls', 'xlsx'].includes(ext)) {
                        viewLocalDocument(cleanPath, 'excel', title, resourceId);
                    }
                    else if (['ppt', 'pptx'].includes(ext)) {
                        viewLocalDocument(cleanPath, 'powerpoint', title, resourceId);
                    }
                    else if (['txt', 'csv', 'json', 'xml'].includes(ext)) {
                        window.open(fullUrl, '_blank');
                        showToast('File opened in new tab', 'success');
                    }
                    else if (['jpg', 'jpeg', 'png', 'gif'].includes(ext)) {
                        window.open(fullUrl, '_blank');
                        showToast('Image opened in new tab', 'success');
                    }
                    else if (['mp4', 'webm', 'ogg', 'mov'].includes(ext)) {
                        playVideoStream(cleanPath, resourceId);
                    }
                    else {
                        downloadResource(resourceId, 'document', title, ext);
                        showToast('File type cannot be previewed. Download started.', 'info');
                    }
                    
                    trackView(resourceId);
                })
                .catch(() => {
                    showToast('Error accessing file. Try downloading instead.', 'error');
                });
        }

        function viewLocalDocument(filePath, docType, title, resourceId) {
            if (!filePath) {
                showToast('Document not found', 'error');
                return;
            }
            
            let cleanPath = filePath;
            cleanPath = cleanPath.replace(/\/School\/School\//g, '/School/');
            
            let fullUrl;
            if (cleanPath.startsWith('http://') || cleanPath.startsWith('https://')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/School/')) {
                fullUrl = cleanPath;
            } else if (cleanPath.startsWith('/')) {
                fullUrl = baseUrl + cleanPath;
            } else {
                fullUrl = baseUrl + '/' + cleanPath;
            }
            
            const fileExt = filePath.split('.').pop().toLowerCase();
            
            if (fileExt === 'pdf') {
                viewPDF(filePath, title, resourceId);
                return;
            }
            
            if (typeof mammoth === 'undefined' || typeof XLSX === 'undefined') {
                alert('Document viewer libraries not loaded. Please refresh the page.');
                return;
            }
            
            const modal = document.createElement('div');
            modal.className = 'document-modal-local';
            modal.style.cssText = 'position:fixed;top:0;left:0;right:0;bottom:0;background:rgba(0,0,0,0.9);z-index:10001;display:flex;align-items:center;justify-content:center;';
            
            let icon = 'fa-file-word';
            let color = '#0F47AF';
            let typeName = 'Word Document';
            
            if (fileExt === 'xlsx' || fileExt === 'xls') {
                icon = 'fa-file-excel';
                color = '#1e7145';
                typeName = 'Excel Spreadsheet';
            } else if (fileExt === 'pptx' || fileExt === 'ppt') {
                icon = 'fa-file-powerpoint';
                color = '#d24726';
                typeName = 'PowerPoint Presentation';
            } else if (fileExt === 'txt') {
                icon = 'fa-file-alt';
                color = '#607d8b';
                typeName = 'Text File';
            }
            
            modal.innerHTML = `
                <div class="document-viewer-content" style="background:white;width:95%;max-width:1200px;height:95%;border-radius:24px;overflow:hidden;display:flex;flex-direction:column;box-shadow:0 20px 40px rgba(0,0,0,0.2);">
                    <div class="document-viewer-header" style="padding:16px 24px;background:var(--gradient);color:white;display:flex;justify-content:space-between;align-items:center;">
                        <div class="document-viewer-title" style="display:flex;align-items:center;gap:12px;">
                            <i class="fas ${icon}" style="font-size:1.5rem;"></i>
                            <h3 style="font-size:1.1rem;font-weight:600;">${escapeHtml(title)}</h3>
                            <span class="document-type-badge" style="background:rgba(255,255,255,0.2);padding:4px 12px;border-radius:20px;font-size:0.8rem;">${typeName}</span>
                        </div>
                        <div class="document-viewer-actions" style="display:flex;gap:8px;">
                            <button class="document-viewer-btn" onclick="downloadResource(${resourceId}, 'document', '${escapeJs(title)}', '${fileExt}')" style="background:white;color:var(--primary);border:none;padding:8px 20px;border-radius:30px;cursor:pointer;font-weight:600;display:flex;align-items:center;gap:8px;">
                                <i class="fas fa-download"></i> Download
                            </button>
                            <button class="document-viewer-close" onclick="this.closest('.document-modal-local').remove()" style="background:rgba(255,255,255,0.2);color:white;border:none;width:36px;height:36px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center;">
                                <i class="fas fa-times"></i>
                            </button>
                        </div>
                    </div>
                    <div class="document-viewer-body" id="docViewer-${resourceId}" style="flex:1;overflow:auto;padding:24px;background:#f8fafd;">
                        <div class="document-loading" style="text-align:center;padding:60px;">
                            <div class="loading-spinner" style="display:inline-block;width:50px;height:50px;border:3px solid #e2e8f0;border-top-color:var(--primary);border-radius:50%;animation:spin 1s linear infinite;margin-bottom:20px;"></div>
                            <p style="color:#64748b;">Loading document...</p>
                        </div>
                    </div>
                </div>
            `;
            
            document.body.appendChild(modal);
            
            const container = document.getElementById(`docViewer-${resourceId}`);
            
            fetch(fullUrl)
                .then(response => {
                    if (!response.ok) throw new Error('Failed to load document');
                    return response.arrayBuffer();
                })
                .then(data => {
                    if (fileExt === 'docx' || fileExt === 'doc') {
                        mammoth.convertToHtml({ arrayBuffer: data })
                            .then(result => {
                                container.innerHTML = `
                                    <div style="max-width:800px;margin:0 auto;background:white;padding:40px;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,0.05);">
                                        ${result.value}
                                    </div>
                                `;
                            })
                            .catch(err => {
                                showFallback(container, resourceId, title, fileExt, err.message);
                            });
                    }
                    else if (fileExt === 'xlsx' || fileExt === 'xls') {
                        try {
                            const workbook = XLSX.read(data, { type: 'array' });
                            let html = '<div style="max-width:100%;">';
                            
                            workbook.SheetNames.forEach(sheetName => {
                                const worksheet = workbook.Sheets[sheetName];
                                const sheetHtml = XLSX.utils.sheet_to_html(worksheet);
                                
                                html += `
                                    <div style="margin-bottom:30px;background:white;border-radius:12px;padding:20px;box-shadow:0 2px 8px rgba(0,0,0,0.05);">
                                        <h4 style="margin-bottom:15px;color:${color};font-size:1rem;">${escapeHtml(sheetName)}</h4>
                                        <div style="overflow-x:auto;">
                                            ${sheetHtml}
                                        </div>
                                    </div>
                                `;
                            });
                            
                            html += '</div>';
                            container.innerHTML = html;
                        } catch (err) {
                            showFallback(container, resourceId, title, fileExt, err.message);
                        }
                    }
                    else if (fileExt === 'txt') {
                        const decoder = new TextDecoder('utf-8');
                        const text = decoder.decode(data);
                        container.innerHTML = `
                            <div style="max-width:800px;margin:0 auto;background:white;padding:30px;border-radius:16px;box-shadow:0 2px 10px rgba(0,0,0,0.05);">
                                <pre style="white-space:pre-wrap;font-family:monospace;font-size:0.9rem;color:#333;">${escapeHtml(text)}</pre>
                            </div>
                        `;
                    }
                    else {
                        showFallback(container, resourceId, title, fileExt, 'File type not supported for preview');
                    }
                })
                .catch(error => {
                    showFallback(container, resourceId, title, fileExt, error.message);
                });
            
            trackView(resourceId);
        }

        function viewLargeDocument(filePath, docType, title, resourceId) {
            viewLocalDocument(filePath, docType, title, resourceId);
        }

        function showFallback(container, resourceId, title, fileExt, errorMsg) {
            container.innerHTML = `
                <div style="max-width:500px;margin:60px auto;text-align:center;background:white;padding:40px;border-radius:24px;box-shadow:0 10px 30px rgba(0,0,0,0.1);">
                    <i class="fas fa-exclamation-circle" style="font-size:4rem;color:#ef4444;margin-bottom:20px;"></i>
                    <h3 style="margin-bottom:10px;color:#333;">Cannot Preview File</h3>
                    <p style="color:#666;margin-bottom:20px;">${escapeHtml(errorMsg)}</p>
                    <div style="display:flex;gap:10px;justify-content:center;">
                        <button onclick="downloadResource(${resourceId}, 'document', '${escapeJs(title)}', '${fileExt}')" style="padding:12px 30px;background:var(--gradient);color:white;border:none;border-radius:40px;cursor:pointer;font-weight:600;">
                            <i class="fas fa-download"></i> Download
                        </button>
                    </div>
                </div>
            `;
        }

        // Track view
        function trackView(resourceId) {
            // Optional: Add API call to increment view count
            console.log('View tracked:', resourceId);
        }

        // Toast notification
        function showToast(message, type = 'success') {
            let toast = document.querySelector('.toast-message');
            if (toast) toast.remove();
            
            toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = type === 'error' ? '#dc2626' : (type === 'info' ? '#3b82f6' : 'var(--gradient)');
            toast.innerHTML = `<i class="fas ${type === 'error' ? 'fa-exclamation-circle' : (type === 'info' ? 'fa-info-circle' : 'fa-check-circle')}"></i> ${message}`;
            
            document.body.appendChild(toast);
            
            setTimeout(() => {
                toast.style.animation = 'slideUp 0.3s reverse';
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        // Confirmation dialog
        function showConfirmDialog(title, message, onConfirm) {
            const dialog = document.createElement('div');
            dialog.className = 'confirm-dialog';
            dialog.innerHTML = `
                <div class="confirm-content">
                    <i class="fas fa-exclamation-triangle"></i>
                    <h3>${title}</h3>
                    <p>${message}</p>
                    <div class="confirm-buttons">
                        <button class="confirm-btn cancel" onclick="this.closest('.confirm-dialog').remove()">Cancel</button>
                        <button class="confirm-btn confirm" id="confirmBtn">Confirm</button>
                    </div>
                </div>
            `;
            
            document.body.appendChild(dialog);
            
            document.getElementById('confirmBtn').addEventListener('click', function() {
                onConfirm();
                dialog.remove();
            });
            
            // Close on click outside
            dialog.addEventListener('click', function(e) {
                if (e.target === dialog) {
                    dialog.remove();
                }
            });
        }

        // Helper functions
        function escapeJs(str) {
            if (!str) return '';
            return str.replace(/\\/g, '\\\\')
                      .replace(/'/g, "\\'")
                      .replace(/"/g, '\\"')
                      .replace(/\n/g, '\\n')
                      .replace(/\r/g, '\\r');
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeVideo();
                closePDF();
                document.querySelectorAll('.document-modal-local').forEach(modal => modal.remove());
            }
            
            const pdfModal = document.getElementById('pdfModal');
            if (pdfModal.classList.contains('active')) {
                if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    previousPage();
                } else if (e.key === 'ArrowRight') {
                    e.preventDefault();
                    nextPage();
                } else if (e.key === '+' || e.key === '=') {
                    e.preventDefault();
                    zoomIn();
                } else if (e.key === '-' || e.key === '_') {
                    e.preventDefault();
                    zoomOut();
                }
            }
        });

        // Close modals on outside click
        document.getElementById('videoModal').addEventListener('click', function(e) {
            if (e.target === this) closeVideo();
        });
        
        document.getElementById('pdfModal').addEventListener('click', function(e) {
            if (e.target === this) closePDF();
        });

        // Initialize
        document.addEventListener('DOMContentLoaded', function() {
            // Update selection UI if any checkboxes are checked
            document.querySelectorAll('.resource-checkbox-input:checked').forEach(cb => {
                selectedItems.add(cb.value);
            });
            updateSelectionUI();
            
            // Set active filter tab
            const urlParams = new URLSearchParams(window.location.search);
            const filter = urlParams.get('filter') || 'all';
            
            document.querySelectorAll('.filter-tab').forEach(tab => {
                const tabType = tab.getAttribute('onclick')?.match(/'([^']+)'/)?.[1];
                if (tabType === filter) {
                    tab.classList.add('active');
                } else {
                    tab.classList.remove('active');
                }
            });
        });
    </script>

    <style>
        /* Animation for loading spinner */
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* Modal styles */
        .pdf-modal, .video-modal {
            display: none;
        }
        
        .pdf-modal.active, .video-modal.active {
            display: flex;
        }
    </style>
</body>
</html>