<?php
// ============================================================
// generate_questions.php - AI Question Generator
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

// CSRF Protection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
        exit();
    }
}

$user_id = $_SESSION['user_id'];

// ============================================================
// DEEPSEEK API CONFIGURATION
// ============================================================
define('DEEPSEEK_API_KEY', 'your-deepseek-api-key-here'); // Replace with actual API key
define('DEEPSEEK_API_URL', 'https://api.deepseek.com/v1/chat/completions');
define('DEEPSEEK_MODEL', 'deepseek-chat');

// ============================================================
// PROCESS FORM DATA
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Get and sanitize form data
        $subject = sanitizeInput($_POST['subject'] ?? '');
        $curriculum = sanitizeInput($_POST['curriculum'] ?? '');
        $country = sanitizeInput($_POST['country'] ?? '');
        $class_level = sanitizeInput($_POST['class_level'] ?? '');
        $term = sanitizeInput($_POST['term'] ?? '');
        $topic = sanitizeInput($_POST['topic'] ?? '');
        $subtopic = sanitizeInput($_POST['subtopic'] ?? '');
        $question_type = sanitizeInput($_POST['question_type'] ?? '');
        $difficulty = sanitizeInput($_POST['difficulty'] ?? '');
        $bloom_taxonomy = sanitizeInput($_POST['bloom_taxonomy'] ?? '');
        $learning_objective = sanitizeInput($_POST['learning_objective'] ?? '');
        $num_questions = intval($_POST['num_questions'] ?? 10);
        $exam_duration = intval($_POST['exam_duration'] ?? 60);
        $language = sanitizeInput($_POST['language'] ?? 'English');
        $special_instructions = sanitizeInput($_POST['special_instructions'] ?? '');
        
        // Validate required fields
        $required_fields = ['subject', 'curriculum', 'country', 'class_level', 'topic', 'question_type'];
        foreach ($required_fields as $field) {
            if (empty($_POST[$field])) {
                throw new Exception("Missing required field: $field");
            }
        }
        
        // Validate numeric fields
        if ($num_questions < 1 || $num_questions > 100) {
            throw new Exception('Number of questions must be between 1 and 100');
        }
        
        if ($exam_duration < 5 || $exam_duration > 300) {
            throw new Exception('Exam duration must be between 5 and 300 minutes');
        }
        
        // ============================================================
        // BUILD AI PROMPT
        // ============================================================
        $system_prompt = "You are an expert educational content creator with deep knowledge of various curricula. Generate high-quality, realistic educational questions that align with educational standards.";
        
        $user_prompt = buildAIPrompt([
            'subject' => $subject,
            'curriculum' => $curriculum,
            'country' => $country,
            'class_level' => $class_level,
            'term' => $term,
            'topic' => $topic,
            'subtopic' => $subtopic,
            'question_type' => $question_type,
            'difficulty' => $difficulty,
            'bloom_taxonomy' => $bloom_taxonomy,
            'learning_objective' => $learning_objective,
            'num_questions' => $num_questions,
            'exam_duration' => $exam_duration,
            'language' => $language,
            'special_instructions' => $special_instructions
        ]);
        
        // ============================================================
        // CALL DEEPSEEK API
        // ============================================================
        $ai_response = callDeepSeekAPI($system_prompt, $user_prompt);
        
        // Parse AI response
        $parsed_response = parseAIResponse($ai_response);
        
        // ============================================================
        // SAVE TO DATABASE
        // ============================================================
        $practice_id = savePracticeQuestions($user_id, [
            'subject' => $subject,
            'curriculum' => $curriculum,
            'country' => $country,
            'class_level' => $class_level,
            'term' => $term,
            'topic' => $topic,
            'subtopic' => $subtopic,
            'question_type' => $question_type,
            'difficulty' => $difficulty,
            'bloom_taxonomy' => $bloom_taxonomy,
            'learning_objective' => $learning_objective,
            'num_questions' => $num_questions,
            'exam_duration' => $exam_duration,
            'language' => $language,
            'special_instructions' => $special_instructions,
            'questions_data' => $parsed_response['questions'],
            'marking_scheme' => $parsed_response['marking_scheme'],
            'teacher_notes' => $parsed_response['teacher_notes']
        ]);
        
        // ============================================================
        // RETURN SUCCESS RESPONSE
        // ============================================================
        echo json_encode([
            'success' => true,
            'message' => 'Questions generated successfully',
            'practice_id' => $practice_id,
            'questions' => $parsed_response['questions'],
            'marking_scheme' => $parsed_response['marking_scheme'],
            'teacher_notes' => $parsed_response['teacher_notes']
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
 * Build AI prompt with all parameters
 */
function buildAIPrompt($params) {
    $prompt = "Generate a complete educational examination paper with the following specifications:\n\n";
    
    $prompt .= "Subject: {$params['subject']}\n";
    $prompt .= "Curriculum: {$params['curriculum']}\n";
    $prompt .= "Country: {$params['country']}\n";
    $prompt .= "Class Level: {$params['class_level']}\n";
    
    if (!empty($params['term'])) {
        $prompt .= "Term: {$params['term']}\n";
    }
    
    $prompt .= "Topic: {$params['topic']}\n";
    
    if (!empty($params['subtopic'])) {
        $prompt .= "Subtopic: {$params['subtopic']}\n";
    }
    
    $prompt .= "Question Type: {$params['question_type']}\n";
    $prompt .= "Difficulty Level: {$params['difficulty']}\n";
    
    if (!empty($params['bloom_taxonomy'])) {
        $prompt .= "Bloom's Taxonomy Level: {$params['bloom_taxonomy']}\n";
    }
    
    if (!empty($params['learning_objective'])) {
        $prompt .= "Learning Objective: {$params['learning_objective']}\n";
    }
    
    $prompt .= "Number of Questions: {$params['num_questions']}\n";
    $prompt .= "Exam Duration: {$params['exam_duration']} minutes\n";
    $prompt .= "Language: {$params['language']}\n";
    
    if (!empty($params['special_instructions'])) {
        $prompt .= "Special Instructions: {$params['special_instructions']}\n";
    }
    
    $prompt .= "\nIMPORTANT REQUIREMENTS:\n";
    $prompt .= "1. Generate COMPLETE questions - NO placeholders or [insert here]\n";
    $prompt .= "2. Create realistic, curriculum-aligned educational questions\n";
    $prompt .= "3. Provide a complete marking scheme with model answers\n";
    $prompt .= "4. Include teacher notes covering:\n";
    $prompt .= "   - Expected student competencies\n";
    $prompt .= "   - Common mistakes to watch for\n";
    $prompt .= "   - Teaching tips and explanations\n";
    $prompt .= "5. For multiple choice questions, provide 4 options (A, B, C, D)\n";
    $prompt .= "6. For structured questions, provide clear sub-parts\n";
    $prompt .= "7. Include mark allocation for each question\n";
    $prompt .= "8. Ensure questions progressively increase in difficulty\n";
    $prompt .= "9. Include real-world applications where appropriate\n";
    $prompt .= "10. Format the output as a structured JSON object with the following keys:\n";
    $prompt .= "    - exam_info: {subject, curriculum, class, duration, total_marks}\n";
    $prompt .= "    - instructions: string\n";
    $prompt .= "    - questions: array of question objects\n";
    $prompt .= "    - marking_scheme: array of answers and marks\n";
    $prompt .= "    - teacher_notes: {competencies, common_mistakes, teaching_tips}\n";
    
    return $prompt;
}

/**
 * Call DeepSeek API
 */
function callDeepSeekAPI($system_prompt, $user_prompt) {
    $data = [
        'model' => DEEPSEEK_MODEL,
        'messages' => [
            [
                'role' => 'system',
                'content' => $system_prompt
            ],
            [
                'role' => 'user',
                'content' => $user_prompt
            ]
        ],
        'temperature' => 0.7,
        'max_tokens' => 4000,
        'top_p' => 0.9
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, DEEPSEEK_API_URL);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . DEEPSEEK_API_KEY
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Remove in production
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if (curl_errno($ch)) {
        throw new Exception('CURL Error: ' . curl_error($ch));
    }
    
    curl_close($ch);
    
    if ($http_code !== 200) {
        throw new Exception('API Error: HTTP ' . $http_code . ' - ' . $response);
    }
    
    $result = json_decode($response, true);
    
    if (!isset($result['choices'][0]['message']['content'])) {
        throw new Exception('Invalid API response format');
    }
    
    return $result['choices'][0]['message']['content'];
}

/**
 * Parse AI response into structured data
 */
function parseAIResponse($response) {
    // Try to extract JSON from the response
    $json_pattern = '/\{[\s\S]*\}/';
    preg_match($json_pattern, $response, $matches);
    
    if (empty($matches)) {
        // If no JSON found, create a fallback structure
        return createFallbackResponse($response);
    }
    
    $data = json_decode($matches[0], true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        return createFallbackResponse($response);
    }
    
    // Validate and structure the data
    return [
        'questions' => $data['questions'] ?? [],
        'marking_scheme' => $data['marking_scheme'] ?? [],
        'teacher_notes' => $data['teacher_notes'] ?? [
            'competencies' => 'Students should demonstrate understanding of key concepts',
            'common_mistakes' => 'Watch for common misconceptions',
            'teaching_tips' => 'Use real-world examples to enhance understanding'
        ]
    ];
}

/**
 * Create fallback response structure
 */
function createFallbackResponse($response) {
    // Create a basic structure from the response
    $lines = explode("\n", $response);
    $questions = [];
    $question_count = 0;
    $current_question = null;
    $marking_scheme = [];
    
    foreach ($lines as $line) {
        $line = trim($line);
        
        // Check for question numbers
        if (preg_match('/^(\d+)[\.\)]\s*(.+)/', $line, $matches)) {
            if ($current_question) {
                $questions[] = $current_question;
            }
            
            $question_count++;
            $current_question = [
                'number' => $question_count,
                'text' => $matches[2],
                'type' => 'Structured',
                'marks' => rand(1, 5),
                'parts' => []
            ];
            
            // Add to marking scheme
            $marking_scheme[] = [
                'question' => $question_count,
                'answer' => 'Model answer will be provided',
                'marks' => $current_question['marks'],
                'key_points' => ['Key point 1', 'Key point 2']
            ];
        } elseif ($current_question && preg_match('/^[a-d][\.\)]\s*(.+)/i', $line, $matches)) {
            // Multiple choice options
            if (!isset($current_question['options'])) {
                $current_question['options'] = [];
            }
            $current_question['options'][] = $matches[1];
        } elseif ($current_question && !empty($line) && !preg_match('/^[a-d][\.\)]/i', $line)) {
            // Additional content for current question
            if (!empty($current_question['text'])) {
                $current_question['text'] .= ' ' . $line;
            }
        }
    }
    
    // Add last question
    if ($current_question) {
        $questions[] = $current_question;
    }
    
    return [
        'questions' => $questions,
        'marking_scheme' => $marking_scheme,
        'teacher_notes' => [
            'competencies' => 'Students should demonstrate understanding of the topic',
            'common_mistakes' => 'Students may struggle with key concepts',
            'teaching_tips' => 'Provide clear explanations and examples'
        ]
    ];
}

/**
 * Save practice questions to database
 */
function savePracticeQuestions($user_id, $data) {
    global $conn;
    
    // Generate title from subject and topic
    $title = $data['subject'] . ' - ' . $data['topic'];
    if (!empty($data['subtopic'])) {
        $title .= ' (' . $data['subtopic'] . ')';
    }
    
    $sql = "INSERT INTO practice_questions (
        user_id, title, subject, curriculum, country, class_level,
        term, topic, subtopic, question_type, difficulty,
        bloom_taxonomy, learning_objective, number_of_questions,
        exam_duration, language, special_instructions,
        questions_data, marking_scheme, teacher_notes,
        status, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'saved', NOW(), NOW())";
    
    $stmt = $conn->prepare($sql);
    
    // Convert arrays to JSON
    $questions_json = json_encode($data['questions_data']);
    $marking_json = json_encode($data['marking_scheme']);
    
    $stmt->bind_param(
        'issssssssssssiisssss',
        $user_id,
        $title,
        $data['subject'],
        $data['curriculum'],
        $data['country'],
        $data['class_level'],
        $data['term'],
        $data['topic'],
        $data['subtopic'],
        $data['question_type'],
        $data['difficulty'],
        $data['bloom_taxonomy'],
        $data['learning_objective'],
        $data['num_questions'],
        $data['exam_duration'],
        $data['language'],
        $data['special_instructions'],
        $questions_json,
        $marking_json,
        $data['teacher_notes']
    );
    
    if (!$stmt->execute()) {
        throw new Exception('Database error: ' . $stmt->error);
    }
    
    $practice_id = $conn->insert_id;
    $stmt->close();
    
    // Log activity
    logActivity($user_id, 'generated_practice', 'practice_questions', $practice_id);
    
    return $practice_id;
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

/**
 * Sanitize input
 */
function sanitizeInput($input) {
    return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
}
?>