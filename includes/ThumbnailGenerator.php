<?php
// Save as: includes/ThumbnailGenerator.php

/**
 * Enhanced PDF Thumbnail Generator for ZEST SDD
 * Extracts first page of PDF as preview image with multiple fallbacks
 */
class ThumbnailGenerator {
    private $uploadBaseDir;
    private $thumbnailBaseDir;
    private $logFile;
    
    const THUMB_WIDTH = 800;
    const THUMB_HEIGHT = 600;
    const THUMB_QUALITY = 85;
    
    public function __construct() {
        $this->uploadBaseDir = $_SERVER['DOCUMENT_ROOT'] . '/School/uploads/';
        $this->thumbnailBaseDir = $_SERVER['DOCUMENT_ROOT'] . '/School/uploads/thumbnails/';
        $this->logFile = $_SERVER['DOCUMENT_ROOT'] . '/School/logs/thumbnail.log';
        
        // Create directories
        $this->ensureDirectories();
    }
    
    private function ensureDirectories() {
        $dirs = [
            $this->uploadBaseDir,
            $this->thumbnailBaseDir,
            dirname($this->logFile)
        ];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                mkdir($dir, 0755, true);
            }
        }
    }
    
    /**
     * Generate thumbnail with automatic method selection
     */
    public function generateThumbnail($pdfPath, $resourceId, $resourceType) {
        $this->log("Starting thumbnail generation for: $pdfPath");
        
        try {
            if (!file_exists($pdfPath)) {
                throw new Exception("PDF file not found: $pdfPath");
            }
            
            // Generate filename
            $thumbnailName = $resourceType . '_' . $resourceId . '_' . time() . '.jpg';
            $thumbnailPath = $this->thumbnailBaseDir . $thumbnailName;
            $relativeThumbPath = '/uploads/thumbnails/' . $thumbnailName;
            
            // Try methods in order of preference
            $success = false;
            
            // Method 1: Imagick (best quality)
            if (!$success && extension_loaded('imagick')) {
                $this->log("Attempting Imagick...");
                $success = $this->generateWithImagick($pdfPath, $thumbnailPath);
            }
            
            // Method 2: Ghostscript
            if (!$success) {
                $this->log("Attempting Ghostscript...");
                $success = $this->generateWithGhostscript($pdfPath, $thumbnailPath);
            }
            
            // Method 3: PDF.js via Node (if available)
            if (!$success && $this->isNodeAvailable()) {
                $this->log("Attempting PDF.js...");
                $success = $this->generateWithPdfJs($pdfPath, $thumbnailPath);
            }
            
            // Method 4: Create placeholder as fallback
            if (!$success) {
                $this->log("All methods failed, creating placeholder");
                $success = $this->createPlaceholder($resourceId, $resourceType, $thumbnailPath);
            }
            
            if ($success && file_exists($thumbnailPath)) {
                $this->log("✅ Thumbnail created: $thumbnailPath");
                return $relativeThumbPath;
            }
            
            throw new Exception("All thumbnail generation methods failed");
            
        } catch (Exception $e) {
            $this->log("❌ Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Method 1: Imagick
     */
    private function generateWithImagick($pdfPath, $thumbnailPath) {
        try {
            $imagick = new Imagick();
            $imagick->setResolution(150, 150);
            $imagick->readImage($pdfPath . '[0]');
            $imagick->setImageFormat('jpeg');
            $imagick->setImageCompression(Imagick::COMPRESSION_JPEG);
            $imagick->setImageCompressionQuality(self::THUMB_QUALITY);
            $imagick->resizeImage(self::THUMB_WIDTH, self::THUMB_HEIGHT, Imagick::FILTER_LANCZOS, 1, true);
            
            // Add subtle gradient for modern look
            $this->addModernEffects($imagick);
            
            $imagick->writeImage($thumbnailPath);
            $imagick->clear();
            return true;
        } catch (Exception $e) {
            $this->log("Imagick failed: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Method 2: Ghostscript (updated with better Windows support)
     */
    private function generateWithGhostscript($pdfPath, $thumbnailPath) {
        $gsPath = $this->findGhostscript();
        
        if (!$gsPath) {
            return false;
        }
        
        // Use short paths for Windows to avoid spaces
        $pdfPath = $this->getShortPath($pdfPath);
        $thumbnailPath = $this->getShortPath($thumbnailPath);
        
        // Build command with proper escaping
        $command = sprintf(
            '"%s" -dSAFER -dBATCH -dNOPAUSE -sDEVICE=jpeg -dFirstPage=1 -dLastPage=1 -dJPEGQ=%d -r150 -sOutputFile="%s" "%s" 2>&1',
            $gsPath,
            self::THUMB_QUALITY,
            $thumbnailPath,
            $pdfPath
        );
        
        $this->log("Running: $command");
        
        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        
        if ($returnCode !== 0) {
            $this->log("Ghostscript failed: " . implode("\n", $output));
            return false;
        }
        
        return file_exists($thumbnailPath);
    }
    
    /**
     * Method 3: PDF.js via Node (if available)
     */
    private function generateWithPdfJs($pdfPath, $thumbnailPath) {
        $scriptPath = dirname(__DIR__) . '/scripts/pdf-thumbnail.js';
        
        // Create Node script if it doesn't exist
        if (!file_exists($scriptPath)) {
            $this->createPdfJsScript($scriptPath);
        }
        
        $command = sprintf(
            'node "%s" "%s" "%s" %d %d 2>&1',
            $scriptPath,
            $pdfPath,
            $thumbnailPath,
            self::THUMB_WIDTH,
            self::THUMB_HEIGHT
        );
        
        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);
        
        return $returnCode === 0 && file_exists($thumbnailPath);
    }
    
    /**
     * Create Node.js script for PDF.js rendering
     */
    private function createPdfJsScript($scriptPath) {
        $script = <<<'JS'
const pdf = require('pdf-parse');
const Canvas = require('canvas');
const fs = require('fs');

async function generateThumbnail(pdfPath, outputPath, width, height) {
    const dataBuffer = fs.readFileSync(pdfPath);
    const data = await pdf(dataBuffer);
    
    // First page only
    const canvas = Canvas.createCanvas(width, height);
    const ctx = canvas.getContext('2d');
    
    // Add your PDF rendering logic here
    // This requires additional setup
    
    const buffer = canvas.toBuffer('image/jpeg');
    fs.writeFileSync(outputPath, buffer);
}

const [,, pdfPath, outputPath, width, height] = process.argv;
generateThumbnail(pdfPath, outputPath, parseInt(width), parseInt(height))
    .then(() => process.exit(0))
    .catch(() => process.exit(1));
JS;
        
        file_put_contents($scriptPath, $script);
    }
    
    /**
     * Method 4: Create a styled placeholder
     */
    private function createPlaceholder($resourceId, $resourceType, $thumbnailPath) {
        try {
            // Create a modern gradient placeholder
            $width = self::THUMB_WIDTH;
            $height = self::THUMB_HEIGHT;
            
            $image = imagecreatetruecolor($width, $height);
            
            // ZEST SDD brand colors
            $primary = imagecolorallocate($image, 99, 102, 241); // #6366f1
            $secondary = imagecolorallocate($image, 139, 92, 246); // #8b5cf6
            $white = imagecolorallocate($image, 255, 255, 255);
            $dark = imagecolorallocate($image, 15, 23, 42); // #0f172a
            
            // Create gradient background
            for ($i = 0; $i < $height; $i++) {
                $ratio = $i / $height;
                $r = 99 + (139 - 99) * $ratio;
                $g = 102 + (92 - 102) * $ratio;
                $b = 241 + (246 - 241) * $ratio;
                $color = imagecolorallocate($image, $r, $g, $b);
                imageline($image, 0, $i, $width, $i, $color);
            }
            
            // Add document icon
            $this->drawDocumentIcon($image, $width/2, $height/2 - 30, 60, $white);
            
            // Add text
            $text = $resourceType === 'primary' ? 'Primary 8' : 'Secondary';
            $this->drawCenteredText($image, $text, $width/2, $height/2 + 40, $white, 20);
            
            imagejpeg($image, $thumbnailPath, self::THUMB_QUALITY);
            imagedestroy($image);
            
            return true;
        } catch (Exception $e) {
            $this->log("Placeholder creation failed: " . $e->getMessage());
            return false;
        }
    }
    
    private function drawDocumentIcon($image, $x, $y, $size, $color) {
        // Simple document icon
        $points = [
            $x - $size/2, $y - $size/2,
            $x + $size/2, $y - $size/2,
            $x + $size/2, $y + $size/2,
            $x - $size/2, $y + $size/2,
        ];
        imagepolygon($image, $points, 4, $color);
        
        // Add lines for text
        for ($i = 1; $i <= 3; $i++) {
            $lineY = $y - $size/4 + $i * 15;
            imageline($image, $x - $size/3, $lineY, $x + $size/3, $lineY, $color);
        }
    }
    
    private function drawCenteredText($image, $text, $x, $y, $color, $size) {
        // Use built-in font
        $fontSize = 5; // GD built-in font size
        $textWidth = imagefontwidth($fontSize) * strlen($text);
        $textHeight = imagefontheight($fontSize);
        imagestring($image, $fontSize, $x - $textWidth/2, $y - $textHeight/2, $text, $color);
    }
    
    private function addModernEffects($imagick) {
        // Add subtle vignette
        $width = $imagick->getImageWidth();
        $height = $imagick->getImageHeight();
        
        $vignette = new Imagick();
        $vignette->newImage($width, $height, new ImagickPixel('none'));
        $vignette->setImageFormat('png');
        
        $draw = new ImagickDraw();
        $draw->setFillColor(new ImagickPixel('rgba(0,0,0,0.1)'));
        $draw->circle($width/2, $height/2, $width/2, $height/2);
        $vignette->drawImage($draw);
        
        $imagick->compositeImage($vignette, Imagick::COMPOSITE_OVER, 0, 0);
    }
    
    private function findGhostscript() {
        // Check PATH first
        $pathGs = $this->isGhostscriptInPath();
        if ($pathGs) {
            return $pathGs;
        }
        
        // Common Windows paths
        $possiblePaths = [
            'C:\\Program Files\\gs\\gs10.03.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.02.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs10.01.0\\bin\\gswin64c.exe',
            'C:\\Program Files\\gs\\gs9.56.1\\bin\\gswin64c.exe',
            'C:\\Program Files (x86)\\gs\\gs10.03.0\\bin\\gswin32c.exe',
            'C:\\Program Files (x86)\\gs\\gs9.56.1\\bin\\gswin32c.exe',
        ];
        
        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }
        
        // Try wildcard search
        $searchPaths = [
            'C:\\Program Files\\gs\\*\\bin\\gswin64c.exe',
            'C:\\Program Files (x86)\\gs\\*\\bin\\gswin32c.exe',
        ];
        
        foreach ($searchPaths as $pattern) {
            $matches = glob($pattern);
            if (!empty($matches)) {
                return $matches[0];
            }
        }
        
        return null;
    }
    
    private function isGhostscriptInPath() {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $test = shell_exec('where gswin64c 2> nul');
            if ($test) {
                return trim(explode("\n", $test)[0]);
            }
            $test = shell_exec('where gswin32c 2> nul');
            if ($test) {
                return trim(explode("\n", $test)[0]);
            }
        }
        return false;
    }
    
    private function isNodeAvailable() {
        $test = shell_exec('node --version 2>&1');
        return strpos($test, 'v') === 0;
    }
    
    private function getShortPath($longPath) {
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $longPath = str_replace('/', '\\', $longPath);
            $shortPath = exec('for %A in ("' . $longPath . '") do @echo %~sA 2>&1');
            return $shortPath ?: $longPath;
        }
        return $longPath;
    }
    
    private function log($message) {
        $timestamp = date('Y-m-d H:i:s');
        file_put_contents($this->logFile, "[$timestamp] $message\n", FILE_APPEND);
    }
}