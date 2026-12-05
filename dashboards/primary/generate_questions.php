<?php
// ============================================================
// generate_questions.php - COMPLETE WORKING VERSION
// Supports ALL question types: Multiple Choice, True/False,
// Structured, Short Answer, Fill in the Blanks, etc.
// ZEST SSD E-Learning Platform
// ============================================================

// ============================================================
// STEP 1: ENSURE NO OUTPUT BEFORE JSON
// ============================================================

// Turn off ALL error reporting to prevent HTML error messages
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Clear ALL output buffers that might exist
while (ob_get_level()) {
    ob_end_clean();
}

// ============================================================
// STEP 2: SET JSON HEADER IMMEDIATELY
// ============================================================
header('Content-Type: application/json');

// ============================================================
// STEP 3: START SESSION
// ============================================================
session_start();

// ============================================================
// STEP 4: BASIC AUTHENTICATION
// ============================================================
if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'success' => false,
        'message' => 'You must be logged in to generate questions'
    ]);
    exit();
}

// ============================================================
// STEP 5: LOAD CONFIG (WITH ERROR HANDLING)
// ============================================================
try {
    require_once __DIR__ . '/../../includes/config.php';
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load configuration file',
        'details' => $e->getMessage()
    ]);
    exit();
}

// ============================================================
// STEP 6: CSRF PROTECTION
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode([
            'success' => false,
            'message' => 'Security validation failed'
        ]);
        exit();
    }
}

// ============================================================
// STEP 7: PROCESS FORM DATA (ONLY FOR POST REQUESTS)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method'
    ]);
    exit();
}

// ============================================================
// STEP 8: GET AND VALIDATE INPUT
// ============================================================
$subject = trim($_POST['subject'] ?? 'General');
$curriculum = trim($_POST['curriculum'] ?? 'CBC');
$country = trim($_POST['country'] ?? 'Kenya');
$class_level = trim($_POST['class_level'] ?? 'Grade 8');
$topic = trim($_POST['topic'] ?? 'General Knowledge');
$subtopic = trim($_POST['subtopic'] ?? '');
$question_type = trim($_POST['question_type'] ?? 'Multiple Choice');
$difficulty = trim($_POST['difficulty'] ?? 'Medium');
$num_questions = intval($_POST['num_questions'] ?? 5);
$exam_duration = intval($_POST['exam_duration'] ?? 30);
$special_instructions = trim($_POST['special_instructions'] ?? '');

// Validate
if (empty($subject) || empty($topic)) {
    echo json_encode([
        'success' => false,
        'message' => 'Subject and topic are required'
    ]);
    exit();
}

$num_questions = max(1, min(20, $num_questions));
$exam_duration = max(5, min(300, $exam_duration));

// ============================================================
// STEP 9: CHECK API KEY
// ============================================================
$useApi = false;
if (defined('DEEPSEEK_API_KEY') && !empty(DEEPSEEK_API_KEY) && DEEPSEEK_API_KEY !== 'your-deepseek-api-key-here') {
    $useApi = true;
}

// ============================================================
// STEP 10: GENERATE QUESTIONS (VIA API OR FALLBACK)
// ============================================================
$questions = [];
$marking_scheme = [];
$teacher_notes = [];
$apiUsed = false;

if ($useApi) {
    // ============================================================
    // CALL DEEPSEEK API WITH PROPER QUESTION TYPE HANDLING
    // ============================================================
    try {
        $apiKey = DEEPSEEK_API_KEY;
        
        // Build the prompt based on question type
        $prompt = buildPrompt(
            $subject, $topic, $subtopic, $class_level, $curriculum, $country,
            $question_type, $difficulty, $num_questions, $exam_duration, $special_instructions
        );
        
        // Call DeepSeek API
        $ch = curl_init('https://api.deepseek.com/v1/chat/completions');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
            'model' => 'deepseek-chat',
            'messages' => [
                ['role' => 'system', 'content' => 'You are an expert educational content creator. Return ONLY valid JSON, no other text or markdown.'],
                ['role' => 'user', 'content' => $prompt]
            ],
            'temperature' => 0.7,
            'max_tokens' => 4000
        ]));
        curl_setopt($ch, CURLOPT_TIMEOUT, 60);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        // Check if API call succeeded
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            $aiResponse = $result['choices'][0]['message']['content'] ?? '';
            
            if (!empty($aiResponse)) {
                // Clean the response (remove markdown code blocks if any)
                $aiResponse = preg_replace('/```json\s*|\s*```/', '', $aiResponse);
                $aiResponse = trim($aiResponse);
                
                // Try to extract JSON
                preg_match('/\{[\s\S]*\}/', $aiResponse, $matches);
                if (isset($matches[0])) {
                    $parsedData = json_decode($matches[0], true);
                    if (is_array($parsedData) && isset($parsedData['questions'])) {
                        $questions = $parsedData['questions'];
                        $marking_scheme = $parsedData['marking_scheme'] ?? [];
                        $teacher_notes = $parsedData['teacher_notes'] ?? [
                            'competencies' => 'Demonstrate understanding of ' . $topic,
                            'common_mistakes' => 'Common misconceptions about ' . $topic,
                            'teaching_tips' => 'Use real-world examples for ' . $topic
                        ];
                        $apiUsed = true;
                    }
                }
            }
        }
    } catch (Exception $e) {
        // API error, fallback to mock questions
        error_log("API Error: " . $e->getMessage());
    }
}

// ============================================================
// STEP 11: FALLBACK - MOCK QUESTIONS (if API failed or not used)
// ============================================================
if (!$apiUsed || empty($questions)) {
    $questions = getMockQuestions(
        $subject, $topic, $num_questions, $difficulty, $question_type
    );
    $marking_scheme = [];
    foreach ($questions as $q) {
        $marking_scheme[] = [
            'question' => $q['number'],
            'answer' => 'Model answer for question ' . $q['number'],
            'marks' => $q['marks'] ?? 2,
            'key_points' => ['Key concept 1', 'Key concept 2']
        ];
    }
    $teacher_notes = [
        'competencies' => 'Students should demonstrate understanding of ' . $topic,
        'common_mistakes' => 'Common misconceptions about ' . $topic,
        'teaching_tips' => 'Use real-world examples to explain ' . $topic
    ];
}

// Ensure questions have all required fields
foreach ($questions as $index => &$q) {
    if (!isset($q['number'])) {
        $q['number'] = $index + 1;
    }
    if (!isset($q['type'])) {
        $q['type'] = $question_type;
    }
    if (!isset($q['marks'])) {
        $q['marks'] = 2;
    }
    if (!isset($q['text']) && isset($q['question'])) {
        $q['text'] = $q['question'];
        unset($q['question']);
    }
}

// ============================================================
// STEP 12: SAVE TO DATABASE (WITH ERROR HANDLING)
// ============================================================
$practice_id = 0;
try {
    if (function_exists('getDBConnection')) {
        $pdo = getDBConnection();
        
        // Check if table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'practice_questions'");
        if ($stmt->rowCount() > 0) {
            // Table exists, save the data
            $title = $subject . ' - ' . $topic;
            if (!empty($subtopic)) {
                $title .= ' (' . $subtopic . ')';
            }
            
            $sql = "INSERT INTO practice_questions (
                user_id, title, subject, curriculum, country, class_level,
                topic, subtopic, question_type, difficulty,
                number_of_questions, exam_duration, special_instructions,
                questions_data, marking_scheme, status,
                created_at, updated_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?,
                ?, ?, ?,
                ?, ?,
                'saved', NOW(), NOW()
            )";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $_SESSION['user_id'],
                $title,
                $subject,
                $curriculum,
                $country,
                $class_level,
                $topic,
                $subtopic,
                $question_type,
                $difficulty,
                $num_questions,
                $exam_duration,
                $special_instructions,
                json_encode($questions),
                json_encode($marking_scheme)
            ]);
            
            $practice_id = $pdo->lastInsertId();
        }
    }
} catch (Exception $e) {
    // Log error but don't stop the response
    error_log("Database save error: " . $e->getMessage());
    $practice_id = 0;
}

// ============================================================
// STEP 13: RETURN JSON RESPONSE
// ============================================================
$response = [
    'success' => true,
    'message' => 'Questions generated successfully' . ($apiUsed ? ' using AI' : ' (using sample questions)'),
    'api_used' => $apiUsed,
    'practice_id' => $practice_id,
    'subject' => $subject,
    'topic' => $topic,
    'question_type' => $question_type,
    'num_questions' => $num_questions,
    'exam_duration' => $exam_duration,
    'questions' => $questions,
    'marking_scheme' => $marking_scheme,
    'teacher_notes' => $teacher_notes
];

// Clear any remaining output buffers
while (ob_get_level()) {
    ob_end_clean();
}

// Output JSON and exit
echo json_encode($response, JSON_PRETTY_PRINT);
exit();

// ============================================================
// FUNCTION: Build AI Prompt Based on Question Type
// ============================================================
function buildPrompt($subject, $topic, $subtopic, $class_level, $curriculum, $country, 
                     $question_type, $difficulty, $num_questions, $exam_duration, $special_instructions) {
    
    $prompt = "Generate a {$difficulty} difficulty educational quiz with exactly {$num_questions} questions about '{$topic}'";
    
    if (!empty($subtopic)) {
        $prompt .= " (subtopic: {$subtopic})";
    }
    
    $prompt .= " for {$class_level} students studying {$subject} under the {$curriculum} curriculum in {$country}.";
    
    if (!empty($special_instructions)) {
        $prompt .= " Special instructions: {$special_instructions}";
    }
    
    // Question type specific instructions
    switch ($question_type) {
        case 'True or False':
            $prompt .= "\n\nEach question must be a True or False statement.";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Statement that is either true or false\",
                \"correct\": \"True\" or \"False\",
                \"explanation\": \"Explanation of why it's true or false\",
                \"marks\": 1,
                \"type\": \"True or False\"
            }";
            break;
            
        case 'Multiple Choice':
            $prompt .= "\n\nEach question must have 4 options (A, B, C, D) with one correct answer.";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Question text here\",
                \"options\": [\"A) Option 1\", \"B) Option 2\", \"C) Option 3\", \"D) Option 4\"],
                \"correct\": \"B\",
                \"explanation\": \"Explanation of the correct answer\",
                \"marks\": 2,
                \"type\": \"Multiple Choice\"
            }";
            break;
            
        case 'Fill in the Blanks':
            $prompt .= "\n\nEach question must have a blank (_____) that students need to fill in.";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Question with _____ blank to fill in\",
                \"correct\": \"Correct answer for the blank\",
                \"explanation\": \"Explanation of the answer\",
                \"marks\": 2,
                \"type\": \"Fill in the Blanks\"
            }";
            break;
            
        case 'Short Answer':
            $prompt .= "\n\nEach question requires a short written response (1-2 sentences).";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Question requiring a short answer\",
                \"correct\": \"Model short answer\",
                \"explanation\": \"Explanation of the answer\",
                \"marks\": 3,
                \"type\": \"Short Answer\"
            }";
            break;
            
        case 'Structured Questions':
            $prompt .= "\n\nEach question requires a detailed structured response.";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Question requiring a structured response\",
                \"parts\": [
                    {\"part\": \"a\", \"text\": \"Part a of the question\", \"marks\": 2},
                    {\"part\": \"b\", \"text\": \"Part b of the question\", \"marks\": 3}
                ],
                \"correct\": \"Model answer covering all parts\",
                \"marks\": 5,
                \"type\": \"Structured Questions\"
            }";
            break;
            
        case 'Mixed Paper':
        case 'Standard Examination Paper':
        case 'Mock Examination':
        case 'Past Paper Style':
            $prompt .= "\n\nCreate a mixed paper with different question types.";
            $prompt .= "\nInclude a mix of Multiple Choice, True/False, Fill in the Blanks, and Structured Questions.";
            $prompt .= "\nFormat each question with the appropriate structure based on its type.";
            $prompt .= "\nEach question must have 'type' field indicating its type.";
            break;
            
        default:
            $prompt .= "\n\nCreate questions in the specified format.";
            $prompt .= "\nFormat each question as:";
            $prompt .= "\n{
                \"number\": 1,
                \"text\": \"Question text here\",
                \"marks\": 2,
                \"type\": \"$question_type\"
            }";
    }
    
    $prompt .= "\n\nReturn ONLY valid JSON. Format like this:";
    $prompt .= "\n{
        \"questions\": [ ... ],
        \"marking_scheme\": [
            {
                \"question\": 1,
                \"answer\": \"Model answer\",
                \"marks\": 2,
                \"key_points\": [\"Point 1\", \"Point 2\"]
            }
        ],
        \"teacher_notes\": {
            \"competencies\": \"Key competencies\",
            \"common_mistakes\": \"Common mistakes\",
            \"teaching_tips\": \"Teaching tips\"
        }
    }";
    
    return $prompt;
}

// ============================================================
// FUNCTION: Get Mock Questions (Fallback)
// ============================================================
function getMockQuestions($subject, $topic, $numQuestions, $difficulty, $questionType) {
    $questions = [];
    $topicLower = strtolower($topic);
    $subjectLower = strtolower($subject);
    
    // Subject-specific question pools based on question type
    $pools = [
        'mathematics' => [
            'multiple_choice' => [
                ['text' => 'Solve for x: 2x + 5 = 13', 'options' => ['A) 3', 'B) 4', 'C) 5', 'D) 6'], 'correct' => 'B', 'marks' => 2, 'explanation' => '2x = 8, x = 4'],
                ['text' => 'What is the area of a rectangle with length 8 cm and width 5 cm?', 'options' => ['A) 13 cm²', 'B) 30 cm²', 'C) 40 cm²', 'D) 42 cm²'], 'correct' => 'C', 'marks' => 2, 'explanation' => 'Area = 8 × 5 = 40 cm²'],
            ],
            'true_false' => [
                ['text' => 'The sum of angles in a triangle is 180 degrees.', 'correct' => 'True', 'marks' => 1, 'explanation' => 'This is a fundamental property of triangles.'],
                ['text' => 'A square has 5 sides.', 'correct' => 'False', 'marks' => 1, 'explanation' => 'A square has 4 equal sides.'],
            ],
            'fill_blanks' => [
                ['text' => 'The value of π (pi) is approximately ____.', 'correct' => '3.14', 'marks' => 2, 'explanation' => 'π ≈ 3.14159, commonly rounded to 3.14'],
                ['text' => 'In the equation y = 2x + 3, the slope is ____.', 'correct' => '2', 'marks' => 2, 'explanation' => 'In y = mx + b, m represents the slope.'],
            ],
            'short_answer' => [
                ['text' => 'What is the difference between a square and a rectangle?', 'correct' => 'A square has all sides equal while a rectangle has opposite sides equal.', 'marks' => 3, 'explanation' => 'Both have 4 right angles, but squares have equal sides.'],
            ],
            'structured' => [
                ['text' => 'Solve the quadratic equation: x² - 5x + 6 = 0', 'parts' => [['part' => 'a', 'text' => 'Factor the equation', 'marks' => 2], ['part' => 'b', 'text' => 'Find the roots', 'marks' => 2]], 'correct' => 'x = 2 or x = 3', 'marks' => 4, 'explanation' => 'Factors to (x-2)(x-3) = 0'],
            ],
        ],
        'english' => [
            'multiple_choice' => [
                ['text' => 'What is a synonym for "happy"?', 'options' => ['A) Sad', 'B) Joyful', 'C) Angry', 'D) Tired'], 'correct' => 'B', 'marks' => 1, 'explanation' => 'Joyful is a synonym for happy'],
            ],
            'true_false' => [
                ['text' => 'The Earth revolves around the Sun.', 'correct' => 'True', 'marks' => 1, 'explanation' => 'This is a scientific fact.'],
                ['text' => 'Water freezes at 100 degrees Celsius.', 'correct' => 'False', 'marks' => 1, 'explanation' => 'Water freezes at 0°C and boils at 100°C.'],
            ],
        ],
        'science' => [
            'multiple_choice' => [
                ['text' => 'What is the chemical symbol for water?', 'options' => ['A) H2O', 'B) CO2', 'C) NaCl', 'D) HCl'], 'correct' => 'A', 'marks' => 1, 'explanation' => 'Water is H₂O'],
                ['text' => 'Which organ pumps blood throughout the body?', 'options' => ['A) Liver', 'B) Heart', 'C) Lungs', 'D) Kidney'], 'correct' => 'B', 'marks' => 1, 'explanation' => 'The heart pumps blood'],
            ],
            'true_false' => [
                ['text' => 'Plants perform photosynthesis to make food.', 'correct' => 'True', 'marks' => 1, 'explanation' => 'Photosynthesis is how plants produce food.'],
                ['text' => 'Humans have 46 chromosomes in each cell.', 'correct' => 'True', 'marks' => 1, 'explanation' => 'Humans have 23 pairs of chromosomes.'],
            ],
            'fill_blanks' => [
                ['text' => 'The powerhouse of the cell is the ____.', 'correct' => 'mitochondria', 'marks' => 2, 'explanation' => 'Mitochondria produce energy for the cell.'],
            ],
        ]
    ];
    
    // Determine which pool to use
    $pool = [];
    foreach ($pools as $key => $p) {
        if (strpos($subjectLower, $key) !== false) {
            $pool = $p;
            break;
        }
    }
    
    // If no specific pool, create generic ones
    if (empty($pool)) {
        $pool = [
            'multiple_choice' => [
                ['text' => 'What is the main concept of ' . $topic . '?', 'options' => ['A) Concept 1', 'B) Concept 2', 'C) Concept 3', 'D) Concept 4'], 'correct' => 'A', 'marks' => 2, 'explanation' => 'Understanding ' . $topic . ' is fundamental.'],
            ],
            'true_false' => [
                ['text' => ucfirst($topic) . ' is important in ' . $subject . '.', 'correct' => 'True', 'marks' => 1, 'explanation' => 'This topic is indeed important.'],
            ],
            'fill_blanks' => [
                ['text' => 'The key aspect of ' . $topic . ' is ____.', 'correct' => 'Understanding', 'marks' => 2, 'explanation' => 'Understanding is crucial for this topic.'],
            ],
            'short_answer' => [
                ['text' => 'Why is ' . $topic . ' important in ' . $subject . '?', 'correct' => 'It provides foundational knowledge for understanding ' . $subject . '.', 'marks' => 3, 'explanation' => 'This topic is fundamental to the subject.'],
            ],
            'structured' => [
                ['text' => 'Explain ' . $topic . ' and its applications.', 'parts' => [['part' => 'a', 'text' => 'Define ' . $topic, 'marks' => 2], ['part' => 'b', 'text' => 'Give examples of its applications', 'marks' => 3]], 'correct' => 'Detailed explanation of ' . $topic, 'marks' => 5, 'explanation' => 'This requires comprehensive understanding.'],
            ],
        ];
    }
    
    // Determine which question type to use
    $typeMap = [
        'True or False' => 'true_false',
        'Multiple Choice' => 'multiple_choice',
        'Fill in the Blanks' => 'fill_blanks',
        'Short Answer' => 'short_answer',
        'Structured Questions' => 'structured',
        'Mixed Paper' => 'multiple_choice',
        'Standard Examination Paper' => 'mixed',
        'Mock Examination' => 'mixed',
        'Past Paper Style' => 'mixed'
    ];
    
    $poolKey = $typeMap[$questionType] ?? 'multiple_choice';
    
    // For mixed papers, combine different types
    if ($questionType === 'Mixed Paper' || $questionType === 'Standard Examination Paper' || 
        $questionType === 'Mock Examination' || $questionType === 'Past Paper Style') {
        $allQuestions = [];
        $types = ['multiple_choice', 'true_false', 'fill_blanks', 'short_answer'];
        $perType = max(1, floor($numQuestions / count($types)));
        $remaining = $numQuestions;
        
        foreach ($types as $type) {
            if (isset($pool[$type]) && !empty($pool[$type])) {
                $typePool = $pool[$type];
                shuffle($typePool);
                $take = min($perType, $remaining, count($typePool));
                for ($i = 0; $i < $take; $i++) {
                    $q = $typePool[$i];
                    $q['type'] = str_replace('_', ' ', ucfirst($type));
                    $allQuestions[] = $q;
                }
                $remaining -= $take;
            }
        }
        
        // If we still need more questions
        if ($remaining > 0 && isset($pool['multiple_choice'])) {
            $poolMC = $pool['multiple_choice'];
            shuffle($poolMC);
            for ($i = 0; $i < min($remaining, count($poolMC)); $i++) {
                $q = $poolMC[$i];
                $q['type'] = 'Multiple Choice';
                $allQuestions[] = $q;
            }
        }
        
        shuffle($allQuestions);
        $selected = array_slice($allQuestions, 0, $numQuestions);
    } else {
        // Single question type
        $typePool = $pool[$poolKey] ?? $pool['multiple_choice'];
        shuffle($typePool);
        $selected = array_slice($typePool, 0, min($numQuestions, count($typePool)));
    }
    
    // Ensure we have enough questions
    while (count($selected) < $numQuestions) {
        $selected[] = [
            'text' => 'Question ' . (count($selected) + 1) . ' about ' . $topic . ' in ' . $subject,
            'marks' => 2,
            'type' => $questionType,
            'correct' => 'Model answer',
            'explanation' => 'This is a sample question for ' . $topic
        ];
    }
    
    // Format questions with numbers and ensure all fields exist
    foreach ($selected as $index => $q) {
        $q['number'] = $index + 1;
        if (!isset($q['type'])) {
            $q['type'] = $questionType;
        }
        if (!isset($q['marks'])) {
            $q['marks'] = 2;
        }
        if (!isset($q['explanation'])) {
            $q['explanation'] = 'Answer explanation for question ' . $q['number'];
        }
        if (!isset($q['correct'])) {
            $q['correct'] = 'Model answer for question ' . $q['number'];
        }
        
        // For True/False, ensure correct is properly formatted
        if ($q['type'] === 'True or False' && !in_array($q['correct'], ['True', 'False'])) {
            $q['correct'] = $index % 2 == 0 ? 'True' : 'False';
        }
        
        $questions[] = $q;
    }
    
    return $questions;
}
?>