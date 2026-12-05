<?php
// Save as: includes/ResourceCard.php

class ResourceCard {
    private $resource;
    private $subjectIcons;
    
    public function __construct($resource, $subjectIcons = []) {
        $this->resource = $resource;
        $this->subjectIcons = $subjectIcons;
    }
    
    public function render() {
        $level = $this->resource['level'] ?? 'primary';
        $type = $this->resource['type'] ?? 'document';
        $isVideo = ($type === 'video');
        $isTextbook = !empty($this->resource['is_textbook']);
        $previewImage = $this->getPreviewImage();
        $subjectIcon = $this->getSubjectIcon();
        $teacherInitial = $this->getTeacherInitial();
        $title = htmlspecialchars($this->resource['title'] ?? 'Untitled');
        $subject = htmlspecialchars($this->resource['subject'] ?? 'General');
        $teacherName = htmlspecialchars($this->resource['teacher_name'] ?? 'Expert Teacher');
        $createdDate = date('M Y', strtotime($this->resource['created_at']));
        $year = $this->resource['year'] ?? '';
        $downloadCount = number_format($this->resource['download_count'] ?? 0);
        $viewCount = number_format($this->resource['view_count'] ?? 0);
        $resourceId = $this->resource['id'] ?? 0;
        
        $isLoggedIn = isset($_SESSION['user_id']);
        $loginRedirect = urlencode("resource.php?id={$resourceId}&level={$level}");
        
        $html = <<<HTML
        <div class="resource-card" 
             data-level="{$level}"
             data-type="{$type}"
             data-subject="{$subject}"
             data-title="{$title}"
             onclick="window.location.href='resource.php?id={$resourceId}&level={$level}'">
            
            <div class="resource-cover">
                <img src="{$previewImage}" 
                     alt="{$title}" 
                     loading="lazy"
                     onerror="this.src='https://placehold.co/800x600/6366f1/white?text=ZEST+SDD'">
                <div class="resource-overlay"></div>
        HTML;
        
        if ($isVideo) {
            $html .= <<<HTML
                <div class="video-play-button">
                    <i class="fas fa-play-circle"></i>
                </div>
            HTML;
        }
        
        $html .= <<<HTML
                <div class="resource-badge">
                    <span class="level-badge {$level}">
                        <i class="fas {$this->getLevelIcon()}"></i>
                        {$this->getLevelText()}
                    </span>
        HTML;
        
        if (!empty($this->resource['is_featured'])) {
            $html .= <<<HTML
                    <span class="featured-badge">
                        <i class="fas fa-star"></i> Featured
                    </span>
            HTML;
        }
        
        $html .= <<<HTML
                </div>
                
                <span class="type-badge">
                    <i class="fas {$this->getTypeIcon()}"></i>
                    {$this->getTypeText()}
                </span>
        HTML;
        
        if (!$isLoggedIn) {
            $html .= <<<HTML
                <div class="login-overlay">
                    <p><i class="fas fa-lock"></i> Login to access this resource</p>
                    <a href="login.php?redirect={$loginRedirect}" class="btn btn-primary" onclick="event.stopPropagation()">
                        <i class="fas fa-sign-in-alt"></i> Login to View
                    </a>
                </div>
            HTML;
        }
        
        $html .= <<<HTML
            </div>
            
            <div class="resource-content">
                <h3 class="resource-title">{$title}</h3>
                
                <div class="resource-meta">
                    <span><i class="far fa-calendar-alt"></i> {$createdDate}</span>
        HTML;
        
        if (!empty($year)) {
            $html .= <<<HTML
                    <span><i class="fas fa-graduation-cap"></i> Class {$year}</span>
            HTML;
        }
        
        if ($isVideo) {
            $duration = $this->getVideoDuration();
            $html .= <<<HTML
                    <span><i class="fas fa-clock"></i> {$duration}</span>
            HTML;
        }
        
        $html .= <<<HTML
                </div>
                
                <div class="resource-subject">
                    <i class="fas {$subjectIcon}"></i>
                    {$subject}
                </div>
                
                <div class="resource-teacher">
                    <div class="teacher-avatar">{$teacherInitial}</div>
                    <span class="teacher-name">{$teacherName}</span>
                </div>
                
                <div class="resource-footer">
                    <div class="resource-stats">
                        <span><i class="fas fa-download"></i> {$downloadCount}</span>
                        <span><i class="fas fa-eye"></i> {$viewCount}</span>
        HTML;
        
        if (!empty($this->resource['file_size']) && !$isVideo) {
            $fileSize = $this->formatFileSize($this->resource['file_size']);
            $html .= <<<HTML
                        <span><i class="fas fa-weight-hanging"></i> {$fileSize}</span>
            HTML;
        }
        
        $actionIcon = $isVideo ? 'play' : ($isLoggedIn ? 'eye' : 'lock');
        $actionText = $isVideo ? 'Watch' : ($isLoggedIn ? 'View' : 'Login');
        
        $html .= <<<HTML
                    </div>
                    <div class="resource-action">
                        <i class="fas fa-{$actionIcon}"></i>
                        {$actionText}
                    </div>
                </div>
            </div>
        </div>
        HTML;
        
        return $html;
    }
    
    private function getPreviewImage() {
        if (($this->resource['type'] ?? '') === 'video' && !empty($this->resource['video_thumbnail'])) {
            return $this->resource['video_thumbnail'];
        }
        
        if (!empty($this->resource['preview_image'])) {
            return $this->resource['preview_image'];
        }
        
        return 'https://placehold.co/800x600/6366f1/white?text=' . urlencode($this->resource['subject'] ?? 'Document');
    }
    
    private function getSubjectIcon() {
        $subject = $this->resource['subject'] ?? '';
        return $this->subjectIcons[$subject] ?? 'fa-book';
    }
    
    private function getTeacherInitial() {
        $name = $this->resource['teacher_name'] ?? 'Expert Teacher';
        return strtoupper(substr($name, 0, 1));
    }
    
    private function getLevelIcon() {
        return ($this->resource['level'] ?? 'primary') === 'primary' ? 'fa-child' : 'fa-user-graduate';
    }
    
    private function getLevelText() {
        return ($this->resource['level'] ?? 'primary') === 'primary' ? 'Primary' : 'Secondary';
    }
    
    private function getTypeIcon() {
        $type = $this->resource['type'] ?? '';
        $isTextbook = !empty($this->resource['is_textbook']);
        
        if ($type === 'video') return 'fa-video';
        if ($isTextbook) return 'fa-book';
        return 'fa-file-alt';
    }
    
    private function getTypeText() {
        $type = $this->resource['type'] ?? '';
        $isTextbook = !empty($this->resource['is_textbook']);
        
        if ($type === 'video') return 'Video Lesson';
        if ($isTextbook) return 'Textbook';
        return ucfirst(str_replace('_', ' ', $type));
    }
    
    private function getVideoDuration() {
        $durations = ['5:30', '12:45', '8:20', '15:10', '22:35', '18:50'];
        return $durations[array_rand($durations)];
    }
    
    private function formatFileSize($bytes) {
        if ($bytes === null || $bytes === 0 || !is_numeric($bytes)) {
            return '0 B';
        }
        $bytes = (float) $bytes;
        $k = 1024;
        $sizes = ['B', 'KB', 'MB', 'GB'];
        $i = floor(log($bytes) / log($k));
        $i = min($i, count($sizes) - 1);
        $size = $bytes / pow($k, $i);
        return round($size, 1) . ' ' . $sizes[$i];
    }
}