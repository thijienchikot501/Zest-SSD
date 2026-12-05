<?php
// ============================================================
// load_practice.php - Load Saved Practice Paper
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
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';
require_once '../includes/functions.php';

// Set JSON response header
header('Content-Type: application/json');

$user_id = $_SESSION['user_id'];

// ============================================================
// PROCESS LOAD REQUEST
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $practice_id = intval($_GET['id'] ?? 0);
        $type = $_GET['type'] ?? 'practice'; // 'practice' or 'attempt'
        
        if ($practice_id <= 0) {
            throw new Exception('Invalid practice ID');
        }
        
        if ($type === 'attempt') {
            // Load a completed attempt
            $data = loadAttempt($practice_id, $user_id);
        } else {
            // Load a practice paper
            $data = loadPractice($practice_id, $user_id);
        }
        
        echo json_encode([
            'success' => true,
            'data' => $data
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
// FUNCTION DEFINITIONS
// ============================================================

/**
 * Load a practice paper
 */
function loadPractice($practice_id, $user_id) {
    global $conn;
    
    $sql = "SELECT pq.*, 
            sp.custom_title, sp.notes, sp.is_favorite, sp.last_opened, sp.opened_count
            FROM practice_questions pq
            LEFT JOIN saved_papers sp ON sp.practice_id = pq.id AND sp.user_id = ?
            WHERE pq.id = ? AND pq.user_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iii', $user_id, $practice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('Practice not found or unauthorized');
    }
    
    $practice = $result->fetch_assoc();
    
    // Decode JSON fields
    $practice['questions_data'] = json_decode($practice['questions_data'], true);
    $practice['marking_scheme'] = json_decode($practice['marking_scheme'], true);
    
    // Update last opened
    $update_sql = "UPDATE saved_papers SET 
                   last_opened = NOW(), 
                   opened_count = opened_count + 1 
                   WHERE user_id = ? AND practice_id = ?";
    $update_stmt = $conn->prepare($update_sql);
    $update_stmt->bind_param('ii', $user_id, $practice_id);
    $update_stmt->execute();
    $update_stmt->close();
    
    // Get attempt statistics
    $stats_sql = "SELECT COUNT(*) as total_attempts, 
                  AVG(percentage) as avg_percentage, 
                  MAX(percentage) as best_percentage
                  FROM practice_attempts 
                  WHERE user_id = ? AND practice_id = ? AND status = 'completed'";
    $stats_stmt = $conn->prepare($stats_sql);
    $stats_stmt->bind_param('ii', $user_id, $practice_id);
    $stats_stmt->execute();
    $stats_result = $stats_stmt->get_result();
    $stats = $stats_result->fetch_assoc();
    $stats_stmt->close();
    
    $practice['statistics'] = $stats;
    
    return $practice;
}

/**
 * Load a completed attempt
 */
function loadAttempt($attempt_id, $user_id) {
    global $conn;
    
    $sql = "SELECT pa.*, pq.subject, pq.topic, pq.difficulty
            FROM practice_attempts pa
            JOIN practice_questions pq ON pa.practice_id = pq.id
            WHERE pa.id = ? AND pa.user_id = ?";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $attempt_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('Attempt not found or unauthorized');
    }
    
    $attempt = $result->fetch_assoc();
    $attempt['results_data'] = json_decode($attempt['results_data'], true);
    
    return $attempt;
}
?>