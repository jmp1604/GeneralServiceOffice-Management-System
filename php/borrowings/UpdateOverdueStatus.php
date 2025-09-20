<?php
require_once '../db_connection.php';
require_once '../classes/borrowing/Borrowing.php';

/**
 * Updates the status of active borrowings to 'overdue' if they are past their due date.
 * 
 * @param mysqli $conn Database connection object.
 * @return array An associative array containing the success status, message, and count of updated records.
 */
function updateOverdueStatus($conn) {
    // Fetch all active borrowings with approved status.
    $activeBorrowings = Borrowing::getAllBorrowings($conn, [
        'status' => 'active',
        'approval_status' => 'approved'
    ]);
    
    $updatedCount = 0;
    $errors = []; 
    
    // Iterate through each active borrowing.
    foreach ($activeBorrowings as $borrowingData) {
        $borrowing = new Borrowing($conn);
        $borrowing->load($borrowingData['borrowing_id']);
        
        // Check if the borrowing is overdue.
        if ($borrowing->isOverdue()) {
            
            // Prepare the SQL query to update the borrowing status to 'overdue'.
            $sql = "UPDATE borrowings SET status = 'overdue', updated_at = NOW() WHERE borrowing_id = ?";
            $stmt = $conn->prepare($sql);
            
            if ($stmt) {
                $borrowing_id = $borrowing->getId(); // Get the borrowing ID.
                $stmt->bind_param("i", $borrowing_id);
                
                // Execute the query and update the counter or log errors.
                if ($stmt->execute()) {
                    $updatedCount++;
                } else {
                    $errors[] = "Error updating borrowing ID {$borrowing_id}: {$stmt->error}";
                }
            } else {
                $errors[] = "Error preparing statement: {$conn->error}";
            }
        }
    }
    
    // Return the result of the operation.
    if (empty($errors)) {
        return [
            'success' => true, 
            'message' => 'Overdue status updated successfully.',
            'count' => $updatedCount
        ];
    } else {
        return [
            'success' => false, 
            'message' => 'Errors occurred while updating overdue status: ' . implode('; ', $errors),
            'count' => $updatedCount
        ];
    }
}

// Check if the script is accessed directly.
if (basename($_SERVER['PHP_SELF']) == basename(__FILE__)) {
    session_start(); 

    // Call the function to update overdue statuses.
    $result = updateOverdueStatus($conn);
    
    if ($result['success']) {
        $_SESSION['success'] = $result['message'] . ' ' . $result['count'] . ' records updated.';
    } else {
        $_SESSION['error'] = $result['message'];
    }

    header("Location: borrowings.php");
    exit();
}
?>