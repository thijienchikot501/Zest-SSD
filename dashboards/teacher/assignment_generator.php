<?php
session_start();

// Correct path for InfinityFree
require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

if(!isset($_SESSION['user_id'])){
    header("Location: ../login.php");
    exit();
}

// Get user info if available
$fullname = isset($_SESSION['fullname']) ? $_SESSION['fullname'] : 'Teacher';
$role = isset($_SESSION['role']) ? $_SESSION['role'] : 'user';
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AI Assignment Generator | Smart Teaching Assistant</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700;14..32,800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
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
    padding: 30px 40px;
  }

  .header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 20px;
    margin-bottom: 40px;
    padding-bottom: 20px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.2);
  }

  .logo-area h1 {
    font-size: 1.8rem;
    font-weight: 700;
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
  }

  .logo-area p {
    font-size: 0.85rem;
    color: #94a3b8;
    margin-top: 6px;
  }

  .user-area {
    display: flex;
    align-items: center;
    gap: 16px;
    background: rgba(30, 41, 59, 0.5);
    backdrop-filter: blur(10px);
    padding: 8px 20px 8px 16px;
    border-radius: 60px;
    border: 1px solid rgba(96, 165, 250, 0.2);
  }

  .user-avatar {
    width: 42px;
    height: 42px;
    background: linear-gradient(145deg, #3b82f6, #8b5cf6);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 1.1rem;
  }

  .user-info .name {
    font-weight: 600;
    font-size: 0.9rem;
  }

  .user-info .role {
    font-size: 0.7rem;
    color: #94a3b8;
  }

  .logout-link {
    color: #f87171;
    text-decoration: none;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    gap: 6px;
    transition: color 0.3s;
  }

  .logout-link:hover {
    color: #ef4444;
  }

  /* Back to Chatbot Button */
  .back-chatbot {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
    padding: 0.5rem 1.2rem;
    border-radius: 8px;
    text-decoration: none;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
    margin-right: 15px;
  }

  .back-chatbot:hover {
    transform: translateX(-3px);
    box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);
  }

  .header-left {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-wrap: wrap;
  }

  .generator-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 30px;
  }

  @media (max-width: 900px) {
    .generator-grid {
      grid-template-columns: 1fr;
    }
    .app-wrapper {
      padding: 20px;
    }
    .header-left {
      flex-direction: column;
      align-items: flex-start;
    }
  }

  .card {
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(10px);
    border-radius: 32px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    overflow: hidden;
  }

  .card-header {
    padding: 24px 28px 12px 28px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.1);
  }

  .card-header h2 {
    font-size: 1.4rem;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 10px;
  }

  .card-header h2 i {
    color: #60a5fa;
  }

  .card-body {
    padding: 24px 28px;
  }

  .input-group {
    margin-bottom: 20px;
  }

  .input-group label {
    display: block;
    margin-bottom: 8px;
    font-size: 0.85rem;
    font-weight: 500;
    color: #cbd5e1;
  }

  .input-group label i {
    margin-right: 6px;
    color: #60a5fa;
  }

  textarea, input, select {
    width: 100%;
    padding: 14px 18px;
    background: rgba(0, 0, 0, 0.3);
    border: 1px solid rgba(96, 165, 250, 0.2);
    border-radius: 20px;
    color: white;
    font-family: 'Inter', sans-serif;
    font-size: 0.95rem;
    transition: all 0.3s;
  }

  textarea:focus, input:focus, select:focus {
    outline: none;
    border-color: #60a5fa;
    background: rgba(0, 0, 0, 0.5);
    box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.1);
  }

  .btn-primary {
    background: linear-gradient(95deg, #3b82f6, #8b5cf6);
    border: none;
    padding: 14px 28px;
    border-radius: 40px;
    font-weight: 600;
    color: white;
    cursor: pointer;
    font-size: 0.9rem;
    display: inline-flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    justify-content: center;
    transition: all 0.3s;
  }

  .btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 25px -8px rgba(59, 130, 246, 0.4);
  }

  .btn-primary:disabled {
    opacity: 0.6;
    cursor: not-allowed;
    transform: none;
  }

  .btn-secondary {
    background: rgba(51, 65, 85, 0.8);
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 10px 20px;
    border-radius: 40px;
    color: white;
    cursor: pointer;
    font-size: 0.85rem;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.3s;
  }

  .btn-secondary:hover {
    background: rgba(51, 65, 85, 1);
    transform: translateY(-1px);
  }

  .result-card {
    background: rgba(0, 0, 0, 0.3);
    border-radius: 24px;
    padding: 28px;
    border-left: 4px solid #60a5fa;
  }

  .result-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    margin-bottom: 20px;
    padding-bottom: 12px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.2);
  }

  .assignment-content {
    line-height: 1.8;
    font-size: 14px;
    color: #e2e8f0;
    max-height: 70vh;
    overflow-y: auto;
    padding-right: 15px;
    font-family: 'Georgia', 'Times New Roman', 'Inter', serif;
  }

  .assignment-content h1 {
    font-size: 28px;
    font-weight: 700;
    margin-top: 30px;
    margin-bottom: 20px;
    color: #60a5fa;
    border-bottom: 2px solid rgba(96, 165, 250, 0.3);
    padding-bottom: 10px;
  }

  .assignment-content h2 {
    font-size: 22px;
    font-weight: 600;
    margin-top: 25px;
    margin-bottom: 15px;
    color: #a78bfa;
  }

  .assignment-content h3 {
    font-size: 18px;
    font-weight: 600;
    margin-top: 20px;
    margin-bottom: 12px;
    color: #c084fc;
  }

  .assignment-content p {
    margin-bottom: 16px;
    line-height: 1.8;
  }

  .assignment-content ul, 
  .assignment-content ol {
    margin: 12px 0 16px 30px;
  }

  .assignment-content li {
    margin-bottom: 8px;
    line-height: 1.7;
  }

  .assignment-content table {
    width: 100%;
    border-collapse: collapse;
    margin: 20px 0;
    font-size: 13px;
    background: rgba(255, 255, 255, 0.02);
  }

  .assignment-content th {
    background: linear-gradient(135deg, rgba(59, 130, 246, 0.2), rgba(139, 92, 246, 0.2));
    border: 1px solid rgba(96, 165, 250, 0.4);
    padding: 12px 15px;
    text-align: left;
    font-weight: 700;
  }

  .assignment-content td {
    border: 1px solid rgba(96, 165, 250, 0.25);
    padding: 10px 15px;
    vertical-align: top;
  }

  .assignment-content tr:nth-child(even) td {
    background: rgba(255, 255, 255, 0.04);
  }

  .loading-spinner {
    display: inline-block;
    width: 20px;
    height: 20px;
    border: 2px solid rgba(255,255,255,0.3);
    border-radius: 50%;
    border-top-color: white;
    animation: spin 0.8s linear infinite;
  }

  @keyframes spin {
    to { transform: rotate(360deg); }
  }

  .toast-msg {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: #1e293b;
    backdrop-filter: blur(10px);
    padding: 12px 24px;
    border-radius: 60px;
    border-left: 4px solid #10b981;
    color: white;
    font-weight: 500;
    z-index: 1100;
    animation: slideIn 0.3s ease;
  }

  @keyframes slideIn {
    from {
      transform: translateX(100%);
      opacity: 0;
    }
    to {
      transform: translateX(0);
      opacity: 1;
    }
  }

  .fade-out {
    opacity: 0;
    transform: translateX(20px);
    transition: all 0.3s ease;
  }

  .empty-state {
    text-align: center;
    padding: 40px 20px;
    color: #64748b;
  }

  .assignment-content::-webkit-scrollbar {
    width: 8px;
  }

  .assignment-content::-webkit-scrollbar-track {
    background: rgba(0, 0, 0, 0.2);
    border-radius: 10px;
  }

  .assignment-content::-webkit-scrollbar-thumb {
    background: #60a5fa;
    border-radius: 10px;
  }
</style>
</head>
<body>

<div class="app-wrapper">
  <div class="header">
    <div class="header-left">
      <!-- Back to Chatbot Button -->
      <a href="dashboards.php" class="back-chatbot">
        <i class="fas fa-robot"></i> Back to AI Chatbot
      </a>
      <div class="logo-area">
        <h1><i class="fas fa-tasks"></i> AI Assignment Generator</h1>
        <p><i class="fas fa-magic"></i> Create customized assignments in seconds</p>
      </div>
    </div>
    <div class="user-area">
      <div class="user-avatar" id="userAvatar">
        <?php echo strtoupper(substr($fullname, 0, 1)); ?>
      </div>
      <div class="user-info">
        <div class="name"><?php echo htmlspecialchars($fullname); ?></div>
        <div class="role"><?php echo htmlspecialchars($role); ?> · AI Assistant</div>
      </div>
      <a href="../logout.php" class="logout-link"><i class="fas fa-sign-out-alt"></i> Exit</a>
    </div>
  </div>

  <div class="generator-grid">
    <div class="card">
      <div class="card-header">
        <h2><i class="fas fa-pen-fancy"></i> Assignment Details</h2>
      </div>
      <div class="card-body">
        <div class="input-group">
          <label><i class="fas fa-book"></i> Subject / Topic *</label>
          <input type="text" id="topicInput" placeholder="e.g., Algebra, World War II, Photosynthesis" value="Photosynthesis">
        </div>
        <div class="input-group">
          <label><i class="fas fa-users"></i> Grade Level</label>
          <select id="gradeSelect">
            <option value="Grade 5">Grade 5 (10-11 years)</option>
            <option value="Grade 6">Grade 6 (11-12 years)</option>
            <option value="Grade 7" selected>Grade 7 (12-13 years)</option>
            <option value="Grade 8">Grade 8 (13-14 years)</option>
            <option value="Grade 9">Grade 9 (14-15 years)</option>
            <option value="Grade 10">Grade 10 (15-16 years)</option>
            <option value="Grade 11">Grade 11 (16-17 years)</option>
            <option value="Grade 12">Grade 12 (17-18 years)</option>
          </select>
        </div>
        <div class="input-group">
          <label><i class="fas fa-clock"></i> Due Date</label>
          <input type="date" id="dueDateInput">
        </div>
        <div class="input-group">
          <label><i class="fas fa-tasks"></i> Assignment Type</label>
          <select id="assignmentType">
            <option value="essay">📝 Essay</option>
            <option value="research">🔬 Research Paper</option>
            <option value="problem_set">📊 Problem Set</option>
            <option value="project">🎨 Project</option>
            <option value="quiz">✅ Quiz</option>
          </select>
        </div>
        <div class="input-group">
          <label><i class="fas fa-align-left"></i> Additional Instructions</label>
          <textarea id="instructionsInput" rows="3" placeholder="e.g., Include 5 questions, focus on critical thinking, add a rubric..."></textarea>
        </div>
        <button class="btn-primary" id="generateBtn">
          <i class="fas fa-wand-magic"></i> Generate Assignment
        </button>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h2><i class="fas fa-clipboard-list"></i> Generated Assignment</h2>
      </div>
      <div class="card-body" id="resultContainer">
        <div class="empty-state">
          <i class="fas fa-file-alt" style="font-size: 2.5rem; margin-bottom: 15px; opacity: 0.5;"></i>
          <p>Your AI-generated assignment will appear here</p>
          <p style="font-size: 0.8rem; margin-top: 8px;">Enter topic details and click Generate</p>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
marked.setOptions({
    breaks: true,
    gfm: true,
    headerIds: true,
    mangle: false
});

const topicInput = document.getElementById('topicInput');
const gradeSelect = document.getElementById('gradeSelect');
const dueDateInput = document.getElementById('dueDateInput');
const assignmentType = document.getElementById('assignmentType');
const instructionsInput = document.getElementById('instructionsInput');
const generateBtn = document.getElementById('generateBtn');
const resultContainer = document.getElementById('resultContainer');

const defaultDate = new Date();
defaultDate.setDate(defaultDate.getDate() + 7);
dueDateInput.value = defaultDate.toISOString().split('T')[0];

function showLoading() {
    resultContainer.innerHTML = `
        <div style="text-align:center; padding:60px 20px;">
            <div class="loading-spinner" style="width:45px; height:45px; margin:auto; margin-bottom:20px;"></div>
            <h3>🤖 AI is generating your assignment...</h3>
            <p style="color:#94a3b8; margin-top:10px;">Please wait a moment</p>
        </div>
    `;
}

async function handleGenerate() {
    const topic = topicInput.value.trim();
    const grade = gradeSelect.value;
    const dueDate = dueDateInput.value;
    const type = assignmentType.value;
    const instructions = instructionsInput.value.trim();

    if(topic === "") {
        showToast("❌ Please enter a topic", "#ef4444");
        topicInput.focus();
        return;
    }

    showLoading();
    generateBtn.disabled = true;
    generateBtn.innerHTML = `<div class="loading-spinner"></div> Generating...`;

    try {
        const response = await fetch("generate_assignment.php", {
            method: "POST",
            headers: {"Content-Type": "application/json"},
            body: JSON.stringify({
                topic: topic,
                grade: grade,
                due_date: dueDate,
                type: type,
                instructions: instructions
            })
        });

        const data = await response.json();

        if(!data.success) {
            resultContainer.innerHTML = `
                <div class="result-card">
                    <h3 style="color:#f87171;"><i class="fas fa-exclamation-triangle"></i> Error</h3>
                    <p>${escapeHtml(data.message)}</p>
                </div>
            `;
            showToast("❌ Failed to generate assignment", "#ef4444");
        } else {
            const html = marked.parse(data.reply);
            resultContainer.innerHTML = `
                <div class="result-card">
                    <div class="result-header">
                        <h3><i class="fas fa-check-circle" style="color:#10b981;"></i> ${escapeHtml(topic)} - Assignment</h3>
                        <div style="display:flex; gap:10px; flex-wrap:wrap;">
                            <button class="btn-secondary" id="copyBtn"><i class="fas fa-copy"></i> Copy</button>
                            <button class="btn-secondary" id="downloadBtn"><i class="fas fa-download"></i> Text</button>
                            <button class="btn-secondary" id="printBtn"><i class="fas fa-print"></i> Print</button>
                            <button class="btn-secondary" id="fullPdfBtn"><i class="fas fa-file-pdf"></i> Download Full PDF</button>
                        </div>
                    </div>
                    <div class="assignment-content" id="assignmentContent">${html}</div>
                </div>
            `;
            
            // Copy button
            document.getElementById('copyBtn')?.addEventListener('click', () => {
                const textContent = document.getElementById('assignmentContent').innerText;
                navigator.clipboard.writeText(textContent);
                showToast("✅ Copied to clipboard!", "#10b981");
            });
            
            // Download as text
            document.getElementById('downloadBtn')?.addEventListener('click', () => {
                const textContent = document.getElementById('assignmentContent').innerText;
                const blob = new Blob([textContent], {type: "text/plain"});
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = `${topic.replace(/[^a-z0-9]/gi, '_')}_assignment.txt`;
                a.click();
                URL.revokeObjectURL(a.href);
                showToast("💾 Text file downloaded!", "#60a5fa");
            });
            
            // Print button
            document.getElementById('printBtn')?.addEventListener('click', () => {
                const printWindow = window.open('', '_blank');
                const contentHTML = document.getElementById('assignmentContent').innerHTML;
                printWindow.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>${escapeHtml(topic)} - Assignment</title>
                        <meta charset="UTF-8">
                        <style>
                            body { font-family: Arial, sans-serif; padding: 40px; line-height: 1.6; max-width: 1100px; margin: 0 auto; }
                            h1 { color: #2c3e50; border-bottom: 2px solid #3498db; }
                            h2 { color: #3498db; }
                            table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                            th, td { border: 1px solid #ddd; padding: 8px 12px; text-align: left; }
                            th { background: #3498db; color: white; }
                            @media print { body { padding: 20px; } }
                        </style>
                    </head>
                    <body>${contentHTML}</body>
                    </html>
                `);
                printWindow.document.close();
                printWindow.print();
                showToast("🖨️ Print window opened", "#60a5fa");
            });
            
            // FULL PDF DOWNLOAD
            document.getElementById('fullPdfBtn')?.addEventListener('click', () => {
                const element = document.getElementById('assignmentContent');
                const topicName = topicInput.value.trim() || 'assignment';
                const assignmentTypeValue = assignmentType.value;
                const gradeValue = gradeSelect.value;
                const dueDateValue = dueDateInput.value;
                const filename = `${topicName.replace(/[^a-z0-9]/gi, '_')}_${assignmentTypeValue}_assignment.pdf`;
                
                showToast("📄 Generating complete PDF...", "#60a5fa");
                
                const pdfContainer = document.createElement('div');
                pdfContainer.style.backgroundColor = 'white';
                pdfContainer.style.padding = '40px';
                pdfContainer.style.fontFamily = 'Arial, sans-serif';
                pdfContainer.style.maxWidth = '1100px';
                pdfContainer.style.margin = '0 auto';
                pdfContainer.style.color = '#333';
                
                const header = document.createElement('div');
                header.style.textAlign = 'center';
                header.style.marginBottom = '30px';
                header.style.paddingBottom = '20px';
                header.style.borderBottom = '2px solid #3498db';
                header.innerHTML = `
                    <h1 style="color:#2c3e50; margin:0;">${escapeHtml(topicName)} Assignment</h1>
                    <p style="color:#666; margin:10px 0 0;">
                        <strong>Type:</strong> ${escapeHtml(assignmentTypeValue)} | 
                        <strong>Grade:</strong> ${escapeHtml(gradeValue)}
                    </p>
                    <p style="color:#666; margin:5px 0 0;">
                        <strong>Due Date:</strong> ${dueDateValue ? new Date(dueDateValue).toLocaleDateString() : 'To be announced'}
                    </p>
                `;
                
                const contentClone = element.cloneNode(true);
                contentClone.style.color = '#333';
                contentClone.style.fontSize = '12pt';
                contentClone.style.lineHeight = '1.6';
                contentClone.style.maxHeight = 'none';
                contentClone.style.overflow = 'visible';
                
                const h1s = contentClone.querySelectorAll('h1');
                h1s.forEach(h => {
                    h.style.color = '#2c3e50';
                    h.style.borderBottom = '2px solid #3498db';
                    h.style.paddingBottom = '10px';
                });
                
                const h2s = contentClone.querySelectorAll('h2');
                h2s.forEach(h => h.style.color = '#3498db');
                
                const h3s = contentClone.querySelectorAll('h3');
                h3s.forEach(h => h.style.color = '#9b59b6');
                
                const tables = contentClone.querySelectorAll('table');
                tables.forEach(table => {
                    table.style.width = '100%';
                    table.style.borderCollapse = 'collapse';
                    const ths = table.querySelectorAll('th');
                    ths.forEach(th => {
                        th.style.background = '#3498db';
                        th.style.color = 'white';
                        th.style.padding = '10px';
                    });
                    const tds = table.querySelectorAll('td');
                    tds.forEach(td => td.style.padding = '8px');
                });
                
                const footer = document.createElement('div');
                footer.style.textAlign = 'center';
                footer.style.marginTop = '40px';
                footer.style.paddingTop = '20px';
                footer.style.borderTop = '1px solid #ddd';
                footer.style.fontSize = '10pt';
                footer.style.color = '#999';
                footer.innerHTML = `<p>Generated by ZEST SSD AI | ${new Date().toLocaleDateString()}</p>`;
                
                pdfContainer.appendChild(header);
                pdfContainer.appendChild(contentClone);
                pdfContainer.appendChild(footer);
                
                document.body.appendChild(pdfContainer);
                
                const opt = {
                    margin: [0.5, 0.5, 0.5, 0.5],
                    filename: filename,
                    image: { type: 'jpeg', quality: 0.98 },
                    html2canvas: { scale: 2, letterRendering: true },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' }
                };
                
                html2pdf().set(opt).from(pdfContainer).save().then(() => {
                    document.body.removeChild(pdfContainer);
                    showToast("✅ Full PDF downloaded!", "#10b981");
                }).catch(err => {
                    document.body.removeChild(pdfContainer);
                    showToast("❌ PDF generation failed", "#ef4444");
                });
            });
            
            showToast("✅ Assignment generated successfully!", "#10b981");
        }
    } catch(error) {
        console.error("Fetch error:", error);
        resultContainer.innerHTML = `<div class="result-card"><h3 style="color:#f87171;">Error</h3><p>${escapeHtml(error.message)}</p></div>`;
        showToast("❌ Connection failed", "#ef4444");
    }

    generateBtn.disabled = false;
    generateBtn.innerHTML = `<i class="fas fa-wand-magic"></i> Generate Assignment`;
}

function showToast(message, color = "#60a5fa") {
    let toast = document.querySelector('.toast-msg');
    if(toast) toast.remove();
    
    const div = document.createElement('div');
    div.className = 'toast-msg';
    div.style.borderLeftColor = color;
    div.innerHTML = `<i class="fas ${color === '#10b981' ? 'fa-check-circle' : color === '#ef4444' ? 'fa-exclamation-circle' : 'fa-info-circle'}"></i> ${message}`;
    document.body.appendChild(div);
    
    setTimeout(() => {
        div.classList.add('fade-out');
        setTimeout(() => div.remove(), 300);
    }, 3000);
}

function escapeHtml(str) {
    if(!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

topicInput.addEventListener('keypress', function(e) {
    if(e.key === 'Enter' && topicInput.value.trim() !== '') {
        handleGenerate();
    }
});

generateBtn.addEventListener('click', handleGenerate);

const userName = `<?php echo htmlspecialchars($fullname); ?>`;
const avatarDiv = document.getElementById('userAvatar');
if(userName && avatarDiv) {
    avatarDiv.innerText = userName.charAt(0).toUpperCase();
}
</script>
</body>
</html>