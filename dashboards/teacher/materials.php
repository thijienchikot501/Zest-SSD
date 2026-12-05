<?php
session_start();

// Correct path for InfinityFree
require_once __DIR__ . '/../../config/config.php';

// Check if user is logged in
if(!isset($_SESSION['user_id'])){
    header("Location: ../login.php");
    exit();
}

// Get user info
$fullname = isset($_SESSION['fullname']) ? $_SESSION['fullname'] : 'Teacher';
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
$user_id = $_SESSION['user_id'];

// Handle file upload
$upload_message = '';
$upload_success = false;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['material'])) {
    
    // Check if file was actually uploaded (no error)
    if ($_FILES['material']['error'] === UPLOAD_ERR_NO_FILE) {
        $upload_message = "Please select a file to upload.";
    } 
    elseif ($_FILES['material']['error'] !== UPLOAD_ERR_OK) {
        $upload_message = "Upload error: " . getUploadErrorMessage($_FILES['material']['error']);
    }
    elseif ($_FILES['material']['size'] == 0) {
        $upload_message = "The uploaded file is empty. Please select a valid file.";
    }
    else {
        $target_dir = $_SERVER['DOCUMENT_ROOT'] . "/uploads/materials/";
        
        // Create directory if not exists
        if (!file_exists($target_dir)) {
            mkdir($target_dir, 0777, true);
        }
        
        // Clean filename
        $original_name = $_FILES['material']['name'];
        $file_extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));
        $file_name = time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', str_replace('.' . $file_extension, '', $original_name)) . '.' . $file_extension;
        $target_file = $target_dir . $file_name;
        $file_tmp = $_FILES['material']['tmp_name'];
        $file_size = $_FILES['material']['size'];
        
        // Allowed file types
        $allowed_extensions = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png'];
        
        // Validate extension
        if (!in_array($file_extension, $allowed_extensions)) {
            $upload_message = "File type not allowed. Allowed: " . implode(', ', $allowed_extensions);
            $upload_message .= "<br>Your file: " . htmlspecialchars($original_name) . " (Extension: .$file_extension)";
        }
        // Validate size (10MB)
        elseif ($file_size > 10 * 1024 * 1024) {
            $upload_message = "File is too large. Max 10MB allowed. Your file: " . round($file_size / 1024 / 1024, 2) . "MB";
        }
        else {
            // Try to get MIME type (with fallback)
            $mime_type = '';
            if (function_exists('finfo_open') && !empty($file_tmp) && file_exists($file_tmp)) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                if ($finfo) {
                    $mime_type = finfo_file($finfo, $file_tmp);
                    finfo_close($finfo);
                }
            }
            
            // Upload file
            if (move_uploaded_file($file_tmp, $target_file)) {
                // Save to database
                try {
                    $db = getDBConnection();
                    
                    // Create table if not exists
                    $db->exec("
                        CREATE TABLE IF NOT EXISTS `teaching_materials` (
                            `id` int(11) NOT NULL AUTO_INCREMENT,
                            `user_id` int(11) NOT NULL,
                            `file_name` varchar(255) NOT NULL,
                            `original_name` varchar(255) NOT NULL,
                            `file_path` varchar(500) NOT NULL,
                            `file_type` varchar(50) DEFAULT NULL,
                            `file_size` bigint(20) DEFAULT 0,
                            `download_count` int(11) DEFAULT 0,
                            `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
                            PRIMARY KEY (`id`),
                            KEY `idx_user_id` (`user_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
                    ");
                    
                    $stmt = $db->prepare("
                        INSERT INTO teaching_materials (user_id, file_name, original_name, file_path, file_type, file_size, created_at) 
                        VALUES (?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $relative_path = "uploads/materials/" . $file_name;
                    $stmt->execute([$user_id, $file_name, $original_name, $relative_path, $file_extension, $file_size]);
                    
                    $upload_message = "File uploaded successfully!";
                    $upload_success = true;
                } catch (PDOException $e) {
                    $upload_message = "Database error: " . $e->getMessage();
                    // Delete uploaded file if database insert fails
                    if (file_exists($target_file)) {
                        unlink($target_file);
                    }
                }
            } else {
                $upload_message = "Sorry, there was an error uploading your file. Please check folder permissions.";
            }
        }
    }
}

// Helper function for upload errors
function getUploadErrorMessage($error_code) {
    switch ($error_code) {
        case UPLOAD_ERR_INI_SIZE:
            return "File exceeds server upload limit";
        case UPLOAD_ERR_FORM_SIZE:
            return "File exceeds form upload limit";
        case UPLOAD_ERR_PARTIAL:
            return "File was only partially uploaded";
        case UPLOAD_ERR_NO_FILE:
            return "No file was selected";
        case UPLOAD_ERR_NO_TMP_DIR:
            return "Missing temporary folder";
        case UPLOAD_ERR_CANT_WRITE:
            return "Failed to write file to disk";
        case UPLOAD_ERR_EXTENSION:
            return "File upload stopped by extension";
        default:
            return "Unknown upload error";
    }
}

// Fetch user's uploaded materials
$materials = [];
try {
    $db = getDBConnection();
    $stmt = $db->prepare("SELECT * FROM teaching_materials WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$user_id]);
    $materials = $stmt->fetchAll();
} catch (PDOException $e) {
    $materials = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Teaching Materials | ZEST SSD</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    background: linear-gradient(135deg, #0f172a 0%, #0a0f1c 100%);
    color: #e2e8f0;
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
  }

  .app-wrapper {
    max-width: 1300px;
    margin: 0 auto;
    padding: 30px 40px;
  }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 40px;
    padding-bottom: 20px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.2);
  }

  .logo-area h1 {
    font-size: 1.8rem;
    font-weight: 700;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    display: inline-flex;
    align-items: center;
    gap: 10px;
  }

  .logo-area p {
    font-size: 0.85rem;
    color: #94a3b8;
    margin-top: 6px;
  }

  .user-area {
    display: flex;
    align-items: center;
    gap: 16px;
    background: rgba(30, 41, 59, 0.5);
    backdrop-filter: blur(10px);
    padding: 8px 20px 8px 16px;
    border-radius: 60px;
    border: 1px solid rgba(96, 165, 250, 0.2);
  }

  .user-avatar {
    width: 42px;
    height: 42px;
    background: linear-gradient(145deg, #3b82f6, #8b5cf6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1.1rem;
  }

  .user-info .name {
    font-weight: 600;
    font-size: 0.9rem;
  }

  .user-info .role {
    font-size: 0.7rem;
    color: #94a3b8;
  }

  .logout-link {
    color: #f87171;
    text-decoration: none;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: 0.2s;
  }

  .logout-link:hover {
    color: #ef4444;
  }

  .upload-section {
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(10px);
    border-radius: 32px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    padding: 40px;
    margin-bottom: 40px;
  }

  .upload-area {
    border: 2px dashed rgba(96, 165, 250, 0.3);
    border-radius: 24px;
    padding: 50px;
    text-align: center;
    transition: all 0.3s ease;
  }

  .upload-area i {
    font-size: 4rem;
    color: #60a5fa;
    margin-bottom: 20px;
  }

  .upload-area h3 {
    font-size: 1.5rem;
    margin-bottom: 10px;
  }

  .upload-area p {
    color: #94a3b8;
    margin-bottom: 20px;
  }

  .btn-primary {
    background: linear-gradient(95deg, #3b82f6, #8b5cf6);
    border: none;
    padding: 14px 28px;
    border-radius: 40px;
    font-weight: 600;
    color: white;
    cursor: pointer;
    transition: all 0.2s;
    font-size: 0.9rem;
    display: inline-flex;
    align-items: center;
    gap: 10px;
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px -8px rgba(59, 130, 246, 0.4);
  }

  .btn-secondary {
    background: rgba(51, 65, 85, 0.8);
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 8px 18px;
    border-radius: 40px;
    color: white;
    cursor: pointer;
    transition: 0.2s;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    text-decoration: none;
  }

  .btn-secondary:hover {
    background: #334155;
  }

  .alert {
    padding: 15px 20px;
    border-radius: 16px;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .alert-success {
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(16, 185, 129, 0.3);
    color: #10b981;
  }

  .alert-error {
    background: rgba(239, 68, 68, 0.1);
    border: 1px solid rgba(239, 68, 68, 0.3);
    color: #f87171;
  }

  .materials-section {
    background: rgba(15, 23, 42, 0.4);
    border-radius: 32px;
    padding: 30px;
  }

  .section-title {
    font-size: 1.5rem;
    font-weight: 600;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
  }

  .materials-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
    gap: 20px;
  }

  .material-card {
    background: rgba(30, 41, 59, 0.6);
    border-radius: 20px;
    padding: 20px;
    transition: all 0.3s ease;
    border: 1px solid rgba(96, 165, 250, 0.15);
  }

  .material-card:hover {
    transform: translateY(-3px);
    border-color: rgba(96, 165, 250, 0.4);
  }

  .material-icon {
    font-size: 2.5rem;
    margin-bottom: 15px;
  }

  .material-icon i {
    color: #60a5fa;
  }

  .material-title {
    font-weight: 600;
    font-size: 0.9rem;
    margin-bottom: 8px;
    word-break: break-word;
  }

  .material-meta {
    font-size: 0.75rem;
    color: #94a3b8;
    margin-bottom: 15px;
  }

  .material-actions {
    display: flex;
    gap: 10px;
    margin-top: 15px;
  }

  .empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #64748b;
    grid-column: 1/-1;
  }

  .empty-state i {
    font-size: 4rem;
    margin-bottom: 20px;
    opacity: 0.5;
  }

  .toast-msg {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: #1e293b;
    backdrop-filter: blur(10px);
    padding: 12px 24px;
    border-radius: 60px;
    border-left: 4px solid #10b981;
    color: white;
    font-weight: 500;
    z-index: 1100;
  }

  .fade-out {
    opacity: 0;
    transform: translateX(20px);
  }

  @media (max-width: 768px) {
    .app-wrapper {
      padding: 20px;
    }
    .upload-area {
      padding: 30px;
    }
    .materials-grid {
      grid-template-columns: 1fr;
    }
  }
</style>
</head>
<body>

<div class="app-wrapper">
  <div class="header">
    <div class="logo-area">
      <h1><i class="fas fa-folder-open"></i> Teaching Materials</h1>
      <p><i class="fas fa-upload"></i> Upload and manage your teaching resources</p>
    </div>
    <div class="user-area">
      <div class="user-avatar" id="userAvatar">
        <?php echo strtoupper(substr($fullname, 0, 1)); ?>
      </div>
      <div class="user-info">
        <div class="name"><?php echo htmlspecialchars($fullname); ?></div>
        <div class="role"><?php echo htmlspecialchars($role); ?> · Materials Manager</div>
      </div>
      <a href="../logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Exit</a>
    </div>
  </div>

  <div class="upload-section">
    <div class="upload-area">
      <i class="fas fa-cloud-upload-alt"></i>
      <h3>Upload Teaching Materials</h3>
      <p>Upload PDFs, Documents, Presentations, Images, and more</p>
      <form method="POST" enctype="multipart/form-data" id="uploadForm">
        <input type="file" name="material" id="fileInput" style="display: none;" accept=".pdf,.doc,.docx,.ppt,.pptx,.txt,.jpg,.jpeg,.png">
        <button type="button" class="btn-primary" onclick="document.getElementById('fileInput').click()">
          <i class="fas fa-plus"></i> Choose File
        </button>
        <button type="submit" class="btn-primary" style="margin-left: 10px;">
          <i class="fas fa-upload"></i> Upload
        </button>
      </form>
      <p style="margin-top: 15px; font-size: 0.8rem; color: #64748b;">
        <i class="fas fa-info-circle"></i> Max file size: 10MB | Allowed: PDF, DOC, DOCX, PPT, PPTX, TXT, JPG, PNG
      </p>
    </div>
  </div>

  <?php if ($upload_message): ?>
    <div class="alert alert-<?php echo $upload_success ? 'success' : 'error'; ?>">
      <i class="fas fa-<?php echo $upload_success ? 'check-circle' : 'exclamation-circle'; ?>"></i>
      <?php echo $upload_message; ?>
    </div>
  <?php endif; ?>

  <div class="materials-section">
    <div class="section-title">
      <i class="fas fa-database"></i>
      <span>My Teaching Materials (<?php echo count($materials); ?>)</span>
    </div>
    <div class="materials-grid">
      <?php if (empty($materials)): ?>
        <div class="empty-state">
          <i class="fas fa-folder-open"></i>
          <p>No materials uploaded yet</p>
          <p style="font-size: 0.8rem; margin-top: 8px;">Upload your first teaching material using the form above</p>
        </div>
      <?php else: ?>
        <?php foreach ($materials as $material): ?>
          <div class="material-card">
            <div class="material-icon">
              <?php
              $icon = 'fa-file-alt';
              $ext = strtolower($material['file_type']);
              if (in_array($ext, ['jpg', 'jpeg', 'png'])) $icon = 'fa-file-image';
              elseif ($ext == 'pdf') $icon = 'fa-file-pdf';
              elseif (in_array($ext, ['doc', 'docx'])) $icon = 'fa-file-word';
              elseif (in_array($ext, ['ppt', 'pptx'])) $icon = 'fa-file-powerpoint';
              elseif ($ext == 'txt') $icon = 'fa-file-alt';
              ?>
              <i class="fas <?php echo $icon; ?>"></i>
            </div>
            <div class="material-title"><?php echo htmlspecialchars($material['original_name']); ?></div>
            <div class="material-meta">
              <i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($material['created_at'])); ?>
              <span style="margin: 0 5px">•</span>
              <i class="fas fa-database"></i> <?php echo round($material['file_size'] / 1024, 2); ?> KB
            </div>
            <div class="material-actions">
              <a href="/<?php echo $material['file_path']; ?>" class="btn-secondary" download>
                <i class="fas fa-download"></i> Download
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>

<script>
// Auto-submit when file is selected
document.getElementById('fileInput').addEventListener('change', function() {
    if (this.files.length > 0) {
        const file = this.files[0];
        const fileName = file.name;
        const fileExt = fileName.split('.').pop().toLowerCase();
        const allowedExts = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'txt', 'jpg', 'jpeg', 'png'];
        
        if (allowedExts.includes(fileExt)) {
            if (file.size > 10 * 1024 * 1024) {
                alert('File is too large. Max 10MB allowed.');
                this.value = '';
            } else {
                document.getElementById('uploadForm').submit();
            }
        } else {
            alert('File type not allowed. Allowed: ' + allowedExts.join(', '));
            this.value = '';
        }
    }
});

// Display selected file name
const fileInput = document.getElementById('fileInput');
const uploadArea = document.querySelector('.upload-area');

if (fileInput) {
    fileInput.addEventListener('change', function(e) {
        if (this.files.length > 0) {
            const fileName = this.files[0].name;
            const fileSize = (this.files[0].size / 1024 / 1024).toFixed(2);
            
            // Show selected file info
            let infoDiv = document.querySelector('.selected-file-info');
            if (!infoDiv) {
                infoDiv = document.createElement('div');
                infoDiv.className = 'selected-file-info';
                infoDiv.style.marginTop = '15px';
                infoDiv.style.padding = '10px';
                infoDiv.style.background = 'rgba(96, 165, 250, 0.1)';
                infoDiv.style.borderRadius = '12px';
                infoDiv.style.fontSize = '0.85rem';
                uploadArea.appendChild(infoDiv);
            }
            infoDiv.innerHTML = `<i class="fas fa-file"></i> Selected: ${fileName} (${fileSize} MB)`;
        }
    });
}

const userName = `<?php echo htmlspecialchars($fullname); ?>`;
const avatarDiv = document.getElementById('userAvatar');
if(userName && avatarDiv) {
    avatarDiv.innerText = userName.charAt(0).toUpperCase();
}
</script>
</body>
</html>