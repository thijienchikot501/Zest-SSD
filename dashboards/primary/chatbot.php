<?php 
session_start();
// ✅ FIXED: Correct path from primary folder to includes
require_once "../../includes/config.php";

// Check if user is logged in
if(!isset($_SESSION['user_id'])){
    header("Location: ../../login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';
$role = $_SESSION['role'] ?? 'student';
$education_level = $_SESSION['education_level'] ?? 'primary8';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EduAI Chatbot - Primary Student Assistant</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background: linear-gradient(135deg, #0f172a 0%, #1e1b4b 100%);
            min-height: 100vh;
        }

        /* Back Button */
        .back-button {
            position: fixed;
            top: 20px;
            left: 20px;
            background: rgba(59, 130, 246, 0.2);
            backdrop-filter: blur(10px);
            padding: 10px 18px;
            border-radius: 40px;
            color: white;
            text-decoration: none;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            z-index: 100;
            border: 1px solid rgba(96, 165, 250, 0.3);
            transition: all 0.3s;
        }

        .back-button:hover {
            background: #3b82f6;
            transform: translateX(-3px);
        }

        .chat-wrapper {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
            height: 100vh;
            display: flex;
            flex-direction: column;
        }

        /* Header */
        .chat-header {
            background: rgba(15, 23, 42, 0.8);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 20px 30px;
            margin-bottom: 20px;
            border: 1px solid rgba(96, 165, 250, 0.2);
        }

        .chat-header h1 {
            color: #60a5fa;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .chat-header p {
            color: #94a3b8;
            margin-top: 8px;
        }

        .education-badge {
            display: inline-block;
            background: #10b981;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            margin-left: 10px;
            vertical-align: middle;
        }

        /* Chat Container */
        .chat-container {
            flex: 1;
            background: rgba(15, 23, 42, 0.6);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            border: 1px solid rgba(96, 165, 250, 0.2);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        /* Chat Messages Area */
        .chat-messages {
            flex: 1;
            overflow-y: auto;
            padding: 20px;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        /* Message Bubbles */
        .message {
            display: flex;
            animation: fadeIn 0.3s ease;
        }

        .message.user {
            justify-content: flex-end;
        }

        .message.bot {
            justify-content: flex-start;
        }

        .bubble {
            max-width: 70%;
            padding: 12px 18px;
            border-radius: 18px;
            line-height: 1.5;
            font-size: 14px;
            word-wrap: break-word;
        }

        .user .bubble {
            background: linear-gradient(135deg, #3b82f6, #8b5cf6);
            color: white;
            border-bottom-right-radius: 5px;
        }

        .bot .bubble {
            background: rgba(30, 41, 59, 0.9);
            color: #e2e8f0;
            border: 1px solid rgba(96, 165, 250, 0.3);
            border-bottom-left-radius: 5px;
        }

        /* Message meta info */
        .message-meta {
            font-size: 11px;
            margin-top: 5px;
            opacity: 0.7;
        }

        .user .message-meta {
            text-align: right;
            color: #94a3b8;
        }

        .bot .message-meta {
            text-align: left;
            color: #94a3b8;
        }

        /* Input Area */
        .chat-input-area {
            padding: 20px;
            border-top: 1px solid rgba(96, 165, 250, 0.2);
            background: rgba(15, 23, 42, 0.8);
        }

        .input-wrapper {
            display: flex;
            gap: 12px;
            align-items: flex-end;
            background: rgba(0, 0, 0, 0.3);
            border-radius: 24px;
            padding: 8px 16px;
            border: 1px solid rgba(96, 165, 250, 0.3);
            transition: all 0.3s;
        }

        .input-wrapper:focus-within {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2);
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
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            color: white;
            font-size: 18px;
        }

        .send-btn:hover {
            transform: scale(1.05);
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .send-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
        }

        /* Typing Indicator */
        .typing-indicator {
            display: flex;
            gap: 6px;
            padding: 12px 18px;
            background: rgba(30, 41, 59, 0.9);
            border-radius: 18px;
            width: fit-content;
            border: 1px solid rgba(96, 165, 250, 0.3);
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

        /* Suggestion Chips */
        .suggestion-chips {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }

        .chip {
            background: rgba(30, 41, 59, 0.8);
            padding: 8px 16px;
            border-radius: 40px;
            font-size: 12px;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid rgba(96, 165, 250, 0.3);
            color: #cbd5e6;
        }

        .chip:hover {
            background: #3b82f6;
            border-color: #60a5fa;
            color: white;
            transform: translateY(-2px);
        }

        /* Scrollbar */
        .chat-messages::-webkit-scrollbar {
            width: 5px;
        }
        .chat-messages::-webkit-scrollbar-track {
            background: #1e293b;
            border-radius: 10px;
        }
        .chat-messages::-webkit-scrollbar-thumb {
            background: #3b82f6;
            border-radius: 10px;
        }

        /* Welcome Message */
        .welcome-message {
            text-align: center;
            padding: 40px;
            color: #94a3b8;
        }

        /* Markdown styling */
        .bubble h1, .bubble h2, .bubble h3 {
            margin: 10px 0;
            color: #60a5fa;
        }
        .bubble ul, .bubble ol {
            margin-left: 20px;
            margin: 10px 0;
        }
        .bubble li {
            margin: 5px 0;
        }
        .bubble code {
            background: rgba(0,0,0,0.3);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: monospace;
        }
        .bubble pre {
            background: rgba(0,0,0,0.3);
            padding: 10px;
            border-radius: 8px;
            overflow-x: auto;
            margin: 10px 0;
        }

        @media (max-width: 768px) {
            .bubble {
                max-width: 85%;
            }
            .chat-header h1 {
                font-size: 1.3rem;
            }
            .suggestion-chips {
                gap: 6px;
            }
            .chip {
                font-size: 10px;
                padding: 6px 12px;
            }
        }
    </style>
</head>
<body>
    <a href="dashboard.php" class="back-button">
        <i class="fas fa-arrow-left"></i> Back to Dashboard
    </a>

    <div class="chat-wrapper">
        <div class="chat-header">
            <h1>
                <span>🤖</span> EduAI Assistant
                <span class="education-badge">Primary Level</span>
            </h1>
            <p>Your personal AI tutor — ask any academic question! 📚</p>
        </div>

        <div class="chat-container">
            <div class="chat-messages" id="chatMessages">
                <div class="welcome-message">
                    <p>👋 Welcome <?php echo htmlspecialchars($fullname); ?>!</p>
                    <p>I'm your AI study assistant for Primary level. Ask me anything! 🌟</p>
                    <p style="font-size: 12px; margin-top: 10px;">💡 Try: "Explain photosynthesis" or "Help me with math"</p>
                </div>
            </div>

            <div class="chat-input-area">
                <div class="input-wrapper">
                    <textarea id="messageInput" placeholder="Ask your academic question..." rows="1"></textarea>
                    <button class="send-btn" id="sendBtn" onclick="sendMessage()">
                        ➤
                    </button>
                </div>
                <div class="suggestion-chips">
                    <div class="chip" onclick="setQuestion('Explain Newton\'s laws of motion')">⚡ Newton's laws</div>
                    <div class="chip" onclick="setQuestion('What is photosynthesis? Explain step by step')">🌿 Photosynthesis</div>
                    <div class="chip" onclick="setQuestion('Solve: 3x + 5 = 20')">🧮 Algebra</div>
                    <div class="chip" onclick="setQuestion('What caused World War I?')">📖 WWI causes</div>
                    <div class="chip" onclick="setQuestion('How do I write a good essay?')">✍️ Essay writing</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Font Awesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <script>
    // Scroll to bottom of chat
    function scrollToBottom() {
        const container = document.getElementById("chatMessages");
        container.scrollTop = container.scrollHeight;
    }

    // Helper to set question in textarea
    function setQuestion(text) {
        document.getElementById("messageInput").value = text;
        sendMessage();
    }

    // Add message to chat UI
    function addMessage(type, content, isTyping = false) {
        const container = document.getElementById("chatMessages");
        
        // Remove welcome message if it exists and this is the first real message
        const welcomeMsg = container.querySelector('.welcome-message');
        if (welcomeMsg && type !== 'typing' && !isTyping) {
            welcomeMsg.style.display = 'none';
        }
        
        const messageDiv = document.createElement("div");
        messageDiv.className = `message ${type}`;
        const bubble = document.createElement("div");
        bubble.className = "bubble";
        
        if (isTyping) {
            bubble.innerHTML = `<div class="typing-indicator"><span></span><span></span><span></span></div>`;
        } else {
            // Simple markdown formatting
            let formatted = content
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\*(.*?)\*/g, '<em>$1</em>')
                .replace(/`(.*?)`/g, '<code>$1</code>')
                .replace(/\n/g, '<br>');
            bubble.innerHTML = formatted;
        }
        
        messageDiv.appendChild(bubble);
        
        // Add time meta
        const meta = document.createElement("div");
        meta.className = "message-meta";
        const now = new Date();
        meta.innerHTML = now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        messageDiv.appendChild(meta);
        
        container.appendChild(messageDiv);
        scrollToBottom();
        return messageDiv;
    }

    // Remove typing indicator
    let typingMessage = null;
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

    // MAIN AI RESPONSE FUNCTION
    async function sendMessage() {
        let question = document.getElementById("messageInput").value.trim();
        
        if (question === "") {
            // Shake effect
            const wrapper = document.querySelector('.input-wrapper');
            wrapper.style.transform = 'shake 0.3s';
            setTimeout(() => wrapper.style.transform = '', 300);
            return;
        }

        // Clear input
        document.getElementById("messageInput").value = "";
        document.getElementById("messageInput").style.height = "auto";
        
        // Add user message to chat
        addMessage("user", question);
        
        // Show typing indicator
        showTyping();
        
        // Disable send button
        const sendBtn = document.getElementById("sendBtn");
        sendBtn.disabled = true;

        try {
            // ✅ CORRECT PATH: From /dashboards/primary/ to /api/chat.php
            let response = await fetch("../../api/chat.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded",
                    "X-Requested-With": "XMLHttpRequest"
                },
                body: "message=" + encodeURIComponent(question)
            });

            // Parse JSON response
            let data = await response.json();
            
            // Hide typing indicator
            hideTyping();
            
            // Add bot response to chat
            if (data.success) {
                addMessage("bot", data.message);
            } else {
                addMessage("bot", "❌ " + (data.message || "Something went wrong. Please try again."));
            }

        } catch (error) {
            // Hide typing indicator
            hideTyping();
            
            // Show error message
            addMessage("bot", "❌ Connection error. Please check your internet connection and try again.\n\nError: " + error.message);
            console.error("Fetch error:", error);
        } finally {
            // Re-enable send button
            sendBtn.disabled = false;
            // Focus back on input
            document.getElementById("messageInput").focus();
        }
    }

    /* ENTER KEY SUPPORT */
    document.getElementById("messageInput")
        .addEventListener("keypress", function(event) {
            if (event.key === "Enter" && !event.shiftKey) {
                event.preventDefault();
                sendMessage();
            }
        });

    /* Auto-resize textarea */
    const textarea = document.getElementById("messageInput");
    textarea.addEventListener("input", function() {
        this.style.height = "auto";
        this.style.height = Math.min(100, this.scrollHeight) + "px";
    });
    </script>
</body>
</html>