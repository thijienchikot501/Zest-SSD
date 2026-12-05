<?php
// ==============================================
// /dashboards/university/dashboard.php
// COMPLETE DASHBOARD WITH FAVORITES, SAVED DOWNLOADS & AI ASSISTANT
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
    $_SESSION['login_error'] = "Please login to access your dashboard";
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

// Get user data
$userId = $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? $_SESSION['full_name'] ?? 'University Student';
$userEmail = $_SESSION['email'] ?? '';

// Get search parameters
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterType = isset($_GET['type']) ? trim($_GET['type']) : 'all';
$sortBy = isset($_GET['sort']) ? trim($_GET['sort']) : 'newest';

try {
    $pdo = getDBConnection();
    $pdo->query("SELECT 1");
} catch (Exception $e) {
    error_log("Database connection error: " . $e->getMessage());
    die("Database connection error. Please try again later.");
}

// ========== HANDLE FILE UPLOAD ==========
$uploadMessage = '';
$uploadError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_submit'])) {
    $uploadCourse = trim($_POST['course_name'] ?? '');
    $uploadUnitCode = trim($_POST['unit_code'] ?? '');
    $uploadUnitName = trim($_POST['unit_name'] ?? '');
    $uploadTitle = trim($_POST['upload_title'] ?? '');
    $uploadDescription = trim($_POST['upload_description'] ?? '');
    $uploadType = $_POST['upload_type'] ?? 'document';
    $youtubeUrl = trim($_POST['youtube_url'] ?? '');
    $isYoutube = !empty($youtubeUrl) ? 1 : 0;
    
    $errors = [];
    
    if (empty($uploadCourse)) $errors[] = "Course name is required";
    if (empty($uploadUnitCode)) $errors[] = "Unit code is required";
    if (empty($uploadTitle)) $errors[] = "Document title is required";
    
    $filePath = '';
    $fileSize = 0;
    $fileExtension = '';
    $youtubeEmbed = '';
    
    if ($isYoutube) {
        if (preg_match('/(?:youtube\\.com\\/watch\\?v=|youtu\\.be\\/)([a-zA-Z0-9_-]+)/', $youtubeUrl, $matches)) {
            $youtubeEmbed = 'https://www.youtube.com/embed/' . $matches[1];
        } else {
            $youtubeEmbed = $youtubeUrl;
        }
        $filePath = $youtubeUrl;
    } else if (isset($_FILES['upload_file']) && $_FILES['upload_file']['error'] == 0 && !empty($_FILES['upload_file']['name'])) {
        $allowedExtensions = ['pdf', 'doc', 'docx', 'txt', 'md', 'ppt', 'pptx', 'xls', 'xlsx', 'mp4', 'webm', 'jpg', 'png', 'jpeg', 'gif', 'zip'];
        $fileExt = strtolower(pathinfo($_FILES['upload_file']['name'], PATHINFO_EXTENSION));
        
        if (!in_array($fileExt, $allowedExtensions)) {
            $errors[] = "File type .$fileExt is not allowed.";
        } elseif ($_FILES['upload_file']['size'] > 100 * 1024 * 1024) {
            $errors[] = "File size must be less than 100MB";
        } else {
            $uploadDir = $_SERVER['DOCUMENT_ROOT'] . '/uploads/student_uploads/';
            if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
            
            $safeTitle = preg_replace('/[^a-zA-Z0-9]/', '_', $uploadTitle);
            $safeCourse = preg_replace('/[^a-zA-Z0-9]/', '_', $uploadCourse);
            $fileName = time() . '_' . $userId . '_' . $safeCourse . '_' . $safeTitle . '.' . $fileExt;
            $filePath = '/uploads/student_uploads/' . $fileName;
            $fullPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['upload_file']['tmp_name'], $fullPath)) {
                $fileSize = $_FILES['upload_file']['size'];
                $fileExtension = $fileExt;
            } else {
                $errors[] = "Failed to upload file.";
            }
        }
    } else {
        $errors[] = "Please either upload a file or provide a YouTube URL";
    }
    
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO student_uploads (
                    student_id, course_name, unit_code, unit_name,
                    title, description, resource_type, file_path, file_size, file_extension,
                    youtube_url, youtube_embed, is_youtube, status, created_at, view_count, download_count
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', NOW(), 0, 0)
            ");
            
            $result = $stmt->execute([
                $userId, $uploadCourse, $uploadUnitCode, $uploadUnitName,
                $uploadTitle, $uploadDescription, $uploadType, $filePath, $fileSize, $fileExtension,
                $isYoutube ? $youtubeUrl : null, $isYoutube ? ($youtubeEmbed ?? $youtubeUrl) : null, $isYoutube
            ]);
            
            if ($result) {
                $uploadMessage = "✅ Document uploaded successfully!";
                header("Location: dashboard.php?upload_success=1");
                exit();
            } else {
                $uploadError = "Failed to save to database.";
            }
        } catch (Exception $e) {
            $uploadError = "Database error: " . $e->getMessage();
        }
    } else {
        $uploadError = implode("<br>", $errors);
    }
}

// Get user profile
$streak = 0;
$profilePicture = '';
$userCourse = '';
$userUniversity = '';
$fullName = '';

try {
    $stmt = $pdo->prepare("SELECT profile_picture, streak, full_name, course_name, custom_university, email FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($userData) {
        $profilePicture = $userData['profile_picture'] ?? '';
        $streak = $userData['streak'] ?? 0;
        $userCourse = $userData['course_name'] ?? '';
        $userUniversity = $userData['custom_university'] ?? '';
        $fullName = $userData['full_name'] ?? '';
        $userEmail = $userData['email'] ?? $userEmail;
        if (!empty($userData['full_name'])) $userName = $userData['full_name'];
    }
} catch (Exception $e) {
    error_log("Error fetching user data: " . $e->getMessage());
}

$nameParts = explode(' ', $userName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$firstName = explode(' ', $userName)[0];

// Helper functions for favorites and saved downloads
function isFavorite($resourceId, $userId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT id FROM user_favorites WHERE user_id = ? AND resource_id = ?");
        $stmt->execute([$userId, $resourceId]);
        return $stmt->fetch() ? true : false;
    } catch (Exception $e) {
        return false;
    }
}

function isSaved($resourceId, $userId) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT id FROM saved_downloads WHERE user_id = ? AND resource_id = ?");
        $stmt->execute([$userId, $resourceId]);
        return $stmt->fetch() ? true : false;
    } catch (Exception $e) {
        return false;
    }
}

// ========== ENHANCED SEARCH FUNCTION ==========
$resources = [];
$searchResultsCount = 0;
$allResourcesCount = 0;
$searchError = '';

try {
    $testSql = "SELECT COUNT(*) as total FROM student_uploads WHERE status = 'approved'";
    $testStmt = $pdo->prepare($testSql);
    $testStmt->execute();
    $allResourcesCount = $testStmt->fetch(PDO::FETCH_ASSOC)['total'];
    
    $sql = "SELECT * FROM student_uploads WHERE status = 'approved'";
    $params = [];
    
    if (!empty($searchQuery)) {
        $sql .= " AND (
            LOWER(title) LIKE LOWER(:search1)
            OR LOWER(unit_code) LIKE LOWER(:search2)
            OR LOWER(course_name) LIKE LOWER(:search3)
            OR LOWER(unit_name) LIKE LOWER(:search4)
            OR LOWER(description) LIKE LOWER(:search5)
        )";
        
        $searchParam = "%{$searchQuery}%";
        $params[':search1'] = $searchParam;
        $params[':search2'] = $searchParam;
        $params[':search3'] = $searchParam;
        $params[':search4'] = $searchParam;
        $params[':search5'] = $searchParam;
    }
    
    if ($filterType !== 'all') {
        if ($filterType === 'youtube') {
            $sql .= " AND is_youtube = 1";
        } else {
            $sql .= " AND resource_type = :type";
            $params[':type'] = $filterType;
        }
    }
    
    switch ($sortBy) {
        case 'oldest':
            $sql .= " ORDER BY created_at ASC";
            break;
        case 'popular':
            $sql .= " ORDER BY download_count DESC, view_count DESC";
            break;
        case 'title_asc':
            $sql .= " ORDER BY title ASC";
            break;
        case 'title_desc':
            $sql .= " ORDER BY title DESC";
            break;
        default:
            $sql .= " ORDER BY created_at DESC";
    }
    
    $stmt = $pdo->prepare($sql);
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    
    if ($stmt->execute()) {
        $resources = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $searchResultsCount = count($resources);
    } else {
        $searchError = "Failed to execute search query";
    }
    
} catch (PDOException $e) {
    $searchError = "Database error: " . $e->getMessage();
    error_log("Search error: " . $e->getMessage());
    $resources = [];
}

// Get user's own uploads
$myUploads = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM student_uploads WHERE student_id = ? AND status = 'approved' ORDER BY created_at DESC LIMIT 5");
    $stmt->execute([$userId]);
    $myUploads = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching my uploads: " . $e->getMessage());
}

// Get all unique courses for filter
$allCourses = [];
try {
    $stmt = $pdo->prepare("SELECT DISTINCT course_name FROM student_uploads WHERE status = 'approved' AND course_name IS NOT NULL AND course_name != '' ORDER BY course_name");
    $stmt->execute();
    $allCourses = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error fetching courses: " . $e->getMessage());
}

// Helper functions
function getFileUrl($filePath, $isYoutube = false) {
    if ($isYoutube) return $filePath;
    if (empty($filePath)) return '#';
    if (strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) return $filePath;
    if (strpos($filePath, '/uploads/') === 0) return $filePath;
    return '/' . ltrim($filePath, '/');
}

function getResourceIcon($type, $fileExt = '', $isYoutube = false) {
    if ($isYoutube) return 'fab fa-youtube';
    $type = strtolower($type ?? '');
    $fileExt = strtolower($fileExt ?? '');
    
    if ($type === 'video' || in_array($fileExt, ['mp4', 'webm', 'mov'])) return 'fas fa-video';
    if ($type === 'past_paper') return 'fas fa-file-pdf';
    if ($type === 'assignment') return 'fas fa-tasks';
    if ($type === 'textbook') return 'fas fa-book';
    if ($type === 'note') return 'fas fa-sticky-note';
    if (in_array($fileExt, ['pdf'])) return 'fas fa-file-pdf';
    if (in_array($fileExt, ['doc', 'docx'])) return 'fas fa-file-word';
    if (in_array($fileExt, ['xls', 'xlsx'])) return 'fas fa-file-excel';
    if (in_array($fileExt, ['jpg', 'png', 'jpeg', 'gif'])) return 'fas fa-image';
    return 'fas fa-file-alt';
}

function getResourceColor($type, $fileExt = '', $isYoutube = false) {
    if ($isYoutube) return '#FF0000';
    $type = strtolower($type ?? '');
    if ($type === 'video') return '#078930';
    if ($type === 'past_paper') return '#DA121A';
    if ($type === 'assignment') return '#e67e22';
    if ($type === 'textbook') return '#8B4513';
    if ($type === 'note') return '#0F47AF';
    return '#607d8b';
}

function formatFileSize($bytes) {
    if ($bytes == 0) return 'Unknown';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes, 1024));
    return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
}

function highlightSearchTerm($text, $searchTerm) {
    if (empty($searchTerm) || empty($text)) {
        return htmlspecialchars($text);
    }
    return preg_replace('/(' . preg_quote($searchTerm, '/') . ')/i', '<span class="highlight">$1</span>', htmlspecialchars($text));
}

$motivationalQuotes = [
    "🔍 Search by course name, unit code, or document title!",
    "📚 Share your study materials and help fellow students!",
    "💡 Every document you share helps someone learn!",
    "🎓 Your notes could be someone's exam success key!",
    "📖 Knowledge shared is knowledge multiplied!"
];
$randomQuote = $motivationalQuotes[array_rand($motivationalQuotes)];

// Clear hardcoded test data
try {
    $hardcodedTitles = [
        'Python Programming Notes',
        'Data Structures Lecture Slides', 
        'Python Programming Complete Notes',
        'Data Structures Lecture Slides Management Principles Past Paper 2023',
        'Management Past Paper 2024',
        'Anatomy Study Guide',
        'Nursing Procedures Handbook'
    ];
    
    $placeholders = implode(',', array_fill(0, count($hardcodedTitles), '?'));
    $stmt = $pdo->prepare("DELETE FROM student_uploads WHERE title IN ($placeholders)");
    $stmt->execute($hardcodedTitles);
} catch (Exception $e) {
    error_log("Cleanup error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Dashboard - Search & Share Documents</title>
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
        
        .container { max-width: 1400px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        @media (max-width: 768px) {
            .header-content { flex-direction: column; }
            .search-bar { width: 100%; max-width: none; order: 3; margin-top: 10px; }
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
        
        .search-section {
            flex: 1;
            max-width: 650px;
        }
        
        .search-bar {
            display: flex;
            background: white;
            border-radius: 50px;
            padding: 4px 4px 4px 20px;
            border: 2px solid var(--border);
            box-shadow: var(--shadow);
            position: relative;
        }
        
        .search-bar input {
            flex: 1;
            border: none;
            background: transparent;
            padding: 12px 0;
            outline: none;
            font-size: 0.95rem;
        }
        
        .search-bar input::placeholder {
            color: #94a3b8;
        }
        
        .search-bar button {
            background: var(--gradient);
            color: white;
            border: none;
            padding: 8px 24px;
            border-radius: 40px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }
        
        .search-bar button:hover { transform: scale(1.02); }
        
        .upload-btn {
            background: linear-gradient(135deg, #8B5CF6, #3B82F6);
            color: white;
            border: none;
            border-radius: 40px;
            padding: 10px 24px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: transform 0.2s;
        }
        
        .upload-btn:hover { transform: translateY(-2px); }
        
        /* AI Assistant Button */
        .ai-assistant-btn {
            background: linear-gradient(135deg, #8B5CF6 0%, #3B82F6 100%);
            color: white;
            border: none;
            border-radius: 40px;
            padding: 10px 20px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 2px 8px rgba(59,130,246,0.3);
        }
        
        .ai-assistant-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(59,130,246,0.4);
        }
        
        /* Dropdown Styles */
        .user-menu {
            position: relative;
            display: inline-block;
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
            overflow: hidden;
        }
        
        .avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .dropdown-menu {
            display: none;
            position: absolute;
            right: 0;
            top: 50px;
            background: white;
            min-width: 220px;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            z-index: 1000;
            overflow: hidden;
            animation: fadeInDown 0.3s ease;
        }
        
        .dropdown-menu.active {
            display: block;
        }
        
        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .dropdown-header {
            padding: 15px;
            background: var(--gradient);
            color: white;
            text-align: center;
        }
        
        .dropdown-header .user-name {
            font-weight: 700;
            margin-bottom: 5px;
        }
        
        .dropdown-header .user-email {
            font-size: 0.75rem;
            opacity: 0.9;
        }
        
        .dropdown-item {
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--text-soft);
            text-decoration: none;
            transition: all 0.2s;
            border: none;
            background: none;
            width: 100%;
            text-align: left;
            cursor: pointer;
            font-size: 0.9rem;
        }
        
        .dropdown-item:hover {
            background: var(--bg-light);
            color: var(--primary);
        }
        
        .dropdown-item i {
            width: 20px;
            color: var(--primary);
        }
        
        .dropdown-divider {
            height: 1px;
            background: var(--border);
            margin: 5px 0;
        }
        
        .welcome-banner {
            background: var(--gradient);
            border-radius: 20px;
            padding: 30px;
            margin: 24px 0;
            color: white;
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
        
        .user-info-card {
            background: rgba(255,255,255,0.15);
            border-radius: 12px;
            padding: 12px 20px;
            margin-top: 15px;
            display: inline-block;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin: 24px 0;
        }
        
        @media (max-width: 640px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            box-shadow: var(--shadow);
            cursor: pointer;
            transition: transform 0.2s;
        }
        
        .stat-card:hover { transform: translateY(-4px); }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 16px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            color: white;
        }
        
        .stat-number { font-size: 1.8rem; font-weight: 700; color: var(--primary); }
        .stat-label { color: var(--text-soft); font-size: 0.8rem; }
        
        .filter-tabs {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 20px 0;
        }
        
        .filter-tab {
            padding: 8px 20px;
            border-radius: 40px;
            background: white;
            border: 1px solid var(--border);
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
        }
        
        .filter-tab:hover { border-color: var(--primary); color: var(--primary); }
        .filter-tab.active {
            background: var(--gradient);
            color: white;
            border-color: transparent;
        }
        
        .search-results-info {
            margin: 20px 0;
            padding: 12px 18px;
            background: white;
            border-radius: 12px;
            border-left: 4px solid var(--primary);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .sort-options {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .sort-btn {
            padding: 5px 12px;
            border-radius: 20px;
            background: var(--bg-light);
            cursor: pointer;
            font-size: 0.75rem;
            transition: all 0.2s;
        }
        
        .sort-btn:hover, .sort-btn.active {
            background: var(--primary);
            color: white;
        }
        
        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 24px;
            margin: 24px 0 40px;
        }
        
        @media (max-width: 480px) {
            .resource-grid { grid-template-columns: 1fr; }
        }
        
        .resource-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            border-left: 5px solid;
            transition: transform 0.2s;
            animation: fadeInUp 0.3s ease;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .resource-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); }
        
        .resource-icon { font-size: 2rem; margin-bottom: 12px; }
        .resource-title { font-weight: 700; font-size: 1.1rem; margin-bottom: 8px; line-height: 1.4; }
        
        .course-badge {
            display: inline-block;
            background: #e0e7ff;
            color: #4338ca;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-right: 8px;
            margin-bottom: 5px;
        }
        
        .unit-badge {
            display: inline-block;
            background: #fef3c7;
            color: #92400e;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            margin-right: 8px;
            margin-bottom: 5px;
        }
        
        .type-badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.65rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #475569;
        }
        
        .resource-meta {
            display: flex;
            gap: 15px;
            font-size: 0.7rem;
            color: var(--text-soft);
            margin: 12px 0;
            flex-wrap: wrap;
        }
        
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }
        
        .btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.75rem;
            transition: all 0.2s;
            min-width: 80px;
        }
        
        .btn-favorite {
            background: rgba(220, 38, 38, 0.1);
            color: #dc2626;
        }
        
        .btn-favorite:hover, .btn-favorite.active {
            background: #dc2626;
            color: white;
        }
        
        .btn-save {
            background: rgba(245, 158, 11, 0.1);
            color: #f59e0b;
        }
        
        .btn-save:hover, .btn-save.active {
            background: #f59e0b;
            color: white;
        }
        
        .btn-download { background: rgba(15,71,175,0.1); color: var(--primary); }
        .btn-download:hover { background: var(--primary); color: white; }
        .btn-view { background: rgba(7,137,48,0.1); color: var(--secondary); }
        .btn-view:hover { background: var(--secondary); color: white; }
        
        .popular-courses {
            background: white;
            border-radius: 20px;
            padding: 20px;
            margin: 20px 0;
        }
        
        .course-tag {
            display: inline-block;
            background: var(--bg-light);
            padding: 8px 16px;
            border-radius: 30px;
            margin: 5px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.85rem;
        }
        
        .course-tag:hover {
            background: var(--primary);
            color: white;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 20px;
        }
        
        .empty-state i { font-size: 4rem; color: #cbd5e1; margin-bottom: 20px; }
        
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
            max-width: 600px;
            max-height: 90vh;
            overflow-y: auto;
            animation: modalFadeIn 0.3s;
        }
        
        @keyframes modalFadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .modal-header {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .modal-header h3 { display: flex; align-items: center; gap: 10px; }
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: var(--text-soft);
        }
        
        .modal-body { padding: 24px; }
        
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid var(--border);
            border-radius: 12px;
            font-size: 0.9rem;
            font-family: inherit;
            transition: all 0.2s;
        }
        
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15,71,175,0.1);
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }
        
        @media (max-width: 640px) {
            .form-row { grid-template-columns: 1fr; }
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
        
        .info-note {
            background: #e0e7ff;
            padding: 8px 12px;
            border-radius: 8px;
            font-size: 0.7rem;
            margin-top: 8px;
            color: #4338ca;
        }
        
        .highlight {
            background-color: #fef3c7;
            font-weight: bold;
            padding: 0 2px;
            border-radius: 3px;
        }
        
        /* Document Viewer Styles */
        .document-viewer {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.95);
            z-index: 10000;
            display: none;
            flex-direction: column;
        }
        
        .document-viewer.active {
            display: flex;
        }
        
        .viewer-header {
            background: #1a1a1a;
            color: white;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #333;
        }
        
        .viewer-title {
            font-size: 1rem;
            font-weight: 500;
            flex: 1;
        }
        
        .viewer-controls {
            display: flex;
            gap: 15px;
        }
        
        .viewer-controls button {
            background: none;
            border: none;
            color: white;
            cursor: pointer;
            font-size: 1.2rem;
            padding: 5px 10px;
            transition: all 0.2s;
        }
        
        .viewer-controls button:hover {
            background: rgba(255,255,255,0.1);
            border-radius: 5px;
        }
        
        .viewer-content {
            flex: 1;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
            overflow: auto;
        }
        
        .viewer-content iframe,
        .viewer-content embed,
        .viewer-content video,
        .viewer-content img {
            max-width: 100%;
            max-height: 100%;
            background: white;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
        }
        
        .viewer-content embed {
            width: 100%;
            height: 100%;
            min-height: 600px;
        }
        
        .viewer-content iframe {
            width: 100%;
            height: 100%;
            border: none;
        }
        
        @media (max-width: 768px) {
            .viewer-content embed {
                min-height: 400px;
            }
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
        
        <div class="search-section">
            <div class="search-bar">
                <input type="text" id="searchInput" 
                       placeholder="🔍 Search by course name, unit code, or document title..." 
                       value="<?php echo htmlspecialchars($searchQuery); ?>" 
                       autocomplete="off">
                <button onclick="performSearch()"><i class="fas fa-search"></i> Search</button>
            </div>
        </div>
        
        <div class="user-menu" style="display: flex; align-items: center; gap: 15px;">
            <!-- AI Assistant Button -->
            <button class="ai-assistant-btn" onclick="openAIAssistant()">
                <i class="fas fa-robot"></i> 
                <span>AI Assistant</span>
            </button>
            
            <button class="upload-btn" onclick="openUploadModal()">
                <i class="fas fa-cloud-upload-alt"></i> Share Document
            </button>
            
            <div class="avatar" onclick="toggleDropdown()">
                <?php if ($profilePicture): ?>
                    <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile">
                <?php else: ?>
                    <?php echo $initials; ?>
                <?php endif; ?>
            </div>
            <div class="dropdown-menu" id="dropdownMenu">
                <div class="dropdown-header">
                    <div class="user-name"><?php echo htmlspecialchars($fullName ?: $userName); ?></div>
                    <div class="user-email"><?php echo htmlspecialchars($userEmail); ?></div>
                </div>
                <a href="profile.php" class="dropdown-item">
                    <i class="fas fa-user"></i> My Profile
                </a>
                <a href="favorites.php" class="dropdown-item">
                    <i class="fas fa-heart"></i> My Favorites
                </a>
                <a href="saved-downloads.php" class="dropdown-item">
                    <i class="fas fa-bookmark"></i> Saved Downloads
                </a>
                <a href="my-uploads.php" class="dropdown-item">
                    <i class="fas fa-cloud-upload-alt"></i> My Uploads
                </a>
                <div class="dropdown-divider"></div>
                <button onclick="openAIAssistant()" class="dropdown-item">
                    <i class="fas fa-robot"></i> AI Study Assistant
                </button>
                <a href="/logout.php" class="dropdown-item">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <?php if ($uploadMessage): ?>
    <div class="alert-success">
        <i class="fas fa-check-circle"></i> <?php echo $uploadMessage; ?>
    </div>
    <?php endif; ?>
    
    <?php if ($uploadError): ?>
    <div class="alert-error">
        <i class="fas fa-exclamation-circle"></i> <?php echo $uploadError; ?>
    </div>
    <?php endif; ?>
    
    <?php if ($searchError): ?>
    <div class="alert-error">
        <i class="fas fa-exclamation-triangle"></i> <?php echo $searchError; ?>
    </div>
    <?php endif; ?>
    
    <div class="welcome-banner">
        <h1>Welcome, <?php echo htmlspecialchars($firstName); ?>! 🎓</h1>
        <p><?php echo $randomQuote; ?></p>
        <div class="user-info-card">
            <i class="fas fa-university"></i> 
            <?php if (!empty($userUniversity)): ?>
                <?php echo htmlspecialchars($userUniversity); ?>
            <?php else: ?>
                University Student
            <?php endif; ?>
            <?php if (!empty($userCourse)): ?>
                | <i class="fas fa-book"></i> <?php echo htmlspecialchars($userCourse); ?>
            <?php endif; ?>
            | <i class="fas fa-fire"></i> <?php echo $streak; ?> day streak
        </div>
    </div>
    
    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card" onclick="showAllResources()">
            <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
            <div>
                <div class="stat-number"><?php echo $allResourcesCount; ?></div>
                <div class="stat-label">Available Documents</div>
            </div>
        </div>
        <div class="stat-card" onclick="window.location.href='my-uploads.php'">
            <div class="stat-icon"><i class="fas fa-cloud-upload-alt"></i></div>
            <div>
                <div class="stat-number"><?php echo count($myUploads); ?></div>
                <div class="stat-label">My Uploads</div>
            </div>
        </div>
        <div class="stat-card" onclick="openUploadModal()">
            <div class="stat-icon"><i class="fas fa-plus-circle"></i></div>
            <div>
                <div class="stat-number"><i class="fas fa-arrow-right"></i></div>
                <div class="stat-label">Share Document</div>
            </div>
        </div>
        <div class="stat-card" onclick="resetFilters()">
            <div class="stat-icon"><i class="fas fa-users"></i></div>
            <div>
                <div class="stat-number">Community</div>
                <div class="stat-label">Shared Resources</div>
            </div>
        </div>
    </div>
    
    <!-- Popular Courses Section - Dynamically from database -->
    <?php if (!empty($allCourses)): ?>
    <div class="popular-courses">
        <h3><i class="fas fa-chart-line"></i> Popular Courses</h3>
        <div style="margin-top: 15px;">
            <?php 
            $displayCourses = array_slice($allCourses, 0, 8);
            foreach ($displayCourses as $course): 
            ?>
                <span class="course-tag" onclick="quickSearch('<?php echo htmlspecialchars($course); ?>')">
                    <?php echo htmlspecialchars($course); ?>
                </span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Filter Tabs -->
    <div class="filter-tabs">
        <span class="filter-tab <?php echo $filterType == 'all' ? 'active' : ''; ?>" onclick="filterByType('all')">📚 All</span>
        <span class="filter-tab <?php echo $filterType == 'past_paper' ? 'active' : ''; ?>" onclick="filterByType('past_paper')">📋 Past Papers</span>
        <span class="filter-tab <?php echo $filterType == 'assignment' ? 'active' : ''; ?>" onclick="filterByType('assignment')">📊 Assignments</span>
        <span class="filter-tab <?php echo $filterType == 'note' ? 'active' : ''; ?>" onclick="filterByType('note')">📝 Notes</span>
        <span class="filter-tab <?php echo $filterType == 'textbook' ? 'active' : ''; ?>" onclick="filterByType('textbook')">📚 Textbooks</span>
        <span class="filter-tab <?php echo $filterType == 'video' ? 'active' : ''; ?>" onclick="filterByType('video')">🎥 Videos</span>
        <span class="filter-tab <?php echo $filterType == 'youtube' ? 'active' : ''; ?>" onclick="filterByType('youtube')">▶️ YouTube</span>
    </div>
    
    <!-- Search Results Info -->
    <?php if (!empty($searchQuery)): ?>
    <div class="search-results-info">
        <div>
            <i class="fas fa-search"></i> 
            Found <strong><?php echo $searchResultsCount; ?></strong> result(s) for "<strong><?php echo htmlspecialchars($searchQuery); ?></strong>"
        </div>
        <div class="sort-options">
            <span class="sort-btn <?php echo $sortBy == 'newest' ? 'active' : ''; ?>" onclick="changeSort('newest')">Newest</span>
            <span class="sort-btn <?php echo $sortBy == 'oldest' ? 'active' : ''; ?>" onclick="changeSort('oldest')">Oldest</span>
            <span class="sort-btn <?php echo $sortBy == 'popular' ? 'active' : ''; ?>" onclick="changeSort('popular')">Popular</span>
            <span class="sort-btn <?php echo $sortBy == 'title_asc' ? 'active' : ''; ?>" onclick="changeSort('title_asc')">A-Z</span>
        </div>
        <a href="dashboard.php" style="color: var(--primary); text-decoration: none;">Clear search <i class="fas fa-times"></i></a>
    </div>
    <?php endif; ?>
    
    <!-- Resources Grid -->
    <?php if (!empty($resources)): ?>
    <div class="resource-grid">
        <?php foreach ($resources as $resource): 
            $fileExt = strtolower(pathinfo($resource['file_path'] ?? '', PATHINFO_EXTENSION));
            $isYoutube = ($resource['is_youtube'] ?? 0) == 1;
            $icon = getResourceIcon($resource['resource_type'], $fileExt, $isYoutube);
            $color = getResourceColor($resource['resource_type'], $fileExt, $isYoutube);
            $fileUrl = getFileUrl($resource['file_path'] ?? '', $isYoutube);
            $isFav = isFavorite($resource['id'], $userId);
            $isSav = isSaved($resource['id'], $userId);
            
            $displayTitle = highlightSearchTerm($resource['title'], $searchQuery);
            $displayCourse = highlightSearchTerm($resource['course_name'], $searchQuery);
            $displayUnitCode = highlightSearchTerm($resource['unit_code'], $searchQuery);
        ?>
        <div class="resource-card" style="border-left-color: <?php echo $color; ?>">
            <div class="resource-icon"><i class="<?php echo $icon; ?>" style="color: <?php echo $color; ?>"></i></div>
            <div class="resource-title"><?php echo $displayTitle; ?></div>
            <div style="margin-bottom: 10px;">
                <span class="course-badge"><i class="fas fa-university"></i> <?php echo $displayCourse; ?></span>
                <?php if (!empty($resource['unit_code'])): ?>
                <span class="unit-badge"><i class="fas fa-code-branch"></i> <?php echo $displayUnitCode; ?></span>
                <?php endif; ?>
                <span class="type-badge"><?php echo strtoupper(str_replace('_', ' ', $resource['resource_type'])); ?></span>
            </div>
            <?php if (!empty($resource['description'])): ?>
            <div style="font-size: 0.8rem; color: var(--text-soft); margin: 8px 0;">
                <?php echo highlightSearchTerm(substr($resource['description'], 0, 100), $searchQuery); ?>...
            </div>
            <?php endif; ?>
            <div class="resource-meta">
                <span><i class="fas fa-download"></i> <?php echo $resource['download_count'] ?? 0; ?></span>
                <span><i class="fas fa-eye"></i> <?php echo $resource['view_count'] ?? 0; ?></span>
                <span><i class="far fa-calendar"></i> <?php echo date('M d, Y', strtotime($resource['created_at'])); ?></span>
                <?php if ($resource['file_size'] > 0): ?>
                <span><i class="fas fa-hdd"></i> <?php echo formatFileSize($resource['file_size']); ?></span>
                <?php endif; ?>
            </div>
            <div class="button-group">
                <button class="btn btn-favorite <?php echo $isFav ? 'active' : ''; ?>" 
                        onclick="toggleFavorite(<?php echo $resource['id']; ?>, this)">
                    <i class="fas fa-heart"></i> Favorite
                </button>
                <button class="btn btn-save <?php echo $isSav ? 'active' : ''; ?>" 
                        onclick="toggleSave(<?php echo $resource['id']; ?>, this)">
                    <i class="fas fa-bookmark"></i> Save
                </button>
                <button class="btn btn-download" onclick="downloadResource('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo addslashes($resource['title']); ?>', '<?php echo $fileExt; ?>', <?php echo $isYoutube ? 'true' : 'false'; ?>, <?php echo $resource['id']; ?>)">
                    <i class="fas <?php echo $isYoutube ? 'fa-play' : 'fa-download'; ?>"></i> <?php echo $isYoutube ? 'Watch' : 'Download'; ?>
                </button>
                <button class="btn btn-view" onclick="viewDocument('<?php echo htmlspecialchars($fileUrl); ?>', '<?php echo addslashes($resource['title']); ?>', '<?php echo $fileExt; ?>', <?php echo $isYoutube ? 'true' : 'false'; ?>, '<?php echo htmlspecialchars($resource['youtube_embed'] ?? ''); ?>', <?php echo $resource['id']; ?>)">
                    <i class="fas fa-eye"></i> Preview
                </button>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <i class="fas fa-file-alt"></i>
        <h3>No Documents Available</h3>
        <?php if (!empty($searchQuery)): ?>
            <p>No results found for "<strong><?php echo htmlspecialchars($searchQuery); ?></strong>"</p>
            <div class="no-results-suggestions">
                <strong><i class="fas fa-lightbulb"></i> Search Tips:</strong>
                <ul style="margin-top: 10px; margin-left: 20px; text-align: left;">
                    <li>Try using different keywords or shorter terms</li>
                    <li>Check for spelling variations</li>
                    <li>Try searching by course name only</li>
                    <li>Try searching by unit code (e.g., CS101)</li>
                </ul>
            </div>
        <?php else: ?>
            <p>No documents have been shared yet. Be the first to share educational resources with your peers!</p>
        <?php endif; ?>
        <button class="upload-btn" style="margin-top: 20px;" onclick="openUploadModal()">
            <i class="fas fa-cloud-upload-alt"></i> Share Your First Document
        </button>
    </div>
    <?php endif; ?>
</div>

<!-- Document Viewer Modal -->
<div id="documentViewer" class="document-viewer">
    <div class="viewer-header">
        <div class="viewer-title" id="viewerTitle">Document Viewer</div>
        <div class="viewer-controls">
            <button onclick="downloadCurrentDocument()" title="Download">
                <i class="fas fa-download"></i>
            </button>
            <button onclick="closeDocumentViewer()" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
    </div>
    <div class="viewer-content" id="viewerContent">
        <!-- Content will be loaded here -->
    </div>
</div>

<!-- Upload Modal -->
<div id="uploadModal" class="modal-overlay">
    <div class="modal-container">
        <div class="modal-header">
            <h3><i class="fas fa-cloud-upload-alt"></i> Share Educational Resource</h3>
            <button class="modal-close" onclick="closeUploadModal()">&times;</button>
        </div>
        <div class="modal-body">
            <form method="POST" enctype="multipart/form-data" id="uploadForm" action="">
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-university"></i> Course Name *</label>
                        <input type="text" name="course_name" required placeholder="e.g., Computer Science, Nursing, Business" value="<?php echo htmlspecialchars($_POST['course_name'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-code-branch"></i> Unit Code *</label>
                        <input type="text" name="unit_code" required placeholder="e.g., CS101, NURS201, BA101" value="<?php echo htmlspecialchars($_POST['unit_code'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-tag"></i> Unit Name (Optional)</label>
                    <input type="text" name="unit_name" placeholder="e.g., Introduction to Programming" value="<?php echo htmlspecialchars($_POST['unit_name'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-heading"></i> Document Title *</label>
                    <input type="text" name="upload_title" required placeholder="e.g., Complete Lecture Notes, Past Paper 2024" value="<?php echo htmlspecialchars($_POST['upload_title'] ?? ''); ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-file-alt"></i> Resource Type *</label>
                    <select name="upload_type" required>
                        <option value="document">📄 General Document</option>
                        <option value="note">📝 Study Notes</option>
                        <option value="past_paper">📋 Past Paper / Exam</option>
                        <option value="assignment">📊 Assignment / Project</option>
                        <option value="textbook">📚 Textbook / Reference</option>
                        <option value="video">🎥 Video Lecture</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fab fa-youtube"></i> OR YouTube URL (Optional)</label>
                    <input type="url" name="youtube_url" id="youtubeUrl" placeholder="https://www.youtube.com/watch?v=...">
                    <div class="info-note">Provide a YouTube link instead of uploading a file</div>
                </div>
                
                <div class="form-group" id="fileUploadGroup">
                    <label><i class="fas fa-file"></i> OR Upload File</label>
                    <input type="file" name="upload_file" id="uploadFile" accept=".pdf,.doc,.docx,.txt,.md,.ppt,.pptx,.xls,.xlsx,.mp4,.webm,.jpg,.png,.jpeg,.gif,.zip">
                    <small style="color: var(--text-soft); display: block; margin-top: 5px;">
                        Max size: 100MB. Supported: PDF, DOC, DOCX, PPT, XLS, MP4, Images, ZIP
                    </small>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-align-left"></i> Description (Optional)</label>
                    <textarea name="upload_description" rows="3" placeholder="Add a description to help others understand this resource..."><?php echo htmlspecialchars($_POST['upload_description'] ?? ''); ?></textarea>
                </div>
                
                <button type="submit" name="upload_submit" class="upload-btn" style="width: 100%; justify-content: center;">
                    <i class="fas fa-cloud-upload-alt"></i> Share Resource
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    let currentDocument = {
        url: '',
        title: '',
        fileExt: '',
        isYoutube: false
    };
    
    // ========== AI ASSISTANT FUNCTION ==========
    // This opens the university AI assistant page
    function openAIAssistant() {
        // Navigate to the university AI assistant page in the same directory
        window.location.href = 'AI_assistant.php';
    }
    
    // ========== SEARCH FUNCTIONS ==========
    function performSearch() {
        const searchTerm = document.getElementById('searchInput').value.trim();
        const url = new URL(window.location.href);
        
        if (searchTerm) {
            url.searchParams.set('search', searchTerm);
        } else {
            url.searchParams.delete('search');
        }
        
        const currentType = url.searchParams.get('type');
        if (currentType && currentType !== 'all') {
            url.searchParams.set('type', currentType);
        }
        
        window.location.href = url.toString();
    }
    
    function quickSearch(term) {
        document.getElementById('searchInput').value = term;
        performSearch();
    }
    
    function filterByType(type) {
        const url = new URL(window.location.href);
        const searchTerm = document.getElementById('searchInput')?.value || '';
        
        if (searchTerm) {
            url.searchParams.set('search', searchTerm);
        }
        
        if (type === 'all') {
            url.searchParams.delete('type');
        } else {
            url.searchParams.set('type', type);
        }
        
        const currentSort = url.searchParams.get('sort');
        if (currentSort) {
            url.searchParams.set('sort', currentSort);
        }
        
        window.location.href = url.toString();
    }
    
    function changeSort(sortBy) {
        const url = new URL(window.location.href);
        const searchTerm = document.getElementById('searchInput')?.value || '';
        const currentType = url.searchParams.get('type');
        
        if (searchTerm) {
            url.searchParams.set('search', searchTerm);
        }
        if (currentType && currentType !== 'all') {
            url.searchParams.set('type', currentType);
        }
        
        url.searchParams.set('sort', sortBy);
        window.location.href = url.toString();
    }
    
    function showAllResources() {
        window.location.href = 'dashboard.php';
    }
    
    function resetFilters() {
        window.location.href = 'dashboard.php';
    }
    
    // ========== MODAL FUNCTIONS ==========
    function openUploadModal() {
        document.getElementById('uploadModal').classList.add('active');
    }
    
    function closeUploadModal() {
        document.getElementById('uploadModal').classList.remove('active');
    }
    
    // ========== FAVORITE & SAVE FUNCTIONS ==========
    function toggleFavorite(resourceId, button) {
        fetch('favorite.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'resource_id=' + resourceId + '&action=toggle'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.added) {
                    button.classList.add('active');
                    showToast('Added to favorites! 💖');
                } else {
                    button.classList.remove('active');
                    showToast('Removed from favorites');
                }
            } else {
                showToast(data.error || 'Error', 'error');
            }
        })
        .catch(error => {
            showToast('Error toggling favorite', 'error');
        });
    }
    
    function toggleSave(resourceId, button) {
        fetch('save-download.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'resource_id=' + resourceId + '&action=toggle'
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.added) {
                    button.classList.add('active');
                    showToast('Saved for later! 📌');
                } else {
                    button.classList.remove('active');
                    showToast('Removed from saved');
                }
            } else {
                showToast(data.error || 'Error', 'error');
            }
        })
        .catch(error => {
            showToast('Error saving document', 'error');
        });
    }
    
    // ========== DROPDOWN FUNCTIONS ==========
    function toggleDropdown() {
        const dropdown = document.getElementById('dropdownMenu');
        dropdown.classList.toggle('active');
    }
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('dropdownMenu');
        const avatar = document.querySelector('.avatar');
        if (dropdown && avatar && !avatar.contains(event.target) && !dropdown.contains(event.target)) {
            dropdown.classList.remove('active');
        }
    });
    
    // ========== DOCUMENT FUNCTIONS ==========
    function downloadResource(fileUrl, title, fileExt, isYoutube, resourceId) {
        if (isYoutube) {
            window.open(fileUrl, '_blank');
            showToast('Opening YouTube video...');
            incrementViewCount(resourceId);
            return;
        }
        if (!fileUrl || fileUrl === '#') {
            showToast('File not available', 'error');
            return;
        }
        const a = document.createElement('a');
        a.href = fileUrl;
        a.download = title + (fileExt ? '.' + fileExt : '');
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        showToast('Download started: ' + title);
        incrementDownloadCount(resourceId);
    }
    
    function viewDocument(fileUrl, title, fileExt, isYoutube, youtubeEmbed, resourceId) {
        if (!fileUrl || fileUrl === '#') {
            showToast('No preview available', 'error');
            return;
        }
        
        currentDocument = {
            url: fileUrl,
            title: title,
            fileExt: fileExt,
            isYoutube: isYoutube,
            youtubeEmbed: youtubeEmbed,
            resourceId: resourceId
        };
        
        const viewer = document.getElementById('documentViewer');
        const viewerTitle = document.getElementById('viewerTitle');
        const viewerContent = document.getElementById('viewerContent');
        
        viewerTitle.textContent = title;
        viewerContent.innerHTML = '';
        
        if (isYoutube && youtubeEmbed) {
            const iframe = document.createElement('iframe');
            iframe.src = youtubeEmbed;
            iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture';
            iframe.allowFullscreen = true;
            viewerContent.appendChild(iframe);
        } else if (fileExt === 'pdf') {
            const embed = document.createElement('embed');
            embed.src = fileUrl;
            embed.type = 'application/pdf';
            embed.width = '100%';
            embed.height = '100%';
            viewerContent.appendChild(embed);
        } else if (fileExt === 'jpg' || fileExt === 'png' || fileExt === 'jpeg' || fileExt === 'gif' || fileExt === 'webp') {
            const img = document.createElement('img');
            img.src = fileUrl;
            img.alt = title;
            viewerContent.appendChild(img);
        } else if (fileExt === 'mp4' || fileExt === 'webm' || fileExt === 'mov') {
            const video = document.createElement('video');
            video.src = fileUrl;
            video.controls = true;
            video.autoplay = false;
            video.style.maxWidth = '100%';
            video.style.maxHeight = '100%';
            viewerContent.appendChild(video);
        } else if (fileExt === 'txt' || fileExt === 'md') {
            fetch(fileUrl)
                .then(response => response.text())
                .then(text => {
                    const pre = document.createElement('pre');
                    pre.textContent = text;
                    pre.style.background = 'white';
                    pre.style.padding = '20px';
                    pre.style.borderRadius = '8px';
                    pre.style.overflow = 'auto';
                    pre.style.maxHeight = '100%';
                    viewerContent.appendChild(pre);
                })
                .catch(error => {
                    viewerContent.innerHTML = '<div style="color: white; text-align: center;">Error loading text file. <a href="' + fileUrl + '" download>Download instead</a></div>';
                });
        } else if (fileExt === 'doc' || fileExt === 'docx') {
            const googleDocsUrl = 'https://docs.google.com/viewer?url=' + encodeURIComponent(window.location.origin + fileUrl) + '&embedded=true';
            const iframe = document.createElement('iframe');
            iframe.src = googleDocsUrl;
            iframe.width = '100%';
            iframe.height = '100%';
            viewerContent.appendChild(iframe);
        } else if (fileExt === 'ppt' || fileExt === 'pptx') {
            const googleDocsUrl = 'https://docs.google.com/viewer?url=' + encodeURIComponent(window.location.origin + fileUrl) + '&embedded=true';
            const iframe = document.createElement('iframe');
            iframe.src = googleDocsUrl;
            iframe.width = '100%';
            iframe.height = '100%';
            viewerContent.appendChild(iframe);
        } else {
            viewerContent.innerHTML = `
                <div style="text-align: center; color: white;">
                    <i class="fas fa-file-alt" style="font-size: 4rem; margin-bottom: 20px;"></i>
                    <p>Preview not available for this file type (${fileExt.toUpperCase()}).</p>
                    <button onclick="downloadCurrentDocument()" class="upload-btn" style="margin-top: 20px;">
                        <i class="fas fa-download"></i> Download File
                    </button>
                </div>
            `;
        }
        
        viewer.classList.add('active');
        incrementViewCount(resourceId);
    }
    
    function closeDocumentViewer() {
        const viewer = document.getElementById('documentViewer');
        viewer.classList.remove('active');
        const viewerContent = document.getElementById('viewerContent');
        viewerContent.innerHTML = '';
        currentDocument = {};
    }
    
    function downloadCurrentDocument() {
        if (currentDocument.url && currentDocument.url !== '#') {
            const a = document.createElement('a');
            a.href = currentDocument.url;
            a.download = currentDocument.title + (currentDocument.fileExt ? '.' + currentDocument.fileExt : '');
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            showToast('Download started: ' + currentDocument.title);
            if (currentDocument.resourceId) {
                incrementDownloadCount(currentDocument.resourceId);
            }
        }
    }
    
    // ========== UTILITY FUNCTIONS ==========
    function incrementViewCount(resourceId) {
        if (!resourceId) return;
        
        fetch('increment_view.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'resource_id=' + resourceId + '&type=view'
        }).catch(error => console.error('Error incrementing view count:', error));
    }
    
    function incrementDownloadCount(resourceId) {
        if (!resourceId) return;
        
        fetch('increment_view.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'resource_id=' + resourceId + '&type=download'
        }).catch(error => console.error('Error incrementing download count:', error));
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
    
    // ========== EVENT LISTENERS ==========
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            closeDocumentViewer();
            closeUploadModal();
        }
    });
    
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') performSearch();
        });
    }
    
    const youtubeUrlInput = document.getElementById('youtubeUrl');
    const fileInput = document.getElementById('uploadFile');
    
    if (youtubeUrlInput) {
        youtubeUrlInput.addEventListener('input', function() {
            if (this.value.trim() !== '') {
                fileInput.disabled = true;
                fileInput.style.opacity = '0.5';
                fileInput.required = false;
            } else {
                fileInput.disabled = false;
                fileInput.style.opacity = '1';
                fileInput.required = true;
            }
        });
    }
    
    const modal = document.getElementById('uploadModal');
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === this) closeUploadModal();
        });
    }
    
    const uploadForm = document.getElementById('uploadForm');
    if (uploadForm) {
        uploadForm.addEventListener('submit', function(e) {
            const youtubeUrl = document.getElementById('youtubeUrl')?.value.trim();
            const fileInputVal = document.getElementById('uploadFile')?.files.length;
            
            if (!youtubeUrl && (!fileInputVal || fileInputVal === 0)) {
                e.preventDefault();
                showToast('Please either provide a YouTube URL or upload a file', 'error');
                return false;
            }
            
            if (fileInputVal > 0) {
                const file = document.getElementById('uploadFile').files[0];
                const maxSize = 100 * 1024 * 1024;
                if (file.size > maxSize) {
                    e.preventDefault();
                    showToast('File size exceeds 100MB limit', 'error');
                    return false;
                }
            }
            
            showToast('Uploading resource...');
        });
    }
</script>
</body>
</html>