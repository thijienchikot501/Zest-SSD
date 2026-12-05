<?php
session_start();

// ✅ Using the same configuration pattern as the teacher dashboard
require_once $_SERVER['DOCUMENT_ROOT'] . '/config/config.php';

// Session protection
if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'student'){
    header("Location: /login.php");
    exit();
}

$fullname = $_SESSION['fullname'] ?? 'Student';
$student_id = $_SESSION['user_id'];

// Get database connection using the same function
$pdo = getDBConnection();

// Get student stats from database
$totalSummaries = 0;
$totalWordsProcessed = 0;

try {
    // Get student's summary stats
    $statsStmt = $pdo->prepare("SELECT COUNT(*) as total, SUM(word_count) as words FROM summarizer_history WHERE user_id = ?");
    $statsStmt->execute([$student_id]);
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($stats) {
        $totalSummaries = $stats['total'] ?? 0;
        $totalWordsProcessed = $stats['words'] ?? 0;
    }
} catch (Exception $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}

// Get API configuration from config.php
$apiKey = defined('DEEPSEEK_API_KEY') ? DEEPSEEK_API_KEY : '';
$apiUrl = defined('DEEPSEEK_API_URL') ? DEEPSEEK_API_URL : 'https://api.deepseek.com/v1/chat/completions';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Notes Summarizer | EduAI</title>

<!-- html2pdf library for PDF generation -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" integrity="sha512-GsLlZN/3F2ErC5ifS5QtgpiJtWd43JWSuIgh7mbzZ8zBps+dvLusV+eNQATqgA/HdeKFVgA5v3S/cIrLF7QnIg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    background: linear-gradient(135deg, #0f172a 0%, #0a0f1e 100%);
    color: #e2e8f0;
    min-height: 100vh;
}

/* Animated background */
body::before {
    content: '';
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: radial-gradient(circle at 10% 20%, rgba(37, 99, 235, 0.12) 0%, transparent 70%);
    pointer-events: none;
    z-index: 0;
}

/* Header with glass morphism */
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
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.2);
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

.header h2::before {
    content: '📚';
    background: none;
    -webkit-background-clip: unset;
    color: #60a5fa;
}

/* Profile section */
.profile-badge {
    display: flex;
    align-items: center;
    gap: 12px;
    background: rgba(255, 255, 255, 0.05);
    padding: 6px 16px 6px 20px;
    border-radius: 50px;
    border: 1px solid rgba(255, 255, 255, 0.1);
    transition: 0.3s;
}

.profile-badge:hover {
    background: rgba(37, 99, 235, 0.15);
    border-color: rgba(37, 99, 235, 0.3);
}

.profile-badge span {
    font-weight: 500;
    font-size: 14px;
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
    font-size: 16px;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
}

/* Container */
.container {
    max-width: 1200px;
    margin: 0 auto;
    padding: 40px 24px;
    position: relative;
    z-index: 1;
}

/* Hero Section */
.hero-section {
    text-align: center;
    margin-bottom: 40px;
}

.hero-section h1 {
    font-size: 36px;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    margin-bottom: 12px;
}

.hero-section p {
    color: #94a3b8;
    font-size: 16px;
    max-width: 600px;
    margin: 0 auto;
}

/* Stats Cards */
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
    transition: all 0.3s ease;
    backdrop-filter: blur(10px);
}

.stat-card:hover {
    transform: translateY(-5px);
    border-color: rgba(37, 99, 235, 0.4);
    box-shadow: 0 10px 30px rgba(37, 99, 235, 0.15);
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

/* Main Card */
.summarizer-card {
    background: rgba(255, 255, 255, 0.04);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 24px;
    overflow: hidden;
    margin-bottom: 30px;
}

.card-header {
    padding: 20px 28px;
    background: rgba(0, 0, 0, 0.2);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    align-items: center;
    gap: 12px;
}

.card-header span {
    font-size: 28px;
}

.card-header h3 {
    font-size: 18px;
    font-weight: 500;
}

/* Textarea */
.notes-input {
    padding: 24px 28px;
}

.notes-input label {
    display: block;
    margin-bottom: 12px;
    font-weight: 500;
    color: #cbd5e1;
}

.notes-input textarea {
    width: 100%;
    min-height: 280px;
    padding: 18px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 16px;
    color: white;
    font-size: 15px;
    line-height: 1.6;
    resize: vertical;
    font-family: inherit;
    transition: all 0.3s ease;
}

.notes-input textarea:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
    background: rgba(0, 0, 0, 0.5);
}

.notes-input textarea::placeholder {
    color: #64748b;
    font-size: 14px;
}

/* Button Group */
.button-group {
    padding: 0 28px 24px 28px;
    display: flex;
    gap: 16px;
    flex-wrap: wrap;
}

.btn {
    padding: 12px 28px;
    border: none;
    border-radius: 40px;
    cursor: pointer;
    font-weight: 600;
    font-size: 14px;
    transition: all 0.2s;
    display: inline-flex;
    align-items: center;
    gap: 8px;
}

.btn-primary {
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
    color: white;
}

.btn-primary:hover:not(:disabled) {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(37, 99, 235, 0.4);
}

.btn-secondary {
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid rgba(255, 255, 255, 0.15);
    color: #cbd5e1;
}

.btn-secondary:hover {
    background: rgba(255, 255, 255, 0.15);
    transform: translateY(-2px);
}

.btn-success {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
}

.btn-success:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(16, 185, 129, 0.4);
}

.btn-warning {
    background: linear-gradient(135deg, #f59e0b, #d97706);
    color: white;
}

.btn-warning:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(245, 158, 11, 0.4);
}

.btn:disabled {
    opacity: 0.5;
    cursor: not-allowed;
    transform: none;
}

/* Summary Result Section */
.summary-section {
    background: rgba(255, 255, 255, 0.04);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(255, 255, 255, 0.08);
    border-radius: 24px;
    overflow: hidden;
}

.summary-header {
    padding: 20px 28px;
    background: rgba(0, 0, 0, 0.2);
    border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
}

.summary-header h3 {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 18px;
    font-weight: 500;
}

.summary-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}

.icon-btn {
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 255, 255, 0.1);
    border-radius: 40px;
    padding: 8px 16px;
    cursor: pointer;
    font-size: 13px;
    transition: 0.2s;
    color: #cbd5e1;
}

.icon-btn:hover {
    background: rgba(37, 99, 235, 0.3);
    border-color: #2563eb;
}

.icon-btn.success:hover {
    background: rgba(16, 185, 129, 0.3);
    border-color: #10b981;
}

.icon-btn.warning:hover {
    background: rgba(245, 158, 11, 0.3);
    border-color: #f59e0b;
}

.summary-content {
    padding: 28px;
    min-height: 200px;
    line-height: 1.8;
    font-size: 15px;
}

.summary-placeholder {
    text-align: center;
    color: #64748b;
    padding: 40px;
}

.summary-placeholder span {
    font-size: 48px;
    opacity: 0.5;
    display: block;
    margin-bottom: 16px;
}

/* Loading Animation */
.loading {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    padding: 40px;
}

.spinner {
    width: 24px;
    height: 24px;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-top-color: #2563eb;
    border-radius: 50%;
    animation: spin 0.8s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Toast Notification */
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
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
}

.toast.success { border-left: 3px solid #10b981; }
.toast.error { border-left: 3px solid #ef4444; }
.toast.info { border-left: 3px solid #3b82f6; }

@keyframes slideRight {
    from { transform: translateX(100px); opacity: 0; }
    to { transform: translateX(0); opacity: 1; }
}

/* Character counter */
.char-counter {
    text-align: right;
    margin-top: 8px;
    font-size: 12px;
    color: #64748b;
}

/* PDF Print Styles */
#printable-pdf {
    display: none;
}

/* PDF Content Styles - Used for both PDF and Print */
.pdf-content-wrapper {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    line-height: 1.8;
    font-size: 14px;
    color: #1a1a2e;
    padding: 20px;
}

.pdf-content-wrapper h2 {
    font-size: 22px;
    margin-top: 20px;
    margin-bottom: 12px;
    color: #1a1a2e;
    border-bottom: 2px solid #e2e8f0;
    padding-bottom: 8px;
}

.pdf-content-wrapper h3 {
    font-size: 18px;
    margin-top: 16px;
    margin-bottom: 10px;
    color: #2d3748;
}

.pdf-content-wrapper h4 {
    font-size: 16px;
    margin-top: 12px;
    margin-bottom: 8px;
    color: #4a5568;
}

.pdf-content-wrapper ul,
.pdf-content-wrapper ol {
    margin-left: 24px;
    margin-bottom: 12px;
}

.pdf-content-wrapper li {
    margin-bottom: 4px;
}

.pdf-content-wrapper strong {
    color: #1a1a2e;
    font-weight: 700;
}

.pdf-content-wrapper em {
    color: #2d3748;
}

.pdf-content-wrapper p {
    margin-bottom: 10px;
}

.pdf-content-wrapper blockquote {
    border-left: 4px solid #4299e1;
    padding-left: 16px;
    margin: 12px 0;
    color: #4a5568;
}

.pdf-title-page {
    text-align: center;
    padding: 40px 20px 30px 20px;
    border-bottom: 2px solid #e2e8f0;
    margin-bottom: 30px;
}

.pdf-title-page h1 {
    font-size: 28px;
    font-weight: 800;
    color: #1a1a2e;
    margin-bottom: 8px;
}

.pdf-title-page .subtitle {
    font-size: 16px;
    color: #4a5568;
    margin-bottom: 16px;
}

.pdf-meta {
    color: #718096;
    font-size: 13px;
    padding: 10px 0;
    border-top: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    margin-bottom: 20px;
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
}

.pdf-footer {
    margin-top: 30px;
    padding-top: 15px;
    border-top: 2px solid #e2e8f0;
    text-align: center;
    font-size: 12px;
    color: #a0aec0;
}

@media print {
    body * {
        visibility: hidden;
    }
    #printable-pdf, #printable-pdf * {
        visibility: visible;
    }
    #printable-pdf {
        position: absolute;
        left: 0;
        top: 0;
        width: 100%;
        padding: 40px;
        background: white;
        color: #1a1a2e;
        display: block !important;
    }
    #printable-pdf .pdf-content-wrapper {
        padding: 0;
    }
    #printable-pdf .pdf-title-page {
        padding-top: 20px;
    }
    .no-print {
        display: none !important;
    }
}

/* Responsive */
@media (max-width: 768px) {
    .header { padding: 16px 20px; }
    .container { padding: 24px 20px; }
    .hero-section h1 { font-size: 28px; }
    .notes-input textarea { min-height: 200px; }
    .btn { padding: 10px 20px; }
    .summary-header { flex-direction: column; align-items: flex-start; }
    .summary-actions { width: 100%; justify-content: flex-start; }
    .pdf-meta { flex-direction: column; align-items: flex-start; }
}

/* Scrollbar */
::-webkit-scrollbar { width: 6px; }
::-webkit-scrollbar-track { background: #0f172a; }
::-webkit-scrollbar-thumb { background: #2563eb; border-radius: 10px; }
</style>
</head>
<body>

<div class="header">
    <h2>Notes Summarizer</h2>
    <div class="profile-badge">
        <span><?php echo htmlspecialchars($fullname); ?></span>
        <div class="profile-circle"><?php echo strtoupper(substr($fullname, 0, 1)); ?></div>
    </div>
</div>

<div class="container">
    <!-- Hero Section -->
    <div class="hero-section">
        <h1>✨ Smart Notes Summarizer</h1>
        <p>Paste your notes or lecture content and let AI create a concise, structured summary for you</p>
    </div>

    <!-- Stats Section -->
    <div class="stats-row">
        <div class="stat-card">
            <div class="stat-number" id="totalSummaries"><?php echo $totalSummaries; ?></div>
            <div class="stat-label">Total Summaries</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" id="wordsProcessed"><?php echo number_format($totalWordsProcessed); ?></div>
            <div class="stat-label">Words Processed</div>
        </div>
        <div class="stat-card">
            <div class="stat-number" id="savedTime"><?php echo floor($totalWordsProcessed / 500); ?></div>
            <div class="stat-label">Hours Saved</div>
        </div>
    </div>

    <!-- Summarizer Card -->
    <div class="summarizer-card">
        <div class="card-header">
            <span>📝</span>
            <h3>Your Notes</h3>
        </div>
        <div class="notes-input">
            <textarea id="notes" placeholder="Paste your notes, lecture content, or study material here...&#10;&#10;Example:&#10;Photosynthesis is the process by which plants convert light energy into chemical energy. It occurs in chloroplasts. The equation is 6CO2 + 6H2O + light → C6H12O6 + 6O2. The process has two stages: light-dependent reactions and the Calvin cycle. Light-dependent reactions produce ATP and NADPH. The Calvin cycle uses these to fix carbon dioxide into glucose."></textarea>
            <div class="char-counter">
                <span id="charCount">0</span> characters
            </div>
        </div>
        <div class="button-group">
            <button class="btn btn-primary" id="summarizeBtn" onclick="summarizeNotes()">
                🤖 Generate Summary
            </button>
            <button class="btn btn-secondary" onclick="clearNotes()">
                🗑️ Clear Notes
            </button>
            <button class="btn btn-secondary" onclick="loadSample()">
                📋 Load Sample
            </button>
        </div>
    </div>

    <!-- Summary Result Section -->
    <div class="summary-section" id="summarySection" style="display: none;">
        <div class="summary-header">
            <h3>
                <span>✨</span>
                AI Generated Summary
            </h3>
            <div class="summary-actions">
                <button class="icon-btn" onclick="copySummary()">📋 Copy</button>
                <button class="icon-btn success" onclick="downloadPDF()">📄 PDF</button>
                <button class="icon-btn warning" onclick="printSummary()">🖨️ Print</button>
                <button class="icon-btn" onclick="downloadSummary()">💾 Download</button>
            </div>
        </div>
        <div class="summary-content" id="summary-result">
            <div class="summary-placeholder">
                <span>🤖</span>
                <p>Your summary will appear here...</p>
            </div>
        </div>
    </div>
</div>

<!-- Hidden printable PDF container -->
<div id="printable-pdf">
    <div class="pdf-title-page">
        <h1>📚 AI Generated Summary</h1>
        <div class="subtitle">Smart Notes Summarizer - EduAI</div>
    </div>
    <div class="pdf-meta">
        <span>📅 Generated: <span id="pdfDate"></span></span>
        <span>👤 Student: <?php echo htmlspecialchars($fullname); ?></span>
        <span>📝 Words: <span id="pdfWordCount">0</span></span>
    </div>
    <div class="pdf-content-wrapper" id="pdf-content">
        <!-- Content will be inserted here -->
    </div>
    <div class="pdf-footer">
        Generated by EduAI - Smart Notes Summarizer • Powered by DeepSeek AI
    </div>
</div>

<script>
// ============================================
// STATS MANAGEMENT - Using PHP values
// ============================================
let totalSummaries = <?php echo $totalSummaries; ?>;
let totalWordsProcessed = <?php echo $totalWordsProcessed; ?>;
let currentSummaryText = '';
let currentSummaryHTML = '';

function updateStats() {
    document.getElementById('totalSummaries').textContent = totalSummaries;
    document.getElementById('wordsProcessed').textContent = totalWordsProcessed.toLocaleString();
    let hoursSaved = Math.floor(totalWordsProcessed / 500);
    document.getElementById('savedTime').textContent = hoursSaved;
}

function updateCharCount() {
    const text = document.getElementById('notes').value;
    document.getElementById('charCount').textContent = text.length.toLocaleString();
}

// ============================================
// TOAST NOTIFICATION
// ============================================
function showToast(message, type = 'info') {
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `<span>${type === 'success' ? '✅' : type === 'error' ? '❌' : 'ℹ️'}</span><span>${message}</span>`;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// ============================================
// CLEAR NOTES FUNCTION
// ============================================
function clearNotes() {
    document.getElementById('notes').value = '';
    updateCharCount();
    showToast('Notes cleared', 'info');
}

// ============================================
// LOAD SAMPLE NOTES
// ============================================
function loadSample() {
    const sampleText = `Photosynthesis is the process by which plants convert light energy into chemical energy. It occurs in the chloroplasts of plant cells. The overall equation for photosynthesis is: 6CO2 + 6H2O + light energy → C6H12O6 + 6O2.

The process consists of two main stages:
1. Light-dependent reactions: These occur in the thylakoid membranes and produce ATP and NADPH.
2. Calvin Cycle (light-independent): This occurs in the stroma and uses ATP and NADPH to fix carbon dioxide into glucose.

Factors affecting photosynthesis include light intensity, carbon dioxide concentration, temperature, and water availability. The rate of photosynthesis increases with light intensity up to a certain point, then plateaus. Similarly, increasing CO2 levels increase the rate until saturation.

Plants have adaptations for photosynthesis. C4 plants have a specialized mechanism to concentrate CO2 in bundle sheath cells, allowing them to thrive in hot, dry conditions. CAM plants open stomata at night to reduce water loss.`;
    
    document.getElementById('notes').value = sampleText;
    updateCharCount();
    showToast('Sample notes loaded! Click "Generate Summary" to see AI in action', 'success');
}

// ============================================
// COPY SUMMARY TO CLIPBOARD
// ============================================
async function copySummary() {
    const summaryDiv = document.getElementById('summary-result');
    const summaryText = summaryDiv.innerText;
    
    if (summaryText && !summaryText.includes('Your summary will appear here')) {
        try {
            await navigator.clipboard.writeText(summaryText);
            showToast('Summary copied to clipboard!', 'success');
        } catch (err) {
            showToast('Failed to copy', 'error');
        }
    } else {
        showToast('No summary to copy yet', 'info');
    }
}

// ============================================
// DOWNLOAD SUMMARY AS TEXT FILE
// ============================================
function downloadSummary() {
    const summaryDiv = document.getElementById('summary-result');
    const summaryText = summaryDiv.innerText;
    
    if (summaryText && !summaryText.includes('Your summary will appear here')) {
        const blob = new Blob([summaryText], { type: 'text/plain' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `summary_${new Date().toISOString().slice(0, 19)}.txt`;
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
        showToast('Summary downloaded!', 'success');
    } else {
        showToast('No summary to download yet', 'info');
    }
}

// ============================================
// CONVERT MARKDOWN TO HTML FOR PDF
// ============================================
function markdownToHtml(text) {
    if (!text) return '';
    
    let html = text
        // Headers
        .replace(/^### (.*?)$/gm, '<h4>$1</h4>')
        .replace(/^## (.*?)$/gm, '<h3>$1</h3>')
        .replace(/^# (.*?)$/gm, '<h2>$1</h2>')
        // Bold
        .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
        // Italic
        .replace(/\*(.*?)\*/g, '<em>$1</em>')
        // Bullet points
        .replace(/^[-*] (.*?)$/gm, '<li>$1</li>')
        // Numbered lists
        .replace(/^\d+\. (.*?)$/gm, '<li>$1</li>')
        // Paragraphs (double line breaks)
        .replace(/\n\n/g, '</p><p>')
        // Line breaks
        .replace(/\n/g, '<br>');
    
    // Wrap lists
    html = html.replace(/(<li>.*?<\/li>)/g, '<ul>$1</ul>');
    
    // Wrap paragraphs
    if (!html.includes('<h2>') && !html.includes('<h3>') && !html.includes('<h4>')) {
        html = '<p>' + html + '</p>';
    }
    
    return html;
}

// ============================================
// PDF GENERATION FUNCTION
// ============================================
function downloadPDF() {
    const summaryDiv = document.getElementById('summary-result');
    const summaryText = summaryDiv.innerText;
    
    if (!summaryText || summaryText.includes('Your summary will appear here')) {
        showToast('No summary to export. Generate a summary first!', 'error');
        return;
    }
    
    // Show loading
    showToast('📄 Generating PDF...', 'info');
    
    // Get the raw summary text
    const rawText = currentSummaryText || summaryDiv.innerText;
    
    // Convert markdown to HTML for PDF
    const htmlContent = markdownToHtml(rawText);
    
    // Prepare the PDF content
    const pdfContent = document.getElementById('pdf-content');
    pdfContent.innerHTML = htmlContent;
    
    // Set date and word count
    document.getElementById('pdfDate').textContent = new Date().toLocaleString();
    const wordCount = rawText.split(/\s+/).length;
    document.getElementById('pdfWordCount').textContent = wordCount;
    
    // Get the printable element
    const element = document.getElementById('printable-pdf');
    
    // Show the element for PDF generation
    element.style.display = 'block';
    
    // PDF options with better settings
    const opt = {
        margin:        [15, 15, 15, 15],
        filename:     `summary_${new Date().toISOString().slice(0, 19).replace(/:/g, '-')}.pdf`,
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { 
            scale: 2, 
            useCORS: true, 
            letterRendering: true,
            logging: false
        },
        jsPDF:        { unit: 'mm', format: 'a4', orientation: 'portrait' },
        pagebreak:    { mode: ['avoid-all', 'css', 'legacy'] }
    };
    
    // Generate PDF
    html2pdf().set(opt).from(element).save().then(function() {
        // Hide the element after PDF generation
        element.style.display = 'none';
        showToast('✅ PDF downloaded successfully!', 'success');
    }).catch(function(error) {
        console.error('PDF generation error:', error);
        element.style.display = 'none';
        showToast('❌ Failed to generate PDF. Please try again.', 'error');
    });
}

// ============================================
// PRINT SUMMARY FUNCTION
// ============================================
function printSummary() {
    const summaryDiv = document.getElementById('summary-result');
    const summaryText = summaryDiv.innerText;
    
    if (!summaryText || summaryText.includes('Your summary will appear here')) {
        showToast('No summary to print. Generate a summary first!', 'error');
        return;
    }
    
    // Get the raw summary text
    const rawText = currentSummaryText || summaryDiv.innerText;
    
    // Convert markdown to HTML for print
    const htmlContent = markdownToHtml(rawText);
    
    // Prepare the printable content
    const pdfContent = document.getElementById('pdf-content');
    pdfContent.innerHTML = htmlContent;
    document.getElementById('pdfDate').textContent = new Date().toLocaleString();
    const wordCount = rawText.split(/\s+/).length;
    document.getElementById('pdfWordCount').textContent = wordCount;
    
    // Show the printable element
    const element = document.getElementById('printable-pdf');
    element.style.display = 'block';
    
    // Trigger print
    window.print();
    
    // Hide after print (or after a delay if print is cancelled)
    setTimeout(function() {
        element.style.display = 'none';
    }, 500);
}

// ============================================
// MAIN SUMMARIZE FUNCTION - Using config API
// ============================================
async function summarizeNotes() {
    let notes = document.getElementById('notes').value.trim();
    let summaryDiv = document.getElementById('summary-result');
    let summarySection = document.getElementById('summarySection');
    let summarizeBtn = document.getElementById('summarizeBtn');
    
    if (notes === "") {
        showToast("Please enter some notes to summarize", "error");
        return;
    }
    
    // Show loading state
    summarySection.style.display = 'block';
    summaryDiv.innerHTML = `
        <div class="loading">
            <div class="spinner"></div>
            <span>🤖 AI is analyzing and summarizing your notes...</span>
        </div>
    `;
    
    // Disable button
    summarizeBtn.disabled = true;
    summarizeBtn.innerHTML = '⏳ Processing...';
    
    try {
        let response = await fetch('/api/summarize.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({ 
                notes: notes,
                user_id: <?php echo $student_id; ?>
            })
        });
        
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        let data = await response.json();
        
        if (data.summary) {
            // Store both raw text and HTML for PDF/Print
            currentSummaryText = data.summary;
            
            // Format the summary with better styling for display
            let formattedSummary = data.summary
                .replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>')
                .replace(/\*(.*?)\*/g, '<em>$1</em>')
                .replace(/^### (.*?)$/gm, '<h4>$1</h4>')
                .replace(/^## (.*?)$/gm, '<h3>$1</h3>')
                .replace(/^# (.*?)$/gm, '<h2>$1</h2>')
                .replace(/\n/g, '<br>');
            
            summaryDiv.innerHTML = `
                <div style="line-height: 1.8;">
                    ${formattedSummary}
                </div>
            `;
            
            if (data.stats) {
                totalSummaries = data.stats.total || totalSummaries;
                totalWordsProcessed = data.stats.words || totalWordsProcessed;
                updateStats();
            }
            
            let wordCount = notes.split(/\s+/).length;
            showToast(`✨ Summary generated successfully! ${wordCount} words processed`, 'success');
        } else if (data.error) {
            summaryDiv.innerHTML = `
                <div style="padding: 30px; text-align: center; background: rgba(239,68,68,0.1); border-radius: 16px;">
                    <span style="font-size: 48px; display: block; margin-bottom: 16px;">⚠️</span>
                    <p>${data.error}</p>
                    ${data.details ? `<p style="font-size: 0.9rem; color: #94a3b8; margin-top: 10px;">${data.details}</p>` : ''}
                </div>
            `;
            showToast(data.error, 'error');
        } else {
            summaryDiv.innerHTML = `
                <div class="summary-placeholder">
                    <span>⚠️</span>
                    <p>No summary received. Please try again.</p>
                </div>
            `;
            showToast('Failed to generate summary', 'error');
        }
        
    } catch(error) {
        console.error("Summarizer Error:", error);
        
        let errorMessage = "❌ Failed to connect to EduAI server.";
        
        if (error.message.includes("404")) {
            errorMessage = "❌ API endpoint not found. Please check if api/summarize.php exists.";
        } else if (error.message.includes("500")) {
            errorMessage = "❌ Server error. Please check your API configuration in config.php.";
        } else if (error.message.includes("Failed to fetch")) {
            errorMessage = "❌ Cannot connect to server. Please check your internet connection.";
        }
        
        summaryDiv.innerHTML = `
            <div style="padding: 30px; text-align: center; background: rgba(239,68,68,0.1); border-radius: 16px; color: #fecaca;">
                <span style="font-size: 48px; display: block; margin-bottom: 16px;">⚠️</span>
                <p>${errorMessage}</p>
                <small style="display: block; margin-top: 12px;">💡 Tip: Make sure your API key is configured in config.php</small>
                <small style="display: block; margin-top: 8px;">🔧 Check: define('DEEPSEEK_API_KEY', 'your-api-key-here');</small>
            </div>
        `;
        showToast(errorMessage, 'error');
        
    } finally {
        summarizeBtn.disabled = false;
        summarizeBtn.innerHTML = '🤖 Generate Summary';
    }
}

// ============================================
// ENTER KEY SUPPORT (Ctrl+Enter to summarize)
// ============================================
document.getElementById('notes').addEventListener('keydown', function(event) {
    if (event.ctrlKey && event.key === 'Enter') {
        event.preventDefault();
        summarizeNotes();
    }
});

// Auto-save draft to localStorage
const notesTextarea = document.getElementById('notes');
const savedDraft = localStorage.getItem('notesDraft');
if (savedDraft) {
    notesTextarea.value = savedDraft;
    updateCharCount();
}

notesTextarea.addEventListener('input', function() {
    localStorage.setItem('notesDraft', this.value);
    updateCharCount();
});

// Initialize
updateStats();
updateCharCount();
</script>

</body>
</html>