<?php
// saved-downloads.php
require_once __DIR__ . '/../../config/config.php';

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

$userId = $_SESSION['user_id'];

try {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT u.*, s.saved_at
        FROM student_uploads u
        INNER JOIN saved_downloads s ON u.id = s.resource_id
        WHERE s.user_id = ? AND u.status = 'approved'
        ORDER BY s.saved_at DESC
    ");
    $stmt->execute([$userId]);
    $savedItems = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $savedItems = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Saved Downloads - University Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-light); }
        
        .header {
            background: white;
            box-shadow: var(--shadow);
            padding: 20px 0;
            margin-bottom: 30px;
        }
        
        .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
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
        }
        
        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .resource-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 24px;
            margin: 30px 0;
        }
        
        .resource-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            border-left: 5px solid #f59e0b;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 20px;
        }
        
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 30px;
        }
        
        .btn-remove {
            background: rgba(220, 38, 38, 0.1);
            color: #dc2626;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            cursor: pointer;
        }
        
        .btn-download {
            background: var(--primary);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
    </style>
</head>
<body>
<div class="header">
    <div class="container header-content">
        <a href="dashboard.php" class="logo">
            <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
            <span class="logo-text">ZEST SSD</span>
        </a>
        <a href="dashboard.php" class="btn-back">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
    </div>
</div>

<div class="container">
    <h1><i class="fas fa-bookmark" style="color: #f59e0b;"></i> Saved Downloads</h1>
    <p style="color: var(--text-soft); margin-top: 10px;">Documents you've saved for later</p>
    
    <?php if (!empty($savedItems)): ?>
    <div class="resource-grid">
        <?php foreach ($savedItems as $item): ?>
        <div class="resource-card">
            <h3><?php echo htmlspecialchars($item['title']); ?></h3>
            <p style="color: var(--text-soft); margin: 10px 0;">
                <i class="fas fa-book"></i> <?php echo htmlspecialchars($item['course_name']); ?>
                <?php if ($item['unit_code']): ?>
                | <i class="fas fa-code"></i> <?php echo htmlspecialchars($item['unit_code']); ?>
                <?php endif; ?>
            </p>
            <p style="font-size: 0.85rem; color: var(--text-soft);">
                <i class="far fa-calendar"></i> Saved on <?php echo date('M d, Y', strtotime($item['saved_at'])); ?>
            </p>
            <div style="margin-top: 15px; display: flex; gap: 10px;">
                <button class="btn-remove" onclick="removeSaved(<?php echo $item['id']; ?>, this)">
                    <i class="fas fa-trash"></i> Remove
                </button>
                <a href="<?php echo htmlspecialchars($item['file_path']); ?>" download class="btn-download">
                    <i class="fas fa-download"></i> Download
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <i class="fas fa-bookmark" style="font-size: 4rem; color: #cbd5e1;"></i>
        <h3>No Saved Downloads</h3>
        <p>Save documents by clicking the bookmark icon on any document!</p>
        <a href="dashboard.php" class="btn-back" style="margin-top: 20px; display: inline-block;">
            Browse Documents
        </a>
    </div>
    <?php endif; ?>
</div>

<script>
function removeSaved(resourceId, button) {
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
            const card = button.closest('.resource-card');
            card.remove();
            if (document.querySelectorAll('.resource-card').length === 0) {
                location.reload();
            }
        }
    });
}
</script>
</body>
</html>