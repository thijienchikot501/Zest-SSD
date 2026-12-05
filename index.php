<?php
// ZEST SSD - South Sudan's Premier Digital Learning Platform
// Updated to display all uploaded documents from primary8_resources and secondary_resources

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include ONLY the configuration file
require_once 'config/config.php';

// Check if user is logged in
$isLoggedIn = isset($_SESSION['user_id']);
$userRole = $_SESSION['role'] ?? '';
$userLevel = $_SESSION['education_level'] ?? '';
$userFullName = $_SESSION['full_name'] ?? 'User';
$userProfilePic = $_SESSION['profile_picture'] ?? '';

// Redirect logged-in users to appropriate dashboard
if ($isLoggedIn) {
    $dashboardPaths = [
        'primary' => 'dashboards/primary/dashboard.php',
        'primary8' => 'dashboards/primary/dashboard.php',
        'secondary' => 'dashboards/secondary/dashboard.php',
        'university' => 'dashboards/university/dashboard.php',
        'vocational' => 'dashboards/vocational/dashboard.php',
        'teacher' => 'dashboards/teacher/dashboard.php',
        'admin' => 'dashboards/admin/dashboard.php',
        'student' => 'dashboards/student/dashboard.php'
    ];
    
    $targetDashboard = $dashboardPaths[$userLevel] ?? $dashboardPaths[$userRole] ?? 'dashboard.php';
    header('Location: ' . $targetDashboard);
    exit();
}

// Database connection using config function
$db = null;
try {
    $db = getDBConnection(); // Use the function from config.php
} catch(PDOException $e) {
    error_log("Database connection error: " . $e->getMessage());
    // Continue without database - will show sample data
}

// Initialize data arrays
$allResources = [];
$primaryResources = [];
$secondaryResources = [];
$featuredResources = [];
$videoLessons = [];
$textbooks = [];
$recentResources = [];
$error = '';

// ============== FETCH ALL UPLOADED RESOURCES ==============
if ($db) {
    try {
        // Check if tables exist
        $tablesExist = true;
        $existingTables = [];
        try {
            $tableCheck = $db->query("SHOW TABLES");
            $existingTables = $tableCheck->fetchAll(PDO::FETCH_COLUMN);
        } catch (Exception $e) {
            $tablesExist = false;
            error_log("Error checking tables: " . $e->getMessage());
        }
        
        $requiredTables = ['primary8_resources', 'secondary_resources', 'resources'];
        foreach ($requiredTables as $table) {
            if (!in_array($table, $existingTables)) {
                $tablesExist = false;
                error_log("Warning: Table $table does not exist");
            }
        }

        // ===== 1. FETCH FROM PRIMARY8_RESOURCES TABLE (ALL DOCUMENTS) =====
        if (in_array('primary8_resources', $existingTables)) {
            try {
                $primaryStmt = $db->prepare("
                    SELECT 
                        p.id,
                        p.title,
                        p.description,
                        p.subject,
                        p.type,
                        p.file_path,
                        p.preview_image,
                        p.year,
                        p.is_textbook,
                        p.is_featured,
                        p.download_count,
                        p.view_count,
                        p.created_at,
                        'primary8' as level,
                        'primary8_resources' as source_table,
                        u.full_name as teacher_name,
                        u.profile_picture as teacher_image,
                        CASE 
                            WHEN p.is_textbook = 1 THEN 'textbook'
                            WHEN p.type = 'video' THEN 'video'
                            WHEN p.type = 'past_paper' THEN 'past_paper'
                            WHEN p.type = 'note' THEN 'note'
                            WHEN p.type = 'handout' THEN 'handout'
                            WHEN p.type = 'summary' THEN 'summary'
                            WHEN p.type = 'scheme_of_work' THEN 'scheme_of_work'
                            WHEN p.type = 'lesson_plan' THEN 'lesson_plan'
                            ELSE 'document'
                        END as resource_category,
                        CASE 
                            WHEN p.file_path LIKE '%.pdf' THEN 'PDF Document'
                            WHEN p.file_path LIKE '%.doc%' THEN 'Word Document'
                            WHEN p.file_path LIKE '%.xls%' THEN 'Excel Document'
                            WHEN p.file_path LIKE '%.ppt%' THEN 'PowerPoint'
                            WHEN p.file_path LIKE '%.txt' THEN 'Text File'
                            ELSE 'Document'
                        END as file_type
                    FROM primary8_resources p
                    LEFT JOIN users u ON p.teacher_id = u.id
                    WHERE p.status = 'published' OR p.status IS NULL
                    ORDER BY 
                        p.is_featured DESC,
                        p.created_at DESC
                    LIMIT 50
                ");
                $primaryStmt->execute();
                $primaryResources = $primaryStmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Found " . count($primaryResources) . " resources in primary8_resources table");
            } catch (Exception $e) {
                error_log("Error fetching primary8_resources: " . $e->getMessage());
                $primaryResources = [];
            }
        } else {
            $primaryResources = [];
            error_log("primary8_resources table does not exist");
        }

        // ===== 2. FETCH FROM SECONDARY_RESOURCES TABLE (ALL DOCUMENTS) =====
        if (in_array('secondary_resources', $existingTables)) {
            try {
                $secondaryStmt = $db->prepare("
                    SELECT 
                        s.id,
                        s.title,
                        s.description,
                        s.subject,
                        s.type,
                        s.file_path,
                        s.preview_image,
                        s.year,
                        s.is_textbook,
                        s.is_featured,
                        s.download_count,
                        s.view_count,
                        s.created_at,
                        'secondary' as level,
                        'secondary_resources' as source_table,
                        u.full_name as teacher_name,
                        u.profile_picture as teacher_image,
                        CASE 
                            WHEN s.is_textbook = 1 THEN 'textbook'
                            WHEN s.type = 'video' THEN 'video'
                            WHEN s.type = 'past_paper' THEN 'past_paper'
                            WHEN s.type = 'note' THEN 'note'
                            WHEN s.type = 'handout' THEN 'handout'
                            WHEN s.type = 'summary' THEN 'summary'
                            WHEN s.type = 'scheme_of_work' THEN 'scheme_of_work'
                            WHEN s.type = 'lesson_plan' THEN 'lesson_plan'
                            ELSE 'document'
                        END as resource_category,
                        CASE 
                            WHEN s.file_path LIKE '%.pdf' THEN 'PDF Document'
                            WHEN s.file_path LIKE '%.doc%' THEN 'Word Document'
                            WHEN s.file_path LIKE '%.xls%' THEN 'Excel Document'
                            WHEN s.file_path LIKE '%.ppt%' THEN 'PowerPoint'
                            WHEN s.file_path LIKE '%.txt' THEN 'Text File'
                            ELSE 'Document'
                        END as file_type
                    FROM secondary_resources s
                    LEFT JOIN users u ON s.teacher_id = u.id
                    WHERE s.status = 'published' OR s.status IS NULL
                    ORDER BY 
                        s.is_featured DESC,
                        s.created_at DESC
                    LIMIT 50
                ");
                $secondaryStmt->execute();
                $secondaryResources = $secondaryStmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Found " . count($secondaryResources) . " resources in secondary_resources table");
            } catch (Exception $e) {
                error_log("Error fetching secondary_resources: " . $e->getMessage());
                $secondaryResources = [];
            }
        } else {
            $secondaryResources = [];
            error_log("secondary_resources table does not exist");
        }

        // ===== 3. FETCH FROM MAIN RESOURCES TABLE (for backward compatibility) =====
        if (in_array('resources', $existingTables)) {
            try {
                $mainStmt = $db->prepare("
                    SELECT 
                        r.id,
                        r.title,
                        r.description,
                        r.subject,
                        r.type,
                        r.file_path,
                        r.preview_image,
                        r.year,
                        r.is_textbook,
                        r.is_featured,
                        r.download_count,
                        r.view_count,
                        r.created_at,
                        CASE 
                            WHEN r.education_level = 'primary8' THEN 'primary'
                            WHEN r.education_level = 'secondary' THEN 'secondary'
                            ELSE 'primary'
                        END as level,
                        'resources' as source_table,
                        u.full_name as teacher_name,
                        u.profile_picture as teacher_image,
                        CASE 
                            WHEN r.is_textbook = 1 THEN 'textbook'
                            WHEN r.type = 'video' THEN 'video'
                            WHEN r.type = 'past_paper' THEN 'past_paper'
                            WHEN r.type = 'note' THEN 'note'
                            ELSE 'document'
                        END as resource_category,
                        CASE 
                            WHEN r.file_path LIKE '%.pdf' THEN 'PDF Document'
                            WHEN r.file_path LIKE '%.doc%' THEN 'Word Document'
                            WHEN r.file_path LIKE '%.xls%' THEN 'Excel Document'
                            WHEN r.file_path LIKE '%.ppt%' THEN 'PowerPoint'
                            ELSE 'Document'
                        END as file_type
                    FROM resources r
                    LEFT JOIN users u ON r.teacher_id = u.id
                    WHERE (r.status = 'published' OR r.status IS NULL)
                      AND r.education_level IN ('primary8', 'secondary')
                      AND (r.expiry_date IS NULL OR r.expiry_date >= CURDATE())
                    ORDER BY 
                        r.is_featured DESC,
                        r.created_at DESC
                    LIMIT 50
                ");
                $mainStmt->execute();
                $mainResources = $mainStmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Found " . count($mainResources) . " resources in main resources table");
            } catch (Exception $e) {
                error_log("Error fetching resources: " . $e->getMessage());
                $mainResources = [];
            }
        } else {
            $mainResources = [];
        }

        // ===== 4. FETCH FROM VIDEOS TABLE (if exists) =====
        if (in_array('videos', $existingTables)) {
            try {
                $videoStmt = $db->prepare("
                    SELECT 
                        v.id,
                        v.title,
                        v.description,
                        v.subject,
                        'video' as type,
                        v.file_path,
                        v.thumbnail as preview_image,
                        v.duration,
                        v.created_at,
                        CASE 
                            WHEN v.education_level = 'primary8' THEN 'primary'
                            WHEN v.education_level = 'secondary' THEN 'secondary'
                            ELSE 'primary'
                        END as level,
                        'videos' as source_table,
                        u.full_name as teacher_name,
                        u.profile_picture as teacher_image,
                        'video' as resource_category,
                        0 as is_textbook,
                        v.is_featured,
                        v.view_count,
                        v.download_count,
                        'Video' as file_type
                    FROM videos v
                    LEFT JOIN users u ON v.teacher_id = u.id
                    WHERE (v.status = 'published' OR v.status IS NULL)
                      AND v.education_level IN ('primary8', 'secondary')
                    ORDER BY 
                        v.is_featured DESC,
                        v.created_at DESC
                    LIMIT 30
                ");
                $videoStmt->execute();
                $videoResources = $videoStmt->fetchAll(PDO::FETCH_ASSOC);
                error_log("Found " . count($videoResources) . " videos");
            } catch (Exception $e) {
                error_log("Videos table query failed: " . $e->getMessage());
                $videoResources = [];
            }
        } else {
            $videoResources = [];
        }

        // ===== MERGE ALL RESOURCES =====
        $allResources = array_merge(
            $primaryResources, 
            $secondaryResources, 
            $mainResources ?? [],
            $videoResources ?? []
        );
        
        error_log("Total resources before deduplication: " . count($allResources));

        // Remove duplicates by ID and title to avoid showing same resource multiple times
        $uniqueResources = [];
        $seenKeys = [];
        
        foreach ($allResources as $resource) {
            // Create a unique key using ID and source table
            $key = ($resource['id'] ?? '') . '_' . ($resource['source_table'] ?? 'unknown');
            
            if (!isset($seenKeys[$key])) {
                $seenKeys[$key] = true;
                $uniqueResources[] = $resource;
            }
        }
        
        $allResources = $uniqueResources;
        error_log("Total resources after deduplication: " . count($allResources));

        // Sort by created_at (newest first) and is_featured
        usort($allResources, function($a, $b) {
            $aFeatured = isset($a['is_featured']) ? (int)$a['is_featured'] : 0;
            $bFeatured = isset($b['is_featured']) ? (int)$b['is_featured'] : 0;
            
            if ($aFeatured != $bFeatured) {
                return $bFeatured - $aFeatured;
            }
            
            $aTime = isset($a['created_at']) ? strtotime($a['created_at']) : 0;
            $bTime = isset($b['created_at']) ? strtotime($b['created_at']) : 0;
            
            return $bTime - $aTime;
        });

        // Separate resources by category
        foreach ($allResources as $resource) {
            $category = $resource['resource_category'] ?? 'document';
            
            if ($category === 'video') {
                $videoLessons[] = $resource;
            } elseif ($category === 'textbook' || (!empty($resource['is_textbook']))) {
                $textbooks[] = $resource;
            }
            
            if (!empty($resource['is_featured'])) {
                $featuredResources[] = $resource;
            }
        }

        // Get recent resources (last 12)
        $recentResources = array_slice($allResources, 0, 12);
        
        // If we have featured resources, use those; otherwise use recent
        if (count($featuredResources) < 8) {
            $featuredResources = array_slice($allResources, 0, 8);
        }

        // Also separate by level for display
        foreach ($allResources as $resource) {
            if ($resource['level'] === 'primary' || $resource['level'] === 'primary8') {
                $primaryResources[] = $resource;
            } else {
                $secondaryResources[] = $resource;
            }
        }

    } catch (Exception $e) {
        $error = "Database error: " . $e->getMessage();
        error_log("ZEST SSD Homepage Error: " . $e->getMessage());
        
        // Generate sample data for development/testing
        $sampleSubjects = ['Mathematics', 'English', 'Science', 'History', 'Geography', 'Physics', 'Chemistry', 'Biology'];
        for ($i = 1; $i <= 12; $i++) {
            $subject = $sampleSubjects[array_rand($sampleSubjects)];
            $level = ($i % 2 == 0) ? 'primary' : 'secondary';
            $allResources[] = [
                'id' => $i,
                'title' => $subject . ' ' . ($i % 3 == 0 ? 'Video Lesson' : 'Study Notes') . ' - Grade ' . rand(1, 8),
                'description' => 'Comprehensive learning material for ' . $subject . ' aligned with South Sudan curriculum',
                'subject' => $subject,
                'type' => ($i % 3 == 0) ? 'video' : 'document',
                'file_path' => '/uploads/sample_' . $i . '.pdf',
                'preview_image' => null,
                'is_textbook' => ($i % 3 == 2) ? 1 : 0,
                'is_featured' => ($i <= 4) ? 1 : 0,
                'level' => $level,
                'source_table' => 'sample',
                'resource_category' => ($i % 3 == 0) ? 'video' : (($i % 3 == 2) ? 'textbook' : 'document'),
                'file_type' => ($i % 3 == 0) ? 'Video' : 'PDF Document',
                'teacher_name' => ['Dr. Akot', 'Prof. Nyibol', 'Mr. Deng', 'Mrs. Ajak', 'Dr. Garang', 'Ms. Apiyo'][$i % 6],
                'teacher_image' => null,
                'download_count' => rand(100, 2000),
                'view_count' => rand(500, 5000),
                'created_at' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 60) . ' days')),
                'year' => rand(1, 8)
            ];
        }
        
        $videoLessons = array_filter($allResources, fn($r) => ($r['resource_category'] ?? '') === 'video');
        $textbooks = array_filter($allResources, fn($r) => ($r['resource_category'] ?? '') === 'textbook');
        $featuredResources = array_slice($allResources, 0, 8);
        $recentResources = array_slice($allResources, 0, 12);
    }
} else {
    // No database connection - show sample data
    $sampleSubjects = ['Mathematics', 'English', 'Science', 'History', 'Geography', 'Physics', 'Chemistry', 'Biology'];
    for ($i = 1; $i <= 12; $i++) {
        $subject = $sampleSubjects[array_rand($sampleSubjects)];
        $level = ($i % 2 == 0) ? 'primary' : 'secondary';
        $allResources[] = [
            'id' => $i,
            'title' => $subject . ' ' . ($i % 3 == 0 ? 'Video Lesson' : 'Study Notes') . ' - Grade ' . rand(1, 8),
            'description' => 'Comprehensive learning material for ' . $subject . ' aligned with South Sudan curriculum',
            'subject' => $subject,
            'type' => ($i % 3 == 0) ? 'video' : 'document',
            'file_path' => '/uploads/sample_' . $i . '.pdf',
            'preview_image' => null,
            'is_textbook' => ($i % 3 == 2) ? 1 : 0,
            'is_featured' => ($i <= 4) ? 1 : 0,
            'level' => $level,
            'source_table' => 'sample',
            'resource_category' => ($i % 3 == 0) ? 'video' : (($i % 3 == 2) ? 'textbook' : 'document'),
            'file_type' => ($i % 3 == 0) ? 'Video' : 'PDF Document',
            'teacher_name' => ['Dr. Akot', 'Prof. Nyibol', 'Mr. Deng', 'Mrs. Ajak', 'Dr. Garang', 'Ms. Apiyo'][$i % 6],
            'teacher_image' => null,
            'download_count' => rand(100, 2000),
            'view_count' => rand(500, 5000),
            'created_at' => date('Y-m-d H:i:s', strtotime('-' . rand(1, 60) . ' days')),
            'year' => rand(1, 8)
        ];
    }
    
    $videoLessons = array_filter($allResources, fn($r) => ($r['resource_category'] ?? '') === 'video');
    $textbooks = array_filter($allResources, fn($r) => ($r['resource_category'] ?? '') === 'textbook');
    $featuredResources = array_slice($allResources, 0, 8);
    $recentResources = array_slice($allResources, 0, 12);
}

// Helper functions
if (!function_exists('getResourcePreview')) {
    function getResourcePreview($resource) {
        if (!empty($resource['preview_image'])) return $resource['preview_image'];
        if (!empty($resource['thumbnail_path'])) return $resource['thumbnail_path'];
        
        $subject = $resource['subject'] ?? 'General';
        $level = $resource['level'] ?? 'primary';
        $color = $level === 'primary' ? '0F47AF' : '078930';
        $type = $resource['resource_category'] ?? 'document';
        
        // Use different placeholder images based on type
        if ($type === 'video') {
            return 'https://placehold.co/600x400/' . $color . '/white?text=Video+Lesson';
        } elseif ($type === 'textbook') {
            return 'https://placehold.co/600x400/' . $color . '/white?text=Textbook';
        } elseif ($type === 'past_paper') {
            return 'https://placehold.co/600x400/' . $color . '/white?text=Past+Paper';
        } else {
            return 'https://placehold.co/600x400/' . $color . '/white?text=' . urlencode($subject);
        }
    }
}

if (!function_exists('formatFileSize')) {
    function formatFileSize($bytes) {
        if (!is_numeric($bytes) || $bytes == 0) return '2.4 MB'; // Default size
        $units = ['B', 'KB', 'MB', 'GB'];
        $i = floor(log($bytes, 1024));
        return round($bytes / pow(1024, $i), 1) . ' ' . $units[$i];
    }
}

if (!function_exists('getResourceType')) {
    function getResourceType($resource) {
        $type = $resource['type'] ?? 'document';
        $typeMap = [
            'video' => 'Video',
            'video_lesson' => 'Video',
            'pdf' => 'PDF',
            'past_paper' => 'Past Paper',
            'quiz' => 'Quiz',
            'assignment' => 'Assignment',
            'notes' => 'Notes',
            'handout' => 'Handout',
            'summary' => 'Summary',
            'scheme_of_work' => 'Scheme of Work',
            'lesson_plan' => 'Lesson Plan',
            'document' => 'Document',
            'link' => 'Link',
            'textbook' => 'Textbook'
        ];
        return $typeMap[$type] ?? ucfirst($type);
    }
}

if (!function_exists('getLevelColor')) {
    function getLevelColor($level) {
        return $level === 'primary' ? '#0F47AF' : '#078930';
    }
}

if (!function_exists('getFileIcon')) {
    function getFileIcon($filePath) {
        if (empty($filePath)) return 'fa-file-alt';
        
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        
        $icons = [
            'pdf' => 'fa-file-pdf',
            'doc' => 'fa-file-word',
            'docx' => 'fa-file-word',
            'xls' => 'fa-file-excel',
            'xlsx' => 'fa-file-excel',
            'ppt' => 'fa-file-powerpoint',
            'pptx' => 'fa-file-powerpoint',
            'txt' => 'fa-file-alt',
            'mp4' => 'fa-video',
            'webm' => 'fa-video',
            'jpg' => 'fa-file-image',
            'jpeg' => 'fa-file-image',
            'png' => 'fa-file-image',
            'gif' => 'fa-file-image'
        ];
        
        return $icons[$ext] ?? 'fa-file-alt';
    }
}

$currentYear = date('Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ZEST SSD - South Sudan's Premier Digital Learning Platform</title>
    <meta name="description" content="Access thousands of premium educational resources including textbooks, video lessons, and past papers. Join South Sudan's leading digital learning platform.">
    
    <!-- Performance Optimizations -->
    <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>
    <link rel="preconnect" href="https://cdnjs.cloudflare.com" crossorigin>
    <link rel="dns-prefetch" href="https://fonts.googleapis.com">
    <link rel="dns-prefetch" href="https://cdnjs.cloudflare.com">
    <link rel="preload" as="image" href="assests/Images/ty.png">
    
    <!-- Font Awesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">
    
    <!-- Tailwind CSS via CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gold: #FCDD09;
            --dark: #0f172a;
            --light: #f8fafc;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
        }

        body {
            font-family: 'Inter', sans-serif;
        }

        /* Custom animations */
        @keyframes ping {
            75%, 100% {
                transform: scale(2);
                opacity: 0;
            }
        }
        
        .animate-ping {
            animation: ping 1s cubic-bezier(0, 0, 0.2, 1) infinite;
        }

        /* Gradient text */
        .gradient-text {
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        /* Hover animations */
        .hover-scale {
            transition: transform 0.3s ease;
        }
        .hover-scale:hover {
            transform: scale(1.02);
        }

        /* Live indicator */
        .live-indicator {
            position: relative;
            display: inline-flex;
        }
        .live-indicator::before {
            content: '';
            position: absolute;
            width: 8px;
            height: 8px;
            background-color: #10b981;
            border-radius: 50%;
            animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite;
        }

        /* Custom scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        ::-webkit-scrollbar-thumb {
            background: var(--gradient);
            border-radius: 4px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: var(--primary);
        }

        /* Sticky navbar */
        .navbar-sticky {
            transition: all 0.3s ease;
        }
        .navbar-scrolled {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }

        /* Resource card styles */
        .resource-card {
            transition: all 0.3s ease;
            position: relative;
        }
        .resource-card:hover {
            transform: translateY(-5px);
        }

        /* Level badges */
        .level-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.65rem;
            font-weight: 600;
            color: white;
            z-index: 10;
        }
        .level-primary {
            background-color: #0F47AF;
        }
        .level-secondary {
            background-color: #078930;
        }
        
        /* Type badge */
        .type-badge {
            position: absolute;
            top: 10px;
            left: 10px;
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.65rem;
            font-weight: 600;
            background: rgba(0,0,0,0.6);
            color: white;
            z-index: 10;
            backdrop-filter: blur(4px);
        }

        /* Document icon */
        .document-icon {
            font-size: 2rem;
            color: #0F47AF;
        }

        /* Empty state */
        .empty-state {
            text-align: center;
            padding: 40px;
            background: #f9f9f9;
            border-radius: 12px;
            color: #666;
        }

        /* Footer styles */
        .footer-item {
            cursor: pointer;
        }
        .footer-link, .footer-contact {
            cursor: pointer;
            transition: all 0.3s ease;
        }
        .footer-link:hover, .footer-contact:hover {
            color: white;
            transform: translateX(5px);
        }
        .footer-item {
            transition: all 0.3s ease;
        }
        .footer-item:hover {
            transform: translateY(-2px);
        }
        
        /* About Us link should not trigger login redirect */
        .about-link, .about-link:hover {
            cursor: pointer;
        }
    
        /* Typing indicator animation */
        .typing-indicator {
            display: inline-flex;
            gap: 2px;
            font-style: italic;
            color: #9ca3af;
        }
        .typing-indicator::after {
            content: '';
            animation: typingDots 1.5s infinite;
        }
        @keyframes typingDots {
            0%, 20% { content: '.'; }
            40% { content: '..'; }
            60%, 100% { content: '...'; }
        }

        /* Live room card hover effects */
        .live-room-card:hover {
            transform: translateY(-4px);
        }

        /* Pulse animation for live indicators */
        @keyframes livePulse {
            0%, 100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.4); }
            50% { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
        }
        .live-pulse {
            animation: livePulse 2s infinite;
        }

        /* Live Activity Feed Styles */
        .feed-item {
            transition: all 0.2s ease;
        }
        .feed-item:hover {
            background-color: #f9fafb;
        }
        .live-badge {
            background: linear-gradient(135deg, #DA121A 0%, #FF4D4D 100%);
        }
        .community-card {
            transition: all 0.3s ease;
        }
        .community-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }
        .online-indicator {
            position: relative;
        }
        .online-indicator::after {
            content: '';
            position: absolute;
            bottom: 2px;
            right: 2px;
            width: 10px;
            height: 10px;
            background-color: #10b981;
            border: 2px solid white;
            border-radius: 50%;
        }
        .message-bubble {
            position: relative;
            background: #f3f4f6;
            border-radius: 18px 18px 18px 4px;
        }
        .message-bubble::before {
            content: '';
            position: absolute;
            left: -8px;
            top: 10px;
            width: 0;
            height: 0;
            border-top: 8px solid transparent;
            border-bottom: 8px solid transparent;
            border-right: 8px solid #f3f4f6;
        }
        
        /* Instructor card styles */
        .instructor-card {
            transition: all 0.3s ease;
        }
        .instructor-card:hover {
            transform: translateY(-8px);
        }
        
        /* Profile Edit Modal */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.7);
            z-index: 2000;
            display: none;
            align-items: center;
            justify-content: center;
        }
        
        .modal-overlay.show {
            display: flex;
        }
        
        .profile-modal {
            background: white;
            border-radius: 20px;
            max-width: 500px;
            width: 90%;
            padding: 24px;
            animation: slideUp 0.3s ease;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .profile-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            margin: 0 auto 16px;
            border: 3px solid #0F47AF;
        }
        
        /* Profile picture hover effect */
        .profile-picture-container {
            position: relative;
            cursor: pointer;
        }
        
        .profile-picture-container:hover .profile-edit-overlay {
            opacity: 1;
        }
        
        .profile-edit-overlay {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            background: rgba(0,0,0,0.7);
            color: white;
            text-align: center;
            padding: 4px;
            font-size: 10px;
            opacity: 0;
            transition: opacity 0.3s;
            border-radius: 0 0 50% 50%;
        }
        
        /* Live Activity Updates */
        .activity-feed-update {
            animation: highlight 1s ease;
        }
        
        @keyframes highlight {
            0%, 100% { background: transparent; }
            50% { background: #fef3c7; }
        }
        
        /* Image optimization */
        img {
            background-color: #f3f4f6;
        }
        
        /* Line clamp for titles */
        .line-clamp-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
    </style>
</head>
<body class="bg-white text-gray-900 antialiased">
    <!-- Navbar -->
    <nav class="fixed top-0 left-0 right-0 z-50 navbar-sticky bg-white/95 backdrop-blur-md border-b border-gray-200" id="navbar">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16">
                <!-- Logo -->
                <a href="index.php" class="flex items-center gap-2">
                    <div class="w-10 h-10 bg-gradient-to-r from-[#0F47AF] via-[#078930] to-[#DA121A] rounded-lg flex items-center justify-center">
                        <i class="fas fa-graduation-cap text-white text-xl"></i>
                    </div>
                    <span class="text-xl font-bold gradient-text">ZEST SSD</span>
                </a>

                <!-- Search Bar -->
                <div class="hidden md:flex flex-1 max-w-md mx-8">
                    <div class="relative w-full">
                        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
                        <input type="text" placeholder="Search for resources..." 
                               class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-full focus:outline-none focus:ring-2 focus:ring-[#0F47AF] focus:border-transparent">
                    </div>
                </div>

                <!-- Right Side Navigation -->
                <div class="flex items-center gap-4">
                    <a href="teach.php" class="hidden lg:inline-flex text-sm font-medium text-gray-700 hover:text-[#0F47AF]">Teach</a>
                    
                    <!-- Profile with Edit Capability -->
                    <div class="relative profile-picture-container">
                        <img id="profileImage" 
                             src="<?php echo !empty($userProfilePic) ? $userProfilePic : 'assests/Images/default-avatar.png'; ?>" 
                             alt="Profile" 
                             class="w-10 h-10 rounded-full border-2 border-gray-200 object-cover cursor-pointer"
                             loading="lazy"
                             onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'40\' height=\'40\' viewBox=\'0 0 40 40\'%3E%3Crect width=\'40\' height=\'40\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'16\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3EUser%3C/text%3E%3C/svg%3E'"
                             onclick="openProfileModal()">
                        <div class="profile-edit-overlay" onclick="openProfileModal()">
                            <i class="fas fa-camera text-xs"></i> Edit
                        </div>
                    </div>
                    
                    <button class="md:hidden p-2 text-gray-600">
                        <i class="fas fa-bars text-lg"></i>
                    </button>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="relative bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white overflow-hidden pt-20">
        <!-- Animated background elements -->
        <div class="absolute inset-0 overflow-hidden">
            <div class="absolute top-20 left-10 w-72 h-72 bg-blue-400 rounded-full mix-blend-multiply filter blur-xl opacity-20 animate-pulse"></div>
            <div class="absolute bottom-20 right-10 w-96 h-96 bg-green-400 rounded-full mix-blend-multiply filter blur-xl opacity-20 animate-pulse" style="animation-delay: 1s"></div>
        </div>

        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-20 relative z-10">
            <div class="grid md:grid-cols-2 gap-12 items-center">
                <div data-aos="fade-right">
                    <div class="inline-flex items-center gap-2 bg-white/10 backdrop-blur-sm px-4 py-2 rounded-full mb-6">
                        <i class="fas fa-chart-line text-sm"></i>
                        <span class="text-sm">Over <?php echo number_format(count($allResources) ?: 5000); ?>+ resources available</span>
                    </div>
                    
                    <h1 class="text-4xl md:text-5xl lg:text-6xl font-bold mb-6">
                        Learn Without Limits
                    </h1>
                    <p class="text-xl mb-8 text-blue-100">
                        Access thousands of textbooks, video lessons, and past papers for Primary and Secondary education in South Sudan.
                    </p>
                    <div class="flex flex-wrap gap-4 mb-8">
                        <a href="signup.php" class="px-8 py-3 bg-white text-[#0F47AF] font-semibold rounded-full hover:shadow-lg transition-all hover-scale">
                            Start Learning
                        </a>
                        <a href="#resources" class="px-8 py-3 bg-transparent border-2 border-white text-white font-semibold rounded-full hover:bg-white/10 transition-all">
                            Browse Resources
                        </a>
                    </div>

                    <!-- Stats -->
                    <div class="grid grid-cols-3 gap-6 mt-12">
                        <div data-aos="fade-up" data-aos-delay="200">
                            <div class="flex items-center gap-2 mb-1">
                                <i class="fas fa-book-open"></i>
                                <span class="text-2xl font-bold"><?php echo number_format(count($allResources) ?: 5000); ?>+</span>
                            </div>
                            <p class="text-sm text-blue-100">Resources</p>
                        </div>
                        <div data-aos="fade-up" data-aos-delay="300">
                            <div class="flex items-center gap-2 mb-1">
                                <i class="fas fa-video"></i>
                                <span class="text-2xl font-bold"><?php echo number_format(count($videoLessons) ?: 500); ?>+</span>
                            </div>
                            <p class="text-sm text-blue-100">Video Lessons</p>
                        </div>
                        <div data-aos="fade-up" data-aos-delay="400">
                            <div class="flex items-center gap-2 mb-1">
                                <i class="fas fa-book"></i>
                                <span class="text-2xl font-bold"><?php echo number_format(count($textbooks) ?: 300); ?>+</span>
                            </div>
                            <p class="text-sm text-blue-100">Textbooks</p>
                        </div>
                    </div>
                </div>
                
                <!-- Featured Image -->
                <div data-aos="fade-left" class="hidden md:block">
                    <div class="relative rounded-2xl overflow-hidden shadow-2xl transform hover:scale-105 transition-all duration-500">
                        <img src="assests/Images/ty.png" alt="ZEST SSD - Empowering Education Platform" 
                             class="w-full h-auto"
                             loading="eager"
                             width="800"
                             height="600"
                             onerror="this.src='https://placehold.co/800x600/0F47AF/white?text=ZEST+SSD%0AEMPOWERING+EDUCATION'">
                        
                        <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/80 to-transparent p-6 text-white">
                            <h3 class="text-2xl font-bold mb-1">EMPOWERING EDUCATION</h3>
                            <p class="text-sm flex items-center gap-2">
                                <i class="fas fa-graduation-cap text-[#FCDD09]"></i>
                                South Sudan's Digital Learning Revolution
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- EXACT LIVE ACTIVITY SECTION FROM THE IMAGE -->
    <section class="py-12 bg-gray-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-3 gap-8">
                <!-- Main Live Feed Column (2/3 width) -->
                <div class="lg:col-span-2" data-aos="fade-right">
                    <div class="flex items-center justify-between mb-6">
                        <h2 class="text-2xl font-bold flex items-center gap-3">
                            <span class="relative flex h-3 w-3">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-red-500 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-3 w-3 bg-red-600"></span>
                            </span>
                            Live Activity
                        </h2>
                        <span class="text-sm text-gray-500">Last updated: Just now</span>
                    </div>

                    <!-- Feed Container - Using Local Images -->
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden feed-container">
                        <!-- Feed Item 1 - Girls shared Biology -->
                        <div class="p-5 border-b border-gray-200 feed-item">
                            <div class="flex items-start gap-4">
                                <div class="flex -space-x-3 flex-shrink-0">
                                    <img src="assests/Images/sbt.png" 
                                         alt="Student"
                                         class="w-12 h-12 rounded-full border-2 border-white shadow-sm object-cover"
                                         loading="lazy"
                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'48\' height=\'48\' viewBox=\'0 0 48 48\'%3E%3Crect width=\'48\' height=\'48\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'20\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3ES%3C/text%3E%3C/svg%3E'">
                                    <img src="assests/Images/nati.png" 
                                         alt="Student"
                                         class="w-12 h-12 rounded-full border-2 border-white shadow-sm object-cover"
                                         loading="lazy"
                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'48\' height=\'48\' viewBox=\'0 0 48 48\'%3E%3Crect width=\'48\' height=\'48\' fill=\'%23078930\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'20\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3EN%3C/text%3E%3C/svg%3E'">
                                    <img src="assests/Images/chul.png" 
                                         alt="Student"
                                         class="w-12 h-12 rounded-full border-2 border-white shadow-sm object-cover"
                                         loading="lazy"
                                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'48\' height=\'48\' viewBox=\'0 0 48 48\'%3E%3Crect width=\'48\' height=\'48\' fill=\'%23DA121A\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'20\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3EC%3C/text%3E%3C/svg%3E'">
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="font-semibold text-gray-900">Girls shared "Biology"</span>
                                        <span class="px-2 py-0.5 live-badge text-white text-xs font-bold rounded-full">LIVE</span>
                                    </div>
                                    <p class="text-gray-600 text-sm flex items-center gap-2">
                                        <i class="fas fa-diagram-project text-gray-400 text-xs"></i>
                                        <span>Diagrams • Just now</span>
                                    </p>
                                    <div class="mt-3 bg-gray-50 rounded-lg p-3 border-l-4 border-red-500">
                                        <div class="flex items-center gap-2 text-xs text-gray-500 mb-1">
                                            <span class="font-medium text-gray-700">Chuol Gatbel:</span>
                                            <span>"Check out the mitochondria diagram I just added!"</span>
                                        </div>
                                        <div class="flex items-center gap-2 text-xs text-gray-500">
                                            <span class="font-medium text-gray-700">Gatluak K:</span>
                                            <span>"Perfect for tomorrow's test! 🙌"</span>
                                            <span class="text-[10px] text-gray-400">2s ago</span>
                                        </div>
                                    </div>
                                </div>
                                <button class="px-4 py-1.5 bg-red-500 text-white text-sm font-medium rounded-full hover:bg-red-600 transition-colors shadow-sm" onclick="redirectToLogin()">
                                    Join Live
                                </button>
                            </div>
                        </div>

                        <!-- Feed Item 2 -->
                        <div class="p-5 border-b border-gray-200 feed-item">
                            <div class="flex items-start gap-4">
                                <img src="assests/Images/gt.png" 
                                     alt="Gatjang Wuor"
                                     class="w-12 h-12 rounded-full border-2 border-white shadow-sm object-cover flex-shrink-0"
                                     loading="lazy"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'48\' height=\'48\' viewBox=\'0 0 48 48\'%3E%3Crect width=\'48\' height=\'48\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'20\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3EG%3C/text%3E%3C/svg%3E'">
                                <div class="flex-1">
                                    <p class="text-gray-900 mb-1">
                                        <span class="font-semibold">Gatjang Wuor.</span> 
                                        <span class="text-gray-600">from University of Nairobi downloaded</span>
                                        <span class="font-semibold text-[#0F47AF]"> "Computer Science Notes 2024"</span>
                                    </p>
                                    <div class="flex items-center gap-4 text-sm">
                                        <span class="text-gray-500">2 minutes ago</span>
                                        <span class="flex items-center gap-1 text-gray-400"><i class="far fa-file-pdf text-red-500"></i> PDF • 12.4 MB</span>
                                    </div>
                                    <div class="mt-2 flex items-center gap-2">
                                        <div class="w-32 h-1.5 bg-gray-200 rounded-full overflow-hidden">
                                            <div class="h-full bg-green-500 rounded-full" style="width: 45%"></div>
                                        </div>
                                        <span class="text-xs text-gray-500">45 downloads</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Feed Item 3 -->
                        <div class="p-5 feed-item">
                            <div class="flex items-start gap-4">
                                <img src="assests/Images/sb.png" 
                                     alt="Sebit Riek"
                                     class="w-12 h-12 rounded-full border-2 border-white shadow-sm object-cover flex-shrink-0"
                                     loading="lazy"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'48\' height=\'48\' viewBox=\'0 0 48 48\'%3E%3Crect width=\'48\' height=\'48\' fill=\'%23078930\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'20\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3ES%3C/text%3E%3C/svg%3E'">
                                <div class="flex-1">
                                    <p class="text-gray-900 mb-1">
                                        <span class="font-semibold">Sebit Riek</span> 
                                        <span class="text-gray-600">from JKUAT uploaded</span>
                                        <span class="font-semibold text-[#078930]"> "KCSE Mathematics Past Papers"</span>
                                    </p>
                                    <div class="flex items-center gap-4 text-sm">
                                        <span class="text-gray-500">15 minutes ago</span>
                                        <span class="flex items-center gap-1 text-gray-400"><i class="fas fa-layer-group text-blue-500"></i> 8 files</span>
                                    </div>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <span class="px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-md">2019</span>
                                        <span class="px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-md">2020</span>
                                        <span class="px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-md">2021</span>
                                        <span class="px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-md">2022</span>
                                        <span class="px-2 py-1 bg-blue-50 text-blue-600 text-xs rounded-md">2023</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-4 text-right">
                        <a href="#" onclick="redirectToLogin(); return false;" class="text-sm text-[#0F47AF] hover:underline inline-flex items-center gap-1">
                            View all activity <i class="fas fa-arrow-right text-xs"></i>
                        </a>
                    </div>
                </div>

                <!-- Recent Community Feedback Column -->
                <div class="lg:col-span-1" data-aos="fade-left">
                    <h3 class="text-lg font-semibold text-gray-700 mb-6">Recent Community Feedback</h3>
                    
                    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 community-card">
                        <div class="flex items-start gap-3 mb-3">
                            <div class="relative online-indicator">
                                <img src="assests/Images/tut.png" 
                                     alt="Tutkuach Kuol"
                                     class="w-14 h-14 rounded-full border-2 border-white shadow-sm object-cover"
                                     loading="lazy"
                                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'56\' height=\'56\' viewBox=\'0 0 56 56\'%3E%3Crect width=\'56\' height=\'56\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'24\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3ET%3C/text%3E%3C/svg%3E'">
                                <span class="absolute bottom-0 right-0 w-3.5 h-3.5 bg-green-500 border-2 border-white rounded-full"></span>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="font-semibold text-gray-900">Tutkuach Kuol.</span>
                                    <span class="text-xs text-gray-500">2 hours ago</span>
                                </div>
                                <p class="text-sm text-gray-600 mb-2">Medicine Student</p>
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-1 bg-blue-100 text-blue-700 text-xs font-medium rounded-full">142</span>
                                    <span class="text-xs text-gray-500">people found this helpful</span>
                                </div>
                            </div>
                        </div>
                        
                        <div class="relative mt-4">
                            <i class="fas fa-quote-left absolute -top-2 -left-1 text-2xl text-gray-300"></i>
                            <p class="text-gray-700 text-sm leading-relaxed pl-6 pt-1">
                                "Found all the medical resources I needed for my finals. The biochemistry notes are particularly helpful."
                            </p>
                        </div>
                        
                        <div class="flex flex-wrap gap-2 mt-4 pt-3 border-t border-gray-100">
                            <span class="px-3 py-1 bg-purple-100 text-purple-700 text-xs rounded-full">📚 Biochemistry</span>
                            <span class="px-3 py-1 bg-blue-100 text-blue-700 text-xs rounded-full">🩺 Medical</span>
                            <span class="px-3 py-1 bg-orange-100 text-orange-700 text-xs rounded-full">📝 Finals</span>
                        </div>
                    </div>

                    <div class="mt-4 text-center">
                        <a href="#" onclick="redirectToLogin(); return false;" class="text-sm text-gray-500 hover:text-[#0F47AF] transition-colors inline-flex items-center gap-1">
                            See more feedback <i class="fas fa-arrow-right text-xs"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Categories Section -->
    <section class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Browse by <span class="gradient-text">Subject</span>
                </h2>
                <p class="text-lg text-gray-600">
                    Find resources for your specific subject and level
                </p>
            </div>
            
            <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                <?php 
                $subjectCategories = [
                    ['icon' => 'fa-calculator', 'name' => 'Mathematics', 'count' => rand(50, 200), 'color' => '#0F47AF'],
                    ['icon' => 'fa-language', 'name' => 'English', 'count' => rand(50, 200), 'color' => '#078930'],
                    ['icon' => 'fa-flask', 'name' => 'Science', 'count' => rand(50, 200), 'color' => '#DA121A'],
                    ['icon' => 'fa-globe-africa', 'name' => 'Social Studies', 'count' => rand(30, 150), 'color' => '#FCDD09'],
                    ['icon' => 'fa-atom', 'name' => 'Physics', 'count' => rand(20, 100), 'color' => '#0F47AF'],
                    ['icon' => 'fa-dna', 'name' => 'Biology', 'count' => rand(20, 100), 'color' => '#078930'],
                    ['icon' => 'fa-flask', 'name' => 'Chemistry', 'count' => rand(20, 100), 'color' => '#DA121A'],
                    ['icon' => 'fa-landmark', 'name' => 'History', 'count' => rand(20, 100), 'color' => '#FCDD09'],
                ];
                
                foreach ($subjectCategories as $index => $category): ?>
                <div class="category-card bg-white p-6 rounded-xl shadow-sm hover:shadow-md transition-all cursor-pointer border border-gray-100 relative overflow-hidden group"
                     data-aos="fade-up" data-aos-delay="<?php echo $index * 50; ?>"
                     onclick="window.location.href='login.php?redirect=subjects.php?subject=<?php echo urlencode($category['name']); ?>'">
                    <div class="absolute inset-0 bg-gradient-to-br from-blue-50 to-purple-50 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                    <div class="flex flex-col items-center text-center relative z-10">
                        <div class="w-14 h-14 rounded-xl flex items-center justify-center mb-4 group-hover:scale-110 group-hover:rotate-3 transition-all"
                             style="background-color: <?php echo $category['color']; ?>20;">
                            <i class="fas <?php echo $category['icon']; ?> text-2xl" style="color: <?php echo $category['color']; ?>"></i>
                        </div>
                        <h3 class="font-semibold mb-2"><?php echo $category['name']; ?></h3>
                        <p class="text-sm text-gray-500"><?php echo $category['count']; ?> resources</p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Live Study Rooms Section -->
    <section class="py-12 bg-gradient-to-b from-gray-50 to-white overflow-hidden">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-10" data-aos="fade-up">
                <div class="inline-flex items-center gap-2 bg-green-100 text-green-800 px-4 py-2 rounded-full mb-4">
                    <span class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-green-500 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-green-600"></span>
                    </span>
                    <span class="text-sm font-semibold">Live Now</span>
                </div>
                <h2 class="text-3xl md:text-4xl font-bold mb-3">
                    Students <span class="gradient-text">Collaborating</span> Right Now
                </h2>
                <p class="text-lg text-gray-600 max-w-2xl mx-auto">
                    Join live study rooms where students discuss, solve problems, and share ideas in real-time
                </p>
            </div>

            <div class="grid md:grid-cols-3 gap-6 mb-8">
                <!-- Room 1 -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-lg transition-all cursor-pointer group"
                     data-aos="fade-up" data-aos-delay="100"
                     onclick="window.location.href='login.php?redirect=study-rooms.php?room=math'">
                    <div class="bg-gradient-to-r from-[#0F47AF] to-blue-600 p-4 text-white">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-calculator text-xl"></i>
                                <span class="font-semibold">Mathematics Lab</span>
                            </div>
                            <div class="flex items-center gap-1 bg-white/20 px-2 py-1 rounded-full text-xs">
                                <span class="w-1.5 h-1.5 bg-green-400 rounded-full animate-pulse"></span>
                                <span>Live</span>
                            </div>
                        </div>
                        <p class="text-xs text-blue-100">Solving Primary 8 Algebra Problems</p>
                    </div>
                    <div class="p-4">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex -space-x-2">
                                <img src="assests/Images/sbt.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/sb.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/gk.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <div class="w-8 h-8 rounded-full border-2 border-white bg-gray-100 flex items-center justify-center text-xs font-semibold text-gray-600">+5</div>
                            </div>
                            <span class="text-xs text-gray-500">8 students active</span>
                        </div>
                        <button class="w-full py-2 bg-gradient-to-r from-[#0F47AF] to-blue-600 text-white rounded-lg text-sm font-medium hover:shadow-md transition-all flex items-center justify-center gap-2">
                            <i class="fas fa-sign-in-alt"></i>
                            Join Discussion
                        </button>
                    </div>
                </div>

                <!-- Room 2 -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-lg transition-all cursor-pointer group"
                     data-aos="fade-up" data-aos-delay="200"
                     onclick="window.location.href='login.php?redirect=study-rooms.php?room=science'">
                    <div class="bg-gradient-to-r from-[#078930] to-green-600 p-4 text-white">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-flask text-xl"></i>
                                <span class="font-semibold">Science Hub</span>
                            </div>
                            <div class="flex items-center gap-1 bg-white/20 px-2 py-1 rounded-full text-xs">
                                <span class="w-1.5 h-1.5 bg-green-400 rounded-full animate-pulse"></span>
                                <span>Live</span>
                            </div>
                        </div>
                        <p class="text-xs text-green-100">Secondary Biology: Cell Structure</p>
                    </div>
                    <div class="p-4">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex -space-x-2">
                                <img src="assests/Images/glu.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/gt.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/chul.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <div class="w-8 h-8 rounded-full border-2 border-white bg-gray-100 flex items-center justify-center text-xs font-semibold text-gray-600">+12</div>
                            </div>
                            <span class="text-xs text-gray-500">15 students active</span>
                        </div>
                        <button class="w-full py-2 bg-gradient-to-r from-[#078930] to-green-600 text-white rounded-lg text-sm font-medium hover:shadow-md transition-all flex items-center justify-center gap-2">
                            <i class="fas fa-sign-in-alt"></i>
                            Join Discussion
                        </button>
                    </div>
                </div>

                <!-- Room 3 -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden hover:shadow-lg transition-all cursor-pointer group"
                     data-aos="fade-up" data-aos-delay="300"
                     onclick="window.location.href='login.php?redirect=study-rooms.php?room=english'">
                    <div class="bg-gradient-to-r from-[#DA121A] to-red-600 p-4 text-white">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <i class="fas fa-language text-xl"></i>
                                <span class="font-semibold">English Corner</span>
                            </div>
                            <div class="flex items-center gap-1 bg-white/20 px-2 py-1 rounded-full text-xs">
                                <span class="w-1.5 h-1.5 bg-green-400 rounded-full animate-pulse"></span>
                                <span>Live</span>
                            </div>
                        </div>
                        <p class="text-xs text-red-100">Essay Writing Workshop</p>
                    </div>
                    <div class="p-4">
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex -space-x-2">
                                <img src="assests/Images/dani.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/chul.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <img src="assests/Images/nati.png" class="w-8 h-8 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                                <div class="w-8 h-8 rounded-full border-2 border-white bg-gray-100 flex items-center justify-center text-xs font-semibold text-gray-600">+6</div>
                            </div>
                            <span class="text-xs text-gray-500">9 students active</span>
                        </div>
                        <button class="w-full py-2 bg-gradient-to-r from-[#DA121A] to-red-600 text-white rounded-lg text-sm font-medium hover:shadow-md transition-all flex items-center justify-center gap-2">
                            <i class="fas fa-sign-in-alt"></i>
                            Join Discussion
                        </button>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-4" data-aos="fade-up">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <div class="flex -space-x-3">
                            <img src="assests/Images/chul.png" class="w-10 h-10 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                            <img src="assests/Images/ft.png" class="w-10 h-10 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                            <img src="assests/Images/tut.png" class="w-10 h-10 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                            <img src="assests/Images/ak.png" class="w-10 h-10 rounded-full border-2 border-white object-cover" alt="Student" loading="lazy">
                            <div class="w-10 h-10 rounded-full border-2 border-white bg-gradient-to-r from-[#0F47AF] to-[#078930] flex items-center justify-center text-white text-xs font-bold">
                                +42
                            </div>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-900">32 students studying now</p>
                            <p class="text-sm text-gray-500">Join the conversation and learn together</p>
                        </div>
                    </div>
                    <div class="flex gap-3">
                        <div class="text-center px-4 py-2 bg-blue-50 rounded-lg">
                            <p class="text-lg font-bold text-[#0F47AF]">3</p>
                            <p class="text-xs text-gray-600">Active Rooms</p>
                        </div>
                        <div class="text-center px-4 py-2 bg-green-50 rounded-lg">
                            <p class="text-lg font-bold text-[#078930]">156</p>
                            <p class="text-xs text-gray-600">Messages Today</p>
                        </div>
                        <div class="text-center px-4 py-2 bg-red-50 rounded-lg">
                            <p class="text-lg font-bold text-[#DA121A]">12</p>
                            <p class="text-xs text-gray-600">Teachers Online</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-8 text-center" data-aos="fade-up">
                <div class="inline-flex items-center gap-3 bg-gradient-to-r from-[#0F47AF]/10 via-[#078930]/10 to-[#DA121A]/10 px-6 py-3 rounded-full cursor-pointer hover:shadow-md transition-all"
                     onclick="window.location.href='login.php?redirect=study-rooms.php'">
                    <i class="fas fa-lightbulb text-[#FCDD09] text-xl"></i>
                    <span class="text-gray-700 font-medium">See what students are discussing right now</span>
                    <span class="text-[#0F47AF] font-semibold flex items-center gap-1">
                        Peek Inside <i class="fas fa-arrow-right text-xs"></i>
                    </span>
                </div>
            </div>
        </div>
    </section>

    <!-- Resources Section -->
    <section id="resources" class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <div class="flex items-center justify-center gap-3 mb-4">
                    <h2 class="text-3xl md:text-4xl font-bold">Latest <span class="gradient-text">Resources</span></h2>
                    <span class="px-3 py-1 bg-gradient-to-r from-green-500 to-blue-500 text-white text-xs rounded-full">New Uploads</span>
                </div>
                <p class="text-lg text-gray-600">
                    Fresh learning materials uploaded by our teachers
                </p>
            </div>

            <div class="grid md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6" id="resourcesGrid">
                <?php 
                $displayResources = array_slice($allResources, 0, 12);
                foreach ($displayResources as $index => $resource): 
                    $isVideo = ($resource['resource_category'] ?? '') === 'video';
                    $isTextbook = ($resource['resource_category'] ?? '') === 'textbook' || !empty($resource['is_textbook']);
                    $resourceType = getResourceType($resource);
                    $level = $resource['level'] ?? 'primary';
                    $levelColor = getLevelColor($level);
                    $previewImage = getResourcePreview($resource);
                    $teacherImage = !empty($resource['teacher_image']) ? '/School/' . ltrim($resource['teacher_image'], '/') : 'assests/Images/default-teacher.png';
                    $fileIcon = getFileIcon($resource['file_path'] ?? '');
                    $fileType = $resource['file_type'] ?? 'Document';
                ?>
                <div class="resource-card bg-white rounded-xl shadow-sm hover:shadow-xl transition-all border border-gray-100 overflow-hidden cursor-pointer group resource-item" 
                     data-level="<?php echo $level; ?>"
                     data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>"
                     onclick="window.location.href='login.php?redirect=resource.php?id=<?php echo $resource['id']; ?>&level=<?php echo $level; ?>&source=<?php echo $resource['source_table'] ?? 'resources'; ?>'">
                    
                    <div class="relative h-40 bg-gradient-to-r from-gray-100 to-gray-200 overflow-hidden">
                        <?php if ($isVideo): ?>
                            <div class="absolute inset-0 flex items-center justify-center bg-black/30">
                                <i class="fas fa-play-circle text-5xl text-white opacity-80 group-hover:scale-110 transition-transform"></i>
                            </div>
                        <?php endif; ?>
                        
                        <img src="<?php echo $previewImage; ?>" 
                             alt="<?php echo htmlspecialchars($resource['title'] ?? 'Resource'); ?>"
                             class="w-full h-full object-cover group-hover:scale-110 transition-transform duration-500"
                             loading="lazy"
                             width="600"
                             height="400"
                             onerror="this.src='https://placehold.co/600x400/<?php echo $level === 'primary' ? '0F47AF' : '078930'; ?>/white?text=<?php echo urlencode($resource['subject'] ?? 'Resource'); ?>'">
                        
                        <div class="level-badge level-<?php echo $level; ?>">
                            <i class="fas fa-<?php echo $level === 'primary' ? 'child' : 'user-graduate'; ?> mr-1"></i>
                            <?php echo $level === 'primary' ? 'Primary 8' : 'Secondary'; ?>
                        </div>
                        
                        <div class="type-badge">
                            <i class="fas <?php echo $fileIcon; ?> mr-1"></i>
                            <?php echo $resourceType; ?>
                        </div>
                        
                        <?php if ($isTextbook): ?>
                        <div class="absolute bottom-2 left-2 px-2 py-1 bg-yellow-500 text-white text-xs rounded-full">
                            <i class="fas fa-book mr-1"></i> Textbook
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="p-4">
                        <h3 class="text-base font-semibold mb-2 line-clamp-2 group-hover:text-[#0F47AF] transition-colors h-12">
                            <?php echo htmlspecialchars($resource['title'] ?? 'Untitled Resource'); ?>
                        </h3>
                        
                        <p class="text-xs text-gray-600 mb-3 line-clamp-2 h-10">
                            <?php echo htmlspecialchars(substr($resource['description'] ?? 'Comprehensive learning material', 0, 80)) . (strlen($resource['description'] ?? '') > 80 ? '...' : ''); ?>
                        </p>

                        <div class="flex items-center gap-2 mb-3">
                            <img src="<?php echo $teacherImage; ?>" 
                                 alt="<?php echo htmlspecialchars($resource['teacher_name'] ?? 'Instructor'); ?>"
                                 class="w-6 h-6 rounded-full border border-gray-200 object-cover"
                                 loading="lazy"
                                 onerror="this.src='assests/Images/default-teacher.png'">
                            <span class="text-xs font-medium truncate"><?php echo htmlspecialchars($resource['teacher_name'] ?? 'Expert Instructor'); ?></span>
                            <span class="text-xs text-gray-500 ml-auto truncate"><?php echo htmlspecialchars($resource['subject'] ?? 'General'); ?></span>
                        </div>

                        <div class="flex items-center justify-between text-xs text-gray-500 mb-3">
                            <div class="flex items-center gap-2">
                                <span class="flex items-center gap-1"><i class="far fa-eye"></i> <?php echo number_format($resource['view_count'] ?? rand(100, 500)); ?></span>
                                <span class="flex items-center gap-1"><i class="far fa-download"></i> <?php echo number_format($resource['download_count'] ?? rand(50, 200)); ?></span>
                            </div>
                            <span><i class="far fa-calendar mr-1"></i> <?php echo date('M d', strtotime($resource['created_at'] ?? 'now')); ?></span>
                        </div>

                        <div class="mb-3 text-xs text-gray-500">
                            <i class="fas <?php echo $fileIcon; ?> mr-1"></i>
                            <?php echo $fileType; ?>
                        </div>

                        <a href="login.php?redirect=resource.php?id=<?php echo $resource['id']; ?>&level=<?php echo $level; ?>&source=<?php echo $resource['source_table'] ?? 'resources'; ?>" 
                           class="w-full inline-flex items-center justify-center gap-2 px-3 py-2 bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white text-sm font-medium rounded-lg hover:shadow-lg transition-all group-hover:scale-105">
                            <i class="fas fa-lock"></i>
                            Login to Access
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="text-center mt-12">
                <p class="text-gray-600 mb-4">
                    <?php echo count($allResources); ?>+ resources available across all levels
                </p>
                <a href="login.php" class="inline-flex items-center gap-2 px-8 py-3 bg-gradient-to-r from-purple-600 to-blue-600 text-white font-semibold rounded-full hover:shadow-lg transition-all">
                    <i class="fas fa-rocket"></i>
                    Start Learning Today
                </a>
            </div>
        </div>
    </section>

    <!-- Stats Section -->
    <section class="py-16 bg-[#0F47AF] text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 md:grid-cols-4 gap-8">
                <?php 
                $stats = [
                    ['icon' => 'fa-users', 'value' => '100K+', 'label' => 'Active Students'],
                    ['icon' => 'fa-book-open', 'value' => number_format(count($allResources) ?: 5000) . '+', 'label' => 'Resources'],
                    ['icon' => 'fa-video', 'value' => number_format(count($videoLessons) ?: 500) . '+', 'label' => 'Video Lessons'],
                    ['icon' => 'fa-award', 'value' => '500+', 'label' => 'Teachers'],
                ];
                
                foreach ($stats as $stat): ?>
                <div class="text-center" data-aos="fade-up">
                    <div class="flex justify-center mb-4">
                        <div class="w-16 h-16 bg-white/10 rounded-full flex items-center justify-center">
                            <i class="fas <?php echo $stat['icon']; ?> text-2xl"></i>
                        </div>
                    </div>
                    <div class="text-4xl font-bold mb-2"><?php echo $stat['value']; ?></div>
                    <div class="text-blue-100"><?php echo $stat['label']; ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- Instructors Section -->
    <section class="py-16 bg-gray-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    Expert <span class="gradient-text">Instructors</span>
                </h2>
                <p class="text-lg text-gray-600">
                    Learn from qualified teachers across South Sudan
                </p>
            </div>
            
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <?php 
                $instructors = [
                    [
                        'name' => 'Ustaz Duoth Gai',
                        'title' => 'Mathematic Specialist',
                        'level' => 'Secondary',
                        'subjects' => ['Mathematics', 'Physics'],
                        'image' => 'assests/Images/du.png',
                        'rating' => 4.9,
                        'students' => 125000,
                        'courses' => 8
                    ],
                    [
                        'name' => 'Gatluak Kedok Jiek',
                        'title' => 'Published Author & Co-Founder, AGE South Sudan',
                        'level' => 'Secondary',
                        'subjects' => ['English', 'Literature', 'Health Sciences'],
                        'image' => 'assests/Images/glu.png',
                        'rating' => 4.8,
                        'students' => 98000,
                        'courses' => 12
                    ],
                    [
                        'name' => 'Mr. Kueth Martin',
                        'title' => 'Secondary English & Languages',
                        'level' => 'Secondary',
                        'subjects' => ['English', 'Kiswahili'],
                        'image' => 'assests/Images/kuth.png',
                        'rating' => 4.9,
                        'students' => 87000,
                        'courses' => 6
                    ]
                ];
                
                foreach ($instructors as $instructor): 
                    $image_path = $instructor['image'];
                    $image_exists = file_exists($image_path);
                ?>
                <div class="bg-white rounded-xl shadow-sm hover:shadow-xl transition-all overflow-hidden text-center cursor-pointer instructor-card"
                     data-aos="fade-up"
                     onclick="window.location.href='login.php?redirect=instructors.php'">
                    <div class="relative">
                        <img src="<?php echo $image_path; ?>" 
                             alt="<?php echo $instructor['name']; ?>"
                             class="w-full h-72 object-cover"
                             loading="lazy"
                             width="400"
                             height="500"
                             onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'400\' height=\'500\' viewBox=\'0 0 400 500\'%3E%3Crect width=\'400\' height=\'500\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'24\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3E<?php echo urlencode(substr($instructor['name'], 0, 2)); ?>%3C/text%3E%3C/svg%3E'">
                        <div class="absolute top-4 right-4 bg-yellow-400 text-gray-900 px-2 py-1 rounded-full text-xs font-bold flex items-center gap-1">
                            <i class="fas fa-star text-xs"></i>
                            <?php echo $instructor['rating']; ?>
                        </div>
                        <div class="absolute bottom-0 left-0 right-0 bg-gradient-to-t from-black/70 to-transparent p-4">
                            <div class="flex justify-center gap-4 text-white text-sm">
                                <div class="flex items-center gap-1">
                                    <i class="fas fa-users"></i>
                                    <span><?php echo number_format($instructor['students'] / 1000); ?>K</span>
                                </div>
                                <div class="flex items-center gap-1">
                                    <i class="fas fa-book"></i>
                                    <span><?php echo $instructor['courses']; ?> courses</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="p-6">
                        <h3 class="text-xl font-semibold mb-1 text-gray-900"><?php echo $instructor['name']; ?></h3>
                        <p class="text-sm text-[#0F47AF] font-medium mb-2 line-clamp-2"><?php echo $instructor['title']; ?></p>
                        <div class="flex flex-wrap gap-2 justify-center mb-4">
                            <span class="px-2 py-1 bg-[#0F47AF]/10 text-[#0F47AF] text-xs rounded-full font-medium">
                                <i class="fas fa-user-graduate mr-1"></i>
                                Secondary
                            </span>
                            <?php foreach ($instructor['subjects'] as $subject): ?>
                            <span class="px-2 py-1 bg-gray-100 text-gray-600 text-xs rounded-full"><?php echo $subject; ?></span>
                            <?php endforeach; ?>
                        </div>
                        <a href="login.php" 
                           class="inline-flex items-center justify-center gap-2 w-full px-4 py-2 bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white text-sm font-medium rounded-lg hover:shadow-lg transition-all hover:scale-105">
                            <i class="fas fa-chalkboard-teacher"></i>
                            View Profile
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            
            <div class="text-center mt-12">
                <a href="login.php" 
                   class="inline-flex items-center gap-2 text-[#0F47AF] font-semibold hover:underline text-lg transition-all">
                    Meet all our expert instructors
                    <i class="fas fa-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- Testimonials Section -->
    <section class="py-16 bg-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center mb-12" data-aos="fade-up">
                <h2 class="text-3xl md:text-4xl font-bold mb-4">
                    What Our <span class="gradient-text">Students Say</span>
                </h2>
                <p class="text-lg text-gray-600">
                    Join thousands of satisfied learners across South Sudan
                </p>
            </div>
            
            <div class="grid md:grid-cols-3 gap-8">
                <?php 
                $testimonials = [
                    [
                        'name' => 'Mr. Gatluak Kuol',
                        'role' => 'Primary 8 Student, Juba',
                        'content' => 'ZEST SSD transformed my studying experience. I could access all my textbooks on my phone during the dry season when we had no electricity. I scored distinction in my Primary 8 exams!',
                        'rating' => 5,
                        'avatar' => 'GK',
                        'image' => 'assests/Images/ft.png'
                    ],
                    [
                        'name' => 'Mr. Chuol Gatbel',
                        'role' => 'Secondary Student',
                        'content' => 'The resources are incredible. My performance improved by 40% after I started using ZEST SSD materials. Highly recommended.',
                        'rating' => 5,
                        'avatar' => 'CG',
                        'image' => 'assests/Images/chul.png'
                    ],
                    [
                        'name' => 'Mr. Tutkuach',
                        'role' => 'Secondary 4 Student, Malakal',
                        'content' => 'As a student in a rural area, accessing quality study materials was hard. ZEST SSD changed everything. I can now download content when I have internet and study offline for weeks.',
                        'rating' => 5,
                        'avatar' => 'TK',
                        'image' => 'assests/Images/tut.png'
                    ]
                ];
                
                foreach ($testimonials as $testimonial): ?>
                <div class="bg-white p-8 rounded-xl shadow-sm border border-gray-100 relative"
                     data-aos="fade-up">
                    <i class="fas fa-quote-right absolute top-6 right-6 text-4xl text-blue-100"></i>
                    <div class="flex items-center gap-4 mb-4">
                        <img src="<?php echo $testimonial['image']; ?>" 
                             alt="<?php echo $testimonial['name']; ?>"
                             class="w-16 h-16 rounded-full border-2 border-[#0F47AF] object-cover"
                             loading="lazy"
                             onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'64\' height=\'64\' viewBox=\'0 0 64 64\'%3E%3Crect width=\'64\' height=\'64\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'28\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3E<?php echo $testimonial['avatar']; ?>%3C/text%3E%3C/svg%3E'">
                        <div>
                            <div class="font-semibold"><?php echo $testimonial['name']; ?></div>
                            <div class="text-sm text-gray-600"><?php echo $testimonial['role']; ?></div>
                        </div>
                    </div>
                    <div class="flex gap-1 mb-4">
                        <?php for ($i = 0; $i < $testimonial['rating']; $i++): ?>
                        <i class="fas fa-star text-yellow-400"></i>
                        <?php endfor; ?>
                    </div>
                    <p class="text-gray-700 leading-relaxed">
                        "<?php echo $testimonial['content']; ?>"
                    </p>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- CTA Section -->
    <section class="py-16 bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
            <i class="fas fa-rocket text-5xl mb-6"></i>
            <h2 class="text-3xl md:text-4xl font-bold mb-4">
                Ready to Start Learning?
            </h2>
            <p class="text-xl mb-8 text-blue-100">
                Join thousands of students already using ZEST SSD
            </p>
            <div class="flex flex-col sm:flex-row gap-4 justify-center">
                <a href="signup.php" class="px-8 py-3 bg-white text-[#0F47AF] font-semibold rounded-full hover:shadow-lg transition-all">
                    Create Free Account
                </a>
                <a href="login.php" class="px-8 py-3 bg-transparent border-2 border-white text-white font-semibold rounded-full hover:bg-white/10 transition-all">
                    Login to Continue
                </a>
            </div>
        </div>
    </section>

    <!-- Profile Edit Modal -->
    <div id="profileModal" class="modal-overlay" onclick="closeProfileModal(event)">
        <div class="profile-modal" onclick="event.stopPropagation()">
            <div class="text-center">
                <img id="modalProfilePreview" 
                     src="<?php echo !empty($userProfilePic) ? $userProfilePic : 'assests/Images/default-avatar.png'; ?>" 
                     alt="Profile Preview" 
                     class="profile-preview"
                     onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'120\' height=\'120\' viewBox=\'0 0 120 120\'%3E%3Crect width=\'120\' height=\'120\' fill=\'%230F47AF\'/%3E%3Ctext x=\'50%25\' y=\'50%25\' font-size=\'40\' fill=\'white\' text-anchor=\'middle\' dy=\'.3em\'%3EUser%3C/text%3E%3C/svg%3E'">
                <h3 class="text-xl font-bold mb-2">Edit Profile Picture</h3>
                <p class="text-gray-600 text-sm mb-4">Upload a new profile picture</p>
                
                <div class="space-y-3">
                    <label class="block">
                        <input type="file" id="profileUpload" accept="image/*" class="hidden">
                        <div class="bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white px-6 py-2 rounded-full cursor-pointer hover:shadow-lg transition-all inline-block">
                            <i class="fas fa-upload mr-2"></i> Choose Photo
                        </div>
                    </label>
                    
                    <div class="flex gap-3 justify-center mt-4">
                        <button onclick="closeProfileModal()" class="px-4 py-2 border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors">
                            Cancel
                        </button>
                        <button onclick="saveProfilePicture()" class="px-4 py-2 bg-[#0F47AF] text-white rounded-lg hover:bg-[#0c3a8c] transition-colors">
                            Save Changes
                        </button>
                    </div>
                </div>
                
                <div id="uploadStatus" class="mt-3 text-sm"></div>
            </div>
        </div>
    </div>

    <!-- Footer - About Us redirects to about.html, all others redirect to login -->
    <footer class="bg-gray-900 text-gray-300" id="mainFooter">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
            <div class="grid md:grid-cols-4 gap-8 mb-8">
                <!-- Company Info -->
                <div class="footer-item" onclick="redirectToLogin()">
                    <div class="flex items-center gap-2 mb-4">
                        <div class="w-10 h-10 bg-gradient-to-r from-[#0F47AF] via-[#078930] to-[#DA121A] rounded-lg flex items-center justify-center">
                            <i class="fas fa-graduation-cap text-white"></i>
                        </div>
                        <span class="text-xl font-bold text-white">ZEST SSD</span>
                    </div>
                    <p class="text-sm mb-4">
                        Empowering learners in South Sudan with quality education and professional development opportunities.
                    </p>
                    <div class="flex gap-4" onclick="event.stopPropagation()">
                        <a href="#" class="footer-link text-gray-400 hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="footer-link text-gray-400 hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="footer-link text-gray-400 hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="footer-link text-gray-400 hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>

                <!-- Quick Links - About Us goes to about.html (no login) -->
                <div class="footer-item">
                    <h3 class="text-white font-semibold mb-4">Quick Links</h3>
                    <ul class="space-y-2 text-sm">
                        <li><a href="about.php" class="footer-link hover:text-white transition-colors" onclick="event.stopPropagation();">About Us</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Primary 8</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Secondary</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Our Teachers</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Become an Instructor</a></li>
                    </ul>
                </div>

                <!-- Support -->
                <div class="footer-item" onclick="redirectToLogin()">
                    <h3 class="text-white font-semibold mb-4">Support</h3>
                    <ul class="space-y-2 text-sm">
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Help Center</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">FAQs</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Terms of Service</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Privacy Policy</a></li>
                        <li><a href="#" class="footer-link hover:text-white transition-colors" onclick="redirectToLogin(); return false;">Contact Us</a></li>
                    </ul>
                </div>

                <!-- Contact -->
                <div class="footer-item" onclick="redirectToLogin()">
                    <h3 class="text-white font-semibold mb-4">Contact</h3>
                    <ul class="space-y-2 text-sm">
                        <li class="footer-contact hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fas fa-envelope w-5 inline-block"></i> support@zestssd.com</li>
                        <li class="footer-contact hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fas fa-phone w-5 inline-block"></i> +211 920 000 000</li>
                        <li class="footer-contact hover:text-white transition-colors" onclick="redirectToLogin(); return false;"><i class="fas fa-map-marker-alt w-5 inline-block"></i> Juba, South Sudan</li>
                    </ul>
                </div>
            </div>

            <div class="border-t border-gray-800 pt-8 text-center text-sm">
                <p onclick="redirectToLogin()" class="cursor-pointer hover:text-white transition-colors">&copy; <?php echo $currentYear; ?> ZEST SSD. All rights reserved. Made with <i class="fas fa-heart text-red-500"></i> for South Sudan</p>
                <p onclick="redirectToLogin()" class="mt-2 text-xs text-gray-500 cursor-pointer hover:text-white transition-colors">
                    Powered by Teachers • <?php echo count($allResources) ?: '5000'; ?>+ Resources • Primary 8 • Secondary
                </p>
            </div>
        </div>
    </footer>

    <!-- Back to Top -->
    <button id="backToTop" class="fixed bottom-8 right-8 w-12 h-12 bg-gradient-to-r from-[#0F47AF] to-[#078930] text-white rounded-full shadow-lg opacity-0 invisible transition-all hover:scale-110 z-50"
            onclick="scrollToTop()">
        <i class="fas fa-arrow-up"></i>
    </button>

    <!-- Scripts -->
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>
    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            once: true,
            offset: 100
        });

        // Navbar scroll effect
        const navbar = document.getElementById('navbar');
        const backToTop = document.getElementById('backToTop');

        window.addEventListener('scroll', function() {
            if (window.scrollY > 100) {
                navbar.classList.add('bg-white', 'shadow-md');
                backToTop.style.opacity = '1';
                backToTop.style.visibility = 'visible';
            } else {
                navbar.classList.remove('bg-white', 'shadow-md');
                backToTop.style.opacity = '0';
                backToTop.style.visibility = 'hidden';
            }
        });

        // Back to top
        function scrollToTop() {
            window.scrollTo({
                top: 0,
                behavior: 'smooth'
            });
        }

        // Filter resources by level
        function filterResources(level) {
            const items = document.querySelectorAll('.resource-item');
            const buttons = document.querySelectorAll('.level-filter-btn');
            
            buttons.forEach(btn => {
                btn.classList.remove('bg-[#0F47AF]', 'text-white');
                btn.classList.add('border', 'border-gray-300');
            });
            
            buttons.forEach(btn => {
                if (btn.textContent.toLowerCase().includes(level) || 
                    (level === 'all' && btn.textContent.includes('All'))) {
                    btn.classList.add('bg-[#0F47AF]', 'text-white');
                    btn.classList.remove('border', 'border-gray-300');
                }
            });
            
            items.forEach(item => {
                if (level === 'all' || item.dataset.level === level) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Footer redirect function
        function redirectToLogin() {
            window.location.href = 'login.php';
            return false;
        }

        // ========== PROFILE PICTURE MANAGEMENT ==========
        let selectedFile = null;
        let currentProfileImage = localStorage.getItem('userProfileImage') || document.getElementById('profileImage').src;
        
        function openProfileModal() {
            document.getElementById('profileModal').classList.add('show');
            document.getElementById('modalProfilePreview').src = document.getElementById('profileImage').src;
            selectedFile = null;
            document.getElementById('profileUpload').value = '';
            document.getElementById('uploadStatus').innerHTML = '';
        }
        
        function closeProfileModal(event) {
            if (!event || event.target === document.getElementById('profileModal')) {
                document.getElementById('profileModal').classList.remove('show');
            }
        }
        
        document.getElementById('profileUpload').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file && file.type.startsWith('image/')) {
                selectedFile = file;
                const reader = new FileReader();
                reader.onload = function(event) {
                    document.getElementById('modalProfilePreview').src = event.target.result;
                };
                reader.readAsDataURL(file);
                document.getElementById('uploadStatus').innerHTML = '<span class="text-green-600">✓ Image selected</span>';
            } else {
                document.getElementById('uploadStatus').innerHTML = '<span class="text-red-600">Please select a valid image file</span>';
            }
        });
        
        function saveProfilePicture() {
            if (selectedFile) {
                const reader = new FileReader();
                reader.onload = function(event) {
                    const newImageUrl = event.target.result;
                    currentProfileImage = newImageUrl;
                    
                    localStorage.setItem('userProfileImage', newImageUrl);
                    
                    document.getElementById('profileImage').src = newImageUrl;
                    document.getElementById('modalProfilePreview').src = newImageUrl;
                    
                    document.getElementById('uploadStatus').innerHTML = '<span class="text-green-600">✓ Profile picture updated!</span>';
                    
                    setTimeout(() => {
                        closeProfileModal();
                        alert('Profile picture updated successfully!');
                    }, 1000);
                };
                reader.readAsDataURL(selectedFile);
            } else {
                closeProfileModal();
            }
        }
        
        // Update live activity feed animation
        function addActivityFeedItem(activity) {
            const feedContainer = document.querySelector('.feed-container');
            if (feedContainer) {
                const newItem = document.createElement('div');
                newItem.className = 'p-5 border-b border-gray-200 feed-item activity-feed-update';
                newItem.innerHTML = activity;
                feedContainer.insertBefore(newItem, feedContainer.firstChild);
                
                if (feedContainer.children.length > 10) {
                    feedContainer.removeChild(feedContainer.lastChild);
                }
            }
        }
        
        // Simulate live activity updates
        setInterval(() => {
            const randomActivities = [
                '<div class="flex items-start gap-4"><div class="flex -space-x-3"><img src="assests/Images/dani.png" class="w-12 h-12 rounded-full border-2 border-white object-cover" loading="lazy"><img src="assests/Images/ak.png" class="w-12 h-12 rounded-full border-2 border-white object-cover" loading="lazy"></div><div class="flex-1"><p class="text-gray-900"><span class="font-semibold">Students</span> <span class="text-gray-600">started discussing</span> <span class="font-semibold text-[#0F47AF]">"Algebra"</span></p><p class="text-xs text-gray-500 mt-1">Just now</p></div><button class="px-4 py-1.5 bg-red-500 text-white text-sm font-medium rounded-full hover:bg-red-600" onclick="redirectToLogin()">Join</button></div>',
                '<div class="flex items-start gap-4"><img src="assests/Images/emma.png" class="w-12 h-12 rounded-full border-2 border-white object-cover" loading="lazy"><div class="flex-1"><p class="text-gray-900"><span class="font-semibold">Mr. Emma</span> <span class="text-gray-600">started a new lesson:</span> <span class="font-semibold text-[#078930]">"Physics - Motion"</span></p><p class="text-xs text-gray-500 mt-1">2 minutes ago</p></div><button class="px-4 py-1.5 bg-red-500 text-white text-sm font-medium rounded-full hover:bg-red-600" onclick="redirectToLogin()">Watch</button></div>'
            ];
            
            const randomActivity = randomActivities[Math.floor(Math.random() * randomActivities.length)];
            const feedContainer = document.querySelector('.feed-container');
            if (feedContainer && Math.random() > 0.7) {
                addActivityFeedItem(randomActivity);
            }
        }, 20000);
    </script>
</body>
</html>