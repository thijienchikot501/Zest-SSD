<?php
// ============================================================
// delete_practice.php - Delete Practice Paper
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
// PROCESS DELETE REQUEST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'DELETE' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get practice ID
        $practice_id = intval($_GET['id'] ?? $_POST['id'] ?? 0);
        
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
        
        // Check if paper is saved
        $check_sql = "SELECT id FROM saved_papers 
                      WHERE user_id = ? AND practice_id = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param('ii', $user_id, $practice_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        // Delete saved paper entry if exists
        if ($check_result->num_rows > 0) {
            $delete_sql = "DELETE FROM saved_papers 
                           WHERE user_id = ? AND practice_id = ?";
            $delete_stmt = $conn->prepare($delete_sql);
            $delete_stmt->bind_param('ii', $user_id, $practice_id);
            $delete_stmt->execute();
            $delete_stmt->close();
        }
        $check_stmt->close();
        
        // Delete the practice paper (cascade will handle attempts, etc.)
        $sql = "DELETE FROM practice_questions WHERE id = ? AND user_id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('ii', $practice_id, $user_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Database error: ' . $stmt->error);
        }
        
        $stmt->close();
        
        // Log activity
        logActivity($user_id, 'deleted_practice', 'practice_questions', $practice_id);
        
        echo json_encode([
            'success' => true,
            'message' => 'Paper deleted successfully'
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