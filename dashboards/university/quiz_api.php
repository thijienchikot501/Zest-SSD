<?php
// ============================================
// UNIVERSITY QUIZ API - Same pattern as chat_api.php
// ============================================

session_start();
require_once __DIR__ . '/../../config/config.php';

header('Content-Type: application/json');

// Check authentication
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit();
}

// Check if user is university level
if(!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'university'){
    echo json_encode(['success' => false, 'error' => 'Access denied']);
    exit();
}

$data = json_decode(file_get_contents("php://input"), true);
$topic = trim($data['topic'] ?? '');
$numQuestions = (int)($data['numQuestions'] ?? 5);
$difficulty = trim($data['difficulty'] ?? 'Intermediate');
$bloomLevel = trim($data['bloomLevel'] ?? 'all');
$level = trim($data['level'] ?? 'university');

if(empty($topic)){
    echo json_encode(['success' => false, 'error' => 'Topic is required']);
    exit();
}

if($numQuestions < 1) $numQuestions = 3;
if($numQuestions > 20) $numQuestions = 20;

// Get user info for personalized response
$user_name = $_SESSION['fullname'] ?? $_SESSION['full_name'] ?? 'University Student';

// Check API key - same pattern as chat_api.php
if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
    $mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'Add API key for AI-generated quizzes']);
    exit();
}

$apiKey = DEEPSEEK_API_KEY;
$prompt = generateUniversityQuizPrompt($topic, $numQuestions, $difficulty, $bloomLevel, $user_name);

$ch = curl_init('https://api.deepseek.com/chat/completions');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json',
    'Authorization: Bearer ' . $apiKey
]);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
    'model' => 'deepseek-chat',
    'messages' => [
        ['role' => 'system', 'content' => 'You are a university professor creating academic assessments. Generate only valid JSON. No other text or markdown.'],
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

if ($httpCode !== 200) {
    $mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'API connection issue - using demo quiz']);
    exit();
}

$result = json_decode($response, true);
$aiResponse = $result['choices'][0]['message']['content'] ?? '';

if (empty($aiResponse)) {
    $mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'Using demo quiz - Empty API response']);
    exit();
}

// Clean the response (remove markdown code blocks)
$aiResponse = preg_replace('/```json\s*|\s*```/', '', $aiResponse);
$aiResponse = trim($aiResponse);

// Extract JSON array
preg_match('/\[[\s\S]*\]/', $aiResponse, $matches);
if(!isset($matches[0])){
    $mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'Using demo quiz - Could not parse JSON']);
    exit();
}

$quizData = json_decode($matches[0], true);
if(!is_array($quizData) || empty($quizData)){
    $mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
    echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'Using demo quiz - Invalid quiz data']);
    exit();
}

// Validate and format quiz data
$validated = [];
foreach($quizData as $q){
    if(isset($q['question']) && isset($q['options']) && isset($q['correct'])){
        $validated[] = [
            'question' => trim($q['question']),
            'options' => array_slice($q['options'], 0, 4),
            'correct' => strtoupper(trim($q['correct'])),
            'explanation' => trim($q['explanation'] ?? 'Correct answer!'),
            'bloomLevel' => $q['bloomLevel'] ?? 'Analyze'
        ];
        if(count($validated) >= $numQuestions) break;
    }
}

if(!empty($validated)){
    echo json_encode(['success' => true, 'quiz' => $validated]);
    exit();
}

// Final fallback
$mockQuiz = generateUniversityMockQuiz($topic, $numQuestions, $difficulty);
echo json_encode(['success' => true, 'quiz' => $mockQuiz, 'note' => 'Using demo quiz - Fallback']);

// ============================================
// PROMPT GENERATORS
// ============================================
function generateUniversityQuizPrompt($topic, $numQuestions, $difficulty, $bloomLevel, $user_name) {
    $bloomInstruction = "";
    if ($bloomLevel !== 'all') {
        $bloomInstruction = " Focus particularly on questions at the $bloomLevel level of Bloom's Taxonomy.";
    }
    
    return "You are a university professor creating a $difficulty level quiz for a $topic course at university level for student $user_name.$bloomInstruction

Generate $numQuestions multiple-choice questions. For each question, provide:
1. The question text (academic, thought-provoking, requiring critical thinking)
2. 4 options (A, B, C, D) - one correct, three plausible distractors
3. The correct answer (letter)
4. A detailed academic explanation of why the answer is correct
5. The Bloom's Taxonomy level (Remember, Understand, Apply, Analyze, Evaluate, Create)

Format your response as a valid JSON array:
[
    {
        \"question\": \"What is the fundamental principle of...?\",
        \"options\": [\"Option A\", \"Option B\", \"Option C\", \"Option D\"],
        \"correct\": \"B\",
        \"explanation\": \"Detailed academic explanation...\",
        \"bloomLevel\": \"Analyze\"
    }
]

Ensure questions are rigorous, require critical thinking, and are appropriate for $difficulty level university students studying $topic.";
}

// ============================================
// MOCK QUIZ GENERATOR
// ============================================
function generateUniversityMockQuiz($topic, $numQuestions, $difficulty) {
    $topicLower = strtolower($topic);
    $quiz = [];
    
    // Research Methods quiz
    if(strpos($topicLower, 'research') !== false || strpos($topicLower, 'methodology') !== false){
        $baseQuiz = [
            ["question" => "What is the primary distinction between quantitative and qualitative research methodologies?", "options" => ["Quantitative uses numbers, qualitative uses words", "Quantitative is easier than qualitative", "Qualitative is more scientific than quantitative", "There is no meaningful difference"], "correct" => "A", "explanation" => "Quantitative research deals with numerical data and statistical analysis, while qualitative research focuses on non-numerical data such as words, meanings, and interpretations.", "bloomLevel" => "Understand"],
            ["question" => "Which research design would be most appropriate for studying causal relationships between variables?", "options" => ["Case study", "Correlational study", "Experimental design", "Phenomenology"], "correct" => "C", "explanation" => "Experimental design, particularly randomized controlled trials, is the gold standard for establishing causal relationships because it controls for confounding variables.", "bloomLevel" => "Apply"],
            ["question" => "What is triangulation in research methodology?", "options" => ["A mathematical technique", "Using multiple methods to validate findings", "A type of statistical test", "A sampling strategy"], "correct" => "B", "explanation" => "Triangulation involves using multiple data sources, methods, investigators, or theories to cross-validate research findings and enhance credibility.", "bloomLevel" => "Remember"]
        ];
        $quiz = array_slice($baseQuiz, 0, $numQuestions);
    }
    // Critical Thinking quiz
    elseif(strpos($topicLower, 'critical') !== false || strpos($topicLower, 'thinking') !== false){
        $baseQuiz = [
            ["question" => "Which of the following best defines critical thinking?", "options" => ["Accepting information at face value", "Analyzing and evaluating information objectively", "Memorizing facts quickly", "Following instructions without question"], "correct" => "B", "explanation" => "Critical thinking involves actively analyzing, synthesizing, and evaluating information to form well-reasoned judgments.", "bloomLevel" => "Remember"],
            ["question" => "What is a logical fallacy?", "options" => ["A valid argument", "An error in reasoning that weakens an argument", "A type of evidence", "A research method"], "correct" => "B", "explanation" => "A logical fallacy is a flaw in reasoning that makes an argument invalid, unsound, or misleading.", "bloomLevel" => "Understand"]
        ];
        $quiz = array_slice($baseQuiz, 0, $numQuestions);
    }
    // Generic university quiz
    else {
        for($i = 1; $i <= $numQuestions; $i++){
            $quiz[] = [
                "question" => "What is a fundamental concept in " . ucfirst($topic) . " that all university students should understand?",
                "options" => ["Theoretical foundations and principles", "Historical development of the field", "Practical applications in real-world contexts", "All of the above"],
                "correct" => "D",
                "explanation" => "A comprehensive understanding of any academic discipline requires knowledge of theoretical foundations, historical context, and practical applications.",
                "bloomLevel" => "Analyze"
            ];
        }
    }
    
    // Ensure we have exactly $numQuestions
    while(count($quiz) < $numQuestions){
        $quiz[] = [
            "question" => "Why is " . ucfirst($topic) . " important for university-level education?",
            "options" => ["It develops critical thinking skills", "It provides foundational knowledge", "It prepares students for advanced study", "All of the above"],
            "correct" => "D",
            "explanation" => ucfirst($topic) . " contributes to intellectual development, critical thinking, and preparation for specialized study.",
            "bloomLevel" => "Evaluate"
        ];
    }
    
    return array_slice($quiz, 0, $numQuestions);
}
?>