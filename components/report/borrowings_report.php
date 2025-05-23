<?php
ob_clean();
ob_start();

session_start();
require_once '../../php/db_connection.php';
require_once '../fpdf/fpdf.php';
require_once 'report_utils.php';

if (!isLoggedIn() || !isAdmin()) {
    header("Location: ../../php/index.php");
    exit();
}

class PDF extends FPDF {
    function Header() {
        $this->Image('../../assets/images/logo.png', 10, 6, 30);
        $this->SetFont('Arial', 'B', 15);
        $this->Cell(80);
        $this->Cell(30, 10, 'PLP GSO Management System Report', 0, 0, 'C');
        $this->Ln(20);
    }
    
    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 10, 'Page ' . $this->PageNo() . '/{nb}', 0, 0, 'C');
        $this->Cell(-30, 10, 'Generated on: ' . date('Y-m-d H:i:s'), 0, 0, 'R');
    }
    
    function TableHeader($header) {
        $this->SetFont('Arial', 'B', 10);
        $this->SetFillColor(200, 220, 255);
    
        $page_width = $this->GetPageWidth();
        $left_margin = 10;
        $right_margin = 10;
        $usable_width = $page_width - $left_margin - $right_margin;
        
        $width_percentages = [
            25,     
            20,    
            25,    
            15,    
            15 
        ];
        
        // Calculate actual widths
        $widths = [];
        foreach ($width_percentages as $percentage) {
            $widths[] = ($percentage / 100) * $usable_width;
        }
        
        // Draw header
        foreach ($header as $i => $col) {
            $this->Cell($widths[$i], 7, $col, 1, 0, 'C', true);
        }
        $this->Ln();
        
        return $widths;
    }
    
    function TableRow($data, $widths) {
        $this->SetFont('Arial', '', 9);
        
        $x_start = $this->GetX();
        $y_start = $this->GetY();
        $line_height = 6;
        $max_height = $line_height;
    
        foreach ($data as $i => $cell) {
            $cell_width = $widths[$i] - 2;
            $lines = $this->getNumLines($cell, $cell_width);
            $cell_height = $lines * $line_height;
            $max_height = max($max_height, $cell_height);
        }

        $this->SetY($y_start); 
        
        foreach ($data as $i => $cell) {
            $align = (is_numeric($cell) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell)) ? 'R' : 'L';
            
            $this->Cell($widths[$i], $max_height, $cell, 1, 0, $align);
        }
        
        $this->Ln($max_height);
    }
    
    function getNumLines($text, $width) {
        $this->SetFont('Arial', '', 9);
        
        if (empty($text)) return 1;

        $words = explode(' ', $text);
        $line_width = 0;
        $line_count = 1;
        
        foreach ($words as $word) {
            $word_width = $this->GetStringWidth($word . ' ');
            
            if ($line_width + $word_width > $width) {
                $line_count++;
                $line_width = $word_width;
            } else {
                $line_width += $word_width;
            }
        }
        
        return max(1, $line_count);
    }
}

$pdf = new PDF();
$pdf->AliasNbPages();
$pdf->AddPage();
$pdf->SetFont('Arial', '', 12);

generateBorrowingsReport($pdf, $conn);

function generateBorrowingsReport($pdf, $conn) {
    $pdf->SetFont('Arial', 'B', 14);
    $pdf->Cell(0, 10, 'Borrowings Report', 0, 1, 'C');
    $pdf->Ln(5);
    
    $status = $_POST['status'] ?? '';
    $approval_status = $_POST['approval_status'] ?? '';
    $date_from = $_POST['date_from'] ?? '';
    $date_to = $_POST['date_to'] ?? '';
    $user_id = $_POST['user_id'] ?? '';
    
    $sql = "SELECT b.borrowing_id, e.name as equipment_name, CONCAT(u.first_name, ' ', u.last_name) as borrower, 
            u.department, b.borrow_date, b.due_date, b.return_date, b.status, b.approval_status 
            FROM borrowings b 
            JOIN equipment e ON b.equipment_id = e.equipment_id 
            JOIN users u ON b.user_id = u.user_id 
            WHERE 1=1";
    
    if (!empty($status)) {
        $sql .= " AND b.status = '" . $conn->real_escape_string($status) . "'";
    }
    
    if (!empty($approval_status)) {
        $sql .= " AND b.approval_status = '" . $conn->real_escape_string($approval_status) . "'";
    }
    
    if (!empty($date_from)) {
        $sql .= " AND b.borrow_date >= '" . $conn->real_escape_string($date_from) . "'";
    }
    
    if (!empty($date_to)) {
        $sql .= " AND b.borrow_date <= '" . $conn->real_escape_string($date_to) . "'";
    }
    
    if (!empty($user_id)) {
        $sql .= " AND b.user_id = " . $conn->real_escape_string($user_id);
    }
    
    $sql .= " ORDER BY b.borrowing_id DESC";

    $result = $conn->query($sql);
    if (!$result) {
        error_log("SQL Error in generateBorrowingsReport: " . $conn->error);
        $pdf->Cell(0, 10, 'An error occurred while generating the report. Please try again later.', 0, 1, 'C');
        $pdf->Output('borrowings_report.pdf', 'D');
        exit();
    }
   
    if ($result->num_rows > 0) {
        $pdf->SetFont('Arial', 'I', 10);
        $filterText = 'Filters: ';
        $filterText .= !empty($status) ? 'Status: ' . ucfirst($status) : 'All Statuses';
        $filterText .= !empty($approval_status) ? ', Approval: ' . ucfirst($approval_status) : '';
        $filterText .= !empty($date_from) ? ', From: ' . formatDate($date_from) : '';
        $filterText .= !empty($date_to) ? ', To: ' . formatDate($date_to) : '';
        $filterText .= !empty($user_id) ? ', User: ' . getUserName($conn, $user_id) : '';
        
        $pdf->Cell(0, 5, $filterText, 0, 1, 'L');
        $pdf->Ln(5);

        $header = array('Equipment', 'Borrower', 'Department', 'Borrow Date', 'Due Date');
        $widths = $pdf->TableHeader($header);

        while ($row = $result->fetch_assoc()) {
            $data = array(
                $row['equipment_name'],
                $row['borrower'],
                $row['department'],
                formatDate($row['borrow_date']),
                formatDate($row['due_date'])
            );
            $pdf->TableRow($data, $widths);
        }

        $pdf->Ln(10);
        $pdf->SetFont('Arial', 'B', 11);
        $pdf->Cell(0, 10, 'Summary', 0, 1, 'L');
   
        $sql_summary = "SELECT status, COUNT(*) as count FROM borrowings";
        $where_clauses = [];
        
        if (!empty($status)) {
            $where_clauses[] = "status = '" . $conn->real_escape_string($status) . "'";
        }
        
        if (!empty($approval_status)) {
            $where_clauses[] = "approval_status = '" . $conn->real_escape_string($approval_status) . "'";
        }
        
        if (!empty($date_from)) {
            $where_clauses[] = "borrow_date >= '" . $conn->real_escape_string($date_from) . "'";
        }
        
        if (!empty($date_to)) {
            $where_clauses[] = "borrow_date <= '" . $conn->real_escape_string($date_to) . "'";
        }
        
        if (!empty($user_id)) {
            $where_clauses[] = "user_id = " . $conn->real_escape_string($user_id);
        }
        
        if (!empty($where_clauses)) {
            $sql_summary .= " WHERE " . implode(" AND ", $where_clauses);
        }
        
        $sql_summary .= " GROUP BY status";
        
        $result_summary = $conn->query($sql_summary);
        
        $pdf->SetFont('Arial', '', 10);
        while ($row = $result_summary->fetch_assoc()) {
            $pdf->Cell(0, 6, ucfirst($row['status']) . ': ' . $row['count'] . ' borrowings', 0, 1, 'L');
        }

        $sql_overdue = "SELECT COUNT(*) as count FROM borrowings 
                    WHERE due_date < CURDATE() AND status = 'active'";
        
        if (!empty($approval_status)) {
            $sql_overdue .= " AND approval_status = '" . $conn->real_escape_string($approval_status) . "'";
        }
        
        if (!empty($date_from)) {
            $sql_overdue .= " AND borrow_date >= '" . $conn->real_escape_string($date_from) . "'";
        }
        
        if (!empty($date_to)) {
            $sql_overdue .= " AND borrow_date <= '" . $conn->real_escape_string($date_to) . "'";
        }
        
        if (!empty($user_id)) {
            $sql_overdue .= " AND user_id = " . $conn->real_escape_string($user_id);
        }
        
        $result_overdue = $conn->query($sql_overdue);
        $row_overdue = $result_overdue->fetch_assoc();
        
        $pdf->Ln(5);
        $pdf->Cell(0, 6, 'Overdue Items: ' . $row_overdue['count'], 0, 1, 'L');
    } else {
        $pdf->Cell(0, 10, 'No borrowing records found matching the criteria.', 0, 1, 'C');
    }
    
    // Add signature fields
    addSignatureFields($pdf);
    
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="borrowings_report.pdf"');
    header('Cache-Control: private, max-age=0, must-revalidate');
    header('Pragma: public');
    ob_end_clean();
    
    $pdf->Output('D', 'borrowings_report.pdf');
    exit;
}