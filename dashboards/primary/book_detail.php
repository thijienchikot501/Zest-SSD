<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../controllers/AuthController.php';
require_once __DIR__ . '/../../models/Resource.php';

$auth = new AuthController();
$auth->requireLogin();
$auth->requireRole('student');

if (empty($_GET['id'])) {
    header('Location: dashboard.php');
    exit();
}

$resourceId = (int) $_GET['id'];
$resourceModel = new Resource();
$book = $resourceModel->getBookDetail($resourceId, (int) $_SESSION['user_id']);

if (!$book) {
    http_response_code(404);
    include 'includes/header.php';
    echo '<div class="no-resources" style="text-align:center;padding:4rem 2rem;">'
       . '<i class="fas fa-book" style="font-size:4rem;color:var(--text-tertiary);"></i>'
       . '<h3>Book not found</h3>'
       . '<p><a href="javascript:history.back()">Go back</a></p></div>';
    include 'includes/footer.php';
    exit();
}

$readerBase  = 'lecture_detail.php?id=' . $resourceId;
$startUrl    = $readerBase;                        // chapter 1
$hasProgress = !empty($book['progress']);
$continueUrl = $hasProgress
    ? $readerBase . '&chapter=' . (int)$book['progress']['chapter_index']
                 . '&page='    . (int)$book['progress']['page_number']
    : null;

include 'includes/header.php';
?>

<div class="book-detail-container">
    <div class="back-link">
        <a href="javascript:history.back()">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </div>

    <div class="book-detail-grid">

        <!-- LEFT (desktop) / TOP (mobile): COVER + META + ACTIONS -->
        <aside class="book-cover-panel">
            <?php if ($book['has_cover']): ?>
                <img class="book-cover-img"
                     src="../../uploads/<?= htmlspecialchars($book['thumbnail_path']) ?>"
                     alt="<?= htmlspecialchars($book['title']) ?>">
            <?php else: ?>
                <div class="book-cover-placeholder">
                    <span class="bcp-title"><?= htmlspecialchars($book['title']) ?></span>
                    <span class="bcp-meta">
                        <?= htmlspecialchars($book['difficulty_level'] ?? '') ?>
                    </span>
                </div>
            <?php endif; ?>

            <div class="book-meta">
                <h1><?= htmlspecialchars($book['title']) ?></h1>
                <p class="book-desc"><?= nl2br(htmlspecialchars($book['description'] ?? '')) ?></p>
                <<ul class="book-facts">
    <?php if (!empty($book['subject'])): ?>
        <li><i class="fas fa-bookmark"></i> <?= htmlspecialchars($book['subject']) ?></li>
    <?php endif; ?>
    <?php if (!empty($book['page_count'])): ?>
        <li><i class="fas fa-file-alt"></i> <?= (int)$book['page_count'] ?> pages</li>
    <?php endif; ?>
    <li><i class="fas fa-eye"></i> <?= (int)($book['view_count'] ?? 0) ?> views</li>
    <?php if (!empty($book['year'])): ?>
        <li><i class="fas fa-calendar"></i> <?= htmlspecialchars((string)$book['year']) ?></li>
    <?php endif; ?>
</ul>
            </div>

            <div class="book-actions">
                <a class="btn btn-primary btn-block" href="<?= htmlspecialchars($startUrl) ?>">
                    <i class="fas fa-book-open"></i> Start Reading
                </a>
                <?php if ($continueUrl): ?>
                    <a class="btn btn-secondary btn-block" href="<?= htmlspecialchars($continueUrl) ?>">
                        <i class="fas fa-bookmark"></i>
                        Continue from
                        <?= htmlspecialchars(
                              $book['progress']['chapter_title']
                                ?: ('Chapter ' . ((int)$book['progress']['chapter_index'] + 1))
                        ) ?>
                        (p.<?= (int)$book['progress']['page_number'] ?>)
                    </a>
                <?php endif; ?>
            </div>
        </aside>

        <!-- RIGHT (desktop) / BOTTOM (mobile): TOC -->
        <section class="book-toc-panel">
            <h2>Contents</h2>
            <?php if (!empty($book['toc'])): ?>
                <ol class="toc-list">
                    <?php foreach ($book['toc'] as $i => $item): ?>
                        <li>
                            <a href="<?= htmlspecialchars(
                                $readerBase
                                . '&chapter=' . (int)$item['index']
                                . '&page='    . (int)$item['page']
                            ) ?>">
                                <span class="toc-title"><?= htmlspecialchars($item['title']) ?></span>
                                <span class="toc-page">p.<?= (int)$item['page'] ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <p class="toc-empty">
                    No chapter list is available for this book yet — use
                    <strong>Start Reading</strong> to open it.
                </p>
            <?php endif; ?>
        </section>

    </div>
</div>

<style>
.book-detail-container { max-width: 1100px; margin: 2rem auto; padding: 0 1rem; }
.back-link { margin-bottom: 1rem; }
.back-link a { color: var(--text-secondary); text-decoration: none; display: inline-flex; gap: .5rem; align-items: center; }
.back-link a:hover { color: var(--primary); }

.book-detail-grid {
    display: grid;
    grid-template-columns: 320px 1fr;   /* desktop: cover left, TOC right */
    gap: 2rem;
    align-items: start;
}

.book-cover-panel {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow);
    padding: 1.25rem;
    position: sticky;
    top: 1rem;
}
.book-cover-img { width: 100%; border-radius: var(--radius); display: block; }
.book-cover-placeholder {
    width: 100%;
    aspect-ratio: 3 / 4;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    text-align: center;
    padding: 1rem;
    border-radius: var(--radius);
    background: linear-gradient(135deg, var(--primary), var(--secondary));
    color: #fff;
}
.bcp-title { font-size: 1.15rem; font-weight: 700; line-height: 1.3; }
.bcp-meta  { margin-top: .5rem; opacity: .85; font-size: .85rem; }

.book-meta h1 { margin: 1rem 0 .5rem; font-size: 1.4rem; }
.book-desc { color: var(--text-secondary); font-size: .9rem; line-height: 1.5; }
.book-facts { list-style: none; padding: 0; margin: .75rem 0 1rem; display: flex; flex-wrap: wrap; gap: .75rem; }
.book-facts li { font-size: .8rem; color: var(--text-tertiary); display: flex; gap: .3rem; align-items: center; }

.book-actions { display: flex; flex-direction: column; gap: .6rem; }
.btn-secondary {
    background: var(--bg-secondary);
    color: var(--text-primary);
    border: 2px solid var(--primary);
    padding: .75rem 1rem;
    border-radius: var(--radius);
    text-align: center;
    text-decoration: none;
    display: inline-flex;
    gap: .5rem;
    justify-content: center;
    align-items: center;
    transition: var(--transition);
}
.btn-secondary:hover { background: var(--primary); color: #fff; }

.book-toc-panel {
    background: var(--bg-card);
    border: 1px solid var(--border-color);
    border-radius: var(--radius-lg);
    box-shadow: var(--shadow);
    padding: 1.5rem;
}
.book-toc-panel h2 { margin: 0 0 1rem; }
.toc-list { list-style: none; padding: 0; margin: 0; }
.toc-list li { border-bottom: 1px solid var(--border-color); }
.toc-list li:last-child { border-bottom: 0; }
.toc-list a {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
    padding: .75rem .25rem;
    text-decoration: none;
    color: var(--text-primary);
    transition: var(--transition);
}
.toc-list a:hover { color: var(--primary); padding-left: .5rem; }
.toc-page { color: var(--text-tertiary); font-size: .85rem; white-space: nowrap; }
.toc-empty { color: var(--text-secondary); }

/* mobile: stack, cover on top */
@media (max-width: 800px) {
    .book-detail-grid { grid-template-columns: 1fr; }
    .book-cover-panel { position: static; }
}
</style>

<?php include 'includes/footer.php'; ?>