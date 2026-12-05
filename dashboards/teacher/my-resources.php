<?php
// Save as: C:\xampp\htdocs\School\dashboards\Teacher\my-resources.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('teacher');

$db = Database::getInstance()->getConnection();
$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['teacher_name'] ?? $_SESSION['name'] ?? 'Teacher';

// Get teacher's profile picture
$profilePicture = '';
$teacherEmail = '';
$teacherPhone = '';
$teacherBio = '';
$teacherInstitution = '';
$teacherRole = 'Teacher';

try {
    $stmt = $db->prepare("SELECT profile_picture, full_name, email, phone, bio FROM users WHERE id = ?");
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
    $detailsStmt = $db->prepare("SELECT institution, role FROM teacher_details WHERE user_id = ?");
    $detailsStmt->execute([$teacherId]);
    $details = $detailsStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($details) {
        $teacherInstitution = $details['institution'] ?? '';
        $teacherRole = ucfirst(str_replace('_', ' ', $details['role'] ?? 'Teacher'));
    }
} catch (Exception $e) {
    error_log("Error fetching profile: " . $e->getMessage());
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

$profilePicturePath = getProfilePicturePath($profilePicture);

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

// Handle resource deletion
if (isset($_POST['delete_resource'])) {
    $resourceId = $_POST['resource_id'];
    $source_table = $_POST['source_table'] ?? 'resources';
    
    try {
        if ($source_table === 'primary8_resources') {
            $checkStmt = $db->prepare("SELECT id, file_path FROM primary8_resources WHERE id = ? AND teacher_id = ?");
        } else {
            $checkStmt = $db->prepare("SELECT id, file_path FROM resources WHERE id = ? AND teacher_id = ?");
        }
        $checkStmt->execute([$resourceId, $teacherId]);
        $resource = $checkStmt->fetch();
        
        if ($resource) {
            // Delete file if exists
            if (!empty($resource['file_path']) && file_exists(__DIR__ . '/../..' . $resource['file_path'])) {
                unlink(__DIR__ . '/../..' . $resource['file_path']);
            }
            
            // Delete from database
            if ($source_table === 'primary8_resources') {
                $deleteStmt = $db->prepare("DELETE FROM primary8_resources WHERE id = ?");
            } else {
                $deleteStmt = $db->prepare("DELETE FROM resources WHERE id = ?");
            }
            $deleteStmt->execute([$resourceId]);
            
            $success = "Resource deleted successfully from your cloud storage!";
        }
    } catch (Exception $e) {
        $error = "Error deleting resource: " . $e->getMessage();
    }
}

// Handle repost resource
if (isset($_POST['repost_resource'])) {
    $resourceId = $_POST['resource_id'];
    $source_table = $_POST['source_table'];
    $target_level = $_POST['target_level'];
    $target_subject = $_POST['target_subject'];
    
    try {
        // Get original resource
        if ($source_table === 'primary8_resources') {
            $getStmt = $db->prepare("SELECT * FROM primary8_resources WHERE id = ? AND teacher_id = ?");
        } else {
            $getStmt = $db->prepare("SELECT * FROM resources WHERE id = ? AND teacher_id = ?");
        }
        $getStmt->execute([$resourceId, $teacherId]);
        $original = $getStmt->fetch();
        
        if ($original) {
            // Determine target table based on level
            if ($target_level === 'primary8') {
                // Check if already exists in primary8
                $checkStmt = $db->prepare("SELECT id FROM primary8_resources WHERE title = ? AND teacher_id = ? AND file_path = ?");
                $checkStmt->execute([$original['title'], $teacherId, $original['file_path']]);
                $exists = $checkStmt->fetch();
                
                if (!$exists) {
                    $insertStmt = $db->prepare("
                        INSERT INTO primary8_resources 
                        (title, description, subject, type, file_path, year, tags, is_textbook, is_featured, download_count, view_count, status, created_at, teacher_id) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 'published', NOW(), ?)
                    ");
                    $insertStmt->execute([
                        $original['title'], 
                        $original['description'], 
                        $target_subject ?: $original['subject'],
                        $original['type'],
                        $original['file_path'],
                        $original['year'] ?? date('Y'),
                        $original['tags'] ?? null,
                        $original['is_textbook'] ?? 0,
                        $original['is_featured'] ?? 0,
                        $teacherId
                    ]);
                    $success = "Resource reposted to Primary 8 dashboard successfully!";
                } else {
                    $error = "This resource already exists in Primary 8 dashboard";
                }
            } else {
                // Secondary or University
                $checkStmt = $db->prepare("SELECT id FROM resources WHERE title = ? AND teacher_id = ? AND education_level = ? AND file_path = ?");
                $checkStmt->execute([$original['title'], $teacherId, $target_level, $original['file_path']]);
                $exists = $checkStmt->fetch();
                
                if (!$exists) {
                    $insertStmt = $db->prepare("
                        INSERT INTO resources 
                        (teacher_id, title, description, subject, education_level, type, file_path, year, tags, is_textbook, is_featured, status, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'published', NOW())
                    ");
                    $insertStmt->execute([
                        $teacherId,
                        $original['title'],
                        $original['description'],
                        $target_subject ?: $original['subject'],
                        $target_level,
                        $original['type'],
                        $original['file_path'],
                        $original['year'] ?? date('Y'),
                        $original['tags'] ?? null,
                        $original['is_textbook'] ?? 0,
                        $original['is_featured'] ?? 0
                    ]);
                    $success = "Resource reposted to " . ucfirst($target_level) . " dashboard successfully!";
                } else {
                    $error = "This resource already exists in " . ucfirst($target_level) . " dashboard";
                }
            }
        }
    } catch (Exception $e) {
        $error = "Error reposting resource: " . $e->getMessage();
    }
}

// Get filter and search parameters
$typeFilter = $_GET['type'] ?? '';
$search = $_GET['search'] ?? '';
$levelFilter = $_GET['level'] ?? '';
$sort = $_GET['sort'] ?? 'newest';
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 12;
$offset = ($page - 1) * $limit;

// Get all resources from both tables (cloud storage)
$allResources = [];

try {
    // Get from primary8_resources
    $primaryQuery = "SELECT *, 'primary8' as source_table FROM primary8_resources WHERE teacher_id = ?";
    $primaryParams = [$teacherId];
    
    if (!empty($search)) {
        $primaryQuery .= " AND (title LIKE ? OR description LIKE ?)";
        $primaryParams[] = "%$search%";
        $primaryParams[] = "%$search%";
    }
    
    if (!empty($typeFilter)) {
        $primaryQuery .= " AND type = ?";
        $primaryParams[] = $typeFilter;
    }
    
    $primaryStmt = $db->prepare($primaryQuery);
    $primaryStmt->execute($primaryParams);
    $primaryResources = $primaryStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get from resources table (secondary/university)
    $secondaryQuery = "SELECT *, education_level as source_level, 'secondary' as source_table FROM resources WHERE teacher_id = ?";
    $secondaryParams = [$teacherId];
    
    if (!empty($search)) {
        $secondaryQuery .= " AND (title LIKE ? OR description LIKE ?)";
        $secondaryParams[] = "%$search%";
        $secondaryParams[] = "%$search%";
    }
    
    if (!empty($typeFilter)) {
        $secondaryQuery .= " AND type = ?";
        $secondaryParams[] = $typeFilter;
    }
    
    if (!empty($levelFilter) && $levelFilter !== 'all') {
        $secondaryQuery .= " AND education_level = ?";
        $secondaryParams[] = $levelFilter;
    }
    
    $secondaryStmt = $db->prepare($secondaryQuery);
    $secondaryStmt->execute($secondaryParams);
    $secondaryResources = $secondaryStmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Merge all resources
    $allResources = array_merge($primaryResources, $secondaryResources);
    
    // Sort resources
    usort($allResources, function($a, $b) use ($sort) {
        if ($sort === 'oldest') {
            return strtotime($a['created_at']) - strtotime($b['created_at']);
        } elseif ($sort === 'title') {
            return strcmp($a['title'], $b['title']);
        } elseif ($sort === 'popular') {
            $a_pop = ($a['view_count'] ?? 0) + ($a['download_count'] ?? 0);
            $b_pop = ($b['view_count'] ?? 0) + ($b['download_count'] ?? 0);
            return $b_pop - $a_pop;
        } else { // newest
            return strtotime($b['created_at']) - strtotime($a['created_at']);
        }
    });
    
    $totalResources = count($allResources);
    $totalPages = ceil($totalResources / $limit);
    
    // Slice for pagination
    $allResources = array_slice($allResources, $offset, $limit);
    
} catch (Exception $e) {
    error_log("Error fetching resources: " . $e->getMessage());
    $allResources = [];
    $totalResources = 0;
    $totalPages = 1;
}

// Get unique resource types for filter
$resourceTypes = [];
try {
    $typeStmt = $db->prepare("SELECT DISTINCT type FROM resources WHERE teacher_id = ? UNION SELECT DISTINCT type FROM primary8_resources WHERE teacher_id = ?");
    $typeStmt->execute([$teacherId, $teacherId]);
    $resourceTypes = $typeStmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error fetching types: " . $e->getMessage());
}

// Get teacher's subjects for reposting
$teacherSubjects = [];
try {
    $subjectsStmt = $db->prepare("
        SELECT DISTINCT education_level, subject FROM teacher_classes 
        WHERE teacher_id = ? 
        ORDER BY education_level, subject
    ");
    $subjectsStmt->execute([$teacherId]);
    $teacherSubjects = $subjectsStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Error fetching subjects: " . $e->getMessage());
}

// Level names mapping
$levelNames = [
    'primary8' => 'Primary 8',
    'secondary' => 'Secondary',
    'university' => 'University'
];

// Function to format file size
function formatFileSize($bytes) {
    if ($bytes === 0 || $bytes === null) return '0 B';
    $k = 1024;
    $sizes = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes) / log($k));
    return round($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}

// Function to get icon based on file type
function getFileIcon($type) {
    $icons = [
        'pdf' => 'fa-file-pdf',
        'document' => 'fa-file-word',
        'video' => 'fa-video',
        'image' => 'fa-image',
        'past_paper' => 'fa-file-alt',
        'note' => 'fa-file-lines',
        'handout' => 'fa-file',
        'summary' => 'fa-file-lines',
        'lesson_plan' => 'fa-chalkboard',
        'syllabus' => 'fa-list'
    ];
    return $icons[$type] ?? 'fa-file';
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

// Function to get a pattern overlay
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Resource Cloud - ZEST SSD Teacher Dashboard</title>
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
            --danger: #ef4444;
            --success: #10b981;
            --warning: #f59e0b;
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
            margin: 32px 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-header h1 {
            font-size: 2rem;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .cloud-badge {
            background: var(--gradient);
            color: white;
            padding: 4px 12px;
            border-radius: 40px;
            font-size: 0.8rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .storage-stats {
            display: flex;
            gap: 24px;
            background: var(--surface);
            padding: 16px 24px;
            border-radius: var(--radius-card);
            box-shadow: var(--shadow);
        }

        .stat-item {
            text-align: center;
            min-width: 100px;
        }

        .stat-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--primary);
        }

        .stat-label {
            font-size: 0.8rem;
            color: var(--text-soft);
        }

        .filters-section {
            background: var(--surface);
            border-radius: var(--radius-card);
            padding: 24px;
            box-shadow: var(--shadow);
            margin-bottom: 32px;
        }

        .filters-form {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            align-items: flex-end;
        }

        .form-group {
            flex: 1;
            min-width: 200px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            font-size: 0.875rem;
            color: var(--text-soft);
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.95rem;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            font-size: 0.95rem;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--gradient);
            color: white;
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

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #059669;
        }

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-warning:hover {
            background: #d97706;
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

        .resources-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 24px;
            margin-bottom: 32px;
        }

        .resource-card {
            background: var(--surface);
            border-radius: 24px;
            box-shadow: var(--shadow);
            overflow: hidden;
            transition: all 0.3s ease;
            border: 1px solid #eef2f6;
            position: relative;
        }

        .resource-card:hover {
            transform: translateY(-4px);
            box-shadow: var(--shadow-lg);
        }

        .resource-header {
            padding: 20px;
            background: var(--gradient);
            color: white;
            position: relative;
        }

        .resource-type-icon {
            position: absolute;
            top: 20px;
            right: 20px;
            font-size: 2rem;
            opacity: 0.2;
        }

        .resource-header h3 {
            font-size: 1.2rem;
            margin-bottom: 8px;
            padding-right: 40px;
        }

        .resource-meta {
            display: flex;
            gap: 12px;
            font-size: 0.8rem;
            opacity: 0.9;
        }

        .resource-meta span {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .resource-body {
            padding: 20px;
        }

        .resource-description {
            color: var(--text-soft);
            font-size: 0.9rem;
            margin-bottom: 16px;
            line-height: 1.6;
        }

        .resource-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 16px;
        }

        .tag {
            padding: 4px 10px;
            background: #eef2f6;
            border-radius: 20px;
            font-size: 0.7rem;
            color: var(--text-soft);
        }

        .resource-stats {
            display: flex;
            justify-content: space-around;
            padding: 16px 0;
            border-top: 1px solid #eef2f6;
            border-bottom: 1px solid #eef2f6;
            margin-bottom: 16px;
        }

        .stat {
            text-align: center;
        }

        .stat i {
            color: var(--primary);
            font-size: 1.1rem;
        }

        .stat span {
            display: block;
            font-size: 0.7rem;
            color: var(--text-soft);
            margin-top: 4px;
        }

        .stat strong {
            display: block;
            font-size: 1.1rem;
            color: var(--text-dark);
        }

        .resource-footer {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            padding: 8px 16px;
            border: none;
            border-radius: 40px;
            font-size: 0.8rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #eef2f6;
            color: var(--text-dark);
            text-decoration: none;
        }

        .action-btn:hover {
            background: var(--gradient);
            color: white;
        }

        .action-btn.danger:hover {
            background: var(--danger);
            color: white;
        }

        .action-btn.success:hover {
            background: var(--success);
            color: white;
        }

        .action-btn.warning:hover {
            background: var(--warning);
            color: white;
        }

        .empty-state {
            text-align: center;
            padding: 60px 40px;
            background: var(--surface);
            border-radius: 32px;
            color: var(--text-soft);
            box-shadow: var(--shadow);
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

        .pagination {
            display: flex;
            justify-content: center;
            gap: 8px;
            margin-top: 32px;
        }

        .page-link {
            padding: 8px 16px;
            border: 1px solid #e2e8f0;
            border-radius: 40px;
            color: var(--text-dark);
            text-decoration: none;
            transition: all 0.2s;
        }

        .page-link:hover,
        .page-link.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.3s ease;
        }

        .modal.active {
            display: flex;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal-content {
            background: white;
            padding: 32px;
            border-radius: 24px;
            max-width: 500px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
            box-shadow: var(--shadow-lg);
        }

        @keyframes slideUp {
            from { transform: translateY(20px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .modal-header h3 {
            color: var(--primary);
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-soft);
            transition: all 0.3s;
        }

        .modal-close:hover {
            color: var(--danger);
            transform: rotate(90deg);
        }

        .modal-actions {
            display: flex;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 24px;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 16px;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .storage-stats {
                width: 100%;
                justify-content: space-around;
            }
            
            .filters-form {
                flex-direction: column;
            }
            
            .form-group {
                width: 100%;
            }
            
            .resources-grid {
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
                <span class="logo-text">ZEST SSD</span>
                <span class="form-badge">Teacher</span>
            </a>

            <div class="nav-links">
                <a href="dashboard.php" class="nav-link">Dashboard</a>
                <a href="upload-resource.php" class="nav-link">Upload</a>
                <a href="my-resources.php" class="nav-link active">My Cloud</a>
                <a href="profile.php" class="nav-link">Profile</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePicturePath) && $profilePicturePath != '/School/assets/images/default-avatar.png'): ?>
                            <img src="<?php echo htmlspecialchars($profilePicturePath); ?>" alt="Profile">
                        <?php else: ?>
                            <?php echo $initials; ?>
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
                        <h4><?php echo htmlspecialchars($teacherName); ?></h4>
                        <p><?php echo htmlspecialchars($teacherRole); ?></p>
                        <?php if (!empty($teacherInstitution)): ?>
                            <p style="font-size: 0.8rem; opacity: 0.8;"><i class="fas fa-building"></i> <?php echo htmlspecialchars($teacherInstitution); ?></p>
                        <?php endif; ?>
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
        <div class="page-header">
            <h1>
                <i class="fas fa-cloud"></i> My Resource Cloud
                <span class="cloud-badge">
                    <i class="fas fa-shield-alt"></i> Safe & Secure
                </span>
            </h1>
            <div class="storage-stats">
                <div class="stat-item">
                    <div class="stat-value"><?php echo count($allResources); ?></div>
                    <div class="stat-label">Total Resources</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo count($primaryResources ?? []); ?></div>
                    <div class="stat-label">Primary 8</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?php echo count($secondaryResources ?? []); ?></div>
                    <div class="stat-label">Secondary</div>
                </div>
            </div>
        </div>

        <?php if (isset($success)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="filters-section">
            <form method="GET" class="filters-form">
                <div class="form-group">
                    <label><i class="fas fa-search"></i> Search</label>
                    <input type="text" name="search" class="form-control" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search your cloud storage...">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-filter"></i> Resource Type</label>
                    <select name="type" class="form-control">
                        <option value="">All Types</option>
                        <?php foreach ($resourceTypes as $type): ?>
                            <option value="<?php echo $type; ?>" <?php echo $typeFilter == $type ? 'selected' : ''; ?>>
                                <?php echo ucfirst(str_replace('_', ' ', $type)); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-layer-group"></i> Level</label>
                    <select name="level" class="form-control">
                        <option value="all">All Levels</option>
                        <option value="primary8" <?php echo $levelFilter == 'primary8' ? 'selected' : ''; ?>>Primary 8</option>
                        <option value="secondary" <?php echo $levelFilter == 'secondary' ? 'selected' : ''; ?>>Secondary</option>
                        <option value="university" <?php echo $levelFilter == 'university' ? 'selected' : ''; ?>>University</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-sort"></i> Sort By</label>
                    <select name="sort" class="form-control">
                        <option value="newest" <?php echo $sort == 'newest' ? 'selected' : ''; ?>>Newest First</option>
                        <option value="oldest" <?php echo $sort == 'oldest' ? 'selected' : ''; ?>>Oldest First</option>
                        <option value="popular" <?php echo $sort == 'popular' ? 'selected' : ''; ?>>Most Popular</option>
                        <option value="title" <?php echo $sort == 'title' ? 'selected' : ''; ?>>Title A-Z</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Apply
                </button>
                
                <a href="my-resources.php" class="btn btn-secondary">
                    <i class="fas fa-times"></i> Clear
                </a>
            </form>
        </div>

        <?php if (empty($allResources)): ?>
            <div class="empty-state">
                <i class="fas fa-cloud-upload-alt"></i>
                <h3>Your Cloud is Empty</h3>
                <p>Upload resources to build your personal cloud storage. They'll be safe here forever!</p>
                <a href="upload-resource.php" class="btn btn-primary">
                    <i class="fas fa-upload"></i> Upload Your First Resource
                </a>
            </div>
        <?php else: ?>
            <div class="resources-grid">
                <?php foreach ($allResources as $resource): 
                    $subjectIcon = $subjectIcons[$resource['subject']] ?? 'fa-book';
                    $isTextbook = $resource['is_textbook'] ?? 0;
                    
                    if ($isTextbook):
                        $gradient = getTextbookGradient($resource['subject']);
                        $pattern = getPatternOverlay('dots');
                ?>
                    <!-- Textbook Style Card -->
                    <div class="resource-card">
                        <div class="resource-header">
                            <i class="fas <?php echo getFileIcon($resource['type']); ?> resource-type-icon"></i>
                            <h3><?php echo htmlspecialchars($resource['title']); ?></h3>
                            <div class="resource-meta">
                                <span><i class="fas fa-tag"></i> <?php echo ucfirst(str_replace('_', ' ', $resource['type'])); ?></span>
                                <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($resource['created_at'])); ?></span>
                            </div>
                        </div>
                        <div class="resource-body">
                            <?php if (!empty($resource['description'])): ?>
                                <div class="resource-description">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="resource-tags">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-stats">
                                <div class="stat">
                                    <i class="fas fa-eye"></i>
                                    <strong><?php echo number_format($resource['view_count'] ?? 0); ?></strong>
                                    <span>Views</span>
                                </div>
                                <div class="stat">
                                    <i class="fas fa-download"></i>
                                    <strong><?php echo number_format($resource['download_count'] ?? 0); ?></strong>
                                    <span>Downloads</span>
                                </div>
                                <div class="stat">
                                    <i class="fas fa-database"></i>
                                    <strong><?php echo $resource['source_table'] === 'primary8_resources' ? 'P8' : 'Sec'; ?></strong>
                                    <span>Source</span>
                                </div>
                            </div>

                            <div class="resource-footer">
                                <a href="<?php echo $resource['file_path']; ?>" class="action-btn" download target="_blank">
                                    <i class="fas fa-download"></i> Download
                                </a>
                                
                                <button class="action-btn success" onclick="showRepostModal(<?php echo htmlspecialchars(json_encode($resource)); ?>)">
                                    <i class="fas fa-share"></i> Repost
                                </button>
                                
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this resource from your cloud?');">
                                    <input type="hidden" name="delete_resource" value="1">
                                    <input type="hidden" name="resource_id" value="<?php echo $resource['id']; ?>">
                                    <input type="hidden" name="source_table" value="<?php echo $resource['source_table']; ?>">
                                    <button type="submit" class="action-btn danger">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php else: 
                    $cover = getDocumentCover($resource['type'], $resource['subject']);
                ?>
                    <!-- Document Style Card -->
                    <div class="resource-card">
                        <div class="resource-header" style="background: <?php echo $cover['bg']; ?>;">
                            <i class="fas <?php echo $cover['icon']; ?> resource-type-icon"></i>
                            <h3><?php echo htmlspecialchars($resource['title']); ?></h3>
                            <div class="resource-meta">
                                <span><i class="fas fa-tag"></i> <?php echo ucfirst(str_replace('_', ' ', $resource['type'])); ?></span>
                                <span><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($resource['created_at'])); ?></span>
                            </div>
                        </div>
                        <div class="resource-body">
                            <?php if (!empty($resource['description'])): ?>
                                <div class="resource-description">
                                    <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . (strlen($resource['description']) > 100 ? '...' : ''); ?>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($resource['tags'])): ?>
                                <div class="resource-tags">
                                    <?php foreach (explode(',', $resource['tags']) as $tag): ?>
                                        <span class="tag">#<?php echo htmlspecialchars(trim($tag)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="resource-stats">
                                <div class="stat">
                                    <i class="fas fa-eye"></i>
                                    <strong><?php echo number_format($resource['view_count'] ?? 0); ?></strong>
                                    <span>Views</span>
                                </div>
                                <div class="stat">
                                    <i class="fas fa-download"></i>
                                    <strong><?php echo number_format($resource['download_count'] ?? 0); ?></strong>
                                    <span>Downloads</span>
                                </div>
                                <div class="stat">
                                    <i class="fas fa-database"></i>
                                    <strong><?php echo $resource['source_table'] === 'primary8_resources' ? 'P8' : 'Sec'; ?></strong>
                                    <span>Source</span>
                                </div>
                            </div>

                            <div class="resource-footer">
                                <a href="<?php echo $resource['file_path']; ?>" class="action-btn" download target="_blank">
                                    <i class="fas fa-download"></i> Download
                                </a>
                                
                                <button class="action-btn success" onclick="showRepostModal(<?php echo htmlspecialchars(json_encode($resource)); ?>)">
                                    <i class="fas fa-share"></i> Repost
                                </button>
                                
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this resource from your cloud?');">
                                    <input type="hidden" name="delete_resource" value="1">
                                    <input type="hidden" name="resource_id" value="<?php echo $resource['id']; ?>">
                                    <input type="hidden" name="source_table" value="<?php echo $resource['source_table']; ?>">
                                    <button type="submit" class="action-btn danger">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&type=<?php echo urlencode($typeFilter); ?>&search=<?php echo urlencode($search); ?>&level=<?php echo urlencode($levelFilter); ?>&sort=<?php echo $sort; ?>" 
                           class="page-link <?php echo $page == $i ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Repost Modal -->
    <div class="modal" id="repostModal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-share-alt"></i> Repost Resource</h3>
                <button class="modal-close" onclick="hideRepostModal()">&times;</button>
            </div>
            
            <form method="POST" id="repostForm">
                <input type="hidden" name="repost_resource" value="1">
                <input type="hidden" name="resource_id" id="repostResourceId">
                <input type="hidden" name="source_table" id="repostSourceTable">
                
                <div class="form-group">
                    <label><i class="fas fa-graduation-cap"></i> Target Dashboard</label>
                    <select name="target_level" class="form-control" required>
                        <option value="">Select Level</option>
                        <option value="primary8">Primary 8</option>
                        <option value="secondary">Secondary</option>
                        <option value="university">University</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-book"></i> Subject (Optional)</label>
                    <select name="target_subject" class="form-control">
                        <option value="">Same as original</option>
                        <?php foreach ($teacherSubjects as $subject): ?>
                            <option value="<?php echo $subject['subject']; ?>">
                                <?php echo $subject['subject']; ?> (<?php echo $levelNames[$subject['education_level']] ?? $subject['education_level']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <p style="color: var(--text-soft); font-size: 0.9rem; margin: 16px 0;">
                    <i class="fas fa-info-circle"></i> 
                    This will create a copy of this resource in the selected dashboard. The original remains in your cloud.
                </p>
                
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="hideRepostModal()">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-share"></i> Repost
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showRepostModal(resource) {
            document.getElementById('repostResourceId').value = resource.id;
            document.getElementById('repostSourceTable').value = resource.source_table;
            document.getElementById('repostModal').classList.add('active');
        }

        function hideRepostModal() {
            document.getElementById('repostModal').classList.remove('active');
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('repostModal');
            if (event.target == modal) {
                hideRepostModal();
            }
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