<?php
// Save as: /dashboards/teacher/dashboard.php
session_start();
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';

// Simple auth check
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

// Check if user is teacher
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header('Location: /index.php');
    exit();
}

// Check teacher status
$pdo = getDBConnection();
$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['teacher_name'] ?? $_SESSION['name'] ?? 'Teacher';

// Check if teacher is approved
try {
    $checkStmt = $pdo->prepare("SELECT status FROM users WHERE id = ? AND role = 'teacher'");
    $checkStmt->execute([$teacherId]);
    $teacherStatus = $checkStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($teacherStatus && $teacherStatus['status'] !== 'active') {
        session_destroy();
        header('Location: /login.php?error=account_pending');
        exit();
    }
} catch (Exception $e) {
    error_log("Teacher status check error: " . $e->getMessage());
}

// Get teacher's profile picture and details
$profilePicture = '';
$teacherEmail = '';
$teacherPhone = '';
$teacherBio = '';
$teacherInstitution = '';
$teacherRole = 'Teacher';

try {
    $stmt = $pdo->prepare("SELECT profile_picture, full_name, email, phone, bio FROM users WHERE id = ?");
    $stmt->execute([$teacherId]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($userData) {
        $teacherName = $userData['full_name'] ?? $teacherName;
        $profilePicture = $userData['profile_picture'] ?? '';
        $teacherEmail = $userData['email'] ?? '';
        $teacherPhone = $userData['phone'] ?? '';
        $teacherBio = $userData['bio'] ?? '';
    }
    
    // Get teacher details from teacher_details table
    $detailsStmt = $pdo->prepare("SELECT institution, role FROM teacher_details WHERE user_id = ?");
    $detailsStmt->execute([$teacherId]);
    $details = $detailsStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($details) {
        $teacherInstitution = $details['institution'] ?? '';
        $teacherRole = ucfirst(str_replace('_', ' ', $details['role'] ?? 'Teacher'));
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

// Function to get direct file URL
function getDirectFileUrl($filePath) {
    if (empty($filePath)) return '#';
    
    // Remove any /School references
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

$profilePictureUrl = getProfilePictureUrl($profilePicture);

// Get initials for avatar fallback
$nameParts = explode(' ', trim($teacherName));
$initials = '';
foreach ($nameParts as $part) {
    if (!empty($part)) {
        $initials .= strtoupper(substr($part, 0, 1));
    }
}
$initials = substr($initials, 0, 2);
if (empty($initials)) {
    $initials = 'T';
}

// Get all resources uploaded by this teacher
$primaryResources = [];
$secondaryResources = [];

try {
    $primaryStmt = $pdo->prepare("
        SELECT id, title, description, subject, type, file_path, file_size, 
               year, tags, is_featured, is_textbook, download_count, view_count, created_at,
               'primary8' as level
        FROM primary8_resources 
        WHERE teacher_id = ? 
        ORDER BY created_at DESC
    ");
    $primaryStmt->execute([$teacherId]);
    $primaryResources = $primaryStmt->fetchAll(PDO::FETCH_ASSOC);
    
    $secondaryStmt = $pdo->prepare("
        SELECT id, title, description, subject, type, file_path, file_size, 
               year, tags, is_featured, is_textbook, download_count, view_count, created_at,
               'secondary' as level
        FROM resources 
        WHERE teacher_id = ? AND education_level = 'secondary'
        ORDER BY created_at DESC
    ");
    $secondaryStmt->execute([$teacherId]);
    $secondaryResources = $secondaryStmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (Exception $e) {
    error_log("Error fetching resources: " . $e->getMessage());
}

// Calculate statistics
$totalResources = count($primaryResources) + count($secondaryResources);
$totalTextbooks = 0;
$totalPastPapers = 0;
$totalNotes = 0;
$totalHandouts = 0;
$totalSummaries = 0;
$totalDownloads = 0;
$totalViews = 0;

foreach ($primaryResources as $resource) {
    if ($resource['is_textbook']) $totalTextbooks++;
    if ($resource['type'] === 'past_paper') $totalPastPapers++;
    if ($resource['type'] === 'note') $totalNotes++;
    if ($resource['type'] === 'handout') $totalHandouts++;
    if ($resource['type'] === 'summary') $totalSummaries++;
    $totalDownloads += $resource['download_count'];
    $totalViews += $resource['view_count'];
}

foreach ($secondaryResources as $resource) {
    if ($resource['is_textbook']) $totalTextbooks++;
    if ($resource['type'] === 'past_paper') $totalPastPapers++;
    if ($resource['type'] === 'note') $totalNotes++;
    if ($resource['type'] === 'handout') $totalHandouts++;
    if ($resource['type'] === 'summary') $totalSummaries++;
    $totalDownloads += $resource['download_count'];
    $totalViews += $resource['view_count'];
}

// Recent activity query
$recentActivity = [];
$lastWeek = date('Y-m-d', strtotime('-7 days'));

try {
    $sql = "
        (SELECT 'primary8' as level, title, created_at, 'upload' as action, type, is_textbook
         FROM primary8_resources 
         WHERE teacher_id = ? AND DATE(created_at) >= ?
         LIMIT 5)
        UNION ALL
        (SELECT 'secondary' as level, title, created_at, 'upload' as action, type, is_textbook
         FROM resources 
         WHERE teacher_id = ? AND education_level = 'secondary' AND DATE(created_at) >= ?
         LIMIT 5)
        ORDER BY created_at DESC
        LIMIT 10
    ";
    
    $activityStmt = $pdo->prepare($sql);
    $activityStmt->execute([$teacherId, $lastWeek, $teacherId, $lastWeek]);
    $recentActivity = $activityStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Activity error: " . $e->getMessage());
}

// Function to get resource icon based on type
function getResourceIcon($type, $isTextbook = false) {
    if ($isTextbook) return 'fa-book';
    $type = strtolower($type);
    switch($type) {
        case 'past_paper':
        case 'past paper':
        case 'pastpaper':
        case 'pdf':
            return 'fa-file-pdf';
        case 'note':
        case 'notes':
            return 'fa-file-alt';
        case 'handout':
        case 'handouts':
            return 'fa-file-alt';
        case 'summary':
        case 'summaries':
            return 'fa-compress-alt';
        case 'video':
            return 'fa-video';
        case 'word':
        case 'doc':
        case 'docx':
            return 'fa-file-word';
        case 'excel':
        case 'xls':
        case 'xlsx':
            return 'fa-file-excel';
        case 'powerpoint':
        case 'ppt':
        case 'pptx':
            return 'fa-file-powerpoint';
        default:
            return 'fa-file';
    }
}

// Function to get resource color based on type
function getResourceColor($type, $isTextbook = false) {
    if ($isTextbook) return '#8B4513';
    $type = strtolower($type);
    switch($type) {
        case 'past_paper':
        case 'past paper':
        case 'pastpaper':
        case 'pdf':
            return '#c45d42';
        case 'note':
        case 'notes':
            return '#1f8a7c';
        case 'handout':
        case 'handouts':
            return '#8a6e9c';
        case 'summary':
        case 'summaries':
            return '#3a7eb0';
        case 'video':
            return '#7209b7';
        case 'word':
        case 'doc':
        case 'docx':
            return '#2b5797';
        case 'excel':
        case 'xls':
        case 'xlsx':
            return '#1e7145';
        case 'powerpoint':
        case 'ppt':
        case 'pptx':
            return '#d24726';
        default:
            return '#2a4b9c';
    }
}

// Function to format file size
function formatFileSize($bytes) {
    if ($bytes === 0 || $bytes === null) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// Subject icons mapping
$subjectIcons = [
    'Mathematics' => 'fa-calculator',
    'English' => 'fa-language',
    'Kiswahili' => 'fa-language',
    'Science' => 'fa-flask',
    'Social Studies' => 'fa-globe-africa',
    'CRE' => 'fa-church',
    'IRE' => 'fa-mosque',
    'Physics' => 'fa-atom',
    'Chemistry' => 'fa-flask',
    'Biology' => 'fa-dna',
    'History' => 'fa-landmark',
    'Geography' => 'fa-mountain',
    'Business Studies' => 'fa-briefcase',
    'Agriculture' => 'fa-seedling',
    'Computer Studies' => 'fa-laptop',
    'French' => 'fa-language',
    'German' => 'fa-language'
];

// Array of motivational quotes for teachers
$motivationalQuotes = [
    "Teaching is the profession that teaches all the other professions.",
    "A good teacher can inspire hope, ignite the imagination, and instill a love of learning.",
    "The art of teaching is the art of assisting discovery.",
    "Teaching kids to count is fine, but teaching them what counts is best.",
    "Your heart is slightly bigger than the average human heart, but that's because you're a teacher.",
    "Teachers have three loves: love of learning, love of learners, and the love of bringing the first two loves together.",
    "The influence of a good teacher can never be erased.",
    "Teaching is the greatest act of optimism.",
    "A teacher affects eternity; they can never tell where their influence stops.",
    "The best teachers teach from the heart, not from the book.",
    "You are shaping the future, one student at a time.",
    "Every resource you upload opens a door of opportunity for your students.",
    "Your dedication today creates the leaders of tomorrow.",
    "Teaching is not a job, it's a mission to transform lives.",
    "The seeds of knowledge you plant today will grow into tomorrow's innovations."
];

$todaysQuote = $motivationalQuotes[array_rand($motivationalQuotes)];

$hour = date('G');
if ($hour < 12) {
    $greeting = "Good Morning";
} elseif ($hour < 17) {
    $greeting = "Good Afternoon";
} else {
    $greeting = "Good Evening";
}

$milestone = "";
if ($totalResources >= 100) {
    $milestone = "🌟 Master Educator - Over 100 resources shared!";
} elseif ($totalResources >= 50) {
    $milestone = "🏆 Expert Teacher - 50+ resources uploaded!";
} elseif ($totalResources >= 25) {
    $milestone = "📚 Dedicated Educator - 25 resources and counting!";
} elseif ($totalResources >= 10) {
    $milestone = "⭐ Rising Star - 10 resources shared!";
} elseif ($totalResources > 0) {
    $milestone = "🌱 You've started your journey - keep growing!";
} else {
    $milestone = "🚀 Ready to start your teaching journey? Upload your first resource!";
}

// Function to increment view count
function incrementViewCount($db, $table, $id) {
    try {
        $stmt = $db->prepare("UPDATE $table SET view_count = view_count + 1 WHERE id = ?");
        $stmt->execute([$id]);
        return true;
    } catch (Exception $e) {
        error_log("Error incrementing view count: " . $e->getMessage());
        return false;
    }
}

// Function to get a random gradient for textbook covers
function getTextbookGradient($subject) {
    $gradients = [
        'linear-gradient(135deg, #667eea 0%, #764ba2 100%)',
        'linear-gradient(135deg, #f093fb 0%, #f5576c 100%)',
        'linear-gradient(135deg, #4facfe 0%, #00f2fe 100%)',
        'linear-gradient(135deg, #43e97b 0%, #38f9d7 100%)',
        'linear-gradient(135deg, #fa709a 0%, #fee140 100%)',
        'linear-gradient(135deg, #30cfd0 0%, #330867 100%)',
        'linear-gradient(135deg, #a8edea 0%, #fed6e3 100%)',
        'linear-gradient(135deg, #ff9a9e 0%, #fecfef 100%)',
        'linear-gradient(135deg, #f6d365 0%, #fda085 100%)',
        'linear-gradient(135deg, #84fab0 0%, #8fd3f4 100%)',
        'linear-gradient(135deg, #a1c4fd 0%, #c2e9fb 100%)',
        'linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%)',
    ];
    
    // Use subject to consistently get the same gradient for the same subject
    $index = abs(crc32($subject)) % count($gradients);
    return $gradients[$index];
}

// Function to get a pattern overlay for textbook covers
function getPatternOverlay($type = 'dots') {
    $patterns = [
        'dots' => 'radial-gradient(circle at 10px 10px, rgba(255,255,255,0.2) 2px, transparent 2px)',
        'lines' => 'repeating-linear-gradient(45deg, rgba(255,255,255,0.1) 0px, rgba(255,255,255,0.1) 2px, transparent 2px, transparent 10px)',
        'grid' => 'repeating-linear-gradient(0deg, rgba(255,255,255,0.1) 0px, rgba(255,255,255,0.1) 1px, transparent 1px, transparent 20px), repeating-linear-gradient(90deg, rgba(255,255,255,0.1) 0px, rgba(255,255,255,0.1) 1px, transparent 1px, transparent 20px)',
    ];
    
    return $patterns[$type] ?? $patterns['dots'];
}

// Function to get document cover based on type
function getDocumentCover($type, $subject) {
    $type = strtolower($type);
    
    $covers = [
        'pdf' => ['bg' => '#c45d42', 'icon' => 'fa-file-pdf', 'pattern' => 'lines'],
        'word' => ['bg' => '#2b5797', 'icon' => 'fa-file-word', 'pattern' => 'dots'],
        'doc' => ['bg' => '#2b5797', 'icon' => 'fa-file-word', 'pattern' => 'dots'],
        'docx' => ['bg' => '#2b5797', 'icon' => 'fa-file-word', 'pattern' => 'dots'],
        'excel' => ['bg' => '#1e7145', 'icon' => 'fa-file-excel', 'pattern' => 'grid'],
        'xls' => ['bg' => '#1e7145', 'icon' => 'fa-file-excel', 'pattern' => 'grid'],
        'xlsx' => ['bg' => '#1e7145', 'icon' => 'fa-file-excel', 'pattern' => 'grid'],
        'powerpoint' => ['bg' => '#d24726', 'icon' => 'fa-file-powerpoint', 'pattern' => 'lines'],
        'ppt' => ['bg' => '#d24726', 'icon' => 'fa-file-powerpoint', 'pattern' => 'lines'],
        'pptx' => ['bg' => '#d24726', 'icon' => 'fa-file-powerpoint', 'pattern' => 'lines'],
        'video' => ['bg' => '#7209b7', 'icon' => 'fa-video', 'pattern' => 'dots'],
        'mp4' => ['bg' => '#7209b7', 'icon' => 'fa-video', 'pattern' => 'dots'],
        'note' => ['bg' => '#1f8a7c', 'icon' => 'fa-file-alt', 'pattern' => 'lines'],
        'past_paper' => ['bg' => '#c45d42', 'icon' => 'fa-file-pdf', 'pattern' => 'grid'],
    ];
    
    foreach ($covers as $key => $cover) {
        if (strpos($type, $key) !== false) {
            return $cover;
        }
    }
    
    return ['bg' => '#607d8b', 'icon' => 'fa-file', 'pattern' => 'dots'];
}

// Function to generate table of contents for textbooks (simulated)
function generateTableOfContents($subject, $title) {
    $chapters = [
        'Mathematics' => ['Numbers and Operations', 'Algebra', 'Geometry', 'Trigonometry', 'Calculus', 'Statistics', 'Probability'],
        'English' => ['Grammar', 'Composition', 'Literature', 'Poetry', 'Drama', 'Vocabulary', 'Comprehension'],
        'Kiswahili' => ['Sarufi', 'Insha', 'Fasihi Simulizi', 'Ushairi', 'Tamthilia', 'Msamiati', 'Ufahamu'],
        'Science' => ['Scientific Method', 'Biology', 'Chemistry', 'Physics', 'Earth Science', 'Astronomy', 'Ecology'],
        'Physics' => ['Mechanics', 'Waves', 'Electricity', 'Magnetism', 'Thermodynamics', 'Optics', 'Modern Physics'],
        'Chemistry' => ['Atomic Structure', 'Chemical Bonds', 'Reactions', 'Organic Chemistry', 'Inorganic Chemistry', 'Analytical Chemistry', 'Biochemistry'],
        'Biology' => ['Cell Biology', 'Genetics', 'Evolution', 'Ecology', 'Human Anatomy', 'Plant Biology', 'Microbiology'],
        'History' => ['Ancient Civilizations', 'Medieval Period', 'Renaissance', 'Industrial Revolution', 'World Wars', 'Modern History', 'Local History'],
        'Geography' => ['Physical Geography', 'Human Geography', 'Maps', 'Climate', 'Population', 'Resources', 'Environmental Issues'],
        'CRE' => ['Old Testament', 'New Testament', 'Life of Jesus', 'Teachings', 'Prophets', 'Apostles', 'Christian Living'],
        'IRE' => ['Quran', 'Hadith', 'Prophets', 'Pillars of Islam', 'Islamic Law', 'History of Islam', 'Islamic Ethics']
    ];
    
    $defaultChapters = ['Chapter 1: Introduction', 'Chapter 2: Core Concepts', 'Chapter 3: Advanced Topics', 'Chapter 4: Applications', 'Chapter 5: Review', 'Chapter 6: Exercises', 'Chapter 7: Summary'];
    
    foreach ($chapters as $key => $chaps) {
        if (stripos($subject, $key) !== false) {
            return $chaps;
        }
    }
    
    return $defaultChapters;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD · Teacher Dashboard</title>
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
            --radius-lg: 32px;
            --text-dark: #0f172a;
            --text-soft: #5e6f8d;
            --surface: #ffffff;
            --bg-light: #f8fafd;
            --textbook: #8B4513;
            --past-paper: #c45d42;
            --note: #1f8a7c;
            --handout: #8a6e9c;
            --summary: #3a7eb0;
            --video: #7209b7;
            --pdf: #c45d42;
            --word: #2b5797;
            --excel: #1e7145;
            --powerpoint: #d24726;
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
            color: var(--text-dark);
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

        .dropdown-item.text-danger {
            color: var(--danger);
        }

        .dropdown-item.text-danger i {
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
            content: "📚";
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

        .welcome-text .quote {
            font-style: italic;
            font-size: 0.95rem;
            opacity: 0.9;
            border-left: 3px solid rgba(255,255,255,0.5);
            padding-left: 15px;
            margin-top: 10px;
        }

        .milestone-badge {
            background: rgba(255,255,255,0.2);
            padding: 8px 16px;
            border-radius: 40px;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 10px;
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

        .trend-up {
            color: var(--success);
        }

        .trend-down {
            color: var(--danger);
        }

        .level-tabs {
            display: flex;
            gap: 12px;
            margin: 32px 0 24px;
        }

        .level-tab {
            padding: 12px 30px;
            border-radius: 40px;
            background: white;
            border: 1px solid #e2e8f0;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }

        .level-tab:hover {
            border-color: var(--primary);
            color: var(--primary);
        }

        .level-tab.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 24px;
            margin-bottom: 40px;
        }

        .resource-card {
            background: var(--surface);
            border-radius: var(--radius-card);
            box-shadow: var(--shadow);
            transition: all 0.3s ease;
            overflow: hidden;
            position: relative;
        }

        .resource-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        /* Textbook Cover Styles */
        .textbook-cover {
            height: 200px;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            padding: 20px;
            color: white;
            border-radius: var(--radius-card) var(--radius-card) 0 0;
            background-size: cover;
            background-position: center;
        }

        .textbook-cover::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.3);
            z-index: 1;
        }

        .textbook-pattern {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-size: 20px 20px;
            opacity: 0.2;
            z-index: 2;
        }

        .textbook-subject {
            position: relative;
            z-index: 3;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.9;
            margin-bottom: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .textbook-subject i {
            font-size: 1rem;
        }

        .textbook-title {
            position: relative;
            z-index: 3;
            font-size: 1.3rem;
            font-weight: 700;
            line-height: 1.3;
            margin-bottom: 8px;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.3);
        }

        .textbook-year {
            position: relative;
            z-index: 3;
            font-size: 0.9rem;
            opacity: 0.9;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .textbook-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            z-index: 4;
            background: rgba(255,255,255,0.2);
            backdrop-filter: blur(5px);
            padding: 5px 12px;
            border-radius: 30px;
            font-size: 0.7rem;
            font-weight: 600;
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
        }

        /* Document Cover Styles */
        .document-cover {
            height: 150px;
            position: relative;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: var(--radius-card) var(--radius-card) 0 0;
        }

        .document-cover-content {
            text-align: center;
            color: white;
            z-index: 3;
            position: relative;
        }

        .document-cover-content i {
            font-size: 3rem;
            margin-bottom: 10px;
            filter: drop-shadow(2px 4px 6px rgba(0,0,0,0.2));
        }

        .document-cover-content .document-type {
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.9;
        }

        .document-cover::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.2);
            z-index: 1;
        }

        .document-pattern {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-size: 20px 20px;
            opacity: 0.2;
            z-index: 2;
        }

        .resource-content {
            padding: 20px;
        }

        .resource-title {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 8px;
        }

        .resource-subject {
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--text-soft);
            font-size: 0.9rem;
            margin-bottom: 12px;
        }

        .resource-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            color: var(--text-soft);
            font-size: 0.85rem;
            margin: 16px 0;
            padding: 12px 0;
            border-top: 1px solid #eef2f6;
            border-bottom: 1px solid #eef2f6;
        }

        .resource-meta span {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .tags-container {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-bottom: 16px;
        }

        .tag {
            background: #eef2f6;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
        }

        .resource-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .resource-stats {
            display: flex;
            gap: 16px;
            font-size: 0.85rem;
            color: var(--text-soft);
        }

        .resource-actions {
            display: flex;
            gap: 8px;
        }

        .btn-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            border: none;
            background: #f0f0f0;
            color: var(--text-soft);
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
        }

        .btn-icon:hover {
            background: var(--gradient);
            color: white;
            transform: scale(1.1);
        }

        /* Table of Contents Styles */
        .toc-container {
            background: var(--surface);
            border-radius: 16px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid #eef2f6;
        }

        .toc-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
        }

        .toc-list {
            list-style: none;
        }

        .toc-item {
            padding: 10px 0;
            border-bottom: 1px solid #eef2f6;
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .toc-item:hover {
            color: var(--primary);
            padding-left: 10px;
        }

        .toc-item:last-child {
            border-bottom: none;
        }

        .toc-item i {
            color: var(--primary);
            font-size: 0.9rem;
            width: 20px;
        }

        .toc-item .chapter-number {
            color: var(--text-soft);
            font-size: 0.85rem;
            min-width: 30px;
        }

        .toc-item .chapter-title {
            flex: 1;
        }

        .toc-item .page-number {
            color: var(--text-soft);
            font-size: 0.85rem;
        }

        /* Modal styles for resource viewer */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.95);
            z-index: 10000;
            justify-content: center;
            align-items: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            width: 95%;
            max-width: 1400px;
            height: 95vh;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            box-shadow: 0 25px 50px rgba(0,0,0,0.5);
        }

        .modal-header {
            padding: 16px 24px;
            background: var(--gradient);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-header h3 {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 1.2rem;
            max-width: 80%;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .modal-close {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            font-size: 1.2rem;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            flex: 1;
            overflow: auto;
            padding: 24px;
            background: #f8fafd;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            min-height: 500px;
        }

        /* Document Viewer Styles */
        .document-viewer-container {
            width: 100%;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            background: white;
            border-radius: 12px;
            box-shadow: var(--shadow);
            overflow: hidden;
        }

        .document-viewer-toolbar {
            width: 100%;
            padding: 16px 20px;
            background: #f8fafd;
            border-bottom: 1px solid #eef2f6;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            justify-content: center;
        }

        .document-viewer-toolbar .btn {
            padding: 10px 20px;
            border-radius: 30px;
            border: none;
            background: var(--primary);
            color: white;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .document-viewer-toolbar .btn:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .document-viewer-toolbar .btn-secondary {
            background: #e2e8f0;
            color: var(--text-dark);
        }

        .document-viewer-toolbar .btn-secondary:hover {
            background: #cbd5e1;
        }

        .document-viewer-frame {
            width: 100%;
            flex: 1;
            min-height: 600px;
            border: none;
            background: white;
        }

        .document-info {
            text-align: center;
            padding: 40px;
            background: white;
            border-radius: 16px;
            max-width: 500px;
            margin: 0 auto;
            box-shadow: var(--shadow);
        }

        .document-info i {
            font-size: 4rem;
            color: var(--primary);
            margin-bottom: 20px;
        }

        .document-info h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-dark);
        }

        .document-info p {
            color: var(--text-soft);
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .document-info .btn-group {
            display: flex;
            gap: 12px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .document-info .btn {
            padding: 12px 30px;
            border-radius: 40px;
            border: none;
            background: var(--gradient);
            color: white;
            cursor: pointer;
            font-weight: 600;
            font-size: 1rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            text-decoration: none;
        }

        .document-info .btn:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .document-info .btn-secondary {
            background: #e2e8f0;
            color: var(--text-dark);
        }

        .document-info .btn-secondary:hover {
            background: #cbd5e1;
        }

        .viewer-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .viewer-option {
            padding: 20px;
            background: #f8fafd;
            border-radius: 12px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            border: 2px solid transparent;
        }

        .viewer-option:hover {
            transform: translateY(-4px);
            border-color: var(--primary);
            box-shadow: var(--shadow-lg);
        }

        .viewer-option i {
            font-size: 2.5rem;
            color: var(--primary);
            margin-bottom: 10px;
        }

        .viewer-option h4 {
            font-size: 1.1rem;
            margin-bottom: 5px;
        }

        .viewer-option p {
            font-size: 0.85rem;
            color: var(--text-soft);
        }

        .split-view {
            display: flex;
            gap: 20px;
            width: 100%;
            height: 100%;
        }

        .toc-panel {
            width: 300px;
            background: white;
            border-radius: 12px;
            padding: 20px;
            overflow-y: auto;
            box-shadow: var(--shadow);
        }

        .document-panel {
            flex: 1;
            background: white;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow);
        }

        video, embed, iframe {
            width: 100%;
            height: 100%;
            border: none;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
        }

        img {
            max-width: 100%;
            max-height: 80vh;
            object-fit: contain;
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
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
            color: var(--primary);
            opacity: 0.3;
            margin-bottom: 20px;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-dark);
        }

        .empty-state p {
            margin-bottom: 30px;
        }

        .empty-state .btn {
            display: inline-block;
            padding: 14px 40px;
            background: var(--gradient);
            color: white;
            text-decoration: none;
            border-radius: 40px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .empty-state .btn:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
        }

        .activity-feed {
            background: var(--surface);
            border-radius: 24px;
            padding: 24px;
            box-shadow: var(--shadow);
            margin: 32px 0;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 16px;
            padding: 16px 0;
            border-bottom: 1px solid #eef2f6;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .activity-details {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            margin-bottom: 4px;
        }

        .activity-meta {
            display: flex;
            gap: 16px;
            font-size: 0.8rem;
            color: var(--text-soft);
        }

        .activity-time {
            color: var(--text-soft);
            font-size: 0.8rem;
        }

        .level-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
            color: white;
        }

        .level-primary8 {
            background: var(--primary);
        }

        .level-secondary {
            background: var(--secondary);
        }

        .refresh-quote {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            cursor: pointer;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-left: 10px;
            transition: all 0.3s;
        }

        .refresh-quote:hover {
            background: rgba(255,255,255,0.3);
        }

        .streak-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.15);
            padding: 8px 20px;
            border-radius: 40px;
            font-size: 0.9rem;
            backdrop-filter: blur(10px);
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
            font-size: 0.9rem;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateX(-50%) translateY(30px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .resource-grid {
                grid-template-columns: 1fr;
            }
            .header-content {
                flex-direction: column;
            }
            .nav-links {
                justify-content: center;
            }
            .welcome-banner {
                flex-direction: column;
                text-align: center;
            }
            .welcome-text .quote {
                border-left: none;
                border-top: 3px solid rgba(255,255,255,0.5);
                padding-top: 15px;
                padding-left: 0;
            }
            .modal-content {
                width: 100%;
                height: 100%;
                border-radius: 0;
            }
            .modal-header h3 {
                max-width: 70%;
            }
            .document-info .btn-group {
                flex-direction: column;
            }
            .document-info .btn {
                width: 100%;
                justify-content: center;
            }
            .split-view {
                flex-direction: column;
            }
            .toc-panel {
                width: 100%;
                max-height: 300px;
            }
            .viewer-options {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <header class="dashboard-header">
        <div class="container header-content">
           <a href="../../index.php" class="logo">
                <div class="logo-icon">
                    <img src="../../assests/Images/ty.png" alt="ZEST SSD Logo">
                </div>
                <span class="logo-text"></span>
                <span class="form-badge">Teacher</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link active">Dashboard</a>
                <a href="upload-resource.php" class="nav-link">Upload</a>
                <a href="my-resources.php" class="nav-link">My Cloud</a>
                <a href="profile.php" class="nav-link">Profile</a>
                <a href="dashboards.php" class="nav-link">Smart AI</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/assets/images/default-avatar.png'): ?>
                            <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                 alt="Profile" 
                                 onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                        <?php else: ?>
                            <?php echo htmlspecialchars($initials); ?>
                        <?php endif; ?>
                    </div>
                    <div class="user-info">
                        <span class="user-name"><?php echo htmlspecialchars($teacherName); ?></span>
                        <span class="user-role"><?php echo htmlspecialchars($teacherRole); ?></span>
                    </div>
                    <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-soft);"></i>
                </div>
                <div class="profile-dropdown-menu">
                    <div class="dropdown-header">
                        <div style="display: flex; align-items: center; gap: 15px;">
                            <div class="avatar" style="width: 50px; height: 50px; font-size: 1.3rem;">
                                <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/assets/images/default-avatar.png'): ?>
                                    <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                                         alt="Profile"
                                         onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                                <?php else: ?>
                                    <?php echo htmlspecialchars($initials); ?>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h4 style="font-size: 1rem;"><?php echo htmlspecialchars($teacherName); ?></h4>
                                <p style="font-size: 0.8rem; opacity: 0.9;"><?php echo htmlspecialchars($teacherRole); ?></p>
                                <?php if (!empty($teacherInstitution)): ?>
                                    <p style="font-size: 0.75rem; opacity: 0.8;"><i class="fas fa-building"></i> <?php echo htmlspecialchars($teacherInstitution); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <a href="profile.php" class="dropdown-item"><i class="fas fa-user-circle"></i> My Profile</a>
                    <a href="settings.php" class="dropdown-item"><i class="fas fa-cog"></i> Settings</a>
                    <div style="height: 1px; background: #eef2f6;"></div>
                    <a href="/logout.php" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </div>
            </div>
        </div>
    </header>

    <div class="container">
        <!-- Welcome Banner with Profile Picture and Motivational Quote -->
        <div class="welcome-banner">
            <div class="welcome-avatar">
                <?php if (!empty($profilePictureUrl) && $profilePictureUrl != '/assets/images/default-avatar.png'): ?>
                    <img src="<?php echo htmlspecialchars($profilePictureUrl); ?>" 
                         alt="Profile"
                         onerror="this.onerror=null; this.parentElement.innerHTML='<?php echo htmlspecialchars($initials); ?>';">
                <?php else: ?>
                    <?php echo htmlspecialchars($initials); ?>
                <?php endif; ?>
            </div>
            <div class="welcome-text">
                <div class="greeting"><?php echo $greeting; ?>,</div>
                <h1><?php echo htmlspecialchars(explode(' ', $teacherName)[0]); ?>! 👋</h1>
                
                <div class="streak-badge">
                    <i class="fas fa-award"></i> <?php echo htmlspecialchars($teacherRole); ?> • <?php echo $teacherInstitution ?: 'Educator'; ?>
                </div>
                
                <div class="quote" id="dailyQuote">
                    <i class="fas fa-quote-left" style="opacity: 0.7; margin-right: 5px;"></i>
                    <?php echo $todaysQuote; ?>
                    <button class="refresh-quote" onclick="refreshQuote()" title="New quote">
                        <i class="fas fa-sync-alt"></i>
                    </button>
                </div>
                
                <div class="milestone-badge">
                    <i class="fas fa-rocket"></i> <?php echo $milestone; ?>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="stats-grid">
            <div class="stat-card" onclick="filterLevel('all')">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-book"></i>
                    </div>
                    <span class="stat-label">Total Resources</span>
                </div>
                <div class="stat-value"><?php echo $totalResources; ?></div>
                <div class="stat-trend">
                    <i class="fas fa-arrow-up trend-up"></i> Across all levels
                </div>
            </div>

            <div class="stat-card" onclick="filterLevel('all')">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-book"></i>
                    </div>
                    <span class="stat-label">Textbooks</span>
                </div>
                <div class="stat-value"><?php echo $totalTextbooks; ?></div>
                <div class="stat-trend">
                    <i class="fas fa-layer-group"></i> Large format
                </div>
            </div>

            <div class="stat-card" onclick="filterLevel('all')">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <span class="stat-label">Past Papers</span>
                </div>
                <div class="stat-value"><?php echo $totalPastPapers; ?></div>
                <div class="stat-trend">
                    <i class="fas fa-download"></i> <?php echo $totalDownloads; ?> downloads
                </div>
            </div>

            <div class="stat-card" onclick="filterLevel('all')">
                <div class="stat-header">
                    <div class="stat-icon">
                        <i class="fas fa-eye"></i>
                    </div>
                    <span class="stat-label">Total Views</span>
                </div>
                <div class="stat-value"><?php echo $totalViews; ?></div>
                <div class="stat-trend">
                    <i class="fas fa-chart-line trend-up"></i> Student engagement
                </div>
            </div>
        </div>

        <!-- Level Tabs -->
        <div class="level-tabs">
            <button class="level-tab active" onclick="filterLevel('all')">All Resources</button>
            <button class="level-tab" onclick="filterLevel('primary8')">Primary 8</button>
            <button class="level-tab" onclick="filterLevel('secondary')">Secondary</button>
        </div>

        <!-- Primary 8 Resources Section -->
        <div id="primary8-section" class="level-section" style="display: block;">
            <h2 style="margin: 24px 0; display: flex; align-items: center; gap: 12px;">
                <i class="fas fa-child" style="color: var(--primary);"></i>
                Primary 8 Resources
                <span style="font-size: 0.9rem; color: var(--text-soft); background: #eef2f6; padding: 4px 12px; border-radius: 40px;">
                    <?php echo count($primaryResources); ?> items
                </span>
            </h2>

            <?php if (empty($primaryResources)): ?>
                <div class="empty-state">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <h3>No Primary 8 Resources Yet</h3>
                    <p>Start uploading textbooks, past papers, notes and more for your Primary 8 students!</p>
                    <a href="upload-resource.php" class="btn">
                        <i class="fas fa-upload"></i> Upload Your First Resource
                    </a>
                </div>
            <?php else: ?>
                <div class="resource-grid">
                    <?php foreach ($primaryResources as $resource): 
                        $icon = getResourceIcon($resource['type'], $resource['is_textbook']);
                        $color = getResourceColor($resource['type'], $resource['is_textbook']);
                        $subjectIcon = $subjectIcons[$resource['subject']] ?? 'fa-book';
                        $fileUrl = getDirectFileUrl($resource['file_path']);
                        $fileExt = strtolower(pathinfo($resource['file_path'], PATHINFO_EXTENSION));
                        $isTextbook = $resource['is_textbook'];
                        $chapters = $isTextbook ? generateTableOfContents($resource['subject'], $resource['title']) : [];
                        
                        if ($isTextbook):
                            $gradient = getTextbookGradient($resource['subject']);
                            $pattern = getPatternOverlay('dots');
                    ?>
                    <!-- Textbook Style Card -->
                    <div class="resource-card">
                        <div class="textbook-cover" style="background: <?php echo $gradient; ?>;">
                            <div class="textbook-pattern" style="background-image: <?php echo $pattern; ?>;"></div>
                            <div class="textbook-badge">Textbook</div>
                            <div class="textbook-subject">
                                <i class="fas <?php echo $subjectIcon; ?>"></i>
                                <?php echo htmlspecialchars($resource['subject']); ?>
                            </div>
                            <div class="textbook-title"><?php echo htmlspecialchars($resource['title']); ?></div>
                            <?php if (!empty($resource['year'])): ?>
                            <div class="textbook-year">
                                <i class="far fa-calendar-alt"></i>
                                <?php echo $resource['year']; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="resource-content">
                            <?php if (!empty($resource['description'])): ?>
                                <p style="color: var(--text-soft); font-size: 0.9rem; margin-bottom: 12px;">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </p>
                            <?php endif; ?>

                            <div class="resource-meta">
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($resource['file_size']); ?></span>
                                <span><i class="fas fa-download"></i> <?php echo $resource['download_count']; ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $resource['view_count']; ?></span>
                            </div>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="tags-container">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-footer">
                                <div class="resource-stats">
                                    <span><i class="fas fa-chart-line"></i> Engagement: <?php echo round(($resource['view_count'] + $resource['download_count']) / 2); ?></span>
                                </div>
                                <div class="resource-actions">
                                    <button class="btn-icon" onclick="viewResource('<?php echo $fileUrl; ?>', '<?php echo htmlspecialchars(addslashes($resource['title'])); ?>', '<?php echo $fileExt; ?>', <?php echo $resource['id']; ?>, 'primary8_resources', <?php echo $isTextbook ? 'true' : 'false'; ?>, <?php echo htmlspecialchars(json_encode($chapters)); ?>)" title="View">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <a href="<?php echo $fileUrl; ?>" class="btn-icon" download onclick="trackDownload(<?php echo $resource['id']; ?>, 'primary8_resources')" title="Download">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php else: 
                        $cover = getDocumentCover($resource['type'], $resource['subject']);
                    ?>
                    <!-- Document Style Card with Cover -->
                    <div class="resource-card">
                        <div class="document-cover" style="background: <?php echo $cover['bg']; ?>;">
                            <div class="document-pattern" style="background-image: <?php echo getPatternOverlay($cover['pattern']); ?>;"></div>
                            <div class="document-cover-content">
                                <i class="fas <?php echo $cover['icon']; ?>"></i>
                                <div class="document-type"><?php echo strtoupper(str_replace('_', ' ', $resource['type'])); ?></div>
                            </div>
                            <?php if ($resource['is_featured']): ?>
                                <div class="textbook-badge" style="background: var(--warning);">Featured</div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="resource-content">
                            <h3 class="resource-title"><?php echo htmlspecialchars($resource['title']); ?></h3>
                            
                            <div class="resource-subject">
                                <i class="fas <?php echo $subjectIcon; ?>" style="color: <?php echo $cover['bg']; ?>;"></i>
                                <?php echo htmlspecialchars($resource['subject']); ?>
                                <?php if (!empty($resource['year'])): ?>
                                    <span style="margin-left: auto;">📅 <?php echo $resource['year']; ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($resource['description'])): ?>
                                <p style="color: var(--text-soft); font-size: 0.9rem; margin-bottom: 12px;">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </p>
                            <?php endif; ?>

                            <div class="resource-meta">
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($resource['file_size']); ?></span>
                                <span><i class="fas fa-download"></i> <?php echo $resource['download_count']; ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $resource['view_count']; ?></span>
                            </div>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="tags-container">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-footer">
                                <div class="resource-stats">
                                    <span><i class="fas fa-chart-line"></i> Engagement: <?php echo round(($resource['view_count'] + $resource['download_count']) / 2); ?></span>
                                </div>
                                <div class="resource-actions">
                                    <button class="btn-icon" onclick="viewResource('<?php echo $fileUrl; ?>', '<?php echo htmlspecialchars(addslashes($resource['title'])); ?>', '<?php echo $fileExt; ?>', <?php echo $resource['id']; ?>, 'primary8_resources', false, [])" title="View">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <a href="<?php echo $fileUrl; ?>" class="btn-icon" download onclick="trackDownload(<?php echo $resource['id']; ?>, 'primary8_resources')" title="Download">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Secondary Resources Section -->
        <div id="secondary-section" class="level-section" style="display: none;">
            <h2 style="margin: 24px 0; display: flex; align-items: center; gap: 12px;">
                <i class="fas fa-user-graduate" style="color: var(--secondary);"></i>
                Secondary Resources
                <span style="font-size: 0.9rem; color: var(--text-soft); background: #eef2f6; padding: 4px 12px; border-radius: 40px;">
                    <?php echo count($secondaryResources); ?> items
                </span>
            </h2>

            <?php if (empty($secondaryResources)): ?>
                <div class="empty-state">
                    <i class="fas fa-cloud-upload-alt"></i>
                    <h3>No Secondary Resources Yet</h3>
                    <p>Start uploading textbooks, past papers, notes and more for your Secondary students!</p>
                    <a href="upload-resource.php" class="btn">
                        <i class="fas fa-upload"></i> Upload Your First Resource
                    </a>
                </div>
            <?php else: ?>
                <div class="resource-grid">
                    <?php foreach ($secondaryResources as $resource): 
                        $icon = getResourceIcon($resource['type'], $resource['is_textbook']);
                        $color = getResourceColor($resource['type'], $resource['is_textbook']);
                        $subjectIcon = $subjectIcons[$resource['subject']] ?? 'fa-book';
                        $fileUrl = getDirectFileUrl($resource['file_path']);
                        $fileExt = strtolower(pathinfo($resource['file_path'], PATHINFO_EXTENSION));
                        $isTextbook = $resource['is_textbook'];
                        $chapters = $isTextbook ? generateTableOfContents($resource['subject'], $resource['title']) : [];
                        
                        if ($isTextbook):
                            $gradient = getTextbookGradient($resource['subject']);
                            $pattern = getPatternOverlay('dots');
                    ?>
                    <!-- Textbook Style Card -->
                    <div class="resource-card">
                        <div class="textbook-cover" style="background: <?php echo $gradient; ?>;">
                            <div class="textbook-pattern" style="background-image: <?php echo $pattern; ?>;"></div>
                            <div class="textbook-badge">Textbook</div>
                            <div class="textbook-subject">
                                <i class="fas <?php echo $subjectIcon; ?>"></i>
                                <?php echo htmlspecialchars($resource['subject']); ?>
                            </div>
                            <div class="textbook-title"><?php echo htmlspecialchars($resource['title']); ?></div>
                            <?php if (!empty($resource['year'])): ?>
                            <div class="textbook-year">
                                <i class="far fa-calendar-alt"></i>
                                <?php echo $resource['year']; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="resource-content">
                            <?php if (!empty($resource['description'])): ?>
                                <p style="color: var(--text-soft); font-size: 0.9rem; margin-bottom: 12px;">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </p>
                            <?php endif; ?>

                            <div class="resource-meta">
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($resource['file_size']); ?></span>
                                <span><i class="fas fa-download"></i> <?php echo $resource['download_count']; ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $resource['view_count']; ?></span>
                            </div>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="tags-container">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-footer">
                                <div class="resource-stats">
                                    <span><i class="fas fa-chart-line"></i> Engagement: <?php echo round(($resource['view_count'] + $resource['download_count']) / 2); ?></span>
                                </div>
                                <div class="resource-actions">
                                    <button class="btn-icon" onclick="viewResource('<?php echo $fileUrl; ?>', '<?php echo htmlspecialchars(addslashes($resource['title'])); ?>', '<?php echo $fileExt; ?>', <?php echo $resource['id']; ?>, 'resources', <?php echo $isTextbook ? 'true' : 'false'; ?>, <?php echo htmlspecialchars(json_encode($chapters)); ?>)" title="View">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <a href="<?php echo $fileUrl; ?>" class="btn-icon" download onclick="trackDownload(<?php echo $resource['id']; ?>, 'resources')" title="Download">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php else: 
                        $cover = getDocumentCover($resource['type'], $resource['subject']);
                    ?>
                    <!-- Document Style Card with Cover -->
                    <div class="resource-card">
                        <div class="document-cover" style="background: <?php echo $cover['bg']; ?>;">
                            <div class="document-pattern" style="background-image: <?php echo getPatternOverlay($cover['pattern']); ?>;"></div>
                            <div class="document-cover-content">
                                <i class="fas <?php echo $cover['icon']; ?>"></i>
                                <div class="document-type"><?php echo strtoupper(str_replace('_', ' ', $resource['type'])); ?></div>
                            </div>
                            <?php if ($resource['is_featured']): ?>
                                <div class="textbook-badge" style="background: var(--warning);">Featured</div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="resource-content">
                            <h3 class="resource-title"><?php echo htmlspecialchars($resource['title']); ?></h3>
                            
                            <div class="resource-subject">
                                <i class="fas <?php echo $subjectIcon; ?>" style="color: <?php echo $cover['bg']; ?>;"></i>
                                <?php echo htmlspecialchars($resource['subject']); ?>
                                <?php if (!empty($resource['year'])): ?>
                                    <span style="margin-left: auto;">📅 <?php echo $resource['year']; ?></span>
                                <?php endif; ?>
                            </div>

                            <?php if (!empty($resource['description'])): ?>
                                <p style="color: var(--text-soft); font-size: 0.9rem; margin-bottom: 12px;">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </p>
                            <?php endif; ?>

                            <div class="resource-meta">
                                <span><i class="fas fa-weight-hanging"></i> <?php echo formatFileSize($resource['file_size']); ?></span>
                                <span><i class="fas fa-download"></i> <?php echo $resource['download_count']; ?></span>
                                <span><i class="fas fa-eye"></i> <?php echo $resource['view_count']; ?></span>
                            </div>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="tags-container">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-footer">
                                <div class="resource-stats">
                                    <span><i class="fas fa-chart-line"></i> Engagement: <?php echo round(($resource['view_count'] + $resource['download_count']) / 2); ?></span>
                                </div>
                                <div class="resource-actions">
                                    <button class="btn-icon" onclick="viewResource('<?php echo $fileUrl; ?>', '<?php echo htmlspecialchars(addslashes($resource['title'])); ?>', '<?php echo $fileExt; ?>', <?php echo $resource['id']; ?>, 'resources', false, [])" title="View">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                    <a href="<?php echo $fileUrl; ?>" class="btn-icon" download onclick="trackDownload(<?php echo $resource['id']; ?>, 'resources')" title="Download">
                                        <i class="fas fa-download"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Activity Feed -->
        <?php if (!empty($recentActivity)): ?>
        <div class="activity-feed">
            <h3 style="margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-history" style="color: var(--primary);"></i>
                Recent Activity
            </h3>
            <?php foreach ($recentActivity as $activity): ?>
            <div class="activity-item">
                <div class="activity-icon">
                    <i class="fas <?php echo $activity['is_textbook'] ? 'fa-book' : 'fa-upload'; ?>"></i>
                </div>
                <div class="activity-details">
                    <div class="activity-title">
                        You uploaded "<?php echo htmlspecialchars(substr($activity['title'], 0, 40)) . (strlen($activity['title']) > 40 ? '...' : ''); ?>"
                    </div>
                    <div class="activity-meta">
                        <span class="level-badge level-<?php echo $activity['level']; ?>">
                            <?php echo $activity['level'] === 'primary8' ? 'Primary 8' : 'Secondary'; ?>
                        </span>
                        <span><i class="fas fa-tag"></i> <?php echo ucfirst(str_replace('_', ' ', $activity['type'])); ?></span>
                        <?php if ($activity['is_textbook']): ?>
                            <span><i class="fas fa-book"></i> Textbook</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="activity-time">
                    <?php 
                    $time = strtotime($activity['created_at']);
                    $now = time();
                    $diff = $now - $time;
                    
                    if ($diff < 3600) {
                        echo floor($diff / 60) . ' minutes ago';
                    } elseif ($diff < 86400) {
                        echo floor($diff / 3600) . ' hours ago';
                    } else {
                        echo date('M d, Y', $time);
                    }
                    ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- Resource Viewer Modal -->
    <div id="resourceModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">
                    <i class="fas fa-file"></i>
                    <span>Resource Viewer</span>
                </h3>
                <button class="modal-close" onclick="closeModal()">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body" id="modalBody">
                <!-- Content will be loaded here -->
            </div>
        </div>
    </div>

    <script>
        // Array of motivational quotes (same as PHP array for JavaScript refresh)
        const quotes = <?php echo json_encode($motivationalQuotes); ?>;

        // Function to refresh the quote
        function refreshQuote() {
            const randomIndex = Math.floor(Math.random() * quotes.length);
            const quoteElement = document.getElementById('dailyQuote');
            const quoteText = quotes[randomIndex];
            quoteElement.innerHTML = `<i class="fas fa-quote-left" style="opacity: 0.7; margin-right: 5px;"></i> ${quoteText} <button class="refresh-quote" onclick="refreshQuote()" title="New quote"><i class="fas fa-sync-alt"></i></button>`;
        }

        // Level filtering
        function filterLevel(level) {
            const tabs = document.querySelectorAll('.level-tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            event.target.classList.add('active');
            
            if (level === 'all') {
                document.getElementById('primary8-section').style.display = 'block';
                document.getElementById('secondary-section').style.display = 'block';
            } else if (level === 'primary8') {
                document.getElementById('primary8-section').style.display = 'block';
                document.getElementById('secondary-section').style.display = 'none';
            } else if (level === 'secondary') {
                document.getElementById('primary8-section').style.display = 'none';
                document.getElementById('secondary-section').style.display = 'block';
            }
        }

        // Track view function using AJAX
        function trackView(resourceId, table) {
            fetch('/api/resources/view.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    resource_id: resourceId,
                    source_table: table
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Increment view count in UI
                    const viewSpans = document.querySelectorAll(`.resource-card:has([onclick*="${resourceId}"]) .resource-meta span i.fa-eye`);
                    viewSpans.forEach(span => {
                        const parent = span.parentElement;
                        if (parent) {
                            const count = parseInt(parent.textContent.match(/\d+/)?.[0] || '0');
                            parent.innerHTML = `<i class="fas fa-eye"></i> ${count + 1}`;
                        }
                    });
                }
            })
            .catch(error => console.error('Error tracking view:', error));
        }

        // Track download function
        function trackDownload(resourceId, table) {
            console.log('Download tracked:', resourceId, table);
            
            // Increment download count in UI
            setTimeout(() => {
                const downloadSpans = document.querySelectorAll(`.resource-card:has([onclick*="${resourceId}"]) .resource-meta span i.fa-download`);
                downloadSpans.forEach(span => {
                    const parent = span.parentElement;
                    if (parent) {
                        const count = parseInt(parent.textContent.match(/\d+/)?.[0] || '0');
                        parent.innerHTML = `<i class="fas fa-download"></i> ${count + 1}`;
                    }
                });
            }, 1000);
        }

        // Function to check if we're online
        function isOnline() {
            return window.navigator.onLine;
        }

        // Function to open in Microsoft Office Online
        function openInOfficeOnline(fileUrl, title, resourceId, table, fileExt) {
            const fullUrl = fileUrl.startsWith('http') ? fileUrl : window.location.protocol + '//' + window.location.host + fileUrl;
            const officeViewerUrl = 'https://view.officeapps.live.com/op/embed.aspx?src=' + encodeURIComponent(fullUrl);
            
            document.getElementById('modalBody').innerHTML = `
                <div class="document-viewer-container">
                    <div class="document-viewer-toolbar">
                        <button class="btn" onclick="viewResource('${fileUrl}', '${title}', '${fileExt}', ${resourceId}, '${table}', false, [])">
                            <i class="fas fa-arrow-left"></i> Back
                        </button>
                        <a href="${fileUrl}" download class="btn btn-secondary" onclick="trackDownload(${resourceId}, '${table}')">
                            <i class="fas fa-download"></i> Download
                        </a>
                    </div>
                    <iframe src="${officeViewerUrl}" class="document-viewer-frame" frameborder="0" title="Office Online Viewer"></iframe>
                </div>`;
        }

        // Function to open in Google Docs Viewer
        function openInGoogleDocs(fileUrl, title, resourceId, table, fileExt) {
            const fullUrl = fileUrl.startsWith('http') ? fileUrl : window.location.protocol + '//' + window.location.host + fileUrl;
            const googleViewerUrl = 'https://docs.google.com/viewer?url=' + encodeURIComponent(fullUrl) + '&embedded=true';
            
            document.getElementById('modalBody').innerHTML = `
                <div class="document-viewer-container">
                    <div class="document-viewer-toolbar">
                        <button class="btn" onclick="viewResource('${fileUrl}', '${title}', '${fileExt}', ${resourceId}, '${table}', false, [])">
                            <i class="fas fa-arrow-left"></i> Back
                        </button>
                        <a href="${fileUrl}" download class="btn btn-secondary" onclick="trackDownload(${resourceId}, '${table}')">
                            <i class="fas fa-download"></i> Download
                        </a>
                    </div>
                    <iframe src="${googleViewerUrl}" class="document-viewer-frame" frameborder="0" title="Google Docs Viewer"></iframe>
                </div>`;
        }

        // View resource function with enhanced document support
        function viewResource(fileUrl, title, fileExt, resourceId, table, isTextbook, chapters) {
            const modal = document.getElementById('resourceModal');
            const modalTitle = document.getElementById('modalTitle').querySelector('span');
            const modalBody = document.getElementById('modalBody');
            
            modalTitle.textContent = title;
            modalBody.innerHTML = '<div style="text-align: center; padding: 50px;"><i class="fas fa-spinner fa-spin" style="font-size: 3rem;"></i><p>Loading...</p></div>';
            modal.classList.add('active');
            
            // Track the view
            trackView(resourceId, table);
            
            // Handle different file types
            const videoExts = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'flv', 'wmv'];
            const imageExts = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'svg'];
            const officeExts = ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];
            const textExts = ['txt', 'csv', 'json', 'xml', 'html', 'css', 'js', 'php'];
            
            // Construct full URL if needed
            let fullUrl = fileUrl;
            if (!fullUrl.startsWith('http')) {
                fullUrl = window.location.protocol + '//' + window.location.host + fileUrl;
            }
            
            if (videoExts.includes(fileExt)) {
                // Video file
                modalBody.innerHTML = `
                    <div class="document-viewer-container">
                        <video controls style="width: 100%; max-height: 80vh;">
                            <source src="${fileUrl}" type="video/${fileExt === 'mp4' ? 'mp4' : 'ogg'}">
                            Your browser does not support the video tag.
                        </video>
                    </div>`;
            } else if (fileExt === 'pdf') {
                // PDF file
                modalBody.innerHTML = `
                    <div class="document-viewer-container">
                        <embed src="${fileUrl}" type="application/pdf" width="100%" height="800px" />
                    </div>`;
            } else if (imageExts.includes(fileExt)) {
                // Image file
                modalBody.innerHTML = `
                    <div class="document-viewer-container">
                        <img src="${fileUrl}" alt="${title}" style="max-width: 100%; max-height: 80vh; display: block; margin: 0 auto;">
                    </div>`;
            } else if (officeExts.includes(fileExt)) {
                // Microsoft Office documents - offer multiple viewing options
                const online = isOnline();
                
                // Create chapters HTML if it's a textbook
                let chaptersHtml = '';
                if (isTextbook && chapters && chapters.length > 0) {
                    chaptersHtml = `
                        <div class="toc-container">
                            <div class="toc-title">
                                <i class="fas fa-list-ul"></i>
                                Table of Contents
                            </div>
                            <ul class="toc-list">
                                ${chapters.map((chapter, index) => `
                                    <li class="toc-item" onclick="alert('Opening chapter: ${chapter}')">
                                        <i class="fas fa-book-open"></i>
                                        <span class="chapter-number">${String(index + 1).padStart(2, '0')}</span>
                                        <span class="chapter-title">${chapter}</span>
                                        <span class="page-number">p. ${index * 10 + 1}</span>
                                    </li>
                                `).join('')}
                            </ul>
                        </div>
                    `;
                }
                
                modalBody.innerHTML = `
                    <div style="width: 100%; max-width: 1200px; margin: 0 auto;">
                        <div class="document-info" style="max-width: none;">
                            <i class="fas fa-file-word" style="color: #2b5797; font-size: 5rem;"></i>
                            <h3>Microsoft Office Document</h3>
                            <p>This is a ${fileExt.toUpperCase()} file. Choose how you'd like to view it:</p>
                            
                            <div class="viewer-options">
                                <div class="viewer-option" onclick="window.open('${fileUrl}', '_blank')">
                                    <i class="fas fa-external-link-alt"></i>
                                    <h4>Open in Browser</h4>
                                    <p>Opens the file directly in your browser</p>
                                </div>
                                
                                <div class="viewer-option" onclick="window.open('${fileUrl}', '_blank')">
                                    <i class="fas fa-download"></i>
                                    <h4>Download</h4>
                                    <p>Save the file to your computer</p>
                                </div>
                                
                                ${online ? `
                                <div class="viewer-option" onclick="openInOfficeOnline('${fileUrl}', '${title}', ${resourceId}, '${table}', '${fileExt}')">
                                    <i class="fab fa-microsoft"></i>
                                    <h4>Office Online</h4>
                                    <p>View with Microsoft Office Online</p>
                                </div>
                                
                                <div class="viewer-option" onclick="openInGoogleDocs('${fileUrl}', '${title}', ${resourceId}, '${table}', '${fileExt}')">
                                    <i class="fab fa-google"></i>
                                    <h4>Google Docs</h4>
                                    <p>View with Google Docs Viewer</p>
                                </div>
                                ` : ''}
                            </div>
                            
                            ${chaptersHtml}
                            
                            <div style="margin-top: 20px; padding: 15px; background: #f0f7ff; border-radius: 8px; text-align: left;">
                                <p style="margin-bottom: 5px; font-weight: 600;">📋 Tips for viewing:</p>
                                <ul style="margin-left: 20px; color: #666;">
                                    <li>For best results, download the file and open with Microsoft Office</li>
                                    ${online ? '<li>Online viewers require an internet connection</li>' : '<li>You appear to be offline - download the file to view it</li>'}
                                    <li>You can also upload to Google Drive or OneDrive for online viewing</li>
                                </ul>
                            </div>
                            
                            <div class="btn-group" style="margin-top: 20px;">
                                <a href="${fileUrl}" download class="btn" onclick="trackDownload(${resourceId}, '${table}')">
                                    <i class="fas fa-download"></i> Download Now
                                </a>
                            </div>
                        </div>
                    </div>`;
            } else if (textExts.includes(fileExt)) {
                // Text files - fetch and display
                fetch(fileUrl)
                    .then(response => response.text())
                    .then(text => {
                        modalBody.innerHTML = `
                            <div class="document-viewer-container">
                                <div class="document-viewer-toolbar">
                                    <a href="${fileUrl}" download class="btn" onclick="trackDownload(${resourceId}, '${table}')">
                                        <i class="fas fa-download"></i> Download
                                    </a>
                                </div>
                                <pre style="width: 100%; height: 100%; overflow: auto; padding: 20px; background: white; margin: 0; font-family: monospace; white-space: pre-wrap;">${escapeHtml(text)}</pre>
                            </div>`;
                    })
                    .catch(error => {
                        modalBody.innerHTML = getFallbackHtml(fileUrl, resourceId, table, fileExt);
                    });
            } else {
                // Other file types
                modalBody.innerHTML = getFallbackHtml(fileUrl, resourceId, table, fileExt);
            }
        }

        // Helper function to escape HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Helper function to get fallback HTML
        function getFallbackHtml(fileUrl, resourceId, table, fileExt) {
            return `<div class="document-info">
                <i class="fas fa-file"></i>
                <h3>Cannot Preview File</h3>
                <p>This file type (.${fileExt}) cannot be previewed directly in the browser.</p>
                <div class="btn-group">
                    <a href="${fileUrl}" download class="btn" onclick="trackDownload(${resourceId}, '${table}')">
                        <i class="fas fa-download"></i> Download File
                    </a>
                    <a href="${fileUrl}" target="_blank" class="btn btn-secondary">
                        <i class="fas fa-external-link-alt"></i> Open in New Tab
                    </a>
                </div>
            </div>`;
        }

        // Close modal
        function closeModal() {
            const modal = document.getElementById('resourceModal');
            modal.classList.remove('active');
            document.getElementById('modalBody').innerHTML = '';
        }

        // Close modal with Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
        });

        // Close modal when clicking outside
        document.getElementById('resourceModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Check online status
        window.addEventListener('online', function() {
            console.log('You are online');
        });
        
        window.addEventListener('offline', function() {
            console.log('You are offline');
        });
        
        // Toast notification function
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