// Save as: /assets/js/ai-chat.js
// Complete ChatGPT-like chat interface with document upload

class AIChat {
    constructor(options = {}) {
        this.apiEndpoint = options.apiEndpoint || '/api/ai/chat-handler.php';
        this.theme = options.theme || 'zest';
        this.userName = options.userName || 'Student';
        this.userId = options.userId || null;
        this.conversationHistory = [];
        this.currentDocumentText = '';
        
        this.init();
    }
    
    init() {
        this.createWidget();
        this.attachEvents();
        this.loadHistory();
    }
    
    createWidget() {
        const container = document.getElementById('aiChatContainer');
        if (!container) return;
        
        container.innerHTML = `
            <div class="zest-ai-widget">
                <button class="zest-ai-toggle" id="aiToggle">
                    <i class="fas fa-robot"></i>
                    <span class="ai-badge">AI</span>
                </button>
                
                <div class="zest-ai-modal" id="aiModal">
                    <div class="ai-header">
                        <div class="ai-title">
                            <i class="fas fa-robot"></i>
                            <h3>Zest AI Assistant</h3>
                            <span class="ai-status">Online</span>
                        </div>
                        <button class="ai-close" id="aiClose">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                    
                    <div class="ai-messages" id="aiMessages">
                        <div class="message bot">
                            <div class="message-avatar">
                                <i class="fas fa-robot"></i>
                            </div>
                            <div class="message-content">
                                <div class="message-text">
                                    Hello! I'm Zest AI, your intelligent study assistant. I can answer any question, analyze documents, help with past papers, and more! 🎓
                                    <br><br>
                                    <strong>Try asking me:</strong><br>
                                    • "Explain photosynthesis"<br>
                                    • "How to solve quadratic equations?"<br>
                                    • Upload a past paper for analysis<br>
                                    • "Give me study tips for KCSE"
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="ai-input-area">
                        <div class="upload-buttons">
                            <label class="upload-btn document-btn">
                                <i class="fas fa-file-alt"></i> Upload Document
                                <input type="file" id="docUpload" accept=".pdf,.doc,.docx,.txt" hidden>
                            </label>
                            <label class="upload-btn image-btn">
                                <i class="fas fa-image"></i> Upload Image (OCR)
                                <input type="file" id="imageUpload" accept="image/*" hidden>
                            </label>
                        </div>
                        
                        <div class="input-wrapper">
                            <textarea id="aiInput" placeholder="Ask me anything... (Shift+Enter for new line)" rows="1"></textarea>
                            <button id="aiSend" class="send-btn">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                        
                        <div class="file-info" id="fileInfo" style="display: none;"></div>
                    </div>
                </div>
            </div>
            
            <style>
                .zest-ai-widget {
                    position: fixed;
                    bottom: 20px;
                    right: 20px;
                    z-index: 9999;
                }
                
                .zest-ai-toggle {
                    width: 60px;
                    height: 60px;
                    border-radius: 50%;
                    background: linear-gradient(135deg, #0F47AF, #078930);
                    border: none;
                    color: white;
                    cursor: pointer;
                    box-shadow: 0 4px 20px rgba(0,0,0,0.2);
                    transition: all 0.3s ease;
                    position: relative;
                }
                
                .zest-ai-toggle:hover {
                    transform: scale(1.1);
                }
                
                .ai-badge {
                    position: absolute;
                    top: -5px;
                    right: -5px;
                    background: #DA121A;
                    color: white;
                    font-size: 10px;
                    padding: 2px 6px;
                    border-radius: 10px;
                    font-weight: bold;
                }
                
                .zest-ai-modal {
                    position: fixed;
                    bottom: 90px;
                    right: 20px;
                    width: 420px;
                    height: 600px;
                    background: white;
                    border-radius: 20px;
                    box-shadow: 0 20px 60px rgba(0,0,0,0.3);
                    display: none;
                    flex-direction: column;
                    overflow: hidden;
                    animation: slideUp 0.3s ease;
                }
                
                .zest-ai-modal.active {
                    display: flex;
                }
                
                @keyframes slideUp {
                    from {
                        opacity: 0;
                        transform: translateY(20px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                
                .ai-header {
                    background: linear-gradient(135deg, #0F47AF, #078930);
                    color: white;
                    padding: 16px 20px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                }
                
                .ai-title {
                    display: flex;
                    align-items: center;
                    gap: 12px;
                }
                
                .ai-title h3 {
                    margin: 0;
                    font-size: 1.1rem;
                }
                
                .ai-status {
                    background: rgba(255,255,255,0.2);
                    padding: 3px 8px;
                    border-radius: 20px;
                    font-size: 0.7rem;
                }
                
                .ai-close {
                    background: rgba(255,255,255,0.2);
                    border: none;
                    color: white;
                    width: 32px;
                    height: 32px;
                    border-radius: 50%;
                    cursor: pointer;
                    transition: all 0.2s;
                }
                
                .ai-close:hover {
                    background: rgba(255,255,255,0.3);
                    transform: rotate(90deg);
                }
                
                .ai-messages {
                    flex: 1;
                    overflow-y: auto;
                    padding: 20px;
                    background: #f8fafc;
                }
                
                .message {
                    display: flex;
                    gap: 12px;
                    margin-bottom: 20px;
                    animation: fadeIn 0.3s ease;
                }
                
                .message.user {
                    flex-direction: row-reverse;
                }
                
                .message-avatar {
                    width: 36px;
                    height: 36px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    flex-shrink: 0;
                }
                
                .message.bot .message-avatar {
                    background: linear-gradient(135deg, #0F47AF, #078930);
                    color: white;
                }
                
                .message.user .message-avatar {
                    background: #6366f1;
                    color: white;
                }
                
                .message-content {
                    max-width: 75%;
                }
                
                .message.user .message-content {
                    text-align: right;
                }
                
                .message-text {
                    background: white;
                    padding: 12px 16px;
                    border-radius: 18px;
                    font-size: 0.9rem;
                    line-height: 1.5;
                    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
                }
                
                .message.user .message-text {
                    background: linear-gradient(135deg, #0F47AF, #078930);
                    color: white;
                }
                
                .message-text strong {
                    color: #0F47AF;
                }
                
                .message.user .message-text strong {
                    color: #FCDD09;
                }
                
                @keyframes fadeIn {
                    from {
                        opacity: 0;
                        transform: translateY(10px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                
                .typing-indicator {
                    display: flex;
                    gap: 4px;
                    padding: 12px 16px;
                }
                
                .typing-indicator span {
                    width: 8px;
                    height: 8px;
                    background: #94a3b8;
                    border-radius: 50%;
                    animation: typing 1.4s infinite;
                }
                
                .typing-indicator span:nth-child(2) { animation-delay: 0.2s; }
                .typing-indicator span:nth-child(3) { animation-delay: 0.4s; }
                
                @keyframes typing {
                    0%, 60%, 100% { transform: translateY(0); }
                    30% { transform: translateY(-10px); }
                }
                
                .ai-input-area {
                    padding: 16px;
                    background: white;
                    border-top: 1px solid #e2e8f0;
                }
                
                .upload-buttons {
                    display: flex;
                    gap: 10px;
                    margin-bottom: 12px;
                }
                
                .upload-btn {
                    flex: 1;
                    padding: 8px 12px;
                    background: #f1f5f9;
                    border: 1px solid #e2e8f0;
                    border-radius: 30px;
                    cursor: pointer;
                    font-size: 0.75rem;
                    text-align: center;
                    transition: all 0.2s;
                }
                
                .upload-btn:hover {
                    background: #e2e8f0;
                }
                
                .upload-btn i {
                    margin-right: 6px;
                }
                
                .document-btn i { color: #DA121A; }
                .image-btn i { color: #8B4513; }
                
                .input-wrapper {
                    display: flex;
                    gap: 10px;
                    align-items: flex-end;
                }
                
                #aiInput {
                    flex: 1;
                    padding: 12px 16px;
                    border: 1px solid #e2e8f0;
                    border-radius: 24px;
                    outline: none;
                    font-size: 0.85rem;
                    resize: none;
                    font-family: inherit;
                    max-height: 100px;
                }
                
                #aiInput:focus {
                    border-color: #0F47AF;
                    box-shadow: 0 0 0 2px rgba(15,71,175,0.1);
                }
                
                .send-btn {
                    width: 42px;
                    height: 42px;
                    border-radius: 50%;
                    background: linear-gradient(135deg, #0F47AF, #078930);
                    border: none;
                    color: white;
                    cursor: pointer;
                    transition: all 0.2s;
                }
                
                .send-btn:hover {
                    transform: scale(1.05);
                }
                
                .send-btn:disabled {
                    opacity: 0.5;
                    cursor: not-allowed;
                }
                
                .file-info {
                    margin-top: 10px;
                    padding: 8px 12px;
                    background: #e8f0fe;
                    border-radius: 20px;
                    font-size: 0.75rem;
                    color: #0F47AF;
                    text-align: center;
                }
                
                @media (max-width: 480px) {
                    .zest-ai-modal {
                        width: calc(100vw - 40px);
                        right: 20px;
                        left: 20px;
                        height: calc(100vh - 100px);
                        bottom: 80px;
                    }
                    
                    .message-content {
                        max-width: 85%;
                    }
                }
                
                /* Scrollbar */
                .ai-messages::-webkit-scrollbar {
                    width: 6px;
                }
                
                .ai-messages::-webkit-scrollbar-track {
                    background: #e2e8f0;
                    border-radius: 3px;
                }
                
                .ai-messages::-webkit-scrollbar-thumb {
                    background: #0F47AF;
                    border-radius: 3px;
                }
            </style>
        `;
    }
    
    attachEvents() {
        const toggleBtn = document.getElementById('aiToggle');
        const modal = document.getElementById('aiModal');
        const closeBtn = document.getElementById('aiClose');
        const sendBtn = document.getElementById('aiSend');
        const input = document.getElementById('aiInput');
        const docUpload = document.getElementById('docUpload');
        const imageUpload = document.getElementById('imageUpload');
        
        if (toggleBtn) {
            toggleBtn.addEventListener('click', () => {
                modal.classList.toggle('active');
            });
        }
        
        if (closeBtn) {
            closeBtn.addEventListener('click', () => {
                modal.classList.remove('active');
            });
        }
        
        if (sendBtn) {
            sendBtn.addEventListener('click', () => this.sendMessage());
        }
        
        if (input) {
            input.addEventListener('keypress', (e) => {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    this.sendMessage();
                }
            });
            
            // Auto-resize textarea
            input.addEventListener('input', function() {
                this.style.height = 'auto';
                this.style.height = Math.min(this.scrollHeight, 100) + 'px';
            });
        }
        
        if (docUpload) {
            docUpload.addEventListener('change', (e) => this.handleDocumentUpload(e));
        }
        
        if (imageUpload) {
            imageUpload.addEventListener('change', (e) => this.handleImageUpload(e));
        }
        
        // Close on outside click
        document.addEventListener('click', (e) => {
            if (modal && modal.classList.contains('active')) {
                if (!modal.contains(e.target) && !toggleBtn.contains(e.target)) {
                    modal.classList.remove('active');
                }
            }
        });
    }
    
    async sendMessage() {
        const input = document.getElementById('aiInput');
        const message = input.value.trim();
        if (!message && !this.currentDocumentText) return;
        
        // Add user message
        this.addMessage(message, true);
        input.value = '';
        input.style.height = 'auto';
        
        // Show typing indicator
        this.showTyping();
        
        try {
            const response = await fetch(this.apiEndpoint, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'chat',
                    message: message,
                    document_text: this.currentDocumentText,
                    history: this.conversationHistory
                })
            });
            
            const data = await response.json();
            this.hideTyping();
            
            if (data.success) {
                this.addMessage(data.response, false);
                
                // Save to history
                this.conversationHistory.push(
                    { role: 'user', content: message },
                    { role: 'assistant', content: data.response }
                );
                
                // Keep last 30 messages
                if (this.conversationHistory.length > 30) {
                    this.conversationHistory = this.conversationHistory.slice(-30);
                }
                this.saveHistory();
            } else {
                this.addMessage('Sorry, I encountered an error. Please try again.', false);
            }
        } catch (error) {
            this.hideTyping();
            this.addMessage('Network error. Please check your connection.', false);
        }
    }
    
    async handleDocumentUpload(event) {
        const file = event.target.files[0];
        if (!file) return;
        
        const fileInfo = document.getElementById('fileInfo');
        fileInfo.style.display = 'block';
        fileInfo.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Analyzing document...';
        
        try {
            let text = '';
            
            if (file.type === 'application/pdf') {
                text = await this.extractPDFText(file);
            } else if (file.name.endsWith('.docx')) {
                text = await this.extractDOCXText(file);
            } else if (file.type === 'text/plain') {
                text = await file.text();
            } else {
                throw new Error('Unsupported file type');
            }
            
            this.currentDocumentText = text;
            fileInfo.innerHTML = `<i class="fas fa-check-circle"></i> Loaded: ${file.name} (${text.length} chars)`;
            
            // Add confirmation message
            this.addMessage(`📄 I've loaded "${file.name}". You can now ask me questions about it!`, false);
            
            setTimeout(() => {
                fileInfo.style.display = 'none';
            }, 3000);
            
        } catch (error) {
            fileInfo.innerHTML = '<i class="fas fa-exclamation-circle"></i> Error: ' + error.message;
            setTimeout(() => fileInfo.style.display = 'none', 3000);
        }
        
        event.target.value = '';
    }
    
    async handleImageUpload(event) {
        const file = event.target.files[0];
        if (!file) return;
        
        const fileInfo = document.getElementById('fileInfo');
        fileInfo.style.display = 'block';
        fileInfo.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Extracting text from image (OCR)...';
        
        try {
            // Load Tesseract if not already loaded
            if (typeof Tesseract === 'undefined') {
                await this.loadScript('https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js');
            }
            
            const imageUrl = URL.createObjectURL(file);
            const result = await Tesseract.recognize(imageUrl, 'eng');
            URL.revokeObjectURL(imageUrl);
            
            this.currentDocumentText = result.data.text;
            fileInfo.innerHTML = `<i class="fas fa-check-circle"></i> OCR Complete: ${file.name}`;
            
            this.addMessage(`🖼️ I've extracted text from your image "${file.name}". Here's what I found:\n\n"${result.data.text.substring(0, 300)}${result.data.text.length > 300 ? '...' : ''}"\n\nYou can now ask me questions about this content!`, false);
            
            setTimeout(() => fileInfo.style.display = 'none', 5000);
            
        } catch (error) {
            fileInfo.innerHTML = '<i class="fas fa-exclamation-circle"></i> OCR failed. Please try a clearer image.';
            setTimeout(() => fileInfo.style.display = 'none', 3000);
        }
        
        event.target.value = '';
    }
    
    async extractPDFText(file) {
        if (typeof pdfjsLib === 'undefined') {
            await this.loadScript('https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js');
        }
        
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
        
        const arrayBuffer = await file.arrayBuffer();
        const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
        let fullText = '';
        
        for (let i = 1; i <= Math.min(pdf.numPages, 20); i++) {
            const page = await pdf.getPage(i);
            const content = await page.getTextContent();
            const pageText = content.items.map(item => item.str).join(' ');
            fullText += pageText + '\n';
        }
        
        return fullText;
    }
    
    async extractDOCXText(file) {
        if (typeof mammoth === 'undefined') {
            await this.loadScript('https://cdn.jsdelivr.net/npm/mammoth@1.4.2/mammoth.browser.min.js');
        }
        
        const arrayBuffer = await file.arrayBuffer();
        const result = await mammoth.extractRawText({ arrayBuffer: arrayBuffer });
        return result.value;
    }
    
    addMessage(text, isUser = false) {
        const messagesContainer = document.getElementById('aiMessages');
        const messageDiv = document.createElement('div');
        messageDiv.className = `message ${isUser ? 'user' : 'bot'}`;
        
        const formattedText = this.formatMessage(text);
        
        messageDiv.innerHTML = `
            <div class="message-avatar">
                <i class="fas ${isUser ? 'fa-user-graduate' : 'fa-robot'}"></i>
            </div>
            <div class="message-content">
                <div class="message-text">
                    ${formattedText}
                </div>
            </div>
        `;
        
        messagesContainer.appendChild(messageDiv);
        this.scrollToBottom();
    }
    
    formatMessage(text) {
        // Convert markdown-like formatting to HTML
        let formatted = text
            .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
            .replace(/\*(.*?)\*/g, '<em>$1</em>')
            .replace(/•/g, '•')
            .replace(/\n/g, '<br>')
            .replace(/📄/g, '📄')
            .replace(/📝/g, '📝')
            .replace(/💡/g, '💡')
            .replace(/🎯/g, '🎯')
            .replace(/✨/g, '✨')
            .replace(/🔬/g, '🔬')
            .replace(/🧮/g, '🧮')
            .replace(/📚/g, '📚');
        
        return formatted;
    }
    
    showTyping() {
        const messagesContainer = document.getElementById('aiMessages');
        const typingDiv = document.createElement('div');
        typingDiv.className = 'message bot';
        typingDiv.id = 'typingIndicator';
        typingDiv.innerHTML = `
            <div class="message-avatar">
                <i class="fas fa-robot"></i>
            </div>
            <div class="message-content">
                <div class="message-text">
                    <div class="typing-indicator">
                        <span></span><span></span><span></span>
                    </div>
                </div>
            </div>
        `;
        messagesContainer.appendChild(typingDiv);
        this.scrollToBottom();
    }
    
    hideTyping() {
        const indicator = document.getElementById('typingIndicator');
        if (indicator) indicator.remove();
    }
    
    scrollToBottom() {
        const container = document.getElementById('aiMessages');
        container.scrollTop = container.scrollHeight;
    }
    
    loadScript(src) {
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = src;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }
    
    saveHistory() {
        try {
            localStorage.setItem(`zest_ai_history_${this.userId}`, JSON.stringify(this.conversationHistory));
        } catch(e) {}
    }
    
    loadHistory() {
        try {
            const saved = localStorage.getItem(`zest_ai_history_${this.userId}`);
            if (saved) {
                const history = JSON.parse(saved);
                // Display last 6 messages
                history.slice(-6).forEach(msg => {
                    if (msg.role === 'user') {
                        this.addMessage(msg.content, true);
                    } else if (msg.role === 'assistant') {
                        this.addMessage(msg.content, false);
                    }
                });
                this.conversationHistory = history;
            }
        } catch(e) {}
    }
}

// Auto-initialize when DOM is ready
document.addEventListener('DOMContentLoaded', function() {
    if (document.getElementById('aiChatContainer')) {
        window.zestAI = new AIChat({
            apiEndpoint: '/api/ai/chat-handler.php',
            theme: 'zest',
            userName: window.currentUserName || 'Student',
            userId: window.currentUserId || null
        });
    }
});