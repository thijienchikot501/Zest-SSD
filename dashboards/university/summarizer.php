<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Academic Summarizer | University Level</title>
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
            --success: #10b981;
            --error: #ef4444;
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
        
        .container { max-width: 1200px; margin: 0 auto; padding: 0 24px; }
        
        .header-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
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
            background-clip: text;
            color: transparent;
        }
        
        .badge {
            background: var(--accent);
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .avatar {
            width: 42px;
            height: 42px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
        }
        
        .hero-section {
            text-align: center;
            margin: 40px 0 30px;
        }
        
        .hero-section h1 {
            font-size: 2rem;
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .hero-section p {
            color: var(--text-soft);
        }
        
        .stats-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 20px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-label {
            color: var(--text-soft);
            font-size: 0.8rem;
            margin-top: 5px;
        }
        
        .summarizer-card {
            background: var(--surface);
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
        }
        
        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--border);
        }
        
        .card-header h3 {
            font-size: 1.2rem;
            color: var(--primary);
        }
        
        .summary-type {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .type-btn {
            padding: 8px 20px;
            background: var(--bg-light);
            border: 1px solid var(--border);
            border-radius: 30px;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.85rem;
        }
        
        .type-btn.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }
        
        textarea {
            width: 100%;
            min-height: 300px;
            padding: 18px;
            border: 2px solid var(--border);
            border-radius: 16px;
            font-size: 0.95rem;
            line-height: 1.6;
            resize: vertical;
            font-family: inherit;
        }
        
        textarea:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .char-counter {
            text-align: right;
            margin-top: 8px;
            font-size: 0.75rem;
            color: var(--text-soft);
        }
        
        .button-group {
            display: flex;
            gap: 12px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 40px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-primary {
            background: var(--gradient);
            color: white;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow);
        }
        
        .btn-secondary {
            background: var(--bg-light);
            color: var(--text-soft);
            border: 1px solid var(--border);
        }
        
        .btn-secondary:hover {
            background: var(--primary);
            color: white;
        }
        
        .btn-success {
            background: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(16, 185, 129, 0.3);
        }
        
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .summary-section {
            background: var(--surface);
            border-radius: 20px;
            padding: 30px;
            box-shadow: var(--shadow);
            display: none;
        }
        
        .summary-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--border);
        }
        
        .summary-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .icon-btn {
            background: var(--bg-light);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 0.8rem;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .icon-btn:hover {
            background: var(--primary);
            color: white;
        }
        
        .icon-btn.pdf-btn {
            background: var(--accent);
            color: white;
            border-color: var(--accent);
        }
        
        .icon-btn.pdf-btn:hover {
            background: #b01016;
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(218, 18, 26, 0.3);
        }
        
        .icon-btn.pdf-btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        .summary-content {
            line-height: 1.8;
            font-size: 0.95rem;
            white-space: pre-wrap;
        }
        
        .summary-content h1, .summary-content h2, .summary-content h3 {
            margin-top: 1rem;
            margin-bottom: 0.5rem;
        }
        
        .summary-content h2 {
            color: var(--primary);
            border-left: 3px solid var(--primary);
            padding-left: 12px;
        }
        
        .summary-content ul, .summary-content ol {
            margin-left: 20px;
            margin-bottom: 15px;
        }
        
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
            border: 3px solid var(--border);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        .toast {
            position: fixed;
            bottom: 30px;
            right: 30px;
            background: white;
            border-left: 4px solid var(--primary);
            border-radius: 12px;
            padding: 12px 20px;
            box-shadow: var(--shadow-lg);
            z-index: 1100;
            animation: slideRight 0.3s ease;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--success); }
        
        @keyframes slideRight {
            from { transform: translateX(100px); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--primary);
            text-decoration: none;
            margin: 20px 0;
            font-weight: 500;
        }
        
        .back-link:hover {
            text-decoration: underline;
        }
        
        /* Loading overlay for PDF generation */
        .pdf-loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: none;
            justify-content: center;
            align-items: center;
            z-index: 1200;
        }
        
        .pdf-loading-card {
            background: white;
            padding: 40px;
            border-radius: 20px;
            text-align: center;
            box-shadow: var(--shadow-lg);
            max-width: 400px;
        }
        
        .pdf-loading-card .spinner {
            margin: 0 auto 20px;
        }
        
        .pdf-loading-card h3 {
            color: var(--primary);
            margin-bottom: 10px;
        }
        
        .pdf-loading-card p {
            color: var(--text-soft);
        }
        
        .progress-bar {
            width: 100%;
            height: 4px;
            background: var(--border);
            border-radius: 2px;
            margin-top: 20px;
            overflow: hidden;
        }
        
        .progress-bar .progress-fill {
            height: 100%;
            background: var(--gradient);
            border-radius: 2px;
            animation: progress 1.5s ease-in-out infinite;
        }
        
        @keyframes progress {
            0% { width: 0%; }
            100% { width: 100%; }
        }
        
        @media (max-width: 768px) {
            .container { padding: 0 16px; }
            .hero-section h1 { font-size: 1.5rem; }
            .button-group { flex-direction: column; }
            .btn { justify-content: center; }
            .summary-actions { flex-direction: column; }
            .icon-btn { width: 100%; justify-content: center; }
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
        <div class="avatar"><?php echo $initials; ?></div>
    </div>
</div>

<div class="container">
    <a href="dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    
    <div class="hero-section">
        <h1><i class="fas fa-file-alt"></i> Academic Text Summarizer</h1>
        <p>Transform lengthy academic texts into concise, structured summaries for better understanding</p>
    </div>
    
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number" id="totalSummaries">0</div>
            <div class="stat-label">Total Summaries</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" id="wordsProcessed">0</div>
            <div class="stat-label">Words Processed</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" id="pagesSaved">0</div>
            <div class="stat-label">Pages Saved</div>
        </div>
    </div>
    
    <div class="summarizer-card">
        <div class="card-header">
            <i class="fas fa-pencil-alt" style="font-size: 1.5rem; color: var(--primary);"></i>
            <h3>Paste Your Academic Text</h3>
        </div>
        
        <div class="summary-type">
            <button class="type-btn active" data-type="academic" onclick="setSummaryType('academic')">📚 Academic Paper</button>
            <button class="type-btn" data-type="lecture" onclick="setSummaryType('lecture')">🎓 Lecture Notes</button>
            <button class="type-btn" data-type="research" onclick="setSummaryType('research')">🔬 Research Article</button>
            <button class="type-btn" data-type="chapter" onclick="setSummaryType('chapter')">📖 Textbook Chapter</button>
        </div>
        
        <textarea id="notes" placeholder="Paste your academic text, lecture notes, or research article here..."></textarea>
        <div class="char-counter">
            <span id="charCount">0</span> characters | <span id="wordCount">0</span> words
        </div>
        
        <div class="button-group">
            <button class="btn btn-primary" onclick="summarizeNotes()">
                <i class="fas fa-magic"></i> Generate Academic Summary
            </button>
            <button class="btn btn-secondary" onclick="clearNotes()">
                <i class="fas fa-trash"></i> Clear
            </button>
            <button class="btn btn-secondary" onclick="loadSample()">
                <i class="fas fa-file-alt"></i> Load Sample
            </button>
        </div>
    </div>
    
    <div class="summary-section" id="summarySection">
        <div class="summary-header">
            <h3><i class="fas fa-robot"></i> AI-Generated Academic Summary</h3>
            <div class="summary-actions">
                <button class="icon-btn" onclick="copySummary()"><i class="fas fa-copy"></i> Copy</button>
                <button class="icon-btn pdf-btn" onclick="downloadPDF()" id="pdfDownloadBtn">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>
            </div>
        </div>
        <div class="summary-content" id="summaryResult">
            <div class="loading"><div class="spinner"></div><span>AI is analyzing your text...</span></div>
        </div>
    </div>
</div>

<!-- PDF Loading Overlay -->
<div class="pdf-loading-overlay" id="pdfLoadingOverlay">
    <div class="pdf-loading-card">
        <div class="spinner"></div>
        <h3>Generating PDF</h3>
        <p>Please wait while we format your summary...</p>
        <div class="progress-bar">
            <div class="progress-fill"></div>
        </div>
    </div>
</div>

<script>
let totalSummaries = parseInt(localStorage.getItem('totalSummaries') || '0');
let totalWordsProcessed = parseInt(localStorage.getItem('totalWordsProcessed') || '0');
let currentSummaryType = 'academic';
let currentSummaryText = '';
let currentOriginalTitle = '';

function updateStats() {
    document.getElementById('totalSummaries').textContent = totalSummaries;
    document.getElementById('wordsProcessed').textContent = totalWordsProcessed.toLocaleString();
    let pagesSaved = Math.floor(totalWordsProcessed / 500);
    document.getElementById('pagesSaved').textContent = pagesSaved;
}

function setSummaryType(type) {
    currentSummaryType = type;
    document.querySelectorAll('.type-btn').forEach(btn => {
        if (btn.dataset.type === type) {
            btn.classList.add('active');
        } else {
            btn.classList.remove('active');
        }
    });
}

function updateCounts() {
    const text = document.getElementById('notes').value;
    const charCount = text.length;
    const wordCount = text.trim().split(/\s+/).filter(w => w.length > 0).length;
    document.getElementById('charCount').textContent = charCount.toLocaleString();
    document.getElementById('wordCount').textContent = wordCount;
}

function showToast(message, type = 'success') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    const icon = type === 'success' ? 'fa-check-circle' : 
                 type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle';
    toast.innerHTML = `<i class="fas ${icon}"></i> ${message}`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

function clearNotes() {
    document.getElementById('notes').value = '';
    updateCounts();
    showToast('Text cleared', 'info');
}

function loadSample() {
    const sampleText = `The concept of artificial intelligence (AI) has evolved significantly since its inception in the 1950s. Initially conceived as a field focused on creating machines capable of simulating human intelligence, AI has branched into numerous subfields including machine learning, natural language processing, computer vision, and robotics.

Machine learning, a subset of AI, has gained particular prominence due to its ability to learn from data without explicit programming. Supervised learning algorithms require labeled training data to make predictions, while unsupervised learning identifies patterns in unlabeled data. Reinforcement learning, another paradigm, trains agents to make decisions by rewarding desired behaviors.

Deep learning, which utilizes neural networks with multiple layers, has revolutionized fields such as image recognition and natural language processing. Convolutional neural networks (CNNs) excel at visual tasks, while recurrent neural networks (RNNs) and transformers have advanced language understanding.

Despite these advances, ethical concerns surrounding AI have emerged, including issues of bias in algorithmic decision-making, privacy implications of data collection, and potential job displacement. Researchers emphasize the importance of developing transparent, accountable AI systems that align with human values.`;
    
    document.getElementById('notes').value = sampleText;
    updateCounts();
    showToast('Sample academic text loaded!', 'success');
}

async function summarizeNotes() {
    const notes = document.getElementById('notes').value.trim();
    const summarySection = document.getElementById('summarySection');
    const summaryResult = document.getElementById('summaryResult');
    const summarizeBtn = document.querySelector('.btn-primary');
    const pdfBtn = document.getElementById('pdfDownloadBtn');
    
    if (notes === "") {
        showToast("Please paste some text to summarize", "error");
        return;
    }
    
    summarySection.style.display = 'block';
    summaryResult.innerHTML = `<div class="loading"><div class="spinner"></div><span>🤖 AI Professor is analyzing your academic text...</span></div>`;
    pdfBtn.style.display = 'none';
    
    summarizeBtn.disabled = true;
    summarizeBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
    
    try {
        const response = await fetch('summarize_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ 
                notes: notes, 
                type: currentSummaryType,
                level: 'university'
            })
        });
        
        const data = await response.json();
        
        if (data.summary) {
            currentSummaryText = data.summary;
            currentOriginalTitle = data.title || 'Academic Document';
            
            // Format the summary with markdown-style formatting
            let formattedSummary = data.summary
                .replace(/^## (.*?)$/gm, '<h2>$1</h2>')
                .replace(/^### (.*?)$/gm, '<h3>$1</h3>')
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\n/g, '<br>');
            
            summaryResult.innerHTML = `<div style="line-height: 1.8;">${formattedSummary}</div>`;
            
            const wordCount = notes.split(/\s+/).length;
            totalSummaries++;
            totalWordsProcessed += wordCount;
            localStorage.setItem('totalSummaries', totalSummaries);
            localStorage.setItem('totalWordsProcessed', totalWordsProcessed);
            updateStats();
            
            // Show PDF download button
            pdfBtn.style.display = 'inline-flex';
            
            showToast(`✨ Academic summary generated! ${wordCount} words processed`, 'success');
        } else if (data.error) {
            summaryResult.innerHTML = `<div style="color: #dc2626; text-align: center;">❌ ${data.error}</div>`;
            showToast(data.error, 'error');
        } else {
            summaryResult.innerHTML = `<div style="text-align: center;">⚠️ No summary generated. Please try again.</div>`;
        }
    } catch(error) {
        console.error("Summarizer Error:", error);
        summaryResult.innerHTML = `<div style="color: #dc2626; text-align: center;">❌ Failed to connect to AI server. Please try again.</div>`;
        showToast('Failed to connect to AI server', 'error');
    } finally {
        summarizeBtn.disabled = false;
        summarizeBtn.innerHTML = '<i class="fas fa-magic"></i> Generate Academic Summary';
    }
}

function copySummary() {
    const summaryText = document.getElementById('summaryResult').innerText;
    if (summaryText && !summaryText.includes('analyzing your text')) {
        navigator.clipboard.writeText(summaryText);
        showToast('Summary copied to clipboard!', 'success');
    } else {
        showToast('No summary to copy yet', 'info');
    }
}

function downloadPDF() {
    const pdfBtn = document.getElementById('pdfDownloadBtn');
    const overlay = document.getElementById('pdfLoadingOverlay');
    
    // Validate summary exists
    if (!currentSummaryText || currentSummaryText.includes('analyzing your text')) {
        showToast('No summary to download. Please generate a summary first.', 'error');
        return;
    }
    
    // Show loading overlay
    overlay.style.display = 'flex';
    pdfBtn.disabled = true;
    pdfBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
    
    // Prepare data for PDF generation
    const pdfData = {
        summary: currentSummaryText,
        title: currentOriginalTitle,
        type: currentSummaryType
    };
    
    // Create form data for download
    const formData = new FormData();
    formData.append('data', JSON.stringify(pdfData));
    
    // Generate PDF using fetch
    fetch('generate_pdf.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(pdfData)
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.blob();
    })
    .then(blob => {
        // Create download link
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `academic_summary_${new Date().toISOString().slice(0, 19).replace(/[:-]/g, '')}.pdf`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
        
        // Success message
        showToast('✅ PDF downloaded successfully!', 'success');
        
        // Log download event
        console.log('PDF downloaded:', {
            timestamp: new Date().toISOString(),
            summaryLength: currentSummaryText.length,
            type: currentSummaryType
        });
    })
    .catch(error => {
        console.error('PDF Generation Error:', error);
        showToast('Failed to generate PDF. Please try again.', 'error');
        
        // Fallback: Try alternative method
        tryAlternativePDFDownload();
    })
    .finally(() => {
        // Hide loading overlay
        overlay.style.display = 'none';
        pdfBtn.disabled = false;
        pdfBtn.innerHTML = '<i class="fas fa-file-pdf"></i> Download PDF';
    });
}

function tryAlternativePDFDownload() {
    // Fallback method using iframe
    const pdfData = {
        summary: currentSummaryText,
        title: currentOriginalTitle,
        type: currentSummaryType
    };
    
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = 'generate_pdf.php';
    form.target = '_blank';
    
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'data';
    input.value = JSON.stringify(pdfData);
    form.appendChild(input);
    
    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
    
    showToast('PDF generation initiated in new tab', 'info');
}

// Initialize textarea event listener
document.getElementById('notes').addEventListener('input', updateCounts);

// Initialize stats
updateStats();
updateCounts();

// Hide PDF button initially
document.getElementById('pdfDownloadBtn').style.display = 'none';

// Add keyboard shortcut for PDF download (Ctrl+Shift+P)
document.addEventListener('keydown', function(e) {
    if (e.ctrlKey && e.shiftKey && (e.key === 'p' || e.key === 'P')) {
        e.preventDefault();
        if (document.getElementById('pdfDownloadBtn').style.display !== 'none') {
            downloadPDF();
        }
    }
});
</script>
</body>
</html>