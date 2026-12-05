<?php
// Get user dashboard stats (replaces MySQL stored procedure)
function getUserDashboardStats($pdo, $userId) {
    $sql = "
    SELECT 
        (SELECT COUNT(*) FROM student_progress WHERE student_id = ?) AS total_materials,
        (SELECT COUNT(*) FROM student_progress WHERE student_id = ? AND completion_status = 'completed') AS completed_materials,
        (SELECT AVG(score) FROM student_progress WHERE student_id = ? AND score IS NOT NULL) AS average_score,
        (SELECT SUM(time_spent_minutes) FROM student_progress WHERE student_id = ?) AS total_study_time
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$userId, $userId, $userId, $userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
?>