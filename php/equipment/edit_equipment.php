<?php
session_start();

require_once '../db_connection.php';
require_once '../classes/Equipment/Equipment.php';

if (!isLoggedIn() || !isAdmin()) {
    header("Location: ../login.php");
    exit();
}

if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['error'] = "No equipment specified.";
    header("Location: equipment.php");
    exit();
}

$equipment_id = (int)$_GET['id'];
$equipment = new Equipment($conn);

// Load the equipment by ID and check if it exists.
if (!$equipment->load($equipment_id)) {
    $_SESSION['error'] = "Equipment not found.";
    header("Location: equipment.php");
    exit();
}

$errors = []; 
$success_message = ''; 

// Fetch equipment data for display.
$equipment_data = [
    'name' => $equipment->getName(),
    'description' => $equipment->getDescription(),
    'equipment_code' => $equipment->getEquipmentCode(),
    'category_id' => $equipment->getCategoryId(),
    'condition_status' => $equipment->getConditionStatus(),
    'status' => $equipment->getStatus(),
    'acquisition_date' => $equipment->getAcquisitionDate(),
    'quantity' => $equipment->getQuantity(),
    'available_quantity' => $equipment->getAvailableQuantity(),
    'notes' => $equipment->getNotes()
];

extract($equipment_data); 

// Initialize borrowing checker for the equipment.
$borrowChecker = new \Equipment\EquipmentBorrowing($conn, $equipment);
$borrowed_count = $borrowChecker->getBorrowedCount();
$available_count = $equipment->getAvailableQuantity();
$is_fully_borrowed = $borrowChecker->isFullyBorrowed();
$is_partially_borrowed = $borrowChecker->isBorrowed() && !$is_fully_borrowed;

// Determine the borrowing status message.
if ($borrowed_count >= $equipment->getQuantity()) {
    $status_message = 'All units are currently borrowed';
    $display_status = 'borrowed';
} elseif ($borrowed_count > 0) {
    $status_message = "$borrowed_count of $quantity units are currently borrowed";
} else {
    $status_message = '';
}

// Handle equipment update request via POST method.
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $updated_data = [
        'name' => sanitize($_POST['name']),
        'description' => sanitize($_POST['description']),
        'equipment_code' => sanitize($_POST['equipment_code']),
        'category_id' => (int)$_POST['category_id'],
        'condition_status' => sanitize($_POST['condition_status']),
        'status' => sanitize($_POST['status']),
        'acquisition_date' => sanitize($_POST['acquisition_date']),
        'quantity' => (int)$_POST['quantity'],
        'available_quantity' => (int)$_POST['available_quantity'],
        'notes' => sanitize($_POST['notes'] ?? '')
    ];
    
    // Validate the acquisition date format.
    if (!empty($updated_data['acquisition_date'])) {
        $date_parts = explode('-', $updated_data['acquisition_date']);
        if (count($date_parts) !== 3 || !checkdate((int)$date_parts[1], (int)$date_parts[2], (int)$date_parts[0])) {
            $errors[] = "Invalid date format. Please use YYYY-MM-DD format.";
        }
    } else {
        $updated_data['acquisition_date'] = $equipment->getAcquisitionDate();
    }

    // Validate equipment status and quantities.
    if ($is_fully_borrowed && $updated_data['status'] != 'borrowed') {
        $errors[] = "Cannot change status of equipment because all units are currently borrowed.";
        $updated_data['status'] = 'borrowed';
    }
    
    if ($updated_data['quantity'] < $borrowed_count) {
        $errors[] = "Total quantity cannot be less than borrowed count ($borrowed_count).";
    }
    
    if ($updated_data['available_quantity'] > $updated_data['quantity']) {
        $errors[] = "Available quantity cannot be greater than total quantity.";
    }
    
    $min_available = $updated_data['quantity'] - $borrowed_count;
    if ($updated_data['available_quantity'] < $min_available) {
        $errors[] = "Available quantity cannot be less than (total quantity - borrowed count) which is $min_available.";
    }

    // Update the equipment if there are no validation errors.
    if (empty($errors)) {
        $result = $equipment->update($updated_data);
        
        if ($result['success']) {
            $success_message = $result['message'];
            $equipment_data = $updated_data;
            extract($equipment_data);
            
            $borrowed_count = $borrowChecker->getBorrowedCount();
            $available_count = $equipment->getAvailableQuantity();
            $is_fully_borrowed = $borrowChecker->isFullyBorrowed();
            $is_partially_borrowed = $borrowChecker->isBorrowed() && !$is_fully_borrowed;
            
            if ($is_fully_borrowed) {
                $status_message = 'All units are currently borrowed';
            } elseif ($is_partially_borrowed) {
                $status_message = "$borrowed_count of $quantity units are currently borrowed";
            } else {
                $status_message = '';
            }
            
            header("refresh:2;url=view_equipment.php?id=$equipment_id");
        } else {
            $errors[] = $result['message'];
        }
    }
}

// Fetch all categories for the dropdown menu.
$sql_categories = "SELECT * FROM categories ORDER BY name ASC";
$categories_result = $conn->query($sql_categories);

// Fetch current borrowers if the equipment is borrowed.
$borrowers = [];
if ($borrowed_count > 0) {
    $borrowers = $borrowChecker->getCurrentBorrowers();
}

include '../../pages/equipment/edit_equipment.html';
?>