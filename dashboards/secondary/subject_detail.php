<?php
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../controllers/AuthController.php';
require_once __DIR__ . '/../../../models/Resource.php';

$authController = new AuthController();
$authController->requireLogin();
$authController->requireRole('student');

if (!isset($_GET['subject']) || empty($_GET['subject'])) {
    header("Location: dashboard.php");
    exit();
}

$subject        = urldecode($_GET['subject']);
$educationLevel = $_SESSION['education_level'] ?? 'primary8';
$currentLevel   = ($educationLevel === 'secondary') ? 'secondary' : 'primary8';

$resourceModel = new Resource();
$resources = $resourceModel->getResourcesBySubject($educationLevel, $subject);

include 'includes/header.php';
?>

<div class="subject-detail-container">
    <div class="subject-header">
        <div class="back-link">
            <a href="dashboard.php">
                <i class="fas fa-arrow-left"></i> Back to Dashboard
            </a>
        </div>

        <div class="subject-info">
            <?php
            $subjectIcons = [
                'Mathematics' => 'calculator',
                'English' => 'language',
                'Science' => 'flask',
                'Kiswahili' => 'comment',
                'Social Studies' => 'globe-africa',
                'CRE' => 'church',
                'IRE' => 'mosque',
                'HRE' => 'hands-praying'
            ];
            $icon = $subjectIcons[$subject] ?? 'book';
            ?>
            <div class="subject-icon-large">
                <i class="fas fa-<?php echo $icon; ?>"></i>
            </div>
            <h1><?php echo htmlspecialchars($subject); ?></h1>
            <p>Explore learning materials for <?php echo htmlspecialchars($subject); ?></p>
        </div>
    </div>

    <div class="resources-filter">
        <div class="filter-options">
            <button class="filter-btn active" data-filter="all">All Materials</button>
            <button class="filter-btn" data-filter="video">
                <i class="fas fa-video"></i> Videos
            </button>
            <button class="filter-btn" data-filter="book">
                <i class="fas fa-book"></i> Books
            </button>
            <button class="filter-btn" data-filter="quiz">
                <i class="fas fa-question-circle"></i> Quizzes
            </button>
        </div>

        <div class="search-box">
            <input type="text" id="resourceSearch" placeholder="Search materials...">
            <i class="fas fa-search"></i>
        </div>
    </div>

    <?php if (empty($resources)): ?>
    <div class="no-resources">
        <i class="fas fa-book-open"></i>
        <h3>No materials available yet</h3>
        <p>Check back later for <?php echo htmlspecialchars($subject); ?> learning materials.</p>
    </div>
    <?php else: ?>
    <div class="resources-grid">
        <?php foreach ($resources as $resource): ?>
        <?php
            // ── CORRECTED ROUTING ─────────────────────────────────────────
            // 1. Books are rows with is_textbook = 1 (NOT type='pdf')
            // 2. Non-book resources are served by /resource.php (NOT lecture_detail.php)
            // 3. Cover column is preview_image (NOT thumbnail_path)
            $isBook       = !empty($resource['is_textbook']);
            $cardDataType = $isBook ? 'book' : ($resource['type'] ?? 'note');
            $cardHref     = $isBook
                ? 'book_detail.php?id=' . (int)$resource['id'] . '&level=' . urlencode($currentLevel)
                : '../../../resource.php?id=' . (int)$resource['id'] . '&level=' . urlencode($currentLevel);

            // Cover column: preview_image (exists in BOTH tables)
            $cover = $resource['preview_image'] ?? '';
            // primary8_resources also has thumbnail_path as a fallback
            if ($cover === '' && isset($resource['thumbnail_path'])) {
                $cover = $resource['thumbnail_path'];
            }
        ?>
        <div class="resource-card" data-type="<?php echo htmlspecialchars($cardDataType); ?>"
             data-title="<?php echo htmlspecialchars(strtolower($resource['title'])); ?>">
            <div class="resource-type-badge">
                <?php if ($isBook): ?>
                    <i class="fas fa-book"></i> Book
                <?php else: ?>
                    <i class="fas fa-<?php echo ($resource['type'] ?? '') === 'video' ? 'video' : 'file-alt'; ?>"></i>
                    <?php echo ucfirst(str_replace('_', ' ', $resource['type'] ?? 'Resource')); ?>
                <?php endif; ?>
            </div>

            <?php if (!empty($cover)): ?>
            <div class="resource-thumbnail">
                <img src="../../uploads/<?php echo htmlspecialchars(ltrim($cover, '/')); ?>"
                     alt="<?php echo htmlspecialchars($resource['title']); ?>">
            </div>
            <?php endif; ?>

            <div class="resource-content">
                <h3><?php echo htmlspecialchars($resource['title']); ?></h3>
                <p><?php echo htmlspecialchars(substr($resource['description'] ?? '', 0, 150)); ?></p>

                <div class="resource-meta">
                    <?php if (!empty($resource['pages'])): ?>
                    <span class="meta-item">
                        <i class="fas fa-file-alt"></i>
                        <?php echo (int)$resource['pages']; ?> pages
                    </span>
                    <?php endif; ?>
                    <?php if (!empty($resource['year'])): ?>
                    <span class="meta-item">
                        <i class="fas fa-calendar"></i>
                        <?php echo htmlspecialchars((string)$resource['year']); ?>
                    </span>
                    <?php endif; ?>
                    <span class="meta-item">
                        <i class="fas fa-eye"></i>
                        <?php echo (int)($resource['view_count'] ?? 0); ?> views
                    </span>
                </div>

                <a href="<?php echo htmlspecialchars($cardHref); ?>" class="btn btn-primary btn-block">
                    <i class="fas fa-<?php echo $isBook ? 'book-open' : 'play-circle'; ?>"></i>
                    <?php echo $isBook ? 'Preview Book' : 'Access Material'; ?>
                </a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<style>
/* ── styles unchanged from your version ── */
.subject-detail-container { max-width: 1200px; margin: 2rem auto; padding: 0 1rem; }
.subject-header { background: linear-gradient(135deg, var(--primary), var(--secondary)); color: white; border-radius: var(--radius-lg); padding: 2rem; margin-bottom: 2rem; position: relative; overflow: hidden; }
.subject-header::before { content: ''; position: absolute; top: -50%; right: -20%; width: 300px; height: 300px; background: rgba(255, 255, 255, 0.1); border-radius: 50%; }
.back-link { margin-bottom: 1rem; }
.back-link a { color: rgba(255, 255, 255, 0.9); text-decoration: none; display: inline-flex; align-items: center; gap: 0.5rem; }
.back-link a:hover { color: white; }
.subject-info { text-align: center; position: relative; z-index: 1; }
.subject-icon-large { width: 80px; height: 80px; background: white; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 2rem; margin: 0 auto 1rem; }
.subject-info h1 { color: white; margin-bottom: 0.5rem; }
.subject-info p { color: rgba(255, 255, 255, 0.9); margin: 0; }
.resources-filter { display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem; flex-wrap: wrap; gap: 1rem; }
.filter-options { display: flex; gap: 0.5rem; flex-wrap: wrap; }
.filter-btn { padding: 0.5rem 1rem; border: 2px solid var(--border-color); background: var(--bg-secondary); border-radius: var(--radius); cursor: pointer; transition: var(--transition); display: flex; align-items: center; gap: 0.5rem; }
.filter-btn.active { background: var(--primary); color: white; border-color: var(--primary); }
.filter-btn:hover:not(.active) { border-color: var(--primary); }
.search-box { position: relative; min-width: 300px; }
.search-box input { width: 100%; padding: 0.75rem 1rem 0.75rem 2.5rem; border: 2px solid var(--border-color); border-radius: var(--radius); background: var(--bg-secondary); color: var(--text-primary); }
.search-box i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-secondary); }
.resources-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.5rem; }
.resource-card { position: relative; background: var(--bg-card); border-radius: var(--radius-lg); overflow: hidden; box-shadow: var(--shadow); transition: var(--transition); border: 1px solid var(--border-color); }
.resource-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-lg); }
.resource-type-badge { position: absolute; top: 1rem; right: 1rem; background: var(--primary); color: white; padding: 0.25rem 0.75rem; border-radius: var(--radius); font-size: 0.875rem; display: flex; align-items: center; gap: 0.5rem; z-index: 2; }
.resource-thumbnail { height: 200px; overflow: hidden; }
.resource-thumbnail img { width: 100%; height: 100%; object-fit: cover; }
.resource-content { padding: 1.5rem; }
.resource-content h3 { margin-bottom: 0.5rem; font-size: 1.25rem; }
.resource-content p { color: var(--text-secondary); margin-bottom: 1rem; font-size: 0.875rem; line-height: 1.5; }
.resource-meta { display: flex; gap: 1rem; margin-bottom: 1rem; flex-wrap: wrap; }
.meta-item { display: flex; align-items: center; gap: 0.25rem; font-size: 0.875rem; color: var(--text-tertiary); }
.no-resources { text-align: center; padding: 4rem 2rem; }
.no-resources i { font-size: 4rem; color: var(--text-tertiary); margin-bottom: 1rem; }
.no-resources h3 { margin-bottom: 0.5rem; }
.no-resources p { color: var(--text-secondary); }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const filterButtons = document.querySelectorAll('.filter-btn');
    const resourceCards = document.querySelectorAll('.resource-card');
    const searchInput = document.getElementById('resourceSearch');

    filterButtons.forEach(button => {
        button.addEventListener('click', function() {
            filterButtons.forEach(btn => btn.classList.remove('active'));
            this.classList.add('active');
            const filter = this.getAttribute('data-filter');
            resourceCards.forEach(card => {
                const type = card.getAttribute('data-type');
                card.style.display = (filter === 'all' || type === filter) ? 'block' : 'none';
            });
        });
    });

    searchInput.addEventListener('input', function() {
        const searchTerm = this.value.toLowerCase();
        resourceCards.forEach(card => {
            const title = card.getAttribute('data-title');
            card.style.display = title.includes(searchTerm) ? 'block' : 'none';
        });
    });
});
</script>

<?php include 'includes/footer.php'; ?>