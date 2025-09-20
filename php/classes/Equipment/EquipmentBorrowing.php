<?php
namespace Equipment;

class EquipmentBorrowing {
    protected $conn;
    protected $base;
    
    // Constructor to initialize the database connection and base equipment object
    public function __construct($conn, $base) {
        $this->conn = $conn;
        $this->base = $base;
    }

    // Checks if the equipment is fully borrowed (all units are borrowed)
    public function isFullyBorrowed() {
        $borrowed_count = $this->getBorrowedCount();
        $total_quantity = $this->base->getQuantity();
        
        return $borrowed_count > 0 && $borrowed_count >= $total_quantity;
    }

    // Checks if the equipment is currently borrowed by any user
    public function isBorrowed() {
        $sql = "SELECT COUNT(*) as count FROM borrowings 
                WHERE equipment_id = ? AND status = 'active'";
                
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in isBorrowed: ' . $this->conn->error);
            return false;
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("i", $equipment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return $result->fetch_assoc()['count'] > 0;
    }

    // Retrieves the count of currently borrowed units of the equipment
    public function getBorrowedCount() {
        $sql = "SELECT COUNT(*) as count FROM borrowings 
                WHERE equipment_id = ? AND status = 'active'";
                
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in getBorrowedCount: ' . $this->conn->error);
            return 0;
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("i", $equipment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        return (int)$result->fetch_assoc()['count'];
    }

    // Calculates and returns the count of available units of the equipment
    public function getAvailableCount() {
        $total = $this->base->getQuantity();
        
        // Get borrowed count
        $borrowed = $this->getBorrowedCount();
        
        // Get maintenance count
        $sql = "SELECT COALESCE(SUM(units), 0) as count 
                FROM maintenance 
                WHERE equipment_id = ? 
                AND status IN ('pending', 'in_progress')";
                
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in getAvailableCount: ' . $this->conn->error);
            return 0;
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("i", $equipment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $maintenance_count = (int)$result->fetch_assoc()['count'];
        
        // Available = Total - Borrowed - In Maintenance
        return max(0, $total - $borrowed - $maintenance_count);
    }

    // Retrieves the borrowing history of the equipment, limited by the specified number of records
    public function getBorrowingHistory($limit = 10) {
        $sql = "SELECT b.*, 
            u.first_name, 
            u.last_name,
            u.email,
            CONCAT(u.first_name, ' ', u.last_name) as borrower_name 
            FROM borrowings b
            JOIN users u ON b.user_id = u.user_id
            WHERE b.equipment_id = ?
            ORDER BY b.created_at DESC
            LIMIT ?";
            
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in getBorrowingHistory: ' . $this->conn->error);
            return [];
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("ii", $equipment_id, $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }
        
        return $history;
    }

    // Retrieves a list of current borrowers of the equipment
    public function getCurrentBorrowers() {
        $sql = "SELECT b.*, 
            CONCAT(u.first_name, ' ', u.last_name) as borrower_name,
            u.email, u.user_id
            FROM borrowings b
            JOIN users u ON b.user_id = u.user_id
            WHERE b.equipment_id = ? AND b.status = 'active'
            ORDER BY b.created_at DESC";
                
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in getCurrentBorrowers: ' . $this->conn->error);
            return [];
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("i", $equipment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $borrowers = [];
        while ($row = $result->fetch_assoc()) {
            $borrowers[] = $row;
        }
        
        return $borrowers;
    }
    
    // Retrieves the first current borrower of the equipment, if any
    public function getCurrentBorrower() {
        $borrowers = $this->getCurrentBorrowers();
        return !empty($borrowers) ? $borrowers[0] : null;
    }

    // Updates the available quantity of the equipment in the database
    public function updateAvailableQuantity() {
        $borrowed_count = $this->getBorrowedCount();
        $total_quantity = $this->base->getQuantity();
        $available = max(0, $total_quantity - $borrowed_count);
        
        $sql = "UPDATE equipment 
                SET available_quantity = ?,
                    updated_at = NOW() 
                WHERE equipment_id = ?";
                
        $stmt = $this->conn->prepare($sql);
        if ($stmt === false) {
            error_log('Error preparing statement in updateAvailableQuantity: ' . $this->conn->error);
            return false;
        }
        
        $equipment_id = $this->base->getId();
        $stmt->bind_param("ii", $available, $equipment_id);
        
        return $stmt->execute();
    }
}