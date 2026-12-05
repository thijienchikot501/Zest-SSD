<?php
// chat.php - Zest AI Dashboard for InfinityFree
// No external dependencies, works with InfinityFree's PHP 7.4+

session_start();

// Configuration for InfinityFree
// Get your Gemini API key from: https://aistudio.google.com/
define('GEMINI_API_KEY', 'YOUR_GEMINI_API_KEY_HERE'); // <<< REPLACE THIS!

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH'])) {
    header('Content-Type: application/json');
    
    $input = json_decode(file_get_contents('php://input'), true);
    $message = $input['message'] ?? '';
    $history = $input['history'] ?? [];
    
    // Simple cache using file system (works on InfinityFree)
    $cacheDir = __DIR__ . '/ai_cache/';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    
    $cacheKey = md5($message . json_encode(array_slice($history, -3)));
    $cacheFile = $cacheDir . $cacheKey . '.txt';
    
    // Check cache (1 hour expiry)
    if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 3600)) {
        $cachedResponse = @file_get_contents($cacheFile);
        if ($cachedResponse) {
            echo json_encode(['success' => true, 'response' => $cachedResponse, 'cached' => true]);
            exit;
        }
    }
    
    // Call Gemini API
    $response = callGeminiAPI($message, $history);
    
    if ($response['success']) {
        @file_put_contents($cacheFile, $response['response']);
    }
    
    echo json_encode($response);
    exit;
}

function callGeminiAPI($message, $history) {
    $apiKey = GEMINI_API_KEY;
    
    // Check if API key is configured
    if ($apiKey === 'YOUR_GEMINI_API_KEY_HERE' || empty($apiKey)) {
        return [
            'success' => true, 
            'response' => "⚠️ **Gemini API key not configured!**\n\nPlease add your Gemini API key to the chat.php file.\n\n1. Get a free API key from https://aistudio.google.com/\n2. Edit chat.php and replace `YOUR_GEMINI_API_KEY_HERE` with your key\n\nOnce configured, I'll be able to help you with:\n• Mathematics & Science\n• Past paper analysis\n• Study strategies\n• Document analysis\n\nFor now, here's a study tip: **Practice active recall** - test yourself instead of just re-reading notes! 📚",
            'fallback' => true
        ];
    }
    
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent?key=" . $apiKey;
    
    $systemPrompt = "You are Zest AI, a friendly educational assistant for secondary school students (Forms 1-4). " .
                    "Help with: Math, Science (Biology, Chemistry, Physics), English, History, Geography, " .
                    "Past papers, Study strategies, Exam preparation. " .
                    "Be encouraging, clear, and provide step-by-step explanations. Use emojis occasionally for engagement. " .
                    "Keep responses helpful but concise for students.";
    
    $messages = [
        ['role' => 'user', 'parts' => [['text' => $systemPrompt]]],
        ['role' => 'model', 'parts' => [['text' => "Hi! I'm Zest AI, your study assistant. I'm ready to help with homework, exam prep, and understanding difficult topics! What would you like to learn today? 🎓"]]]
    ];
    
    // Add conversation history (last 5 exchanges for context)
    $recentHistory = array_slice($history, -10);
    foreach ($recentHistory as $exchange) {
        $messages[] = [
            'role' => $exchange['role'] === 'user' ? 'user' : 'model',
            'parts' => [['text' => $exchange['content']]]
        ];
    }
    
    $messages[] = ['role' => 'user', 'parts' => [['text' => $message]]];
    
    $payload = [
        'contents' => $messages,
        'generationConfig' => [
            'temperature' => 0.7,
            'maxOutputTokens' => 2048,
            'topP' => 0.95
        ]
    ];
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // InfinityFree sometimes needs this
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    
    if ($curlError) {
        return ['success' => true, 'response' => "🔌 I'm having trouble connecting to the AI service. Please try again in a moment. In the meantime, remember: **Consistent small study sessions** are more effective than cramming! 📚"];
    }
    
    if ($httpCode === 200) {
        $data = json_decode($response, true);
        if (isset($data['candidates'][0]['content']['parts'][0]['text'])) {
            $aiResponse = $data['candidates'][0]['content']['parts'][0]['text'];
            return ['success' => true, 'response' => $aiResponse];
        }
    }
    
    // Fallback helpful response
    return [
        'success' => true, 
        'response' => "I'm here to help! While I process your request, here's a quick study tip:\n\n**The Pomodoro Technique** 🍅\n• Study for 25 minutes\n• Take a 5-minute break\n• Repeat 4 times, then take a longer break\n\nThis helps maintain focus and prevents burnout! What subject are you studying? I can give more specific advice."
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Zest AI - Smart Study Assistant</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* ============================================
           ZEST AI - MODERN DASHBOARD CSS (InfinityFree Optimized)
           ============================================ */
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --secondary: #10b981;
            --accent: #f59e0b;
            --dark: #0f172a;
            --darker: #020617;
            --light: #f8fafc;
            --gray: #64748b;
            --gray-light: #e2e8f0;
            --danger: #ef4444;
            --success: #22c55e;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            overflow: hidden;
        }

        .app-container {
            display: flex;
            height: 100vh;
            background: var(--dark);
            position: relative;
        }

        /* Sidebar */
        .sidebar {
            width: 280px;
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(10px);
            border-right: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            flex-direction: column;
            transition: all 0.3s ease;
        }

        .logo {
            padding: 30px 24px;
            font-size: 1.5rem;
            font-weight: 800;
            display: flex;
            align-items: center;
            gap: 10px;
            background: linear-gradient(135deg, #fff 0%, var(--primary) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .logo i {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-size: 1.8rem;
        }

        .badge {
            font-size: 0.7rem;
            background: rgba(99, 102, 241, 0.2);
            padding: 2px 8px;
            border-radius: 20px;
            -webkit-text-fill-color: var(--primary);
        }

        .nav-menu {
            flex: 1;
            padding: 24px;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            margin: 4px 0;
            color: var(--gray-light);
            text-decoration: none;
            border-radius: 12px;
            transition: all 0.2s;
            cursor: pointer;
            position: relative;
        }

        .nav-item:hover {
            background: rgba(99, 102, 241, 0.1);
            color: white;
        }

        .nav-item.active {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), rgba(16, 185, 129, 0.1));
            color: var(--primary);
            border-left: 3px solid var(--primary);
        }

        .nav-item i {
            width: 24px;
            font-size: 1.2rem;
        }

        .notification {
            position: absolute;
            right: 16px;
            background: var(--primary);
            color: white;
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .model-status {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            color: var(--gray-light);
            margin-bottom: 16px;
        }

        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
        }

        .status-dot.online {
            background: var(--success);
            box-shadow: 0 0 8px var(--success);
        }

        .clear-cache-btn {
            width: 100%;
            padding: 10px;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: var(--danger);
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .clear-cache-btn:hover {
            background: rgba(239, 68, 68, 0.2);
        }

        /* Main Content */
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: var(--dark);
            overflow: hidden;
        }

        .view {
            display: none;
            flex: 1;
            flex-direction: column;
            overflow: hidden;
        }

        .view.active {
            display: flex;
        }

        /* Chat Header */
        .chat-header {
            padding: 20px 32px;
            background: rgba(15, 23, 42, 0.8);
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header-info h2 {
            color: white;
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .pro-badge {
            font-size: 0.7rem;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            padding: 4px 12px;
            border-radius: 20px;
            font-weight: 500;
        }

        .header-info p {
            color: var(--gray);
            margin-top: 4px;
            font-size: 0.85rem;
        }

        .new-chat-btn {
            background: rgba(99, 102, 241, 0.2);
            border: none;
            padding: 10px 16px;
            border-radius: 8px;
            color: white;
            cursor: pointer;
            transition: all 0.2s;
        }

        .new-chat-btn:hover {
            background: var(--primary);
        }

        /* Messages */
        .messages-container {
            flex: 1;
            overflow-y: auto;
            padding: 24px 32px;
        }

        .welcome-screen {
            text-align: center;
            padding: 60px 20px;
            color: white;
        }

        .welcome-icon {
            font-size: 4rem;
            margin-bottom: 20px;
        }

        .suggestions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            max-width: 800px;
            margin: 30px auto 0;
        }

        .suggestion-card {
            background: rgba(255, 255, 255, 0.05);
            padding: 20px;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.2s;
            text-align: center;
        }

        .suggestion-card:hover {
            background: rgba(99, 102, 241, 0.2);
            transform: translateY(-4px);
        }

        .suggestion-card i {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 10px;
            display: block;
        }

        .message {
            margin-bottom: 20px;
            display: flex;
            gap: 12px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .message.user {
            flex-direction: row-reverse;
        }

        .message-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .message.user .message-avatar {
            background: linear-gradient(135deg, var(--accent), #ef4444);
        }

        .message-content {
            max-width: 70%;
            background: rgba(255, 255, 255, 0.05);
            padding: 12px 20px;
            border-radius: 18px;
            border-top-left-radius: 4px;
            color: white;
            line-height: 1.5;
        }

        .message.user .message-content {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-top-right-radius: 4px;
            border-top-left-radius: 18px;
        }

        .message-content pre {
            background: #1e293b;
            padding: 12px;
            border-radius: 8px;
            overflow-x: auto;
            margin: 10px 0;
            font-size: 0.85rem;
        }

        .cache-badge {
            display: inline-block;
            background: rgba(16, 185, 129, 0.2);
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.65rem;
            margin-left: 8px;
        }

        /* Input Area */
        .input-area {
            padding: 20px 32px 32px;
            background: rgba(15, 23, 42, 0.95);
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .input-container {
            display: flex;
            gap: 12px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 16px;
            padding: 8px;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .input-container textarea {
            flex: 1;
            background: transparent;
            border: none;
            padding: 12px;
            color: white;
            font-family: inherit;
            font-size: 0.95rem;
            resize: none;
            outline: none;
        }

        .input-container textarea::placeholder {
            color: var(--gray);
        }

        .input-actions {
            display: flex;
            gap: 8px;
            align-items: flex-end;
        }

        .send-btn {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border: none;
            color: white;
            cursor: pointer;
            transition: all 0.2s;
        }

        .send-btn:hover {
            transform: scale(1.05);
        }

        .input-hints {
            display: flex;
            gap: 16px;
            margin-top: 12px;
            font-size: 0.7rem;
            color: var(--gray);
            flex-wrap: wrap;
        }

        /* Stats Cards */
        .dashboard-header, .settings-header {
            padding: 24px 32px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            padding: 24px 32px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.05);
            padding: 24px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .stat-card i {
            font-size: 2.5rem;
            color: var(--primary);
        }

        .stat-info h3 {
            font-size: 1.8rem;
            color: white;
        }

        .stat-info p {
            color: var(--gray);
            font-size: 0.85rem;
        }

        .settings-group {
            padding: 24px 32px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .setting-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            color: white;
            flex-wrap: wrap;
            gap: 10px;
        }

        .danger-btn {
            background: rgba(239, 68, 68, 0.2);
            border: 1px solid var(--danger);
            padding: 8px 16px;
            border-radius: 6px;
            color: var(--danger);
            cursor: pointer;
        }

        /* Loading */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }

        .loading-spinner {
            text-align: center;
            color: white;
        }

        .loading-spinner i {
            font-size: 3rem;
            animation: pulse 1s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: var(--primary);
            color: white;
            padding: 12px 24px;
            border-radius: 8px;
            z-index: 10000;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from { transform: translateY(100px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Typing Indicator */
        .typing-indicator {
            display: inline-flex;
            gap: 4px;
            padding: 8px;
        }

        .typing-indicator span {
            width: 8px;
            height: 8px;
            background: var(--gray);
            border-radius: 50%;
            animation: bounce 1.4s infinite;
        }

        @keyframes bounce {
            0%, 60%, 100% { transform: translateY(0); }
            30% { transform: translateY(-10px); }
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                width: 80px;
            }
            .sidebar span:not(.badge) {
                display: none;
            }
            .message-content {
                max-width: 85%;
            }
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .chat-header {
                padding: 15px 20px;
            }
            .messages-container {
                padding: 16px;
            }
            .input-area {
                padding: 15px 20px 20px;
            }
        }

        @media (max-width: 480px) {
            .sidebar {
                width: 70px;
            }
            .logo {
                padding: 20px 12px;
                justify-content: center;
            }
            .logo span {
                display: none;
            }
            .nav-menu {
                padding: 12px;
            }
            .nav-item {
                justify-content: center;
            }
            .nav-item span {
                display: none;
            }
        }
    </style>
</head>
<body>

<div class="app-container">
    
    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div class="logo">
            <i class="fas fa-bolt"></i>
            <span>Zest AI</span>
            <span class="badge">v2.0</span>
        </div>
        
        <nav class="nav-menu">
            <div class="nav-item active" data-view="chat">
                <i class="fas fa-comment-dots"></i>
                <span>Chat Assistant</span>
                <span class="notification">AI</span>
            </div>
            <div class="nav-item" data-view="dashboard">
                <i class="fas fa-chart-line"></i>
                <span>Analytics</span>
            </div>
            <div class="nav-item" data-view="settings">
                <i class="fas fa-sliders-h"></i>
                <span>Settings</span>
            </div>
        </nav>
        
        <div class="sidebar-footer">
            <div class="model-status">
                <i class="fas fa-microchip"></i>
                <span>Gemini AI</span>
                <div class="status-dot online"></div>
            </div>
            <button class="clear-cache-btn" onclick="clearAllCache()">
                <i class="fas fa-broom"></i> Clear Cache
            </button>
        </div>
    </aside>
    
    <!-- MAIN CONTENT -->
    <main class="main-content">
        
        <!-- CHAT VIEW -->
        <div id="chatView" class="view active">
            <div class="chat-header">
                <div class="header-info">
                    <h2>
                        <i class="fas fa-robot"></i> 
                        Zest AI Assistant
                        <span class="pro-badge">Powered by Gemini</span>
                    </h2>
                    <p>Your intelligent study companion for secondary education</p>
                </div>
                <div class="header-actions">
                    <button onclick="startNewChat()" class="new-chat-btn">
                        <i class="fas fa-plus"></i> New Chat
                    </button>
                </div>
            </div>
            
            <div class="messages-container" id="messagesContainer">
                <div class="welcome-screen" id="welcomeScreen">
                    <div class="welcome-icon">
                        <i class="fas fa-graduation-cap"></i>
                    </div>
                    <h3>Welcome to Zest AI</h3>
                    <p>I'm here to help you with your studies. Ask me anything about:</p>
                    <div class="suggestions-grid">
                        <div class="suggestion-card" onclick="askSuggestion('Solve this equation: 3x + 7 = 22')">
                            <i class="fas fa-calculator"></i>
                            <span>Mathematics</span>
                        </div>
                        <div class="suggestion-card" onclick="askSuggestion('Explain photosynthesis step by step')">
                            <i class="fas fa-flask"></i>
                            <span>Science</span>
                        </div>
                        <div class="suggestion-card" onclick="askSuggestion('How to prepare for KCSE exams?')">
                            <i class="fas fa-file-alt"></i>
                            <span>Exam Tips</span>
                        </div>
                        <div class="suggestion-card" onclick="askSuggestion('Give me effective study techniques')">
                            <i class="fas fa-brain"></i>
                            <span>Study Tips</span>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="input-area">
                <div class="input-container">
                    <textarea id="messageInput" placeholder="Ask me anything... Solve problems, explain concepts, or get study help..." rows="1" onkeydown="handleInputKeydown(event)"></textarea>
                    <div class="input-actions">
                        <button onclick="sendMessage()" class="send-btn">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>
                </div>
                <div class="input-hints">
                    <span><i class="fas fa-bolt"></i> Fast AI responses</span>
                    <span><i class="fas fa-database"></i> Smart caching</span>
                    <span><i class="fas fa-graduation-cap"></i> Form 1-4 Curriculum</span>
                </div>
            </div>
        </div>
        
        <!-- DASHBOARD VIEW -->
        <div id="dashboardView" class="view">
            <div class="dashboard-header">
                <h2><i class="fas fa-chart-line"></i> Analytics Dashboard</h2>
                <p>Your learning insights and statistics</p>
            </div>
            <div class="stats-grid">
                <div class="stat-card">
                    <i class="fas fa-comments"></i>
                    <div class="stat-info">
                        <h3 id="totalMessages">0</h3>
                        <p>Total Messages</p>
                    </div>
                </div>
                <div class="stat-card">
                    <i class="fas fa-bolt"></i>
                    <div class="stat-info">
                        <h3 id="cacheHits">0</h3>
                        <p>Cache Efficiency</p>
                    </div>
                </div>
                <div class="stat-card">
                    <i class="fas fa-hourglass-half"></i>
                    <div class="stat-info">
                        <h3 id="avgResponse">0</h3>
                        <p>Avg Response (s)</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- SETTINGS VIEW -->
        <div id="settingsView" class="view">
            <div class="settings-header">
                <h2><i class="fas fa-sliders-h"></i> Preferences</h2>
            </div>
            <div class="settings-group">
                <label class="setting-item">
                    <span><i class="fas fa-database"></i> Enable Caching (Faster responses)</span>
                    <input type="checkbox" id="cacheToggle" checked>
                </label>
                <div class="setting-item">
                    <span><i class="fas fa-trash"></i> Clear All Data</span>
                    <button onclick="clearAllUserData()" class="danger-btn">Clear Data</button>
                </div>
            </div>
        </div>
        
    </main>
</div>

<!-- LOADING OVERLAY -->
<div id="loadingOverlay" class="loading-overlay" style="display: none;">
    <div class="loading-spinner">
        <i class="fas fa-brain"></i>
        <p>Zest AI is thinking...</p>
    </div>
</div>

<script>
    // ============================================
    // ZEST AI - COMPLETE JAVASCRIPT
    // ============================================
    
    let currentChatId = Date.now().toString();
    let messageHistory = [];
    let responseTimes = [];
    
    // Cache management
    const cache = {
        prefix: 'zest_ai_',
        
        set(key, value, ttl = 3600000) {
            try {
                const item = { value: value, timestamp: Date.now(), ttl: ttl };
                localStorage.setItem(this.prefix + key, JSON.stringify(item));
                updateCacheStats();
            } catch(e) { console.log('Cache set failed', e); }
        },
        
        get(key) {
            try {
                const item = localStorage.getItem(this.prefix + key);
                if (!item) return null;
                const data = JSON.parse(item);
                if (Date.now() - data.timestamp > data.ttl) {
                    localStorage.removeItem(this.prefix + key);
                    return null;
                }
                updateCacheStats(true);
                return data.value;
            } catch(e) { return null; }
        },
        
        clear() {
            Object.keys(localStorage).forEach(key => {
                if (key.startsWith(this.prefix)) localStorage.removeItem(key);
            });
            showToast('Cache cleared successfully', 'success');
            updateCacheStats();
        }
    };
    
    // Initialize
    document.addEventListener('DOMContentLoaded', () => {
        loadSettings();
        loadChatHistory();
        updateStats();
        
        document.querySelectorAll('.nav-item').forEach(item => {
            item.addEventListener('click', () => switchView(item.dataset.view));
        });
        
        document.getElementById('cacheToggle')?.addEventListener('change', toggleCache);
        
        const textarea = document.getElementById('messageInput');
        textarea.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 150) + 'px';
        });
    });
    
    async function sendMessage() {
        const input = document.getElementById('messageInput');
        const message = input.value.trim();
        if (!message) return;
        
        addMessage(message, 'user');
        input.value = '';
        input.style.height = 'auto';
        
        const welcomeScreen = document.getElementById('welcomeScreen');
        if (welcomeScreen) welcomeScreen.style.display = 'none';
        
        const cacheEnabled = localStorage.getItem('cache_enabled') !== 'false';
        let cachedResponse = null;
        
        if (cacheEnabled) {
            const cacheKey = btoa(unescape(encodeURIComponent(message))).substring(0, 100);
            cachedResponse = cache.get(cacheKey);
            if (cachedResponse) {
                addMessage(cachedResponse, 'bot', true);
                updateResponseTime(0);
                return;
            }
        }
        
        showLoading();
        const startTime = Date.now();
        
        try {
            const response = await fetch(window.location.href, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    message: message,
                    history: messageHistory.slice(-10),
                    chat_id: currentChatId
                })
            });
            
            const data = await response.json();
            const responseTime = (Date.now() - startTime) / 1000;
            
            if (data.success) {
                addMessage(data.response, 'bot');
                updateResponseTime(responseTime);
                
                if (cacheEnabled) {
                    const cacheKey = btoa(unescape(encodeURIComponent(message))).substring(0, 100);
                    cache.set(cacheKey, data.response);
                }
                
                messageHistory.push({ role: 'user', content: message });
                messageHistory.push({ role: 'assistant', content: data.response });
                saveChatHistory();
            } else {
                addMessage('Sorry, I encountered an error. Please try again.', 'bot');
            }
        } catch (error) {
            addMessage('Network error. Please check your connection and try again.', 'bot');
        } finally {
            hideLoading();
        }
    }
    
    function addMessage(content, sender, fromCache = false) {
        const container = document.getElementById('messagesContainer');
        const messageDiv = document.createElement('div');
        messageDiv.className = `message ${sender}`;
        
        const avatarIcon = sender === 'user' ? 'fa-user-graduate' : 'fa-robot';
        const cacheBadge = fromCache ? '<span class="cache-badge"><i class="fas fa-database"></i> Cached</span>' : '';
        
        // Format content - handle markdown-style formatting
        let formattedContent = content;
        formattedContent = formattedContent.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
        formattedContent = formattedContent.replace(/\*(.*?)\*/g, '<em>$1</em>');
        formattedContent = formattedContent.replace(/`([^`]+)`/g, '<code>$1</code>');
        formattedContent = formattedContent.replace(/\n/g, '<br>');
        
        messageDiv.innerHTML = `
            <div class="message-avatar">
                <i class="fas ${avatarIcon}"></i>
            </div>
            <div class="message-content">
                ${formattedContent}
                ${cacheBadge}
            </div>
        `;
        
        container.appendChild(messageDiv);
        container.scrollTop = container.scrollHeight;
        updateMessageCount();
    }
    
    function saveChatHistory() {
        try {
            const chats = JSON.parse(localStorage.getItem('zest_chats') || '[]');
            const existingIndex = chats.findIndex(c => c.id === currentChatId);
            
            if (existingIndex >= 0) {
                chats[existingIndex] = { id: currentChatId, messages: messageHistory, timestamp: Date.now() };
            } else {
                chats.push({ id: currentChatId, messages: messageHistory, timestamp: Date.now() });
            }
            
            if (chats.length > 20) chats.shift();
            localStorage.setItem('zest_chats', JSON.stringify(chats));
        } catch(e) { console.log('Save failed', e); }
    }
    
    function loadChatHistory() {
        try {
            const chats = JSON.parse(localStorage.getItem('zest_chats') || '[]');
            const lastChat = chats[chats.length - 1];
            
            if (lastChat && lastChat.messages && lastChat.messages.length > 0) {
                currentChatId = lastChat.id;
                messageHistory = lastChat.messages;
                
                const container = document.getElementById('messagesContainer');
                container.innerHTML = '';
                messageHistory.forEach(msg => {
                    addMessage(msg.content, msg.role === 'user' ? 'user' : 'bot');
                });
            }
        } catch(e) { console.log('Load failed', e); }
    }
    
    function startNewChat() {
        currentChatId = Date.now().toString();
        messageHistory = [];
        const container = document.getElementById('messagesContainer');
        container.innerHTML = `
            <div class="welcome-screen" id="welcomeScreen">
                <div class="welcome-icon"><i class="fas fa-graduation-cap"></i></div>
                <h3>Welcome to Zest AI</h3>
                <p>Start a new conversation! How can I help you today?</p>
                <div class="suggestions-grid">
                    <div class="suggestion-card" onclick="askSuggestion('Solve a math problem')"><i class="fas fa-calculator"></i><span>Mathematics</span></div>
                    <div class="suggestion-card" onclick="askSuggestion('Explain a science concept')"><i class="fas fa-flask"></i><span>Science</span></div>
                    <div class="suggestion-card" onclick="askSuggestion('Study strategies for exams')"><i class="fas fa-brain"></i><span>Study Tips</span></div>
                </div>
            </div>`;
        showToast('New chat started', 'info');
    }
    
    function switchView(view) {
        document.querySelectorAll('.view').forEach(v => v.classList.remove('active'));
        document.getElementById(`${view}View`).classList.add('active');
        
        document.querySelectorAll('.nav-item').forEach(item => {
            item.classList.remove('active');
            if (item.dataset.view === view) item.classList.add('active');
        });
    }
    
    function updateStats() {
        const totalMessages = document.querySelectorAll('.message').length;
        document.getElementById('totalMessages').textContent = totalMessages;
        updateCacheStats();
    }
    
    function updateCacheStats(isHit = false) {
        try {
            let hits = parseInt(localStorage.getItem('cache_hits') || '0');
            let misses = parseInt(localStorage.getItem('cache_misses') || '0');
            
            if (isHit) hits++;
            const total = hits + misses;
            const efficiency = total > 0 ? ((hits / total) * 100).toFixed(1) : 0;
            
            const cacheEl = document.getElementById('cacheHits');
            if (cacheEl) cacheEl.textContent = `${efficiency}%`;
            
            localStorage.setItem('cache_hits', hits);
        } catch(e) {}
    }
    
    function updateMessageCount() {
        const count = document.querySelectorAll('.message').length;
        const statsEl = document.getElementById('totalMessages');
        if (statsEl) statsEl.textContent = count;
    }
    
    function updateResponseTime(time) {
        responseTimes.push(time);
        if (responseTimes.length > 10) responseTimes.shift();
        const avg = responseTimes.reduce((a, b) => a + b, 0) / responseTimes.length;
        const avgEl = document.getElementById('avgResponse');
        if (avgEl) avgEl.textContent = avg.toFixed(1);
    }
    
    function loadSettings() {
        const cacheEnabled = localStorage.getItem('cache_enabled') !== 'false';
        const cacheToggle = document.getElementById('cacheToggle');
        if (cacheToggle) cacheToggle.checked = cacheEnabled;
    }
    
    function toggleCache(e) {
        localStorage.setItem('cache_enabled', e.target.checked);
        showToast(`Cache ${e.target.checked ? 'enabled' : 'disabled'}`, 'info');
    }
    
    function clearAllCache() {
        cache.clear();
        showToast('Cache cleared!', 'success');
    }
    
    function clearAllUserData() {
        if (confirm('⚠️ This will delete all your chats and settings. Are you sure?')) {
            localStorage.clear();
            location.reload();
        }
    }
    
    function askSuggestion(topic) {
        document.getElementById('messageInput').value = topic;
        sendMessage();
    }
    
    function handleInputKeydown(event) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            sendMessage();
        }
    }
    
    function showLoading() {
        document.getElementById('loadingOverlay').style.display = 'flex';
    }
    
    function hideLoading() {
        document.getElementById('loadingOverlay').style.display = 'none';
    }
    
    function showToast(message, type = 'info') {
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = `<i class="fas fa-${type === 'success' ? 'check-circle' : 'info-circle'}"></i> ${message}`;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }
</script>
</body>
</html>