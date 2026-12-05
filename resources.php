<?php
// /School/resources.php - Unified Resources Page
session_start();
require_once 'config/config.php';
require_once 'config/database.php';
require_once 'models/Resource.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role'] ?? '';
$educationLevel = $_SESSION['education_level'] ?? 'primary8';

// Get filter parameters
$type = $_GET['type'] ?? 'all';
$subject = $_GET['subject'] ?? 'all';
$search = $_GET['search'] ?? '';

// Initialize Resource model
$resourceModel = new Resource();

// Get resources based on filters
$resources = [];
try {
    $database = Database::getInstance();
    $pdo = $database->getConnection();
    
    // Get user's classes
    $stmt = $pdo->prepare("SELECT class_id FROM user_classes WHERE user_id = ?");
    $stmt->execute([$userId]);
    $userClasses = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (!empty($userClasses)) {
        $placeholders = implode(',', array_fill(0, count($userClasses), '?'));
        
        // Build query based on filters
        $sql = "SELECT DISTINCT r.* FROM resources r
                JOIN class_resources cr ON r.id = cr.resource_id
                WHERE cr.class_id IN ($placeholders)
                AND r.status = 'published'";
        
        $params = $userClasses;
        
        // Filter by type
        if ($type !== 'all') {
            if ($type === 'notes') {
                $sql .= " AND r.type IN ('notes', 'handout')";
            } elseif ($type === 'pdf' || $type === 'past-paper') {
                $sql .= " AND r.type = 'pdf'";
            } else {
                $sql .= " AND r.type = ?";
                $params[] = $type;
            }
        }
        
        // Filter by subject
        if ($subject !== 'all') {
            $sql .= " AND r.subject = ?";
            $params[] = $subject;
        }
        
        // Search
        if (!empty($search)) {
            $sql .= " AND (r.title LIKE ? OR r.description LIKE ? OR r.subject LIKE ?)";
            $searchTerm = "%$search%";
            $params[] = $searchTerm;
            $params[] = $searchTerm;
            $params[] = $searchTerm;
        }
        
        $sql .= " ORDER BY r.created_at DESC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $resources = $stmt->fetchAll();
    }
    
    // Get unique subjects for filter dropdown
    $stmt = $pdo->prepare("
        SELECT DISTINCT r.subject FROM resources r
        JOIN class_resources cr ON r.id = cr.resource_id
        WHERE cr.class_id IN ($placeholders)
        AND r.status = 'published'
        AND r.subject IS NOT NULL
        ORDER BY r.subject
    ");
    $stmt->execute($userClasses);
    $subjects = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
} catch (Exception $e) {
    error_log("Resources page error: " . $e->getMessage());
    $resources = [];
    $subjects = [];
}

// Page title based on filter
$pageTitle = "All Resources";
if ($type === 'pdf' || $type === 'past-paper') {
    $pageTitle = "Past Papers";
} elseif ($type === 'notes') {
    $pageTitle = "Notes & Handouts";
} elseif ($type === 'summary') {
    $pageTitle = "Summary Sheets";
} elseif ($type === 'video') {
    $pageTitle = "Video Tutorials";
}

// Get user name
$userName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Student';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo APP_NAME; ?> - <?php echo $pageTitle; ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
        }
        
        body {
            background: #f8fafd;
            color: #0b1c2f;
        }
        
        .header {
            background: white;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);
            padding: 16px 0;
            position: sticky;
            top: 0;
            z-index: 100;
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
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: inherit;
        }
        
        .logo-icon {
            width: 48px;
            height: 48px;
            background: linear-gradient(145deg, #2a4b9c, #1e3a7a);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 8px 20px;
            background: #f8fafd;
            border-radius: 40px;
        }
        
        .avatar {
            width: 40px;
            height: 40px;
            background: #2a4b9c;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
        }
        
        .logout-btn {
            color: #64748b;
            text-decoration: none;
            padding: 8px;
            border-radius: 50%;
            transition: all 0.2s;
        }
        
        .logout-btn:hover {
            background: rgba(239,68,68,0.1);
            color: #ef4444;
        }
        
        .page-header {
            margin: 40px 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .page-title {
            font-size: 2rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .filters {
            background: white;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 32px;
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            align-items: center;
        }
        
        .filter-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex: 1;
            min-width: 200px;
        }
        
        .filter-label {
            color: #64748b;
            font-weight: 600;
            font-size: 0.875rem;
        }
        
        .filter-select, .search-input {
            padding: 10px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.95rem;
            flex: 1;
            background: white;
        }
        
        .filter-select:focus, .search-input:focus {
            outline: none;
            border-color: #2a4b9c;
        }
        
        .btn {
            padding: 10px 24px;
            border-radius: 12px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
            border: none;
            cursor: pointer;
        }
        
        .btn-primary {
            background: #2a4b9c;
            color: white;
        }
        
        .btn-primary:hover {
            background: #1e3a7a;
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid #2a4b9c;
            color: #2a4b9c;
        }
        
        .btn-outline:hover {
            background: #2a4b9c;
            color: white;
        }
        
        .resources-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 28px;
            margin-bottom: 40px;
        }
        
        .resource-card {
            background: white;
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 10px 30px -10px rgba(0,0,0,0.06);
            border-left: 10px solid;
            transition: all 0.25s;
            cursor: pointer;
            display: flex;
            flex-direction: column;
        }
        
        .resource-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 35px -10px rgba(42,75,156,0.15);
        }
        
        .resource-icon {
            font-size: 2.2rem;
            margin-bottom: 16px;
        }
        
        .resource-title {
            font-weight: 700;
            font-size: 1.2rem;
            margin-bottom: 8px;
            color: #0b1c2f;
        }
        
        .resource-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            color: #64748b;
            font-size: 0.85rem;
            margin: 16px 0;
        }
        
        .resource-meta span {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        
        .btn-download {
            background: transparent;
            border: 2px solid #2a4b9c;
            color: #2a4b9c;
            padding: 12px 24px;
            border-radius: 40px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: auto;
            cursor: pointer;
            transition: all 0.2s;
            width: 100%;
        }
        
        .btn-download:hover {
            background: #2a4b9c;
            color: white;
        }
        
        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 60px 40px;
            background: white;
            border-radius: 24px;
            color: #64748b;
        }
        
        .empty-state i {
            font-size: 3.5rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #64748b;
            text-decoration: none;
            margin-bottom: 20px;
        }
        
        .back-link:hover {
            color: #2a4b9c;
        }
        
        @media (max-width: 768px) {
            .resources-grid {
                grid-template-columns: 1fr;
            }
            
            .filters {
                flex-direction: column;
            }
            
            .filter-group {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <header class="header">
        <div class="container header-content">
            <a href="dashboards/primary/dashboard.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <h1>EduSmart</h1>
            </a>
            
            <div class="user-menu">
                <div class="user-info">
                    <div class="avatar"><?php echo strtoupper(substr($userName, 0, 2)); ?></div>
                    <span><?php echo htmlspecialchars($userName); ?></span>
                </div>
                <a href="logout.php" class="logout-btn" title="Logout">
                    <i class="fas fa-sign-out-alt"></i>
                </a>
            </div>
        </div>
    </header>
    
    <div class="container">
        <a href="dashboards/primary/dashboard.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        
        <div class="page-header">
            <h1 class="page-title">
                <?php if ($type === 'pdf'): ?>
                    <i class="fas fa-file-pdf" style="color: #c45d42;"></i>
                <?php elseif ($type === 'notes'): ?>
                    <i class="fas fa-file-alt" style="color: #1f8a7c;"></i>
                <?php elseif ($type === 'summary'): ?>
                    <i class="fas fa-compress-alt" style="color: #3a7eb0;"></i>
                <?php elseif ($type === 'video'): ?>
                    <i class="fas fa-video" style="color: #3a8c6e;"></i>
                <?php else: ?>
                    <i class="fas fa-book" style="color: #2a4b9c;"></i>
                <?php endif; ?>
                <?php echo $pageTitle; ?>
                <span style="font-size: 1rem; color: #64748b; margin-left: 12px;">
                    <?php echo count($resources); ?> items
                </span>
            </h1>
        </div>
        
        <div class="filters">
            <form method="GET" action="resources.php" style="display: contents;">
                <input type="hidden" name="type" value="<?php echo htmlspecialchars($type); ?>">
                
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-tag"></i> Subject:</span>
                    <select name="subject" class="filter-select" onchange="this.form.submit()">
                        <option value="all">All Subjects</option>
                        <?php foreach ($subjects as $subjectName): ?>
                            <option value="<?php echo htmlspecialchars($subjectName); ?>" 
                                <?php echo ($subject === $subjectName) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($subjectName); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <span class="filter-label"><i class="fas fa-search"></i> Search:</span>
                    <input type="text" name="search" class="search-input" 
                           placeholder="Search resources..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Apply Filters
                </button>
                
                <a href="resources.php?type=<?php echo urlencode($type); ?>" class="btn btn-outline">
                    <i class="fas fa-times"></i> Clear
                </a>
            </form>
        </div>
        
        <div class="resources-grid">
            <?php if (empty($resources)): ?>
                <div class="empty-state">
                    <i class="fas fa-folder-open"></i>
                    <h3 style="margin-bottom: 12px;">No resources found</h3>
                    <p>Try adjusting your filters or check back later for new resources.</p>
                    <a href="dashboards/primary/dashboard.php" class="btn btn-primary" style="margin-top: 24px; display: inline-flex;">
                        <i class="fas fa-arrow-left"></i> Return to Dashboard
                    </a>
                </div>
            <?php else: ?>
                <?php foreach ($resources as $resource): ?>
                    <?php
                    $typeColor = '#2a4b9c';
                    $typeIcon = 'fa-file';
                    $typeLabel = 'Resource';
                    
                    if ($resource['type'] === 'pdf'): 
                        $typeColor = '#c45d42';
                        $typeIcon = 'fa-file-pdf';
                        $typeLabel = 'Past Paper';
                    elseif ($resource['type'] === 'notes'): 
                        $typeColor = '#1f8a7c';
                        $typeIcon = 'fa-file-alt';
                        $typeLabel = 'Note';
                    elseif ($resource['type'] === 'handout'): 
                        $typeColor = '#8a6e9c';
                        $typeIcon = 'fa-hand-holding-heart';
                        $typeLabel = 'Handout';
                    elseif ($resource['type'] === 'summary'): 
                        $typeColor = '#3a7eb0';
                        $typeIcon = 'fa-compress-alt';
                        $typeLabel = 'Summary';
                    elseif ($resource['type'] === 'video'): 
                        $typeColor = '#3a8c6e';
                        $typeIcon = 'fa-video';
                        $typeLabel = 'Video';
                    endif;
                    ?>
                    <div class="resource-card" style="border-left-color: <?php echo $typeColor; ?>;">
                        <div class="resource-icon">
                            <i class="fas <?php echo $typeIcon; ?>" style="color: <?php echo $typeColor; ?>;"></i>
                        </div>
                        <div class="resource-title"><?php echo htmlspecialchars($resource['title'] ?? $typeLabel); ?></div>
                        <div class="resource-meta">
                            <span><i class="fas fa-book"></i> <?php echo htmlspecialchars($resource['subject'] ?? 'General'); ?></span>
                            <?php if ($resource['type'] === 'pdf'): ?>
                                <span><i class="far fa-calendar"></i> <?php echo htmlspecialchars($resource['year'] ?? date('Y')); ?></span>
                            <?php elseif ($resource['type'] === 'video'): ?>
                                <span><i class="fas fa-clock"></i> <?php echo htmlspecialchars($resource['duration'] ?? '8:24'); ?></span>
                            <?php else: ?>
                                <span><i class="fas fa-file"></i> <?php echo $resource['pages'] ?? 5; ?> pages</span>
                            <?php endif; ?>
                            <span><i class="fas fa-download"></i> <?php echo $resource['download_count'] ?? 0; ?></span>
                        </div>
                        <?php if ($resource['type'] === 'summary' && !empty($resource['description'])): ?>
                            <div style="color: #64748b; margin: 12px 0; font-size: 0.9rem;">
                                <?php echo htmlspecialchars(substr($resource['description'], 0, 100)) . '...'; ?>
                            </div>
                        <?php endif; ?>
                        <button class="btn-download" onclick="downloadResource(<?php echo $resource['id']; ?>, '<?php echo $resource['type']; ?>')">
                            <i class="fas fa-download"></i> Download <?php echo $typeLabel; ?>
                        </button>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        const baseUrl = '/School';
        
        async function downloadResource(resourceId, type) {
            try {
                alert(`Downloading ${type} ID: ${resourceId}...`);
                
                const formData = new FormData();
                formData.append('resource_id', resourceId);
                
                const response = await fetch(`${baseUrl}/api/resources/download.php`, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    alert(`✅ ${result.title || type} downloaded successfully!`);
                    if (result.file_url) {
                        window.open(result.file_url, '_blank');
                    }
                } else {
                    alert('Download failed: ' + (result.message || 'Unknown error'));
                }
            } catch (error) {
                console.error('Download error:', error);
                alert('Download failed: Network error');
            }
        }
    </script>
</body>
</html>