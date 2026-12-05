<?php
// Save as: /htdocs/dashboards/secondary/dashboard.php
// ULTRA-FAST VERSION with AI Integration
session_start();
require_once __DIR__ . '/../../includes/config.php';

// Aggressive caching headers for maximum speed
header('Cache-Control: public, max-age=7200, stale-while-revalidate=3600');
header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 7200) . ' GMT');
header('X-Content-Type-Options: nosniff');

// Simple auth check using config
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
        header("Location: ../primary/dashboard.php");
    } else {
        session_destroy();
        header("Location: /login.php?error=invalid_level");
    }
    exit();
}

// Optimized memory and execution time
ini_set('memory_limit', '256M');
ini_set('max_execution_time', 60);

// Get user data from session
$userName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Student';
$userEmail = $_SESSION['email'] ?? 'student@zestssd.com';
$userId = $_SESSION['user_id'];
$profilePicture = '';
$streak = 0;

// Database connection using config function
try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("SELECT profile_picture, full_name, email, streak FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $userName = $userData['full_name'] ?? $userName;
        $userEmail = $userData['email'] ?? $userEmail;
        $profilePicture = $userData['profile_picture'] ?? '';
        $streak = $userData['streak'] ?? 0;
    }
    
} catch (Exception $e) {
    error_log("Error fetching user data: " . $e->getMessage());
}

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

$nameParts = explode(' ', $userName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$profilePicturePath = getProfilePictureUrl($profilePicture);

$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterType = isset($_GET['type']) ? trim($_GET['type']) : 'all';
$filterForm = isset($_GET['form']) ? trim($_GET['form']) : 'all';
$fontSize = isset($_GET['font']) ? $_GET['font'] : 'normal';
$highContrast = isset($_GET['contrast']) && $_GET['contrast'] == 'high';

$stats = [
    'pastPapersCount' => 0,
    'notesCount' => 0,
    'handoutsCount' => 0,
    'summariesCount' => 0,
    'videosCount' => 0,
    'linksCount' => 0,
    'documentsCount' => 0,
    'textbooksCount' => 0,
    'totalCount' => 0,
    'form1Count' => 0,
    'form2Count' => 0,
    'form3Count' => 0,
    'form4Count' => 0,
    'practicePapersCount' => 0 // Add practice papers count
];

$resources = [
    'pastPapers' => [],
    'notes' => [],
    'handouts' => [],
    'summaries' => [],
    'videos' => [],
    'links' => [],
    'documents' => [],
    'textbooks' => [],
    'all' => []
];

$error = '';

$favorites = [];
try {
    $pdo = getDBConnection();
    $favStmt = $pdo->prepare("SELECT resource_id FROM user_favorites WHERE user_id = ?");
    $favStmt->execute([$userId]);
    $favorites = $favStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// Get practice papers count
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM practice_questions WHERE user_id = ?");
    $stmt->execute([$userId]);
    $practiceCount = $stmt->fetch(PDO::FETCH_ASSOC);
    $stats['practicePapersCount'] = $practiceCount['count'] ?? 0;
} catch (Exception $e) {
    error_log("Error fetching practice count: " . $e->getMessage());
}

// ===== Get resources for secondary =====
try {
    $pdo = getDBConnection();
    
    $searchCondition = "";
    $params = [];
    
    if (!empty($searchQuery)) {
        $searchCondition = " AND (r.title LIKE :search1 OR r.description LIKE :search2 OR r.subject LIKE :search3)";
        $params[':search1'] = '%' . $searchQuery . '%';
        $params[':search2'] = '%' . $searchQuery . '%';
        $params[':search3'] = '%' . $searchQuery . '%';
    }
    
    $formCondition = "";
    if ($filterForm !== 'all' && !empty($filterForm)) {
        $formCondition = " AND r.form = :form_level";
        $params[':form_level'] = $filterForm;
    }
    
    $stmt = $pdo->prepare("
        SELECT id, title, description, COALESCE(subject, 'General') AS subject,
               type, file_path, year, form,
               COALESCE(teacher_id, 0) AS teacher_id,
               download_count, view_count, created_at,
               is_featured, file_size
        FROM secondary_resources
        WHERE (status = 'published' OR status IS NULL)
          AND (expiry_date IS NULL OR expiry_date >= CURDATE())
          $searchCondition
          $formCondition
        ORDER BY is_featured DESC, created_at DESC
    ");
    
    if (!empty($searchQuery) || $filterForm !== 'all') {
        $stmt->execute($params);
    } else {
        $stmt->execute();
    }
    $allResources = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $resources['all'] = $allResources;
    
    // Categorize resources
    foreach ($allResources as $resource) {
        $title = strtolower($resource['title'] ?? '');
        $type = strtolower($resource['type'] ?? '');
        $filePath = strtolower($resource['file_path'] ?? '');
        $fileSize = $resource['file_size'] ?? 0;
        $fileExt = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $form = $resource['form'] ?? '';
        
        if (!empty($form)) {
            if ($form === 'Form 1') $stats['form1Count']++;
            elseif ($form === 'Form 2') $stats['form2Count']++;
            elseif ($form === 'Form 3') $stats['form3Count']++;
            elseif ($form === 'Form 4') $stats['form4Count']++;
        }
        
        // Categorize based on type
        if ($type === 'link') {
            $resources['links'][] = $resource;
            $stats['linksCount']++;
        } elseif ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi'])) {
            $resources['videos'][] = $resource;
            $stats['videosCount']++;
        } elseif ($type === 'past_paper' || strpos($title, 'past paper') !== false || strpos($title, 'exam') !== false) {
            $resources['pastPapers'][] = $resource;
            $stats['pastPapersCount']++;
        } elseif ($type === 'note' || strpos($title, 'note') !== false) {
            $resources['notes'][] = $resource;
            $stats['notesCount']++;
        } elseif ($type === 'handout' || strpos($title, 'handout') !== false) {
            $resources['handouts'][] = $resource;
            $stats['handoutsCount']++;
        } elseif ($type === 'summary' || strpos($title, 'summary') !== false) {
            $resources['summaries'][] = $resource;
            $stats['summariesCount']++;
        } elseif (($fileExt === 'pdf' && $fileSize > 10 * 1024 * 1024) || $type === 'textbook') {
            $resources['textbooks'][] = $resource;
            $stats['textbooksCount']++;
        } else {
            $resources['documents'][] = $resource;
            $stats['documentsCount']++;
        }
        $stats['totalCount']++;
    }
    
} catch (Exception $e) {
    $error = "Error loading resources: " . $e->getMessage();
    error_log("Secondary dashboard error: " . $e->getMessage());
}

function formatFileSize($bytes) {
    if ($bytes === 0) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

function getDirectFileUrl($filePath) {
    if (empty($filePath)) return '#';
    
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

function getDocumentIcon($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg'])) return 'fa-video';
    if ($type === 'past_paper' || $fileExt === 'pdf') return 'fa-file-pdf';
    if (in_array($fileExt, ['doc', 'docx'])) return 'fa-file-word';
    if (in_array($fileExt, ['xls', 'xlsx'])) return 'fa-file-excel';
    if (in_array($fileExt, ['ppt', 'pptx'])) return 'fa-file-powerpoint';
    if ($type === 'link') return 'fa-link';
    if ($type === 'textbook') return 'fa-book';
    return 'fa-file-alt';
}

function getDocumentColor($type, $fileExt = '') {
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg'])) return '#078930';
    if ($type === 'past_paper' || $fileExt === 'pdf') return '#DA121A';
    if (in_array($fileExt, ['doc', 'docx'])) return '#0F47AF';
    if (in_array($fileExt, ['xls', 'xlsx'])) return '#078930';
    if (in_array($fileExt, ['ppt', 'pptx'])) return '#DA121A';
    if ($type === 'link') return '#FCDD09';
    if ($type === 'textbook') return '#8B4513';
    return '#607d8b';
}

$firstName = explode(' ', $userName)[0];
$motivationalQuotes = [
    "Every expert was once a beginner. Keep learning! 🌟",
    "Believe in yourself and you can achieve anything! 💪",
    "Education is the key to success. Keep studying! 🔑",
    "Small steps every day lead to big results! 📈",
    "You are smarter than you think! Keep going! 🧠",
    "Dream big, work hard, stay focused! 🎯"
];
$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];

$displayResources = [];
$sectionTitle = 'All Resources';

if ($filterType == 'past_paper') {
    $displayResources = $resources['pastPapers'];
    $sectionTitle = 'Past Papers';
} elseif ($filterType == 'notes') {
    $displayResources = $resources['notes'];
    $sectionTitle = 'Notes';
} elseif ($filterType == 'handouts') {
    $displayResources = $resources['handouts'];
    $sectionTitle = 'Handouts';
} elseif ($filterType == 'summaries') {
    $displayResources = $resources['summaries'];
    $sectionTitle = 'Summaries';
} elseif ($filterType == 'documents') {
    $displayResources = array_merge($resources['documents'], $resources['notes'], $resources['handouts'], $resources['summaries']);
    $sectionTitle = 'All Documents';
} elseif ($filterType == 'textbook') {
    $displayResources = $resources['textbooks'];
    $sectionTitle = 'Textbooks';
} elseif ($filterType == 'video') {
    $displayResources = $resources['videos'];
    $sectionTitle = 'Videos';
} elseif ($filterType == 'link') {
    $displayResources = $resources['links'];
    $sectionTitle = 'External Links';
} else {
    $displayResources = $resources['all'];
    $sectionTitle = 'All Resources';
}

usort($displayResources, function($a, $b) {
    $aFeatured = $a['is_featured'] ?? 0;
    $bFeatured = $b['is_featured'] ?? 0;
    if ($aFeatured != $bFeatured) return $bFeatured - $aFeatured;
    return strtotime($b['created_at'] ?? 0) - strtotime($a['created_at'] ?? 0);
});

$totalResources = count($displayResources);
$initialLimit = 12;
$showLoadMore = $totalResources > $initialLimit;
$initialResources = array_slice($displayResources, 0, $initialLimit);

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
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#0F47AF">
    <title>Secondary Dashboard - ZEST SSD</title>
    
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    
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
            --gradient-purple: linear-gradient(135deg, #8b5cf6, #6366f1);
            --gradient-ai: linear-gradient(135deg, #f59e0b, #d97706);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
        }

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

        .font-large { font-size: 110%; }
        .font-xlarge { font-size: 120%; }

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
            .search-bar { order: 3; width: 100%; max-width: 100%; margin-top: 8px; }
            .user-menu { order: 2; }
            .ai-chat-btn-header { order: 2; }
            .ai-practice-btn { order: 2; }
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

        .badge {
            display: inline-block;
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 8px;
        }

        /* Header Buttons */
        .ai-chat-btn-header {
            background: var(--gradient-purple);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }

        .ai-chat-btn-header:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.3);
        }

        /* AI Practice Button */
        .ai-practice-btn {
            background: var(--gradient-ai);
            color: white;
            padding: 8px 20px;
            border-radius: 40px;
            text-decoration: none;
            font-size: 0.85rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            border: none;
            cursor: pointer;
        }

        .ai-practice-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(245, 158, 11, 0.3);
        }

        /* Floating AI Chat Button */
        .ai-chat-floating {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            background: var(--gradient-purple);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(99, 102, 241, 0.4);
            transition: all 0.3s;
            z-index: 999;
            text-decoration: none;
            color: white;
            font-size: 1.8rem;
            animation: pulse 2s infinite;
        }

        .ai-chat-floating:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 25px rgba(99, 102, 241, 0.5);
        }

        /* Floating AI Practice Button */
        .ai-practice-floating {
            position: fixed;
            bottom: 100px;
            right: 30px;
            width: 56px;
            height: 56px;
            background: var(--gradient-ai);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 15px rgba(245, 158, 11, 0.4);
            transition: all 0.3s;
            z-index: 999;
            text-decoration: none;
            color: white;
            font-size: 1.6rem;
            animation: pulse 2s infinite 0.5s;
        }

        .ai-practice-floating:hover {
            transform: scale(1.1);
            box-shadow: 0 8px 25px rgba(245, 158, 11, 0.5);
        }

        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.05); }
            100% { transform: scale(1); }
        }

        .search-bar {
            flex: 1;
            max-width: 450px;
            display: flex;
            align-items: center;
            background: white;
            border-radius: 50px;
            padding: 6px 6px 6px 18px;
            border: 2px solid #e2e8f0;
            box-shadow: var(--shadow);
        }
        
        @media (max-width: 768px) {
            .search-bar { max-width: 100%; width: 100%; }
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
            transition: opacity 0.3s;
        }

        .search-bar button:hover {
            opacity: 0.9;
        }

        .user-menu {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .avatar {
            width: 36px;
            height: 36px;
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

        .profile-dropdown {
            position: relative;
            display: inline-block;
        }

        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 5px 16px 5px 10px;
            background: white;
            border-radius: 50px;
            cursor: pointer;
            border: 2px solid #e2e8f0;
        }

        .user-info {
            display: none;
        }

        @media (min-width: 768px) {
            .user-info { display: block; }
            .user-name { font-weight: 600; font-size: 0.9rem; }
            .user-email { font-size: 0.7rem; color: var(--gray); }
        }

        .profile-dropdown-menu {
            position: absolute;
            top: 100%;
            right: 0;
            margin-top: 10px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.15);
            min-width: 220px;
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

        .dropdown-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 16px;
            text-decoration: none;
            color: var(--dark);
            transition: all 0.2s;
            font-size: 0.85rem;
        }

        .dropdown-item:hover {
            background: #f8fafd;
            color: var(--primary);
            padding-left: 22px;
        }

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
            content: "📚";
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
            margin: 24px 0;
        }
        
        @media (min-width: 640px) {
            .stats-grid { grid-template-columns: repeat(3, 1fr); }
        }
        @media (min-width: 1024px) {
            .stats-grid { grid-template-columns: repeat(6, 1fr); }
        }

        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            cursor: pointer;
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: white;
        }

        .stat-number {
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            color: var(--text-soft);
            font-size: 0.75rem;
        }

        .form-filter-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin: 20px 0 10px 0;
        }

        .form-filter-tab {
            padding: 8px 18px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.85rem;
            color: var(--text-soft);
            transition: all 0.2s;
        }

        .form-filter-tab:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .form-filter-tab.active {
            background: var(--gradient);
            color: white;
            border-color: transparent;
        }

        .filter-tabs {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin: 20px 0;
        }

        .filter-tab {
            padding: 8px 18px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.85rem;
            color: var(--text-soft);
            transition: all 0.2s;
        }

        .filter-tab:hover {
            background: var(--bg-light);
            border-color: var(--primary);
            color: var(--primary);
        }

        .filter-tab.active {
            background: var(--gradient);
            color: white;
            border-color: transparent;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 32px 0 20px;
        }

        .section-header h2 {
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .resource-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
            margin-bottom: 32px;
        }
        
        @media (min-width: 640px) {
            .resource-grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (min-width: 1024px) {
            .resource-grid { grid-template-columns: repeat(3, 1fr); }
        }

        .resource-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 18px;
            box-shadow: var(--shadow);
            border-left: 4px solid;
            transition: all 0.3s ease;
        }

        .resource-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .resource-icon {
            font-size: 1.8rem;
            margin-bottom: 12px;
        }

        .resource-title {
            font-weight: 700;
            font-size: 1rem;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .type-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 0.6rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #475569;
        }

        .featured-badge {
            background: var(--gold);
            color: #92400e;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.65rem;
        }

        .new-badge {
            background: var(--accent);
            color: white;
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.65rem;
            animation: pulse 1s infinite;
        }

        .resource-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.7rem;
            color: var(--text-soft);
            margin: 12px 0;
        }

        .resource-meta span {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .button-group {
            display: flex;
            gap: 8px;
            margin-top: 16px;
            flex-wrap: wrap;
        }

        .btn {
            flex: 1;
            padding: 8px 6px;
            border: none;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
        }

        .btn-download {
            background: rgba(15,71,175,0.1);
            color: var(--primary);
        }

        .btn-download:hover {
            background: var(--primary);
            color: white;
        }

        .btn-ai {
            background: var(--gradient-purple);
            color: white;
        }

        .btn-ai:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.4);
        }

        .btn-practice {
            background: var(--gradient-ai);
            color: white;
        }

        .btn-practice:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
        }

        .btn-view {
            background: rgba(7,137,48,0.1);
            color: var(--secondary);
        }

        .btn-view:hover {
            background: var(--secondary);
            color: white;
        }

        .btn-watch {
            background: rgba(218,18,26,0.1);
            color: var(--accent);
        }

        .btn-watch:hover {
            background: var(--accent);
            color: white;
        }

        .btn-link {
            background: rgba(252,221,9,0.2);
            color: #b45309;
        }

        .btn-link:hover {
            background: var(--gold);
            color: #92400e;
        }

        .btn-favorite {
            flex: 1;
            padding: 8px 6px;
            border: none;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            background: rgba(251,191,36,0.15);
            color: #b45309;
        }

        .btn-favorite.active {
            background: #f59e0b;
            color: white;
        }

        .load-more {
            text-align: center;
            margin: 30px 0;
        }

        .load-more button {
            background: white;
            border: 2px solid var(--primary);
            color: var(--primary);
            padding: 10px 32px;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .load-more button:hover {
            background: var(--gradient);
            color: white;
        }
        
        .load-more button:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            background: white;
            border-radius: 20px;
            margin: 40px 0;
        }

        .empty-state i {
            font-size: 4rem;
            color: #cbd5e1;
            margin-bottom: 20px;
        }

        .alert-error {
            background: #fee2e2;
            color: var(--accent);
            padding: 16px;
            border-radius: 20px;
            margin: 20px 0;
            border-left: 4px solid var(--accent);
        }

        .search-info {
            background: white;
            padding: 16px 20px;
            border-radius: 20px;
            margin: 20px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .toast-message {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: var(--gradient);
            color: white;
            padding: 12px 24px;
            border-radius: 50px;
            font-weight: 600;
            z-index: 9999;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: slideUp 0.3s ease;
            font-size: 0.85rem;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateX(-50%) translateY(30px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        /* Document Viewer Modal */
        #documentModal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: #000;
            z-index: 10000;
        }
        
        .modal-container {
            width: 100%;
            height: 100%;
            background: #1a1a2e;
            display: flex;
            flex-direction: column;
        }
        
        .modal-header {
            background: linear-gradient(135deg, #0F47AF 0%, #078930 100%);
            padding: 12px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            color: white;
            flex-shrink: 0;
        }
        
        .modal-header span {
            font-weight: 600;
            font-size: 1rem;
        }
        
        .modal-header button {
            background: rgba(255,255,255,0.2);
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            font-size: 20px;
            cursor: pointer;
            color: white;
            transition: all 0.2s;
        }
        
        .modal-header button:hover {
            background: rgba(255,255,255,0.3);
            transform: scale(1.05);
        }
        
        .modal-content {
            flex: 1;
            background: #fff;
            position: relative;
        }
        
        #documentFrame {
            width: 100%;
            height: 100%;
            border: none;
            background: #fff;
        }
        
        .instant-view-btn {
            background: var(--primary);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .instant-view-btn:hover {
            background: var(--secondary);
            transform: scale(1.02);
        }
        
        .loading-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255,255,255,0.95);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-direction: column;
            z-index: 5;
        }
        
        .loading-spinner {
            width: 40px;
            height: 40px;
            border: 3px solid #e2e8f0;
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.6s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .hide-overlay {
            display: none;
        }

        @media (max-width: 768px) {
            .stats-grid { gap: 12px; }
            .resource-grid { gap: 16px; }
            .modal-header { padding: 10px 16px; }
            .modal-header button { width: 28px; height: 28px; font-size: 18px; }
        }
    </style>
</head>
<body class="<?php echo $fontSizeClass . ' ' . $contrastClass; ?>">
<div class="app-container">
    <header class="dashboard-header">
        <div class="container header-content">
            <a href="/index.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <span class="logo-text">ZEST SSD</span>
                <span class="badge">Secondary</span>
            </a>
            
            <!-- AI Chat Button in Header -->
            <a href="AI_assistant.php" class="ai-chat-btn-header">
                <i class="fas fa-robot"></i> AI Assistant
            </a>
            
            <!-- AI Practice Button - INTEGRATED HERE -->
            <a href="/student/ai/practice.php" class="ai-practice-btn">
                <i class="fas fa-brain"></i> AI Practice
                <?php if ($stats['practicePapersCount'] > 0): ?>
                <span style="background: rgba(255,255,255,0.2); padding: 0 8px; border-radius: 12px; font-size: 0.7rem;">
                    <?php echo $stats['practicePapersCount']; ?>
                </span>
                <?php endif; ?>
            </a>
            
            <div class="search-bar">
                <input type="text" id="searchInput" placeholder="Search notes, videos, past papers..." value="<?php echo htmlspecialchars($searchQuery); ?>">
                <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
            </div>
            
            <div class="user-menu">
                <div class="profile-dropdown">
                    <div class="profile-trigger">
                        <div class="avatar">
                            <?php if (!empty($profilePicturePath) && $profilePicturePath !== '/assets/images/default-avatar.png' && file_exists($_SERVER['DOCUMENT_ROOT'] . $profilePicturePath)): ?>
                                <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" alt="Profile" onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                            <?php else: ?>
                                <?php echo htmlspecialchars($initials); ?>
                            <?php endif; ?>
                        </div>
                        <div class="user-info">
                            <div class="user-name"><?php echo htmlspecialchars($userName); ?></div>
                            <div class="user-email"><?php echo htmlspecialchars($userEmail); ?></div>
                        </div>
                        <i class="fas fa-chevron-down" style="font-size: 0.7rem; color: var(--text-soft);"></i>
                    </div>
                    
                    <div class="profile-dropdown-menu">
                        <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                        <a href="AI_assistant.php" class="dropdown-item"><i class="fas fa-robot"></i> AI Assistant</a>
                        <!-- AI Practice in Dropdown -->
                        <a href="/student/ai/practice.php" class="dropdown-item"><i class="fas fa-brain"></i> AI Practice Generator</a>
                        <a href="favorites.php" class="dropdown-item"><i class="fas fa-heart"></i> Favorites</a>
                        <a href="downloads.php" class="dropdown-item"><i class="fas fa-download"></i> Downloads</a>
                        <div style="height: 1px; background: #eef2f6; margin: 8px 0;"></div>
                        <a href="/logout.php" class="dropdown-item"><i class="fas fa-sign-out-alt"></i> Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <?php if ($error): ?>
            <div class="alert-error">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="welcome-banner">
            <div class="welcome-content">
                <div class="welcome-avatar">
                    <?php if (!empty($profilePicturePath) && $profilePicturePath !== '/assets/images/default-avatar.png' && file_exists($_SERVER['DOCUMENT_ROOT'] . $profilePicturePath)): ?>
                        <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" alt="Profile" onerror="this.onerror=null; this.src=''; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                    <?php else: ?>
                        <?php echo htmlspecialchars($initials); ?>
                    <?php endif; ?>
                </div>
                <div class="welcome-text">
                    <h1>Welcome back, <?php echo htmlspecialchars($firstName); ?>! 👋</h1>
                    <p><?php echo $randomQuote; ?></p>
                </div>
            </div>
            <div class="streak-badge">
                <i class="fas fa-fire"></i> <?php echo $streak; ?> day streak
            </div>
        </div>

        <div class="stats-grid">
            <div class="stat-card" onclick="filterByType('all')">
                <div class="stat-icon"><i class="fas fa-layer-group"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['totalCount']; ?></div>
                    <div class="stat-label">Total Resources</div>
                </div>
            </div>
            <div class="stat-card" onclick="filterByType('past_paper')">
                <div class="stat-icon"><i class="fas fa-file-pdf"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['pastPapersCount']; ?></div>
                    <div class="stat-label">Past Papers</div>
                </div>
            </div>
            <div class="stat-card" onclick="filterByType('documents')">
                <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['documentsCount'] + $stats['notesCount'] + $stats['handoutsCount'] + $stats['summariesCount']; ?></div>
                    <div class="stat-label">Documents</div>
                </div>
            </div>
            <div class="stat-card" onclick="filterByType('video')">
                <div class="stat-icon"><i class="fas fa-video"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['videosCount']; ?></div>
                    <div class="stat-label">Videos</div>
                </div>
            </div>
            <div class="stat-card" onclick="filterByType('textbook')">
                <div class="stat-icon"><i class="fas fa-book"></i></div>
                <div>
                    <div class="stat-number"><?php echo $stats['textbooksCount']; ?></div>
                    <div class="stat-label">Textbooks</div>
                </div>
            </div>
            <!-- AI Practice Stats Card - INTEGRATED HERE -->
            <div class="stat-card" onclick="window.location.href='/student/ai/practice.php'" style="border: 2px solid #f59e0b;">
                <div class="stat-icon" style="background: var(--gradient-ai);">
                    <i class="fas fa-brain"></i>
                </div>
                <div>
                    <div class="stat-number" style="color: #d97706;"><?php echo $stats['practicePapersCount']; ?></div>
                    <div class="stat-label">AI Practice Papers</div>
                </div>
            </div>
        </div>

        <div class="form-filter-tabs">
            <span class="form-filter-tab <?php echo $filterForm == 'all' ? 'active' : ''; ?>" onclick="filterByForm('all')">All Forms</span>
            <span class="form-filter-tab <?php echo $filterForm == 'Form 1' ? 'active' : ''; ?>" onclick="filterByForm('Form 1')">Form 1 (<?php echo $stats['form1Count']; ?>)</span>
            <span class="form-filter-tab <?php echo $filterForm == 'Form 2' ? 'active' : ''; ?>" onclick="filterByForm('Form 2')">Form 2 (<?php echo $stats['form2Count']; ?>)</span>
            <span class="form-filter-tab <?php echo $filterForm == 'Form 3' ? 'active' : ''; ?>" onclick="filterByForm('Form 3')">Form 3 (<?php echo $stats['form3Count']; ?>)</span>
            <span class="form-filter-tab <?php echo $filterForm == 'Form 4' ? 'active' : ''; ?>" onclick="filterByForm('Form 4')">Form 4 (<?php echo $stats['form4Count']; ?>)</span>
        </div>

        <div class="filter-tabs">
            <span class="filter-tab <?php echo $filterType == 'all' ? 'active' : ''; ?>" onclick="filterByType('all')">All</span>
            <span class="filter-tab <?php echo $filterType == 'past_paper' ? 'active' : ''; ?>" onclick="filterByType('past_paper')">Past Papers</span>
            <span class="filter-tab <?php echo $filterType == 'documents' ? 'active' : ''; ?>" onclick="filterByType('documents')">Documents</span>
            <span class="filter-tab <?php echo $filterType == 'notes' ? 'active' : ''; ?>" onclick="filterByType('notes')">Notes</span>
            <span class="filter-tab <?php echo $filterType == 'handouts' ? 'active' : ''; ?>" onclick="filterByType('handouts')">Handouts</span>
            <span class="filter-tab <?php echo $filterType == 'summaries' ? 'active' : ''; ?>" onclick="filterByType('summaries')">Summaries</span>
            <span class="filter-tab <?php echo $filterType == 'video' ? 'active' : ''; ?>" onclick="filterByType('video')">Videos</span>
            <span class="filter-tab <?php echo $filterType == 'textbook' ? 'active' : ''; ?>" onclick="filterByType('textbook')">Textbooks</span>
            <span class="filter-tab <?php echo $filterType == 'link' ? 'active' : ''; ?>" onclick="filterByType('link')">Links</span>
        </div>

        <?php if (!empty($searchQuery)): ?>
        <div class="search-info">
            <span><i class="fas fa-search"></i> Results for: "<strong><?php echo htmlspecialchars($searchQuery); ?></strong>"</span>
            <span><?php echo count($displayResources); ?> resources found</span>
            <a href="dashboard.php?type=<?php echo $filterType; ?>&form=<?php echo $filterForm; ?>" style="color:var(--primary); text-decoration:none;">Clear Search</a>
        </div>
        <?php endif; ?>

        <div class="section-header">
            <h2><i class="fas fa-book-open"></i> <?php echo $sectionTitle; ?></h2>
            <span style="color: var(--text-soft); font-size: 0.9rem;"><?php echo count($displayResources); ?> items</span>
        </div>

        <div id="resourcesContainer">
            <?php if (!empty($initialResources)): ?>
            <div class="resource-grid" id="resourceGrid">
                <?php foreach ($initialResources as $resource): 
                    $isNew = (time() - strtotime($resource['created_at'] ?? 'now')) < 7 * 24 * 60 * 60;
                    $isFeatured = !empty($resource['is_featured']);
                    $filePath = $resource['file_path'] ?? '';
                    $fileExt = pathinfo($filePath, PATHINFO_EXTENSION);
                    $fileSize = $resource['file_size'] ?? 0;
                    $isVideo = strtolower($resource['type'] ?? '') == 'video' || in_array($fileExt, ['mp4', 'webm', 'ogg', 'mov', 'avi']);
                    $isLink = ($resource['type'] ?? '') == 'link';
                    $icon = getDocumentIcon($resource['type'] ?? '', $fileExt);
                    $color = getDocumentColor($resource['type'] ?? '', $fileExt);
                    $fileUrl = getDirectFileUrl($filePath);
                    $isFavorited = in_array($resource['id'], $favorites);
                    $form = $resource['form'] ?? '';
                    $resourceType = strtolower($resource['type'] ?? '');
                    $isTextbook = ($resourceType === 'textbook') || (strpos(strtolower($resource['title'] ?? ''), 'textbook') !== false);
                    $isPastPaper = ($resourceType === 'past_paper') || (strpos(strtolower($resource['title'] ?? ''), 'past paper') !== false);
                ?>
                <div class="resource-card" style="border-left-color: <?php echo $color; ?>;">
                    <div class="resource-icon">
                        <i class="fas <?php echo $icon; ?>" style="color: <?php echo $color; ?>;"></i>
                    </div>
                    <div class="resource-title">
                        <?php echo htmlspecialchars($resource['title'] ?? 'Untitled'); ?>
                        <span class="type-badge"><?php echo strtoupper($fileExt ?: ($resource['type'] ?? 'DOC')); ?></span>
                        <?php if ($isFeatured): ?><span class="featured-badge"><i class="fas fa-star"></i> Featured</span><?php endif; ?>
                        <?php if ($isNew): ?><span class="new-badge">NEW</span><?php endif; ?>
                        <?php if (!empty($form)): ?>
                        <span class="type-badge" style="background: var(--primary); color: white;"><?php echo htmlspecialchars($form); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="resource-meta">
                        <span><i class="fas fa-book"></i> <?php echo htmlspecialchars($resource['subject'] ?? 'General'); ?></span>
                        <?php if ($resource['year'] ?? false): ?>
                        <span><i class="far fa-calendar"></i> <?php echo $resource['year']; ?></span>
                        <?php endif; ?>
                        <?php if (!$isLink && $fileSize > 0): ?>
                        <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($fileSize); ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-download"></i> <?php echo $resource['download_count'] ?? 0; ?></span>
                        <span><i class="fas fa-eye"></i> <?php echo $resource['view_count'] ?? 0; ?></span>
                    </div>
                    <?php if (!empty($resource['description'])): ?>
                    <div style="color: var(--text-soft); font-size: 0.8rem; margin: 8px 0;">
                        <?php echo htmlspecialchars(substr($resource['description'], 0, 80)) . (strlen($resource['description'] ?? '') > 80 ? '...' : ''); ?>
                    </div>
                    <?php endif; ?>
                    
                    <div class="button-group">
                        <?php if ($isLink): ?>
                        <button class="btn btn-link" onclick="openLink('<?php echo htmlspecialchars($resource['file_path'] ?? '#'); ?>', <?php echo $resource['id']; ?>)">
                            <i class="fas fa-external-link-alt"></i> Visit
                        </button>
                        <?php else: ?>
                        <button class="btn btn-download" onclick="downloadResource(<?php echo $resource['id']; ?>, '<?php echo $resource['type'] ?? 'document'; ?>', '<?php echo addslashes($resource['title'] ?? ''); ?>', '<?php echo $fileExt; ?>')">
                            <i class="fas fa-download"></i> Download
                        </button>
                        <button class="btn-favorite <?php echo $isFavorited ? 'active' : ''; ?>" onclick="event.stopPropagation(); toggleFavorite(<?php echo $resource['id']; ?>, this)">
                            <i class="<?php echo $isFavorited ? 'fas' : 'far'; ?> fa-star"></i> Favorite
                        </button>
                        <?php if ($isTextbook): ?>
                        <a href="AI_assistant.php?resource_id=<?php echo $resource['id']; ?>&type=textbook&title=<?php echo urlencode($resource['title']); ?>" class="btn btn-ai">
                            <i class="fas fa-robot"></i> AI Summary
                        </a>
                        <?php elseif ($isPastPaper): ?>
                        <a href="AI_assistant.php?resource_id=<?php echo $resource['id']; ?>&type=pastpaper&title=<?php echo urlencode($resource['title']); ?>" class="btn btn-ai">
                            <i class="fas fa-graduation-cap"></i> AI Help
                        </a>
                        <?php elseif ($isVideo): ?>
                        <button class="btn btn-watch" onclick="watchVideo('<?php echo htmlspecialchars($fileUrl); ?>', <?php echo $resource['id']; ?>)">
                            <i class="fas fa-play"></i> Watch
                        </button>
                        <?php else: ?>
                        <button class="btn btn-view" onclick="viewResource('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo addslashes($resource['title'] ?? ''); ?>', <?php echo $resource['id']; ?>)">
                            <i class="fas fa-eye"></i> View
                        </button>
                        <?php endif; ?>
                        <?php endif; ?>
                        <!-- AI Practice button on each resource - optional -->
                        <a href="/student/ai/practice.php?subject=<?php echo urlencode($resource['subject'] ?? 'Mathematics'); ?>&topic=<?php echo urlencode($resource['title'] ?? ''); ?>" class="btn btn-practice" style="flex: 0.5;">
                            <i class="fas fa-brain"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <?php if ($showLoadMore): ?>
            <div class="load-more">
                <button onclick="loadMoreResources()" id="loadMoreBtn">
                    <i class="fas fa-chevron-down"></i> Load More (<?php echo $totalResources - $initialLimit; ?> remaining)
                </button>
            </div>
            <?php endif; ?>
            
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-search"></i>
                <h3>No resources found</h3>
                <p>Try adjusting your search or filter criteria</p>
                <?php if (!empty($searchQuery)): ?>
                <button onclick="window.location.href='dashboard.php?form=<?php echo $filterForm; ?>'" style="margin-top: 20px; padding: 10px 24px; background: var(--gradient); color: white; border: none; border-radius: 40px; cursor: pointer;">
                    Clear Search
                </button>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Floating AI Chat Button -->
    <a href="AI_assistant.php" class="ai-chat-floating">
        <i class="fas fa-robot"></i>
    </a>
    
    <!-- Floating AI Practice Button -->
    <a href="/student/ai/practice.php" class="ai-practice-floating">
        <i class="fas fa-brain"></i>
    </a>
</div>

<!-- Document Viewer Modal -->
<div id="documentModal">
    <div class="modal-container">
        <div class="modal-header">
            <span id="modalTitle"><i class="fas fa-file-alt"></i> Document Viewer</span>
            <div style="display: flex; gap: 8px;">
                <button id="newTabBtn" class="instant-view-btn" style="background: var(--secondary);" onclick="openInNewTab()">
                    <i class="fas fa-external-link-alt"></i> New Tab
                </button>
                <button onclick="closeModal()">&times;</button>
            </div>
        </div>
        <div class="modal-content" id="modalContent">
            <div id="loadingOverlay" class="loading-overlay">
                <div class="loading-spinner"></div>
                <p style="margin-top: 12px; color: var(--primary);">Loading document...</p>
            </div>
            <iframe id="documentFrame" src="about:blank"></iframe>
        </div>
    </div>
</div>

<script>
    let loadedCount = <?php echo $initialLimit; ?>;
    const totalResources = <?php echo $totalResources; ?>;
    const allResources = <?php echo json_encode($displayResources); ?>;
    let favoritesList = <?php echo json_encode($favorites); ?>;
    let currentFileUrl = '';
    let currentFileExt = '';
    
    function viewResource(filePath, title, resourceId) {
        if (!filePath || filePath === '#') {
            showToast('File not found', 'error');
            return;
        }
        currentFileUrl = filePath;
        document.getElementById('modalTitle').innerHTML = '<i class="fas fa-file-alt"></i> ' + escapeHtml(title);
        const modal = document.getElementById('documentModal');
        const iframe = document.getElementById('documentFrame');
        const loadingOverlay = document.getElementById('loadingOverlay');
        
        modal.style.display = 'block';
        loadingOverlay.classList.remove('hide-overlay');
        iframe.src = 'about:blank';
        
        setTimeout(() => {
            iframe.src = filePath;
        }, 10);
        
        iframe.onload = function() {
            setTimeout(() => {
                loadingOverlay.classList.add('hide-overlay');
            }, 100);
        };
        
        setTimeout(() => {
            loadingOverlay.classList.add('hide-overlay');
        }, 2000);
        
        trackViewInBackground(resourceId);
    }
    
    function watchVideo(filePath, resourceId) {
        if (!filePath || filePath === '#') {
            showToast('Video not found', 'error');
            return;
        }
        window.open(filePath, '_blank');
        trackViewInBackground(resourceId);
    }
    
    function openInNewTab() {
        if (currentFileUrl && currentFileUrl !== '#') {
            window.open(currentFileUrl, '_blank');
            showToast('Opening in new tab', 'info');
        }
    }
    
    function closeModal() {
        const modal = document.getElementById('documentModal');
        const iframe = document.getElementById('documentFrame');
        const loadingOverlay = document.getElementById('loadingOverlay');
        
        modal.style.display = 'none';
        iframe.src = 'about:blank';
        loadingOverlay.classList.add('hide-overlay');
        currentFileUrl = '';
        currentFileExt = '';
    }
    
    function trackViewInBackground(resourceId) {
        if (navigator.sendBeacon) {
            navigator.sendBeacon('track_view.php', JSON.stringify({ 
                resource_id: resourceId, 
                source_table: 'secondary_resources' 
            }));
        } else {
            fetch('track_view.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ resource_id: resourceId, source_table: 'secondary_resources' }),
                keepalive: true
            }).catch(() => {});
        }
    }
    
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

    function filterByType(type) {
        const url = new URL(window.location.href);
        url.searchParams.set('type', type);
        window.location.href = url.toString();
    }

    function filterByForm(form) {
        const url = new URL(window.location.href);
        if (form === 'all') {
            url.searchParams.delete('form');
        } else {
            url.searchParams.set('form', form);
        }
        window.location.href = url.toString();
    }
    
    async function downloadResource(resourceId, type, title, fileExt) {
        showToast('Starting download...', 'info');
        
        try {
            const resource = allResources.find(r => r.id == resourceId);
            if (resource && resource.file_path) {
                let fullUrl = getFileUrl(resource.file_path);
                
                const link = document.createElement('a');
                link.href = fullUrl;
                link.download = title + '.' + (fileExt || 'pdf');
                link.style.display = 'none';
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                
                showToast('Download started!');
                
                fetch('track_download.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ resource_id: resourceId, source_table: 'secondary_resources' })
                }).catch(() => {});
            } else {
                showToast('File not found', 'error');
            }
        } catch (error) {
            showToast('Download failed', 'error');
        }
    }
    
    function openLink(url, resourceId) {
        if (!url) {
            showToast('Invalid link', 'error');
            return;
        }
        if (!url.startsWith('http')) {
            url = 'https://' + url;
        }
        window.open(url, '_blank');
        showToast('Opening link in new tab', 'info');
    }
    
    async function toggleFavorite(resourceId, btn) {
        const isActive = btn.classList.contains('active');
        const formData = new FormData();
        
        if (isActive) {
            formData.append('remove_favorite_ajax', 'true');
        } else {
            formData.append('add_favorite', 'true');
        }
        formData.append('resource_id', resourceId);
        formData.append('source_table', 'secondary_resources');
        
        try {
            const response = await fetch('favorites.php', { method: 'POST', body: formData });
            const result = await response.json();
            if (result.success) {
                if (isActive) {
                    btn.classList.remove('active');
                    btn.innerHTML = '<i class="far fa-star"></i> Favorite';
                    showToast('Removed from favorites', 'info');
                    favoritesList = favoritesList.filter(id => id != resourceId);
                } else {
                    btn.classList.add('active');
                    btn.innerHTML = '<i class="fas fa-star"></i> Favorite';
                    showToast('Added to favorites', 'success');
                    favoritesList.push(resourceId);
                }
            }
        } catch (error) {
            showToast('Error', 'error');
        }
    }
    
    function loadMoreResources() {
        const currentCount = document.querySelectorAll('.resource-card').length;
        const loadMore = 12;
        const toLoad = Math.min(loadMore, totalResources - currentCount);
        
        if (currentCount >= totalResources) {
            const btn = document.getElementById('loadMoreBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-check"></i> All loaded';
            }
            return;
        }
        
        const btn = document.getElementById('loadMoreBtn');
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
        btn.disabled = true;
        
        setTimeout(() => {
            const grid = document.getElementById('resourceGrid');
            const start = currentCount;
            const end = start + toLoad;
            const newResources = allResources.slice(start, end);
            
            newResources.forEach(resource => {
                const isNew = (Date.now() - new Date(resource.created_at || Date.now()).getTime()) < 7 * 24 * 60 * 60 * 1000;
                const isFeatured = resource.is_featured == 1;
                const filePath = resource.file_path || '';
                const fileExt = filePath.split('.').pop().toLowerCase();
                const fileSize = resource.file_size || 0;
                const isVideo = (resource.type || '').toLowerCase() == 'video' || ['mp4', 'webm', 'ogg', 'mov', 'avi'].includes(fileExt);
                const isLink = (resource.type || '').toLowerCase() == 'link';
                const isFavorited = favoritesList.includes(resource.id);
                const form = resource.form || '';
                const resourceType = (resource.type || '').toLowerCase();
                const isTextbook = resourceType === 'textbook' || (resource.title && resource.title.toLowerCase().includes('textbook'));
                const isPastPaper = resourceType === 'past_paper' || (resource.title && resource.title.toLowerCase().includes('past paper'));
                
                let icon = 'fa-file-alt';
                let cardColor = '#607d8b';
                
                if (resource.type === 'past_paper' || fileExt === 'pdf') {
                    icon = 'fa-file-pdf';
                    cardColor = '#DA121A';
                } else if (isVideo) {
                    icon = 'fa-video';
                    cardColor = '#078930';
                } else if (isTextbook) {
                    icon = 'fa-book';
                    cardColor = '#8B4513';
                } else if (isLink) {
                    icon = 'fa-link';
                    cardColor = '#FCDD09';
                } else if (['doc', 'docx'].includes(fileExt)) {
                    icon = 'fa-file-word';
                    cardColor = '#0F47AF';
                }
                
                const fileUrl = getFileUrl(resource.file_path);
                
                const card = document.createElement('div');
                card.className = 'resource-card';
                card.style.borderLeftColor = cardColor;
                card.innerHTML = `
                    <div class="resource-icon"><i class="fas ${icon}" style="color: ${cardColor};"></i></div>
                    <div class="resource-title">
                        ${escapeHtml(resource.title || 'Untitled')}
                        <span class="type-badge">${(fileExt || (resource.type || 'DOC')).toUpperCase()}</span>
                        ${isFeatured ? '<span class="featured-badge"><i class="fas fa-star"></i> Featured</span>' : ''}
                        ${isNew ? '<span class="new-badge">NEW</span>' : ''}
                        ${form ? `<span class="type-badge" style="background: var(--primary); color: white;">${escapeHtml(form)}</span>` : ''}
                    </div>
                    <div class="resource-meta">
                        <span><i class="fas fa-book"></i> ${escapeHtml(resource.subject || 'General')}</span>
                        ${resource.year ? `<span><i class="far fa-calendar"></i> ${escapeHtml(resource.year)}</span>` : ''}
                        ${!isLink && fileSize > 0 ? `<span><i class="fas fa-weight-hanging"></i> ${formatFileSizeLocal(fileSize)}</span>` : ''}
                        <span><i class="fas fa-download"></i> ${resource.download_count || 0}</span>
                        <span><i class="fas fa-eye"></i> ${resource.view_count || 0}</span>
                    </div>
                    ${resource.description ? `<div style="color: var(--text-soft); font-size: 0.8rem; margin: 8px 0;">${escapeHtml(resource.description.substring(0, 80))}${resource.description.length > 80 ? '...' : ''}</div>` : ''}
                    <div class="button-group">
                        ${isLink ? 
                            `<button class="btn btn-link" onclick="openLink('${escapeHtml(resource.file_path || '#')}', ${resource.id})">
                                <i class="fas fa-external-link-alt"></i> Visit
                            </button>` :
                            `<button class="btn btn-download" onclick="downloadResource(${resource.id}, '${resource.type || 'document'}', '${escapeJs(resource.title || '')}', '${fileExt}')">
                                <i class="fas fa-download"></i> Download
                            </button>
                            <button class="btn-favorite ${isFavorited ? 'active' : ''}" onclick="toggleFavorite(${resource.id}, this)">
                                <i class="${isFavorited ? 'fas' : 'far'} fa-star"></i> Favorite
                            </button>
                            ${isTextbook ? 
                                `<a href="AI_assistant.php?resource_id=${resource.id}&type=textbook&title=${encodeURIComponent(resource.title || '')}" class="btn btn-ai">
                                    <i class="fas fa-robot"></i> AI Summary
                                </a>` :
                                isPastPaper ?
                                `<a href="AI_assistant.php?resource_id=${resource.id}&type=pastpaper&title=${encodeURIComponent(resource.title || '')}" class="btn btn-ai">
                                    <i class="fas fa-graduation-cap"></i> AI Help
                                </a>` :
                                isVideo ?
                                `<button class="btn btn-watch" onclick="watchVideo('${fileUrl}', ${resource.id})">
                                    <i class="fas fa-play"></i> Watch
                                </button>` :
                                `<button class="btn btn-view" onclick="viewResource('${fileUrl}', '${escapeJs(resource.title || '')}', ${resource.id})">
                                    <i class="fas fa-eye"></i> View
                                </button>`
                            }
                            <a href="/student/ai/practice.php?subject=${encodeURIComponent(resource.subject || 'Mathematics')}&topic=${encodeURIComponent(resource.title || '')}" class="btn btn-practice" style="flex: 0.5;">
                                <i class="fas fa-brain"></i>
                            </a>`
                        }
                    </div>
                `;
                grid.appendChild(card);
            });
            
            loadedCount = end;
            if (loadedCount >= totalResources) {
                btn.innerHTML = '<i class="fas fa-check"></i> All loaded';
                btn.disabled = true;
            } else {
                btn.innerHTML = '<i class="fas fa-chevron-down"></i> Load More (' + (totalResources - loadedCount) + ' remaining)';
                btn.disabled = false;
            }
        }, 50);
    }
    
    function formatFileSizeLocal(bytes) {
        if (bytes === 0) return '0 B';
        const k = 1024;
        const sizes = ['B', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }
    
    function getFileUrl(filePath) {
        if (!filePath) return '#';
        let path = filePath.replace(/\/School\//g, '/').replace(/\/\//g, '/');
        if (path.startsWith('http://') || path.startsWith('https://')) return path;
        if (path.startsWith('/uploads/') || path.startsWith('/assets/')) return path;
        if (path.startsWith('uploads/')) return '/' + path;
        return '/' + path.replace(/^\//, '');
    }
    
    function showToast(message, type = 'success') {
        let toast = document.querySelector('.toast-message');
        if (toast) toast.remove();
        
        toast = document.createElement('div');
        toast.className = 'toast-message';
        if (type === 'error') {
            toast.style.background = '#dc2626';
        } else if (type === 'info') {
            toast.style.background = '#3b82f6';
        } else {
            toast.style.background = 'var(--gradient)';
        }
        toast.innerHTML = `<i class="fas ${type === 'error' ? 'fa-exclamation-circle' : (type === 'info' ? 'fa-info-circle' : 'fa-check-circle')}"></i> ${message}`;
        
        document.body.appendChild(toast);
        
        setTimeout(() => {
            toast.style.animation = 'slideUp 0.3s reverse';
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
    
    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    function escapeJs(str) {
        if (!str) return '';
        return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
    }
    
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeModal();
        }
    });
    
    document.getElementById('searchInput').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            performSearch();
        }
    });
</script>
</body>
</html>