<?php
// Save as: /dashboards/primary/downloads.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';

// Simple auth check
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// Check if user is student
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: /index.php");
    exit();
}

// Check education level
$educationLevel = $_SESSION['education_level'] ?? '';
if ($educationLevel !== 'primary8' && $educationLevel !== 'primary') {
    if ($educationLevel === 'secondary') {
        header('Location: /dashboards/Secondary/dashboard.php');
    } else {
        header('Location: /login.php?error=invalid_level');
    }
    exit();
}

$userId = $_SESSION['user_id'];
$error = '';
$success = '';

try {
    $pdo = getDBConnection();
    
    // Get user data
    $stmt = $pdo->prepare("SELECT full_name, email, profile_picture, streak FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $userName = $user['full_name'] ?? $_SESSION['name'] ?? 'Student';
    $userEmail = $user['email'] ?? $_SESSION['email'] ?? '';
    $profilePicture = $user['profile_picture'] ?? '';
    $streak = $user['streak'] ?? 0;
    
    // Get initials
    $nameParts = explode(' ', $userName);
    $initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
    
    function getProfilePicturePath($profilePicture) {
        if (empty($profilePicture)) {
            return '/assets/images/default-avatar.png';
        }
        $profilePicture = str_replace('/School/', '/', $profilePicture);
        $profilePicture = str_replace('/School/School/', '/', $profilePicture);
        if (strpos($profilePicture, 'uploads/') === 0) return '/' . $profilePicture;
        if (strpos($profilePicture, '/uploads/') === 0) return $profilePicture;
        if (strpos($profilePicture, '/') === false && !empty($profilePicture)) return '/uploads/profiles/' . $profilePicture;
        return '/assets/images/default-avatar.png';
    }
    
    $profilePicturePath = getProfilePicturePath($profilePicture);
    $firstName = explode(' ', $userName)[0];
    
    // Create tables
    try {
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
                source_table VARCHAR(50) DEFAULT 'primary8_resources',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_favorite (user_id, resource_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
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
                INDEX idx_user (user_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Exception $e) {
        error_log("Table creation error: " . $e->getMessage());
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
            $error = "Error adding to favorites";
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
            $error = "Error removing from favorites";
        }
    }
    
    // Get favorites
    $favStmt = $pdo->prepare("SELECT resource_id FROM user_favorites WHERE user_id = ?");
    $favStmt->execute([$userId]);
    $favorites = $favStmt->fetchAll(PDO::FETCH_COLUMN);
    
    // Handle search and pagination
    $searchTerm = isset($_GET['search']) ? trim($_GET['search']) : '';
    $searchCondition = "";
    $searchParams = [$userId];
    
    if (!empty($searchTerm)) {
        $searchCondition = " AND (resource_title LIKE ? OR resource_subject LIKE ? OR resource_type LIKE ?)";
        $searchParams[] = "%$searchTerm%";
        $searchParams[] = "%$searchTerm%";
        $searchParams[] = "%$searchTerm%";
    }
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM user_downloads WHERE user_id = ? $searchCondition";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($searchParams);
    $totalDownloads = $countStmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    $limit = 10;
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $offset = ($page - 1) * $limit;
    $totalPages = $totalDownloads > 0 ? ceil($totalDownloads / $limit) : 1;
    
    // Get downloads
    $downloads = [];
    if ($totalDownloads > 0) {
        $sql = "
            SELECT * FROM user_downloads 
            WHERE user_id = ? $searchCondition 
            ORDER BY downloaded_at DESC 
            LIMIT ? OFFSET ?
        ";
        $allParams = array_merge($searchParams, [$limit, $offset]);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($allParams);
        $downloads = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    // Calculate storage
    $storageStmt = $pdo->prepare("SELECT COALESCE(SUM(file_size), 0) as total_used FROM user_downloads WHERE user_id = ? AND file_size > 0");
    $storageStmt->execute([$userId]);
    $storageResult = $storageStmt->fetch(PDO::FETCH_ASSOC);
    $storageUsed = $storageResult['total_used'] ?? 0;
    
    $storageLimit = 1024 * 1024 * 1024;
    $totalStorageUsed = $storageUsed;
    $storagePercentage = $storageLimit > 0 ? min(100, round(($totalStorageUsed / $storageLimit) * 100, 1)) : 0;
    
    // Statistics
    $stats = [
        'total_downloads' => $totalDownloads,
        'active_days' => 0,
        'resource_types' => 0,
        'total_size' => $totalStorageUsed,
        'favorites_count' => count($favorites)
    ];
    
    if ($totalDownloads > 0) {
        $daysStmt = $pdo->prepare("SELECT COUNT(DISTINCT DATE(downloaded_at)) as active_days FROM user_downloads WHERE user_id = ?");
        $daysStmt->execute([$userId]);
        $daysResult = $daysStmt->fetch(PDO::FETCH_ASSOC);
        $stats['active_days'] = $daysResult['active_days'] ?? 0;
        
        $typesStmt = $pdo->prepare("SELECT COUNT(DISTINCT resource_type) as resource_types FROM user_downloads WHERE user_id = ? AND resource_type IS NOT NULL");
        $typesStmt->execute([$userId]);
        $typesResult = $typesStmt->fetch(PDO::FETCH_ASSOC);
        $stats['resource_types'] = $typesResult['resource_types'] ?? 0;
    }
    
    // Delete single download
    if (isset($_POST['delete_download']) && isset($_POST['download_id'])) {
        $downloadId = (int)$_POST['download_id'];
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM user_downloads WHERE id = ? AND user_id = ?");
            $deleteStmt->execute([$downloadId, $userId]);
            $success = "Download removed!";
            header("Location: downloads.php" . (!empty($searchTerm) ? "?search=" . urlencode($searchTerm) : ""));
            exit();
        } catch (Exception $e) {
            $error = "Error removing download";
        }
    }
    
    // Clear all downloads
    if (isset($_POST['clear_all']) && $_POST['clear_all'] === 'true') {
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM user_downloads WHERE user_id = ?");
            $deleteStmt->execute([$userId]);
            $success = "All downloads cleared!";
            header("Location: downloads.php");
            exit();
        } catch (Exception $e) {
            $error = "Error clearing downloads";
        }
    }
    
} catch (Exception $e) {
    error_log("Downloads page error: " . $e->getMessage());
    $error = "Error loading downloads";
    $stats = ['total_downloads' => 0, 'active_days' => 0, 'resource_types' => 0, 'total_size' => 0, 'favorites_count' => 0];
    $downloads = [];
    $totalDownloads = 0;
    $totalPages = 1;
    $favorites = [];
}

// Helper functions
function formatFileSize($bytes) {
    if ($bytes === null || $bytes <= 0) return '0 B';
    $bytes = (float) $bytes;
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    $i = min($i, count($sizes) - 1);
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

function getResourceIcon($type) {
    $type = strtolower($type ?? '');
    if ($type == 'past_paper' || $type == 'pdf') return 'fa-file-pdf';
    if ($type == 'video') return 'fa-video';
    if ($type == 'note' || $type == 'notes') return 'fa-file-alt';
    if ($type == 'handout') return 'fa-file-alt';
    if ($type == 'summary') return 'fa-compress-alt';
    if ($type == 'textbook') return 'fa-book';
    return 'fa-file';
}

function getResourceColor($type) {
    $type = strtolower($type ?? '');
    if ($type == 'past_paper' || $type == 'pdf') return '#DA121A';
    if ($type == 'video') return '#078930';
    if ($type == 'note' || $type == 'notes') return '#0F47AF';
    if ($type == 'handout') return '#8a6e9c';
    if ($type == 'summary') return '#3a7eb0';
    if ($type == 'textbook') return '#8B4513';
    return '#607d8b';
}

$motivationalQuotes = [
    "Every download is a step toward knowledge! 📚",
    "Your download history shows your dedication to learning! 💪",
    "Keep downloading, keep growing! 🌱",
    "Knowledge is power - and you're collecting it! ⚡",
    "Each file is a new opportunity to learn something amazing! ✨"
];
$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <title>My Downloads · ZEST SSD Primary</title>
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
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --danger: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
            --favorite: #fbbf24;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: var(--bg-light);
            color: var(--dark);
        }

        .app-container {
            min-height: 100vh;
            background: var(--bg-light);
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 16px;
        }
        
        @media (min-width: 768px) {
            .container { padding: 0 24px; }
        }
        @media (min-width: 1024px) {
            .container { padding: 0 32px; }
        }

        /* Header */
        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            padding: 12px 0;
            border-bottom: 1px solid rgba(226, 232, 240, 0.6);
        }

        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        @media (max-width: 768px) {
            .header-content {
                flex-direction: row;
                flex-wrap: wrap;
            }
            .logo { order: 1; }
            .user-menu { order: 2; }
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
        
        @media (max-width: 640px) {
            .logo-text { font-size: 1.1rem; }
            .logo-icon { width: 34px; height: 34px; font-size: 1rem; }
        }

        .form-badge {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 8px;
        }

        /* Back Button - Same as Profile */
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

        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        /* Welcome Banner */
        .welcome-banner {
            background: var(--gradient);
            color: white;
            border-radius: 20px;
            padding: 24px;
            margin: 24px 0;
            position: relative;
            overflow: hidden;
        }
        
        .welcome-banner::before {
            content: "📥";
            position: absolute;
            right: 20px;
            bottom: 10px;
            font-size: 5rem;
            opacity: 0.1;
        }

        .welcome-content {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        @media (max-width: 640px) {
            .welcome-content { flex-direction: column; text-align: center; }
        }

        .welcome-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            border: 3px solid white;
            background: rgba(255,255,255,0.2);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: white;
        }

        .welcome-text h1 {
            font-size: 1.3rem;
            margin-bottom: 5px;
        }
        
        @media (min-width: 768px) {
            .welcome-text h1 { font-size: 1.8rem; }
        }

        .streak-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.15);
            padding: 6px 16px;
            border-radius: 40px;
            margin-top: 12px;
            font-size: 0.85rem;
        }

        /* Page Header */
        .page-header {
            margin: 24px 0 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 16px;
        }

        .page-title {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .page-title h1 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        @media (max-width: 640px) {
            .page-title h1 { font-size: 1.3rem; }
            .page-header { flex-direction: column; align-items: stretch; }
        }

        .download-count {
            background: var(--gradient);
            color: white;
            padding: 4px 12px;
            border-radius: 30px;
            font-size: 0.85rem;
            font-weight: 600;
        }

        /* Search Bar */
        .search-bar {
            display: flex;
            align-items: center;
            background: white;
            border-radius: 50px;
            padding: 4px 4px 4px 18px;
            border: 2px solid #e2e8f0;
            box-shadow: var(--shadow);
            flex: 1;
            max-width: 380px;
        }

        .search-bar:focus-within {
            border-color: var(--primary);
        }

        .search-bar input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 10px 0;
            font-size: 0.9rem;
            outline: none;
        }

        .search-bar button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 8px 20px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            font-size: 0.85rem;
            transition: opacity 0.3s;
        }

        @media (max-width: 640px) {
            .search-bar {
                max-width: 100%;
                width: 100%;
            }
        }

        .search-results-info {
            background: white;
            padding: 12px 20px;
            border-radius: 50px;
            margin: 16px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.85rem;
        }

        /* Storage Card */
        .storage-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            margin: 24px 0;
        }

        .storage-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .storage-header h3 {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .storage-stats {
            display: flex;
            gap: 16px;
            color: var(--text-soft);
            background: var(--bg-light);
            padding: 6px 16px;
            border-radius: 40px;
            font-size: 0.75rem;
        }

        .storage-bar-container {
            width: 100%;
            height: 10px;
            background: #e2e8f0;
            border-radius: 5px;
            overflow: hidden;
            margin-bottom: 12px;
        }

        .storage-bar {
            height: 100%;
            background: var(--gradient);
            border-radius: 5px;
            transition: width 0.8s ease;
        }

        .storage-bar.warning {
            background: linear-gradient(90deg, var(--warning), #fbbf24);
        }

        .storage-bar.danger {
            background: linear-gradient(90deg, var(--danger), #f87171);
        }

        .storage-info {
            display: flex;
            justify-content: space-between;
            color: var(--text-soft);
            font-size: 0.75rem;
            flex-wrap: wrap;
            gap: 8px;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin: 24px 0;
        }
        
        @media (min-width: 640px) {
            .stats-grid { grid-template-columns: repeat(4, 1fr); }
        }

        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 45px;
            height: 45px;
            border-radius: 14px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.3rem;
        }

        .stat-number {
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.7rem;
        }

        @media (min-width: 768px) {
            .stat-card { padding: 20px; gap: 16px; }
            .stat-icon { width: 55px; height: 55px; font-size: 1.6rem; }
            .stat-number { font-size: 2rem; }
            .stat-label { font-size: 0.85rem; }
        }

        /* Downloads Card */
        .downloads-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            margin: 24px 0 40px;
        }

        .downloads-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid #eef2f6;
        }

        .downloads-header h2 {
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
        }

        .clear-all-btn {
            background: none;
            border: 2px solid var(--danger);
            color: var(--danger);
            padding: 8px 16px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 0.75rem;
        }

        .clear-all-btn:hover {
            background: var(--danger);
            color: white;
        }

        /* Download Items */
        .download-item {
            background: var(--bg-light);
            border-radius: 16px;
            padding: 16px;
            margin-bottom: 12px;
            transition: all 0.3s;
            border: 1px solid #eef2f6;
        }

        .download-item:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
            border-color: var(--primary);
        }

        .download-item-header {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 12px;
        }

        .download-icon {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
            flex-shrink: 0;
        }

        .download-info {
            flex: 1;
        }

        .download-title {
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .download-subject {
            font-size: 0.75rem;
            color: var(--primary);
            margin-bottom: 6px;
        }

        .download-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.7rem;
            color: var(--text-soft);
        }

        .download-type {
            background: #e2e8f0;
            padding: 2px 10px;
            border-radius: 20px;
            font-weight: 600;
        }

        .favorite-badge {
            background: var(--favorite);
            color: #92400e;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.65rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .download-actions {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #e2e8f0;
        }

        .download-actions button,
        .download-actions a {
            flex: 1;
            padding: 8px;
            border-radius: 40px;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            border: none;
            text-align: center;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-download {
            background: rgba(15,71,175,0.1);
            color: var(--primary);
        }

        .btn-download:hover {
            background: var(--primary);
            color: white;
        }

        .btn-favorite {
            background: rgba(251,191,36,0.15);
            color: #b45309;
        }

        .btn-favorite:hover,
        .btn-favorite.active {
            background: var(--favorite);
            color: #92400e;
        }

        .btn-delete {
            background: rgba(239,68,68,0.1);
            color: var(--danger);
        }

        .btn-delete:hover {
            background: var(--danger);
            color: white;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
        }

        .empty-state i {
            font-size: 4rem;
            color: var(--text-soft);
            opacity: 0.3;
            margin-bottom: 16px;
        }

        .empty-state h3 {
            font-size: 1.2rem;
            margin-bottom: 8px;
        }

        .empty-state p {
            color: var(--text-soft);
            font-size: 0.85rem;
            margin-bottom: 20px;
        }

        .btn-primary {
            display: inline-block;
            padding: 10px 24px;
            background: var(--gradient);
            color: white;
            text-decoration: none;
            border-radius: 40px;
            font-weight: 600;
            font-size: 0.85rem;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 24px;
            flex-wrap: wrap;
        }

        .pagination a,
        .pagination span {
            padding: 6px 12px;
            border-radius: 30px;
            background: white;
            color: var(--dark);
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            border: 1px solid #e2e8f0;
            font-size: 0.75rem;
        }

        .pagination a:hover {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .pagination .active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .pagination-info {
            text-align: center;
            margin-top: 16px;
            color: var(--text-soft);
            font-size: 0.75rem;
        }

        /* Alerts */
        .alert {
            padding: 12px 16px;
            border-radius: 16px;
            margin: 16px 0;
            display: flex;
            align-items: center;
            gap: 10px;
            animation: slideDown 0.3s ease;
            font-weight: 500;
            font-size: 0.85rem;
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
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
<div class="app-container">
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-download"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Downloads</span>
            </a>
            
            <a href="dashboard.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>
    </header>

    <div class="container">
        <!-- Welcome Banner -->
        <div class="welcome-banner">
            <div class="welcome-content">
                <div class="welcome-avatar">
                    <?php if (!empty($profilePicturePath) && $profilePicturePath != '/assets/images/default-avatar.png'): ?>
                        <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" 
                             alt="Profile"
                             onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                    <?php else: ?>
                        <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                <div class="welcome-text">
                    <h1>Your Download Library, <?php echo htmlspecialchars($firstName); ?>! 📥</h1>
                    <p><?php echo $randomQuote; ?></p>
                </div>
            </div>
            <div class="streak-badge">
                <i class="fas fa-fire"></i> <?php echo $streak; ?> day study streak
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

        <div class="page-header">
            <div class="page-title">
                <h1>
                    <i class="fas fa-download"></i>
                    My Downloads
                    <span class="download-count"><?php echo $totalDownloads; ?> items</span>
                </h1>
            </div>
            
            <form method="GET" class="search-bar">
                <input type="text" name="search" placeholder="Search downloads..." 
                       value="<?php echo htmlspecialchars($searchTerm); ?>">
                <button type="submit"><i class="fas fa-search"></i> Search</button>
                <?php if (!empty($searchTerm)): ?>
                    <a href="downloads.php" style="margin-left: 8px; color: var(--text-soft);"><i class="fas fa-times-circle"></i></a>
                <?php endif; ?>
            </form>
        </div>

        <?php if (!empty($searchTerm)): ?>
        <div class="search-results-info">
            <span><i class="fas fa-search"></i> Search results for: <strong>"<?php echo htmlspecialchars($searchTerm); ?>"</strong></span>
            <span>Found <?php echo $totalDownloads; ?> items</span>
            <a href="downloads.php" style="color: var(--primary); text-decoration: none;">Clear Search</a>
        </div>
        <?php endif; ?>

        <!-- Storage Card -->
        <div class="storage-card">
            <div class="storage-header">
                <h3>
                    <i class="fas fa-database"></i>
                    Storage Usage
                </h3>
                <div class="storage-stats">
                    <span><i class="fas fa-star"></i> <?php echo $stats['favorites_count']; ?> Favorites</span>
                    <span><i class="fas fa-file"></i> <?php echo $stats['total_downloads']; ?> Files</span>
                </div>
            </div>
            
            <?php
            $storageClass = '';
            if ($storagePercentage > 90) $storageClass = 'danger';
            elseif ($storagePercentage > 75) $storageClass = 'warning';
            ?>
            
            <div class="storage-bar-container">
                <div class="storage-bar <?php echo $storageClass; ?>" style="width: <?php echo $storagePercentage; ?>%;"></div>
            </div>
            
            <div class="storage-info">
                <span><i class="fas fa-hdd"></i> <?php echo formatFileSize($totalStorageUsed); ?> used</span>
                <span>of 1 GB</span>
                <span><?php echo $storagePercentage; ?>%</span>
            </div>
        </div>

        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-download"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['total_downloads']; ?></div>
                    <div class="stat-label">Total Downloads</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['active_days']; ?></div>
                    <div class="stat-label">Active Days</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-tag"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['resource_types']; ?></div>
                    <div class="stat-label">Resource Types</div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-weight-hanging"></i></div>
                <div>
                    <div class="stat-number"><?php echo formatFileSize($stats['total_size']); ?></div>
                    <div class="stat-label">Total Size</div>
                </div>
            </div>
        </div>

        <!-- Downloads Card -->
        <div class="downloads-card">
            <div class="downloads-header">
                <h2>
                    <i class="fas fa-history"></i>
                    Download History
                </h2>
                
                <?php if ($totalDownloads > 0): ?>
                <form method="POST" onsubmit="return confirm('⚠️ Are you sure you want to clear ALL download history? This action cannot be undone.');">
                    <input type="hidden" name="clear_all" value="true">
                    <button type="submit" class="clear-all-btn">
                        <i class="fas fa-trash-alt"></i> Clear All
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <?php if (empty($downloads)): ?>
                <div class="empty-state">
                    <i class="fas fa-download"></i>
                    <h3>No downloads yet</h3>
                    <p>You haven't downloaded any resources yet. Start exploring resources in your dashboard!</p>
                    <a href="dashboard.php" class="btn-primary">
                        <i class="fas fa-arrow-left"></i> Browse Resources
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($downloads as $download): 
                    $icon = getResourceIcon($download['resource_type'] ?? '');
                    $color = getResourceColor($download['resource_type'] ?? '');
                    $downloadDate = date('M d, Y g:i A', strtotime($download['downloaded_at']));
                    $isFavorite = in_array($download['resource_id'], $favorites);
                    $fileSize = $download['file_size'] ?? 0;
                ?>
                <div class="download-item">
                    <div class="download-item-header">
                        <div class="download-icon" style="background: <?php echo $color; ?>;">
                            <i class="fas <?php echo $icon; ?>"></i>
                        </div>
                        <div class="download-info">
                            <div class="download-title">
                                <?php echo htmlspecialchars($download['resource_title'] ?? 'Untitled Document'); ?>
                                <?php if ($isFavorite): ?>
                                <span class="favorite-badge">
                                    <i class="fas fa-star"></i> Favorite
                                </span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($download['resource_subject'])): ?>
                            <div class="download-subject">
                                <i class="fas fa-book"></i> <?php echo htmlspecialchars($download['resource_subject']); ?>
                            </div>
                            <?php endif; ?>
                            <div class="download-meta">
                                <span class="download-type">
                                    <?php echo strtoupper(str_replace('_', ' ', $download['resource_type'] ?? 'DOCUMENT')); ?>
                                </span>
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($fileSize); ?></span>
                                <span><i class="far fa-clock"></i> <?php echo $downloadDate; ?></span>
                            </div>
                        </div>
                    </div>
                    <div class="download-actions">
                        <?php if (!empty($download['file_path'])): ?>
                        <a href="<?php echo htmlspecialchars($download['file_path']); ?>" 
                           target="_blank" class="btn-download">
                            <i class="fas fa-download"></i> Download
                        </a>
                        <?php endif; ?>
                        
                        <?php if ($isFavorite): ?>
                        <form method="POST" style="display: inline; flex: 1;">
                            <input type="hidden" name="remove_favorite" value="true">
                            <input type="hidden" name="resource_id" value="<?php echo $download['resource_id']; ?>">
                            <button type="submit" class="btn-favorite active">
                                <i class="fas fa-star"></i> Favorite
                            </button>
                        </form>
                        <?php else: ?>
                        <form method="POST" style="display: inline; flex: 1;">
                            <input type="hidden" name="add_favorite" value="true">
                            <input type="hidden" name="resource_id" value="<?php echo $download['resource_id']; ?>">
                            <input type="hidden" name="resource_type" value="<?php echo htmlspecialchars($download['resource_type'] ?? ''); ?>">
                            <input type="hidden" name="resource_title" value="<?php echo htmlspecialchars($download['resource_title'] ?? ''); ?>">
                            <input type="hidden" name="resource_subject" value="<?php echo htmlspecialchars($download['resource_subject'] ?? ''); ?>">
                            <input type="hidden" name="file_path" value="<?php echo htmlspecialchars($download['file_path'] ?? ''); ?>">
                            <input type="hidden" name="file_size" value="<?php echo $fileSize; ?>">
                            <button type="submit" class="btn-favorite">
                                <i class="far fa-star"></i> Favorite
                            </button>
                        </form>
                        <?php endif; ?>
                        
                        <form method="POST" style="display: inline; flex: 1;" onsubmit="return confirm('Remove this download from history?');">
                            <input type="hidden" name="delete_download" value="true">
                            <input type="hidden" name="download_id" value="<?php echo $download['id']; ?>">
                            <button type="submit" class="btn-delete">
                                <i class="fas fa-trash"></i> Remove
                            </button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>

                <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?php echo $page-1; ?><?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>">
                            <i class="fas fa-chevron-left"></i> Prev
                        </a>
                    <?php else: ?>
                        <span class="disabled"><i class="fas fa-chevron-left"></i> Prev</span>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    
                    if ($startPage > 1) {
                        echo '<a href="?page=1' . (!empty($searchTerm) ? '&search='.urlencode($searchTerm) : '') . '">1</a>';
                        if ($startPage > 2) echo '<span>...</span>';
                    }
                    
                    for ($i = $startPage; $i <= $endPage; $i++) {
                        if ($i == $page) {
                            echo '<span class="active">' . $i . '</span>';
                        } else {
                            echo '<a href="?page=' . $i . (!empty($searchTerm) ? '&search='.urlencode($searchTerm) : '') . '">' . $i . '</a>';
                        }
                    }
                    
                    if ($endPage < $totalPages) {
                        if ($endPage < $totalPages - 1) echo '<span>...</span>';
                        echo '<a href="?page=' . $totalPages . (!empty($searchTerm) ? '&search='.urlencode($searchTerm) : '') . '">' . $totalPages . '</a>';
                    }
                    ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?php echo $page+1; ?><?php echo !empty($searchTerm) ? '&search='.urlencode($searchTerm) : ''; ?>">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php else: ?>
                        <span class="disabled">Next <i class="fas fa-chevron-right"></i></span>
                    <?php endif; ?>
                </div>
                
                <div class="pagination-info">
                    Showing <?php echo $offset + 1; ?> - <?php echo min($offset + $limit, $totalDownloads); ?> of <?php echo $totalDownloads; ?> downloads
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Auto-hide alerts after 5 seconds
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