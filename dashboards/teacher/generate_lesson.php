<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

session_start();

require_once __DIR__ . "/../includes/config.php";

header('Content-Type: application/json');

/* ============================================
   SECURITY CHECK
============================================ */
if(!isset($_SESSION['user_id'])){
    echo json_encode([
        'success' => false,
        'message' => 'Please login first'
    ]);
    exit();
}

/* ============================================
   GET JSON DATA
============================================ */
$data = json_decode(file_get_contents("php://input"), true);

if(!$data){
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request data'
    ]);
    exit();
}

/* ============================================
   INPUTS
============================================ */
$topic = trim($data['topic'] ?? '');
$grade = trim($data['grade'] ?? 'Grade 7');
$duration = trim($data['duration'] ?? '45 minutes');
$type = trim($data['type'] ?? 'lesson_plan');
$instructions = trim($data['instructions'] ?? '');

/* ============================================
   VALIDATION
============================================ */
if(empty($topic)){
    echo json_encode([
        'success' => false,
        'message' => 'Topic is required'
    ]);
    exit();
}

/* ============================================
   API CONFIGURATION
============================================ */
// Make sure this constant is DEFINED in your config.php
// define("DEEPSEEK_API_KEY", "your-actual-api-key-here");

if(!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)){
    echo json_encode([
        'success' => false,
        'message' => 'DeepSeek API key missing in config.php'
    ]);
    exit();
}

$apiKey = DEEPSEEK_API_KEY;

/* ============================================
   API ENDPOINT
============================================ */
$url = "https://api.deepseek.com/chat/completions";

/* ============================================
   PROMPT GENERATOR
============================================ */
function generatePrompt($topic, $grade, $duration, $type, $instructions){
    switch($type){
        case "full_notes":
            $task = "Create FULL detailed teaching notes. Include: Definitions, Explanations, Examples, Activities, Exercises, Summary, Assessment questions";
            break;
        case "exam_questions":
            $task = "Create a COMPLETE examination paper. Include: Multiple choice questions, Short answer questions, Essay questions, Answer key";
            break;
        case "marking_scheme":
            $task = "Create a detailed MARKING SCHEME. Include: Correct answers, Mark allocation, Rubrics, Examiner notes";
            break;
        case "student_summary":
            $task = "Create simplified STUDENT REVISION NOTES. Include: Key points, Short summaries, Memory aids, Revision questions";
            break;
        case "ppt_outline":
            $task = "Create POWERPOINT PRESENTATION OUTLINE. Include: Slide titles, Bullet points, Teacher notes, Suggested images";
            break;
        default:
            $task = "Create a PROFESSIONAL LESSON PLAN. Include: 1. Lesson objectives, 2. Introduction, 3. Main activities, 4. Teaching methodology, 5. Learning materials, 6. Assessment, 7. Homework, 8. Reflection";
    }

    $prompt = "
$task

Topic: $topic
Grade Level: $grade
Duration: $duration
Additional Instructions: $instructions

IMPORTANT:
- Make content realistic
- Make it classroom-ready
- Use proper headings
- Use bullet points
- Make explanations detailed
- Avoid placeholders
";

    return $prompt;
}

$prompt = generatePrompt($topic, $grade, $duration, $type, $instructions);

/* ============================================
   API REQUEST DATA
============================================ */
$postData = [
    "model" => "deepseek-chat",
    "messages" => [
        [
            "role" => "system",
            "content" => "You are an expert educational AI assistant. You create: Lesson plans, Notes, Exams, Marking schemes, Classroom activities, Student summaries. Always generate REAL classroom-ready content."
        ],
        [
            "role" => "user",
            "content" => $prompt
        ]
    ],
    "temperature" => 0.7,
    "max_tokens" => 4000
];

/* ============================================
   CURL REQUEST
============================================ */
$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Content-Type: application/json",
    "Authorization: Bearer " . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
curl_setopt($ch, CURLOPT_TIMEOUT, 60);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);

/* ============================================
   EXECUTE REQUEST
============================================ */
$response = curl_exec($ch);
$curlError = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if($curlError){
    echo json_encode([
        'success' => false,
        'message' => 'cURL Error: ' . $curlError
    ]);
    exit();
}

if($httpCode !== 200){
    echo json_encode([
        'success' => false,
        'message' => "API Error (HTTP $httpCode)",
        'response' => $response
    ]);
    exit();
}

$result = json_decode($response, true);
$reply = $result['choices'][0]['message']['content'] ?? '';

if(empty($reply)){
    echo json_encode([
        'success' => false,
        'message' => 'No content generated'
    ]);
    exit();
}

/* ============================================
   SAVE TO DATABASE (Check if $conn exists)
============================================ */
if(isset($conn) && $conn){
    try{
        $conn->query("
            CREATE TABLE IF NOT EXISTS lesson_plans (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                topic VARCHAR(255),
                grade VARCHAR(100),
                duration VARCHAR(100),
                type VARCHAR(100),
                lesson_content LONGTEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $stmt = $conn->prepare("
            INSERT INTO lesson_plans (user_id, topic, grade, duration, type, lesson_content)
            VALUES (?, ?, ?, ?, ?, ?)
        ");

        $stmt->bind_param("isssss", $_SESSION['user_id'], $topic, $grade, $duration, $type, $reply);
        
        if(!$stmt->execute()){
            error_log("Database insert error: " . $stmt->error);
        }
        
        $stmt->close();
    } catch(Exception $e){
        error_log("Database error: " . $e->getMessage());
    }
}

/* ============================================
   SUCCESS RESPONSE
============================================ */
echo json_encode([
    'success' => true,
    'reply' => $reply
]);
?>