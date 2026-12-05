<?php
// chat-helper.php - Working PHP Chat Interface
session_start();

// Simple auth check
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.php');
    exit();
}

$userName = $_SESSION['name'] ?? $_SESSION['email'] ?? 'Student';
$firstName = explode(' ', $userName)[0];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sofia AI - Smart Study Assistant</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            height: 100vh;
            overflow: hidden;
        }
        .chat-container { display: flex; height: 100vh; background: #f8f9fc; }
        .sidebar {
            width: 280px;
            background: white;
            border-right: 1px solid #e9ecef;
            display: flex;
            flex-direction: column;
        }
        .sidebar-header {
            padding: 24px 20px;
            border-bottom: 1px solid #e9ecef;
        }
        .sidebar-header h2 {
            font-size: 1.5rem;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .new-chat-btn {
            width: 100%;
            padding: 12px;
            margin-top: 16px;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            border: none;
            border-radius: 12px;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }
        .chat-history {
            flex: 1;
            overflow-y: auto;
            padding: 16px;
        }
        .history-item {
            padding: 12px;
            border-radius: 12px;
            margin-bottom: 8px;
            cursor: pointer;
            background: #f3f4f6;
        }
        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid #e9ecef;
        }
        .back-btn {
            width: 100%;
            padding: 10px;
            background: #f3f4f6;
            border: none;
            border-radius: 10px;
            cursor: pointer;
        }
        .main-chat {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: white;
        }
        .chat-header {
            padding: 20px 32px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .chat-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .ai-avatar {
            width: 48px;
            height: 48px;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: white;
        }
        .messages-area {
            flex: 1;
            overflow-y: auto;
            padding: 24px 32px;
            background: #fafbfc;
        }
        .welcome-screen {
            text-align: center;
            padding: 60px 40px;
        }
        .welcome-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            color: white;
            margin: 0 auto 24px;
        }
        .suggestions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: center;
            margin-top: 32px;
        }
        .suggestion {
            padding: 10px 18px;
            background: #f3f4f6;
            border-radius: 30px;
            cursor: pointer;
        }
        .message {
            display: flex;
            gap: 16px;
            margin-bottom: 24px;
            animation: fadeIn 0.3s ease;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .message.user { flex-direction: row-reverse; }
        .message-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
        }
        .message.user .message-avatar { background: #e2e8f0; color: #4a5568; }
        .message-content {
            max-width: 70%;
            padding: 12px 18px;
            border-radius: 20px;
            background: white;
            border: 1px solid #e2e8f0;
            line-height: 1.5;
        }
        .message.user .message-content {
            background: linear-gradient(135deg, #6366f1, #a855f7);
            color: white;
            border: none;
        }
        .input-area {
            padding: 20px 32px 32px;
            border-top: 1px solid #e9ecef;
        }
        .input-wrapper {
            display: flex;
            gap: 12px;
            background: #f7fafc;
            border: 1px solid #e2e8f0;
            border-radius: 24px;
            padding: 8px 8px 8px 20px;
        }
        .input-wrapper input {
            flex: 1;
            background: transparent;
            border: none;
            padding: 12px 0;
            outline: none;
        }
        .send-btn {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: linear-gradient(135deg, #6366f1, #a855f7);
            border: none;
            color: white;
            cursor: pointer;
        }
        .typing-indicator {
            display: flex;
            gap: 4px;
            padding: 8px 0;
        }
        .typing-indicator span {
            width: 8px;
            height: 8px;
            background: #cbd5e0;
            border-radius: 50%;
            animation: bounce 1.4s infinite;
        }
        @keyframes bounce {
            0%, 60%, 100% { transform: translateY(0); }
            30% { transform: translateY(-10px); }
        }
        .toast {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: #1a202c;
            color: white;
            padding: 12px 24px;
            border-radius: 40px;
            z-index: 10000;
            animation: slideUp 0.3s ease;
        }
        @keyframes slideUp {
            from { opacity: 0; transform: translateX(-50%) translateY(30px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }
        @media (max-width: 768px) {
            .sidebar { position: fixed; left: -280px; z-index: 100; height: 100vh; }
            .message-content { max-width: 85%; }
        }
    </style>
</head>
<body>
<div class="chat-container">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <h2><i class="fas fa-robot"></i> Sofia AI</h2>
            <button class="new-chat-btn" onclick="startNewChat()"><i class="fas fa-plus"></i> New Chat</button>
        </div>
        <div class="chat-history" id="chatHistory"></div>
        <div class="sidebar-footer">
            <button class="back-btn" onclick="window.location.href='dashboard.php'"><i class="fas fa-arrow-left"></i> Back</button>
        </div>
    </aside>
    <main class="main-chat">
        <div class="chat-header">
            <div class="chat-title">
                <div class="ai-avatar"><i class="fas fa-robot"></i></div>
                <div><h1>Sofia AI</h1><p>Online · Study Assistant</p></div>
            </div>
        </div>
        <div class="messages-area" id="messagesArea">
            <div class="welcome-screen">
                <div class="welcome-icon"><i class="fas fa-robot"></i></div>
                <h2>Hello, <?php echo htmlspecialchars($firstName); ?>! 👋</h2>
                <p>I'm Sofia AI, your intelligent study assistant. Ask me anything!</p>
                <div class="suggestions">
                    <div class="suggestion" onclick="askQuestion('Explain photosynthesis')">🌿 Photosynthesis</div>
                    <div class="suggestion" onclick="askQuestion('Solve: 2x + 5 = 15')">📐 Math Problem</div>
                    <div class="suggestion" onclick="askQuestion('How to prepare for exams?')">📚 Exam Tips</div>
                </div>
            </div>
        </div>
        <div class="input-area">
            <div class="input-wrapper">
                <input type="text" id="messageInput" placeholder="Ask Sofia AI anything..." onkeypress="if(event.key==='Enter') sendMessage()">
                <button class="send-btn" onclick="sendMessage()"><i class="fas fa-paper-plane"></i></button>
            </div>
        </div>
    </main>
</div>

<script>
    // Sofia AI Chat System
    let conversationHistory = [];
    let allChats = [];
    let currentChatId = Date.now().toString();
    
    // Load chats from localStorage
    function loadChats() {
        const saved = localStorage.getItem('sofia_chats_data');
        if (saved) {
            allChats = JSON.parse(saved);
            renderChatHistory();
            if (allChats.length > 0 && allChats[0].messages) {
                conversationHistory = allChats[0].messages;
                renderMessages();
                currentChatId = allChats[0].id;
            }
        }
    }
    
    // Save all chats
    function saveAllChats() {
        localStorage.setItem('sofia_chats_data', JSON.stringify(allChats));
        renderChatHistory();
    }
    
    // Save current chat
    function saveCurrentChat() {
        const existingIndex = allChats.findIndex(c => c.id === currentChatId);
        const chatTitle = conversationHistory[0]?.content.substring(0, 30) || 'New Chat';
        const chatData = {
            id: currentChatId,
            title: chatTitle,
            messages: conversationHistory,
            timestamp: Date.now()
        };
        
        if (existingIndex !== -1) {
            allChats[existingIndex] = chatData;
        } else {
            allChats.unshift(chatData);
        }
        
        if (allChats.length > 20) allChats.pop();
        saveAllChats();
    }
    
    // Render chat history
    function renderChatHistory() {
        const container = document.getElementById('chatHistory');
        if (allChats.length === 0) {
            container.innerHTML = '<div style="text-align:center;padding:20px;color:#a0aec0;"><i class="fas fa-comments"></i><p>No history</p></div>';
            return;
        }
        container.innerHTML = allChats.map(chat => `
            <div class="history-item ${chat.id === currentChatId ? 'active' : ''}" onclick="loadChat('${chat.id}')">
                <i class="fas fa-comment"></i> ${escapeHtml(chat.title.substring(0, 25))}
            </div>
        `).join('');
    }
    
    // Load a chat
    function loadChat(chatId) {
        const chat = allChats.find(c => c.id == chatId);
        if (chat) {
            currentChatId = chat.id;
            conversationHistory = chat.messages;
            renderMessages();
            renderChatHistory();
        }
    }
    
    // Render messages
    function renderMessages() {
        const container = document.getElementById('messagesArea');
        container.innerHTML = '';
        if (conversationHistory.length === 0) {
            showWelcomeScreen();
            return;
        }
        conversationHistory.forEach(msg => {
            addMessageToUI(msg.content, msg.role === 'user');
        });
    }
    
    function showWelcomeScreen() {
        const container = document.getElementById('messagesArea');
        container.innerHTML = `
            <div class="welcome-screen">
                <div class="welcome-icon"><i class="fas fa-robot"></i></div>
                <h2>Hello, <?php echo htmlspecialchars($firstName); ?>! 👋</h2>
                <p>I'm Sofia AI, your intelligent study assistant. Ask me anything!</p>
                <div class="suggestions">
                    <div class="suggestion" onclick="askQuestion('Explain photosynthesis')">🌿 Photosynthesis</div>
                    <div class="suggestion" onclick="askQuestion('Solve: 2x + 5 = 15')">📐 Math Problem</div>
                    <div class="suggestion" onclick="askQuestion('How to prepare for exams?')">📚 Exam Tips</div>
                </div>
            </div>
        `;
    }
    
    function addMessageToUI(content, isUser = false) {
        const container = document.getElementById('messagesArea');
        const welcome = document.querySelector('.welcome-screen');
        if (welcome) welcome.remove();
        
        const div = document.createElement('div');
        div.className = `message ${isUser ? 'user' : ''}`;
        let formatted = content.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>').replace(/\n/g, '<br>');
        div.innerHTML = `
            <div class="message-avatar"><i class="fas ${isUser ? 'fa-user' : 'fa-robot'}"></i></div>
            <div class="message-content">${formatted}</div>
        `;
        container.appendChild(div);
        container.scrollTop = container.scrollHeight;
    }
    
    // Get AI response (educational focus)
    function getAIResponse(question) {
        const q = question.toLowerCase();
        
        if (q.includes('photosynthesis')) {
            return "🌿 **Photosynthesis** is the process plants use to make food!\n\n• Takes place in chloroplasts\n• Uses: Sunlight + Water + CO2\n• Produces: Glucose + Oxygen\n\nEquation: 6CO2 + 6H2O → C6H12O6 + 6O2";
        }
        else if (q.includes('2x') || q.includes('equation') || q.includes('solve')) {
            return "📐 **Solving 2x + 5 = 15**\n\nStep 1: Subtract 5 from both sides\n2x = 10\n\nStep 2: Divide both sides by 2\n**x = 5**\n\n✅ Answer: x = 5";
        }
        else if (q.includes('exam') || q.includes('study') || q.includes('prepare')) {
            return "📚 **Exam Preparation Tips**\n\n1️⃣ Start early - Don't cram!\n2️⃣ Practice past papers\n3️⃣ Create a study schedule\n4️⃣ Take breaks (Pomodoro technique)\n5️⃣ Get enough sleep\n\nYou've got this! 💪";
        }
        else {
            return "Great question! 📚\n\nHere's what you should know:\n\n• Break down the problem into smaller parts\n• Review similar examples in your textbook\n• Practice with past paper questions\n\nWhat specific aspect would you like me to explain in more detail? 🎓";
        }
    }
    
    async function sendMessage() {
        const input = document.getElementById('messageInput');
        const message = input.value.trim();
        if (!message) return;
        
        input.value = '';
        addMessageToUI(message, true);
        conversationHistory.push({ role: 'user', content: message });
        
        // Show typing indicator
        showTypingIndicator();
        
        // Simulate AI thinking
        setTimeout(() => {
            hideTypingIndicator();
            const response = getAIResponse(message);
            addMessageToUI(response, false);
            conversationHistory.push({ role: 'assistant', content: response });
            saveCurrentChat();
        }, 800);
    }
    
    function showTypingIndicator() {
        const container = document.getElementById('messagesArea');
        const typing = document.createElement('div');
        typing.className = 'message';
        typing.id = 'typingIndicator';
        typing.innerHTML = `<div class="message-avatar"><i class="fas fa-robot"></i></div><div class="message-content typing-indicator"><span></span><span></span><span></span></div>`;
        container.appendChild(typing);
        container.scrollTop = container.scrollHeight;
    }
    
    function hideTypingIndicator() {
        const el = document.getElementById('typingIndicator');
        if (el) el.remove();
    }
    
    function startNewChat() {
        currentChatId = Date.now().toString();
        conversationHistory = [];
        showWelcomeScreen();
        saveCurrentChat();
        showToast('New chat started!');
    }
    
    function askQuestion(q) {
        document.getElementById('messageInput').value = q;
        sendMessage();
    }
    
    function showToast(msg) {
        const toast = document.createElement('div');
        toast.className = 'toast';
        toast.innerHTML = msg;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }
    
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // Initialize
    loadChats();
</script>
</body>
</html>