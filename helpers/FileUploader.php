<?php
class FileUploader {
    
    public static function upload($file, $type, $educationLevel = '') {
        // Validate file
        if (!self::validateFile($file)) {
            return ['success' => false, 'error' => 'Invalid file'];
        }
        
        // Determine upload directory
        $uploadDir = self::getUploadDirectory($type, $educationLevel);
        
        // Generate unique filename
        $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $filename = uniqid() . '_' . time() . '.' . $extension;
        $filepath = $uploadDir . $filename;
        
        // Create directory if it doesn't exist
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        // Move uploaded file
        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            return [
                'success' => true,
                'filepath' => str_replace(UPLOAD_PATH, '', $filepath),
                'filename' => $filename
            ];
        }
        
        return ['success' => false, 'error' => 'Upload failed'];
    }
    
    private static function validateFile($file) {
        // Check for upload errors
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return false;
        }
        
        // Check file size
        if ($file['size'] > MAX_FILE_SIZE) {
            return false;
        }
        
        // Check file type
        $allowedTypes = array_merge(ALLOWED_IMAGE_TYPES, ALLOWED_DOC_TYPES);
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        return in_array($extension, $allowedTypes);
    }
    
    private static function getUploadDirectory($type, $educationLevel) {
        $baseDir = UPLOAD_PATH;
        
        switch ($type) {
            case 'profile_picture':
                return $baseDir . 'profile_pictures/';
                
            case 'certificate':
                return $baseDir . 'certificates/';
                
            case 'resource':
                if ($educationLevel) {
                    return $baseDir . $educationLevel . '/' . date('Y/m') . '/';
                }
                return $baseDir . 'resources/';
                
            default:
                return $baseDir . 'temp/';
        }
    }
    
    public static function deleteFile($filepath) {
        $fullPath = UPLOAD_PATH . $filepath;
        
        if (file_exists($fullPath)) {
            return unlink($fullPath);
        }
        
        return false;
    }
    
    public static function getFileUrl($filepath) {
        if (empty($filepath)) {
            return '';
        }
        
        return APP_URL . '/uploads/' . $filepath;
    }
    
    public static function resizeImage($filepath, $maxWidth = 800, $maxHeight = 600) {
        $fullPath = UPLOAD_PATH . $filepath;
        
        if (!file_exists($fullPath)) {
            return false;
        }
        
        $info = getimagesize($fullPath);
        if (!$info) {
            return false;
        }
        
        list($width, $height, $type) = $info;
        
        // Calculate new dimensions
        $ratio = $width / $height;
        
        if ($width > $maxWidth) {
            $width = $maxWidth;
            $height = $width / $ratio;
        }
        
        if ($height > $maxHeight) {
            $height = $maxHeight;
            $width = $height * $ratio;
        }
        
        // Create new image
        switch ($type) {
            case IMAGETYPE_JPEG:
                $src = imagecreatefromjpeg($fullPath);
                break;
            case IMAGETYPE_PNG:
                $src = imagecreatefrompng($fullPath);
                break;
            case IMAGETYPE_GIF:
                $src = imagecreatefromgif($fullPath);
                break;
            default:
                return false;
        }
        
        $dst = imagecreatetruecolor($width, $height);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, imagesx($src), imagesy($src));
        
        // Save resized image
        switch ($type) {
            case IMAGETYPE_JPEG:
                imagejpeg($dst, $fullPath, 90);
                break;
            case IMAGETYPE_PNG:
                imagepng($dst, $fullPath, 9);
                break;
            case IMAGETYPE_GIF:
                imagegif($dst, $fullPath);
                break;
        }
        
        imagedestroy($src);
        imagedestroy($dst);
        
        return true;
    }
}