<?php
// ============================================================
// save_practice.php - Save Practice Paper
// ZEST SSD E-Learning Platform
// ============================================================

session_start();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Include database connection and functions
require_once '../config/database.php';
require_once '../includes/functions.php';

// Set JSON response header
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];

// ============================================================
// PROCESS SAVE REQUEST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get and validate input
        $practice_id = intval($_POST['practice_id'] ?? 0);
        $custom_title = sanitizeInput($_POST['custom_title'] ?? '');
        $notes = sanitizeInput($_POST['notes'] ?? '');
        $is_favorite = isset($_POST['is_favorite']) ? 1 : 0;
        
        if ($practice_id <= 0) {
            throw new Exception('Invalid practice ID');
        }
        
        // Verify practice belongs to user
        $verify_sql = "SELECT id FROM practice_questions 
                       WHERE id = ? AND user_id = ?";
        $verify_stmt = $conn->prepare($verify_sql);
        $verify_stmt->bind_param('ii', $practice_id, $user_id);
        $verify_stmt->execute();
        $verify_result = $verify_stmt->get_result();
        
        if ($verify_result->num_rows === 0) {
            throw new Exception('Practice not found or unauthorized');
        }
        $verify_stmt->close();
        
        // Check if already saved
        $check_sql = "SELECT id FROM saved_papers 
                      WHERE user_id = ? AND practice_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param('ii', $user_id, $practice_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            // Update existing saved paper
            $row = $check_result->fetch_assoc();
            $saved_id = $row['id'];
            
            $sql = "UPDATE saved_papers SET
                    custom_title = ?,
                    notes = ?,
                    is_favorite = ?,
                    updated_at = NOW()
                    WHERE id = ?";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('ssii', $custom_title, $notes, $is_favorite, $saved_id);
            
        } else {
            // Insert new saved paper
            $sql = "INSERT INTO saved_papers 
                    (user_id, practice_id, custom_title, notes, is_favorite, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, NOW(), NOW())";
            
            $stmt = $conn->prepare($sql);
            $stmt->bind_param('iissi', $user_id, $practice_id, $custom_title, $notes, $is_favorite);
        }
        
        if (!$stmt->execute()) {
            throw new Exception('Database error: ' . $stmt->error);
        }
        
        $stmt->close();
        
        // Log activity
        logActivity($user_id, 'saved_practice', 'saved_papers', $practice_id);
        
        echo json_encode([
            'success' => true,
            'message' => 'Paper saved successfully'
        ]);
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
} else {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Method not allowed'
    ]);
}

// ============================================================
// HELPER FUNCTIONS
// ============================================================

/**
 * Sanitize input
 */
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}

/**
 * Log user activity
 */
function logActivity($user_id, $action, $table, $record_id) {
    global $conn;
    
    $sql = "INSERT INTO audit_log (user_id, action, table_name, record_id, ip_address, user_agent, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())";
    
    $stmt = $conn->prepare($sql);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $stmt->bind_param('ississ', $user_id, $action, $table, $record_id, $ip, $user_agent);
    $stmt->execute();
    $stmt->close();
}
?>