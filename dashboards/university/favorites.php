<?php
// saved-downloads.php
require_once __DIR__ . '/../../config/config.php';

// Check if session is already started before starting a new one
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

$userId = $_SESSION['user_id'];
$userName = $_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Student';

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
    
    // Get user profile
    $stmt = $pdo->prepare("SELECT full_name, profile_picture, email FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $userName = $user['full_name'] ?? $userName;
        $profilePicture = $user['profile_picture'] ?? '';
        $userEmail = $user['email'] ?? '';
    }
} catch (Exception $e) {
    error_log("Error: " . $e->getMessage());
    $savedItems = [];
}

$nameParts = explode(' ', $userName);
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));

function getFileUrl($filePath, $isYoutube = false) {
    if ($isYoutube) return $filePath;
    if (empty($filePath)) return '#';
    if (strpos($filePath, 'http://') === 0 || strpos($filePath, 'https://') === 0) return $filePath;
    if (strpos($filePath, '/uploads/') === 0) return $filePath;
    return '/' . ltrim($filePath, '/');
}

function formatFileSize($bytes) {
    if ($bytes == 0) return 'Unknown';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = floor(log($bytes, 1024));
    return round($bytes / pow(1024, $i), 2) . ' ' . $units[$i];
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
        
        .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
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
            transition: transform 0.2s;
            position: relative;
        }
        
        .resource-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); }
        
        .resource-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 10px;
            color: var(--primary);
        }
        
        .resource-meta {
            display: flex;
            gap: 15px;
            font-size: 0.75rem;
            color: var(--text-soft);
            margin: 10px 0;
            flex-wrap: wrap;
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 20px;
        }
        
        .empty-state i { font-size: 4rem; color: #cbd5e1; margin-bottom: 20px; }
        
        .btn-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: var(--primary);
            color: white;
            text-decoration: none;
            border-radius: 30px;
            transition: all 0.2s;
        }
        
        .btn-back:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }
        
        .btn-remove {
            background: rgba(220, 38, 38, 0.1);
            color: #dc2626;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.2s;
            font-weight: 600;
        }
        
        .btn-remove:hover {
            background: #dc2626;
            color: white;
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
            transition: all 0.2s;
            font-weight: 600;
        }
        
        .btn-download:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }
        
        .button-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .saved-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #f59e0b;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            gap: 5px;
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
        
        @keyframes fadeOut {
            from { opacity: 1; transform: translateY(0); }
            to { opacity: 0; transform: translateY(-20px); }
        }
        
        @media (max-width: 640px) {
            .resource-grid { grid-template-columns: 1fr; }
        }
        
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
        
        <a href="dashboard.php" class="btn-back">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        
        <div class="user-menu">
            <div class="avatar" onclick="toggleDropdown()">
                <?php if (!empty($profilePicture)): ?>
                    <img src="<?php echo htmlspecialchars($profilePicture); ?>" alt="Profile">
                <?php else: ?>
                    <?php echo $initials; ?>
                <?php endif; ?>
            </div>
            <div class="dropdown-menu" id="dropdownMenu">
                <div class="dropdown-header">
                    <div class="user-name"><?php echo htmlspecialchars($userName); ?></div>
                    <div class="user-email"><?php echo htmlspecialchars($userEmail ?? ''); ?></div>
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
                <a href="/logout.php" class="dropdown-item">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
</div>

<div class="container">
    <h1 style="margin-top: 30px;"><i class="fas fa-bookmark" style="color: #f59e0b;"></i> Saved Downloads</h1>
    <p style="color: var(--text-soft); margin-top: 10px;">Documents you've saved for later</p>
    
    <?php if (!empty($savedItems)): ?>
    <div class="resource-grid">
        <?php foreach ($savedItems as $item): 
            $isYoutube = ($item['is_youtube'] ?? 0) == 1;
            $fileUrl = getFileUrl($item['file_path'] ?? '', $isYoutube);
        ?>
        <div class="resource-card" data-id="<?php echo $item['id']; ?>">
            <div class="saved-badge">
                <i class="fas fa-bookmark"></i> Saved
            </div>
            <div class="resource-title"><?php echo htmlspecialchars($item['title']); ?></div>
            <div style="margin-bottom: 10px;">
                <span class="course-badge" style="display: inline-block; background: #e0e7ff; color: #4338ca; padding: 4px 10px; border-radius: 12px; font-size: 0.7rem; font-weight: 600;">
                    <i class="fas fa-book"></i> <?php echo htmlspecialchars($item['course_name']); ?>
                </span>
                <?php if (!empty($item['unit_code'])): ?>
                <span class="unit-badge" style="display: inline-block; background: #fef3c7; color: #92400e; padding: 4px 10px; border-radius: 12px; font-size: 0.7rem; font-weight: 600; margin-left: 5px;">
                    <i class="fas fa-code"></i> <?php echo htmlspecialchars($item['unit_code']); ?>
                </span>
                <?php endif; ?>
            </div>
            <?php if (!empty($item['description'])): ?>
            <div style="font-size: 0.8rem; color: var(--text-soft); margin: 8px 0;">
                <?php echo htmlspecialchars(substr($item['description'], 0, 100)); ?>...
            </div>
            <?php endif; ?>
            <div class="resource-meta">
                <span><i class="fas fa-download"></i> <?php echo $item['download_count'] ?? 0; ?></span>
                <span><i class="fas fa-eye"></i> <?php echo $item['view_count'] ?? 0; ?></span>
                <span><i class="far fa-calendar"></i> Saved on <?php echo date('M d, Y', strtotime($item['saved_at'])); ?></span>
                <?php if ($item['file_size'] > 0): ?>
                <span><i class="fas fa-hdd"></i> <?php echo formatFileSize($item['file_size']); ?></span>
                <?php endif; ?>
            </div>
            <div class="button-group">
                <button class="btn-remove" onclick="removeSaved(<?php echo $item['id']; ?>, this)">
                    <i class="fas fa-trash"></i> Remove
                </button>
                <?php if (!$isYoutube && $fileUrl && $fileUrl != '#'): ?>
                <a href="<?php echo htmlspecialchars($fileUrl); ?>" download class="btn-download">
                    <i class="fas fa-download"></i> Download
                </a>
                <?php elseif ($isYoutube): ?>
                <a href="<?php echo htmlspecialchars($fileUrl); ?>" target="_blank" class="btn-download">
                    <i class="fas fa-play"></i> Watch
                </a>
                <?php endif; ?>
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
            card.style.animation = 'fadeOut 0.3s ease';
            setTimeout(() => {
                card.remove();
                showToast('Removed from saved', 'success');
                
                if (document.querySelectorAll('.resource-card').length === 0) {
                    location.reload();
                }
            }, 300);
        } else {
            showToast(data.error || 'Error removing', 'error');
        }
    })
    .catch(error => {
        showToast('Error removing saved item', 'error');
    });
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
</script>
</body>
</html>