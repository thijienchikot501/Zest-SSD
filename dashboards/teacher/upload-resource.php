<?php
// Save as: /dashboards/Teacher/upload-resource.php
session_start();
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';
require_once __DIR__ . '/../../config/database.php';

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ===== FIX: Increase PHP limits for large uploads =====
ini_set('upload_max_filesize', '512M');
ini_set('post_max_size', '512M');
ini_set('max_execution_time', '3600');
ini_set('max_input_time', '3600');
ini_set('memory_limit', '512M');

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('teacher');

$db = Database::getInstance()->getConnection();
$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['teacher_name'] ?? $_SESSION['name'] ?? 'Teacher';

// Get teacher's profile picture and details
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

// Function to get profile picture path for InfinityFree
function getProfilePicturePath($profilePicture) {
    if (empty($profilePicture)) {
        return 'assets/images/default-avatar.png';
    }
    
    // Remove any duplicate paths
    $profilePicture = str_replace('/School/School/', '/School/', $profilePicture);
    $profilePicture = str_replace('//', '/', $profilePicture);
    
    // Remove leading slash for relative paths
    if (strpos($profilePicture, '/') === 0) {
        $profilePicture = ltrim($profilePicture, '/');
    }
    
    return $profilePicture;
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

// ===== CREATE UPLOAD DIRECTORIES =====
// Get the absolute path to the uploads directory
$baseDir = dirname(__DIR__, 2); // Go up 2 levels from Teacher folder
$uploadBaseDir = $baseDir . '/uploads/';
$primaryDir = $uploadBaseDir . 'primary8/';
$secondaryDir = $uploadBaseDir . 'secondary/';
$videoPrimaryDir = $uploadBaseDir . 'videos/primary8/';
$videoSecondaryDir = $uploadBaseDir . 'videos/secondary/';

// Create directories with proper permissions
$directories = [
    $uploadBaseDir, 
    $primaryDir, 
    $secondaryDir, 
    $videoPrimaryDir, 
    $videoSecondaryDir
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
        error_log("Created directory: " . $dir);
    }
    // Ensure directory is writable
    if (!is_writable($dir)) {
        chmod($dir, 0755);
        error_log("Fixed permissions for: " . $dir);
    }
}

$error = '';
$success = '';

// Debug logging for file upload errors
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log("=== UPLOAD DEBUG ===");
    error_log("POST Data: " . print_r($_POST, true));
    error_log("FILES Data: " . print_r($_FILES, true));
    
    // Determine which file to check
    $resourceType = $_POST['resource_type'] ?? 'document';
    $fileKey = ($resourceType === 'video') ? 'video_file' : 'resource_file';
    
    if (isset($_FILES[$fileKey]) && $_FILES[$fileKey]['error'] !== UPLOAD_ERR_OK && $_FILES[$fileKey]['error'] !== UPLOAD_ERR_NO_FILE) {
        $uploadErrors = [
            UPLOAD_ERR_INI_SIZE => "File exceeds upload_max_filesize directive in php.ini",
            UPLOAD_ERR_FORM_SIZE => "File exceeds MAX_FILE_SIZE directive in HTML form",
            UPLOAD_ERR_PARTIAL => "File was only partially uploaded",
            UPLOAD_ERR_NO_FILE => "No file was uploaded",
            UPLOAD_ERR_NO_TMP_DIR => "Missing a temporary folder",
            UPLOAD_ERR_CANT_WRITE => "Failed to write file to disk",
            UPLOAD_ERR_EXTENSION => "A PHP extension stopped the file upload"
        ];
        $errorCode = $_FILES[$fileKey]['error'];
        $errorMsg = $uploadErrors[$errorCode] ?? "Unknown upload error (Code: $errorCode)";
        error_log("Upload error: " . $errorMsg);
        $error = $errorMsg;
    }
}

// Get teacher's assigned levels
try {
    $stmt = $db->prepare("SELECT DISTINCT education_level FROM teacher_classes WHERE teacher_id = ?");
    $stmt->execute([$teacherId]);
    $teacherLevels = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    // If no levels assigned, allow both
    if (empty($teacherLevels)) {
        $teacherLevels = ['primary8', 'secondary'];
    }
} catch (Exception $e) {
    $teacherLevels = ['primary8', 'secondary'];
}

// ===== CHECK DATABASE TABLES =====
try {
    // Check if primary8_resources table exists
    $primaryCheck = $db->query("SHOW TABLES LIKE 'primary8_resources'");
    if ($primaryCheck->rowCount() == 0) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS primary8_resources (
                id INT AUTO_INCREMENT PRIMARY KEY,
                teacher_id INT NOT NULL,
                title VARCHAR(255) NOT NULL,
                description TEXT,
                subject VARCHAR(100),
                type VARCHAR(50),
                file_path VARCHAR(500),
                preview_image VARCHAR(500),
                year VARCHAR(10),
                is_textbook TINYINT DEFAULT 0,
                is_featured TINYINT DEFAULT 0,
                download_count INT DEFAULT 0,
                view_count INT DEFAULT 0,
                status VARCHAR(20) DEFAULT 'published',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_teacher (teacher_id),
                INDEX idx_type (type),
                INDEX idx_subject (subject)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        error_log("Created primary8_resources table");
    }
    
    // Check if secondary_resources table exists and has required columns
    $secondaryCheck = $db->query("SHOW TABLES LIKE 'secondary_resources'");
    if ($secondaryCheck->rowCount() == 0) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS secondary_resources (
                id INT AUTO_INCREMENT PRIMARY KEY,
                teacher_id INT NOT NULL,
                title VARCHAR(255) NOT NULL,
                description TEXT,
                subject VARCHAR(100),
                form VARCHAR(20) DEFAULT 'Form 1',
                type VARCHAR(50) DEFAULT 'document',
                file_path VARCHAR(500),
                preview_image VARCHAR(500),
                year VARCHAR(10),
                is_textbook TINYINT DEFAULT 0,
                is_featured TINYINT DEFAULT 0,
                download_count INT DEFAULT 0,
                view_count INT DEFAULT 0,
                status VARCHAR(20) DEFAULT 'published',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_teacher (teacher_id),
                INDEX idx_type (type),
                INDEX idx_subject (subject),
                INDEX idx_form (form)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        error_log("Created secondary_resources table with form column");
    } else {
        // Check if form column exists, add if not
        $formColumnCheck = $db->query("SHOW COLUMNS FROM secondary_resources LIKE 'form'");
        if ($formColumnCheck->rowCount() == 0) {
            $db->exec("ALTER TABLE secondary_resources ADD COLUMN form VARCHAR(20) DEFAULT 'Form 1' AFTER subject");
            error_log("Added form column to secondary_resources");
        }
    }
    
    // Keep old resources table for backward compatibility
    $resourcesCheck = $db->query("SHOW TABLES LIKE 'resources'");
    if ($resourcesCheck->rowCount() == 0) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS resources (
                id INT AUTO_INCREMENT PRIMARY KEY,
                teacher_id INT NOT NULL,
                title VARCHAR(255) NOT NULL,
                description TEXT,
                subject VARCHAR(100),
                education_level VARCHAR(50),
                type VARCHAR(50),
                file_path VARCHAR(500),
                preview_image VARCHAR(500),
                year VARCHAR(10),
                is_textbook TINYINT DEFAULT 0,
                is_featured TINYINT DEFAULT 0,
                download_count INT DEFAULT 0,
                view_count INT DEFAULT 0,
                status VARCHAR(20) DEFAULT 'published',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_teacher (teacher_id),
                INDEX idx_level (education_level),
                INDEX idx_type (type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        error_log("Created resources table for backward compatibility");
    }
    
    // Create thumbnail_jobs table if it doesn't exist
    $thumbJobsCheck = $db->query("SHOW TABLES LIKE 'thumbnail_jobs'");
    if ($thumbJobsCheck->rowCount() == 0) {
        $db->exec("
            CREATE TABLE IF NOT EXISTS thumbnail_jobs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                resource_type VARCHAR(50) NOT NULL,
                resource_id INT NOT NULL,
                file_path VARCHAR(500) NOT NULL,
                status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                completed_at TIMESTAMP NULL,
                INDEX idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        error_log("Created thumbnail_jobs table");
    }
    
} catch (Exception $e) {
    error_log("Database setup error: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($error)) {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $education_level = $_POST['education_level'] ?? '';
    $subject = $_POST['subject'] ?? '';
    $resource_type = $_POST['resource_type'] ?? 'document';
    $year = $_POST['year'] ?? date('Y');
    $is_textbook = isset($_POST['is_textbook']) ? 1 : 0;
    $form_level = $_POST['form_level'] ?? 'Form 1'; // Get form level for secondary
    
    error_log("Processing upload - Level: $education_level, Type: $resource_type, Subject: $subject, Form: $form_level");
    
    // Validation
    if (empty($title)) {
        $error = "Title is required";
    } elseif (empty($education_level)) {
        $error = "Please select education level";
    } elseif (empty($subject)) {
        $error = "Please select subject";
    } elseif ($education_level === 'secondary' && empty($form_level)) {
        $error = "Please select form level for secondary resources";
    } else {
        // Handle based on resource type
        if ($resource_type === 'video') {
            // ==================== VIDEO UPLOAD ====================
            $fileKey = 'video_file';
            if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] === UPLOAD_ERR_NO_FILE) {
                $error = "Please select a video file to upload";
            } else {
                $video = $_FILES[$fileKey];
                
                if ($video['error'] !== UPLOAD_ERR_OK) {
                    $uploadErrors = [
                        1 => "File exceeds upload_max_filesize (PHP limit)",
                        2 => "File exceeds MAX_FILE_SIZE (HTML form limit)",
                        3 => "File was only partially uploaded",
                        4 => "No file was uploaded",
                        6 => "Missing temporary folder",
                        7 => "Failed to write file to disk",
                        8 => "A PHP extension stopped the upload"
                    ];
                    $error = "Video upload error: " . ($uploadErrors[$video['error']] ?? "Code: " . $video['error']);
                } elseif ($video['size'] > 500 * 1024 * 1024) {
                    $error = "Video size exceeds 500MB limit. Current size: " . round($video['size'] / (1024 * 1024), 2) . "MB";
                } else {
                    // Validate video type
                    $allowedExts = ['mp4', 'webm', 'ogg', 'mov', 'avi', 'mkv', 'mpeg', 'mpg'];
                    $extension = strtolower(pathinfo($video['name'], PATHINFO_EXTENSION));
                    
                    if (!in_array($extension, $allowedExts)) {
                        $error = "Invalid video format. Allowed: " . implode(', ', $allowedExts);
                    } else {
                        // Determine upload directory based on level
                        if ($education_level === 'primary8') {
                            $uploadDir = $videoPrimaryDir;
                        } else {
                            $uploadDir = $videoSecondaryDir;
                        }
                        
                        // Ensure directory exists
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        
                        // Generate filename
                        $filename = 'video_' . $teacherId . '_' . time() . '_' . uniqid() . '.' . $extension;
                        $uploadPath = $uploadDir . $filename;
                        
                        if (move_uploaded_file($video['tmp_name'], $uploadPath)) {
                            // Store path (relative path for web access)
                            if ($education_level === 'primary8') {
                                $videoPath = 'uploads/videos/primary8/' . $filename;
                            } else {
                                $videoPath = 'uploads/videos/secondary/' . $filename;
                            }
                            
                            error_log("Video uploaded successfully to: " . $uploadPath);
                            
                            // ===== INSERT INTO DATABASE =====
                            if ($education_level === 'secondary') {
                                // Include form column for secondary
                                $stmt1 = $db->prepare("
                                    INSERT INTO secondary_resources 
                                    (teacher_id, title, description, subject, form, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, ?, 'video', ?, ?, ?, 0, 0, 'published')
                                ");
                                $params1 = [$teacherId, $title, $description, $subject, $form_level, $videoPath, $year, $is_textbook];
                                
                                // Also store in main resources table
                                $stmt2 = $db->prepare("
                                    INSERT INTO resources 
                                    (teacher_id, title, description, subject, education_level, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, 'secondary', 'video', ?, ?, ?, 0, 0, 'published')
                                ");
                                $params2 = [$teacherId, $title, $description, $subject, $videoPath, $year, $is_textbook];
                                
                                if ($stmt1->execute($params1)) {
                                    $resourceId = $db->lastInsertId();
                                    error_log("Successfully inserted into secondary_resources with ID: " . $resourceId);
                                    
                                    if ($stmt2->execute($params2)) {
                                        $success = "Video uploaded successfully to Secondary dashboard and will appear on homepage!";
                                        error_log("Successfully inserted into both tables");
                                    } else {
                                        $errorInfo = $stmt2->errorInfo();
                                        error_log("Warning: Failed to insert into resources table: " . $errorInfo[2]);
                                        $success = "Video uploaded to Secondary dashboard successfully!";
                                    }
                                } else {
                                    $errorInfo = $stmt1->errorInfo();
                                    $error = "Failed to save video to database: " . $errorInfo[2];
                                    unlink($uploadPath);
                                }
                            } else {
                                // For primary - store only in primary table
                                $stmt = $db->prepare("
                                    INSERT INTO primary8_resources 
                                    (teacher_id, title, description, subject, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, 'video', ?, ?, ?, 0, 0, 'published')
                                ");
                                $params = [$teacherId, $title, $description, $subject, $videoPath, $year, $is_textbook];
                                
                                if ($stmt->execute($params)) {
                                    $resourceId = $db->lastInsertId();
                                    $success = "Video uploaded successfully to Primary 8 dashboard!";
                                    error_log("Video database insert successful. ID: " . $resourceId);
                                } else {
                                    $errorInfo = $stmt->errorInfo();
                                    $error = "Failed to save video to database: " . $errorInfo[2];
                                    unlink($uploadPath);
                                }
                            }
                        } else {
                            $error = "Failed to move uploaded video. Check directory permissions.";
                            error_log("Failed to move video to: " . $uploadPath);
                        }
                    }
                }
            }
        } else {
            // ==================== DOCUMENT UPLOAD ====================
            $fileKey = 'resource_file';
            if (!isset($_FILES[$fileKey]) || $_FILES[$fileKey]['error'] === UPLOAD_ERR_NO_FILE) {
                $error = "Please select a file to upload";
            } else {
                $file = $_FILES[$fileKey];
                
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $uploadErrors = [
                        1 => "File exceeds upload_max_filesize (PHP limit)",
                        2 => "File exceeds MAX_FILE_SIZE (HTML form limit)",
                        3 => "File was only partially uploaded",
                        4 => "No file was uploaded",
                        6 => "Missing temporary folder",
                        7 => "Failed to write file to disk",
                        8 => "A PHP extension stopped the upload"
                    ];
                    $error = "File upload error: " . ($uploadErrors[$file['error']] ?? "Code: " . $file['error']);
                } else {
                    // Set size limit based on textbook status
                    $maxSize = $is_textbook ? 500 * 1024 * 1024 : 50 * 1024 * 1024;
                    
                    if ($file['size'] > $maxSize) {
                        $error = "File size exceeds " . ($is_textbook ? "500MB" : "50MB") . " limit. Current size: " . round($file['size'] / (1024 * 1024), 2) . "MB";
                    } else {
                        // Determine upload directory based on level
                        if ($education_level === 'primary8') {
                            $uploadDir = $primaryDir;
                        } else {
                            $uploadDir = $secondaryDir;
                        }
                        
                        // Ensure directory exists
                        if (!is_dir($uploadDir)) {
                            mkdir($uploadDir, 0755, true);
                        }
                        
                        // Generate filename
                        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                        $filename = 'resource_' . $teacherId . '_' . time() . '_' . uniqid() . '.' . $extension;
                        $uploadPath = $uploadDir . $filename;
                        
                        if (move_uploaded_file($file['tmp_name'], $uploadPath)) {
                            // Store path (relative path for web access)
                            if ($education_level === 'primary8') {
                                $filePath = 'uploads/primary8/' . $filename;
                            } else {
                                $filePath = 'uploads/secondary/' . $filename;
                            }
                            
                            error_log("File uploaded successfully to: " . $uploadPath);
                            
                            // Determine document type based on title
                            $titleLower = strtolower($title);
                            $type = 'document';
                            
                            if ($is_textbook) {
                                $type = 'textbook';
                            } elseif (strpos($titleLower, 'past paper') !== false || strpos($titleLower, 'kcpe') !== false || strpos($titleLower, 'exam') !== false) {
                                $type = 'past_paper';
                            } elseif (strpos($titleLower, 'note') !== false) {
                                $type = 'note';
                            } elseif (strpos($titleLower, 'scheme') !== false) {
                                $type = 'scheme_of_work';
                            } elseif (strpos($titleLower, 'lesson') !== false) {
                                $type = 'lesson_plan';
                            }
                            
                            // ===== INSERT INTO DATABASE =====
                            if ($education_level === 'secondary') {
                                // Include form column for secondary
                                $stmt1 = $db->prepare("
                                    INSERT INTO secondary_resources 
                                    (teacher_id, title, description, subject, form, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 'published')
                                ");
                                $params1 = [$teacherId, $title, $description, $subject, $form_level, $type, $filePath, $year, $is_textbook];
                                
                                // Also store in main resources table
                                $stmt2 = $db->prepare("
                                    INSERT INTO resources 
                                    (teacher_id, title, description, subject, education_level, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, 'secondary', ?, ?, ?, ?, 0, 0, 'published')
                                ");
                                $params2 = [$teacherId, $title, $description, $subject, $type, $filePath, $year, $is_textbook];
                                
                                if ($stmt1->execute($params1)) {
                                    $resourceId = $db->lastInsertId();
                                    error_log("Successfully inserted into secondary_resources with ID: " . $resourceId);
                                    
                                    if ($stmt2->execute($params2)) {
                                        $success = "Resource uploaded successfully to Secondary dashboard and will appear on homepage!";
                                        error_log("Successfully inserted into both tables");
                                        
                                        // Handle thumbnail generation for PDFs
                                        if ($extension === 'pdf') {
                                            $thumbStmt = $db->prepare("
                                                INSERT INTO thumbnail_jobs (resource_type, resource_id, file_path)
                                                VALUES (:type, :id, :path)
                                            ");
                                            $thumbStmt->execute([
                                                ':type' => 'secondary',
                                                ':id' => $resourceId,
                                                ':path' => $filename
                                            ]);
                                        }
                                    } else {
                                        $errorInfo = $stmt2->errorInfo();
                                        error_log("Warning: Failed to insert into resources table: " . $errorInfo[2]);
                                        $success = "Resource uploaded to Secondary dashboard successfully!";
                                    }
                                } else {
                                    $errorInfo = $stmt1->errorInfo();
                                    $error = "Failed to save to database: " . $errorInfo[2];
                                    unlink($uploadPath);
                                }
                            } else {
                                // For primary - store only in primary table
                                $stmt = $db->prepare("
                                    INSERT INTO primary8_resources 
                                    (teacher_id, title, description, subject, type, file_path, year, is_textbook, download_count, view_count, status) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 'published')
                                ");
                                $params = [$teacherId, $title, $description, $subject, $type, $filePath, $year, $is_textbook];
                                
                                if ($stmt->execute($params)) {
                                    $resourceId = $db->lastInsertId();
                                    $success = "Resource uploaded successfully to Primary 8 dashboard!";
                                    error_log("Database insert successful. ID: " . $resourceId);
                                    
                                    // Handle thumbnail generation for PDFs
                                    if ($extension === 'pdf') {
                                        $thumbStmt = $db->prepare("
                                            INSERT INTO thumbnail_jobs (resource_type, resource_id, file_path)
                                            VALUES (:type, :id, :path)
                                        ");
                                        $thumbStmt->execute([
                                            ':type' => 'primary',
                                            ':id' => $resourceId,
                                            ':path' => $filename
                                        ]);
                                    }
                                } else {
                                    $errorInfo = $stmt->errorInfo();
                                    $error = "Failed to save to database: " . $errorInfo[2];
                                    unlink($uploadPath);
                                }
                            }
                        } else {
                            $error = "Failed to move uploaded file. Check directory permissions.";
                            error_log("Failed to move file to: " . $uploadPath);
                        }
                    }
                }
            }
        }
    }
}

// Get upload stats
$stats = [
    'primary_total' => 0,
    'secondary_total' => 0,
    'primary_videos' => 0,
    'secondary_videos' => 0,
    'primary_textbooks' => 0,
    'secondary_textbooks' => 0
];

try {
    // Count from primary8_resources
    $primaryStmt = $db->prepare("SELECT COUNT(*) FROM primary8_resources WHERE teacher_id = ?");
    $primaryStmt->execute([$teacherId]);
    $stats['primary_total'] = $primaryStmt->fetchColumn();
    
    // Count videos in primary8
    $primaryVideoStmt = $db->prepare("SELECT COUNT(*) FROM primary8_resources WHERE type = 'video' AND teacher_id = ?");
    $primaryVideoStmt->execute([$teacherId]);
    $stats['primary_videos'] = $primaryVideoStmt->fetchColumn();
    
    // Count textbooks in primary8
    $primaryTextbookStmt = $db->prepare("SELECT COUNT(*) FROM primary8_resources WHERE is_textbook = 1 AND teacher_id = ?");
    $primaryTextbookStmt->execute([$teacherId]);
    $stats['primary_textbooks'] = $primaryTextbookStmt->fetchColumn();
    
    // Count from secondary_resources
    $secondaryStmt = $db->prepare("SELECT COUNT(*) FROM secondary_resources WHERE teacher_id = ?");
    $secondaryStmt->execute([$teacherId]);
    $stats['secondary_total'] = $secondaryStmt->fetchColumn();
    
    // Count videos in secondary
    $secondaryVideoStmt = $db->prepare("SELECT COUNT(*) FROM secondary_resources WHERE type = 'video' AND teacher_id = ?");
    $secondaryVideoStmt->execute([$teacherId]);
    $stats['secondary_videos'] = $secondaryVideoStmt->fetchColumn();
    
    // Count textbooks in secondary
    $secondaryTextbookStmt = $db->prepare("SELECT COUNT(*) FROM secondary_resources WHERE is_textbook = 1 AND teacher_id = ?");
    $secondaryTextbookStmt->execute([$teacherId]);
    $stats['secondary_textbooks'] = $secondaryTextbookStmt->fetchColumn();
    
} catch (Exception $e) {
    error_log("Stats error: " . $e->getMessage());
}

// Get recent uploads from both tables
$recentPrimaryUploads = [];
$recentSecondaryUploads = [];

try {
    // Get recent from primary8_resources
    $primaryRecent = $db->prepare("
        SELECT id, title, subject, type, is_textbook, created_at 
        FROM primary8_resources 
        WHERE teacher_id = ?
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $primaryRecent->execute([$teacherId]);
    $recentPrimaryUploads = $primaryRecent->fetchAll();
    
    // Get recent from secondary_resources
    $secondaryRecent = $db->prepare("
        SELECT id, title, subject, type, is_textbook, created_at 
        FROM secondary_resources 
        WHERE teacher_id = ?
        ORDER BY created_at DESC 
        LIMIT 5
    ");
    $secondaryRecent->execute([$teacherId]);
    $recentSecondaryUploads = $secondaryRecent->fetchAll();
    
} catch (Exception $e) {
    error_log("Recent uploads error: " . $e->getMessage());
}

// Subject lists
$primarySubjects = [
    'Mathematics' => 'fa-calculator',
    'English' => 'fa-language',
    'Kiswahili' => 'fa-language',
    'Science' => 'fa-flask',
    'Social Studies' => 'fa-globe-africa',
    'CRE' => 'fa-church',
    'IRE' => 'fa-mosque'
];

$secondarySubjects = [
    'Mathematics' => 'fa-calculator',
    'English' => 'fa-language',
    'Kiswahili' => 'fa-language',
    'Physics' => 'fa-atom',
    'Chemistry' => 'fa-flask',
    'Biology' => 'fa-dna',
    'History' => 'fa-landmark',
    'Geography' => 'fa-mountain',
    'CRE' => 'fa-church',
    'IRE' => 'fa-mosque',
    'Business Studies' => 'fa-briefcase',
    'Agriculture' => 'fa-seedling',
    'Computer Studies' => 'fa-laptop',
    'Principle of Accounting' => 'fa-chart-line',
    'Citizenship' => 'fa-users'
];

// Get PHP configuration
$maxUploadSize = ini_get('upload_max_filesize');
$postMaxSize = ini_get('post_max_size');
$maxExecutionTime = ini_get('max_execution_time');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Upload Resource - ZEST SSD Teacher Dashboard</title>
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
            --textbook: #8B4513;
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
        }

        .page-header h1 {
            font-size: 2rem;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 20px;
            background: var(--surface);
            padding: 24px;
            border-radius: var(--radius-card);
            box-shadow: var(--shadow);
            margin-top: 16px;
        }

        .stat-group {
            border-right: 2px solid #eef2f6;
            padding-right: 20px;
        }

        .stat-group:last-child {
            border-right: none;
        }

        .stat-group h3 {
            font-size: 0.9rem;
            color: var(--text-soft);
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .stat-group h3.primary-header {
            color: var(--primary);
        }

        .stat-group h3.secondary-header {
            color: var(--secondary);
        }

        .stat-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }

        .stat-value {
            font-weight: 700;
            color: var(--primary);
        }

        .card {
            background: var(--surface);
            border-radius: var(--radius-card);
            box-shadow: var(--shadow);
            overflow: hidden;
            margin-bottom: 32px;
        }

        .card-header {
            padding: 24px;
            background: var(--gradient);
            color: white;
        }

        .card-header h2 {
            font-size: 1.5rem;
            margin-bottom: 8px;
        }

        .card-body {
            padding: 32px;
        }

        .level-selector {
            display: flex;
            gap: 20px;
            margin-bottom: 30px;
            justify-content: center;
        }

        .level-card {
            flex: 1;
            max-width: 300px;
            padding: 30px;
            border: 3px solid #e2e8f0;
            border-radius: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .level-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-lg);
        }

        .level-card.primary.selected {
            border-color: var(--primary);
            background: #e6efff;
        }

        .level-card.secondary.selected {
            border-color: var(--secondary);
            background: #f3e8ff;
        }

        .level-card i {
            font-size: 3rem;
            margin-bottom: 15px;
        }

        .level-card.primary i {
            color: var(--primary);
        }

        .level-card.secondary i {
            color: var(--secondary);
        }

        .level-card h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
        }

        .level-card p {
            color: var(--text-soft);
        }

        .upload-section {
            display: none;
            margin-top: 30px;
            padding: 20px;
            border-radius: 16px;
            animation: fadeIn 0.3s ease;
        }

        .upload-section.active {
            display: block;
        }

        .upload-section.primary-section {
            border: 2px solid var(--primary);
            background: #f0f7ff;
        }

        .upload-section.secondary-section {
            border: 2px solid var(--secondary);
            background: #faf5ff;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid;
        }

        .section-title.primary {
            color: var(--primary);
            border-bottom-color: var(--primary);
        }

        .section-title.secondary {
            color: var(--secondary);
            border-bottom-color: var(--secondary);
        }

        .section-title i {
            font-size: 1.5rem;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
        }

        .form-group label i {
            margin-right: 8px;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s;
            font-family: 'Inter', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(15, 71, 175, 0.1);
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .checkbox-group {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-top: 8px;
            padding: 12px;
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
        }

        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
        }

        .btn-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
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
            flex: 1;
        }

        .btn-primary:hover {
            background: var(--gradient-hover);
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            background: var(--secondary);
            color: white;
            flex: 1;
        }

        .btn-secondary:hover {
            background: #5a0d94;
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .btn-outline {
            background: white;
            border: 2px solid #e2e8f0;
            color: var(--text-dark);
        }

        .btn-outline:hover {
            background: #f8fafd;
            border-color: var(--primary);
        }

        .btn-outline.active {
            background: var(--gradient);
            color: white;
            border-color: var(--primary);
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            transform: none;
        }

        .file-upload-area {
            position: relative;
            border: 2px dashed;
            border-radius: 16px;
            padding: 32px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
        }

        .primary-section .file-upload-area {
            border-color: var(--primary);
        }

        .secondary-section .file-upload-area {
            border-color: var(--secondary);
        }

        .file-upload-area:hover {
            background: #f8fafd;
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }

        .file-upload-area i {
            font-size: 3rem;
            margin-bottom: 16px;
        }

        .primary-section .file-upload-area i {
            color: var(--primary);
        }

        .secondary-section .file-upload-area i {
            color: var(--secondary);
        }

        .file-upload-area input {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            opacity: 0;
            cursor: pointer;
        }

        .file-info {
            display: none;
            margin-top: 16px;
            padding: 16px;
            background: #e8f5e9;
            border-radius: 12px;
            border-left: 4px solid var(--success);
        }

        .file-info.active {
            display: block;
            animation: slideDown 0.3s ease;
        }

        .video-preview {
            display: none;
            margin-top: 16px;
        }

        .video-preview.active {
            display: block;
        }

        .video-preview video {
            width: 100%;
            max-height: 300px;
            border-radius: 12px;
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

        .form-actions {
            display: flex;
            gap: 16px;
            margin-top: 32px;
        }

        .recent-uploads {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-top: 32px;
        }

        .recent-card {
            background: var(--surface);
            border-radius: var(--radius-card);
            padding: 24px;
            box-shadow: var(--shadow);
        }

        .recent-card.primary {
            border-top: 4px solid var(--primary);
        }

        .recent-card.secondary {
            border-top: 4px solid var(--secondary);
        }

        .recent-card h3 {
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .recent-card.primary h3 {
            color: var(--primary);
        }

        .recent-card.secondary h3 {
            color: var(--secondary);
        }

        .upload-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px;
            border-bottom: 1px solid #eef2f6;
            flex-wrap: wrap;
            gap: 10px;
        }

        .upload-item:last-child {
            border-bottom: none;
        }

        .type-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            background: #e2e8f0;
            color: var(--text-soft);
            margin-left: 8px;
        }

        .textbook-badge {
            background: var(--textbook);
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            margin-left: 8px;
        }

        .size-warning {
            color: var(--warning);
            font-size: 0.85rem;
            margin-top: 4px;
        }

        .php-info {
            background: #e3f2fd;
            border: 2px solid #2196f3;
            padding: 10px 15px;
            margin: 20px 0;
            border-radius: 8px;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            font-size: 0.9rem;
        }

        .info-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .info-item i {
            color: var(--primary);
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 768px) {
            .container { padding: 0 16px; }
            .level-selector { flex-direction: column; align-items: center; }
            .level-card { width: 100%; max-width: none; }
            .form-actions { flex-direction: column; }
            .recent-uploads { grid-template-columns: 1fr; }
            .stats-row { grid-template-columns: 1fr; }
            .stat-group { border-right: none; border-bottom: 2px solid #eef2f6; padding-bottom: 15px; }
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
                <a href="upload-resource.php" class="nav-link active">Upload</a>
                <a href="my-resources.php" class="nav-link">My Cloud</a>
                <a href="profile.php" class="nav-link">Profile</a>
            </div>

            <div class="profile-dropdown">
                <div class="profile-trigger">
                    <div class="avatar">
                        <?php if (!empty($profilePicturePath) && file_exists($profilePicturePath)): ?>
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
        <!-- PHP Configuration Info -->
        <div class="php-info">
            <div class="info-item"><i class="fas fa-upload"></i> Max Upload: <?php echo $maxUploadSize; ?></div>
            <div class="info-item"><i class="fas fa-file"></i> Max Post: <?php echo $postMaxSize; ?></div>
            <div class="info-item"><i class="fas fa-clock"></i> Max Execution: <?php echo $maxExecutionTime; ?>s</div>
            <div class="info-item"><i class="fas fa-folder"></i> Primary Dir: <?php echo is_writable($primaryDir) ? '✅ Writable' : '❌ Not Writable'; ?></div>
            <div class="info-item"><i class="fas fa-folder"></i> Secondary Dir: <?php echo is_writable($secondaryDir) ? '✅ Writable' : '❌ Not Writable'; ?></div>
        </div>

        <div class="page-header">
            <h1><i class="fas fa-upload"></i> Upload Resource</h1>
            <div class="stats-row">
                <div class="stat-group">
                    <h3 class="primary-header"><i class="fas fa-child"></i> Primary 8</h3>
                    <div class="stat-item"><span>Total:</span> <span class="stat-value"><?php echo $stats['primary_total']; ?></span></div>
                    <div class="stat-item"><span>Videos:</span> <span class="stat-value"><?php echo $stats['primary_videos']; ?></span></div>
                    <div class="stat-item"><span>Textbooks:</span> <span class="stat-value"><?php echo $stats['primary_textbooks']; ?></span></div>
                </div>
                <div class="stat-group">
                    <h3 class="secondary-header"><i class="fas fa-user-graduate"></i> Secondary</h3>
                    <div class="stat-item"><span>Total:</span> <span class="stat-value"><?php echo $stats['secondary_total']; ?></span></div>
                    <div class="stat-item"><span>Videos:</span> <span class="stat-value"><?php echo $stats['secondary_videos']; ?></span></div>
                    <div class="stat-item"><span>Textbooks:</span> <span class="stat-value"><?php echo $stats['secondary_textbooks']; ?></span></div>
                </div>
            </div>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h2>Select Target Dashboard</h2>
                <p>Choose where you want to upload your resource</p>
                <p style="font-size: 0.85rem; margin-top: 8px;"><i class="fas fa-info-circle"></i> Note: Secondary resources will automatically appear on the homepage!</p>
            </div>
            <div class="card-body">
                <!-- Level Selection Cards -->
                <div class="level-selector">
                    <div class="level-card primary" onclick="selectLevel('primary')" id="primaryCard">
                        <i class="fas fa-child"></i>
                        <h3>Primary 8</h3>
                        <p>Upload resources for KCPE candidates</p>
                    </div>
                    <div class="level-card secondary" onclick="selectLevel('secondary')" id="secondaryCard">
                        <i class="fas fa-user-graduate"></i>
                        <h3>Secondary</h3>
                        <p>Upload resources for Secondary students (Appears on homepage)</p>
                    </div>
                </div>

                <!-- Primary 8 Upload Section -->
                <div class="upload-section primary-section" id="primarySection">
                    <div class="section-title primary">
                        <i class="fas fa-child"></i>
                        <h3>Primary 8 Resource Upload</h3>
                    </div>
                    
                    <form method="POST" enctype="multipart/form-data" id="primaryForm" action="">
                        <input type="hidden" name="education_level" value="primary8">
                        <input type="hidden" name="resource_type" id="primaryResourceType" value="document">
                        
                        <!-- Resource Type Toggle -->
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Resource Type</label>
                            <div class="btn-group">
                                <button type="button" class="btn btn-outline active" onclick="setPrimaryType('document')" id="primaryDocBtn">
                                    <i class="fas fa-file-alt"></i> Document
                                </button>
                                <button type="button" class="btn btn-outline" onclick="setPrimaryType('video')" id="primaryVideoBtn">
                                    <i class="fas fa-video"></i> Video
                                </button>
                            </div>
                        </div>

                        <!-- Subject Selection -->
                        <div class="form-group">
                            <label><i class="fas fa-book"></i> Subject *</label>
                            <select name="subject" class="form-control" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($primarySubjects as $subject => $icon): ?>
                                <option value="<?php echo $subject; ?>"><?php echo $subject; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Title -->
                        <div class="form-group">
                            <label><i class="fas fa-heading"></i> Title *</label>
                            <input type="text" name="title" class="form-control" 
                                   placeholder="e.g., Mathematics Textbook Grade 8" required>
                        </div>

                        <!-- Description -->
                        <div class="form-group">
                            <label><i class="fas fa-align-left"></i> Description</label>
                            <textarea name="description" class="form-control" 
                                      placeholder="Describe what this resource contains..."></textarea>
                        </div>

                        <!-- Year -->
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Year</label>
                            <input type="number" name="year" class="form-control" 
                                   value="<?php echo date('Y'); ?>" min="2000" max="2099">
                        </div>

                        <!-- Textbook Checkbox -->
                        <div class="checkbox-group">
                            <input type="checkbox" name="is_textbook" id="primary_is_textbook" value="1">
                            <label for="primary_is_textbook"><i class="fas fa-book" style="color: var(--textbook);"></i> This is a Textbook (Allows up to 500MB uploads)</label>
                        </div>

                        <!-- File Upload Area -->
                        <div class="form-group">
                            <label><i class="fas fa-file" id="primaryFileIcon"></i> <span id="primaryFileLabel">File</span> *</label>
                            <div class="file-upload-area" id="primaryUploadArea">
                                <i class="fas fa-cloud-upload-alt" id="primaryUploadIcon"></i>
                                <h3 id="primaryUploadTitle">Click or drag to upload</h3>
                                <p id="primaryUploadDesc">PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB, or 500MB for textbooks)</p>
                                <input type="file" name="resource_file" id="primaryFile" required
                                       accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.gif,.epub,.mobi,.azw">
                            </div>
                            <div class="file-info" id="primaryFileInfo">
                                <div><strong>Selected:</strong> <span id="primaryFileName"></span></div>
                                <div><strong>Size:</strong> <span id="primaryFileSize"></span></div>
                                <div><strong>Type:</strong> <span id="primaryFileType"></span></div>
                            </div>
                            <div class="size-warning" id="primarySizeWarning"></div>
                        </div>

                        <!-- Video Preview -->
                        <div class="video-preview" id="primaryVideoPreview">
                            <video controls>
                                <source src="" id="primaryVideoSource">
                                Your browser doesn't support video playback.
                            </video>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary" id="primarySubmitBtn">
                                <i class="fas fa-upload"></i> Upload to Primary 8
                            </button>
                            <button type="button" class="btn btn-outline" onclick="resetPrimaryForm()">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Secondary Upload Section -->
                <div class="upload-section secondary-section" id="secondarySection">
                    <div class="section-title secondary">
                        <i class="fas fa-user-graduate"></i>
                        <h3>Secondary Resource Upload</h3>
                        <span style="font-size: 0.75rem; background: rgba(7, 137, 48, 0.2); padding: 2px 8px; border-radius: 12px; margin-left: 10px;">
                            <i class="fas fa-globe"></i> Will appear on homepage
                        </span>
                    </div>
                    
                    <form method="POST" enctype="multipart/form-data" id="secondaryForm" action="">
                        <input type="hidden" name="education_level" value="secondary">
                        <input type="hidden" name="resource_type" id="secondaryResourceType" value="document">
                        
                        <!-- Resource Type Toggle -->
                        <div class="form-group">
                            <label><i class="fas fa-tag"></i> Resource Type</label>
                            <div class="btn-group">
                                <button type="button" class="btn btn-outline active" onclick="setSecondaryType('document')" id="secondaryDocBtn">
                                    <i class="fas fa-file-alt"></i> Document
                                </button>
                                <button type="button" class="btn btn-outline" onclick="setSecondaryType('video')" id="secondaryVideoBtn">
                                    <i class="fas fa-video"></i> Video
                                </button>
                            </div>
                        </div>

                        <!-- Subject Selection -->
                        <div class="form-group">
                            <label><i class="fas fa-book"></i> Subject *</label>
                            <select name="subject" class="form-control" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($secondarySubjects as $subject => $icon): ?>
                                <option value="<?php echo $subject; ?>"><?php echo $subject; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Form Level Selection for Secondary -->
                        <div class="form-group" id="secondaryFormGroup">
                            <label><i class="fas fa-layer-group"></i> Form Level *</label>
                            <select name="form_level" class="form-control" required>
                                <option value="">-- Select Form --</option>
                                <option value="Form 1">Form 1</option>
                                <option value="Form 2">Form 2</option>
                                <option value="Form 3">Form 3</option>
                                <option value="Form 4">Form 4</option>
                            </select>
                            <small style="color: var(--text-soft);">Select the form level for this resource</small>
                        </div>

                        <!-- Title -->
                        <div class="form-group">
                            <label><i class="fas fa-heading"></i> Title *</label>
                            <input type="text" name="title" class="form-control" 
                                   placeholder="e.g., Mathematics Notes - Form 2" required>
                        </div>

                        <!-- Description -->
                        <div class="form-group">
                            <label><i class="fas fa-align-left"></i> Description</label>
                            <textarea name="description" class="form-control" 
                                      placeholder="Describe what this resource contains..."></textarea>
                        </div>

                        <!-- Year -->
                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Year</label>
                            <input type="number" name="year" class="form-control" 
                                   value="<?php echo date('Y'); ?>" min="2000" max="2099">
                        </div>

                        <!-- Textbook Checkbox -->
                        <div class="checkbox-group">
                            <input type="checkbox" name="is_textbook" id="secondary_is_textbook" value="1">
                            <label for="secondary_is_textbook"><i class="fas fa-book" style="color: var(--textbook);"></i> This is a Textbook (Allows up to 500MB uploads)</label>
                        </div>

                        <!-- File Upload Area -->
                        <div class="form-group">
                            <label><i class="fas fa-file" id="secondaryFileIcon"></i> <span id="secondaryFileLabel">File</span> *</label>
                            <div class="file-upload-area" id="secondaryUploadArea">
                                <i class="fas fa-cloud-upload-alt" id="secondaryUploadIcon"></i>
                                <h3 id="secondaryUploadTitle">Click or drag to upload</h3>
                                <p id="secondaryUploadDesc">PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB, or 500MB for textbooks)</p>
                                <input type="file" name="resource_file" id="secondaryFile" required
                                       accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.gif,.epub,.mobi,.azw">
                            </div>
                            <div class="file-info" id="secondaryFileInfo">
                                <div><strong>Selected:</strong> <span id="secondaryFileName"></span></div>
                                <div><strong>Size:</strong> <span id="secondaryFileSize"></span></div>
                                <div><strong>Type:</strong> <span id="secondaryFileType"></span></div>
                            </div>
                            <div class="size-warning" id="secondarySizeWarning"></div>
                        </div>

                        <!-- Video Preview -->
                        <div class="video-preview" id="secondaryVideoPreview">
                            <video controls>
                                <source src="" id="secondaryVideoSource">
                                Your browser doesn't support video playback.
                            </video>
                        </div>

                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary" style="background: var(--gradient);" id="secondarySubmitBtn">
                                <i class="fas fa-upload"></i> Upload to Secondary (Appears on Homepage)
                            </button>
                            <button type="button" class="btn btn-outline" onclick="resetSecondaryForm()">
                                <i class="fas fa-undo"></i> Reset
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Recent Uploads -->
        <div class="recent-uploads">
            <?php if (!empty($recentPrimaryUploads)): ?>
            <div class="recent-card primary">
                <h3><i class="fas fa-child"></i> Recent Primary 8 Uploads</h3>
                <?php foreach ($recentPrimaryUploads as $upload): ?>
                <div class="upload-item">
                    <div>
                        <i class="fas fa-<?php echo $upload['type'] === 'video' ? 'video' : 'file'; ?>"></i>
                        <?php echo htmlspecialchars(substr($upload['title'], 0, 30)) . (strlen($upload['title']) > 30 ? '...' : ''); ?>
                        <span class="type-badge"><?php echo $upload['type']; ?></span>
                        <?php if ($upload['is_textbook']): ?>
                            <span class="textbook-badge"><i class="fas fa-book"></i> Textbook</span>
                        <?php endif; ?>
                    </div>
                    <small style="color: var(--text-soft);">
                        <?php echo date('M d, H:i', strtotime($upload['created_at'])); ?>
                    </small>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($recentSecondaryUploads)): ?>
            <div class="recent-card secondary">
                <h3><i class="fas fa-user-graduate"></i> Recent Secondary Uploads <span style="font-size: 0.7rem;">(Appears on Homepage)</span></h3>
                <?php foreach ($recentSecondaryUploads as $upload): ?>
                <div class="upload-item">
                    <div>
                        <i class="fas fa-<?php echo $upload['type'] === 'video' ? 'video' : 'file'; ?>"></i>
                        <?php echo htmlspecialchars(substr($upload['title'], 0, 30)) . (strlen($upload['title']) > 30 ? '...' : ''); ?>
                        <span class="type-badge"><?php echo $upload['type']; ?></span>
                        <?php if ($upload['is_textbook']): ?>
                            <span class="textbook-badge"><i class="fas fa-book"></i> Textbook</span>
                        <?php endif; ?>
                    </div>
                    <small style="color: var(--text-soft);">
                        <?php echo date('M d, H:i', strtotime($upload['created_at'])); ?>
                    </small>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Level selection
        function selectLevel(level) {
            const primaryCard = document.getElementById('primaryCard');
            const secondaryCard = document.getElementById('secondaryCard');
            const primarySection = document.getElementById('primarySection');
            const secondarySection = document.getElementById('secondarySection');
            const secondaryFormGroup = document.getElementById('secondaryFormGroup');
            
            // Remove selected class from both cards
            primaryCard.classList.remove('selected');
            secondaryCard.classList.remove('selected');
            
            // Hide both sections
            primarySection.classList.remove('active');
            secondarySection.classList.remove('active');
            
            if (level === 'primary') {
                primaryCard.classList.add('selected');
                primarySection.classList.add('active');
                if (secondaryFormGroup) secondaryFormGroup.style.display = 'none';
            } else {
                secondaryCard.classList.add('selected');
                secondarySection.classList.add('active');
                if (secondaryFormGroup) secondaryFormGroup.style.display = 'block';
            }
        }

        // Primary type selection
        function setPrimaryType(type) {
            const docBtn = document.getElementById('primaryDocBtn');
            const videoBtn = document.getElementById('primaryVideoBtn');
            const resourceType = document.getElementById('primaryResourceType');
            const fileInput = document.getElementById('primaryFile');
            const fileInfo = document.getElementById('primaryFileInfo');
            const videoPreview = document.getElementById('primaryVideoPreview');
            const fileIcon = document.getElementById('primaryFileIcon');
            const fileLabel = document.getElementById('primaryFileLabel');
            const uploadTitle = document.getElementById('primaryUploadTitle');
            const uploadDesc = document.getElementById('primaryUploadDesc');
            const isTextbook = document.getElementById('primary_is_textbook');
            
            // Update buttons
            docBtn.classList.remove('active');
            videoBtn.classList.remove('active');
            
            if (type === 'document') {
                docBtn.classList.add('active');
                resourceType.value = 'document';
                
                // Update file input
                fileInput.accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.gif,.epub,.mobi,.azw';
                fileInput.name = 'resource_file';
                
                // Update UI
                fileIcon.className = 'fas fa-file';
                fileLabel.textContent = 'Document';
                uploadTitle.textContent = 'Click or drag to upload document';
                
                // Set appropriate size limit text
                if (isTextbook && isTextbook.checked) {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 500MB)';
                } else {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB)';
                }
                
                // Hide video preview
                videoPreview.classList.remove('active');
                if (videoPreview.querySelector('source')) {
                    videoPreview.querySelector('source').src = '';
                }
            } else {
                videoBtn.classList.add('active');
                resourceType.value = 'video';
                
                // Update file input for videos
                fileInput.accept = 'video/mp4,video/webm,video/ogg,video/quicktime,video/x-msvideo,video/x-matroska,video/mpeg';
                fileInput.name = 'video_file';
                
                // Update UI
                fileIcon.className = 'fas fa-video';
                fileLabel.textContent = 'Video';
                uploadTitle.textContent = 'Click or drag to upload video';
                uploadDesc.textContent = 'MP4, WebM, AVI, MOV, MKV (Up to 500MB)';
            }
            
            // Clear file input and info
            fileInput.value = '';
            fileInfo.classList.remove('active');
        }

        // Secondary type selection
        function setSecondaryType(type) {
            const docBtn = document.getElementById('secondaryDocBtn');
            const videoBtn = document.getElementById('secondaryVideoBtn');
            const resourceType = document.getElementById('secondaryResourceType');
            const fileInput = document.getElementById('secondaryFile');
            const fileInfo = document.getElementById('secondaryFileInfo');
            const videoPreview = document.getElementById('secondaryVideoPreview');
            const fileIcon = document.getElementById('secondaryFileIcon');
            const fileLabel = document.getElementById('secondaryFileLabel');
            const uploadTitle = document.getElementById('secondaryUploadTitle');
            const uploadDesc = document.getElementById('secondaryUploadDesc');
            const isTextbook = document.getElementById('secondary_is_textbook');
            
            // Update buttons
            docBtn.classList.remove('active');
            videoBtn.classList.remove('active');
            
            if (type === 'document') {
                docBtn.classList.add('active');
                resourceType.value = 'document';
                
                // Update file input
                fileInput.accept = '.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.jpg,.jpeg,.png,.gif,.epub,.mobi,.azw';
                fileInput.name = 'resource_file';
                
                // Update UI
                fileIcon.className = 'fas fa-file';
                fileLabel.textContent = 'Document';
                uploadTitle.textContent = 'Click or drag to upload document';
                
                // Set appropriate size limit text
                if (isTextbook && isTextbook.checked) {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 500MB)';
                } else {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB)';
                }
                
                // Hide video preview
                videoPreview.classList.remove('active');
                if (videoPreview.querySelector('source')) {
                    videoPreview.querySelector('source').src = '';
                }
            } else {
                videoBtn.classList.add('active');
                resourceType.value = 'video';
                
                // Update file input for videos
                fileInput.accept = 'video/mp4,video/webm,video/ogg,video/quicktime,video/x-msvideo,video/x-matroska,video/mpeg';
                fileInput.name = 'video_file';
                
                // Update UI
                fileIcon.className = 'fas fa-video';
                fileLabel.textContent = 'Video';
                uploadTitle.textContent = 'Click or drag to upload video';
                uploadDesc.textContent = 'MP4, WebM, AVI, MOV, MKV (Up to 500MB)';
            }
            
            // Clear file input and info
            fileInput.value = '';
            fileInfo.classList.remove('active');
        }

        // Primary file handling
        const primaryFile = document.getElementById('primaryFile');
        const primaryFileInfo = document.getElementById('primaryFileInfo');
        const primarySizeWarning = document.getElementById('primarySizeWarning');
        const primaryIsTextbook = document.getElementById('primary_is_textbook');
        const primaryVideoPreview = document.getElementById('primaryVideoPreview');
        const primaryVideoSource = document.getElementById('primaryVideoSource');
        
        if (primaryFile) {
            primaryFile.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const fileSizeMB = file.size / (1024 * 1024);
                    const isTextbook = primaryIsTextbook ? primaryIsTextbook.checked : false;
                    const resourceType = document.getElementById('primaryResourceType').value;
                    
                    // Different limits based on type and textbook status
                    let maxSize = 50; // Default for documents
                    if (resourceType === 'video') {
                        maxSize = 500; // 500MB for videos
                    } else if (isTextbook) {
                        maxSize = 500; // 500MB for textbooks
                    }
                    
                    if (fileSizeMB > maxSize) {
                        alert(`File size exceeds ${maxSize}MB limit. Current size: ${fileSizeMB.toFixed(2)}MB`);
                        this.value = '';
                        primaryFileInfo.classList.remove('active');
                        return;
                    }
                    
                    document.getElementById('primaryFileName').textContent = file.name;
                    document.getElementById('primaryFileSize').textContent = formatBytes(file.size);
                    document.getElementById('primaryFileType').textContent = file.type || 'unknown';
                    primaryFileInfo.classList.add('active');
                    
                    // Show warning for large documents
                    if (resourceType === 'document' && fileSizeMB > 50 && !isTextbook) {
                        primarySizeWarning.textContent = '⚠️ Large file detected. Check "This is a Textbook" for larger file sizes (up to 500MB).';
                    } else {
                        primarySizeWarning.textContent = '';
                    }
                    
                    // Show preview for videos under 100MB
                    if (resourceType === 'video' && file.size < 100 * 1024 * 1024) {
                        const url = URL.createObjectURL(file);
                        primaryVideoSource.src = url;
                        primaryVideoPreview.classList.add('active');
                    } else if (resourceType === 'video') {
                        primaryVideoPreview.classList.remove('active');
                    } else {
                        primaryVideoPreview.classList.remove('active');
                    }
                }
            });
        }

        // Secondary file handling
        const secondaryFile = document.getElementById('secondaryFile');
        const secondaryFileInfo = document.getElementById('secondaryFileInfo');
        const secondarySizeWarning = document.getElementById('secondarySizeWarning');
        const secondaryIsTextbook = document.getElementById('secondary_is_textbook');
        const secondaryVideoPreview = document.getElementById('secondaryVideoPreview');
        const secondaryVideoSource = document.getElementById('secondaryVideoSource');
        
        if (secondaryFile) {
            secondaryFile.addEventListener('change', function() {
                const file = this.files[0];
                if (file) {
                    const fileSizeMB = file.size / (1024 * 1024);
                    const isTextbook = secondaryIsTextbook ? secondaryIsTextbook.checked : false;
                    const resourceType = document.getElementById('secondaryResourceType').value;
                    
                    // Different limits based on type and textbook status
                    let maxSize = 50; // Default for documents
                    if (resourceType === 'video') {
                        maxSize = 500; // 500MB for videos
                    } else if (isTextbook) {
                        maxSize = 500; // 500MB for textbooks
                    }
                    
                    if (fileSizeMB > maxSize) {
                        alert(`File size exceeds ${maxSize}MB limit. Current size: ${fileSizeMB.toFixed(2)}MB`);
                        this.value = '';
                        secondaryFileInfo.classList.remove('active');
                        return;
                    }
                    
                    document.getElementById('secondaryFileName').textContent = file.name;
                    document.getElementById('secondaryFileSize').textContent = formatBytes(file.size);
                    document.getElementById('secondaryFileType').textContent = file.type || 'unknown';
                    secondaryFileInfo.classList.add('active');
                    
                    // Show warning for large documents
                    if (resourceType === 'document' && fileSizeMB > 50 && !isTextbook) {
                        secondarySizeWarning.textContent = '⚠️ Large file detected. Check "This is a Textbook" for larger file sizes (up to 500MB).';
                    } else {
                        secondarySizeWarning.textContent = '';
                    }
                    
                    // Show preview for videos under 100MB
                    if (resourceType === 'video' && file.size < 100 * 1024 * 1024) {
                        const url = URL.createObjectURL(file);
                        secondaryVideoSource.src = url;
                        secondaryVideoPreview.classList.add('active');
                    } else if (resourceType === 'video') {
                        secondaryVideoPreview.classList.remove('active');
                    } else {
                        secondaryVideoPreview.classList.remove('active');
                    }
                }
            });
        }

        // Update file size warning when textbook checkbox changes
        if (primaryIsTextbook) {
            primaryIsTextbook.addEventListener('change', function() {
                const uploadDesc = document.getElementById('primaryUploadDesc');
                if (this.checked) {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 500MB)';
                } else {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB)';
                }
                
                if (primaryFile && primaryFile.files[0]) {
                    const file = primaryFile.files[0];
                    const fileSizeMB = file.size / (1024 * 1024);
                    const resourceType = document.getElementById('primaryResourceType').value;
                    
                    if (resourceType === 'document') {
                        if (fileSizeMB > (this.checked ? 500 : 50)) {
                            alert(`File size exceeds ${this.checked ? 500 : 50}MB limit`);
                            primaryFile.value = '';
                            primaryFileInfo.classList.remove('active');
                        } else if (fileSizeMB > 50 && !this.checked) {
                            primarySizeWarning.textContent = '⚠️ Large file detected. Check "This is a Textbook" for larger file sizes (up to 500MB).';
                        } else {
                            primarySizeWarning.textContent = '';
                        }
                    }
                }
            });
        }

        if (secondaryIsTextbook) {
            secondaryIsTextbook.addEventListener('change', function() {
                const uploadDesc = document.getElementById('secondaryUploadDesc');
                if (this.checked) {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 500MB)';
                } else {
                    uploadDesc.textContent = 'PDF, Word, Excel, PowerPoint, eBooks (Up to 50MB)';
                }
                
                if (secondaryFile && secondaryFile.files[0]) {
                    const file = secondaryFile.files[0];
                    const fileSizeMB = file.size / (1024 * 1024);
                    const resourceType = document.getElementById('secondaryResourceType').value;
                    
                    if (resourceType === 'document') {
                        if (fileSizeMB > (this.checked ? 500 : 50)) {
                            alert(`File size exceeds ${this.checked ? 500 : 50}MB limit`);
                            secondaryFile.value = '';
                            secondaryFileInfo.classList.remove('active');
                        } else if (fileSizeMB > 50 && !this.checked) {
                            secondarySizeWarning.textContent = '⚠️ Large file detected. Check "This is a Textbook" for larger file sizes (up to 500MB).';
                        } else {
                            secondarySizeWarning.textContent = '';
                        }
                    }
                }
            });
        }

        // Form submission
        const primaryForm = document.getElementById('primaryForm');
        if (primaryForm) {
            primaryForm.addEventListener('submit', function(e) {
                const fileInput = document.getElementById('primaryFile');
                if (!fileInput || !fileInput.files[0]) {
                    e.preventDefault();
                    alert('Please select a file to upload');
                    return;
                }
                const submitBtn = document.getElementById('primarySubmitBtn');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
                }
            });
        }

        const secondaryForm = document.getElementById('secondaryForm');
        if (secondaryForm) {
            secondaryForm.addEventListener('submit', function(e) {
                const fileInput = document.getElementById('secondaryFile');
                if (!fileInput || !fileInput.files[0]) {
                    e.preventDefault();
                    alert('Please select a file to upload');
                    return;
                }
                
                const formLevel = document.querySelector('select[name="form_level"]');
                if (formLevel && !formLevel.value) {
                    e.preventDefault();
                    alert('Please select a form level');
                    return;
                }
                
                const submitBtn = document.getElementById('secondarySubmitBtn');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Uploading...';
                }
            });
        }

        // Reset functions
        function resetPrimaryForm() {
            const primaryFileInfo = document.getElementById('primaryFileInfo');
            const primaryVideoPreview = document.getElementById('primaryVideoPreview');
            const primarySizeWarning = document.getElementById('primarySizeWarning');
            const primaryVideoSource = document.getElementById('primaryVideoSource');
            const primaryFile = document.getElementById('primaryFile');
            const primarySubmitBtn = document.getElementById('primarySubmitBtn');
            const primaryIsTextbook = document.getElementById('primary_is_textbook');
            
            if (primaryFileInfo) primaryFileInfo.classList.remove('active');
            if (primaryVideoPreview) primaryVideoPreview.classList.remove('active');
            if (primarySizeWarning) primarySizeWarning.textContent = '';
            if (primaryVideoSource) primaryVideoSource.src = '';
            if (primaryFile) primaryFile.value = '';
            
            if (primarySubmitBtn) {
                primarySubmitBtn.disabled = false;
                primarySubmitBtn.innerHTML = '<i class="fas fa-upload"></i> Upload to Primary 8';
            }
            
            if (primaryIsTextbook) primaryIsTextbook.checked = false;
            
            // Reset to document type
            setPrimaryType('document');
        }

        function resetSecondaryForm() {
            const secondaryFileInfo = document.getElementById('secondaryFileInfo');
            const secondaryVideoPreview = document.getElementById('secondaryVideoPreview');
            const secondarySizeWarning = document.getElementById('secondarySizeWarning');
            const secondaryVideoSource = document.getElementById('secondaryVideoSource');
            const secondaryFile = document.getElementById('secondaryFile');
            const secondarySubmitBtn = document.getElementById('secondarySubmitBtn');
            const secondaryIsTextbook = document.getElementById('secondary_is_textbook');
            const formLevel = document.querySelector('select[name="form_level"]');
            
            if (secondaryFileInfo) secondaryFileInfo.classList.remove('active');
            if (secondaryVideoPreview) secondaryVideoPreview.classList.remove('active');
            if (secondarySizeWarning) secondarySizeWarning.textContent = '';
            if (secondaryVideoSource) secondaryVideoSource.src = '';
            if (secondaryFile) secondaryFile.value = '';
            if (formLevel) formLevel.value = '';
            
            if (secondarySubmitBtn) {
                secondarySubmitBtn.disabled = false;
                secondarySubmitBtn.innerHTML = '<i class="fas fa-upload"></i> Upload to Secondary (Appears on Homepage)';
            }
            
            if (secondaryIsTextbook) secondaryIsTextbook.checked = false;
            
            // Reset to document type
            setSecondaryType('document');
        }

        // Utility functions
        function formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        // Auto-hide alerts
        setTimeout(() => {
            document.querySelectorAll('.alert').forEach(alert => {
                alert.style.transition = 'opacity 0.5s';
                alert.style.opacity = '0';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);

        // Drag and drop support
        ['primaryUploadArea', 'secondaryUploadArea'].forEach(id => {
            const area = document.getElementById(id);
            if (area) {
                const input = area.querySelector('input');
                
                area.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    area.style.borderColor = id.includes('primary') ? 'var(--primary)' : 'var(--secondary)';
                    area.style.background = '#f8fafd';
                });
                
                area.addEventListener('dragleave', () => {
                    area.style.borderColor = '';
                    area.style.background = '';
                });
                
                area.addEventListener('drop', (e) => {
                    e.preventDefault();
                    area.style.borderColor = '';
                    area.style.background = '';
                    
                    const file = e.dataTransfer.files[0];
                    if (file && input) {
                        input.files = e.dataTransfer.files;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
            }
        });

        // Initialize with primary selected
        document.addEventListener('DOMContentLoaded', function() {
            selectLevel('primary');
            setPrimaryType('document');
            setSecondaryType('document');
        });
    </script>
</body>
</html>