<?php
session_start();
require_once '../db_connection.php';
require_once '../helpers.php'; 
require_once '../classes/borrowing/Borrowing.php';

if (!isLoggedIn()) {
    redirectWithMessage("../login.php", "Please log in to continue.");
}

if ($_SESSION['role'] === 'admin') {
    redirectWithMessage("../dashboard.php", "Admins are not allowed to borrow equipment.");
}

if (empty($_GET['id']) || !is_numeric($_GET['id'])) {
    redirectWithMessage("../equipment/equipment.php", "Invalid equipment ID.");
}

$equipment_id = (int)$_GET['id'];

$equipment = fetchEquipmentDetails($conn, $equipment_id);
if (!$equipment) {
    redirectWithMessage("../equipment/equipment.php", "Equipment not found or not available for borrowing.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    header('Content-Type: application/json');
    
    $borrow_date = sanitize($_POST['borrow_date']);
    $due_date = sanitize($_POST['due_date']);
    $purpose = sanitize($_POST['purpose']);

    $borrow_datetime = new DateTime($borrow_date);
    $due_datetime = new DateTime($due_date);
    
    if ($borrow_datetime > $due_datetime) {
        echo json_encode([
            'success' => false,
            'message' => 'Due date must be after the borrow date.'
        ]);
        exit();
    }
    
    $borrowing = new Borrowing($conn);
    $borrowing_data = [
        'equipment_id' => $equipment_id,
        'user_id' => $_SESSION['user_id'],
        'borrow_date' => $borrow_date,
        'due_date' => $due_date,
        'notes' => $purpose
    ];
    
    $result = $borrowing->create($borrowing_data);
    echo json_encode([
        'success' => $result['success'],
        'message' => $result['success'] 
            ? 'Borrowing request submitted successfully. You will be notified once it\'s approved.' 
            : $result['message']
    ]);
    exit();
}

include '../../pages/borrowings/borrow_equipment.html';

function fetchEquipmentDetails($conn, $equipment_id) {    $sql = "SELECT e.*, c.name as category_name 
            FROM equipment e
            JOIN categories c ON e.category_id = c.category_id
            WHERE e.equipment_id = ? 
            AND e.available_quantity > 0
            AND e.status NOT IN ('maintenance', 'retired')";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $equipment_id);
    $stmt->execute();
    $result = $stmt->get_result();
    return $result->fetch_assoc();
}

?>