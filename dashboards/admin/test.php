<?php
// Ultra simple reports.php - Save in C:\xampp\htdocs\School\dashboards\Admin\reports.php
session_start();

// Simple array of reports
$reports = [
    'overview' => 'System Overview',
    'users' => 'User Statistics',
    'teachers' => 'Teacher Reports',
    'students' => 'Student Reports',
    'resources' => 'Resource Analytics'
];

$current_report = $_GET['report'] ?? 'overview';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Reports</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f0f2f5; }
        .container { max-width: 1200px; margin: 0 auto; }
        .header { background: white; padding: 20px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        .nav { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .nav a { display: inline-block; padding: 10px 20px; margin-right: 10px; text-decoration: none; color: #333; border-radius: 4px; }
        .nav a:hover { background: #4361ee; color: white; }
        .nav a.active { background: #4361ee; color: white; }
        .content { background: white; padding: 20px; border-radius: 8px; min-height: 400px; }
        .stats { display: grid; grid-template-columns: repeat(3,1fr); gap: 20px; margin-top: 20px; }
        .stat-card { background: #f8f9fa; padding: 20px; border-radius: 8px; text-align: center; }
        .stat-card h3 { font-size: 2em; color: #4361ee; margin-bottom: 10px; }
        .back-btn { display: inline-block; margin-top: 20px; padding: 10px 20px; background: #6c757d; color: white; text-decoration: none; border-radius: 4px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📊 Admin Reports</h1>
            <p>Welcome, <?php echo htmlspecialchars($_SESSION['name'] ?? 'Admin'); ?></p>
        </div>

        <div class="nav">
            <?php foreach ($reports as $key => $name): ?>
                <a href="?report=<?php echo $key; ?>" class="<?php echo $current_report == $key ? 'active' : ''; ?>">
                    <?php echo $name; ?>
                </a>
            <?php endforeach; ?>
            <a href="dashboard.php" style="float: right; background: #dc3545; color: white;">← Back</a>
        </div>

        <div class="content">
            <h2><?php echo $reports[$current_report]; ?></h2>
            
            <?php if ($current_report == 'overview'): ?>
                <div class="stats">
                    <div class="stat-card">
                        <h3>1,234</h3>
                        <p>Total Users</p>
                    </div>
                    <div class="stat-card">
                        <h3>56</h3>
                        <p>Teachers</p>
                    </div>
                    <div class="stat-card">
                        <h3>1,178</h3>
                        <p>Students</p>
                    </div>
                </div>
            <?php elseif ($current_report == 'users'): ?>
                <div class="stats">
                    <div class="stat-card">
                        <h3>Active: 987</h3>
                        <p>Active Users</p>
                    </div>
                    <div class="stat-card">
                        <h3>Pending: 23</h3>
                        <p>Pending Approval</p>
                    </div>
                </div>
            <?php else: ?>
                <p>Report content for <?php echo $reports[$current_report]; ?> would be displayed here.</p>
                <p>This is a simplified version to verify the page works.</p>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>