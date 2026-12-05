<?php
/**
 * services/TocExtractor.php
 *
 * Extracts a book's table of contents from:
 *   1. pdftk dump_data   (if `pdftk` is on the server)
 *   2. mutool outline    (if `mutool` is on the server)
 *   3. Smalot PDFParser  (if composer + vendor/autoload.php exist)
 *
 * Returns [] (never throws) if none of the above are available or the PDF
 * has no bookmarks. Callers must treat an empty array as "no TOC".
 */

class TocExtractor
{
    public static function extract(string $absoluteFilePath): array
    {
        try {
            if (!is_file($absoluteFilePath)) {
                return [];
            }
            $ext = strtolower(pathinfo($absoluteFilePath, PATHINFO_EXTENSION));
            if ($ext !== 'pdf') {
                return [];
            }

            // 1) pdftk (most reliable for bookmarks)
            $toc = self::fromPdftk($absoluteFilePath);
            if (!empty($toc)) {
                return $toc;
            }

            // 2) mutool
            $toc = self::fromMutool($absoluteFilePath);
            if (!empty($toc)) {
                return $toc;
            }

            // 3) Smalot as a last resort (very rarely exposes bookmarks)
            $toc = self::fromSmalot($absoluteFilePath);
            if (!empty($toc)) {
                return $toc;
            }

            return [];
        } catch (\Throwable $e) {
            error_log('TOC extraction failed: ' . $e->getMessage());
            return [];
        }
    }

    // ------------------------------------------------------------------
    // pdftk
    // ------------------------------------------------------------------
    private static function fromPdftk(string $path): array
    {
        $out = @shell_exec('pdftk ' . escapeshellarg($path) . ' dump_data 2>/dev/null');
        if (!is_string($out) || $out === '') {
            return [];
        }
        return self::parsePdftk($out);
    }

    private static function parsePdftk(string $raw): array
    {
        $lines   = preg_split('/\r?\n/', $raw);
        $titles  = [];
        $pages   = [];
        $levels  = [];

        $curTitle = null;
        $curPage  = 1;
        $curLevel = 1;

        foreach ($lines as $line) {
            if (str_starts_with($line, 'BookmarkTitle: ')) {
                if ($curTitle !== null) {
                    $titles[]  = $curTitle;
                    $pages[]   = $curPage;
                    $levels[]  = $curLevel;
                }
                $curTitle = trim(substr($line, strlen('BookmarkTitle: ')));
            } elseif (str_starts_with($line, 'BookmarkPageNumber: ')) {
                $curPage = (int) trim(substr($line, strlen('BookmarkPageNumber: ')));
            } elseif (str_starts_with($line, 'BookmarkLevel: ')) {
                $curLevel = (int) trim(substr($line, strlen('BookmarkLevel: ')));
            }
        }
        if ($curTitle !== null) {
            $titles[]  = $curTitle;
            $pages[]   = $curPage;
            $levels[]  = $curLevel;
        }

        $toc = [];
        foreach ($titles as $i => $title) {
            if (($levels[$i] ?? 1) !== 1) {
                continue; // top-level only
            }
            $toc[] = [
                'index' => count($toc),
                'title' => $title,
                'page'  => $pages[$i] ?: 1,
            ];
        }
        return $toc;
    }

    // ------------------------------------------------------------------
    // mutool
    // ------------------------------------------------------------------
    private static function fromMutool(string $path): array
    {
        $out = @shell_exec('mutool show ' . escapeshellarg($path) . ' outline 2>/dev/null');
        if (!is_string($out) || $out === '') {
            return [];
        }
        return self::parseMutool($out);
    }

    private static function parseMutool(string $raw): array
    {
        $toc = [];
        foreach (preg_split('/\r?\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            if (preg_match('/^[-+ ]*\s*(.+?)\s*\.{2,}\s*(\d+)\s*$/', $line, $m)) {
                $toc[] = [
                    'index' => count($toc),
                    'title' => trim($m[1]),
                    'page'  => (int)$m[2],
                ];
            }
        }
        return $toc;
    }

    // ------------------------------------------------------------------
    // Smalot PDFParser — only used if composer autoload exists
    // ------------------------------------------------------------------
    private static function fromSmalot(string $path): array
    {
        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoload)) {
            return [];
        }
        if (!class_exists('\\Smalot\\PdfParser\\Parser')) {
            require_once $autoload;
        }
        if (!class_exists('\\Smalot\\PdfParser\\Parser')) {
            return [];
        }

        try {
            $parser = new \Smalot\PdfParser\Parser();
            $pdf    = $parser->parseFile($path);
        } catch (\Throwable $e) {
            return [];
        }

        // Smalot's public API does not expose PDF bookmarks in most versions.
        // If the installed version has getOutlines(), use it — otherwise [].
        if (method_exists($pdf, 'getOutlines')) {
            try {
                $outlines = $pdf->getOutlines();
                $toc = [];
                foreach ($outlines as $i => $item) {
                    $title = is_array($item) ? ($item['title'] ?? '') : (string)$item;
                    if ($title !== '') {
                        $toc[] = ['index' => $i, 'title' => $title, 'page' => 1];
                    }
                }
                return $toc;
            } catch (\Throwable $e) {
                return [];
            }
        }

        return [];
    }
}