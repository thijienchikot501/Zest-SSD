<?php
// ai_presentation_generator.php - Main presentation generator page
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../../login.php");
    exit();
}

require_once $_SERVER['DOCUMENT_ROOT'] . '/includes/config.php';

$fullname = $_SESSION['name'] ?? $_SESSION['fullname'] ?? 'Student';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
<title>AI Presentation Generator - ZEST SSD</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,300;14..32,400;14..32,500;14..32,600;14..32,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<!-- Include pptxgenjs for PowerPoint generation -->
<script src="https://cdn.jsdelivr.net/npm/pptxgenjs@3.12.0/dist/pptxgen.bundle.js"></script>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    background: linear-gradient(135deg, #0f172a 0%, #0a0f1c 100%);
    color: #e2e8f0;
    min-height: 100vh;
}

.app-wrapper {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
    display: flex;
    gap: 20px;
    min-height: 100vh;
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

.menu a:hover, .menu a.active {
    background: rgba(96, 165, 250, 0.15);
    color: white;
}

.menu a.active {
    border-left: 3px solid #60a5fa;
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
    margin: 20px auto 10px;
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
    background: rgba(15, 23, 42, 0.6);
    backdrop-filter: blur(10px);
    border-radius: 24px;
    border: 1px solid rgba(96, 165, 250, 0.15);
    overflow: hidden;
    display: flex;
    flex-direction: column;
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

.menu-toggle {
    display: none;
    font-size: 24px;
    cursor: pointer;
    margin-right: 12px;
}

/* Generator Card */
.generator-card {
    padding: 32px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.15);
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 10px;
    font-weight: 600;
    color: #cbd5e1;
    font-size: 14px;
}

.form-group label i {
    color: #60a5fa;
    margin-right: 8px;
}

.form-control {
    width: 100%;
    padding: 14px 16px;
    background: rgba(0, 0, 0, 0.4);
    border: 1px solid rgba(96, 165, 250, 0.2);
    border-radius: 16px;
    color: #e2e8f0;
    font-size: 14px;
    transition: all 0.3s;
    font-family: 'Inter', sans-serif;
}

.form-control:focus {
    outline: none;
    border-color: #60a5fa;
    box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.1);
}

textarea.form-control {
    min-height: 100px;
    resize: vertical;
}

.row {
    display: flex;
    gap: 20px;
    flex-wrap: wrap;
}

.row .form-group {
    flex: 1;
}

.btn {
    padding: 14px 28px;
    border: none;
    border-radius: 40px;
    cursor: pointer;
    font-size: 14px;
    font-weight: 600;
    transition: all 0.3s;
    display: inline-flex;
    align-items: center;
    gap: 10px;
}

.btn-primary {
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 10px 20px -5px rgba(59, 130, 246, 0.3);
}

.btn-success {
    background: linear-gradient(135deg, #10b981, #059669);
    color: white;
}

.btn-danger {
    background: linear-gradient(135deg, #ef4444, #dc2626);
    color: white;
}

.btn-secondary {
    background: rgba(255, 255, 255, 0.1);
    color: #cbd5e1;
    border: 1px solid rgba(96, 165, 250, 0.3);
}

/* Action Buttons */
.action-buttons {
    display: none;
    gap: 12px;
    padding: 20px 32px;
    border-bottom: 1px solid rgba(96, 165, 250, 0.15);
    flex-wrap: wrap;
}

/* Loading */
.loading {
    display: none;
    text-align: center;
    padding: 40px;
}

.loading i {
    font-size: 40px;
    background: linear-gradient(135deg, #3b82f6, #8b5cf6);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    animation: spin 1s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}

/* Slide Preview */
.slide-preview {
    padding: 32px;
    overflow-y: auto;
    max-height: 500px;
}

.slide-card {
    background: rgba(30, 41, 59, 0.9);
    border: 1px solid rgba(96, 165, 250, 0.2);
    padding: 24px;
    border-radius: 20px;
    margin-bottom: 20px;
    transition: all 0.3s;
    animation: fadeIn 0.4s ease;
}

.slide-card:hover {
    border-color: rgba(96, 165, 250, 0.4);
    transform: translateY(-2px);
}

.slide-card h3 {
    background: linear-gradient(135deg, #60a5fa, #a78bfa);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
    margin-bottom: 16px;
    font-size: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
    border-left: 3px solid #60a5fa;
    padding-left: 16px;
}

.slide-card ul {
    margin-left: 20px;
    margin-top: 12px;
}

.slide-card li {
    margin-bottom: 10px;
    line-height: 1.6;
}

.slide-card p {
    line-height: 1.7;
    margin-bottom: 12px;
}

.speaker-notes {
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px dashed rgba(96, 165, 250, 0.3);
    font-size: 13px;
    color: #94a3b8;
    font-style: italic;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(15px); }
    to { opacity: 1; transform: translateY(0); }
}

/* Toast */
.toast {
    position: fixed;
    bottom: 30px;
    right: 30px;
    background: rgba(30, 41, 59, 0.95);
    backdrop-filter: blur(10px);
    border: 1px solid rgba(96, 165, 250, 0.3);
    padding: 14px 24px;
    border-radius: 40px;
    display: none;
    z-index: 1000;
    font-size: 14px;
    animation: slideUp 0.3s ease;
}

@keyframes slideUp {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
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
    .row {
        flex-direction: column;
        gap: 0;
    }
}

@media (max-width: 600px) {
    .generator-card, .action-buttons, .slide-preview {
        padding: 20px;
    }
    .btn {
        width: 100%;
        justify-content: center;
    }
}
</style>
</head>
<body>
<div class="app-wrapper">
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
        <div class="logo">
            <h1>ZEST SSD</h1>
        </div>
        <div class="menu">
            <a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
            <a href="ai_assistant.php"><i class="fas fa-robot"></i> AI Assistant</a>
            <a href="ai_presentation_generator.php" class="active"><i class="fas fa-file-powerpoint"></i> Presentation Generator</a>
            <a href="summarizer.php"><i class="fas fa-file-alt"></i> Summarizer</a>
            <a href="quiz.php"><i class="fas fa-question-circle"></i> Quiz Generator</a>
        </div>
        <div class="profile-circle">
            <?php echo strtoupper(substr($fullname, 0, 1)); ?>
        </div>
        <div style="text-align: center; font-size: 12px; color: #94a3b8;">
            <?php echo htmlspecialchars($fullname); ?>
        </div>
        <a href="../logout.php" class="logout-btn"><i class="fas fa-sign-out-alt"></i> Logout</a>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="topbar">
            <div style="display: flex; align-items: center;">
                <span class="menu-toggle" onclick="toggleMenu()"><i class="fas fa-bars"></i></span>
                <h2><i class="fas fa-file-powerpoint"></i> AI Presentation Generator</h2>
            </div>
            <div class="profile-circle" style="width: 40px; height: 40px;">
                <?php echo strtoupper(substr($fullname, 0, 1)); ?>
            </div>
        </div>

        <!-- Generator Form -->
        <div class="generator-card">
            <form id="presentationForm">
                <div class="form-group">
                    <label><i class="fas fa-tag"></i> Presentation Topic</label>
                    <input type="text" id="topic" class="form-control" placeholder="e.g., The Impact of Climate Change on Agriculture" required>
                </div>

                <div class="row">
                    <div class="form-group">
                        <label><i class="fas fa-layer-group"></i> Presentation Type</label>
                        <select id="presentationType" class="form-control">
                            <option value="academic">📚 Academic</option>
                            <option value="research">🔬 Research</option>
                            <option value="project">🎯 Project Defense</option>
                            <option value="seminar">🎤 Seminar</option>
                            <option value="business">💼 Business</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-columns"></i> Number of Slides</label>
                        <select id="slides" class="form-control">
                            <option value="5">5 Slides</option>
                            <option value="10" selected>10 Slides</option>
                            <option value="15">15 Slides</option>
                            <option value="20">20 Slides</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label><i class="fas fa-pen-alt"></i> Additional Instructions (Optional)</label>
                    <textarea id="instructions" class="form-control" placeholder="Any specific requirements, focus areas, or audience details..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary" id="generateBtn">
                    <i class="fas fa-magic"></i> Generate with Gemini AI
                </button>
            </form>

            <div class="loading" id="loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Generating your presentation with Gemini AI...</p>
            </div>
        </div>

        <!-- Action Buttons -->
        <div class="action-buttons" id="actionButtons">
            <button class="btn btn-success" onclick="downloadPowerPoint()">
                <i class="fas fa-file-powerpoint"></i> Download PowerPoint (PPTX)
            </button>
            <button class="btn btn-secondary" onclick="copyToClipboard()">
                <i class="fas fa-copy"></i> Copy Outline
            </button>
            <button class="btn btn-danger" onclick="window.print()">
                <i class="fas fa-print"></i> Print Preview
            </button>
        </div>

        <!-- Presentation Output -->
        <div id="presentationOutput" class="slide-preview"></div>
    </div>
</div>

<div id="toast" class="toast"></div>

<script>
let currentPresentation = null;

function toggleMenu() {
    document.getElementById("sidebar").classList.toggle("active");
}

function showToast(message, isError = false) {
    const toast = document.getElementById('toast');
    toast.textContent = message;
    toast.style.background = isError ? 'rgba(239, 68, 68, 0.95)' : 'rgba(30, 41, 59, 0.95)';
    toast.style.borderColor = isError ? '#ef4444' : '#60a5fa';
    toast.style.display = 'block';
    
    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.3s';
        setTimeout(() => {
            toast.style.display = 'none';
            toast.style.opacity = '1';
        }, 300);
    }, 3000);
}

function copyToClipboard() {
    if (!currentPresentation || !currentPresentation.slides) {
        showToast('No presentation generated yet', true);
        return;
    }
    
    let outline = currentPresentation.title + "\n\n";
    currentPresentation.slides.forEach(slide => {
        outline += `Slide ${slide.slide_number}: ${slide.title}\n`;
        outline += `${slide.content}\n`;
        if (slide.bullet_points && slide.bullet_points.length) {
            slide.bullet_points.forEach(point => {
                outline += `  • ${point}\n`;
            });
        }
        outline += "\n";
    });
    
    navigator.clipboard.writeText(outline).then(() => {
        showToast('Outline copied to clipboard!');
    }).catch(() => {
        showToast('Failed to copy', true);
    });
}

function downloadPowerPoint() {
    if (!currentPresentation || !currentPresentation.slides) {
        showToast('Please generate a presentation first', true);
        return;
    }
    
    try {
        const PptxGenJS = window.PptxGenJS;
        const pptx = new PptxGenJS();
        
        // Set presentation properties
        pptx.layout = 'LAYOUT_WIDE';
        pptx.defineLayout({ name:'WIDE', width:10, height:5.625 });
        pptx.layout = 'WIDE';
        
        // Add title slide
        let firstSlide = pptx.addSlide();
        firstSlide.addText(currentPresentation.title, {
            x: 0.5, y: 2, w: 9, h: 1.5,
            fontSize: 36, bold: true, color: '3B82F6',
            align: 'center'
        });
        firstSlide.addText('Generated by ZEST SSD AI', {
            x: 0.5, y: 3.8, w: 9, h: 0.5,
            fontSize: 14, color: '666666', align: 'center'
        });
        
        // Add content slides
        currentPresentation.slides.forEach(slide => {
            let pptSlide = pptx.addSlide();
            
            // Slide title
            pptSlide.addText(slide.title, {
                x: 0.5, y: 0.3, w: 9, h: 0.8,
                fontSize: 28, bold: true, color: '3B82F6'
            });
            
            // Bullet points
            let yPos = 1.3;
            if (slide.bullet_points && slide.bullet_points.length) {
                let bulletText = slide.bullet_points.map(p => `• ${p}`).join('\n');
                pptSlide.addText(bulletText, {
                    x: 0.7, y: yPos, w: 8.5, h: 3,
                    fontSize: 14, bullet: true
                });
                yPos += 3.2;
            }
            
            // Content paragraph
            if (slide.content) {
                pptSlide.addText(slide.content, {
                    x: 0.7, y: yPos, w: 8.5, h: 1,
                    fontSize: 12, color: '555555'
                });
            }
            
            // Speaker notes
            if (slide.speaker_notes) {
                pptx.addNotes(pptSlide, slide.speaker_notes);
            }
        });
        
        // Add thank you slide
        let lastSlide = pptx.addSlide();
        lastSlide.addText('Thank You', {
            x: 0.5, y: 2, w: 9, h: 1,
            fontSize: 32, bold: true, align: 'center', color: '3B82F6'
        });
        lastSlide.addText('Questions?', {
            x: 0.5, y: 3, w: 9, h: 0.8,
            fontSize: 20, align: 'center', color: '666666'
        });
        
        // Save the file
        const topic = document.getElementById('topic').value || 'presentation';
        const filename = topic.replace(/[^a-z0-9]/gi, '_').toLowerCase();
        pptx.writeFile({ fileName: `${filename}_presentation.pptx` });
        
        showToast('PowerPoint file generated successfully!');
    } catch (error) {
        console.error('PowerPoint generation error:', error);
        showToast('Failed to generate PowerPoint. Please try again.', true);
    }
}

function renderSlides(presentationData) {
    const output = document.getElementById('presentationOutput');
    output.innerHTML = '';
    
    currentPresentation = presentationData;
    
    presentationData.slides.forEach(slide => {
        const card = document.createElement('div');
        card.className = 'slide-card';
        
        let bulletHtml = '';
        if (slide.bullet_points && slide.bullet_points.length) {
            bulletHtml = '<ul>';
            slide.bullet_points.forEach(point => {
                bulletHtml += `<li>${escapeHtml(point)}</li>`;
            });
            bulletHtml += '</ul>';
        }
        
        let speakerHtml = '';
        if (slide.speaker_notes) {
            speakerHtml = `<div class="speaker-notes"><i class="fas fa-microphone-alt"></i> Speaker Note: ${escapeHtml(slide.speaker_notes)}</div>`;
        }
        
        card.innerHTML = `
            <h3><i class="fas fa-chalkboard"></i> Slide ${slide.slide_number}: ${escapeHtml(slide.title)}</h3>
            <p>${escapeHtml(slide.content)}</p>
            ${bulletHtml}
            ${speakerHtml}
        `;
        
        output.appendChild(card);
    });
    
    document.getElementById('actionButtons').style.display = 'flex';
}

function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

// Form submission
document.getElementById('presentationForm').addEventListener('submit', async function(e) {
    e.preventDefault();
    
    const topic = document.getElementById('topic').value.trim();
    if (!topic) {
        showToast('Please enter a presentation topic', true);
        return;
    }
    
    const generateBtn = document.getElementById('generateBtn');
    const loading = document.getElementById('loading');
    const presentationOutput = document.getElementById('presentationOutput');
    const actionButtons = document.getElementById('actionButtons');
    
    generateBtn.disabled = true;
    loading.style.display = 'block';
    presentationOutput.innerHTML = '';
    actionButtons.style.display = 'none';
    
    const formData = {
        topic: topic,
        presentationType: document.getElementById('presentationType').value,
        slides: parseInt(document.getElementById('slides').value),
        instructions: document.getElementById('instructions').value
    };
    
    try {
        const response = await fetch('gemini_presentation_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(formData)
        });
        
        const result = await response.json();
        
        if (result.success) {
            let presentationData;
            try {
                presentationData = typeof result.presentation === 'string' 
                    ? JSON.parse(result.presentation) 
                    : result.presentation;
            } catch (e) {
                console.error('Parse error:', e);
                presentationData = { title: topic, slides: [] };
            }
            renderSlides(presentationData);
            showToast('Presentation generated successfully with Gemini AI!');
        } else {
            showToast(result.message || 'Generation failed', true);
        }
    } catch (error) {
        console.error('Error:', error);
        showToast('Network error. Please try again.', true);
    } finally {
        generateBtn.disabled = false;
        loading.style.display = 'none';
    }
});

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(e) {
    const sidebar = document.getElementById('sidebar');
    const toggle = document.querySelector('.menu-toggle');
    if (window.innerWidth <= 900 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(e.target) && !toggle.contains(e.target)) {
            sidebar.classList.remove('active');
        }
    }
});
</script>
</body>
</html>