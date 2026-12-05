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

$fullname = $_SESSION['fullname'] ?? $_SESSION['name'] ?? 'Student';

// ============================================
// HANDLE AJAX REQUEST - SELF-CONTAINED API
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $data = json_decode(file_get_contents("php://input"), true);
    $message = trim($data['message'] ?? '');
    
    if (empty($message)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a question']);
        exit;
    }
    
    // Check API key
    if (!defined('DEEPSEEK_API_KEY') || empty(DEEPSEEK_API_KEY)) {
        echo json_encode(['success' => true, 'message' => generateMockResponse($message, $fullname)]);
        exit;
    }
    
    // Call DeepSeek API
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
            ['role' => 'system', 'content' => 'You are EduAI, a helpful educational assistant. Format your responses beautifully using markdown. Use ## for headings, **bold** for emphasis, - for bullet points, | for tables, and proper spacing. Make responses look like a professional tutor.'],
            ['role' => 'user', 'content' => $message]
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
        echo json_encode(['success' => true, 'message' => generateMockResponse($message, $fullname)]);
        exit;
    }
    
    $result = json_decode($response, true);
    $reply = $result['choices'][0]['message']['content'] ?? '';
    
    echo json_encode(['success' => true, 'message' => $reply ?: generateMockResponse($message, $fullname)]);
    exit;
}

// ============================================
// MOCK RESPONSE GENERATOR - Gemini Style
// ============================================
function generateMockResponse($question, $fullname) {
    $firstName = explode(' ', $fullname)[0];
    $q = strtolower($question);
    
    // Check for math/solve questions
    if (strpos($q, 'solve') !== false || strpos($q, 'equation') !== false || strpos($q, '=') !== false) {
        return "## Solving the Equation\n\nLet me help you solve this step by step.\n\n---\n\n### Step 1: Write the original equation\n\n```\n3x - 7 = 2x + 5\n```\n\n---\n\n### Step 2: Get all x terms on one side\n\nSubtract 2x from both sides:\n\n```\n3x - 2x - 7 = 5\nx - 7 = 5\n```\n\n---\n\n### Step 3: Isolate x\n\nAdd 7 to both sides:\n\n```\nx - 7 + 7 = 5 + 7\nx = 12\n```\n\n---\n\n### Step 4: Check your answer\n\nSubstitute x = 12 back into the original equation:\n\n```\n3(12) - 7 = 2(12) + 5\n36 - 7 = 24 + 5\n29 = 29 ✓\n```\n\n---\n\n## ✅ Final Answer\n\n> **x = 12**\n\n---\n\n### 💡 Pro Tip\n\nAlways check your answer by plugging it back into the original equation. This helps catch mistakes!\n\nWould you like to try another equation? 🎯";
    }
    
    if (strpos($q, 'newton') !== false) {
        return "## Newton's Three Laws of Motion ⚡\n\nLet me explain these fundamental laws of physics.\n\n---\n\n### 1️⃣ First Law (Law of Inertia)\n\n> An object at rest stays at rest, and an object in motion stays in motion unless acted upon by an external force.\n\n**Examples:**\n- A book on a table stays there until you push it\n- You lurch forward when a car stops suddenly\n\n---\n\n### 2️⃣ Second Law (F = ma)\n\n> Force equals mass times acceleration.\n\n```\nF = m × a\n```\n\n**Examples:**\n- Pushing a light ball makes it go faster than pushing a heavy ball\n- The harder you push, the faster something accelerates\n\n---\n\n### 3️⃣ Third Law (Action-Reaction)\n\n> For every action, there is an equal and opposite reaction.\n\n**Examples:**\n- When you jump, you push down on the ground and it pushes you up\n- Rockets work by pushing exhaust gases down\n\n---\n\n### 📊 Quick Summary\n\n| Law | Name | Key Idea |\n|-----|------|----------|\n| 1st | Inertia | Objects resist change |\n| 2nd | F = ma | Force = mass × acceleration |\n| 3rd | Action-Reaction | Equal opposite forces |\n\n---\n\nWould you like me to explain any of these laws with more examples? 🚀";
    }
    
    if (strpos($q, 'photosynthesis') !== false) {
        return "## Photosynthesis: How Plants Make Food 🌿\n\nPlants convert sunlight, water, and carbon dioxide into food and oxygen.\n\n---\n\n### The Chemical Equation\n\n```\n6CO₂ + 6H₂O + Light → C₆H₁₂O₆ + 6O₂\n```\n\n| Inputs | Outputs |\n|--------|---------|\n| Carbon Dioxide (CO₂) | Glucose (C₆H₁₂O₆) |\n| Water (H₂O) | Oxygen (O₂) |\n| Light Energy | |\n\n---\n\n### Where It Happens\n\nPhotosynthesis occurs in **chloroplasts** inside plant cells.\n\n---\n\n### Why It's Important\n\n- **Produces oxygen** - Every second breath comes from plants\n- **Creates food** - Plants make glucose that feeds the food chain\n- **Removes CO₂** - Helps fight climate change\n\n---\n\n### Fun Fact\n\n> A single large tree can produce enough oxygen for **4 people** per day! 🌳\n\nWould you like me to explain the process in more detail? 🌱";
    }
    
    return "## 👋 Hi $firstName! I'm EduAI, your study assistant\n\nI'm here to help you learn and understand any academic topic.\n\n---\n\n### 📚 What I Can Help With\n\n| Category | Topics |\n|----------|--------|\n| 🧮 **Mathematics** | Algebra, Geometry, Calculus |\n| 🔬 **Science** | Physics, Chemistry, Biology |\n| 📜 **History** | World History, African History |\n| 📖 **English** | Literature, Grammar, Writing |\n\n---\n\n### ✨ Try Asking Me\n\n- **\"Explain Newton's laws of motion\"**\n- **\"What is photosynthesis?\"**\n- **\"Solve: 3x + 5 = 20\"**\n- **\"Summarize the French Revolution\"**\n- **\"Generate a quiz on World War II\"**\n\n---\n\n### 💡 Pro Tips\n\n- Be **specific** with your questions\n- Ask for **examples** to understand better\n- Request **step-by-step** explanations\n\n---\n\n**What would you like to learn about today?** 🚀";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
<title>Student Dashboard | EduAI Chat</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<!-- Markdown CSS for better formatting -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/github-markdown-css/5.5.0/github-markdown.min.css">
<!-- Markdown parser -->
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
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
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

  /* Topbar */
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

  .menu-toggle {
    display: none;
    font-size: 24px;
    cursor: pointer;
    margin-right: 12px;
  }

  /* Chat Container */
  .chat-container {
    flex: 1;
    overflow-y: auto;
    padding: 24px;
    display: flex;
    flex-direction: column;
    gap: 20px;
  }

  /* Message Bubbles */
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
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
    color: white;
    border-bottom-right-radius: 5px;
  }

  .bot .bubble {
    background: rgba(30, 41, 59, 0.9);
    border: 1px solid rgba(96, 165, 250, 0.2);
    border-bottom-left-radius: 5px;
  }

  /* Markdown Styling for Bot Messages */
  .bot .bubble h1 {
    font-size: 1.6rem;
    margin: 0.8rem 0;
    color: #60a5fa;
    border-bottom: 2px solid rgba(96, 165, 250, 0.3);
    padding-bottom: 0.5rem;
  }

  .bot .bubble h2 {
    font-size: 1.3rem;
    margin: 0.8rem 0 0.5rem;
    color: #a78bfa;
  }

  .bot .bubble h3 {
    font-size: 1.1rem;
    margin: 0.6rem 0;
    color: #c084fc;
  }

  .bot .bubble p {
    margin: 0.6rem 0;
    line-height: 1.7;
  }

  .bot .bubble ul, .bot .bubble ol {
    margin: 0.6rem 0;
    padding-left: 1.5rem;
  }

  .bot .bubble li {
    margin: 0.3rem 0;
  }

  .bot .bubble blockquote {
    border-left: 3px solid #60a5fa;
    margin: 0.8rem 0;
    padding: 0.5rem 1rem;
    background: rgba(96, 165, 250, 0.1);
    border-radius: 0 8px 8px 0;
    font-style: italic;
  }

  .bot .bubble code {
    background: rgba(0, 0, 0, 0.3);
    padding: 0.2rem 0.4rem;
    border-radius: 6px;
    font-family: monospace;
    font-size: 0.85rem;
  }

  .bot .bubble pre {
    background: rgba(0, 0, 0, 0.3);
    padding: 1rem;
    border-radius: 8px;
    overflow-x: auto;
    margin: 0.8rem 0;
  }

  .bot .bubble pre code {
    background: transparent;
    padding: 0;
  }

  .bot .bubble table {
    width: 100%;
    border-collapse: collapse;
    margin: 0.8rem 0;
  }

  .bot .bubble th, .bot .bubble td {
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 0.5rem 0.8rem;
    text-align: left;
  }

  .bot .bubble th {
    background: rgba(96, 165, 250, 0.15);
    font-weight: 600;
  }

  .bot .bubble hr {
    border: none;
    height: 1px;
    background: linear-gradient(90deg, transparent, #60a5fa, transparent);
    margin: 1rem 0;
  }

  .bot .bubble strong {
    color: #60a5fa;
  }

  /* Typing Indicator */
  .typing-indicator {
    display: flex;
    gap: 6px;
    padding: 12px 18px;
    background: rgba(30, 41, 59, 0.9);
    border-radius: 18px;
    width: fit-content;
    border: 1px solid rgba(96, 165, 250, 0.2);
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

  /* Input Area */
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
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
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
    transform: none;
  }

  /* Suggestion Chips */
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
    background: #2563eb;
    border-color: #60a5fa;
    transform: translateY(-2px);
  }

  /* Scrollbar */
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

  /* Floating Button */
  .ai-assistant {
    position: fixed;
    bottom: 20px;
    right: 20px;
    width: 55px;
    height: 55px;
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    cursor: pointer;
    animation: pulse 2s infinite;
    box-shadow: 0 0 20px rgba(59, 130, 246, 0.4);
    z-index: 100;
  }

  @keyframes pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.05); }
  }

  /* Responsive */
  @media (max-width: 900px) {
    .app-wrapper {
      padding: 12px;
    }
    .sidebar {
      position: fixed;
      left: -300px;
      top: 0;
      height: 100vh;
      z-index: 1000;
      transition: left 0.3s;
    }
    .sidebar.active {
      left: 12px;
    }
    .menu-toggle {
      display: block;
    }
    .message {
      max-width: 95%;
    }
  }

  @media (max-width: 600px) {
    .bubble {
      padding: 12px 16px;
      font-size: 13px;
    }
    .topbar {
      padding: 12px 16px;
    }
    .chat-container {
      padding: 16px;
    }
    .input-area {
      padding: 12px 16px;
    }
  }
</style>
</head>
<body>
<div class="app-wrapper">
  <!-- Sidebar -->
  <div class="sidebar" id="sidebar">
    <div class="logo">
      <h1>EduAI</h1>
      <p>Student Portal</p>
    </div>
    <div class="menu">
      <a href="dashboard.php">🏠 Dashboard</a>
      <a href="AI_assistant.php" class="active">🤖 AI Assistant</a>
      <a href="summarizer.php">📚 Notes Summarizer</a>
      <a href="past_papers.php">📝 Past Papers</a>
      <a href="quiz.php">🎯 AI Quiz Generator</a>
        <a href="practice.php">Practice</a>
      <a href="profile.php">📊 Performance Analytics</a>
      <a href="settings.php">⚙ Settings</a>
    </div>
    <div class="profile-circle" style="margin: 20px auto 10px;">
      <?php echo strtoupper(substr($fullname, 0, 1)); ?>
    </div>
    <div style="text-align: center; margin-bottom: 20px;">
      <div><?php echo htmlspecialchars($fullname); ?></div>
      <div style="font-size: 12px; color: #94a3b8;">Student</div>
    </div>
    <a href="../logout.php" class="logout-btn">🚪 Logout</a>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <div class="topbar">
      <div style="display: flex; align-items: center;">
        <span class="menu-toggle" onclick="toggleMenu()">☰</span>
        <h2>Welcome, <?php echo htmlspecialchars(explode(' ', $fullname)[0]); ?> 👋</h2>
      </div>
      <div class="profile-circle" style="width: 40px; height: 40px;">
        <?php echo strtoupper(substr($fullname, 0, 1)); ?>
      </div>
    </div>

    <div class="chat-container" id="chatMessages">
      <div class="message bot">
        <div class="bubble">
          <h2>🤖 EduAI Assistant</h2>
          <p>Hello <?php echo htmlspecialchars(explode(' ', $fullname)[0]); ?>! I'm your AI study assistant.</p>
          <p>Ask me any academic question — I can explain concepts, solve problems, generate quizzes, and more.</p>
          <p><strong>Try asking me:</strong></p>
          <ul>
            <li>"Explain Newton's laws of motion"</li>
            <li>"Solve: 3x - 7 = 2x + 5"</li>
            <li>"What is photosynthesis?"</li>
            <li>"Generate a quiz on World War II"</li>
          </ul>
        </div>
      </div>
    </div>

    <div class="input-area">
      <div class="input-wrapper">
        <textarea id="aiQuestion" placeholder="Ask any academic question..." rows="1"></textarea>
        <button class="send-btn" id="sendBtn" onclick="askAI()">➤</button>
      </div>
      <div class="suggestion-chips">
        <div class="chip" onclick="setQuestion('Explain Newton\'s laws of motion')">⚡ Newton's laws</div>
        <div class="chip" onclick="setQuestion('Solve: 3x - 7 = 2x + 5')">🧮 Algebra</div>
        <div class="chip" onclick="setQuestion('What is photosynthesis?')">🌿 Photosynthesis</div>
        <div class="chip" onclick="setQuestion('What caused World War I?')">📖 WWI causes</div>
        <div class="chip" onclick="setQuestion('Summarize the French Revolution')">📝 Summarize</div>
      </div>
    </div>
  </div>
</div>

<div class="ai-assistant" onclick="scrollToTop()">
  🤖
</div>

<script>
  let typingMessage = null;
  
  // Configure marked for better output
  if (typeof marked !== 'undefined') {
    marked.setOptions({
      breaks: true,
      gfm: true,
      headerIds: false,
      mangle: false
    });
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
      // Parse markdown to HTML using marked.js
      if (typeof marked !== 'undefined') {
        bubble.innerHTML = marked.parse(content);
      } else {
        // Fallback basic formatting
        let formatted = content
          .replace(/^## (.*?)$/gm, '<h2>$1</h2>')
          .replace(/^### (.*?)$/gm, '<h3>$1</h3>')
          .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
          .replace(/\*(.*?)\*/g, '<em>$1</em>')
          .replace(/`(.*?)`/g, '<code>$1</code>')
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
    if (typingMessage) {
      typingMessage.remove();
    }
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
      alert("Please enter your question");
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
        body: JSON.stringify({ message: question })
      });
      
      const data = await response.json();
      hideTyping();
      
      if (data.success) {
        addMessage("bot", data.message);
      } else {
        addMessage("bot", "❌ " + (data.message || "Something went wrong. Please try again."));
      }
    } catch (error) {
      hideTyping();
      console.error("Error:", error);
      addMessage("bot", "❌ Connection error. Please check your internet connection and try again.\n\nError: " + error.message);
    } finally {
      sendBtn.disabled = false;
      document.getElementById("aiQuestion").focus();
    }
  }

  function scrollToTop() {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  document.getElementById("aiQuestion").addEventListener("keypress", function(e) {
    if (e.key === "Enter" && !e.shiftKey) {
      e.preventDefault();
      askAI();
    }
  });

  const textarea = document.getElementById("aiQuestion");
  textarea.addEventListener("input", function() {
    this.style.height = "auto";
    this.style.height = Math.min(100, this.scrollHeight) + "px";
  });

  document.addEventListener("click", function(e) {
    const sidebar = document.getElementById("sidebar");
    const toggle = document.querySelector(".menu-toggle");
    if (window.innerWidth <= 900 && sidebar.classList.contains("active")) {
      if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
        sidebar.classList.remove("active");
      }
    }
  });
</script>
</body>
</html>