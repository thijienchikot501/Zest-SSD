<?php
// Save as: C:\xampp\htdocs\School\dashboards\Teacher\analytics.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('teacher');

// Database connection
try {
    $db = new PDO(
        "mysql:host=localhost;dbname=edusmart_db;charset=utf8mb4",
        "root",
        "",
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

$teacherId = $_SESSION['user_id'];
$period = $_GET['period'] ?? 'month';

// Get date range based on period
$dateRange = '';
switch ($period) {
    case 'week':
        $dateRange = 'DATE_SUB(NOW(), INTERVAL 7 DAY)';
        break;
    case 'month':
        $dateRange = 'DATE_SUB(NOW(), INTERVAL 30 DAY)';
        break;
    case 'year':
        $dateRange = 'DATE_SUB(NOW(), INTERVAL 365 DAY)';
        break;
    default:
        $dateRange = 'DATE_SUB(NOW(), INTERVAL 30 DAY)';
}

// Get overall statistics
$stats = [];

// Total resources
$stmt = $db->prepare("SELECT COUNT(*) FROM resources WHERE teacher_id = ?");
$stmt->execute([$teacherId]);
$stats['total_resources'] = $stmt->fetchColumn();

// Total views
$stmt = $db->prepare("SELECT COALESCE(SUM(view_count), 0) FROM resources WHERE teacher_id = ?");
$stmt->execute([$teacherId]);
$stats['total_views'] = $stmt->fetchColumn();

// Total downloads
$stmt = $db->prepare("SELECT COALESCE(SUM(download_count), 0) FROM resources WHERE teacher_id = ?");
$stmt->execute([$teacherId]);
$stats['total_downloads'] = $stmt->fetchColumn();

// Average views per resource
$stats['avg_views'] = $stats['total_resources'] > 0 ? round($stats['total_views'] / $stats['total_resources'], 1) : 0;

// Resources by type
$typeStmt = $db->prepare("
    SELECT type, COUNT(*) as count, SUM(view_count) as views, SUM(download_count) as downloads
    FROM resources 
    WHERE teacher_id = ? 
    GROUP BY type
    ORDER BY count DESC
");
$typeStmt->execute([$teacherId]);
$resourcesByType = $typeStmt->fetchAll();

// Daily views for chart
$dailyStmt = $db->prepare("
    SELECT 
        DATE(created_at) as date,
        COUNT(*) as uploads,
        COALESCE(SUM(view_count), 0) as views,
        COALESCE(SUM(download_count), 0) as downloads
    FROM resources 
    WHERE teacher_id = ? AND created_at >= $dateRange
    GROUP BY DATE(created_at)
    ORDER BY date
");
$dailyStmt->execute([$teacherId]);
$dailyData = $dailyStmt->fetchAll();

// Top performing resources
$topStmt = $db->prepare("
    SELECT id, title, type, view_count, download_count, created_at
    FROM resources 
    WHERE teacher_id = ?
    ORDER BY view_count DESC, download_count DESC
    LIMIT 5
");
$topStmt->execute([$teacherId]);
$topResources = $topStmt->fetchAll();

// Get quiz statistics
$quizStats = [];
$quizStmt = $db->prepare("
    SELECT 
        COUNT(*) as total_quizzes,
        SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) as published_quizzes
    FROM quizzes 
    WHERE teacher_id = ?
");
$quizStmt->execute([$teacherId]);
$quizStats = $quizStmt->fetch();

$teacherName = $_SESSION['teacher_name'] ?? $_SESSION['name'] ?? 'Teacher';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Teacher Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary: #7209b7;
            --primary-dark: #560bad;
            --secondary: #3a0ca3;
            --success: #4cc9f0;
            --warning: #f72585;
            --dark: #1e293b;
            --light: #f8fafc;
            --bg-card: #ffffff;
            --bg-secondary: #f1f5f9;
            --text-primary: #1e293b;
            --text-secondary: #475569;
            --text-tertiary: #64748b;
            --border-color: #e2e8f0;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --radius: 0.5rem;
            --radius-lg: 1rem;
            --transition: all 0.3s ease;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--light);
            color: var(--text-primary);
        }

        .dashboard-nav {
            background: var(--bg-card);
            padding: 1rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .nav-brand {
            display: flex;
            align-items: center;
            gap: 1rem;
            text-decoration: none;
            color: var(--text-primary);
        }

        .nav-logo {
            width: 40px;
            height: 40px;
            background: var(--primary);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }

        .nav-brand h1 {
            font-size: 1.25rem;
            font-weight: 600;
        }

        .nav-user {
            display: flex;
            align-items: center;
            gap: 1.5rem;
        }

        .nav-user span {
            padding: 0.5rem 1rem;
            background: var(--bg-secondary);
            border-radius: 9999px;
            font-size: 0.875rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .logout-btn {
            color: var(--warning);
            text-decoration: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            border: 1px solid var(--warning);
            transition: var(--transition);
        }

        .logout-btn:hover {
            background: var(--warning);
            color: white;
        }

        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 0 2rem;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            flex-wrap: wrap;
            gap: 1rem;
        }

        .header h1 {
            font-size: 2rem;
            color: var(--primary);
        }

        .period-selector {
            display: flex;
            gap: 0.5rem;
            background: var(--bg-card);
            padding: 0.5rem;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
        }

        .period-btn {
            padding: 0.5rem 1rem;
            border: none;
            background: none;
            border-radius: var(--radius);
            cursor: pointer;
            font-weight: 500;
            transition: var(--transition);
        }

        .period-btn:hover {
            background: var(--bg-secondary);
        }

        .period-btn.active {
            background: var(--primary);
            color: white;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--bg-card);
            padding: 1.5rem;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: var(--transition);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: var(--radius);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: white;
        }

        .stat-info h3 {
            font-size: 2rem;
            margin-bottom: 0.25rem;
            color: var(--text-primary);
        }

        .stat-info p {
            color: var(--text-secondary);
            font-weight: 500;
        }

        .charts-row {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        @media (max-width: 1024px) {
            .charts-row {
                grid-template-columns: 1fr;
            }
        }

        .chart-card {
            background: var(--bg-card);
            padding: 1.5rem;
            border-radius: var(--radius-lg);
            box-shadow: var(--shadow);
        }

        .chart-card h2 {
            margin-bottom: 1.5rem;
            font-size: 1.25rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .chart-card h2 i {
            color: var(--primary);
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        .resources-section {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        @media (max-width: 768px) {
            .resources-section {
                grid-template-columns: 1fr;
            }
        }

        .resource-list {
            list-style: none;
        }

        .resource-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid var(--border-color);
        }

        .resource-item:last-child {
            border-bottom: none;
        }

        .resource-info h4 {
            margin-bottom: 0.25rem;
            font-size: 1rem;
        }

        .resource-meta {
            font-size: 0.875rem;
            color: var(--text-tertiary);
        }

        .resource-stats {
            display: flex;
            gap: 1rem;
        }

        .resource-stat {
            text-align: center;
            font-size: 0.875rem;
        }

        .resource-stat strong {
            display: block;
            font-size: 1.25rem;
            color: var(--primary);
        }

        .type-stats {
            display: grid;
            gap: 1rem;
        }

        .type-item {
            padding: 1rem;
            background: var(--bg-secondary);
            border-radius: var(--radius);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .type-name {
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .type-count {
            background: var(--primary);
            color: white;
            padding: 0.25rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.875rem;
        }

        .type-stats-small {
            font-size: 0.875rem;
            color: var(--text-secondary);
        }

        .insight-card {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            padding: 1.5rem;
            border-radius: var(--radius-lg);
            margin-top: 1.5rem;
        }

        .insight-card h3 {
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .insight-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 1rem;
        }

        .insight-item {
            text-align: center;
            padding: 1rem;
            background: rgba(255, 255, 255, 0.1);
            border-radius: var(--radius);
        }

        .insight-value {
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 0.25rem;
        }

        .insight-label {
            font-size: 0.875rem;
            opacity: 0.9;
        }

        @media (max-width: 768px) {
            .container {
                padding: 0 1rem;
            }
            
            .header {
                flex-direction: column;
                text-align: center;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .resource-item {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .resource-stats {
                width: 100%;
                justify-content: space-around;
            }
        }
    </style>
</head>
<body>
    <nav class="dashboard-nav">
        <a href="dashboard.php" class="nav-brand">
            <div class="nav-logo">
                <i class="fas fa-chalkboard-teacher"></i>
            </div>
            <h1>School Management - Teacher</h1>
        </a>
        <div class="nav-user">
            <span><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($teacherName); ?></span>
            <a href="../../logout.php" class="logout-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </nav>

    <div class="container">
        <div class="header">
            <h1><i class="fas fa-chart-line"></i> Analytics Dashboard</h1>
            <div class="period-selector">
                <a href="?period=week" class="period-btn <?php echo $period === 'week' ? 'active' : ''; ?>">Week</a>
                <a href="?period=month" class="period-btn <?php echo $period === 'month' ? 'active' : ''; ?>">Month</a>
                <a href="?period=year" class="period-btn <?php echo $period === 'year' ? 'active' : ''; ?>">Year</a>
            </div>
        </div>

        <!-- Key Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #7209b7, #560bad);">
                    <i class="fas fa-book"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_resources']); ?></h3>
                    <p>Total Resources</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #f72585, #b5179e);">
                    <i class="fas fa-eye"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_views']); ?></h3>
                    <p>Total Views</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #4cc9f0, #4895ef);">
                    <i class="fas fa-download"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['total_downloads']); ?></h3>
                    <p>Total Downloads</p>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669);">
                    <i class="fas fa-chart-bar"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo number_format($stats['avg_views']); ?></h3>
                    <p>Avg Views/Resource</p>
                </div>
            </div>
        </div>

        <!-- Charts -->
        <div class="charts-row">
            <div class="chart-card">
                <h2><i class="fas fa-calendar"></i> Activity Over Time</h2>
                <div class="chart-container">
                    <canvas id="activityChart"></canvas>
                </div>
            </div>
            
            <div class="chart-card">
                <h2><i class="fas fa-pie-chart"></i> Resources by Type</h2>
                <div class="chart-container">
                    <canvas id="typeChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Resources Analysis -->
        <div class="resources-section">
            <div class="chart-card">
                <h2><i class="fas fa-star"></i> Top Performing Resources</h2>
                <?php if (empty($topResources)): ?>
                    <div style="text-align: center; padding: 3rem; color: var(--text-tertiary);">
                        <i class="fas fa-folder-open" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>No resources yet</p>
                    </div>
                <?php else: ?>
                    <div class="resource-list">
                        <?php foreach ($topResources as $resource): ?>
                            <div class="resource-item">
                                <div class="resource-info">
                                    <h4><?php echo htmlspecialchars($resource['title']); ?></h4>
                                    <div class="resource-meta">
                                        <i class="fas fa-tag"></i> <?php echo ucfirst($resource['type']); ?> • 
                                        <i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($resource['created_at'])); ?>
                                    </div>
                                </div>
                                <div class="resource-stats">
                                    <div class="resource-stat">
                                        <strong><?php echo number_format($resource['view_count']); ?></strong>
                                        <span>Views</span>
                                    </div>
                                    <div class="resource-stat">
                                        <strong><?php echo number_format($resource['download_count']); ?></strong>
                                        <span>Downloads</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="chart-card">
                <h2><i class="fas fa-chart-pie"></i> Performance by Type</h2>
                <?php if (empty($resourcesByType)): ?>
                    <div style="text-align: center; padding: 3rem; color: var(--text-tertiary);">
                        <i class="fas fa-chart-bar" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>No data available</p>
                    </div>
                <?php else: ?>
                    <div class="type-stats">
                        <?php foreach ($resourcesByType as $type): ?>
                            <div class="type-item">
                                <div>
                                    <div class="type-name">
                                        <i class="fas fa-<?php 
                                            echo $type['type'] === 'document' ? 'file-alt' : 
                                                ($type['type'] === 'video' ? 'video' : 
                                                ($type['type'] === 'image' ? 'image' : 'file')); 
                                        ?>"></i>
                                        <?php echo ucfirst($type['type']); ?>
                                        <span class="type-count"><?php echo $type['count']; ?></span>
                                    </div>
                                    <div class="type-stats-small">
                                        <?php echo number_format($type['views']); ?> views • 
                                        <?php echo number_format($type['downloads']); ?> downloads
                                    </div>
                                </div>
                                <div style="text-align: right;">
                                    <strong><?php echo $type['count'] > 0 ? round($type['views'] / $type['count'], 1) : 0; ?></strong>
                                    <span style="display: block; font-size: 0.75rem; color: var(--text-tertiary);">avg views</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Insights -->
        <div class="insight-card">
            <h3><i class="fas fa-lightbulb"></i> Quick Insights</h3>
            <div class="insight-grid">
                <div class="insight-item">
                    <div class="insight-value"><?php echo number_format($stats['total_views']); ?></div>
                    <div class="insight-label">Total Views</div>
                </div>
                <div class="insight-item">
                    <div class="insight-value"><?php echo number_format($stats['total_downloads']); ?></div>
                    <div class="insight-label">Total Downloads</div>
                </div>
                <div class="insight-item">
                    <div class="insight-value"><?php echo $stats['total_resources'] > 0 ? round(($stats['total_downloads'] / $stats['total_resources']) * 100, 1) : 0; ?>%</div>
                    <div class="insight-label">Download Rate</div>
                </div>
                <div class="insight-item">
                    <div class="insight-value"><?php echo $quizStats['published_quizzes'] ?? 0; ?></div>
                    <div class="insight-label">Published Quizzes</div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Activity Chart
        const ctx1 = document.getElementById('activityChart').getContext('2d');
        new Chart(ctx1, {
            type: 'line',
            data: {
                labels: [<?php 
                    $dates = [];
                    foreach ($dailyData as $d) {
                        $dates[] = "'" . date('M d', strtotime($d['date'])) . "'";
                    }
                    echo implode(',', $dates);
                ?>],
                datasets: [{
                    label: 'Views',
                    data: [<?php 
                        $views = [];
                        foreach ($dailyData as $d) {
                            $views[] = $d['views'];
                        }
                        echo implode(',', $views);
                    ?>],
                    borderColor: '#7209b7',
                    backgroundColor: 'rgba(114, 9, 183, 0.1)',
                    tension: 0.4,
                    fill: true
                }, {
                    label: 'Downloads',
                    data: [<?php 
                        $downloads = [];
                        foreach ($dailyData as $d) {
                            $downloads[] = $d['downloads'];
                        }
                        echo implode(',', $downloads);
                    ?>],
                    borderColor: '#4cc9f0',
                    backgroundColor: 'rgba(76, 201, 240, 0.1)',
                    tension: 0.4,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            stepSize: 1
                        }
                    }
                }
            }
        });

        // Type Chart
        const ctx2 = document.getElementById('typeChart').getContext('2d');
        new Chart(ctx2, {
            type: 'doughnut',
            data: {
                labels: [<?php 
                    $types = [];
                    foreach ($resourcesByType as $t) {
                        $types[] = "'" . ucfirst($t['type']) . "'";
                    }
                    echo implode(',', $types);
                ?>],
                datasets: [{
                    data: [<?php 
                        $counts = [];
                        foreach ($resourcesByType as $t) {
                            $counts[] = $t['count'];
                        }
                        echo implode(',', $counts);
                    ?>],
                    backgroundColor: [
                        '#7209b7',
                        '#f72585',
                        '#4cc9f0',
                        '#10b981',
                        '#fb8500'
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html>