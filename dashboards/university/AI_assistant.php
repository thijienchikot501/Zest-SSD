<?php
session_start();

// ✅ FIXED: Correct config path
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

/* Session Protection */
if(!isset($_SESSION['user_id'])){
    header("Location: ../login.php");
    exit();
}

if($_SESSION['role'] != 'student'){
    header("Location: ../login.php");
    exit();
}

// Check if user is university level
if(!isset($_SESSION['education_level']) || $_SESSION['education_level'] !== 'university'){
    header("Location: ../secondary/dashboard.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'University Student';
$userId = $_SESSION['user_id'];
$userEmail = $_SESSION['email'] ?? '';

// Get user's course from database
$userCourse = '';
try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT course_name, custom_university FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($user) {
        $userCourse = $user['course_name'] ?? 'General Studies';
        $userUniversity = $user['custom_university'] ?? 'University';
    }
} catch (Exception $e) {
    error_log("Error fetching course: " . $e->getMessage());
    $userCourse = 'General Studies';
}

// ============================================
// HANDLE AJAX REQUEST - UNIVERSITY LEVEL
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $data = json_decode(file_get_contents("php://input"), true);
    $message = trim($data['message'] ?? '');
    $action = $data['action'] ?? 'chat';
    $context = $data['context'] ?? [];
    
    if (empty($message) && $action !== 'get_context') {
        echo json_encode(['success' => false, 'message' => 'Please enter a question']);
        exit;
    }
    
    // Handle different actions
    if ($action === 'get_context') {
        echo json_encode([
            'success' => true, 
            'context' => [
                'course' => $userCourse,
                'university' => $userUniversity,
                'level' => 'university'
            ]
        ]);
        exit;
    }
    
    // Generate university-level prompt
    $prompt = generateUniversityPrompt($message, $fullname, $userCourse, $userUniversity, $context);
    
    // Check API key
    if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
        echo json_encode(['success' => true, 'message' => generateUniversityMockResponse($message, $fullname, $userCourse)]);
        exit;
    }
    
    // Call DeepSeek API with university-level system prompt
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
            ['role' => 'system', 'content' => getUniversitySystemPrompt($userCourse, $userUniversity)],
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
        echo json_encode(['success' => true, 'message' => generateUniversityMockResponse($message, $fullname, $userCourse)]);
        exit;
    }
    
    $result = json_decode($response, true);
    $reply = $result['choices'][0]['message']['content'] ?? '';
    
    echo json_encode(['success' => true, 'message' => $reply ?: generateUniversityMockResponse($message, $fullname, $userCourse)]);
    exit;
}

function getUniversitySystemPrompt($course, $university) {
    return "You are a university professor and academic expert at $university, teaching $course at the undergraduate/graduate level.

YOUR PERSONA:
- You have a PhD in your field with 10+ years of teaching experience
- You maintain high academic standards and rigorous thinking
- You encourage critical analysis and evidence-based reasoning
- You challenge students to think deeper and question assumptions

RESPONSE FORMAT REQUIREMENTS:
Use this university-level academic format:

## 📚 ANSWER SUMMARY
[2-3 sentence executive summary]

## 🔬 DETAILED EXPLANATION
[In-depth explanation with theoretical framework]

## 📖 KEY CONCEPTS & TERMINOLOGY
- **Term 1:** Definition and application
- **Term 2:** Definition and application

## 🔍 CRITICAL ANALYSIS
- Multiple perspectives on the topic
- Strengths and limitations of different viewpoints
- Areas of ongoing debate or research

## 💡 PRACTICAL APPLICATIONS
[Real-world examples and case studies]

## 📚 FURTHER READING
- Recommended academic sources
- Key papers or books on this topic

## ❓ DISCUSSION QUESTIONS
[2-3 thought-provoking questions for deeper engagement]

STYLE GUIDELINES:
- Use proper academic language (avoid oversimplification)
- Include citations to theories or researchers when relevant
- Encourage critical thinking and intellectual curiosity
- Acknowledge complexity and nuance in answers
- Provide evidence-based reasoning

Remember: You're helping a university student develop advanced understanding of $course. Challenge them to think critically and academically.";
}

function generateUniversityPrompt($message, $fullname, $course, $university, $context) {
    $firstName = explode(' ', $fullname)[0];
    
    $contextInfo = "";
    if (!empty($context)) {
        if (isset($context['paper_title'])) {
            $contextInfo .= "\n\n[CONTEXT: Student is analyzing the past paper: {$context['paper_title']} for {$context['course']}]";
        }
        if (isset($context['quiz_topic'])) {
            $contextInfo .= "\n\n[CONTEXT: Student is preparing for a quiz on: {$context['quiz_topic']}]";
        }
        if (isset($context['summary_text'])) {
            $contextInfo .= "\n\n[CONTEXT: Student has submitted text for summarization]";
        }
    }
    
    return "Student: $firstName is a university student at $university studying $course.

Their question: \"$message\"$contextInfo

Please provide a comprehensive, university-level response that demonstrates academic rigor, critical thinking, and proper scholarly format. Challenge the student to think deeply about the subject matter.";
}

// ============================================
// UNIVERSITY-LEVEL MOCK RESPONSE GENERATOR
// ============================================
function generateUniversityMockResponse($question, $fullname, $course) {
    $firstName = explode(' ', $fullname)[0];
    $q = strtolower($question);
    
    // Research methodology questions
    if (strpos($q, 'methodology') !== false || strpos($q, 'research') !== false) {
        return "## 📚 ANSWER SUMMARY\n\nResearch methodology refers to the systematic approach used to collect, analyze, and interpret data in academic research. The choice of methodology significantly impacts the validity, reliability, and generalizability of research findings.\n\n## 🔬 DETAILED EXPLANATION\n\nResearch methodology encompasses three primary paradigms:\n\n**1. Quantitative Methodology**\n- Employs numerical data and statistical analysis\n- Emphasizes objectivity, replicability, and generalizability\n- Common methods: surveys, experiments, longitudinal studies\n- Strength: Large sample sizes, statistical power\n- Limitation: May miss contextual nuances\n\n**2. Qualitative Methodology**\n- Explores meanings, experiences, and social phenomena\n- Uses non-numerical data (interviews, observations, documents)\n- Strength: Rich, detailed understanding of contexts\n- Limitation: Limited generalizability\n\n**3. Mixed Methods**\n- Combines quantitative and qualitative approaches\n- Provides comprehensive understanding through triangulation\n- Increasingly preferred in contemporary research\n\n## 📖 KEY CONCEPTS & TERMINOLOGY\n\n- **Triangulation:** Using multiple methods to cross-validate findings\n- **Reliability:** Consistency of measurements across time and conditions\n- **Validity:** Accuracy of measurements and conclusions\n- **Sampling:** Selection of participants from a population\n- **Bias:** Systematic errors that distort findings\n\n## 🔍 CRITICAL ANALYSIS\n\n**Debate: Quantitative vs. Qualitative Superiority**\n\nTraditional positivism favors quantitative methods for their objectivity and generalizability. However, post-positivist scholars argue that qualitative methods are essential for understanding complex social phenomena that cannot be reduced to numbers.\n\n**Emerging Consensus:** The research question should drive methodology selection, not ideological preference. Mixed methods increasingly recognized as gold standard for complex research problems.\n\n## 💡 PRACTICAL APPLICATIONS\n\n**Example Case Study:**\nA researcher studying educational outcomes might use:\n- Quantitative surveys to measure test scores (n=500 students)\n- Qualitative interviews to understand learning experiences (n=20 students)\n- Mixed methods to correlate patterns with lived experiences\n\n## 📚 FURTHER READING\n\n- Creswell, J. W. (2014). Research Design: Qualitative, Quantitative, and Mixed Methods Approaches\n- Bryman, A. (2016). Social Research Methods\n- Guest, G. (2012). Applied Thematic Analysis\n\n## ❓ DISCUSSION QUESTIONS\n\n1. How might your choice of methodology reflect underlying assumptions about knowledge (epistemology)?\n2. What ethical considerations arise in different methodological approaches?\n3. Can a study truly be objective, or is some bias inevitable?\n\n---\n\n*How would you like to apply these research methods to your specific $course project?* 🎓";
    }
    
    // Critical thinking questions
    if (strpos($q, 'critical') !== false || strpos($q, 'analyze') !== false || strpos($q, 'evaluate') !== false) {
        return "## 📚 ANSWER SUMMARY\n\nCritical analysis is the systematic evaluation of arguments, evidence, and assumptions to reach well-reasoned conclusions. It moves beyond description to questioning, comparing, and synthesizing information from multiple perspectives.\n\n## 🔬 DETAILED EXPLANATION\n\n**Bloom's Taxonomy - Higher Order Thinking:**\n\n| Level | Cognitive Process | Example Verbs |\n|-------|-----------------|---------------|\n| Remember | Recall facts | Define, list, memorize |\n| Understand | Explain ideas | Describe, discuss, explain |\n| Apply | Use information | Apply, demonstrate, solve |\n| **Analyze** | Draw connections | Compare, contrast, examine |\n| **Evaluate** | Justify positions | Argue, assess, critique |\n| **Create** | Generate new ideas | Design, formulate, hypothesize |\n\n## 📖 KEY CONCEPTS & TERMINOLOGY\n\n- **Assumptions:** Unstated beliefs that underlie arguments\n- **Evidence:** Facts, data, or sources supporting claims\n- **Logic:** The reasoning connecting evidence to conclusions\n- **Bias:** Systematic tendencies that distort judgment\n- **Fallacies:** Errors in reasoning that invalidate arguments\n\n## 🔍 CRITICAL ANALYSIS FRAMEWORK\n\n**The CRAAP Test for Source Evaluation:**\n- **C**urrency: Timeliness of information\n- **R**elevance: Importance for your needs\n- **A**uthority: Source credibility and expertise\n- **A**ccuracy: Reliability and correctness\n- **P**urpose: Reason information exists\n\n**Argument Analysis Structure:**\n1. Identify the claim/conclusion\n2. Identify supporting evidence\n3. Identify underlying assumptions\n4. Evaluate logical connections\n5. Consider alternative explanations\n6. Assess overall strength\n\n## 💡 PRACTICAL APPLICATIONS\n\n**Example: Analyzing a Research Claim**\n\n*Claim:* \"Technology improves student learning outcomes\"\n\n*Critical Questions:*\n- What type of technology? (Specificity)\n- How is \"learning outcomes\" measured? (Operationalization)\n- What evidence supports this claim? (Evidence quality)\n- Are there contradictory studies? (Counter-evidence)\n- For which student populations? (Generalizability)\n- Under what conditions? (Context dependency)\n\n## 📚 FURTHER READING\n\n- Paul, R., & Elder, L. (2014). Critical Thinking: Tools for Taking Charge of Your Learning\n- Facione, P. A. (2015). Critical Thinking: What It Is and Why It Counts\n- Kahneman, D. (2011). Thinking, Fast and Slow\n\n## ❓ DISCUSSION QUESTIONS\n\n1. How do cognitive biases affect our ability to think critically?\n2. Can critical thinking be taught, or is it an innate ability?\n3. How might cultural differences influence critical thinking approaches?\n\n---\n\n*Apply this framework to analyze a theory in your $course studies. What assumptions would you question?* 💭";
    }
    
    // Default university-level response
    return "## 📚 ANSWER SUMMARY\n\nAs a university student in $course, developing deep understanding requires moving beyond surface-level facts to engage with theoretical frameworks, empirical evidence, and critical analysis. Your question opens important avenues for scholarly inquiry.\n\n## 🔬 DETAILED EXPLANATION\n\n**Theoretical Framework**\n\nIn academic study, we distinguish between:\n1. **Declarative knowledge** (knowing 'what')\n2. **Procedural knowledge** (knowing 'how')\n3. **Conditional knowledge** (knowing 'when' and 'why')\n\nUniversity education emphasizes conditional knowledge—understanding not just facts but their application, limitations, and relationships to broader contexts.\n\n## 📖 KEY CONCEPTS\n\n- **Epistemology:** How we know what we know\n- **Ontology:** The nature of reality and existence\n- **Methodology:** Systematic approaches to inquiry\n- **Heuristics:** Mental shortcuts in problem-solving\n- **Metacognition:** Thinking about thinking\n\n## 🔍 CRITICAL ANALYSIS PERSPECTIVES\n\n**Multiple Lenses for Understanding:**\n- *Positivist:* Objective facts, cause-effect relationships\n- *Interpretivist:* Subjective meanings, social construction\n- *Critical:* Power structures, social justice\n- *Postmodern:* Deconstruction, multiple truths\n\nEach lens offers unique insights and limitations. University learning involves fluently moving between these perspectives.\n\n## 💡 PRACTICAL APPLICATION TO $course\n\nIn your $course studies, apply this framework by:\n1. Questioning underlying assumptions in readings\n2. Comparing competing theories on the same phenomenon\n3. Evaluating evidence quality and sources\n4. Synthesizing insights across different authors\n5. Generating original research questions\n\n## 📚 FURTHER READING\n\n- Booth, W. C. (2016). The Craft of Research\n- Swales, J. M. (2014). Academic Writing for Graduate Students\n- Booth, A. (2016). Systematic Approaches to a Successful Literature Review\n\n## ❓ DISCUSSION QUESTIONS\n\n1. How does your understanding of this topic differ from when you started university?\n2. What assumptions might you be making that need examination?\n3. How could you investigate this question systematically?\n\n---\n\n*I'm here to help you develop deeper understanding. Could you clarify which aspect of this topic you'd like to explore further?* 🎓";
}

$firstName = explode(' ', $fullname)[0];
$initials = strtoupper(substr($fullname, 0, 1));
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
<title>University AI Assistant | Academic Intelligence</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>

<style>
  * {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
  }

  body {
    background: linear-gradient(135deg, #0f172a 0%, #0a0f1c 100%);
    color: #e2e8f0;
    font-family: 'Inter', sans-serif;
    min-height: 100vh;
  }

  .app-wrapper {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
    display: flex;
    height: 100vh;
    gap: 20px;
  }

  /* Sidebar */
  .sidebar {
    width: 280px;
    background: rgba(15, 23, 42, 0.8);
    backdrop-filter: blur(15px);
    border-radius: 24px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    padding: 24px;
    display: flex;
    flex-direction: column;
    overflow-y: auto;
  }

  .logo {
    text-align: center;
    margin-bottom: 32px;
  }

  .logo h1 {
    font-size: 28px;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
  }

  .logo p {
    font-size: 12px;
    color: #94a3b8;
    margin-top: 4px;
  }

  .menu {
    display: flex;
    flex-direction: column;
    gap: 8px;
    flex: 1;
  }

  .menu a {
    color: #cbd5e1;
    text-decoration: none;
    padding: 12px 16px;
    border-radius: 12px;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 12px;
    font-size: 14px;
  }

  .menu a:hover {
    background: rgba(96, 165, 250, 0.15);
    color: white;
  }

  .menu a.active {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), rgba(139, 92, 246, 0.1));
    border-left: 3px solid #60a5fa;
    color: white;
  }

  .profile-circle {
    width: 40px;
    height: 40px;
    background: linear-gradient(135deg, #0F47AF, #078930);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
  }

  .logout-btn {
    background: rgba(239, 68, 68, 0.15);
    color: #f87171;
    padding: 10px;
    border-radius: 12px;
    text-align: center;
    text-decoration: none;
    font-size: 14px;
    margin-top: 20px;
    transition: all 0.3s;
  }

  .logout-btn:hover {
    background: #ef4444;
    color: white;
  }

  /* Main Content */
  .main-content {
    flex: 1;
    display: flex;
    flex-direction: column;
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(10px);
    border-radius: 24px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    overflow: hidden;
  }

  .topbar {
    padding: 20px 24px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.15);
    display: flex;
    justify-content: space-between;
    align-items: center;
  }

  .topbar h2 {
    font-size: 20px;
    font-weight: 600;
  }

  .university-badge {
    background: rgba(15, 71, 175, 0.3);
    padding: 6px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    color: #60a5fa;
    border: 1px solid rgba(96, 165, 250, 0.3);
  }

  .menu-toggle {
    display: none;
    font-size: 24px;
    cursor: pointer;
    margin-right: 12px;
  }

  .chat-container {
    flex: 1;
    overflow-y: auto;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
  }

  .message {
    display: flex;
    max-width: 85%;
    animation: fadeIn 0.3s ease;
  }

  .message.user {
    align-self: flex-end;
    justify-content: flex-end;
  }

  .message.bot {
    align-self: flex-start;
  }

  .bubble {
    padding: 16px 20px;
    border-radius: 20px;
    line-height: 1.6;
    font-size: 14px;
  }

  .user .bubble {
    background: linear-gradient(135deg, #0F47AF, #078930);
    color: white;
    border-bottom-right-radius: 5px;
  }

  .bot .bubble {
    background: rgba(30, 41, 59, 0.9);
    border: 1px solid rgba(96, 165, 250, 0.2);
    border-bottom-left-radius: 5px;
  }

  /* Academic Markdown Styling */
  .bot .bubble h1, .bot .bubble h2, .bot .bubble h3 {
    margin: 1rem 0 0.5rem;
  }
  .bot .bubble h2 {
    font-size: 1.3rem;
    color: #60a5fa;
    border-left: 3px solid #60a5fa;
    padding-left: 12px;
  }
  .bot .bubble h3 {
    font-size: 1.1rem;
    color: #a78bfa;
  }
  .bot .bubble table {
    width: 100%;
    border-collapse: collapse;
    margin: 1rem 0;
    background: rgba(0,0,0,0.2);
    border-radius: 8px;
  }
  .bot .bubble th, .bot .bubble td {
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 8px 12px;
    text-align: left;
  }
  .bot .bubble th {
    background: rgba(96, 165, 250, 0.15);
  }
  .bot .bubble ul, .bot .bubble ol {
    margin: 0.5rem 0;
    padding-left: 1.5rem;
  }
  .bot .bubble code {
    background: rgba(0,0,0,0.3);
    padding: 2px 6px;
    border-radius: 4px;
    font-family: monospace;
  }
  .bot .bubble hr {
    border: none;
    height: 1px;
    background: linear-gradient(90deg, transparent, #60a5fa, transparent);
    margin: 1rem 0;
  }

  .typing-indicator {
    display: flex;
    gap: 6px;
    padding: 12px 18px;
    background: rgba(30, 41, 59, 0.9);
    border-radius: 18px;
    width: fit-content;
  }

  .typing-indicator span {
    width: 8px;
    height: 8px;
    background: #94a3b8;
    border-radius: 50%;
    animation: blink 1.4s infinite;
  }

  .typing-indicator span:nth-child(2) { animation-delay: 0.2s; }
  .typing-indicator span:nth-child(3) { animation-delay: 0.4s; }

  @keyframes blink {
    0%, 60%, 100% { opacity: 0.3; transform: translateY(0); }
    30% { opacity: 1; transform: translateY(-4px); }
  }

  @keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
  }

  .input-area {
    padding: 20px 24px;
    border-top: 1px solid rgba(96, 165, 250, 0.15);
  }

  .input-wrapper {
    display: flex;
    gap: 12px;
    align-items: flex-end;
    background: rgba(0, 0, 0, 0.3);
    border-radius: 24px;
    padding: 8px 16px;
    border: 1px solid rgba(96, 165, 250, 0.2);
  }

  .input-wrapper:focus-within {
    border-color: #60a5fa;
    box-shadow: 0 0 0 2px rgba(96, 165, 250, 0.1);
  }

  .input-wrapper textarea {
    flex: 1;
    background: transparent;
    border: none;
    color: white;
    font-size: 14px;
    padding: 10px 8px;
    resize: none;
    outline: none;
    font-family: inherit;
    max-height: 100px;
  }

  .input-wrapper textarea::placeholder {
    color: #64748b;
  }

  .send-btn {
    background: linear-gradient(135deg, #0F47AF, #078930);
    border: none;
    border-radius: 40px;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: all 0.3s;
    color: white;
  }

  .send-btn:hover {
    transform: scale(1.05);
  }

  .send-btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
  }

  .suggestion-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 12px;
  }

  .chip {
    background: rgba(255, 255, 255, 0.05);
    padding: 6px 14px;
    border-radius: 40px;
    font-size: 12px;
    cursor: pointer;
    transition: all 0.2s;
    border: 1px solid rgba(96, 165, 250, 0.2);
  }

  .chip:hover {
    background: #0F47AF;
    border-color: #60a5fa;
    transform: translateY(-2px);
  }

  .chat-container::-webkit-scrollbar {
    width: 5px;
  }

  .chat-container::-webkit-scrollbar-track {
    background: rgba(0, 0, 0, 0.2);
    border-radius: 10px;
  }

  .chat-container::-webkit-scrollbar-thumb {
    background: #60a5fa;
    border-radius: 10px;
  }

  @media (max-width: 900px) {
    .app-wrapper { padding: 12px; }
    .sidebar {
      position: fixed;
      left: -300px;
      top: 0;
      height: 100vh;
      z-index: 1000;
      transition: left 0.3s;
    }
    .sidebar.active { left: 12px; }
    .menu-toggle { display: block; }
    .message { max-width: 95%; }
  }

  @media (max-width: 600px) {
    .bubble { padding: 12px 16px; font-size: 13px; }
    .topbar { padding: 12px 16px; }
    .chat-container { padding: 16px; }
    .input-area { padding: 12px 16px; }
  }
</style>
</head>
<body>
<div class="app-wrapper">
  <div class="sidebar" id="sidebar">
    <div class="logo">
      <h1>AcademAI</h1>
      <p>University Portal</p>
    </div>
    <div class="menu">
      <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
      <a href="AI_assistant.php" class="active"><i class="fas fa-robot"></i> AI Professor</a>
      <a href="summarizer.php"><i class="fas fa-file-alt"></i> Summarizer</a>
        <a href="presentation_generator.php"><i class="fas fa-file-alt"></i> Presentation</a>
      <a href="past_papers.php"><i class="fas fa-file-pdf"></i> Past Papers</a>
      <a href="quiz.php"><i class="fas fa-question-circle"></i> Quiz Generator</a>
      <a href="profile.php"><i class="fas fa-chart-line"></i> Analytics</a>
    </div>
    <div class="profile-circle" style="margin: 20px auto 10px;">
      <?php echo $initials; ?>
    </div>
    <div style="text-align: center; margin-bottom: 20px;">
      <div><?php echo htmlspecialchars($fullname); ?></div>
      <div style="font-size: 12px; color: #94a3b8;"><?php echo htmlspecialchars($userCourse); ?></div>
    </div>
    <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
  </div>

  <div class="main-content">
    <div class="topbar">
      <div style="display: flex; align-items: center;">
        <span class="menu-toggle" onclick="toggleMenu()">☰</span>
        <h2>Welcome, <?php echo htmlspecialchars($firstName); ?> 👨‍🎓</h2>
      </div>
      <div class="university-badge">
        <i class="fas fa-graduation-cap"></i> <?php echo htmlspecialchars($userCourse); ?>
      </div>
    </div>

    <div class="chat-container" id="chatMessages">
      <div class="message bot">
        <div class="bubble">
          <h2>🎓 Welcome to Your AI Professor</h2>
          <p>Greetings, <?php echo htmlspecialchars($firstName); ?>. I am your AI academic advisor for <strong><?php echo htmlspecialchars($userCourse); ?></strong> at the university level.</p>
          
          <h3>📚 How I Can Support Your Learning</h3>
          <ul>
            <li><strong>📖 Explain complex theories</strong> with academic rigor</li>
            <li><strong>🔬 Analyze research methodologies</strong> and scholarly debates</li>
            <li><strong>💡 Provide critical analysis frameworks</strong> for evaluation</li>
            <li><strong>📝 Help with academic writing</strong> and argumentation</li>
            <li><strong>🎯 Generate discussion questions</strong> for deeper engagement</li>
          </ul>
          
          <h3>✨ Try These University-Level Questions</h3>
          <ul>
            <li>"Compare and contrast quantitative vs qualitative research methodologies"</li>
            <li>"Critically evaluate the concept of epistemology in social sciences"</li>
            <li>"How do you conduct a systematic literature review?"</li>
            <li>"What makes a strong thesis statement?"</li>
            <li>"Explain the differences between correlation and causation with examples"</li>
          </ul>
          
          <p><em>What academic topic shall we explore today? I'm here to challenge your thinking and deepen your understanding.</em> 🎓</p>
        </div>
      </div>
    </div>

    <div class="input-area">
      <div class="input-wrapper">
        <textarea id="aiQuestion" placeholder="Ask a university-level academic question..." rows="1"></textarea>
        <button class="send-btn" id="sendBtn" onclick="askAI()">
          <i class="fas fa-paper-plane"></i>
        </button>
      </div>
      <div class="suggestion-chips">
        <div class="chip" onclick="setQuestion('Explain research methodology in social sciences')">📊 Research Methods</div>
        <div class="chip" onclick="setQuestion('What is critical thinking and how do I apply it?')">🧠 Critical Thinking</div>
        <div class="chip" onclick="setQuestion('How to write a literature review?')">📚 Lit Review</div>
        <div class="chip" onclick="setQuestion('Compare qualitative vs quantitative research')">🔬 Methodology</div>
        <div class="chip" onclick="setQuestion('What is a theoretical framework?')">📖 Framework</div>
      </div>
    </div>
  </div>
</div>

<script>
  let typingMessage = null;
  let userContext = null;
  
  // Configure marked for academic formatting
  if (typeof marked !== 'undefined') {
    marked.setOptions({
      breaks: true,
      gfm: true,
      headerIds: false,
      mangle: false
    });
  }
  
  // Load user context
  async function loadUserContext() {
    try {
      const response = await fetch(window.location.href, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ action: 'get_context' })
      });
      const data = await response.json();
      if (data.success) {
        userContext = data.context;
      }
    } catch(e) {
      console.error("Error loading context:", e);
    }
  }
  
  function toggleMenu() {
    document.getElementById("sidebar").classList.toggle("active");
  }

  function setQuestion(text) {
    document.getElementById("aiQuestion").value = text;
    askAI();
  }

  function scrollToBottom() {
    const container = document.getElementById("chatMessages");
    container.scrollTop = container.scrollHeight;
  }

  function addMessage(type, content, isTyping = false) {
    const container = document.getElementById("chatMessages");
    const messageDiv = document.createElement("div");
    messageDiv.className = `message ${type}`;
    const bubble = document.createElement("div");
    bubble.className = "bubble";
    
    if (isTyping) {
      bubble.innerHTML = `<div class="typing-indicator"><span></span><span></span><span></span></div>`;
    } else {
      if (typeof marked !== 'undefined') {
        bubble.innerHTML = marked.parse(content);
      } else {
        let formatted = content
          .replace(/^## (.*?)$/gm, '<h2>$1</h2>')
          .replace(/^### (.*?)$/gm, '<h3>$1</h3>')
          .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
          .replace(/\n/g, '<br>');
        bubble.innerHTML = formatted;
      }
    }
    
    messageDiv.appendChild(bubble);
    container.appendChild(messageDiv);
    scrollToBottom();
    return messageDiv;
  }

  function showTyping() {
    if (typingMessage) typingMessage.remove();
    typingMessage = addMessage("bot", "", true);
  }

  function hideTyping() {
    if (typingMessage) {
      typingMessage.remove();
      typingMessage = null;
    }
  }

  async function askAI() {
    const question = document.getElementById("aiQuestion").value.trim();
    const sendBtn = document.getElementById("sendBtn");
    
    if (question === "") {
      alert("Please enter your academic question");
      return;
    }

    document.getElementById("aiQuestion").value = "";
    document.getElementById("aiQuestion").style.height = "auto";
    addMessage("user", question);
    showTyping();
    sendBtn.disabled = true;

    try {
      const response = await fetch(window.location.href, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ 
          message: question,
          action: 'chat',
          context: userContext || {}
        })
      });
      
      const data = await response.json();
      hideTyping();
      
      if (data.success) {
        addMessage("bot", data.message);
      } else {
        addMessage("bot", "❌ " + (data.message || "Unable to process your request. Please try again."));
      }
    } catch (error) {
      hideTyping();
      console.error("Error:", error);
      addMessage("bot", "❌ Connection error. Please check your internet connection and try again.\n\n**Technical details:** " + error.message);
    } finally {
      sendBtn.disabled = false;
      document.getElementById("aiQuestion").focus();
    }
  }

  // Auto-resize textarea
  const textarea = document.getElementById("aiQuestion");
  textarea.addEventListener("input", function() {
    this.style.height = "auto";
    this.style.height = Math.min(100, this.scrollHeight) + "px";
  });
  
  textarea.addEventListener("keypress", function(e) {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      askAI();
    }
  });

  // Close sidebar on outside click (mobile)
  document.addEventListener("click", function(e) {
    const sidebar = document.getElementById("sidebar");
    const toggle = document.querySelector(".menu-toggle");
    if (window.innerWidth <= 900 && sidebar.classList.contains("active")) {
      if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
        sidebar.classList.remove("active");
      }
    }
  });
  
  // Load user context on page load
  loadUserContext();
</script>
</body>
</html>