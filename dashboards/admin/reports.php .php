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
    <title>Admin Reports</title><?php
// Ultra simple reports.php - Save in C:\xampp\htdocs\School\dashboards\Admin\reports.php
session_start();

// Check if user is logged in (optional but recommended)
if (!isset($_SESSION['name']) && !isset($_SESSION['user_id'])) {
    // Redirect to login page if not logged in
    header('Location: ../login.php');
    exit();
}

// Simple array of reports
$reports = [
    'overview' => 'System Overview',
    'users' => 'User Statistics',
    'teachers' => 'Teacher Reports',
    'students' => 'Student Reports',
    'resources' => 'Resource Analytics'
];

// Validate the current report parameter
$current_report = $_GET['report'] ?? 'overview';
if (!array_key_exists($current_report, $reports)) {
    $current_report = 'overview'; // Default to overview if invalid report
}

// Sanitize the name display
$display_name = isset($_SESSION['name']) ? htmlspecialchars($_SESSION['name']) : 'Admin';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Admin Reports</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body { 
            font-family: Arial, sans-serif; 
            margin: 20px; 
            background: #f0f2f5; 
            line-height: 1.6;
        }
        
        .container { 
            max-width: 1200px; 
            margin: 0 auto; 
        }
        
        .header { 
            background: white; 
            padding: 20px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.1); 
        }
        
        .header h1 {
            margin-bottom: 10px;
            color: #333;
        }
        
        .header p {
            color: #666;
        }
        
        .nav { 
            background: white; 
            padding: 15px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            overflow: hidden; /* Clear float */
        }
        
        .nav a { 
            display: inline-block; 
            padding: 10px 20px; 
            margin-right: 10px; 
            text-decoration: none; 
            color: #333; 
            border-radius: 4px; 
            transition: all 0.3s ease;
        }
        
        .nav a:hover { 
            background: #4361ee; 
            color: white; 
        }
        
        .nav a.active { 
            background: #4361ee; 
            color: white; 
        }
        
        .nav a.back-btn {
            float: right;
            background: #dc3545; 
            color: white;
            margin-right: 0;
        }
        
        .nav a.back-btn:hover {
            background: #c82333;
        }
        
        .content { 
            background: white; 
            padding: 20px; 
            border-radius: 8px; 
            min-height: 400px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .content h2 {
            margin-bottom: 20px;
            color: #333;
            border-bottom: 2px solid #f0f2f5;
            padding-bottom: 10px;
        }
        
        .stats { 
            display: grid; 
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); 
            gap: 20px; 
            margin-top: 20px; 
        }
        
        .stat-card { 
            background: #f8f9fa; 
            padding: 20px; 
            border-radius: 8px; 
            text-align: center; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
        }
        
        .stat-card h3 { 
            font-size: 2em; 
            color: #4361ee; 
            margin-bottom: 10px; 
        }
        
        .stat-card p {
            color: #666;
            font-size: 0.9em;
        }
        
        .back-btn { 
            display: inline-block; 
            margin-top: 20px; 
            padding: 10px 20px; 
            background: #6c757d; 
            color: white; 
            text-decoration: none; 
            border-radius: 4px;
            transition: background 0.3s ease;
        }
        
        .back-btn:hover {
            background: #5a6268;
        }
        
        @media (max-width: 768px) {
            .nav a {
                display: block;
                margin-bottom: 10px;
                text-align: center;
            }
            
            .nav a.back-btn {
                float: none;
                display: block;
            }
            
            .stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📊 Admin Reports</h1>
            <p>Welcome, <?php echo $display_name; ?></p>
        </div>

        <div class="nav">
            <?php foreach ($reports as $key => $name): ?>
                <a href="?report=<?php echo urlencode($key); ?>" class="<?php echo $current_report == $key ? 'active' : ''; ?>">
                    <?php echo htmlspecialchars($name); ?>
                </a>
            <?php endforeach; ?>
            <a href="dashboard.php" class="back-btn">← Back to Dashboard</a>
        </div>

        <div class="content">
            <h2><?php echo htmlspecialchars($reports[$current_report]); ?></h2>
            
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
                        <h3>987</h3>
                        <p>Active Users</p>
                    </div>
                    <div class="stat-card">
                        <h3>23</h3>
                        <p>Pending Approval</p>
                    </div>
                    <div class="stat-card">
                        <h3>156</h3>
                        <p>New This Month</p>
                    </div>
                </div>
            <?php elseif ($current_report == 'teachers'): ?>
                <div class="stats">
                    <div class="stat-card">
                        <h3>56</h3>
                        <p>Total Teachers</p>
                    </div>
                    <div class="stat-card">
                        <h3>42</h3>
                        <p>Active Teachers</p>
                    </div>
                    <div class="stat-card">
                        <h3>8</h3>
                        <p>Departments</p>
                    </div>
                </div>
            <?php elseif ($current_report == 'students'): ?>
                <div class="stats">
                    <div class="stat-card">
                        <h3>1,178</h3>
                        <p>Total Students</p>
                    </div>
                    <div class="stat-card">
                        <h3>1,102</h3>
                        <p>Active Students</p>
                    </div>
                    <div class="stat-card">
                        <h3>12</h3>
                        <p>Average Class Size</p>
                    </div>
                </div>
            <?php elseif ($current_report == 'resources'): ?>
                <div class="stats">
                    <div class="stat-card">
                        <h3>45</h3>
                        <p>Total Resources</p>
                    </div>
                    <div class="stat-card">
                        <h3>32</h3>
                        <p>Available</p>
                    </div>
                    <div class="stat-card">
                        <h3>13</h3>
                        <p>In Use</p>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Add a note about data source -->
            <p style="margin-top: 20px; color: #666; font-style: italic; text-align: center;">
                Note: These are sample statistics. Connect to database for real data.
            </p>
        </div>
    </div>
</body>
</html>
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