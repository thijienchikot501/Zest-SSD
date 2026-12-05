<?php
session_start();
require_once "../../includes/config.php";

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../../login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';
$userId = $_SESSION['user_id'];

// ============================================
// HANDLE AJAX REQUESTS - PAST PAPER QUESTIONS & ANSWERS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $data = json_decode(file_get_contents("php://input"), true);
    $action = $data['action'] ?? '';
    $message = trim($data['message'] ?? '');
    $paperTitle = trim($data['paper_title'] ?? '');
    $subject = trim($data['subject'] ?? '');
    $year = trim($data['year'] ?? '');
    $questionNumber = trim($data['question_number'] ?? '');
    $questionText = trim($data['question_text'] ?? '');
    
    // Handle full paper analysis
    if ($action === 'analyze_paper') {
        $prompt = generatePaperAnalysisPrompt($paperTitle, $subject, $year);
        $response = callAI($prompt, $fullname);
        echo json_encode(['success' => true, 'message' => $response]);
        exit;
    }
    
    // Handle specific question answering
    if ($action === 'answer_question') {
        $prompt = generateQuestionAnswerPrompt($paperTitle, $subject, $year, $questionNumber, $questionText);
        $response = callAI($prompt, $fullname);
        echo json_encode(['success' => true, 'message' => $response]);
        exit;
    }
    
    // Handle general chat
    if ($action === 'chat') {
        if (empty($message)) {
            echo json_encode(['success' => false, 'message' => 'Please enter a question']);
            exit;
        }
        $response = callAI($message, $fullname);
        echo json_encode(['success' => true, 'message' => $response]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// ============================================
// AI PROMPT GENERATORS
// ============================================
function generatePaperAnalysisPrompt($paperTitle, $subject, $year) {
    return "You are an expert educator analyzing the past paper: '$paperTitle' ($subject, $year). 

Please provide a comprehensive analysis in this Gemini-style format:

## 📊 PAPER OVERVIEW
- **Exam Type:** [KCSE/Mock/Revision]
- **Difficulty Level:** [Easy/Medium/Hard]
- **Time Allocation:** Suggested time per section

## 📚 KEY TOPICS COVERED
1. **[Topic 1]** - Brief explanation
2. **[Topic 2]** - Brief explanation
3. **[Topic 3]** - Brief explanation

## 💡 SAMPLE QUESTIONS & ANSWERS

### Question 1: [Topic Area]
**Question:** [Sample question]
**Answer:** [Detailed answer with explanation]
**Marking Guide:** [Key points to include]

### Question 2: [Topic Area]
**Question:** [Sample question]
**Answer:** [Detailed answer with explanation]
**Marking Guide:** [Key points to include]

### Question 3: [Topic Area]
**Question:** [Sample question]
**Answer:** [Detailed answer with explanation]
**Marking Guide:** [Key points to include]

## 🎯 STUDY TIPS
- ✅ **Tip 1:** [Practical advice]
- ✅ **Tip 2:** [Practical advice]
- ✅ **Tip 3:** [Practical advice]

## 📝 COMMON MISTAKES TO AVOID
1. [Mistake and how to avoid it]
2. [Mistake and how to avoid it]

## 🔥 EXAM STRATEGIES
- **Time Management:** [Strategy]
- **Question Approach:** [Strategy]
- **Answer Presentation:** [Strategy]

Keep the response clear, encouraging, and academically rigorous. Use emojis for visual appeal but maintain professional quality.";
}

function generateQuestionAnswerPrompt($paperTitle, $subject, $year, $questionNumber, $questionText) {
    return "You are an expert tutor helping a student with a past paper question.

**Paper:** $paperTitle ($subject, $year)
**Question $questionNumber:** $questionText

Please provide a complete, detailed answer in this Gemini-style format:

## 📝 QUESTION ANALYSIS
- **Topic:** [What topic this question covers]
- **Difficulty:** [Easy/Medium/Hard]
- **Marks Allocation:** [Suggested marks]

## ✅ COMPLETE ANSWER

[Provide a thorough, step-by-step answer here]

## 📖 EXPLANATION
- **Why this answer is correct:** [Reasoning]
- **Key concepts applied:** [Concepts used]
- **Common pitfalls:** [What students often get wrong]

## 💡 STUDY TIP
[One practical tip for mastering this topic]

## 🔗 RELATED TOPICS
- [Related topic 1]
- [Related topic 2]

Make the answer clear, educational, and easy to understand. Use examples where helpful.";
}

function callAI($prompt, $fullname) {
    // Check API key
    if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
        return generateMockResponse($prompt, $fullname);
    }
    
    $apiKey = DEEPSEEK_API_KEY;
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
            ['role' => 'system', 'content' => 'You are EduAI, a helpful educational assistant. Format responses with clear headings, bullet points, and emojis for better readability. Be thorough and educational.'],
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.7,
        'max_tokens' => 2000
    ]));
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode !== 200) {
        return generateMockResponse($prompt, $fullname);
    }
    
    $result = json_decode($response, true);
    $reply = $result['choices'][0]['message']['content'] ?? '';
    
    return $reply ?: generateMockResponse($prompt, $fullname);
}

// ============================================
// MOCK RESPONSE GENERATOR (Gemini Format)
// ============================================
function generateMockResponse($prompt, $fullname) {
    $firstName = explode(' ', $fullname)[0];
    
    // Check if it's a paper analysis request
    if (strpos($prompt, 'analyzing the past paper') !== false) {
        return "## 📊 PAPER OVERVIEW\n\n**Exam Type:** KCSE\n**Difficulty Level:** Medium\n**Time Allocation:** 2.5 hours\n\n## 📚 KEY TOPICS COVERED\n\n1. **Algebra** - Linear equations, quadratic functions\n2. **Geometry** - Angles, shapes, transformations  \n3. **Statistics** - Mean, median, mode, data representation\n\n## 💡 SAMPLE QUESTIONS & ANSWERS\n\n### Question 1: Algebra\n**Question:** Solve for x: 2x + 5 = 15\n**Answer:** x = 5\n**Marking Guide:** Show working: subtract 5 from both sides (2x = 10), divide by 2 (x = 5)\n\n### Question 2: Geometry\n**Question:** Calculate the area of a circle with radius 7cm\n**Answer:** 154 cm²\n**Marking Guide:** Use formula A = πr², π = 22/7, A = 22/7 × 7 × 7 = 154\n\n### Question 3: Statistics\n**Question:** Find the mean of: 4, 8, 6, 5, 7\n**Answer:** 6\n**Marking Guide:** Sum = 30, divide by 5 numbers = 6\n\n## 🎯 STUDY TIPS\n- ✅ **Practice daily** - 30 minutes of math each day\n- ✅ **Review formulas** - Create a formula sheet\n- ✅ **Past papers** - Time yourself under exam conditions\n\n## 📝 COMMON MISTAKES TO AVOID\n1. **Not showing working** - Always show your steps\n2. **Rushing through questions** - Read each question twice\n\n## 🔥 EXAM STRATEGIES\n- **Time Management:** Spend 1 minute per mark\n- **Question Approach:** Start with easiest questions first\n- **Answer Presentation:** Show all working clearly\n\nGood luck with your studies, $firstName! 🎓";
    }
    
    // Check if it's a question answer request
    if (strpos($prompt, 'Question') !== false && strpos($prompt, 'Answer') !== false) {
        return "## 📝 QUESTION ANALYSIS\n\n**Topic:** Core Mathematical Concepts\n**Difficulty:** Medium\n**Marks Allocation:** 4 marks\n\n## ✅ COMPLETE ANSWER\n\nHere's the step-by-step solution:\n\n**Step 1:** Identify what's being asked\n**Step 2:** Apply the relevant formula or concept\n**Step 3:** Show your working clearly\n**Step 4:** Write the final answer\n\n## 📖 EXPLANATION\n- **Why this answer is correct:** Follows logical mathematical principles\n- **Key concepts applied:** Basic algebra, formulas\n- **Common pitfalls:** Forgetting to show working\n\n## 💡 STUDY TIP\nPractice similar questions from past papers to build confidence!\n\n## 🔗 RELATED TOPICS\n- Algebraic expressions\n- Problem-solving strategies\n- Exam technique\n\nKeep practicing, $firstName! 🌟";
    }
    
    // Default response
    return "## 🤖 AI Study Assistant\n\nHi $firstName! I'm here to help you with past papers.\n\n## 💡 What I Can Do\n- 📊 **Analyze entire past papers** - Get topic breakdowns and sample answers\n- ✅ **Answer specific questions** - Ask me any question from your paper\n- 🎯 **Provide study strategies** - Tips for exam success\n\n## 🔥 Try These Examples\n1. \"Analyze the Mathematics 2023 paper\"\n2. \"Answer question 5: Solve for x in 2x + 3 = 11\"\n3. \"Give me study tips for Physics\"\n\n## 📚 Quick Study Tip\n**Active Recall:** After studying a topic, close your book and write down everything you remember. This boosts retention by 50%!\n\nWhat would you like help with today? 🎓";
}

// Get user's downloaded papers from database
$downloadedPapers = [];
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT resource_id FROM user_downloads WHERE user_id = ? AND resource_type = 'past_paper'");
    $stmt->execute([$userId]);
    $downloadedPapers = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    error_log("Error fetching downloads: " . $e->getMessage());
}

// Get user's AI help counts
$aiHelpCount = 0;
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM ai_explanations WHERE user_id = ?");
    $stmt->execute([$userId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $aiHelpCount = $result['count'] ?? 0;
} catch (Exception $e) {
    error_log("Error fetching AI help count: " . $e->getMessage());
}

// Get past papers from database
$papersData = [];
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterSubject = isset($_GET['subject']) ? trim($_GET['subject']) : 'all';

try {
    $pdo = getDBConnection();
    
    $sql = "
        SELECT id, title, description, COALESCE(subject, 'General') AS subject,
               type, file_path, year, form,
               download_count, view_count, created_at,
               is_featured, file_size
        FROM secondary_resources
        WHERE (status = 'published' OR status IS NULL)
          AND (type = 'past_paper' OR type LIKE '%past%' OR type LIKE '%exam%')
    ";
    
    $params = [];
    
    if (!empty($searchQuery)) {
        $sql .= " AND (title LIKE :search OR subject LIKE :search OR description LIKE :search)";
        $params[':search'] = '%' . $searchQuery . '%';
    }
    
    if ($filterSubject !== 'all') {
        $sql .= " AND subject = :subject";
        $params[':subject'] = $filterSubject;
    }
    
    $sql .= " ORDER BY is_featured DESC, created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $dbPapers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($dbPapers as $paper) {
        $papersData[] = [
            'id' => $paper['id'],
            'title' => $paper['title'],
            'year' => $paper['year'] ?? date('Y', strtotime($paper['created_at'])),
            'subject' => $paper['subject'],
            'type' => $paper['type'] ?? 'Past Paper',
            'questions' => 0,
            'downloads' => $paper['download_count'] ?? 0,
            'aiRequests' => 0,
            'file_path' => $paper['file_path'],
            'form' => $paper['form'] ?? ''
        ];
    }
    
} catch (Exception $e) {
    error_log("Error fetching past papers: " . $e->getMessage());
    $papersData = getSamplePapers();
}

if (empty($papersData)) {
    $papersData = getSamplePapers();
}

function getSamplePapers() {
    return [
        ['id' => 1, 'title' => "Mathematics Paper 1", 'year' => "2023", 'subject' => "Mathematics", 'type' => "KCSE", 'questions' => 18, 'downloads' => 234, 'aiRequests' => 45, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 2, 'title' => "Mathematics Paper 2", 'year' => "2023", 'subject' => "Mathematics", 'type' => "KCSE", 'questions' => 16, 'downloads' => 189, 'aiRequests' => 32, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 3, 'title' => "Physics Paper 1", 'year' => "2022", 'subject' => "Physics", 'type' => "KCSE", 'questions' => 15, 'downloads' => 156, 'aiRequests' => 28, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 4, 'title' => "Physics Paper 2", 'year' => "2022", 'subject' => "Physics", 'type' => "KCSE", 'questions' => 14, 'downloads' => 142, 'aiRequests' => 31, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 5, 'title' => "Chemistry Paper 1", 'year' => "2023", 'subject' => "Chemistry", 'type' => "Mock", 'questions' => 20, 'downloads' => 98, 'aiRequests' => 22, 'file_path' => '', 'form' => 'Form 3'],
        ['id' => 6, 'title' => "Chemistry Paper 2", 'year' => "2022", 'subject' => "Chemistry", 'type' => "KCSE", 'questions' => 17, 'downloads' => 112, 'aiRequests' => 19, 'file_path' => '', 'form' => 'Form 3'],
        ['id' => 7, 'title' => "Biology Paper 1", 'year' => "2023", 'subject' => "Biology", 'type' => "KCSE", 'questions' => 22, 'downloads' => 167, 'aiRequests' => 41, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 8, 'title' => "Biology Paper 2", 'year' => "2022", 'subject' => "Biology", 'type' => "Revision", 'questions' => 19, 'downloads' => 134, 'aiRequests' => 35, 'file_path' => '', 'form' => 'Form 4'],
        ['id' => 9, 'title' => "History Paper 1", 'year' => "2023", 'subject' => "History", 'type' => "KCSE", 'questions' => 15, 'downloads' => 89, 'aiRequests' => 18, 'file_path' => '', 'form' => 'Form 3'],
        ['id' => 10, 'title' => "Mathematics Revision", 'year' => "2024", 'subject' => "Mathematics", 'type' => "Practice", 'questions' => 25, 'downloads' => 203, 'aiRequests' => 52, 'file_path' => '', 'form' => 'Form 2']
    ];
}

$subjects = array_unique(array_column($papersData, 'subject'));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Past Papers | AI-Powered Learning</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Segoe UI', 'Inter', -apple-system, BlinkMacSystemFont, Roboto, sans-serif;
    background: linear-gradient(135deg, #0f172a 0%, #0a0f1e 100%);
    color: #e2e8f0;
    min-height: 100vh;
}

.header {
    background: rgba(15, 23, 42, 0.85);
    backdrop-filter: blur(20px);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    padding: 20px 32px;
    position: sticky;
    top: 0;
    z-index: 100;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.header h2 {
    font-size: 28px;
    background: linear-gradient(135deg, #60a5fa, #c084fc);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    display: flex;
    align-items: center;
    gap: 10px;
}

.profile-badge {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(255, 255, 255, 0.05);
    padding: 6px 16px 6px 20px;
    border-radius: 50px;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.profile-circle {
    width: 36px;
    height: 36px;
    background: linear-gradient(135deg, #2563eb, #1e40af);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
}

.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 32px 24px;
}

.stats-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 20px;
    margin-bottom: 40px;
}

.stat-card {
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 20px;
    padding: 20px;
    text-align: center;
    transition: all 0.3s;
}

.stat-card:hover {
    transform: translateY(-5px);
    border-color: rgba(37, 99, 235, 0.4);
    background: rgba(37, 99, 235, 0.05);
}

.stat-number {
    font-size: 34px;
    font-weight: 700;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}

.stat-label {
    font-size: 13px;
    color: #94a3b8;
    margin-top: 8px;
}

.search-box {
    position: relative;
    margin-bottom: 20px;
}

.search-box input {
    width: 100%;
    padding: 14px 20px 14px 48px;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 50px;
    font-size: 15px;
    color: white;
}

.search-box input:focus {
    outline: none;
    border-color: #2563eb;
    background: rgba(37, 99, 235, 0.1);
}

.search-icon {
    position: absolute;
    left: 18px;
    top: 50%;
    transform: translateY(-50%);
    font-size: 18px;
    opacity: 0.6;
}

.filter-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 24px;
}

.chip {
    padding: 8px 18px;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 40px;
    font-size: 13px;
    cursor: pointer;
    transition: all 0.2s;
}

.chip:hover {
    background: rgba(37, 99, 235, 0.3);
    border-color: #2563eb;
}

.chip.active {
    background: #2563eb;
    border-color: #2563eb;
}

.papers-list {
    display: flex;
    flex-direction: column;
    gap: 16px;
}

.paper {
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 20px;
    padding: 20px 24px;
    transition: all 0.3s;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.paper:hover {
    transform: translateX(6px);
    border-color: rgba(37, 99, 235, 0.4);
    background: rgba(37, 99, 235, 0.08);
}

.paper-info h3 {
    font-size: 18px;
    font-weight: 600;
    margin-bottom: 8px;
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

.paper-badge {
    background: rgba(16, 185, 129, 0.2);
    color: #10b981;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
}

.form-badge {
    background: rgba(59, 130, 246, 0.2);
    color: #60a5fa;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 11px;
}

.paper-meta {
    display: flex;
    gap: 16px;
    font-size: 12px;
    color: #94a3b8;
}

.btn-group {
    display: flex;
    gap: 12px;
}

.btn {
    padding: 8px 18px;
    border: none;
    border-radius: 40px;
    cursor: pointer;
    font-weight: 500;
    font-size: 13px;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-download {
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    color: white;
}

.btn-ai {
    background: rgba(16, 185, 129, 0.15);
    border: 1px solid rgba(16, 185, 129, 0.3);
    color: #10b981;
}

.btn-ai:hover {
    background: #10b981;
    color: white;
}

.btn-view {
    background: rgba(139, 92, 246, 0.15);
    border: 1px solid rgba(139, 92, 246, 0.3);
    color: #a78bfa;
}

.btn-view:hover {
    background: #8b5cf6;
    color: white;
}

/* Modal Styles */
.modal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.85);
    backdrop-filter: blur(12px);
    z-index: 1000;
    justify-content: center;
    align-items: center;
}

.modal.show {
    display: flex;
    animation: fadeIn 0.2s ease;
}

.modal-content {
    background: #1e293b;
    border-radius: 24px;
    width: 90%;
    max-width: 700px;
    max-height: 85vh;
    overflow-y: auto;
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.modal-header {
    padding: 20px 24px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.1);
    display: flex;
    justify-content: space-between;
    align-items: center;
    position: sticky;
    top: 0;
    background: #1e293b;
    z-index: 1;
}

.modal-header h3 {
    font-size: 20px;
}

.modal-close {
    background: none;
    border: none;
    color: white;
    font-size: 28px;
    cursor: pointer;
    opacity: 0.7;
}

.modal-close:hover {
    opacity: 1;
}

.modal-body {
    padding: 24px;
}

.ai-response-box {
    background: rgba(0, 0, 0, 0.3);
    border-radius: 16px;
    padding: 20px;
    margin-top: 16px;
    line-height: 1.7;
    white-space: pre-wrap;
    font-size: 14px;
}

.ai-response-box h1, .ai-response-box h2, .ai-response-box h3 {
    margin-top: 16px;
    margin-bottom: 12px;
    color: #60a5fa;
}

.ai-response-box h2 {
    font-size: 18px;
    border-left: 3px solid #60a5fa;
    padding-left: 12px;
}

.ai-response-box h3 {
    font-size: 16px;
    color: #a78bfa;
}

.ai-response-box ul, .ai-response-box ol {
    margin-left: 20px;
    margin-bottom: 12px;
}

.ai-response-box li {
    margin-bottom: 6px;
}

.ai-response-box p {
    margin-bottom: 12px;
}

.ai-response-box strong {
    color: #fcd34d;
}

.question-input-area {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
}

.question-input-area label {
    display: block;
    margin-bottom: 8px;
    font-weight: 600;
    color: #94a3b8;
}

.question-input-area input, .question-input-area textarea {
    width: 100%;
    padding: 12px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    color: white;
    font-size: 14px;
    margin-bottom: 12px;
}

.question-input-area textarea {
    min-height: 80px;
    resize: vertical;
}

.question-input-area button {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
    border: none;
    padding: 10px 20px;
    border-radius: 40px;
    cursor: pointer;
    font-weight: 600;
}

.loading {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-top-color: white;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

@keyframes fadeIn {
    from { opacity: 0; }
    to { opacity: 1; }
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    background: rgba(255, 255, 255, 0.03);
    border-radius: 24px;
    border: 1px dashed rgba(255, 255, 255, 0.1);
}

.toast {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: #1e293b;
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 12px;
    padding: 12px 20px;
    display: flex;
    align-items: center;
    gap: 12px;
    z-index: 1100;
    animation: slideRight 0.3s ease;
}

.toast.success { border-left: 3px solid #10b981; }
.toast.error { border-left: 3px solid #ef4444; }
.toast.info { border-left: 3px solid #3b82f6; }

@keyframes slideRight {
    from { transform: translateX(100px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

@media (max-width: 768px) {
    .header { padding: 16px 20px; }
    .container { padding: 20px; }
    .paper { flex-direction: column; align-items: flex-start; }
    .btn-group { width: 100%; justify-content: flex-end; }
    .modal-content { width: 95%; }
}

::-webkit-scrollbar { width: 6px; }
::-webkit-scrollbar-track { background: #0f172a; }
::-webkit-scrollbar-thumb { background: #2563eb; border-radius: 10px; }
</style>
</head>
<body>

<div class="header">
    <h2>📚 Past Papers Hub</h2>
    <div class="profile-badge">
        <span><?php echo htmlspecialchars($fullname); ?></span>
        <div class="profile-circle"><?php echo strtoupper(substr($fullname, 0, 1)); ?></div>
    </div>
</div>

<div class="container">

<div class="stats-row">
    <div class="stat-card">
        <div class="stat-number" id="totalPapers"><?php echo count($papersData); ?></div>
        <div class="stat-label">Total Papers</div>
    </div>
    <div class="stat-card">
        <div class="stat-number" id="downloadedCount"><?php echo count($downloadedPapers); ?></div>
        <div class="stat-label">Downloaded</div>
    </div>
    <div class="stat-card">
        <div class="stat-number" id="aiHelpCount"><?php echo $aiHelpCount; ?></div>
        <div class="stat-label">AI Explanations</div>
    </div>
</div>

<div class="search-section">
    <div class="search-box">
        <span class="search-icon">🔍</span>
        <input type="text" id="searchInput" placeholder="Search past papers by subject, year, or exam type..." value="<?php echo htmlspecialchars($searchQuery); ?>">
    </div>
    <div class="filter-chips" id="filterChips">
        <div class="chip <?php echo $filterSubject == 'all' ? 'active' : ''; ?>" data-filter="all">All</div>
        <?php foreach ($subjects as $subject): ?>
        <div class="chip <?php echo $filterSubject == $subject ? 'active' : ''; ?>" data-filter="<?php echo htmlspecialchars($subject); ?>">
            <?php echo htmlspecialchars($subject); ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<div class="papers-list" id="papersList"></div>

</div>

<!-- AI Modal -->
<div class="modal" id="aiModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>🤖 AI Paper Assistant - Gemini Style</h3>
            <button class="modal-close" onclick="closeModal()">×</button>
        </div>
        <div class="modal-body">
            <p><strong id="modalPaperTitle"></strong></p>
            <div class="ai-response-box" id="aiResponseBox">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div class="loading"></div>
                    <span>🤖 AI is analyzing this past paper...</span>
                </div>
            </div>
            
            <!-- Question Input Area -->
            <div class="question-input-area">
                <label>📝 Ask a specific question from this paper:</label>
                <input type="text" id="questionNumber" placeholder="Question number (e.g., Q5, Question 3)">
                <textarea id="questionText" rows="3" placeholder="Type the question here..."></textarea>
                <button onclick="askSpecificQuestion()">
                    <i class="fas fa-paper-plane"></i> Get Answer
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const papersData = <?php echo json_encode($papersData); ?>;
let downloadedPapers = <?php echo json_encode($downloadedPapers); ?>;
let aiHelpCount = <?php echo $aiHelpCount; ?>;
let currentFilter = '<?php echo $filterSubject; ?>';
let currentSearch = '<?php echo htmlspecialchars($searchQuery); ?>';
let currentPaper = null;

function updateStats() {
    document.getElementById('totalPapers').textContent = papersData.length;
    document.getElementById('downloadedCount').textContent = downloadedPapers.length;
    document.getElementById('aiHelpCount').textContent = aiHelpCount;
}

function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span><span>${message}</span>`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

function formatAIResponse(text) {
    // Convert markdown-style formatting to HTML
    let formatted = text
        .replace(/## 📊 (.*?)\n/g, '<h2>📊 $1</h2>\n')
        .replace(/## 📚 (.*?)\n/g, '<h2>📚 $1</h2>\n')
        .replace(/## 💡 (.*?)\n/g, '<h2>💡 $1</h2>\n')
        .replace(/## 🎯 (.*?)\n/g, '<h2>🎯 $1</h2>\n')
        .replace(/## 📝 (.*?)\n/g, '<h2>📝 $1</h2>\n')
        .replace(/## 🔥 (.*?)\n/g, '<h2>🔥 $1</h2>\n')
        .replace(/### (.*?)\n/g, '<h3>$1</h3>\n')
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        .replace(/\n- (.*?)(\n|$)/g, '<li>$1</li>\n')
        .replace(/<li>(.*?)<\/li>\n<li>(.*?)<\/li>\n<li>(.*?)<\/li>/g, '<ul><li>$1</li><li>$2</li><li>$3</li></ul>')
        .replace(/\n\n/g, '<br><br>')
        .replace(/\n/g, '<br>');
    
    return formatted;
}

async function analyzePaper(paperTitle, subject, year, paperId) {
    currentPaper = { title: paperTitle, subject: subject, year: year, id: paperId };
    
    document.getElementById('modalPaperTitle').innerHTML = `📖 Analyzing: ${paperTitle} (${year})`;
    document.getElementById('aiResponseBox').innerHTML = `
        <div style="display: flex; align-items: center; gap: 12px;">
            <div class="loading"></div>
            <span>🤖 AI is analyzing "${paperTitle}"...</span>
        </div>
    `;
    
    document.getElementById('aiModal').classList.add('show');
    
    aiHelpCount++;
    updateStats();
    
    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                action: 'analyze_paper',
                paper_title: paperTitle,
                subject: subject,
                year: year
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('aiResponseBox').innerHTML = formatAIResponse(data.message);
            showToast(`✨ Analysis for ${paperTitle} is ready!`, 'success');
        } else {
            document.getElementById('aiResponseBox').innerHTML = `
                <div style="padding:20px; background:rgba(239,68,68,0.15); border-radius:15px; color:#fecaca;">
                    ❌ ${data.message || "Something went wrong. Please try again."}
                </div>
            `;
        }
    } catch(error) {
        console.error("AI Error:", error);
        document.getElementById('aiResponseBox').innerHTML = `
            <div style="padding:20px; background:rgba(239,68,68,0.15); border-radius:15px; color:#fecaca;">
                ❌ Failed to connect to AI server. Please try again later.
            </div>
        `;
        showToast('Failed to connect to AI server', 'error');
    }
}

async function askSpecificQuestion() {
    const questionNumber = document.getElementById('questionNumber').value.trim();
    const questionText = document.getElementById('questionText').value.trim();
    
    if (!questionNumber || !questionText) {
        showToast('Please enter both question number and question text', 'error');
        return;
    }
    
    if (!currentPaper) {
        showToast('Please analyze a paper first', 'error');
        return;
    }
    
    document.getElementById('aiResponseBox').innerHTML = `
        <div style="display: flex; align-items: center; gap: 12px;">
            <div class="loading"></div>
            <span>🤖 Answering question ${questionNumber}...</span>
        </div>
    `;
    
    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                action: 'answer_question',
                paper_title: currentPaper.title,
                subject: currentPaper.subject,
                year: currentPaper.year,
                question_number: questionNumber,
                question_text: questionText
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('aiResponseBox').innerHTML = formatAIResponse(data.message);
            showToast(`✅ Answer for Question ${questionNumber} is ready!`, 'success');
            
            // Clear inputs after successful answer
            document.getElementById('questionNumber').value = '';
            document.getElementById('questionText').value = '';
        } else {
            document.getElementById('aiResponseBox').innerHTML = `
                <div style="padding:20px; background:rgba(239,68,68,0.15); border-radius:15px; color:#fecaca;">
                    ❌ ${data.message || "Something went wrong. Please try again."}
                </div>
            `;
        }
    } catch(error) {
        console.error("AI Error:", error);
        document.getElementById('aiResponseBox').innerHTML = `
            <div style="padding:20px; background:rgba(239,68,68,0.15); border-radius:15px; color:#fecaca;">
                ❌ Failed to get answer. Please try again.
            </div>
        `;
        showToast('Failed to get answer', 'error');
    }
}

async function downloadPaper(paperId, paperTitle, filePath) {
    if (!downloadedPapers.includes(paperId)) {
        if (filePath && filePath !== '') {
            const fileUrl = getFileUrl(filePath);
            const a = document.createElement('a');
            a.href = fileUrl;
            a.download = paperTitle.replace(/[^a-z0-9]/gi, '_') + '.pdf';
            a.click();
        }
        
        downloadedPapers.push(paperId);
        
        try {
            const formData = new FormData();
            formData.append('download_paper', 'true');
            formData.append('resource_id', paperId);
            formData.append('resource_type', 'past_paper');
            await fetch('download_handler.php', { method: 'POST', body: formData });
        } catch(e) { console.error(e); }
        
        updateStats();
        showToast(`📥 "${paperTitle}" downloaded successfully!`, 'success');
    } else {
        showToast(`📄 "${paperTitle}" was already downloaded`, 'info');
    }
}

function viewPaper(filePath, paperTitle) {
    if (filePath && filePath !== '') {
        const fileUrl = getFileUrl(filePath);
        window.open(fileUrl, '_blank');
    } else {
        showToast(`📄 "${paperTitle}" - Preview coming soon`, 'info');
    }
}

function getFileUrl(filePath) {
    if (!filePath) return '#';
    let path = filePath.replace(/\/School\//g, '/').replace(/\/\//g, '/');
    if (path.startsWith('http://') || path.startsWith('https://')) return path;
    if (path.startsWith('/uploads/') || path.startsWith('/assets/')) return path;
    if (path.startsWith('uploads/')) return '/' + path;
    return '/' + path.replace(/^\//, '');
}

function closeModal() {
    document.getElementById('aiModal').classList.remove('show');
    currentPaper = null;
    document.getElementById('questionNumber').value = '';
    document.getElementById('questionText').value = '';
}

function renderPapers() {
    const container = document.getElementById('papersList');
    let filtered = [...papersData];
    
    if (currentFilter !== 'all') {
        filtered = filtered.filter(paper => paper.subject === currentFilter);
    }
    
    if (currentSearch) {
        const searchLower = currentSearch.toLowerCase();
        filtered = filtered.filter(paper => 
            paper.title.toLowerCase().includes(searchLower) ||
            paper.subject.toLowerCase().includes(searchLower) ||
            (paper.year && paper.year.includes(searchLower)) ||
            (paper.type && paper.type.toLowerCase().includes(searchLower))
        );
    }
    
    if (filtered.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <span>📭</span>
                <h4>No past papers found</h4>
                <p>Try adjusting your search or filter criteria</p>
            </div>
        `;
        return;
    }
    
    container.innerHTML = filtered.map(paper => `
        <div class="paper">
            <div class="paper-info">
                <h3>
                    ${escapeHtml(paper.title)} - ${paper.year || 'N/A'}
                    <span class="paper-badge">${escapeHtml(paper.type)}</span>
                    ${paper.form ? `<span class="form-badge">${escapeHtml(paper.form)}</span>` : ''}
                </h3>
                <div class="paper-meta">
                    <span>📖 ${paper.questions || '?'} Questions</span>
                    <span>⬇️ ${paper.downloads || 0} Downloads</span>
                    <span>🤖 ${paper.aiRequests || 0} AI Helps</span>
                </div>
            </div>
            <div class="btn-group">
                <button class="btn btn-ai" onclick="analyzePaper('${escapeJs(paper.title)}', '${escapeJs(paper.subject)}', '${escapeJs(paper.year)}', ${paper.id})">
                    🤖 AI Analyze
                </button>
                <button class="btn btn-view" onclick="viewPaper('${escapeJs(paper.file_path)}', '${escapeJs(paper.title)}')">
                    👁️ View
                </button>
                <button class="btn btn-download" onclick="downloadPaper(${paper.id}, '${escapeJs(paper.title)}', '${escapeJs(paper.file_path)}')">
                    📥 Download
                </button>
            </div>
        </div>
    `).join('');
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function escapeJs(str) {
    if (!str) return '';
    return str.replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '\\"');
}

// Event Listeners
const searchInput = document.getElementById('searchInput');
searchInput.addEventListener('input', (e) => {
    currentSearch = e.target.value;
    const url = new URL(window.location.href);
    if (currentSearch) url.searchParams.set('search', currentSearch);
    else url.searchParams.delete('search');
    window.history.pushState({}, '', url);
    renderPapers();
});

document.querySelectorAll('.chip').forEach(chip => {
    chip.addEventListener('click', () => {
        document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        currentFilter = chip.dataset.filter;
        
        const url = new URL(window.location.href);
        if (currentFilter !== 'all') url.searchParams.set('subject', currentFilter);
        else url.searchParams.delete('subject');
        window.history.pushState({}, '', url);
        renderPapers();
    });
});

window.onclick = (e) => {
    const modal = document.getElementById('aiModal');
    if (e.target === modal) closeModal();
};

renderPapers();
updateStats();
</script>

</body>
</html>