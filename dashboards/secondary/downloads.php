<?php
session_start();
require_once __DIR__ . '/../../config/config.php';

// Simple auth check
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// Check if user is student
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header('Location: /index.php');
    exit();
}

// Check education level - MUST be secondary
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

$userId = $_SESSION['user_id'];
$error = '';
$success = '';

try {
    // FIXED: Use getDBConnection() instead of Database class
    $pdo = getDBConnection();
    
    // Get user data
    $stmt = $pdo->prepare("SELECT full_name, email, profile_picture FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $userName = $user['full_name'] ?? 'Student';
    $userEmail = $user['email'] ?? '';
    $profilePicture = $user['profile_picture'] ?? '';
    
    // Get initials for avatar
    $nameParts = explode(' ', $userName);
    $initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
    
    // Function to get profile picture path
    function getProfilePicturePath($profilePicture) {
        if (empty($profilePicture)) {
            return '/assets/images/default-avatar.png';
        }
        // Remove any /School references
        $profilePicture = str_replace('/School/', '/', $profilePicture);
        $profilePicture = str_replace('/School/School/', '/', $profilePicture);
        
        if (strpos($profilePicture, 'uploads/') === 0) {
            return '/' . $profilePicture;
        }
        if (strpos($profilePicture, '/uploads/') === 0) {
            return $profilePicture;
        }
        if (strpos($profilePicture, '/') === false && !empty($profilePicture)) {
            return '/uploads/profiles/' . $profilePicture;
        }
        return '/assets/images/default-avatar.png';
    }
    
    $profilePicturePath = getProfilePicturePath($profilePicture);
    
    // Create or update user_downloads table if needed
    try {
        // Check if table exists
        $tableCheck = $pdo->query("SHOW TABLES LIKE 'user_downloads'");
        if ($tableCheck->rowCount() == 0) {
            // Create user_downloads table
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS user_downloads (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    resource_id INT NOT NULL,
                    resource_type VARCHAR(50),
                    resource_title VARCHAR(255),
                    resource_subject VARCHAR(100),
                    file_path VARCHAR(500),
                    file_size BIGINT DEFAULT 0,
                    downloaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_user (user_id),
                    INDEX idx_user_downloads (user_id, downloaded_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ");
        } else {
            // Check and add missing columns
            $columns = $pdo->query("SHOW COLUMNS FROM user_downloads")->fetchAll(PDO::FETCH_COLUMN);
            
            if (!in_array('file_size', $columns)) {
                $pdo->exec("ALTER TABLE user_downloads ADD COLUMN file_size BIGINT DEFAULT 0 AFTER file_path");
            }
            if (!in_array('resource_subject', $columns)) {
                $pdo->exec("ALTER TABLE user_downloads ADD COLUMN resource_subject VARCHAR(100) AFTER resource_title");
            }
        }
    } catch (Exception $e) {
        error_log("Table creation error: " . $e->getMessage());
    }
    
    // Handle AJAX request for tracking downloads
    if (isset($_POST['track_download']) && isset($_POST['resource_id'])) {
        header('Content-Type: application/json');
        
        try {
            $resourceId = (int)$_POST['resource_id'];
            $resourceType = $_POST['resource_type'] ?? 'document';
            $resourceTitle = $_POST['resource_title'] ?? 'Untitled';
            $resourceSubject = $_POST['resource_subject'] ?? '';
            $filePath = $_POST['file_path'] ?? '';
            $fileSize = (int)($_POST['file_size'] ?? 0);
            
            // Insert into user_downloads
            $stmt = $pdo->prepare("
                INSERT INTO user_downloads 
                (user_id, resource_id, resource_type, resource_title, resource_subject, file_path, file_size) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([$userId, $resourceId, $resourceType, $resourceTitle, $resourceSubject, $filePath, $fileSize]);
            
            // Also increment download count in original resource table if applicable
            if ($resourceType === 'video') {
                $updateStmt = $pdo->prepare("UPDATE videos SET download_count = download_count + 1 WHERE id = ?");
                $updateStmt->execute([$resourceId]);
            } else {
                // Try both tables
                $updateStmt = $pdo->prepare("UPDATE secondary_resources SET download_count = download_count + 1 WHERE id = ?");
                $updateStmt->execute([$resourceId]);
                
                $updateStmt2 = $pdo->prepare("UPDATE resources SET download_count = download_count + 1 WHERE id = ? AND education_level = 'secondary'");
                $updateStmt2->execute([$resourceId]);
            }
            
            echo json_encode(['success' => true, 'message' => 'Download tracked']);
            exit();
            
        } catch (Exception $e) {
            error_log("Track download error: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            exit();
        }
    }
    
    // Handle delete single download
    if (isset($_POST['delete_download']) && isset($_POST['download_id'])) {
        $downloadId = (int)$_POST['download_id'];
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM user_downloads WHERE id = ? AND user_id = ?");
            $deleteStmt->execute([$downloadId, $userId]);
            $success = "Download removed from history!";
        } catch (Exception $e) {
            $error = "Error removing download: " . $e->getMessage();
        }
    }
    
    // Handle clear all downloads
    if (isset($_POST['clear_all']) && $_POST['clear_all'] === 'true') {
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM user_downloads WHERE user_id = ?");
            $deleteStmt->execute([$userId]);
            $success = "All downloads cleared!";
        } catch (Exception $e) {
            $error = "Error clearing downloads: " . $e->getMessage();
        }
    }
    
    // Get user's favorites to show which are favorited
    $favorites = [];
    try {
        // Check if favorites table exists
        $favTableCheck = $pdo->query("SHOW TABLES LIKE 'user_favorites'");
        if ($favTableCheck->rowCount() > 0) {
            $favStmt = $pdo->prepare("SELECT resource_id FROM user_favorites WHERE user_id = ?");
            $favStmt->execute([$userId]);
            $favorites = $favStmt->fetchAll(PDO::FETCH_COLUMN);
        }
    } catch (Exception $e) {
        // Table might not exist
        error_log("Favorites table error: " . $e->getMessage());
    }
    
    // Handle add to favorite
    if (isset($_POST['add_favorite'])) {
        $resourceId = (int)$_POST['resource_id'];
        $resourceType = $_POST['resource_type'] ?? 'document';
        $resourceTitle = $_POST['resource_title'] ?? '';
        $resourceSubject = $_POST['resource_subject'] ?? '';
        $filePath = $_POST['file_path'] ?? '';
        $fileSize = (int)($_POST['file_size'] ?? 0);
        
        try {
            // Check if favorites table exists, if not create it
            $favTableCheck = $pdo->query("SHOW TABLES LIKE 'user_favorites'");
            if ($favTableCheck->rowCount() == 0) {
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
                        favorited_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        INDEX idx_user (user_id),
                        INDEX idx_user_favorites (user_id, resource_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
            }
            
            // Check if already favorited
            $checkStmt = $pdo->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND resource_id = ?");
            $checkStmt->execute([$userId, $resourceId]);
            
            if ($checkStmt->rowCount() == 0) {
                $insertStmt = $pdo->prepare("
                    INSERT INTO user_favorites 
                    (user_id, resource_id, resource_type, resource_title, resource_subject, file_path, file_size) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $insertStmt->execute([$userId, $resourceId, $resourceType, $resourceTitle, $resourceSubject, $filePath, $fileSize]);
                $success = "Added to favorites!";
            } else {
                $success = "Already in favorites!";
            }
        } catch (Exception $e) {
            $error = "Error adding to favorites: " . $e->getMessage();
        }
    }
    
    // Handle remove from favorite
    if (isset($_POST['remove_favorite'])) {
        $resourceId = (int)$_POST['resource_id'];
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM user_favorites WHERE user_id = ? AND resource_id = ?");
            $deleteStmt->execute([$userId, $resourceId]);
            $success = "Removed from favorites!";
        } catch (Exception $e) {
            $error = "Error removing from favorites: " . $e->getMessage();
        }
    }
    
    // Handle search
    $searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
    $searchCondition = "";
    $searchParams = [$userId];
    
    if (!empty($searchTerm)) {
        $searchCondition = " AND (resource_title LIKE ? OR resource_subject LIKE ? OR resource_type LIKE ?)";
        $searchParams[] = "%$searchTerm%";
        $searchParams[] = "%$searchTerm%";
        $searchParams[] = "%$searchTerm%";
    }
    
    // Handle filter by type
    $filterType = isset($_GET['type']) ? trim($_GET['type']) : 'all';
    $filterCondition = "";
    if ($filterType !== 'all') {
        $filterCondition = " AND resource_type = ?";
        $searchParams[] = $filterType;
    }
    
    // Get total download count for pagination
    $countSql = "SELECT COUNT(*) as total FROM user_downloads WHERE user_id = ? $searchCondition $filterCondition";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($searchParams);
    $totalDownloads = $countStmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    
    // Pagination
    $limit = 15;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $offset = ($page - 1) * $limit;
    $totalPages = $totalDownloads > 0 ? ceil($totalDownloads / $limit) : 1;
    
    // Get user's downloads with pagination and search
    $downloads = [];
    if ($totalDownloads > 0) {
        $sql = "
            SELECT * FROM user_downloads 
            WHERE user_id = ? $searchCondition $filterCondition 
            ORDER BY downloaded_at DESC 
            LIMIT ? OFFSET ?
        ";
        
        $allParams = array_merge($searchParams, [$limit, $offset]);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($allParams);
        $downloads = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Get unique resource types for filter
    $resourceTypes = [];
    try {
        $typeStmt = $pdo->prepare("
            SELECT DISTINCT resource_type, COUNT(*) as count 
            FROM user_downloads 
            WHERE user_id = ? AND resource_type IS NOT NULL AND resource_type != ''
            GROUP BY resource_type 
            ORDER BY count DESC
        ");
        $typeStmt->execute([$userId]);
        $resourceTypes = $typeStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Error getting resource types: " . $e->getMessage());
    }
    
    // Calculate storage usage
    $storageStmt = $pdo->prepare("
        SELECT COALESCE(SUM(file_size), 0) as total_used 
        FROM user_downloads 
        WHERE user_id = ? AND file_size > 0
    ");
    $storageStmt->execute([$userId]);
    $storageResult = $storageStmt->fetch(PDO::FETCH_ASSOC);
    $storageUsed = $storageResult['total_used'] ?? 0;
    
    // Get storage limit (1GB for students)
    $storageLimit = 1024 * 1024 * 1024; // 1GB in bytes
    $storagePercentage = $storageLimit > 0 ? min(100, round(($storageUsed / $storageLimit) * 100, 1)) : 0;
    
    // Get statistics
    $stats = [
        'total_downloads' => $totalDownloads,
        'active_days' => 0,
        'resource_types' => count($resourceTypes),
        'total_size' => $storageUsed,
        'favorites_count' => count($favorites),
        'videos_count' => 0,
        'documents_count' => 0,
        'past_papers_count' => 0
    ];
    
    // Get active days
    if ($totalDownloads > 0) {
        try {
            $daysStmt = $pdo->prepare("
                SELECT COUNT(DISTINCT DATE(downloaded_at)) as active_days 
                FROM user_downloads 
                WHERE user_id = ?
            ");
            $daysStmt->execute([$userId]);
            $daysResult = $daysStmt->fetch(PDO::FETCH_ASSOC);
            $stats['active_days'] = $daysResult['active_days'] ?? 0;
        } catch (Exception $e) {
            error_log("Error getting active days: " . $e->getMessage());
        }
    }
    
    // Count by type
    foreach ($downloads as $d) {
        $type = strtolower($d['resource_type'] ?? '');
        if (strpos($type, 'video') !== false) {
            $stats['videos_count']++;
        } elseif (strpos($type, 'past') !== false || strpos($type, 'paper') !== false) {
            $stats['past_papers_count']++;
        } elseif (!empty($type)) {
            $stats['documents_count']++;
        }
    }
    
} catch (Exception $e) {
    error_log("Downloads page error: " . $e->getMessage());
    $error = "Error loading downloads: " . $e->getMessage();
    $stats = ['total_downloads' => 0, 'active_days' => 0, 'resource_types' => 0, 'total_size' => 0, 'favorites_count' => 0, 'videos_count' => 0, 'documents_count' => 0, 'past_papers_count' => 0];
    $downloads = [];
    $totalDownloads = 0;
    $totalPages = 1;
    $favorites = [];
    $resourceTypes = [];
    $storageUsed = 0;
    $storagePercentage = 0;
    $userName = $_SESSION['name'] ?? 'Student';
    $userEmail = $_SESSION['email'] ?? '';
    $initials = 'S';
    $profilePicturePath = '/assets/images/default-avatar.png';
}

/**
 * Helper function to format file size
 */
function formatFileSize($bytes) {
    if ($bytes === null || $bytes === 0 || !is_numeric($bytes) || $bytes <= 0) {
        return '0 B';
    }
    
    $bytes = (float) $bytes;
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = floor(log($bytes) / log($k));
    $i = min($i, count($sizes) - 1);
    $size = $bytes / pow($k, $i);
    return round($size, 2) . ' ' . $sizes[$i];
}

/**
 * Helper function to get icon for resource type
 */
function getResourceIcon($type) {
    $type = strtolower($type ?? '');
    $icons = [
        'past_paper' => 'fa-file-pdf',
        'pastpaper' => 'fa-file-pdf',
        'pdf' => 'fa-file-pdf',
        'video' => 'fa-video',
        'mp4' => 'fa-video',
        'webm' => 'fa-video',
        'ogg' => 'fa-video',
        'note' => 'fa-file-alt',
        'notes' => 'fa-file-alt',
        'handout' => 'fa-file-alt',
        'handouts' => 'fa-file-alt',
        'summary' => 'fa-compress-alt',
        'summaries' => 'fa-compress-alt',
        'document' => 'fa-file',
        'doc' => 'fa-file-word',
        'docx' => 'fa-file-word',
        'excel' => 'fa-file-excel',
        'xls' => 'fa-file-excel',
        'xlsx' => 'fa-file-excel',
        'powerpoint' => 'fa-file-powerpoint',
        'ppt' => 'fa-file-powerpoint',
        'pptx' => 'fa-file-powerpoint',
        'textbook' => 'fa-book',
        'book' => 'fa-book'
    ];
    
    if (isset($icons[$type])) {
        return $icons[$type];
    }
    
    foreach ($icons as $key => $icon) {
        if (strpos($type, $key) !== false) {
            return $icon;
        }
    }
    return 'fa-file';
}

/**
 * Helper function to get color for resource type
 */
function getResourceColor($type) {
    $type = strtolower($type ?? '');
    $colors = [
        'past_paper' => '#DA121A', // ZEST red
        'pastpaper' => '#DA121A',
        'pdf' => '#DA121A',
        'video' => '#078930', // ZEST green
        'mp4' => '#078930',
        'note' => '#0F47AF', // ZEST blue
        'notes' => '#0F47AF',
        'handout' => '#0F47AF',
        'handouts' => '#0F47AF',
        'summary' => '#FCDD09', // ZEST gold
        'summaries' => '#FCDD09',
        'document' => '#607d8b',
        'doc' => '#0F47AF',
        'docx' => '#0F47AF',
        'excel' => '#078930',
        'xls' => '#078930',
        'xlsx' => '#078930',
        'powerpoint' => '#DA121A',
        'ppt' => '#DA121A',
        'pptx' => '#DA121A',
        'textbook' => '#8B4513',
        'book' => '#8B4513'
    ];
    
    if (isset($colors[$type])) {
        return $colors[$type];
    }
    
    foreach ($colors as $key => $color) {
        if (strpos($type, $key) !== false) {
            return $color;
        }
    }
    return '#607d8b';
}

/**
 * Helper function to get direct file URL
 */
function getDirectFileUrl($filePath) {
    if (empty($filePath)) {
        return '#';
    }
    
    // Remove /School references
    $filePath = str_replace('/School/', '/', $filePath);
    $filePath = str_replace('//', '/', $filePath);
    
    // If it's a full URL, return as is
    if (strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) {
        return $filePath;
    }
    
    // If path starts with /uploads or /assets
    if (strpos($filePath, '/uploads/') === 0 || strpos($filePath, '/assets/') === 0) {
        return $filePath;
    }
    
    // If path starts with uploads (no slash)
    if (strpos($filePath, 'uploads/') === 0) {
        return '/' . $filePath;
    }
    
    // Default: add slash
    return '/' . ltrim($filePath, '/');
}

/**
 * Check if file is viewable in browser
 */
function isViewableFile($filePath) {
    if (empty($filePath)) return false;
    
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    $viewableExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'mp4', 'webm', 'ogg', 'txt'];
    
    return in_array($extension, $viewableExtensions);
}

/**
 * Get file extension
 */
function getFileExtension($filePath) {
    return strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
}

/**
 * Get MIME type for file
 */
function getMimeType($extension) {
    $mimeTypes = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        'ogg' => 'video/ogg',
        'txt' => 'text/plain'
    ];
    
    return $mimeTypes[$extension] ?? 'application/octet-stream';
}

$firstName = explode(' ', $userName)[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Downloads · ZEST SSD Secondary</title>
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
            color: #64748b;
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

        /* Page Header */
        .page-header {
            margin: 40px 0 30px;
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
            font-size: 2.2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-title h1 i {
            color: var(--primary);
            background: white;
            padding: 15px;
            border-radius: 50%;
            box-shadow: var(--shadow);
        }

        .download-count {
            background: var(--gradient);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            font-size: 1rem;
            font-weight: 600;
        }

        .search-filter {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
        }

        .search-bar {
            display: flex;
            align-items: center;
            background: white;
            border-radius: 50px;
            padding: 4px 4px 4px 24px;
            border: 2px solid #e2e8f0;
            min-width: 300px;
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
            padding: 12px 0;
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

        .clear-search {
            margin-left: 10px;
            color: #64748b;
            transition: color 0.3s;
        }

        .clear-search:hover {
            color: var(--accent);
        }

        /* Filter Tabs */
        .filter-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin: 24px 0;
        }

        .filter-tab {
            padding: 8px 20px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.2s;
            color: #64748b;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .filter-tab:hover {
            background: var(--light);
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

        /* Storage Card */
        .storage-card {
            background: white;
            border-radius: var(--radius-lg);
            padding: 30px;
            box-shadow: var(--shadow);
            margin: 32px 0;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .storage-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .storage-header h3 {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            font-weight: 600;
        }

        .storage-header h3 i {
            color: var(--primary);
            background: var(--light);
            padding: 10px;
            border-radius: 12px;
        }

        .storage-stats {
            display: flex;
            gap: 25px;
            color: #64748b;
            background: var(--light);
            padding: 10px 20px;
            border-radius: 40px;
            flex-wrap: wrap;
        }

        .storage-stats span {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .storage-bar-container {
            width: 100%;
            height: 14px;
            background: #e2e8f0;
            border-radius: 7px;
            overflow: hidden;
            margin-bottom: 15px;
        }

        .storage-bar {
            height: 100%;
            background: var(--gradient);
            border-radius: 7px;
            transition: width 0.8s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }

        .storage-bar.warning {
            background: linear-gradient(90deg, #f59e0b, #fbbf24);
        }

        .storage-bar.danger {
            background: linear-gradient(90deg, #ef4444, #f87171);
        }

        .storage-info {
            display: flex;
            justify-content: space-between;
            color: #64748b;
            font-size: 0.95rem;
            font-weight: 500;
        }

        .storage-used {
            font-weight: 700;
            color: var(--primary);
            font-size: 1.1rem;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 40px 0;
        }

        .stat-card {
            background: white;
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 16px;
            transition: all 0.3s ease;
            border: 1px solid rgba(0,0,0,0.02);
            position: relative;
            overflow: hidden;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient);
            opacity: 0;
            transition: opacity 0.3s;
        }

        .stat-card:hover::before {
            opacity: 1;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
            border-color: var(--primary);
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
            color: #64748b;
            font-size: 0.9rem;
        }

        /* Downloads Table */
        .downloads-table-container {
            background: white;
            border-radius: var(--radius-lg);
            padding: 30px;
            box-shadow: var(--shadow);
            margin: 40px 0 60px;
            border: 1px solid rgba(0,0,0,0.02);
        }

        .downloads-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 20px;
        }

        .downloads-header h2 {
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 600;
        }

        .downloads-header h2 i {
            color: var(--primary);
            background: var(--light);
            padding: 10px;
            border-radius: 12px;
        }

        .clear-all-btn {
            background: none;
            border: 2px solid var(--accent);
            color: var(--accent);
            padding: 12px 28px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.95rem;
        }

        .clear-all-btn:hover {
            background: var(--accent);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(218,18,26,0.3);
        }

        .downloads-table {
            width: 100%;
            border-collapse: collapse;
        }

        .downloads-table th {
            text-align: left;
            padding: 16px 12px;
            color: #64748b;
            font-weight: 600;
            font-size: 0.85rem;
            border-bottom: 2px solid #eef2f6;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .downloads-table td {
            padding: 20px 12px;
            border-bottom: 1px solid #eef2f6;
        }

        .downloads-table tr:hover td {
            background: #f8fafd;
        }

        .resource-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .resource-icon {
            width: 48px;
            height: 48px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.3rem;
            position: relative;
            transition: all 0.3s;
        }

        .resource-info:hover .resource-icon {
            transform: scale(1.05);
        }

        .favorite-indicator {
            position: absolute;
            top: -5px;
            right: -5px;
            background: var(--gold);
            color: #92400e;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            border: 2px solid white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }

        .resource-details h4 {
            font-size: 1rem;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
        }

        .resource-details p {
            font-size: 0.8rem;
            color: #64748b;
        }

        .resource-type {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #475569;
        }

        .download-date {
            color: #64748b;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-view, .btn-redownload, .btn-delete, .btn-favorite {
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.3s;
        }

        .btn-view {
            background: var(--secondary);
            color: white;
            box-shadow: 0 4px 10px rgba(7,137,48,0.2);
        }

        .btn-view:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(7,137,48,0.3);
        }

        .btn-redownload {
            background: var(--gradient);
            color: white;
            box-shadow: 0 4px 10px rgba(15,71,175,0.2);
        }

        .btn-redownload:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(15,71,175,0.3);
        }

        .btn-favorite {
            background: rgba(251,191,36,0.15);
            color: #b45309;
        }

        .btn-favorite:hover {
            background: var(--gold);
            color: #92400e;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(252,221,9,0.3);
        }

        .btn-favorite.active {
            background: var(--gold);
            color: #92400e;
        }

        .btn-delete {
            background: #fee2e2;
            color: var(--accent);
        }

        .btn-delete:hover {
            background: var(--accent);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(218,18,26,0.3);
        }

        .favorites-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: var(--gold);
            color: #92400e;
            padding: 4px 10px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin: 40px 0 20px;
            flex-wrap: wrap;
        }

        .pagination a, .pagination span {
            padding: 10px 16px;
            border-radius: 30px;
            background: white;
            color: var(--dark);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            border: 1px solid #e2e8f0;
            min-width: 40px;
            text-align: center;
        }

        .pagination a:hover {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(15,71,175,0.2);
        }

        .pagination .active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
            box-shadow: 0 4px 10px rgba(15,71,175,0.2);
        }

        .pagination .disabled {
            opacity: 0.5;
            pointer-events: none;
            background: #f8fafd;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 40px;
        }

        .empty-state i {
            font-size: 5rem;
            color: #64748b;
            opacity: 0.2;
            margin-bottom: 20px;
        }

        .empty-state h3 {
            font-size: 1.6rem;
            margin-bottom: 10px;
            font-weight: 600;
        }

        .empty-state p {
            color: #64748b;
            margin-bottom: 30px;
            font-size: 1rem;
        }

        .empty-state .btn {
            display: inline-block;
            padding: 14px 40px;
            background: var(--gradient);
            color: white;
            text-decoration: none;
            border-radius: 50px;
            font-weight: 600;
            transition: all 0.3s;
            box-shadow: 0 4px 10px rgba(15,71,175,0.2);
        }

        .empty-state .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(15,71,175,0.3);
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
            box-shadow: 0 4px 10px rgba(0,0,0,0.05);
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid #10b981;
        }

        .alert-danger {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid var(--accent);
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

        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255,255,255,0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            display: none;
        }

        .loading-spinner {
            width: 50px;
            height: 50px;
            border: 3px solid #e2e8f0;
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.9);
            z-index: 10000;
            overflow: auto;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            position: relative;
            width: 90%;
            max-width: 1200px;
            margin: 30px auto;
            background: white;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(50px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .modal-header {
            padding: 20px 30px;
            background: var(--gradient);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h2 {
            font-size: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .modal-header h2 i {
            font-size: 1.8rem;
        }

        .modal-close {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 1.2rem;
            transition: all 0.3s;
        }

        .modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px;
            max-height: 70vh;
            overflow: auto;
            background: #f5f5f5;
        }

        /* PDF Viewer */
        .pdf-container {
            width: 100%;
            height: 70vh;
            overflow: auto;
            background: #525659;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 20px 0;
        }

        .pdf-page {
            margin-bottom: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.3);
            background: white;
        }

        .pdf-page canvas {
            display: block;
            width: 100%;
            height: auto;
        }

        .pdf-controls {
            display: flex;
            justify-content: center;
            gap: 10px;
            padding: 15px;
            background: white;
            border-bottom: 1px solid #e2e8f0;
        }

        .pdf-controls button {
            padding: 8px 16px;
            border-radius: 30px;
            border: 1px solid #e2e8f0;
            background: white;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
        }

        .pdf-controls button:hover:not(:disabled) {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .pdf-controls button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .pdf-controls span {
            padding: 8px 16px;
            font-weight: 500;
        }

        /* Video Player */
        .video-player {
            width: 100%;
            max-height: 70vh;
            background: #000;
        }

        .video-player:focus {
            outline: none;
        }

        /* Image Viewer */
        .image-viewer {
            max-width: 100%;
            max-height: 70vh;
            display: block;
            margin: 0 auto;
            object-fit: contain;
        }

        /* Text Viewer */
        .text-viewer {
            width: 100%;
            height: 70vh;
            padding: 30px;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: auto;
            font-family: monospace;
            white-space: pre-wrap;
            line-height: 1.6;
        }

        /* Modal Footer */
        .modal-footer {
            padding: 20px 30px;
            background: #f8fafd;
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            border-top: 1px solid #e2e8f0;
        }

        .modal-footer .btn {
            padding: 12px 30px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            border: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: all 0.3s;
        }

        .modal-footer .btn-primary {
            background: var(--gradient);
            color: white;
        }

        .modal-footer .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(15,71,175,0.3);
        }

        .modal-footer .btn-secondary {
            background: white;
            color: var(--dark);
            border: 1px solid #e2e8f0;
        }

        .modal-footer .btn-secondary:hover {
            background: #f8fafd;
            border-color: var(--primary);
        }

        /* Toast message */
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

        /* Responsive */
        @media (max-width: 1024px) {
            .container {
                padding: 0 24px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 768px) {
            .page-header {
                flex-direction: column;
                align-items: stretch;
            }
            
            .search-bar {
                min-width: 100%;
            }
            
            .downloads-table {
                display: block;
                overflow-x: auto;
            }
            
            .storage-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .storage-stats {
                width: 100%;
                justify-content: center;
            }
            
            .modal-content {
                width: 95%;
                margin: 20px auto;
            }
            
            .modal-header {
                padding: 15px 20px;
            }
            
            .modal-body {
                padding: 20px;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
            }
            
            .btn-view, .btn-redownload, .btn-delete, .btn-favorite {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-spinner"></div>
    </div>

    <!-- Viewer Modal -->
    <div id="viewerModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2 id="modalTitle">
                    <i id="modalIcon" class="fas fa-file"></i>
                    <span id="modalResourceTitle">Viewing Resource</span>
                </h2>
                <button class="modal-close" onclick="closeViewer()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="closeViewer()">
                    <i class="fas fa-times"></i> Close
                </button>
                <a href="#" id="modalDownloadBtn" class="btn btn-primary" target="_blank">
                    <i class="fas fa-download"></i> Download
                </a>
            </div>
        </div>
    </div>

    <header class="dashboard-header">
        <div class="container header-content">
            <a href="../../index.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Secondary</span>
            </a>
            
            <div class="user-menu">
                <a href="dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
                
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
                        <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: #64748b;"></i>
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
                        <a href="downloads.php" class="dropdown-item active"><i class="fas fa-download"></i> Downloads</a>
                        <a href="favorites.php" class="dropdown-item"><i class="fas fa-heart"></i> Favorites</a>
                        <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                        <div style="height: 1px; background: #eef2f6;"></div>
                        <a href="../../logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    </div>
                </div>
            </div>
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

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <h1>
                    <i class="fas fa-download"></i>
                    My Downloads
                </h1>
                <span class="download-count"><?php echo $totalDownloads; ?> items</span>
            </div>
            
            <div class="search-filter">
                <form method="GET" class="search-bar">
                    <input type="text" name="search" placeholder="Search downloads..." 
                           value="<?php echo htmlspecialchars($searchTerm); ?>"
                           aria-label="Search downloads">
                    <?php if ($filterType !== 'all'): ?>
                        <input type="hidden" name="type" value="<?php echo htmlspecialchars($filterType); ?>">
                    <?php endif; ?>
                    <button type="submit"><i class="fas fa-search"></i> Search</button>
                    <?php if (!empty($searchTerm)): ?>
                        <a href="downloads.php<?php echo $filterType !== 'all' ? '?type='.urlencode($filterType) : ''; ?>" class="clear-search" title="Clear search">
                            <i class="fas fa-times-circle"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="downloads.php<?php echo !empty($searchTerm) ? '?search='.urlencode($searchTerm) : ''; ?>" 
               class="filter-tab <?php echo $filterType === 'all' ? 'active' : ''; ?>">
                <i class="fas fa-layer-group"></i> All
                <span class="count"><?php echo $totalDownloads; ?></span>
            </a>
            
            <?php foreach ($resourceTypes as $type): ?>
                <?php if (!empty($type['resource_type'])): ?>
                <a href="downloads.php?type=<?php echo urlencode($type['resource_type']); ?><?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>" 
                   class="filter-tab <?php echo $filterType === $type['resource_type'] ? 'active' : ''; ?>">
                    <i class="fas <?php echo getResourceIcon($type['resource_type']); ?>"></i>
                    <?php echo ucwords(str_replace('_', ' ', $type['resource_type'])); ?>
                    <span class="count"><?php echo $type['count']; ?></span>
                </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>

        <!-- Storage Usage Indicator -->
        <div class="storage-card">
            <div class="storage-header">
                <h3>
                    <i class="fas fa-database"></i>
                    Storage Usage
                </h3>
                <div class="storage-stats">
                    <span><i class="fas fa-star" style="color: var(--gold);"></i> <?php echo $stats['favorites_count']; ?> Favorites</span>
                    <span><i class="fas fa-video" style="color: var(--secondary);"></i> <?php echo $stats['videos_count']; ?> Videos</span>
                    <span><i class="fas fa-file-pdf" style="color: var(--accent);"></i> <?php echo $stats['past_papers_count']; ?> Past Papers</span>
                </div>
            </div>
            
            <?php
            $storageClass = '';
            if ($storagePercentage > 90) {
                $storageClass = 'danger';
            } elseif ($storagePercentage > 75) {
                $storageClass = 'warning';
            }
            ?>
            
            <div class="storage-bar-container">
                <div class="storage-bar <?php echo $storageClass; ?>" style="width: <?php echo $storagePercentage; ?>%;"></div>
            </div>
            
            <div class="storage-info">
                <span class="storage-used">
                    <i class="fas fa-hdd"></i> <?php echo formatFileSize($storageUsed); ?> used
                </span>
                <span>of 1 GB</span>
                <span><?php echo $storagePercentage; ?>%</span>
            </div>
        </div>

        <!-- Stats Cards -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-download"></i>
                </div>
                <div>
                    <div class="stat-number"><?php echo $stats['total_downloads']; ?></div>
                    <div class="stat-label">Total Downloads</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div>
                    <div class="stat-number"><?php echo $stats['active_days']; ?></div>
                    <div class="stat-label">Active Days</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-tag"></i>
                </div>
                <div>
                    <div class="stat-number"><?php echo $stats['resource_types']; ?></div>
                    <div class="stat-label">Resource Types</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon">
                    <i class="fas fa-weight-hanging"></i>
                </div>
                <div>
                    <div class="stat-number"><?php echo formatFileSize($stats['total_size']); ?></div>
                    <div class="stat-label">Total Size</div>
                </div>
            </div>
        </div>

        <!-- Downloads Table -->
        <div class="downloads-table-container">
            <div class="downloads-header">
                <h2>
                    <i class="fas fa-history"></i>
                    Download History
                    <?php if ($totalDownloads > 0): ?>
                    <span style="font-size: 0.9rem; color: #64748b; margin-left: 10px;">
                        (Page <?php echo $page; ?> of <?php echo $totalPages; ?>)
                    </span>
                    <?php endif; ?>
                </h2>
                
                <?php if ($totalDownloads > 0): ?>
                <form method="POST" onsubmit="return confirm('⚠️ Are you sure you want to clear ALL download history? This action cannot be undone.');">
                    <input type="hidden" name="clear_all" value="true">
                    <button type="submit" class="clear-all-btn">
                        <i class="fas fa-trash-alt"></i> Clear All History
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <?php if (empty($downloads)): ?>
                <div class="empty-state">
                    <i class="fas fa-download"></i>
                    <h3>No downloads yet</h3>
                    <p><?php echo !empty($searchTerm) ? 'No downloads match your search "' . htmlspecialchars($searchTerm) . '".' : 'Start downloading resources from your dashboard to see them here.'; ?></p>
                    <a href="dashboard.php" class="btn">
                        <i class="fas fa-compass"></i> Browse Resources
                    </a>
                </div>
            <?php else: ?>
                <table class="downloads-table">
                    <thead>
                        <tr>
                            <th>Resource</th>
                            <th>Type</th>
                            <th>Size</th>
                            <th>Downloaded</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($downloads as $download): 
                            $icon = getResourceIcon($download['resource_type'] ?? '');
                            $color = getResourceColor($download['resource_type'] ?? '');
                            $downloadDate = date('M d, Y g:i A', strtotime($download['downloaded_at']));
                            $isFavorite = in_array($download['resource_id'], $favorites);
                            $fileSize = $download['file_size'] ?? 0;
                            $fileUrl = getDirectFileUrl($download['file_path'] ?? '');
                            $extension = getFileExtension($download['file_path'] ?? '');
                            $isViewable = isViewableFile($download['file_path'] ?? '');
                        ?>
                        <tr data-download-id="<?php echo $download['id']; ?>" data-resource-id="<?php echo $download['resource_id']; ?>">
                            <td>
                                <div class="resource-info">
                                    <div class="resource-icon" style="background: <?php echo $color; ?>;">
                                        <i class="fas <?php echo $icon; ?>"></i>
                                        <?php if ($isFavorite): ?>
                                        <span class="favorite-indicator" title="In Favorites">
                                            <i class="fas fa-star"></i>
                                        </span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="resource-details">
                                        <h4>
                                            <?php echo htmlspecialchars($download['resource_title'] ?? 'Untitled Document'); ?>
                                            <?php if ($isFavorite): ?>
                                            <span class="favorites-badge">
                                                <i class="fas fa-star"></i> Favorite
                                            </span>
                                            <?php endif; ?>
                                        </h4>
                                        <?php if (!empty($download['resource_subject'])): ?>
                                            <p><?php echo htmlspecialchars($download['resource_subject']); ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="resource-type">
                                    <?php echo strtoupper(str_replace('_', ' ', $download['resource_type'] ?? 'DOCUMENT')); ?>
                                </span>
                            </td>
                            <td>
                                <span class="download-date">
                                    <i class="fas fa-weight-hanging"></i>
                                    <?php echo formatFileSize($fileSize); ?>
                                </span>
                            </td>
                            <td>
                                <span class="download-date">
                                    <i class="far fa-clock"></i>
                                    <?php echo $downloadDate; ?>
                                </span>
                            </td>
                            <td>
                                <div class="action-buttons">
                                    <?php if (!empty($fileUrl) && $fileUrl !== '#'): ?>
                                        <?php if ($isViewable): ?>
                                        <button onclick="openViewer('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo htmlspecialchars($download['resource_title'] ?? 'Resource'); ?>', '<?php echo $extension; ?>', '<?php echo htmlspecialchars($fileUrl); ?>', <?php echo $download['resource_id']; ?>, '<?php echo addslashes($download['resource_type']); ?>', '<?php echo addslashes($download['resource_title']); ?>', '<?php echo addslashes($download['resource_subject']); ?>', '<?php echo addslashes($download['file_path']); ?>', <?php echo $fileSize; ?>)" 
                                                class="btn-view" title="View">
                                                <i class="fas fa-eye"></i> View
                                            </button>
                                        <?php endif; ?>
                                        
                                        <a href="<?php echo htmlspecialchars($fileUrl); ?>" 
                                           target="_blank" 
                                           class="btn-redownload"
                                           title="Download again"
                                           onclick="handleRedownload(event, <?php echo $download['resource_id']; ?>, '<?php echo addslashes($download['resource_type']); ?>', '<?php echo addslashes($download['resource_title']); ?>', '<?php echo addslashes($download['resource_subject']); ?>', '<?php echo addslashes($download['file_path']); ?>', <?php echo $fileSize; ?>, '<?php echo htmlspecialchars($fileUrl); ?>')">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($isFavorite): ?>
                                    <form method="POST" style="display: inline;" class="favorite-form">
                                        <input type="hidden" name="remove_favorite" value="true">
                                        <input type="hidden" name="resource_id" value="<?php echo $download['resource_id']; ?>">
                                        <button type="submit" class="btn-favorite active" title="Remove from favorites">
                                            <i class="fas fa-star"></i>
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <form method="POST" style="display: inline;" class="favorite-form">
                                        <input type="hidden" name="add_favorite" value="true">
                                        <input type="hidden" name="resource_id" value="<?php echo $download['resource_id']; ?>">
                                        <input type="hidden" name="resource_type" value="<?php echo htmlspecialchars($download['resource_type'] ?? ''); ?>">
                                        <input type="hidden" name="resource_title" value="<?php echo htmlspecialchars($download['resource_title'] ?? ''); ?>">
                                        <input type="hidden" name="resource_subject" value="<?php echo htmlspecialchars($download['resource_subject'] ?? ''); ?>">
                                        <input type="hidden" name="file_path" value="<?php echo htmlspecialchars($download['file_path'] ?? ''); ?>">
                                        <input type="hidden" name="file_size" value="<?php echo $fileSize; ?>">
                                        <button type="submit" class="btn-favorite" title="Add to favorites">
                                            <i class="far fa-star"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Remove this download from history?');">
                                        <input type="hidden" name="delete_download" value="true">
                                        <input type="hidden" name="download_id" value="<?php echo $download['id']; ?>">
                                        <button type="submit" class="btn-delete" title="Remove from history">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page-1; ?><?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?><?php echo $filterType !== 'all' ? '&type='.urlencode($filterType) : ''; ?>" title="Previous page">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php else: ?>
                        <span class="disabled"><i class="fas fa-chevron-left"></i></span>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    $urlParams = '';
                    if (!empty($searchTerm)) {
                        $urlParams .= '&search=' . urlencode($searchTerm);
                    }
                    if ($filterType !== 'all') {
                        $urlParams .= '&type=' . urlencode($filterType);
                    }
                    
                    if ($startPage > 1) {
                        echo '<a href="?page=1' . $urlParams . '">1</a>';
                        if ($startPage > 2) {
                            echo '<span>...</span>';
                        }
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++) {
                        if ($i == $page) {
                            echo '<span class="active">' . $i . '</span>';
                        } else {
                            echo '<a href="?page=' . $i . $urlParams . '">' . $i . '</a>';
                        }
                    }
                    
                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) {
                            echo '<span>...</span>';
                        }
                        echo '<a href="?page=' . $totalPages . $urlParams . '">' . $totalPages . '</a>';
                    }
                    ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page+1; ?><?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?><?php echo $filterType !== 'all' ? '&type='.urlencode($filterType) : ''; ?>" title="Next page">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php else: ?>
                        <span class="disabled"><i class="fas fa-chevron-right"></i></span>
                    <?php endif; ?>
                </div>
                
                <div style="text-align: center; margin-top: 20px; color: #64748b; font-size: 0.9rem;">
                    Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalDownloads); ?> of <?php echo $totalDownloads; ?> downloads
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Initialize PDF.js worker
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        
        // PDF viewer state
        let pdfDoc = null;
        let pageNum = 1;
        let pageRendering = false;
        let pageNumPending = null;
        let scale = 1.5;
        let currentPdfUrl = null;

        // Track download via current page (self)
        function trackDownload(resourceId, resourceType, title, subject, filePath, fileSize) {
            console.log('Tracking download:', { resourceId, resourceType, title, subject, filePath, fileSize });
            
            fetch('downloads.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    'track_download': 'true',
                    'resource_id': resourceId,
                    'resource_type': resourceType,
                    'resource_title': title,
                    'resource_subject': subject || '',
                    'file_path': filePath || '',
                    'file_size': fileSize || 0
                })
            })
            .then(response => response.json())
            .then(data => {
                console.log('Download tracked:', data);
                if (data.success) {
                    showToast('Download tracked successfully', 'success');
                } else {
                    showToast('Error tracking download', 'error');
                }
            })
            .catch(error => {
                console.error('Error tracking download:', error);
                showToast('Error tracking download', 'error');
            });
        }

        // Handle redownload with tracking
        function handleRedownload(event, resourceId, resourceType, title, subject, filePath, fileSize, fileUrl) {
            event.preventDefault();
            
            // Show loading overlay
            document.getElementById('loadingOverlay').style.display = 'flex';
            
            // First track the download
            trackDownload(resourceId, resourceType, title, subject, filePath, fileSize);
            
            // Then download the file after a short delay
            setTimeout(() => {
                window.open(fileUrl, '_blank');
                document.getElementById('loadingOverlay').style.display = 'none';
            }, 500);
        }

        // Render PDF page
        function renderPage(num) {
            if (!pdfDoc) {
                console.error('PDF document not loaded');
                return;
            }
            
            pageRendering = true;
            
            // Using promise to fetch the page
            pdfDoc.getPage(num).then(function(page) {
                const canvas = document.createElement('canvas');
                canvas.className = 'pdf-page';
                const ctx = canvas.getContext('2d');
                const viewport = page.getViewport({ scale: scale });
                
                canvas.height = viewport.height;
                canvas.width = viewport.width;
                
                // Render PDF page into canvas context
                const renderContext = {
                    canvasContext: ctx,
                    viewport: viewport
                };
                
                const renderTask = page.render(renderContext);
                
                // Wait for rendering to finish
                renderTask.promise.then(function() {
                    document.getElementById('pdfPages').appendChild(canvas);
                    
                    pageRendering = false;
                    if (pageNumPending !== null) {
                        // New page rendering is pending
                        renderPage(pageNumPending);
                        pageNumPending = null;
                    }
                }).catch(function(error) {
                    console.error('Error rendering page:', error);
                    pageRendering = false;
                });
            }).catch(function(error) {
                console.error('Error getting page:', error);
                pageRendering = false;
            });
            
            // Update page counters
            document.getElementById('pageNum').textContent = num;
        }

        // Queue rendering of PDF pages
        function queueRenderPage(num) {
            if (pageRendering) {
                pageNumPending = num;
            } else {
                renderPage(num);
            }
        }

        // Display PDF using PDF.js
        function displayPDF(pdfUrl) {
            console.log('Loading PDF from:', pdfUrl);
            currentPdfUrl = pdfUrl;
            
            // Clear previous PDF container
            const modalBody = document.getElementById('modalBody');
            modalBody.innerHTML = '<div style="text-align: center; padding: 30px;"><i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: var(--primary);"></i><p style="margin-top: 20px;">Loading PDF...</p></div>';
            
            // Load the PDF
            pdfjsLib.getDocument(pdfUrl).promise.then(function(pdfDoc_) {
                console.log('PDF loaded, pages:', pdfDoc_.numPages);
                pdfDoc = pdfDoc_;
                pageNum = 1;
                
                // Create PDF container
                const pdfContainer = document.createElement('div');
                pdfContainer.className = 'pdf-container';
                pdfContainer.id = 'pdfContainer';
                
                // Create controls
                const controls = document.createElement('div');
                controls.className = 'pdf-controls';
                controls.innerHTML = `
                    <button id="prevPage" disabled><i class="fas fa-chevron-left"></i> Previous</button>
                    <span>Page <span id="pageNum">1</span> of <span id="totalPages">${pdfDoc_.numPages}</span></span>
                    <button id="nextPage">Next <i class="fas fa-chevron-right"></i></button>
                    <button id="zoomIn"><i class="fas fa-search-plus"></i> Zoom In</button>
                    <button id="zoomOut"><i class="fas fa-search-minus"></i> Zoom Out</button>
                `;
                
                // Create pages container
                const pagesDiv = document.createElement('div');
                pagesDiv.id = 'pdfPages';
                
                pdfContainer.appendChild(controls);
                pdfContainer.appendChild(pagesDiv);
                
                // Clear and append new container
                modalBody.innerHTML = '';
                modalBody.appendChild(pdfContainer);
                
                // Render first page
                renderPage(1);
                
                // Add event listeners
                document.getElementById('prevPage').addEventListener('click', function() {
                    if (pageNum <= 1) return;
                    pageNum--;
                    document.getElementById('pdfPages').innerHTML = '';
                    document.getElementById('prevPage').disabled = (pageNum <= 1);
                    document.getElementById('nextPage').disabled = (pageNum >= pdfDoc_.numPages);
                    renderPage(pageNum);
                });
                
                document.getElementById('nextPage').addEventListener('click', function() {
                    if (pageNum >= pdfDoc_.numPages) return;
                    pageNum++;
                    document.getElementById('pdfPages').innerHTML = '';
                    document.getElementById('prevPage').disabled = (pageNum <= 1);
                    document.getElementById('nextPage').disabled = (pageNum >= pdfDoc_.numPages);
                    renderPage(pageNum);
                });
                
                document.getElementById('zoomIn').addEventListener('click', function() {
                    scale += 0.25;
                    document.getElementById('pdfPages').innerHTML = '';
                    renderPage(pageNum);
                });
                
                document.getElementById('zoomOut').addEventListener('click', function() {
                    if (scale <= 0.5) return;
                    scale -= 0.25;
                    document.getElementById('pdfPages').innerHTML = '';
                    renderPage(pageNum);
                });
                
                // Update button states
                document.getElementById('prevPage').disabled = (pageNum <= 1);
                document.getElementById('nextPage').disabled = (pageNum >= pdfDoc_.numPages);
                
            }).catch(function(error) {
                console.error('Error loading PDF:', error);
                modalBody.innerHTML = `
                    <div style="text-align: center; padding: 50px;">
                        <i class="fas fa-exclamation-triangle" style="font-size: 5rem; color: var(--accent); margin-bottom: 20px;"></i>
                        <h3>Error Loading PDF</h3>
                        <p style="color: #64748b; margin-top: 10px;">The PDF could not be loaded. Error: ${error.message}</p>
                        <p style="margin-top: 20px;">
                            <a href="${pdfUrl}" target="_blank" class="btn btn-primary" style="display: inline-block; padding: 12px 30px; background: var(--gradient); color: white; text-decoration: none; border-radius: 40px;">
                                <i class="fas fa-download"></i> Download PDF Instead
                            </a>
                        </p>
                    </div>
                `;
            });
        }

        // Open viewer modal
        function openViewer(fileUrl, title, fileType, downloadUrl, resourceId, resourceType, resourceTitle, resourceSubject, filePath, fileSize) {
            console.log('Opening viewer for:', { fileUrl, title, fileType });
            
            // Track view as download
            if (resourceId) {
                trackDownload(resourceId, resourceType, resourceTitle, resourceSubject, filePath, fileSize);
            }
            
            // Set modal title
            document.getElementById('modalResourceTitle').textContent = title;
            document.getElementById('modalDownloadBtn').href = downloadUrl;
            
            // Set icon based on file type
            const modalIcon = document.getElementById('modalIcon');
            if (fileType === 'pdf') {
                modalIcon.className = 'fas fa-file-pdf';
            } else if (['mp4', 'webm', 'ogg'].includes(fileType)) {
                modalIcon.className = 'fas fa-video';
            } else if (['jpg', 'jpeg', 'png', 'gif'].includes(fileType)) {
                modalIcon.className = 'fas fa-image';
            } else if (fileType === 'txt') {
                modalIcon.className = 'fas fa-file-alt';
            } else {
                modalIcon.className = 'fas fa-file';
            }
            
            // Show modal first
            document.getElementById('viewerModal').style.display = 'block';
            document.body.style.overflow = 'hidden';
            
            // Generate viewer content based on file type
            if (fileType === 'pdf') {
                // Use PDF.js for PDF viewing
                displayPDF(fileUrl);
            } else if (['mp4', 'webm', 'ogg'].includes(fileType)) {
                // HTML5 video player
                const viewerContent = `
                    <video class="video-player" controls autoplay>
                        <source src="${fileUrl}" type="video/${fileType}">
                        Your browser does not support the video tag.
                    </video>
                `;
                document.getElementById('modalBody').innerHTML = viewerContent;
            } else if (['jpg', 'jpeg', 'png', 'gif'].includes(fileType)) {
                // Image viewer with error handling
                const viewerContent = `
                    <img class="image-viewer" src="${fileUrl}" alt="${title}" 
                         onerror="this.onerror=null; this.style.display='none'; this.parentElement.innerHTML+='<div style=\'text-align: center; padding: 50px;\'><i class=\'fas fa-exclamation-triangle\' style=\'font-size: 5rem; color: var(--accent); margin-bottom: 20px;\'></i><h3>Failed to load image</h3><p style=\'color: #64748b; margin-top: 10px;\'>The image could not be displayed.</p></div>';">
                `;
                document.getElementById('modalBody').innerHTML = viewerContent;
            } else if (fileType === 'txt') {
                // Text file viewer - fetch and display content
                document.getElementById('modalBody').innerHTML = '<div style="text-align: center; padding: 30px;"><i class="fas fa-spinner fa-spin" style="font-size: 3rem; color: var(--primary);"></i><p style="margin-top: 20px;">Loading text file...</p></div>';
                
                fetch(fileUrl)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Failed to load text file');
                        }
                        return response.text();
                    })
                    .then(text => {
                        document.getElementById('modalBody').innerHTML = `<pre class="text-viewer">${escapeHtml(text)}</pre>`;
                    })
                    .catch(error => {
                        console.error('Error loading text file:', error);
                        document.getElementById('modalBody').innerHTML = `
                            <div style="text-align: center; padding: 50px;">
                                <i class="fas fa-exclamation-triangle" style="font-size: 5rem; color: var(--accent); margin-bottom: 20px;"></i>
                                <h3>Error Loading Text File</h3>
                                <p style="color: #64748b; margin-top: 10px;">The text file could not be loaded. Please try downloading it instead.</p>
                            </div>
                        `;
                    });
            } else {
                // For unsupported files, show download message
                const viewerContent = `
                    <div style="text-align: center; padding: 50px;">
                        <i class="fas fa-file" style="font-size: 5rem; color: #64748b; opacity: 0.3; margin-bottom: 20px;"></i>
                        <h3>This file type cannot be previewed</h3>
                        <p style="color: #64748b; margin-top: 10px;">Please download the file to view it.</p>
                    </div>
                `;
                document.getElementById('modalBody').innerHTML = viewerContent;
            }
        }

        // Helper function to escape HTML
        function escapeHtml(unsafe) {
            return unsafe
                .replace(/&/g, "&amp;")
                .replace(/</g, "&lt;")
                .replace(/>/g, "&gt;")
                .replace(/"/g, "&quot;")
                .replace(/'/g, "&#039;");
        }

        // Close viewer modal
        function closeViewer() {
            document.getElementById('viewerModal').style.display = 'none';
            document.getElementById('modalBody').innerHTML = ''; // Clear content to stop video/audio
            
            // Reset PDF state
            pdfDoc = null;
            pageNum = 1;
            scale = 1.5;
            currentPdfUrl = null;
            pageRendering = false;
            pageNumPending = null;
            
            document.body.style.overflow = 'auto';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('viewerModal');
            if (event.target == modal) {
                closeViewer();
            }
        }

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeViewer();
            }
        });

        // Toast notification function
        function showToast(message, type = 'success') {
            // Remove existing toast
            const existingToast = document.querySelector('.toast-message');
            if (existingToast) {
                existingToast.remove();
            }
            
            // Create new toast
            const toast = document.createElement('div');
            toast.className = 'toast-message';
            
            // Set background color based on type
            if (type === 'error') {
                toast.style.background = '#dc2626';
            } else if (type === 'info') {
                toast.style.background = '#3b82f6';
            } else {
                toast.style.background = 'var(--gradient)';
            }
            
            // Set icon based on type
            let icon = 'fa-check-circle';
            if (type === 'error') {
                icon = 'fa-exclamation-circle';
            } else if (type === 'info') {
                icon = 'fa-info-circle';
            }
            
            toast.innerHTML = `<i class="fas ${icon}"></i> ${message}`;
            
            document.body.appendChild(toast);
            
            // Auto remove after 3 seconds
            setTimeout(() => {
                toast.style.animation = 'slideUp 0.3s reverse';
                setTimeout(() => {
                    if (toast.parentNode) {
                        toast.remove();
                    }
                }, 300);
            }, 3000);
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => {
                    if (alert.parentNode) {
                        alert.remove();
                    }
                }, 500);
            });
        }, 5000);

        // Handle favorite form submissions with AJAX
        document.querySelectorAll('.favorite-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                
                fetch('downloads.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => {
                    if (!response.ok) {
                        throw new Error('Network response was not ok');
                    }
                    return response.text();
                })
                .then(() => {
                    // Reload to show updated favorite status
                    location.reload();
                })
                .catch(error => {
                    console.error('Error:', error);
                    showToast('Error updating favorites', 'error');
                });
            });
        });

        // Highlight rows on hover
        document.querySelectorAll('.downloads-table tbody tr').forEach(row => {
            row.addEventListener('mouseenter', () => {
                row.style.backgroundColor = '#f8fafd';
            });
            row.addEventListener('mouseleave', () => {
                row.style.backgroundColor = '';
            });
        });

        // Animate storage bar on page load
        window.addEventListener('load', function() {
            const storageBar = document.querySelector('.storage-bar');
            if (storageBar) {
                const width = storageBar.style.width;
                storageBar.style.width = '0%';
                setTimeout(() => {
                    storageBar.style.width = width;
                }, 100);
            }
        });
    </script>
</body>
</html>