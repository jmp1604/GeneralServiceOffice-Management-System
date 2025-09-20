<?php
session_start();
require_once 'db_connection.php';

$error = '';
$success = '';

if (isset($_SESSION['login_message'])) {
    $success = $_SESSION['login_message'];
    unset($_SESSION['login_message']);
}

// Handle the login form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $login_credential = sanitize($_POST['login_credential']);
    $password = $_POST['password'];
    
    // Validate the input fields
    if (empty($login_credential) || empty($password)) {
        $error = "Please enter both your credentials and password.";
    } else {
        // Determine if the login credential is an email or university ID
        $is_email = filter_var($login_credential, FILTER_VALIDATE_EMAIL);
        
        if ($is_email) {
            // Query to fetch user details using email
            $query = "SELECT user_id, first_name, last_name, email, university_id, password, role, department, phone, created_at, updated_at, status FROM users WHERE email = ?";
        } else {
            // Query to fetch user details using university ID
            $query = "SELECT user_id, first_name, last_name, email, university_id, password, role, department, phone, created_at, updated_at, status FROM users WHERE university_id = ?";
        }
        
        // Prepare and execute the query
        $stmt = $conn->prepare($query);
        $stmt->bind_param("s", $login_credential);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows == 1) {
            // Fetch the user details
            $user = $result->fetch_assoc();

            // Check if the account is inactive
            if ($user['status'] === 'inactive') {
                $error = "Your account is inactive. Please contact the administrator.";
            } else if (password_verify($password, $user['password'])) {
                // Set session variables for the logged-in user
                $_SESSION['user_id'] = $user['user_id'];
                $_SESSION['first_name'] = $user['first_name'];
                $_SESSION['last_name'] = $user['last_name'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['university_id'] = $user['university_id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['department'] = $user['department'];
                $_SESSION['phone'] = $user['phone'];

                if ($user['role'] === 'admin') {
                    header("Location: dashboard.php");
                } else {
                    header("Location: dashboard_borrower.php");
                }
                exit();
            } else {
                $error = "Invalid password. Please try again.";
            }
        } else {
            $error = "No account found with those credentials. Please check and try again.";
        }
        
        $stmt->close();
    }
}

include '../pages/login.html';
?>