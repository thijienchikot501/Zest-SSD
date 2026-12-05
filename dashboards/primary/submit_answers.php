<?php
// ============================================================
// submit_answers.php - AI Answer Marking System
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
// PROCESS SUBMISSION
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get and validate input
        $practice_id = intval($_POST['practice_id'] ?? 0);
        $attempt_id = intval($_POST['attempt_id'] ?? 0);
        $answers = $_POST['answers'] ?? [];
        $time_taken = intval($_POST['time_taken'] ?? 0);
        
        if ($practice_id <= 0) {
            throw new Exception('Invalid practice ID');
        }
        
        // Get practice questions
        $practice = getPracticeQuestions($practice_id, $user_id);
        if (!$practice) {
            throw new Exception('Practice not found or unauthorized');
        }
        
        // Get or create attempt
        if ($attempt_id <= 0) {
            $attempt_id = createAttempt($user_id, $practice_id);
        }
        
        // Mark the answers
        $results = markAnswers($practice, $answers, $time_taken);
        
        // Save results
        saveAttemptResults($attempt_id, $results);
        
        // Update student scores
        updateStudentScores($user_id, $practice, $results);
        
        // Update progress
        updateStudentProgress($user_id, $practice, $results);
        
        // Generate recommendations
        generateRecommendations($user_id, $practice, $results);
        
        // Save to question history
        saveQuestionHistory($user_id, $practice_id, $answers, $results);
        
        // Return results
        echo json_encode([
            'success' => true,
            'message' => 'Answers submitted and marked successfully',
            'results' => $results,
            'attempt_id' => $attempt_id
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
 * Get practice questions from database
 */
function getPracticeQuestions($practice_id, $user_id) {
    global $conn;
    
    $sql = "SELECT * FROM practice_questions 
            WHERE id = ? AND user_id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $practice_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return null;
    }
    
    $practice = $result->fetch_assoc();
    $practice['questions_data'] = json_decode($practice['questions_data'], true);
    $practice['marking_scheme'] = json_decode($practice['marking_scheme'], true);
    
    return $practice;
}

/**
 * Create a new attempt
 */
function createAttempt($user_id, $practice_id) {
    global $conn;
    
    $sql = "INSERT INTO practice_attempts (user_id, practice_id, status, start_time) 
            VALUES (?, ?, 'in_progress', NOW())";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('ii', $user_id, $practice_id);
    $stmt->execute();
    
    return $conn->insert_id;
}

/**
 * Mark answers using AI
 */
function markAnswers($practice, $answers, $time_taken) {
    $questions = $practice['questions_data'];
    $marking_scheme = $practice['marking_scheme'];
    $total_questions = count($questions);
    $correct_count = 0;
    $wrong_count = 0;
    $total_score = 0;
    $max_score = 0;
    $question_results = [];
    
    foreach ($questions as $index => $question) {
        $question_num = $index + 1;
        $user_answer = $answers[$index] ?? '';
        $max_marks = $question['marks'] ?? 1;
        $max_score += $max_marks;
        
        // Find marking scheme for this question
        $scheme = null;
        foreach ($marking_scheme as $s) {
            if ($s['question'] == $question_num) {
                $scheme = $s;
                break;
            }
        }
        
        // Mark the answer
        $result = markSingleQuestion($question, $user_answer, $scheme);
        
        if ($result['is_correct']) {
            $correct_count++;
            $total_score += $result['marks_awarded'];
        } else {
            $wrong_count++;
        }
        
        $question_results[] = [
            'question_number' => $question_num,
            'question_text' => $question['text'],
            'user_answer' => $user_answer,
            'correct_answer' => $scheme['answer'] ?? 'Not provided',
            'is_correct' => $result['is_correct'],
            'marks_awarded' => $result['marks_awarded'],
            'max_marks' => $max_marks,
            'explanation' => $result['explanation'],
            'key_points' => $scheme['key_points'] ?? []
        ];
    }
    
    // Calculate statistics
    $percentage = $max_score > 0 ? ($total_score / $max_score) * 100 : 0;
    $grade = calculateGrade($percentage);
    
    return [
        'total_questions' => $total_questions,
        'correct_answers' => $correct_count,
        'wrong_answers' => $wrong_count,
        'total_score' => $total_score,
        'max_score' => $max_score,
        'percentage' => round($percentage, 2),
        'grade' => $grade,
        'time_taken' => $time_taken,
        'question_results' => $question_results,
        'weak_topics' => identifyWeakTopics($question_results),
        'strong_topics' => identifyStrongTopics($question_results)
    ];
}

/**
 * Mark a single question
 */
function markSingleQuestion($question, $user_answer, $scheme) {
    $is_correct = false;
    $marks_awarded = 0;
    $explanation = '';
    
    // Different marking based on question type
    $question_type = $question['type'] ?? 'Structured';
    
    switch ($question_type) {
        case 'Multiple Choice':
            $is_correct = strtoupper(trim($user_answer)) === strtoupper(trim($scheme['answer'] ?? ''));
            $marks_awarded = $is_correct ? ($question['marks'] ?? 1) : 0;
            $explanation = $is_correct ? 'Correct! Well done.' : 'Incorrect. The correct answer is ' . ($scheme['answer'] ?? '');
            break;
            
        case 'True or False':
            $is_correct = strtolower(trim($user_answer)) === strtolower(trim($scheme['answer'] ?? ''));
            $marks_awarded = $is_correct ? ($question['marks'] ?? 1) : 0;
            $explanation = $is_correct ? 'Correct!' : 'Incorrect. The correct answer is ' . ($scheme['answer'] ?? '');
            break;
            
        case 'Fill in the Blanks':
            // Check if answer contains key words
            $user_answer_lower = strtolower(trim($user_answer));
            $correct_answer_lower = strtolower(trim($scheme['answer'] ?? ''));
            
            // Check for partial matches (contains key terms)
            $keywords = explode(' ', $correct_answer_lower);
            $match_count = 0;
            foreach ($keywords as $keyword) {
                if (strlen($keyword) > 3 && strpos($user_answer_lower, $keyword) !== false) {
                    $match_count++;
                }
            }
            
            $match_percentage = count($keywords) > 0 ? ($match_count / count($keywords)) * 100 : 0;
            
            if ($match_percentage >= 80) {
                $is_correct = true;
                $marks_awarded = $question['marks'] ?? 1;
                $explanation = 'Excellent! Your answer contains the key concepts.';
            } elseif ($match_percentage >= 50) {
                $is_correct = false;
                $marks_awarded = round(($question['marks'] ?? 1) * 0.5);
                $explanation = 'Partial answer. Review the key terms: ' . implode(', ', $keywords);
            } else {
                $is_correct = false;
                $marks_awarded = 0;
                $explanation = 'Incorrect. The correct answer includes: ' . ($scheme['answer'] ?? '');
            }
            break;
            
        case 'Short Answer':
            // Check for key concepts
            $user_answer_lower = strtolower(trim($user_answer));
            $key_points = $scheme['key_points'] ?? [];
            $match_count = 0;
            
            foreach ($key_points as $point) {
                if (strpos($user_answer_lower, strtolower($point)) !== false) {
                    $match_count++;
                }
            }
            
            $match_percentage = count($key_points) > 0 ? ($match_count / count($key_points)) * 100 : 0;
            $max_marks = $question['marks'] ?? 1;
            
            if ($match_percentage >= 80) {
                $is_correct = true;
                $marks_awarded = $max_marks;
                $explanation = 'Excellent! You covered all key points.';
            } elseif ($match_percentage >= 50) {
                $is_correct = false;
                $marks_awarded = round(($max_marks) * 0.5);
                $explanation = 'Good effort! You missed some key points: ' . implode(', ', array_diff($key_points, explode(' ', $user_answer_lower)));
            } else {
                $is_correct = false;
                $marks_awarded = 0;
                $explanation = 'Your answer needs improvement. Key points to include: ' . implode(', ', $key_points);
            }
            break;
            
        case 'Essay Questions':
            // AI-based essay marking (simplified)
            $user_answer_length = strlen(trim($user_answer));
            $max_marks = $question['marks'] ?? 5;
            
            if ($user_answer_length < 50) {
                $marks_awarded = 0;
                $explanation = 'Your essay is too short. Aim for comprehensive coverage.';
            } elseif ($user_answer_length < 200) {
                $marks_awarded = round($max_marks * 0.5);
                $explanation = 'Good start, but your essay could be more detailed.';
            } elseif ($user_answer_length < 500) {
                $marks_awarded = round($max_marks * 0.75);
                $explanation = 'Well written essay with good points.';
            } else {
                $marks_awarded = $max_marks;
                $is_correct = true;
                $explanation = 'Excellent comprehensive essay!';
            }
            break;
            
        default: // Structured questions
            // Check for key concepts and structure
            $user_answer_lower = strtolower(trim($user_answer));
            $key_points = $scheme['key_points'] ?? [];
            $match_count = 0;
            
            foreach ($key_points as $point) {
                if (strpos($user_answer_lower, strtolower($point)) !== false) {
                    $match_count++;
                }
            }
            
            $match_percentage = count($key_points) > 0 ? ($match_count / count($key_points)) * 100 : 0;
            $max_marks = $question['marks'] ?? 1;
            
            if ($match_percentage >= 70) {
                $is_correct = true;
                $marks_awarded = $max_marks;
                $explanation = 'Great answer! You covered the key points.';
            } elseif ($match_percentage >= 40) {
                $is_correct = false;
                $marks_awarded = round(($max_marks) * 0.5);
                $explanation = 'Partial answer. Review the key concepts.';
            } else {
                $is_correct = false;
                $marks_awarded = 0;
                $explanation = 'Your answer needs improvement. Key points: ' . implode(', ', $key_points);
            }
            break;
    }
    
    return [
        'is_correct' => $is_correct,
        'marks_awarded' => $marks_awarded,
        'explanation' => $explanation
    ];
}

/**
 * Calculate grade based on percentage
 */
function calculateGrade($percentage) {
    if ($percentage >= 90) return 'A';
    if ($percentage >= 80) return 'B';
    if ($percentage >= 70) return 'C';
    if ($percentage >= 60) return 'D';
    if ($percentage >= 50) return 'E';
    return 'F';
}

/**
 * Identify weak topics from results
 */
function identifyWeakTopics($question_results) {
    $weak_topics = [];
    foreach ($question_results as $result) {
        if (!$result['is_correct'] && $result['marks_awarded'] < $result['max_marks'] * 0.5) {
            $weak_topics[] = $result['question_text'];
        }
    }
    return array_slice($weak_topics, 0, 5);
}

/**
 * Identify strong topics from results
 */
function identifyStrongTopics($question_results) {
    $strong_topics = [];
    foreach ($question_results as $result) {
        if ($result['is_correct'] && $result['marks_awarded'] == $result['max_marks']) {
            $strong_topics[] = $result['question_text'];
        }
    }
    return array_slice($strong_topics, 0, 5);
}

/**
 * Save attempt results
 */
function saveAttemptResults($attempt_id, $results) {
    global $conn;
    
    $sql = "UPDATE practice_attempts SET
            end_time = NOW(),
            time_taken = ?,
            score = ?,
            total_questions = ?,
            correct_answers = ?,
            wrong_answers = ?,
            percentage = ?,
            grade = ?,
            results_data = ?,
            status = 'completed'
            WHERE id = ?";
    
    $stmt = $conn->prepare($sql);
    $results_json = json_encode($results);
    
    $stmt->bind_param(
        'iddiidssi',
        $results['time_taken'],
        $results['total_score'],
        $results['total_questions'],
        $results['correct_answers'],
        $results['wrong_answers'],
        $results['percentage'],
        $results['grade'],
        $results_json,
        $attempt_id
    );
    
    $stmt->execute();
    $stmt->close();
}

/**
 * Update student scores
 */
function updateStudentScores($user_id, $practice, $results) {
    global $conn;
    
    $sql = "INSERT INTO student_scores 
            (user_id, subject, topic, score, max_score, percentage, difficulty, attempt_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    $subject = $practice['subject'];
    $topic = $practice['topic'];
    $difficulty = $practice['difficulty'];
    $attempt_id = $results['attempt_id'] ?? 0;
    
    $stmt->bind_param(
        'issddsi',
        $user_id,
        $subject,
        $topic,
        $results['total_score'],
        $results['max_score'],
        $results['percentage'],
        $difficulty,
        $attempt_id
    );
    
    $stmt->execute();
    $stmt->close();
}

/**
 * Update student progress
 */
function updateStudentProgress($user_id, $practice, $results) {
    global $conn;
    
    // Check if progress record exists
    $sql = "SELECT id FROM student_progress 
            WHERE user_id = ? AND subject = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('is', $user_id, $practice['subject']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        // Update existing progress
        $sql = "UPDATE student_progress SET
                total_questions_attempted = total_questions_attempted + ?,
                correct_answers = correct_answers + ?,
                wrong_answers = wrong_answers + ?,
                total_time_spent = total_time_spent + ?,
                average_score = (average_score + ?) / 2,
                last_practice_date = NOW(),
                updated_at = NOW()
                WHERE user_id = ? AND subject = ?";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'iiiiddis',
            $results['total_questions'],
            $results['correct_answers'],
            $results['wrong_answers'],
            $results['time_taken'],
            $results['percentage'],
            $user_id,
            $practice['subject']
        );
    } else {
        // Create new progress record
        $sql = "INSERT INTO student_progress 
                (user_id, subject, total_questions_attempted, correct_answers, 
                 wrong_answers, total_time_spent, average_score, last_practice_date)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param(
            'isiiidd',
            $user_id,
            $practice['subject'],
            $results['total_questions'],
            $results['correct_answers'],
            $results['wrong_answers'],
            $results['time_taken'],
            $results['percentage']
        );
    }
    
    $stmt->execute();
    $stmt->close();
}

/**
 * Save question history
 */
function saveQuestionHistory($user_id, $practice_id, $answers, $results) {
    global $conn;
    
    $question_results = $results['question_results'];
    
    $sql = "INSERT INTO question_history 
            (user_id, practice_id, question_text, question_type, 
             user_answer, correct_answer, is_correct, time_spent, 
             difficulty, subject, topic)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    
    $stmt = $conn->prepare($sql);
    
    foreach ($question_results as $index => $result) {
        $question_text = $result['question_text'];
        $question_type = $result['question_type'] ?? 'Structured';
        $user_answer = $answers[$index] ?? '';
        $correct_answer = $result['correct_answer'];
        $is_correct = $result['is_correct'] ? 1 : 0;
        $time_spent = 0; // Would need to track time per question
        $difficulty = 'Medium';
        $subject = $_POST['subject'] ?? '';
        $topic = $_POST['topic'] ?? '';
        
        $stmt->bind_param(
            'iissssiiiss',
            $user_id,
            $practice_id,
            $question_text,
            $question_type,
            $user_answer,
            $correct_answer,
            $is_correct,
            $time_spent,
            $difficulty,
            $subject,
            $topic
        );
        
        $stmt->execute();
    }
    
    $stmt->close();
}

/**
 * Generate AI recommendations
 */
function generateRecommendations($user_id, $practice, $results) {
    global $conn;
    
    // Delete old recommendations for this subject
    $sql = "DELETE FROM recommendations 
            WHERE user_id = ? AND subject = ? AND is_completed = FALSE";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('is', $user_id, $practice['subject']);
    $stmt->execute();
    $stmt->close();
    
    // Generate recommendations based on weak topics
    $weak_topics = $results['weak_topics'];
    $subject = $practice['subject'];
    
    // Topic revision recommendations
    foreach ($weak_topics as $topic) {
        $sql = "INSERT INTO recommendations 
                (user_id, subject, recommendation_type, title, description, priority, created_at)
                VALUES (?, ?, 'topic_revision', ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        $title = "Revise: " . substr($topic, 0, 50);
        $description = "You scored below 50% on questions about this topic. Review the key concepts and practice more questions.";
        $priority = 5;
        
        $stmt->bind_param('isssi', $user_id, $subject, $title, $description, $priority);
        $stmt->execute();
        $stmt->close();
    }
    
    // Difficulty progression recommendations
    if ($results['percentage'] > 80) {
        $sql = "INSERT INTO recommendations 
                (user_id, subject, recommendation_type, title, description, priority, created_at)
                VALUES (?, ?, 'difficulty_progression', ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        $title = "Challenge Yourself";
        $description = "You performed excellently! Try harder difficulty questions to continue improving.";
        $priority = 3;
        
        $stmt->bind_param('isssi', $user_id, $subject, $title, $description, $priority);
        $stmt->execute();
        $stmt->close();
    } elseif ($results['percentage'] < 50) {
        $sql = "INSERT INTO recommendations 
                (user_id, subject, recommendation_type, title, description, priority, created_at)
                VALUES (?, ?, 'difficulty_progression', ?, ?, ?, NOW())";
        
        $stmt = $conn->prepare($sql);
        $title = "Start with Easier Questions";
        $description = "Consider starting with easier questions to build confidence and understanding before tackling harder ones.";
        $priority = 4;
        
        $stmt->bind_param('isssi', $user_id, $subject, $title, $description, $priority);
        $stmt->execute();
        $stmt->close();
    }
    
    // Practice paper recommendations
    $sql = "INSERT INTO recommendations 
            (user_id, subject, recommendation_type, title, description, priority, created_at)
            VALUES (?, ?, 'practice_paper', ?, ?, ?, NOW())";
    
    $stmt = $conn->prepare($sql);
    $title = "Practice More " . $subject;
    $description = "Generate a new practice paper to reinforce your learning and track your progress.";
    $priority = 2;
    
    $stmt->bind_param('isssi', $user_id, $subject, $title, $description, $priority);
    $stmt->execute();
    $stmt->close();
    
    // Log recommendations generated
    logActivity($user_id, 'recommendations_generated', 'recommendations', 0);
}
?>