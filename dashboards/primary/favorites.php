<?php
// Primary Dashboard - Favorites Page
// Updated with simple back button style matching secondary profile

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

// Check education level - must be primary8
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
$userName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? 'student@zestssd.com';
$profilePicture = '';
$streak = 0;

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    try {
        $pdo = getDBConnection();
        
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
                source_table VARCHAR(50) DEFAULT 'primary8_resources',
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
            $sourceTable = $_POST['source_table'] ?? 'primary8_resources';
            
            // Check if already favorited
            $checkStmt = $pdo->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND resource_id = ?");
            $checkStmt->execute([$userId, $resourceId]);
            
            if ($checkStmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Already in favorites']);
                exit();
            }
            
            // Insert into favorites
            $stmt = $pdo->prepare("
                INSERT INTO user_favorites (user_id, resource_id, resource_type, resource_title, resource_subject, file_path, file_size, source_table)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([$userId, $resourceId, $resourceType, $resourceTitle, $resourceSubject, $filePath, $fileSize, $sourceTable]);
            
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

try {
    $pdo = getDBConnection();
    
    // Get user's profile picture and details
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
        $sourceTable = $favorite['source_table'] ?? 'primary8_resources';
        if ($sourceTable === 'primary8_resources') {
            $resourceStmt = $pdo->prepare("SELECT view_count, download_count FROM primary8_resources WHERE id = ?");
        } else {
            $resourceStmt = $pdo->prepare("SELECT view_count, download_count FROM {$sourceTable} WHERE id = ?");
        }
        $resourceStmt->execute([$favorite['resource_id']]);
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
function getProfilePictureUrl($path) {
    if (empty($path)) {
        return '/assets/images/default-avatar.png';
    }
    
    $path = str_replace('/School/', '/', $path);
    $path = str_replace('/School/School/', '/', $path);
    
    if (strpos($path, 'uploads/') === 0) {
        return '/' . $path;
    }
    
    if (strpos($path, '/uploads/') === 0) {
        return $path;
    }
    
    if (strpos($path, '/') === false && !empty($path)) {
        return '/uploads/profiles/' . $path;
    }
    
    return '/assets/images/default-avatar.png';
}

// Function to get direct file URL
function getDirectFileUrl($filePath) {
    if (empty($filePath)) {
        return '#';
    }
    
    $filePath = str_replace('/School/', '/', $filePath);
    $filePath = str_replace('//', '/', $filePath);
    
    if (strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) {
        return $filePath;
    }
    
    if (strpos($filePath, '/uploads/') === 0 || strpos($filePath, '/assets/') === 0) {
        return $filePath;
    }
    
    if (strpos($filePath, 'uploads/') === 0) {
        return '/' . $filePath;
    }
    
    return '/' . ltrim($filePath, '/');
}

// Function to get document icon
function getDocumentIcon($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi'])) {
        return 'fa-video';
    } elseif ($type === 'past_paper' || $fileExt === 'pdf') {
        return 'fa-file-pdf';
    } elseif (in_array($fileExt, ['doc', 'docx'])) {
        return 'fa-file-word';
    } elseif (in_array($fileExt, ['xls', 'xlsx'])) {
        return 'fa-file-excel';
    } elseif (in_array($fileExt, ['ppt', 'pptx'])) {
        return 'fa-file-powerpoint';
    } elseif ($type === 'link') {
        return 'fa-link';
    } elseif ($type === 'textbook') {
        return 'fa-book';
    }
    return 'fa-file-alt';
}

// Function to get document color
function getDocumentColor($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg'])) {
        return '#078930';
    } elseif ($type === 'past_paper' || $fileExt === 'pdf') {
        return '#DA121A';
    } elseif (in_array($fileExt, ['doc', 'docx'])) {
        return '#0F47AF';
    } elseif (in_array($fileExt, ['xls', 'xlsx'])) {
        return '#1e7145';
    } elseif (in_array($fileExt, ['ppt', 'pptx'])) {
        return '#d24726';
    } elseif ($type === 'link') {
        return '#FCDD09';
    } elseif ($type === 'textbook') {
        return '#8B4513';
    }
    return '#607d8b';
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
$profilePicturePath = getProfilePictureUrl($profilePicture);
$firstName = explode(' ', $userName)[0];

// Format education level for display
$educationDisplay = 'Primary 8';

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
    } elseif ($type === 'past_paper' || strpos($type, 'past') !== false) {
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
            return $type === 'past_paper' || strpos($type, 'past') !== false;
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

$motivationalQuotes = [
    "Your favorites are your learning treasures! ⭐",
    "Save what matters, revisit what inspires! 📚",
    "Building your personal library, one favorite at a time! 💝",
    "These resources are your academic allies! 🎓",
    "Keep your favorites close for quick access! 🚀"
];
$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <title>My Favorites · ZEST SSD Primary</title>
    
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
            --danger: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
            --favorite: #fbbf24;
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

        @media (max-width: 640px) {
            .welcome-banner {
                padding: 24px;
            }
            .welcome-banner::before {
                font-size: 4rem;
                right: 15px;
            }
        }

        .welcome-content {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 15px;
            flex-wrap: wrap;
        }

        @media (max-width: 640px) {
            .welcome-content {
                flex-direction: column;
                text-align: center;
            }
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

        @media (max-width: 640px) {
            .welcome-text h1 {
                font-size: 1.3rem;
            }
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

        @media (max-width: 640px) {
            .page-title h1 {
                font-size: 1.5rem;
            }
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
            flex-wrap: wrap;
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

        @media (max-width: 640px) {
            .btn {
                padding: 8px 16px;
                font-size: 0.8rem;
            }
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 32px 0;
        }

        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
                gap: 16px;
            }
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

        @media (max-width: 640px) {
            .stat-icon {
                width: 45px;
                height: 45px;
                font-size: 1.4rem;
            }
            .stat-number {
                font-size: 1.5rem;
            }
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
            background: rgba(0,0,0,0.1);
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.75rem;
        }

        .filter-tab.active .count {
            background: rgba(255,255,255,0.3);
        }

        @media (max-width: 640px) {
            .filter-tab {
                padding: 6px 16px;
                font-size: 0.8rem;
            }
        }

        .search-bar {
            margin: 20px 0;
            display: flex;
            align-items: center;
            background: white;
            border-radius: 50px;
            padding: 6px 6px 6px 20px;
            border: 2px solid #e2e8f0;
            box-shadow: var(--shadow);
        }

        .search-bar input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 12px 0;
            font-size: 1rem;
            outline: none;
        }

        .search-bar button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 10px 28px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .search-bar button:hover {
            transform: scale(1.02);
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
            flex-wrap: wrap;
            gap: 12px;
        }

        .selection-info {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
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

        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
            margin: 24px 0 40px;
        }

        @media (max-width: 768px) {
            .resource-grid {
                grid-template-columns: 1fr;
                gap: 20px;
            }
        }

        .resource-card {
            background: var(--surface);
            border-radius: 24px;
            padding: 20px;
            box-shadow: var(--shadow);
            border-left: 6px solid;
            display: flex;
            flex-direction: column;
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

        .button-group button {
            flex: 1;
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

        .btn-view, .btn-watch {
            background: rgba(15,71,175,0.1);
            color: var(--primary);
        }

        .btn-view:hover, .btn-watch:hover {
            background: var(--primary);
            color: white;
        }

        .btn-download {
            background: rgba(218,18,26,0.1);
            color: var(--accent);
        }

        .btn-download:hover {
            background: var(--accent);
            color: white;
        }

        .btn-remove {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
        }

        .btn-remove:hover {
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
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-heart" style="color: #fbbf24;"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Favorites</span>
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
                    <h1>Your Favorite Resources, <?php echo htmlspecialchars($firstName); ?>! ⭐</h1>
                    <p><?php echo $randomQuote; ?></p>
                </div>
            </div>
            <div class="streak-badge">
                <i class="fas fa-fire"></i> <?php echo $streak; ?> day study streak
            </div>
        </div>

        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <h1><i class="fas fa-heart" style="color: #fbbf24;"></i> My Favorites</h1>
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

        <!-- Search Bar -->
        <div class="search-bar">
            <input type="text" id="searchInput" placeholder="Search in favorites..." value="<?php echo htmlspecialchars($searchQuery); ?>">
            <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
        </div>

        <?php if (!empty($searchQuery)): ?>
        <div class="search-results-info">
            <span><i class="fas fa-search"></i> Search results for: <strong>"<?php echo htmlspecialchars($searchQuery); ?>"</strong></span>
            <span>Found <?php echo count($filteredFavorites); ?> items</span>
            <a href="favorites.php?filter=<?php echo $filter; ?>" style="color: var(--primary); text-decoration: none;"><i class="fas fa-times"></i> Clear</a>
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
                    <a href="dashboard.php" class="btn btn-primary" style="text-decoration: none; display: inline-block; margin-top: 10px;">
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
                    
                    $icon = getDocumentIcon($fav['resource_type'] ?? '', $fileExt);
                    $color = getDocumentColor($fav['resource_type'] ?? '', $fileExt);
                    
                    $isVideo = in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi']) || $fav['resource_type'] == 'video';
                    $isPDF = $fileExt === 'pdf';
                    $isTextbook = $fav['resource_type'] == 'textbook' || ($fileExt === 'pdf' && $fileSize > 10 * 1024 * 1024);
                    
                    $typeLabel = 'Document';
                    if ($isVideo) $typeLabel = 'Video';
                    elseif ($fav['resource_type'] == 'past_paper') $typeLabel = 'Past Paper';
                    elseif ($isTextbook) $typeLabel = 'Textbook';
                    elseif ($isPDF) $typeLabel = 'PDF';
                ?>
                <div class="resource-card" data-id="<?php echo $fav['id']; ?>" data-resource-id="<?php echo $fav['resource_id']; ?>" style="border-left-color: <?php echo $color; ?>;">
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
                        <button class="btn-watch" onclick="window.open('<?php echo htmlspecialchars($fileUrl); ?>', '_blank')">
                            <i class="fas fa-play"></i> Watch
                        </button>
                        <?php elseif ($isPDF || $isTextbook): ?>
                        <button class="btn-view" onclick="window.open('<?php echo htmlspecialchars($fileUrl); ?>', '_blank')">
                            <i class="fas fa-book-open"></i> Read
                        </button>
                        <?php else: ?>
                        <button class="btn-view" onclick="window.open('<?php echo htmlspecialchars($fileUrl); ?>', '_blank')">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <?php endif; ?>
                        
                        <button class="btn-download" onclick="downloadResource(<?php echo $fav['resource_id']; ?>, '<?php echo $fav['resource_type']; ?>', '<?php echo htmlspecialchars(addslashes($fav['resource_title'] ?? '')); ?>', '<?php echo $fileExt; ?>')">
                            <i class="fas fa-download"></i> Download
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

    <script>
        // Selection variables
        let selectedItems = new Set();

        // Search function
        function performSearch() {
            const searchTerm = document.getElementById('searchInput').value;
            const url = new URL(window.location.href);
            if (searchTerm) {
                url.searchParams.set('search', searchTerm);
            } else {
                url.searchParams.delete('search');
            }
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
                if (selectAllCheckbox) {
                    selectAllCheckbox.checked = false;
                    selectAllCheckbox.indeterminate = false;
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
                            resourceIds.forEach(id => {
                                const card = document.querySelector(`.resource-card[data-resource-id="${id}"]`);
                                if (card) card.remove();
                            });
                            selectedItems.clear();
                            updateSelectionUI();
                            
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
                            const card = btn.closest('.resource-card');
                            card.style.transition = 'all 0.3s';
                            card.style.opacity = '0';
                            card.style.transform = 'scale(0.8)';
                            
                            setTimeout(() => {
                                card.remove();
                                selectedItems.delete(resourceId);
                                updateSelectionUI();
                                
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
                const card = document.querySelector(`.resource-card[data-resource-id="${resourceId}"]`);
                const viewBtn = card.querySelector('.btn-view, .btn-watch');
                const onclickAttr = viewBtn?.getAttribute('onclick') || '';
                const filePathMatch = onclickAttr.match(/'([^']+)'/);
                const filePath = filePathMatch ? filePathMatch[1] : '';
                
                if (filePath) {
                    const fullUrl = filePath;
                    const a = document.createElement('a');
                    a.href = fullUrl;
                    a.download = title + '.' + (fileExt || 'pdf');
                    a.style.display = 'none';
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    showToast('Download started!');
                } else {
                    showToast('File not found', 'error');
                }
            } catch (error) {
                console.error('Download error:', error);
                showToast('Download failed', 'error');
            }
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
            
            dialog.addEventListener('click', function(e) {
                if (e.target === dialog) {
                    dialog.remove();
                }
            });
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
    </script>
</body>
</html>