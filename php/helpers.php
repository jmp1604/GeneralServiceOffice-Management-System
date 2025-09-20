<?php
// This file contains utility functions that are used throughout the application.
// It provides common functionalities such as input sanitization, session-based user checks, and redirection with messages.
// These functions are often utilized in controllers and other scripts to ensure consistent behavior and reduce code duplication.

function sanitize($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function redirectWithMessage($url, $message) {
    $_SESSION['error'] = $message;
    header("Location: $url");
    exit();
}

?>