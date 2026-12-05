<?php
// Save as: /dashboards/admin/process-student-upload.php
session_start();

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Create error log file for debugging
$logFile = __DIR__ . '/upload_process_log.txt';

function logDebug($message) {
    global $logFile;
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($logFile, "[$timestamp] $message\n", FILE_APPEND);
}

logDebug("=== Process Student Upload Started ===");
logDebug("POST Data: " . print_r($_POST, true));

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    logDebug("User not logged in");
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Please login first']);
    exit();
}

// Include required files
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/Authcontroller.php';

// Verify admin access
$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('admin');

header('Content-Type: application/json');

// Get database connection
$db = getDBConnection();
if (!$db) {
    logDebug("Database connection failed");
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

$adminId = $_SESSION['user_id'];
$action = $_POST['action'] ?? '';

logDebug("Action: $action, Admin ID: $adminId");

if ($action === 'approve_upload') {
    $uploadId = $_POST['upload_id'] ?? 0;
    logDebug("Approving upload ID: $uploadId");
    
    if (!$uploadId) {
        logDebug("No upload ID provided");
        echo json_encode(['success' => false, 'message' => 'No upload ID provided']);
        exit();
    }
    
    try {
        // Get upload details
        $stmt = $db->prepare("SELECT * FROM student_uploads WHERE id = ? AND status = 'pending'");
        $stmt->execute([$uploadId]);
        $upload = $stmt->fetch(PDO::FETCH_ASSOC);
        
        logDebug("Upload found: " . ($upload ? 'Yes' : 'No'));
        if ($upload) {
            logDebug("Upload details: " . print_r($upload, true));
        }
        
        if (!$upload) {
            logDebug("Upload not found or already processed");
            echo json_encode(['success' => false, 'message' => 'Upload not found or already processed']);
            exit();
        }
        
        // Check if secondary_resources table exists, create if not
        $tableCheck = $db->query("SHOW TABLES LIKE 'secondary_resources'");
        if ($tableCheck->rowCount() == 0) {
            logDebug("Creating secondary_resources table");
            $db->exec("
                CREATE TABLE IF NOT EXISTS secondary_resources (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    teacher_id INT NOT NULL,
                    title VARCHAR(255) NOT NULL,
                    description TEXT,
                    subject VARCHAR(100),
                    form VARCHAR(20),
                    type VARCHAR(50),
                    file_path VARCHAR(500),
                    file_size BIGINT,
                    year VARCHAR(10),
                    is_textbook TINYINT DEFAULT 0,
                    is_featured TINYINT DEFAULT 0,
                    download_count INT DEFAULT 0,
                    view_count INT DEFAULT 0,
                    status VARCHAR(20) DEFAULT 'published',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_teacher (teacher_id),
                    INDEX idx_subject (subject),
                    INDEX idx_form (form)
                )
            ");
        }
        
        // Add to secondary_resources
        $insertStmt = $db->prepare("
            INSERT INTO secondary_resources 
            (teacher_id, title, description, subject, form, type, file_path, file_size, year, is_textbook, status, created_at) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 'published', NOW())
        ");
        
        $result = $insertStmt->execute([
            $upload['student_id'],
            $upload['title'],
            $upload['description'],
            $upload['subject'],
            $upload['form'],
            $upload['type'],
            $upload['file_path'],
            $upload['file_size'],
            date('Y')
        ]);
        
        if (!$result) {
            $errorInfo = $insertStmt->errorInfo();
            logDebug("Insert failed: " . print_r($errorInfo, true));
            echo json_encode(['success' => false, 'message' => 'Failed to insert into resources: ' . $errorInfo[2]]);
            exit();
        }
        
        $newResourceId = $db->lastInsertId();
        logDebug("Inserted into secondary_resources with ID: $newResourceId");
        
        // Update the upload status
        $updateStmt = $db->prepare("UPDATE student_uploads SET status = 'published', reviewed_by = ?, reviewed_at = NOW() WHERE id = ?");
        $updateResult = $updateStmt->execute([$adminId, $uploadId]);
        
        if (!$updateResult) {
            $errorInfo = $updateStmt->errorInfo();
            logDebug("Update failed: " . print_r($errorInfo, true));
        }
        
        // Create notification for student
        try {
            // Check if upload_notifications table exists
            $notifyTableCheck = $db->query("SHOW TABLES LIKE 'upload_notifications'");
            if ($notifyTableCheck->rowCount() == 0) {
                $db->exec("
                    CREATE TABLE IF NOT EXISTS upload_notifications (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NOT NULL,
                        upload_id INT NOT NULL,
                        message TEXT NOT NULL,
                        type ENUM('approved', 'rejected', 'pending') DEFAULT 'pending',
                        is_read TINYINT DEFAULT 0,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                        FOREIGN KEY (upload_id) REFERENCES student_uploads(id) ON DELETE CASCADE
                    )
                ");
            }
            
            $notifyStmt = $db->prepare("
                INSERT INTO upload_notifications (user_id, upload_id, message, type, created_at) 
                VALUES (?, ?, ?, 'approved', NOW())
            ");
            $notifyStmt->execute([
                $upload['student_id'],
                $uploadId,
                "Your upload '{$upload['title']}' has been approved and published!"
            ]);
            logDebug("Notification created for student ID: " . $upload['student_id']);
        } catch (Exception $e) {
            logDebug("Notification error: " . $e->getMessage());
            // Continue even if notification fails
        }
        
        logDebug("Upload approved successfully");
        echo json_encode(['success' => true, 'message' => 'Upload approved and published!']);
        
    } catch (Exception $e) {
        logDebug("Exception: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    
} elseif ($action === 'reject_upload') {
    $uploadId = $_POST['upload_id'] ?? 0;
    $reason = $_POST['reason'] ?? '';
    logDebug("Rejecting upload ID: $uploadId, Reason: $reason");
    
    try {
        // Get upload details
        $stmt = $db->prepare("SELECT student_id, title FROM student_uploads WHERE id = ? AND status = 'pending'");
        $stmt->execute([$uploadId]);
        $upload = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$upload) {
            logDebug("Upload not found");
            echo json_encode(['success' => false, 'message' => 'Upload not found']);
            exit();
        }
        
        // Update status to rejected
        $updateStmt = $db->prepare("
            UPDATE student_uploads 
            SET status = 'rejected', admin_notes = ?, reviewed_by = ?, reviewed_at = NOW() 
            WHERE id = ?
        ");
        $updateStmt->execute([$reason, $adminId, $uploadId]);
        
        // Create notification for student
        $message = "Your upload '{$upload['title']}' was rejected.";
        if (!empty($reason)) {
            $message .= " Reason: $reason";
        }
        
        try {
            $notifyStmt = $db->prepare("
                INSERT INTO upload_notifications (user_id, upload_id, message, type, created_at) 
                VALUES (?, ?, ?, 'rejected', NOW())
            ");
            $notifyStmt->execute([
                $upload['student_id'],
                $uploadId,
                $message
            ]);
        } catch (Exception $e) {
            logDebug("Notification error: " . $e->getMessage());
        }
        
        logDebug("Upload rejected successfully");
        echo json_encode(['success' => true, 'message' => 'Upload rejected']);
        
    } catch (Exception $e) {
        logDebug("Exception: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    
} else {
    logDebug("Unknown action: $action");
    echo json_encode(['success' => false, 'message' => 'Unknown action']);
}