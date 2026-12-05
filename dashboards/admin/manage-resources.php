<?php

require_once(__DIR__ . '/../../config/config.php');

class Resource {
    private $db;
    
    public function __construct() {
        $database = Database::getInstance();
        $this->db = $database->getConnection();
    }
    
    public function getResourcesByLevel($educationLevel) {
        $sql = "SELECT * FROM resources WHERE education_level = :level AND status = 'active' ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':level' => $educationLevel]);
        return $stmt->fetchAll();
    }
    
    public function getSubjectsByLevel($educationLevel) {
        $sql = "SELECT DISTINCT subject FROM resources WHERE education_level = :level AND status = 'active'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':level' => $educationLevel]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
    
    public function getResourcesBySubject($educationLevel, $subject) {
        $sql = "SELECT * FROM resources WHERE education_level = :level AND subject = :subject AND status = 'active' ORDER BY created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':level' => $educationLevel, ':subject' => $subject]);
        return $stmt->fetchAll();
    }
    
    public function getResourceById($resourceId) {
        $sql = "SELECT * FROM resources WHERE id = :id AND status = 'active'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $resourceId]);
        return $stmt->fetch();
    }
    
    public function incrementViewCount($resourceId) {
        $sql = "UPDATE resources SET view_count = view_count + 1 WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $resourceId]);
    }
    
    public function searchResources($educationLevel, $searchTerm) {
        $sql = "SELECT * FROM resources 
                WHERE education_level = :level 
                AND status = 'active' 
                AND (title LIKE :search OR description LIKE :search OR subject LIKE :search)
                ORDER BY created_at DESC";
        
        $stmt = $this->db->prepare($sql);
        $searchParam = "%$searchTerm%";
        $stmt->execute([':level' => $educationLevel, ':search' => $searchParam]);
        return $stmt->fetchAll();
    }
}
?>