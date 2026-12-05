<?php
session_start();
require_once __DIR__ . '/../../config/config.php';

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: ../../login.php");
    exit();
}

// Check if user is university level
if(!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'university'){
    header("Location: ../secondary/dashboard.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'University Student';
$userId = $_SESSION['user_id'];

// ============================================
// HANDLE AJAX REQUESTS - UNIVERSITY LEVEL PAST PAPERS
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $data = json_decode(file_get_contents("php://input"), true);
    $action = $data['action'] ?? '';
    $paperTitle = trim($data['paper_title'] ?? '');
    $course = trim($data['course'] ?? '');
    $year = trim($data['year'] ?? '');
    $questionNumber = trim($data['question_number'] ?? '');
    $questionText = trim($data['question_text'] ?? '');
    $unitCode = trim($data['unit_code'] ?? '');
    
    // Handle full paper analysis
    if ($action === 'analyze_paper') {
        $prompt = generateUniversityPaperAnalysisPrompt($paperTitle, $course, $year, $unitCode);
        $response = callUniversityAI($prompt);
        echo json_encode(['success' => true, 'message' => $response]);
        exit;
    }
    
    // Handle specific question answering
    if ($action === 'answer_question') {
        $prompt = generateUniversityQuestionAnswerPrompt($paperTitle, $course, $year, $questionNumber, $questionText, $unitCode);
        $response = callUniversityAI($prompt);
        echo json_encode(['success' => true, 'message' => $response]);
        exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit;
}

// ============================================
// UNIVERSITY-LEVEL AI PROMPT GENERATORS
// ============================================
function generateUniversityPaperAnalysisPrompt($paperTitle, $course, $year, $unitCode) {
    return "You are a university professor analyzing an examination paper for a $course course at university level.

**Paper:** $paperTitle
**Course:** $course
**Year:** $year
**Unit Code:** $unitCode

Please provide a comprehensive, university-level analysis in this detailed format:

## 📊 PAPER OVERVIEW
- **Course Level:** [Undergraduate/Postgraduate]
- **Difficulty Level:** [Introductory/Intermediate/Advanced]
- **Time Allocation:** Suggested time per section
- **Credit Hours:** Typical credit value

## 📚 KEY THEORETICAL FRAMEWORKS COVERED
1. **[Framework 1]** - Detailed explanation of theory and application
2. **[Framework 2]** - Detailed explanation of theory and application
3. **[Framework 3]** - Detailed explanation of theory and application

## 💡 SAMPLE UNIVERSITY-LEVEL QUESTIONS & ANSWERS

### Question 1: [Topic Area]
**Question:** [Complex university-level question]
**Answer:** [Comprehensive academic answer with citations]
**Theoretical Framework:** [Relevant theories applied]
**Marking Scheme:** [Detailed rubric points]
**Common Student Errors:** [Typical mistakes at university level]

### Question 2: [Topic Area]
**Question:** [Complex university-level question]
**Answer:** [Comprehensive academic answer with citations]
**Theoretical Framework:** [Relevant theories applied]
**Marking Scheme:** [Detailed rubric points]
**Common Student Errors:** [Typical mistakes at university level]

## 🎯 UNIVERSITY STUDY STRATEGIES
- ✅ **Research Skills:** How to find and evaluate sources
- ✅ **Critical Analysis:** Developing deeper understanding
- ✅ **Academic Writing:** Structure and referencing
- ✅ **Exam Technique:** Time management for university exams

## 📝 RESEARCH METHODOLOGY TIPS
1. [Specific methodology advice]
2. [Data analysis techniques]
3. [Literature review strategies]

## 🔥 ADVANCED EXAM STRATEGIES
- **Critical Thinking:** How to demonstrate analysis
- **Synthesis:** Connecting multiple concepts
- **Evaluation:** Assessing competing theories
- **Application:** Using theory in case studies

Provide a response suitable for university students pursuing $course. Include academic rigor, theoretical depth, and practical application.";
}

function generateUniversityQuestionAnswerPrompt($paperTitle, $course, $year, $questionNumber, $questionText, $unitCode) {
    return "You are a university professor helping a student answer an examination question.

**Paper:** $paperTitle
**Course:** $course ($unitCode)
**Year:** $year
**Question $questionNumber:** $questionText

Provide a university-level answer in this format:

## 📝 QUESTION ANALYSIS
- **Bloom's Taxonomy Level:** [Remember/Understand/Apply/Analyze/Evaluate/Create]
- **Key Concepts:** [Core theories and frameworks]
- **Expected Length:** [Word/page guidance]

## ✅ COMPLETE UNIVERSITY-LEVEL ANSWER

[Provide a detailed, academic answer here with:
- Clear thesis statement
- Theoretical framework application
- Evidence and examples
- Critical analysis
- Conclusion and synthesis]

## 📖 THEORETICAL EXPLANATION
- **Primary Theories:** [Key theories applied]
- **Supporting Literature:** [Relevant academic sources]
- **Conceptual Framework:** [How concepts interconnect]

## 🔬 RESEARCH & EVIDENCE
- **Required Evidence:** [What evidence supports the answer]
- **Counter-arguments:** [Addressing alternative viewpoints]
- **Recent Developments:** [Current research in the field]

## 💡 ADVANCED STUDY TIP
[University-level study strategy for this topic]

## 🔗 FURTHER READING
- [Relevant journal articles]
- [Key textbooks]
- [Seminal papers in the field]

Make the answer academically rigorous, well-structured, and suitable for university-level assessment.";
}

function callUniversityAI($prompt) {
    // Check API key from config
    if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
        return generateUniversityMockResponse($prompt);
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
            ['role' => 'system', 'content' => 'You are a university professor and academic expert. Provide detailed, scholarly responses with theoretical depth, critical analysis, and academic rigor suitable for university-level students. Use proper academic formatting with clear headings, citations, and evidence-based reasoning.'],
            ['role' => 'user', 'content' => $prompt]
        ],
        'temperature' => 0.7,
        'max_tokens' => 3000
    ]));
    curl_setopt($ch, CURLOPT_TIMEOUT, 60);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode !== 200) {
        return generateUniversityMockResponse($prompt);
    }
    
    $result = json_decode($response, true);
    $reply = $result['choices'][0]['message']['content'] ?? '';
    
    return $reply ?: generateUniversityMockResponse($prompt);
}

function generateUniversityMockResponse($prompt) {
    if (strpos($prompt, 'analyzing an examination paper') !== false) {
        return "## 📊 PAPER OVERVIEW\n\n**Course Level:** Undergraduate\n**Difficulty Level:** Intermediate\n**Time Allocation:** 2-3 hours\n**Credit Hours:** 15 credits\n\n## 📚 KEY THEORETICAL FRAMEWORKS COVERED\n\n1. **Core Concepts** - Fundamental principles of the subject\n2. **Applied Theory** - Practical applications of theoretical knowledge\n3. **Critical Analysis** - Evaluating and synthesizing information\n\n## 💡 SAMPLE QUESTIONS & ANSWERS\n\n### Question 1\n**Question:** Explain the key principles of this subject area.\n**Answer:** The key principles include understanding fundamental concepts, applying theoretical knowledge, and critically evaluating evidence.\n**Theoretical Framework:** Core academic theories\n**Marking Scheme:** Understanding (30%), Application (30%), Analysis (20%), Writing (20%)\n\n## 🎯 STUDY STRATEGIES\n- ✅ Review core concepts regularly\n- ✅ Practice with past papers\n- ✅ Form study groups for discussion\n- ✅ Use active recall techniques\n\n## 🔥 EXAM STRATEGIES\n- **Time Management:** Allocate time based on marks\n- **Question Approach:** Read all questions first\n- **Answer Presentation:** Structure answers clearly\n\nFor specific questions about this paper, please provide the exact question text for detailed analysis.";
    }
    
    return "## 📝 UNIVERSITY-LEVEL RESPONSE\n\n**Analysis Required:** This is a complex academic question requiring theoretical depth.\n\n## ✅ ACADEMIC APPROACH\n\nTo properly address this at university level, consider:\n\n1. **Theoretical Framework Application**\n2. **Critical Analysis of Literature**\n3. **Evidence-Based Reasoning**\n4. **Synthesis of Multiple Perspectives**\n\n## 💡 STUDY TIP\n\nAlways connect theoretical concepts to practical examples. Use academic sources to support your arguments.\n\n*Note: For specific questions, please provide the exact question text for detailed analysis.*";
}

// Get user's downloaded papers
$downloadedPapers = [];
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT resource_id FROM user_downloads WHERE user_id = ? AND resource_type = 'past_paper'");
    $stmt->execute([$userId]);
    $downloadedPapers = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {}

// ============================================
// FIXED: Get ALL past papers from student_uploads
// ============================================
$papersData = [];
$searchQuery = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterCourse = isset($_GET['course']) ? trim($_GET['course']) : 'all';

try {
    $pdo = getDBConnection();
    
    // Get all approved past papers - simplified query
    $sql = "SELECT * FROM student_uploads WHERE status = 'approved' AND resource_type = 'past_paper' ORDER BY created_at DESC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute();
    $dbPapers = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Debug: Log the number of papers found
    error_log("Past papers found in database: " . count($dbPapers));
    
    foreach ($dbPapers as $paper) {
        // Extract year from title or use created_at year
        $year = '';
        if (!empty($paper['year'])) {
            $year = $paper['year'];
        } else {
            // Try to extract year from title (e.g., "2023", "2024")
            preg_match('/\b(20\d{2})\b/', $paper['title'], $matches);
            if (!empty($matches[1])) {
                $year = $matches[1];
            } else {
                $year = date('Y', strtotime($paper['created_at']));
            }
        }
        
        $papersData[] = [
            'id' => $paper['id'],
            'title' => $paper['title'],
            'year' => $year,
            'course' => $paper['course_name'],
            'unit_code' => $paper['unit_code'] ?? 'N/A',
            'downloads' => $paper['download_count'] ?? 0,
            'views' => $paper['view_count'] ?? 0,
            'file_path' => $paper['file_path'],
            'description' => $paper['description'] ?? ''
        ];
    }
    
    // Apply search filter if needed
    if (!empty($searchQuery)) {
        $searchLower = strtolower($searchQuery);
        $papersData = array_filter($papersData, function($paper) use ($searchLower) {
            return strpos(strtolower($paper['title']), $searchLower) !== false ||
                   strpos(strtolower($paper['course']), $searchLower) !== false ||
                   strpos(strtolower($paper['unit_code']), $searchLower) !== false;
        });
        $papersData = array_values($papersData);
    }
    
    // Apply course filter if needed
    if ($filterCourse !== 'all') {
        $papersData = array_filter($papersData, function($paper) use ($filterCourse) {
            return $paper['course'] === $filterCourse;
        });
        $papersData = array_values($papersData);
    }
    
} catch (Exception $e) {
    error_log("Error fetching papers: " . $e->getMessage());
    $papersData = [];
}

// Get unique courses from actual data only
$courses = !empty($papersData) ? array_unique(array_column($papersData, 'course')) : [];

$firstName = explode(' ', $fullname)[0];
$initials = strtoupper(substr($fullname, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>University Past Papers | AI-Powered Analysis</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --primary: #0F47AF;
            --secondary: #078930;
            --accent: #DA121A;
            --gradient: linear-gradient(135deg, #0F47AF 0%, #078930 50%, #DA121A 100%);
            --shadow: 0 10px 40px -10px rgba(15, 71, 175, 0.2);
            --shadow-lg: 0 20px 60px -15px rgba(15, 71, 175, 0.3);
            --bg-light: #f1f5f9;
            --surface: #ffffff;
            --text-soft: #475569;
            --border: #e2e8f0;
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Inter', sans-serif; }
        body { background: var(--bg-light); }
        
        .dashboard-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            box-shadow: var(--shadow);
            position: sticky;
            top: 0;
            z-index: 100;
            padding: 12px 0;
            border-bottom: 1px solid var(--border);
        }
        
        .container { max-width: 1400px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        
        @media (max-width: 768px) {
            .header-content { flex-direction: column; }
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .logo-icon {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
        }
        
        .logo-text {
            font-size: 1.3rem;
            font-weight: 800;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        
        .badge {
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow);
            transition: transform 0.2s;
            cursor: pointer;
        }
        
        .stat-card:hover { transform: translateY(-4px); }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-label {
            color: var(--text-soft);
            font-size: 0.85rem;
            margin-top: 5px;
        }
        
        .search-box {
            position: relative;
            margin: 20px 0;
        }
        
        .search-box input {
            width: 100%;
            padding: 14px 20px 14px 48px;
            background: white;
            border: 2px solid var(--border);
            border-radius: 50px;
            font-size: 15px;
        }
        
        .search-box input:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .search-icon {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-soft);
        }
        
        .filter-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 30px;
        }
        
        .chip {
            padding: 8px 20px;
            background: white;
            border: 1px solid var(--border);
            border-radius: 40px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .chip:hover, .chip.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        .papers-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(380px, 1fr));
            gap: 24px;
            margin: 30px 0;
        }
        
        .paper-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            box-shadow: var(--shadow);
            transition: transform 0.2s;
            border-left: 5px solid var(--primary);
        }
        
        .paper-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-lg); }
        
        .paper-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 10px;
            color: var(--primary);
        }
        
        .paper-meta {
            display: flex;
            gap: 15px;
            font-size: 0.75rem;
            color: var(--text-soft);
            margin: 10px 0;
            flex-wrap: wrap;
        }
        
        .btn-group {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }
        
        .btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 30px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.75rem;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #0c3a8a;
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: var(--secondary);
            color: white;
        }
        
        .btn-success:hover {
            background: #056b25;
            transform: translateY(-2px);
        }
        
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
        
        .modal.show { display: flex; animation: fadeIn 0.3s ease; }
        
        .modal-content {
            background: #1e293b;
            border-radius: 24px;
            width: 90%;
            max-width: 800px;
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
        }
        
        .modal-header h3 {
            font-size: 1.2rem;
            color: white;
        }
        
        .modal-close {
            background: none;
            border: none;
            color: white;
            font-size: 28px;
            cursor: pointer;
        }
        
        .modal-body { padding: 24px; color: #e2e8f0; }
        
        .ai-response {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 16px;
            padding: 20px;
            margin: 16px 0;
            line-height: 1.7;
            white-space: pre-wrap;
        }
        
        .ai-response h1, .ai-response h2, .ai-response h3 {
            margin-top: 16px;
            margin-bottom: 12px;
            color: #60a5fa;
        }
        
        .ai-response h2 {
            font-size: 1.3rem;
            border-left: 3px solid #60a5fa;
            padding-left: 12px;
        }
        
        .ai-response ul, .ai-response ol {
            margin-left: 20px;
            margin-bottom: 12px;
        }
        
        .ai-response li { margin-bottom: 6px; }
        .ai-response strong { color: #fcd34d; }
        
        .question-input {
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .question-input label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #94a3b8;
        }
        
        .question-input input, .question-input textarea {
            width: 100%;
            padding: 12px;
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            font-size: 14px;
            margin-bottom: 12px;
        }
        
        .question-input textarea { min-height: 80px; resize: vertical; }
        
        .loading {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 40px;
        }
        
        .spinner {
            width: 30px;
            height: 30px;
            border: 3px solid rgba(255, 255, 255, 0.3);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: #1e293b;
            border-left: 3px solid var(--primary);
            border-radius: 12px;
            padding: 12px 20px;
            z-index: 1100;
            animation: slideRight 0.3s ease;
        }
        
        @keyframes slideRight {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .empty-state {
            text-align: center;
            padding: 60px;
            background: white;
            border-radius: 20px;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #cbd5e1;
            margin-bottom: 20px;
        }
        
        .empty-state h3 {
            color: var(--text-soft);
            margin-bottom: 10px;
        }
        
        .empty-state p {
            color: var(--text-soft);
            margin-bottom: 20px;
        }
        
        @media (max-width: 768px) {
            .container { padding: 0 16px; }
            .papers-grid { grid-template-columns: 1fr; }
            .stats-row { grid-template-columns: repeat(2, 1fr); }
        }
    </style>
</head>
<body>
<div class="dashboard-header">
    <div class="container header-content">
        <a href="dashboard.php" class="logo">
            <div class="logo-icon"><i class="fas fa-graduation-cap"></i></div>
            <span class="logo-text">ZEST SSD</span>
            <span class="badge">University</span>
        </a>
        <div class="logo" style="font-size: 1.2rem; font-weight: 600;">
            <i class="fas fa-file-alt"></i> Past Papers
        </div>
        <div class="avatar" style="width: 42px; height: 42px; background: var(--gradient); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-weight: 700;">
            <?php echo $initials; ?>
        </div>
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
            <div class="stat-number" id="aiHelpCount">0</div>
            <div class="stat-label">AI Analyses</div>
        </div>
    </div>
    
    <div class="search-box">
        <span class="search-icon"><i class="fas fa-search"></i></span>
        <input type="text" id="searchInput" placeholder="Search past papers by title, course, or unit code..." value="<?php echo htmlspecialchars($searchQuery); ?>">
    </div>
    
    <div class="filter-chips" id="filterChips">
        <div class="chip <?php echo $filterCourse == 'all' ? 'active' : ''; ?>" data-filter="all">All Courses</div>
        <?php foreach ($courses as $course): ?>
        <div class="chip <?php echo $filterCourse == $course ? 'active' : ''; ?>" data-filter="<?php echo htmlspecialchars($course); ?>">
            <?php echo htmlspecialchars($course); ?>
        </div>
        <?php endforeach; ?>
    </div>
    
    <div class="papers-grid" id="papersGrid"></div>
</div>

<div class="modal" id="aiModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fas fa-robot"></i> AI Academic Assistant - University Level</h3>
            <button class="modal-close" onclick="closeModal()">&times;</button>
        </div>
        <div class="modal-body">
            <p><strong id="modalPaperTitle"></strong></p>
            <div class="ai-response" id="aiResponse">
                <div class="loading"><div class="spinner"></div><span>AI is analyzing...</span></div>
            </div>
            
            <div class="question-input">
                <label>📝 Ask a specific question from this paper:</label>
                <input type="text" id="questionNumber" placeholder="Question number (e.g., Q1, Question 2)">
                <textarea id="questionText" rows="3" placeholder="Paste the question text here..."></textarea>
                <button class="btn btn-primary" onclick="askSpecificQuestion()" style="width: auto; padding: 10px 24px;">
                    <i class="fas fa-paper-plane"></i> Get University-Level Answer
                </button>
            </div>
        </div>
    </div>
</div>

<script>
const papersData = <?php echo json_encode(array_values($papersData)); ?>;
let downloadedPapers = <?php echo json_encode($downloadedPapers); ?>;
let aiHelpCount = 0;
let currentFilter = '<?php echo $filterCourse; ?>';
let currentSearch = '<?php echo htmlspecialchars($searchQuery); ?>';
let currentPaper = null;

// Debug log to console
console.log('Papers Data loaded:', papersData);
console.log('Total papers count:', papersData.length);

function updateStats() {
    document.getElementById('totalPapers').textContent = papersData.length;
    document.getElementById('downloadedCount').textContent = downloadedPapers.length;
    document.getElementById('aiHelpCount').textContent = aiHelpCount;
}

function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = 'toast';
    toast.style.borderLeftColor = type === 'success' ? '#10b981' : type === 'error' ? '#ef4444' : '#3b82f6';
    toast.innerHTML = `<span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span> ${message}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

async function analyzePaper(paper) {
    currentPaper = paper;
    document.getElementById('modalPaperTitle').innerHTML = `📖 Analyzing: ${paper.title} (${paper.year}) - ${paper.course}`;
    document.getElementById('aiResponse').innerHTML = `<div class="loading"><div class="spinner"></div><span>🤖 AI Professor is analyzing this university paper...</span></div>`;
    document.getElementById('aiModal').classList.add('show');
    
    aiHelpCount++;
    updateStats();
    
    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                action: 'analyze_paper',
                paper_title: paper.title,
                course: paper.course,
                year: paper.year,
                unit_code: paper.unit_code
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('aiResponse').innerHTML = formatAIResponse(data.message);
            showToast(`✨ Analysis for ${paper.title} is ready!`, 'success');
        } else {
            document.getElementById('aiResponse').innerHTML = `<div style="color: #fecaca;">❌ ${data.message || "Something went wrong."}</div>`;
        }
    } catch(error) {
        document.getElementById('aiResponse').innerHTML = `<div style="color: #fecaca;">❌ Failed to connect to AI server. Please try again.</div>`;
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
    
    document.getElementById('aiResponse').innerHTML = `<div class="loading"><div class="spinner"></div><span>🤖 Formulating university-level answer...</span></div>`;
    
    try {
        const response = await fetch(window.location.href, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
                action: 'answer_question',
                paper_title: currentPaper.title,
                course: currentPaper.course,
                year: currentPaper.year,
                unit_code: currentPaper.unit_code,
                question_number: questionNumber,
                question_text: questionText
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            document.getElementById('aiResponse').innerHTML = formatAIResponse(data.message);
            showToast(`✅ Answer for Question ${questionNumber} is ready!`, 'success');
            document.getElementById('questionNumber').value = '';
            document.getElementById('questionText').value = '';
        } else {
            document.getElementById('aiResponse').innerHTML = `<div style="color: #fecaca;">❌ ${data.message || "Something went wrong."}</div>`;
        }
    } catch(error) {
        document.getElementById('aiResponse').innerHTML = `<div style="color: #fecaca;">❌ Failed to get answer.</div>`;
        showToast('Failed to get answer', 'error');
    }
}

function formatAIResponse(text) {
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
        .replace(/\n/g, '<br>');
    
    return formatted;
}

function getFileUrl(filePath) {
    if (!filePath) return '#';
    if (filePath.startsWith('http://') || filePath.startsWith('https://')) return filePath;
    if (filePath.startsWith('/uploads/')) return filePath;
    if (filePath.startsWith('uploads/')) return '/' + filePath;
    return '/' + filePath;
}

function downloadPaper(paperId, paperTitle, filePath) {
    if (!downloadedPapers.includes(paperId)) {
        downloadedPapers.push(paperId);
        updateStats();
        
        if (filePath && filePath !== '') {
            const fileUrl = getFileUrl(filePath);
            const a = document.createElement('a');
            a.href = fileUrl;
            a.download = paperTitle.replace(/[^a-z0-9]/gi, '_') + '.pdf';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            showToast(`📥 "${paperTitle}" download started`, 'success');
        } else {
            showToast(`📄 "${paperTitle}" - File not available`, 'info');
        }
    } else {
        showToast(`📄 "${paperTitle}" already downloaded`, 'info');
    }
}

function viewPaper(filePath, paperTitle) {
    if (filePath && filePath !== '') {
        const fileUrl = getFileUrl(filePath);
        window.open(fileUrl, '_blank');
    } else {
        showToast(`📄 "${paperTitle}" - File not available for preview`, 'info');
    }
}

function closeModal() {
    document.getElementById('aiModal').classList.remove('show');
    currentPaper = null;
    document.getElementById('questionNumber').value = '';
    document.getElementById('questionText').value = '';
}

function renderPapers() {
    const container = document.getElementById('papersGrid');
    
    if (papersData.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <i class="fas fa-file-alt"></i>
                <h3>No Past Papers Available</h3>
                <p>No university past papers have been uploaded yet.</p>
                <p>Go to the dashboard and upload a document with type "Past Paper" to get started.</p>
                <button class="btn btn-primary" onclick="window.location.href='dashboard.php'" style="margin-top: 20px;">
                    <i class="fas fa-arrow-left"></i> Go to Dashboard
                </button>
            </div>
        `;
        return;
    }
    
    let filtered = [...papersData];
    
    if (currentFilter !== 'all') {
        filtered = filtered.filter(paper => paper.course === currentFilter);
    }
    
    if (currentSearch) {
        const searchLower = currentSearch.toLowerCase();
        filtered = filtered.filter(paper => 
            paper.title.toLowerCase().includes(searchLower) ||
            paper.course.toLowerCase().includes(searchLower) ||
            paper.unit_code.toLowerCase().includes(searchLower)
        );
    }
    
    if (filtered.length === 0) {
        container.innerHTML = `<div class="empty-state"><i class="fas fa-search"></i><h3>No papers found</h3><p>Try adjusting your search or filter</p></div>`;
        return;
    }
    
    container.innerHTML = filtered.map(paper => `
        <div class="paper-card">
            <div class="paper-title">${escapeHtml(paper.title)} (${paper.year})</div>
            <div class="paper-meta">
                <span><i class="fas fa-book"></i> ${escapeHtml(paper.course)}</span>
                <span><i class="fas fa-code"></i> ${escapeHtml(paper.unit_code)}</span>
                <span><i class="fas fa-download"></i> ${paper.downloads}</span>
                <span><i class="fas fa-eye"></i> ${paper.views}</span>
            </div>
            ${paper.description ? `<div style="font-size: 0.8rem; color: var(--text-soft); margin: 8px 0;">${escapeHtml(paper.description.substring(0, 100))}${paper.description.length > 100 ? '...' : ''}</div>` : ''}
            <div class="btn-group">
                <button class="btn btn-primary" onclick="analyzePaper(${JSON.stringify(paper).replace(/"/g, '&quot;')})">
                    <i class="fas fa-robot"></i> AI Analyze
                </button>
                <button class="btn btn-success" onclick="downloadPaper(${paper.id}, '${escapeJs(paper.title)}', '${escapeJs(paper.file_path)}')">
                    <i class="fas fa-download"></i> Download
                </button>
                <button class="btn btn-primary" onclick="viewPaper('${escapeJs(paper.file_path)}', '${escapeJs(paper.title)}')">
                    <i class="fas fa-eye"></i> View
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
if (searchInput) {
    searchInput.addEventListener('input', (e) => {
        currentSearch = e.target.value;
        renderPapers();
    });
}

document.querySelectorAll('.chip').forEach(chip => {
    chip.addEventListener('click', () => {
        document.querySelectorAll('.chip').forEach(c => c.classList.remove('active'));
        chip.classList.add('active');
        currentFilter = chip.dataset.filter;
        renderPapers();
    });
});

window.onclick = (e) => {
    const modal = document.getElementById('aiModal');
    if (e.target === modal) closeModal();
};

// Initial render
renderPapers();
updateStats();
</script>
</body>
</html>