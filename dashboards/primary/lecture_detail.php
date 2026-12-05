<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../models/Resource.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('student');

// Check if resource ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: dashboard.php");
    exit();
}

$resourceId = intval($_GET['id']);
$educationLevel = $_SESSION['education_level'] ?? 'primary8';

// Initialize resource model
$resourceModel = new Resource();
$resource = $resourceModel->getResourceById($resourceId);

// Check if resource exists and matches user's education level
if (!$resource || $resource['education_level'] !== $educationLevel) {
    header("Location: dashboard.php");
    exit();
}

// Increment view count
$resourceModel->incrementViewCount($resourceId);

// Get related resources
$relatedResources = $resourceModel->getResourcesBySubject($educationLevel, $resource['subject']);
$relatedResources = array_filter($relatedResources, function($r) use ($resourceId) {
    return $r['id'] !== $resourceId;
});
$relatedResources = array_slice($relatedResources, 0, 3);

// Include header
include 'includes/header.php';
?>

<div class="lecture-detail-container">
    <nav class="lecture-breadcrumb">
        <a href="dashboard.php">Dashboard</a>
        <i class="fas fa-chevron-right"></i>
        <a href="subject_detail.php?subject=<?php echo urlencode($resource['subject']); ?>">
            <?php echo htmlspecialchars($resource['subject']); ?>
        </a>
        <i class="fas fa-chevron-right"></i>
        <span><?php echo htmlspecialchars($resource['title']); ?></span>
    </nav>
    
    <div class="lecture-content">
        <div class="lecture-main">
            <div class="lecture-header">
                <div class="lecture-title-section">
                    <h1><?php echo htmlspecialchars($resource['title']); ?></h1>
                    <div class="lecture-meta">
                        <span class="meta-badge subject-badge">
                            <i class="fas fa-book"></i>
                            <?php echo htmlspecialchars($resource['subject']); ?>
                        </span>
                        <span class="meta-badge level-badge">
                            <i class="fas fa-graduation-cap"></i>
                            <?php echo ucfirst($resource['difficulty_level']); ?>
                        </span>
                        <span class="meta-badge time-badge">
                            <i class="fas fa-clock"></i>
                            <?php echo $resource['duration_minutes'] ?? 'N/A'; ?> min
                        </span>
                    </div>
                </div>
                
                <div class="lecture-actions">
                    <button class="action-btn" onclick="markAsComplete()">
                        <i class="far fa-check-circle"></i>
                        Mark Complete
                    </button>
                    <button class="action-btn" onclick="toggleFavorite()">
                        <i class="far fa-star"></i>
                        Favorite
                    </button>
                    <?php if ($resource['type'] === 'pdf'): ?>
                    <a href="../../uploads/<?php echo htmlspecialchars($resource['file_path']); ?>" 
                       class="action-btn" download>
                        <i class="fas fa-download"></i>
                        Download
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="lecture-body">
                <?php if ($resource['type'] === 'video'): ?>
                <div class="video-player">
                    <div class="video-placeholder">
                        <i class="fas fa-play-circle"></i>
                        <p>Video Player</p>
                        <small>Video URL: <?php echo htmlspecialchars($resource['file_path']); ?></small>
                    </div>
                </div>
                <?php elseif ($resource['type'] === 'pdf'): ?>
                <div class="pdf-viewer">
                    <iframe src="../../uploads/<?php echo htmlspecialchars($resource['file_path']); ?>" 
                            width="100%" height="600px">
                        Your browser does not support PDFs.
                    </iframe>
                </div>
                <?php else: ?>
                <div class="content-viewer">
                    <div class="content-text">
                        <?php echo nl2br(htmlspecialchars($resource['description'])); ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="lecture-description">
                    <h3>Description</h3>
                    <p><?php echo nl2br(htmlspecialchars($resource['description'])); ?></p>
                </div>
                
                <?php if ($resource['type'] === 'quiz'): ?>
                <div class="quiz-section">
                    <h3>Take Quiz</h3>
                    <div class="quiz-info">
                        <p>Test your understanding of this material by taking the quiz.</p>
                        <a href="#" class="btn btn-primary btn-lg">
                            <i class="fas fa-play"></i> Start Quiz
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="lecture-sidebar">
            <div class="sidebar-section">
                <h3>Related Materials</h3>
                <?php if (empty($relatedResources)): ?>
                <p class="no-related">No related materials found.</p>
                <?php else: ?>
                <div class="related-list">
                    <?php foreach ($relatedResources as $related): ?>
                    <a href="lecture_detail.php?id=<?php echo $related['id']; ?>" class="related-item">
                        <div class="related-icon">
                            <i class="fas fa-<?php echo $related['type'] === 'video' ? 'video' : 
                                                ($related['type'] === 'quiz' ? 'question-circle' : 'file-pdf'); ?>"></i>
                        </div>
                        <div class="related-content">
                            <h4><?php echo htmlspecialchars(substr($related['title'], 0, 50)); ?></h4>
                            <p><?php echo htmlspecialchars(substr($related['description'], 0, 70)); ?>...</p>
                            <span class="related-meta">
                                <?php echo $related['duration_minutes'] ?? '0'; ?> min • 
                                <?php echo ucfirst($related['difficulty_level']); ?>
                            </span>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="sidebar-section progress-section">
                <h3>Your Progress</h3>
                <div class="progress-circle" data-value="0">
                    <svg width="100" height="100" viewBox="0 0 100 100">
                        <circle cx="50" cy="50" r="45" fill="none" stroke="#e2e8f0" stroke-width="10"/>
                        <circle cx="50" cy="50" r="45" fill="none" stroke="#4361ee" stroke-width="10" 
                                stroke-linecap="round" stroke-dasharray="283" stroke-dashoffset="283"/>
                    </svg>
                    <div class="progress-text">0%</div>
                </div>
                <button class="btn btn-secondary btn-block" onclick="updateProgress()">
                    Update Progress
                </button>
            </div>
            
            <div class="sidebar-section notes-section">
                <h3>My Notes</h3>
                <textarea id="lectureNotes" placeholder="Add your notes here..."></textarea>
                <button class="btn btn-primary btn-block" onclick="saveNotes()">
                    <i class="fas fa-save"></i> Save Notes
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.lecture-detail-container {
    max-width: 1400px;
    margin: 2rem auto;
    padding: 0 1rem;
}

.lecture-breadcrumb {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    margin-bottom: 2rem;
    color: var(--text-secondary);
    flex-wrap: wrap;
}

.lecture-breadcrumb a {
    color: var(--primary);
    text-decoration: none;
}

.lecture-breadcrumb a:hover {
    text-decoration: underline;
}

.lecture-breadcrumb i {
    font-size: 0.75rem;
}

.lecture-content {
    display: grid;
    grid-template-columns: 1fr 350px;
    gap: 2rem;
}

@media (max-width: 1024px) {
    .lecture-content {
        grid-template-columns: 1fr;
    }
}

.lecture-header {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 2rem;
    flex-wrap: wrap;
    gap: 1rem;
}

.lecture-title-section h1 {
    margin-bottom: 1rem;
}

.lecture-meta {
    display: flex;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.meta-badge {
    padding: 0.25rem 0.75rem;
    border-radius: var(--radius-full);
    font-size: 0.875rem;
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}

.subject-badge {
    background: var(--primary-light);
    color: var(--primary);
}

.level-badge {
    background: var(--warning-light);
    color: var(--warning);
}

.time-badge {
    background: var(--success-light);
    color: var(--success);
}

.lecture-actions {
    display: flex;
    gap: 0.5rem;
}

.action-btn {
    padding: 0.5rem 1rem;
    border: 2px solid var(--border-color);
    background: var(--bg-secondary);
    border-radius: var(--radius);
    cursor: pointer;
    transition: var(--transition);
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
    color: var(--text-primary);
    text-decoration: none;
}

.action-btn:hover {
    background: var(--primary);
    color: white;
    border-color: var(--primary);
}

.lecture-body {
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    padding: 2rem;
    box-shadow: var(--shadow);
}

.video-player, .pdf-viewer, .content-viewer {
    margin-bottom: 2rem;
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--bg-secondary);
}

.video-placeholder {
    height: 400px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    color: var(--text-secondary);
}

.video-placeholder i {
    font-size: 4rem;
    margin-bottom: 1rem;
    color: var(--primary);
}

.lecture-description {
    margin-top: 2rem;
    padding-top: 2rem;
    border-top: 1px solid var(--border-color);
}

.quiz-section {
    margin-top: 2rem;
    padding: 2rem;
    background: var(--bg-secondary);
    border-radius: var(--radius-lg);
    text-align: center;
}

.quiz-info {
    max-width: 400px;
    margin: 0 auto;
}

/* Sidebar styles */
.sidebar-section {
    background: var(--bg-card);
    border-radius: var(--radius-lg);
    padding: 1.5rem;
    margin-bottom: 1.5rem;
    box-shadow: var(--shadow);
}

.sidebar-section h3 {
    margin-bottom: 1rem;
    font-size: 1.25rem;
}

.no-related {
    color: var(--text-secondary);
    font-style: italic;
    text-align: center;
    padding: 1rem;
}

.related-list {
    display: flex;
    flex-direction: column;
    gap: 1rem;
}

.related-item {
    display: flex;
    gap: 1rem;
    padding: 1rem;
    background: var(--bg-secondary);
    border-radius: var(--radius);
    text-decoration: none;
    color: var(--text-primary);
    transition: var(--transition);
}

.related-item:hover {
    background: var(--primary-light);
    transform: translateX(5px);
}

.related-icon {
    width: 40px;
    height: 40px;
    background: var(--primary);
    border-radius: var(--radius);
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    flex-shrink: 0;
}

.related-content h4 {
    margin-bottom: 0.25rem;
    font-size: 1rem;
}

.related-content p {
    font-size: 0.875rem;
    color: var(--text-secondary);
    margin-bottom: 0.5rem;
    line-height: 1.4;
}

.related-meta {
    font-size: 0.75rem;
    color: var(--text-tertiary);
}

.progress-section {
    text-align: center;
}

.progress-circle {
    position: relative;
    width: 100px;
    height: 100px;
    margin: 0 auto 1rem;
}

.progress-circle svg {
    transform: rotate(-90deg);
}

.progress-circle circle:last-child {
    transition: stroke-dashoffset 1s ease;
}

.progress-text {
    position: absolute;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    font-size: 1.5rem;
    font-weight: bold;
    color: var(--primary);
}

.notes-section textarea {
    width: 100%;
    height: 150px;
    padding: 1rem;
    border: 2px solid var(--border-color);
    border-radius: var(--radius);
    background: var(--bg-primary);
    color: var(--text-primary);
    font-family: inherit;
    resize: vertical;
    margin-bottom: 1rem;
}

.notes-section textarea:focus {
    outline: none;
    border-color: var(--primary);
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Load saved notes
    const notes = localStorage.getItem('lecture_notes_' + <?php echo $resourceId; ?>) || '';
    document.getElementById('lectureNotes').value = notes;
    
    // Load saved progress
    const progress = localStorage.getItem('lecture_progress_' + <?php echo $resourceId; ?>) || 0;
    updateProgressDisplay(progress);
    
    // Load favorite status
    const isFavorite = localStorage.getItem('lecture_favorite_' + <?php echo $resourceId; ?>) === 'true';
    if (isFavorite) {
        const favoriteBtn = document.querySelector('[onclick="toggleFavorite()"]');
        if (favoriteBtn) {
            favoriteBtn.innerHTML = '<i class="fas fa-star"></i> Favorited';
            favoriteBtn.style.color = '#f59e0b';
        }
    }
});

function markAsComplete() {
    const progress = 100;
    localStorage.setItem('lecture_progress_' + <?php echo $resourceId; ?>, progress);
    updateProgressDisplay(progress);
    
    // Show success message
    if (window.EduSmart) {
        window.EduSmart.showNotification('Marked as complete!', 'success');
    }
    
    // Update button
    const completeBtn = document.querySelector('[onclick="markAsComplete()"]');
    if (completeBtn) {
        completeBtn.innerHTML = '<i class="fas fa-check-circle"></i> Completed';
        completeBtn.style.background = 'var(--success)';
        completeBtn.style.color = 'white';
        completeBtn.disabled = true;
    }
}

function toggleFavorite() {
    const favoriteBtn = document.querySelector('[onclick="toggleFavorite()"]');
    const isFavorite = localStorage.getItem('lecture_favorite_' + <?php echo $resourceId; ?>) === 'true';
    
    if (isFavorite) {
        localStorage.removeItem('lecture_favorite_' + <?php echo $resourceId; ?>);
        favoriteBtn.innerHTML = '<i class="far fa-star"></i> Favorite';
        favoriteBtn.style.color = '';
        
        if (window.EduSmart) {
            window.EduSmart.showNotification('Removed from favorites', 'info');
        }
    } else {
        localStorage.setItem('lecture_favorite_' + <?php echo $resourceId; ?>, 'true');
        favoriteBtn.innerHTML = '<i class="fas fa-star"></i> Favorited';
        favoriteBtn.style.color = '#f59e0b';
        
        if (window.EduSmart) {
            window.EduSmart.showNotification('Added to favorites!', 'success');
        }
    }
}

function saveNotes() {
    const notes = document.getElementById('lectureNotes').value;
    localStorage.setItem('lecture_notes_' + <?php echo $resourceId; ?>, notes);
    
    if (window.EduSmart) {
        window.EduSmart.showNotification('Notes saved!', 'success');
    }
}

function updateProgress() {
    const progress = prompt('Enter progress percentage (0-100):', '0');
    if (progress !== null) {
        const progressNum = parseInt(progress);
        if (!isNaN(progressNum) && progressNum >= 0 && progressNum <= 100) {
            localStorage.setItem('lecture_progress_' + <?php echo $resourceId; ?>, progressNum);
            updateProgressDisplay(progressNum);
            
            if (window.EduSmart) {
                window.EduSmart.showNotification('Progress updated!', 'success');
            }
        } else {
            if (window.EduSmart) {
                window.EduSmart.showNotification('Please enter a valid number between 0 and 100', 'error');
            }
        }
    }
}

function updateProgressDisplay(progress) {
    const progressCircle = document.querySelector('.progress-circle');
    const progressText = progressCircle.querySelector('.progress-text');
    const circle = progressCircle.querySelector('circle:last-child');
    
    const circumference = 2 * Math.PI * 45;
    const offset = circumference - (progress / 100) * circumference;
    
    circle.style.strokeDashoffset = offset;
    progressText.textContent = progress + '%';
    
    // Update data attribute for CSS animations
    progressCircle.setAttribute('data-value', progress);
    
    // Update complete button if progress is 100%
    if (progress === 100) {
        const completeBtn = document.querySelector('[onclick="markAsComplete()"]');
        if (completeBtn) {
            completeBtn.innerHTML = '<i class="fas fa-check-circle"></i> Completed';
            completeBtn.style.background = 'var(--success)';
            completeBtn.style.color = 'white';
            completeBtn.disabled = true;
        }
    }
}
</script>

<?php include 'includes/footer.php'; ?>