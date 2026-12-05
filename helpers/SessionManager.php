<?php
class SessionManager {
    
    public static function start() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }
    
    public static function set($key, $value) {
        self::start();
        $_SESSION[$key] = $value;
    }
    
    public static function get($key, $default = null) {
        self::start();
        return $_SESSION[$key] ?? $default;
    }
    
    public static function has($key) {
        self::start();
        return isset($_SESSION[$key]);
    }
    
    public static function remove($key) {
        self::start();
        unset($_SESSION[$key]);
    }
    
    public static function destroy() {
        self::start();
        session_destroy();
    }
    
    public static function regenerate() {
        self::start();
        session_regenerate_id(true);
    }
    
    public static function setFlash($key, $message) {
        self::set('flash_' . $key, $message);
    }
    
    public static function getFlash($key) {
        $message = self::get('flash_' . $key);
        self::remove('flash_' . $key);
        return $message;
    }
    
    public static function hasFlash($key) {
        return self::has('flash_' . $key);
    }
    
    public static function setUser($user) {
        self::set('user', $user);
    }
    
    public static function getUser() {
        return self::get('user');
    }
    
    public static function isLoggedIn() {
        return self::has('user') && isset($_SESSION['user']['id']);
    }
    
    public static function getUserId() {
        $user = self::getUser();
        return $user['id'] ?? null;
    }
    
    public static function getUserRole() {
        $user = self::getUser();
        return $user['role'] ?? null;
    }
    
    public static function validateCSRF() {
        $token = $_POST['_csrf'] ?? '';
        $sessionToken = self::get('csrf_token');
        
        if (!$token || !$sessionToken || !hash_equals($sessionToken, $token)) {
            return false;
        }
        
        return true;
    }
    
    public static function generateCSRF() {
        $token = bin2hex(random_bytes(32));
        self::set('csrf_token', $token);
        return $token;
    }
}
?>