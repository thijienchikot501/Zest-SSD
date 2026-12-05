<?php
/**
 * models/Resource.php
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../services/TocExtractor.php';

class Resource
{
    /**
     * List all resources for a given education level and subject.
     * Used by dashboard/primary/subject_detail.php and dashboard/secondary/subject_detail.php.
     */
    public function getResourcesBySubject(string $educationLevel, string $subject): array
    {
        $db = Database::getInstance()->getConnection();

        $table = ($educationLevel === 'secondary')
            ? 'secondary_resources'
            : 'primary8_resources';

        // `is_textbook` and `preview_image` are required by subject_detail.php
        // to route book cards to book_detail.php and to render the cover.
        // `thumbnail_path` exists only on primary8_resources, so wrap it conditionally.
        $hasThumb = ($educationLevel !== 'secondary');

        $cols = "id, title, description, subject, type, file_path,
                 preview_image, is_textbook, year,
                 view_count, download_count, is_featured, created_at";
        if ($hasThumb) {
            $cols .= ", thumbnail_path, pages";
        }

        $stmt = $db->prepare("
            SELECT $cols
              FROM $table
             WHERE subject = ?
               AND (status = 'published' OR status IS NULL)
               AND (expiry_date IS NULL OR expiry_date >= CURDATE())
             ORDER BY is_featured DESC, created_at DESC
        ");
        $stmt->execute([$subject]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Full detail for the book preview view.
     * A "book" is a row with is_textbook = 1.
     */
    public function getBookDetail(int $resourceId, string $level, int $userId): ?array
    {
        if (!in_array($level, ['primary8', 'secondary'], true)) {
            return null;
        }

        $db    = Database::getInstance()->getConnection();
        $table = $level === 'primary8' ? 'primary8_resources' : 'secondary_resources';

        $stmt = $db->prepare("
            SELECT *
              FROM $table
             WHERE id = ?
               AND is_textbook = 1
        ");
        $stmt->execute([$resourceId]);
        $book = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$book) {
            return null;
        }

        // ---- Cover ------------------------------------------------------
        // Both tables have `preview_image`.
        // `thumbnail_path` exists only on primary8_resources — use as fallback.
        $uploadsDir = __DIR__ . '/../../uploads/';
        $coverRaw   = $book['preview_image'] ?? null;
        if (empty($coverRaw) && !empty($book['thumbnail_path'])) {
            $coverRaw = $book['thumbnail_path'];
        }

        // Strip any stored /School/ prefix so the physical path is unambiguous
        $coverRel = $coverRaw ? ltrim(str_replace('/School/', '/', $coverRaw), '/\\') : null;
        $coverAbs = $coverRel ? $uploadsDir . $coverRel : null;

        $book['has_cover'] = $coverAbs && is_file($coverAbs);
        $book['cover_url'] = $book['has_cover']
            ? '../../uploads/' . $coverRel
            : null;

        // ---- TOC --------------------------------------------------------
        // resource.php resolves files as: $_SERVER['DOCUMENT_ROOT'] . '/School' . file_path
        // Tolerate file_path stored with or without the /School/ prefix.
        $book['toc'] = [];
        if (!empty($book['file_path'])) {
            $rel     = str_replace('/School/', '/', $book['file_path']);
            $absFile = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\')
                     . '/School/' . ltrim($rel, '/\\');

            if (is_file($absFile)) {
                $book['toc'] = TocExtractor::extract($absFile);
            }
        }

        // ---- Page count -------------------------------------------------
        // Only primary8_resources has a `pages` column.
        $book['page_count'] = !empty($book['pages']) ? (int)$book['pages'] : null;

        // ---- Last position ----------------------------------------------
        $book['progress'] = null;
        try {
            $p = $db->prepare("
                SELECT chapter_index, chapter_title, page_number
                  FROM book_reading_progress
                 WHERE user_id = ?
                   AND level = ?
                   AND resource_id = ?
            ");
            $p->execute([$userId, $level, $resourceId]);
            $book['progress'] = $p->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Throwable $e) {
            // Table missing or unreachable — preview still renders, Continue button hidden
            $book['progress'] = null;
        }

        return $book;
    }
}