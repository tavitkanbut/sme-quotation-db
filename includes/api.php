<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// Error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
error_reporting(E_ALL);

require_once 'config.php';

// Get database connection
$conn = getConnection();

if (!$conn) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

$action = isset($_GET['action']) ? $_GET['action'] : '';

function sendResponse($success, $data = null, $message = '') {
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ]);
    exit;
}

// Helper function for time ago
function time_ago($timestamp) {
    $diff = time() - $timestamp;
    if ($diff < 60) return $diff . ' seconds ago';
    if ($diff < 3600) return floor($diff / 60) . ' minutes ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
    if ($diff < 2592000) return floor($diff / 86400) . ' days ago';
    return date('M d', $timestamp);
}

try {
    if ($action === 'dashboard') {
        // Dashboard statistics
        $total = $conn->query("SELECT COUNT(*) as total FROM inquiries")->fetch_assoc()['total'];
        $pending = $conn->query("SELECT COUNT(*) as pending FROM inquiries WHERE status IN ('new', 'quoted')")->fetch_assoc()['pending'];
        $active = $conn->query("SELECT COUNT(*) as active FROM inquiries WHERE status IN ('po_received', 'processing', 'shipped')")->fetch_assoc()['active'];
        $revenue = $conn->query("SELECT SUM(total_amount) as revenue FROM inquiries WHERE status = 'paid'")->fetch_assoc()['revenue'] ?? 0;
        
        sendResponse(true, [
            'total_inquiries' => $total,
            'pending_quotes' => $pending,
            'active_orders' => $active,
            'total_revenue' => number_format($revenue, 2)
        ]);
    }
    elseif ($action === 'getInquiries') {
        // Get all inquiries
        $sql = "SELECT i.*, 
                DATEDIFF(CURDATE(), i.inquiry_date) as aging_days
                FROM inquiries i 
                ORDER BY i.created_at DESC";
        
        $result = $conn->query($sql);
        
        if (!$result) {
            sendResponse(false, null, 'Query error: ' . $conn->error);
        }
        
        $inquiries = [];
        while ($row = $result->fetch_assoc()) {
            $inquiries[] = $row;
        }
        
        sendResponse(true, $inquiries);
    }

    elseif ($action === 'getInquiryDetails') {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if (!$id) {
            sendResponse(false, null, 'Inquiry ID required');
        }
        
        // Get inquiry with salesperson from either salesperson_id OR from notes
        $stmt = $conn->prepare("SELECT i.*, s.name as salesperson_name, s.id as salesperson_id 
                                FROM inquiries i 
                                LEFT JOIN salespersons s ON i.salesperson_id = s.id 
                                WHERE i.id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($inquiry = $result->fetch_assoc()) {
            // If salesperson_name is null, try to get from notes
            if (empty($inquiry['salesperson_name']) && !empty($inquiry['notes'])) {
                $notes = json_decode($inquiry['notes'], true);
                if (isset($notes['sales_person'])) {
                    $inquiry['salesperson_name'] = $notes['sales_person'];
                }
            }
            
            // Get items
            $items_result = $conn->query("SELECT * FROM inquiry_items WHERE inquiry_id = $id");
            $inquiry['items'] = [];
            while ($item = $items_result->fetch_assoc()) {
                $inquiry['items'][] = $item;
            }
            sendResponse(true, $inquiry);
        } else {
            sendResponse(false, null, 'Inquiry not found');
        }
    }

    elseif ($action === 'saveQuotation') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            sendResponse(false, null, 'Invalid data');
        }
        
        $quotation_no = $data['quotation_no'];
        $valid_days = isset($data['valid_days']) ? intval($data['valid_days']) : 30;
        $notes = isset($data['notes']) ? $data['notes'] : '';
        $currency = isset($data['currency']) ? $data['currency'] : 'THB';
        $exchange_rate = isset($data['exchange_rate']) ? floatval($data['exchange_rate']) : 1.0000;
        $inquiry_id = $data['inquiry_id'];
        
        $valid_until = date('Y-m-d', strtotime("+$valid_days days"));
        
        $stmt = $conn->prepare("UPDATE inquiries SET 
            quotation_no = ?,
            quotation_date = CURDATE(),
            quotation_valid_until = ?,
            currency = ?,
            exchange_rate = ?,
            notes = ?,
            status = 'quoted'
            WHERE id = ?");
        
        $stmt->bind_param("sssssi", 
            $quotation_no,
            $valid_until,
            $currency,
            $exchange_rate,
            $notes,
            $inquiry_id
        );
        
        if ($stmt->execute()) {
            sendResponse(true, ['id' => $inquiry_id], 'Quotation saved successfully');
        } else {
            sendResponse(false, null, 'Failed to save: ' . $stmt->error);
        }
    }
    
    elseif ($action === 'updateInquiry') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data || !isset($data['id'])) {
            sendResponse(false, null, 'Invalid data');
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Update inquiry with customer fields
            $stmt = $conn->prepare("UPDATE inquiries SET 
                customer_name = ?,
                customer_email = ?,
                customer_phone = ?,
                customer_company = ?,
                customer_address = ?,
                subject = ?,
                description = ?,
                priority = ?,
                notes = ?,
                total_amount = ?
                WHERE id = ?");
            
            $stmt->bind_param("sssssssssdi",
                $data['customer_name'],
                $data['customer_email'],
                $data['customer_phone'],
                $data['customer_company'],
                $data['customer_address'],
                $data['subject'],
                $data['description'],
                $data['priority'],
                $data['notes'],
                $data['total_amount'],
                $data['id']
            );
            $stmt->execute();
            
            // Delete old items
            $conn->query("DELETE FROM inquiry_items WHERE inquiry_id = " . $data['id']);
            
            // Insert new items
            $item_stmt = $conn->prepare("INSERT INTO inquiry_items (inquiry_id, description, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)");
            
            foreach ($data['items'] as $item) {
                $item_stmt->bind_param("isidd", 
                    $data['id'],
                    $item['description'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['total_price']
                );
                $item_stmt->execute();
            }
            
            $conn->commit();
            sendResponse(true, null, 'Inquiry updated successfully');
            
        } catch (Exception $e) {
            $conn->rollback();
            sendResponse(false, null, 'Failed to update inquiry: ' . $e->getMessage());
        }
    }
    elseif ($action === 'markPOReceived') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data || !isset($data['id']) || !isset($data['po_number'])) {
            sendResponse(false, null, 'Invalid data');
        }
        
        $stmt = $conn->prepare("UPDATE inquiries SET 
            po_number = ?,
            po_date = ?,
            po_received_date = ?,
            status = 'po_received'
            WHERE id = ?");
        
        $stmt->bind_param("sssi", 
            $data['po_number'],
            $data['po_date'],
            $data['po_received_date'],
            $data['id']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, null, 'PO received recorded');
        } else {
            sendResponse(false, null, 'Failed to record PO');
        }
    }
    elseif ($action === 'getCustomers') {
        $result = $conn->query("SELECT * FROM customers ORDER BY company_name");
        $customers = [];
        while ($row = $result->fetch_assoc()) {
            $customers[] = $row;
        }
        sendResponse(true, $customers);
    }
    elseif ($action === 'getSuppliers') {
        $result = $conn->query("SELECT * FROM suppliers ORDER BY supplier_name");
        $suppliers = [];
        while ($row = $result->fetch_assoc()) {
            $suppliers[] = $row;
        }
        sendResponse(true, $suppliers);
    }
    elseif ($action === 'getSalespersons') {
        $result = $conn->query("SELECT id, name, email FROM salespersons WHERE is_active = 1 ORDER BY name");
        $salespersons = [];
        while ($row = $result->fetch_assoc()) {
            $salespersons[] = $row;
        }
        sendResponse(true, $salespersons);
    }
    elseif ($action === 'getSettings') {
        $result = $conn->query("SELECT setting_key, setting_value FROM settings");
        $settings = [];
        while ($row = $result->fetch_assoc()) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }
        sendResponse(true, $settings);
    }

    elseif ($action === 'createInquiry') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            sendResponse(false, null, 'Invalid data');
            exit;
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        try {
            // Insert customer if not exists
            $customer_id = null;
            
            // Check if customer exists by email
            $check_stmt = $conn->prepare("SELECT id FROM customers WHERE email = ?");
            $check_stmt->bind_param("s", $data['customer_email']);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $customer = $check_result->fetch_assoc();
                $customer_id = $customer['id'];
            } else {
                // Insert new customer
                $cust_stmt = $conn->prepare("INSERT INTO customers (company_name, contact_person, email, phone, address, customer_type) VALUES (?, ?, ?, ?, ?, 'new')");
                $cust_stmt->bind_param("sssss", 
                    $data['customer_company'],
                    $data['customer_name'],
                    $data['customer_email'],
                    $data['customer_phone'],
                    $data['customer_address']
                );
                $cust_stmt->execute();
                $customer_id = $conn->insert_id;
            }
            
            // Get salesperson_id from data
            $salesperson_id = isset($data['salesperson_id']) ? intval($data['salesperson_id']) : null;
            
            // Insert inquiry with salesperson_id
            $stmt = $conn->prepare("INSERT INTO inquiries (
                inquiry_no, customer_id, salesperson_id, customer_name, customer_email, customer_phone,
                inquiry_date, subject, description, priority, notes, total_amount, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'new')");
            
            $stmt->bind_param("siissssssssd",
                $data['inquiry_no'],
                $customer_id,
                $salesperson_id,
                $data['customer_name'],
                $data['customer_email'],
                $data['customer_phone'],
                $data['inquiry_date'],
                $data['subject'],
                $data['description'],
                $data['priority'],
                $data['notes'],
                $data['total_amount']
            );
            
            $stmt->execute();
            $inquiry_id = $conn->insert_id;
            
            // Insert items
            $item_stmt = $conn->prepare("INSERT INTO inquiry_items (inquiry_id, description, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)");
            
            foreach ($data['items'] as $item) {
                $item_stmt->bind_param("isidd", 
                    $inquiry_id,
                    $item['description'],
                    $item['quantity'],
                    $item['unit_price'],
                    $item['total_price']
                );
                $item_stmt->execute();
            }
            
            $conn->commit();
            sendResponse(true, ['id' => $inquiry_id, 'inquiry_no' => $data['inquiry_no']], 'Inquiry created successfully');
            
        } catch (Exception $e) {
            $conn->rollback();
            sendResponse(false, null, 'Failed to create inquiry: ' . $e->getMessage());
        }
    }

    elseif ($action === 'getLastInquiryNo') {
        $year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
        $month = isset($_GET['month']) ? intval($_GET['month']) : date('m');
        
        $prefix = "INQ-{$year}-" . str_pad($month, 2, '0', STR_PAD_LEFT) . "-";
        
        $like = $prefix . '%';
        $sql = "SELECT inquiry_no FROM inquiries WHERE inquiry_no LIKE '$like' ORDER BY inquiry_no DESC LIMIT 1";
        $result = $conn->query($sql);
        
        $last_number = 0;
        if ($result && $row = $result->fetch_assoc()) {
            $parts = explode('-', $row['inquiry_no']);
            $last_number = intval(end($parts));
        }
        
        sendResponse(true, ['last_number' => $last_number]);
    }
    elseif ($action === 'getAgingColor') {
        $days = isset($_GET['days']) ? intval($_GET['days']) : 0;
        
        $stmt = $conn->prepare("SELECT color_code FROM aging_settings WHERE days_from <= ? AND (days_to >= ? OR days_to IS NULL) ORDER BY days_from DESC LIMIT 1");
        $stmt->bind_param("ii", $days, $days);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $color_code = '#ffffff';
        if ($row = $result->fetch_assoc()) {
            $color_code = $row['color_code'];
        }
        
        sendResponse(true, ['color_code' => $color_code]);
    }
    elseif ($action === 'dashboardCharts') {
        // Status distribution
        $status_result = $conn->query("SELECT status, COUNT(*) as count FROM inquiries GROUP BY status");
        $status_labels = [];
        $status_counts = [];
        while ($row = $status_result->fetch_assoc()) {
            $status_labels[] = ucfirst(str_replace('_', ' ', $row['status']));
            $status_counts[] = $row['count'];
        }
        
        // Revenue by month (last 6 months)
        $revenue_months = [];
        $revenue_values = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-$i months"));
            $month_name = date('M Y', strtotime("-$i months"));
            $revenue_months[] = $month_name;
            $result = $conn->query("SELECT SUM(total_amount) as total FROM inquiries WHERE status = 'paid' AND DATE_FORMAT(created_at, '%Y-%m') = '$month'");
            $row = $result->fetch_assoc();
            $revenue_values[] = $row['total'] ?? 0;
        }
        
        // Aging distribution
        $aging_labels = ['0-7 Days', '8-14 Days', '15-30 Days', '31-45 Days', '46-60 Days', '60+ Days'];
        $aging_counts = [];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days BETWEEN 0 AND 7")->fetch_assoc()['count'];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days BETWEEN 8 AND 14")->fetch_assoc()['count'];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days BETWEEN 15 AND 30")->fetch_assoc()['count'];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days BETWEEN 31 AND 45")->fetch_assoc()['count'];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days BETWEEN 46 AND 60")->fetch_assoc()['count'];
        $aging_counts[] = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days > 60")->fetch_assoc()['count'];
        
        // Top customers
        $top_result = $conn->query("SELECT customer_name, SUM(total_amount) as total FROM inquiries WHERE customer_name IS NOT NULL GROUP BY customer_name ORDER BY total DESC LIMIT 5");
        $top_names = [];
        $top_values = [];
        while ($row = $top_result->fetch_assoc()) {
            $top_names[] = $row['customer_name'];
            $top_values[] = $row['total'];
        }
        
        sendResponse(true, [
            'status_labels' => $status_labels,
            'status_counts' => $status_counts,
            'revenue_months' => $revenue_months,
            'revenue_values' => $revenue_values,
            'aging_labels' => $aging_labels,
            'aging_counts' => $aging_counts,
            'top_customers_names' => $top_names,
            'top_customers_values' => $top_values
        ]);
    }
    elseif ($action === 'recentActivity') {
        $result = $conn->query("SELECT id, inquiry_no, customer_name, status, created_at FROM inquiries ORDER BY created_at DESC LIMIT 10");
        $activities = [];
        while ($row = $result->fetch_assoc()) {
            $icon = 'fa-envelope';
            $type = 'new';
            if ($row['status'] == 'quoted') { $icon = 'fa-file-invoice'; $type = 'quoted'; }
            elseif ($row['status'] == 'po_received') { $icon = 'fa-file-upload'; $type = 'po'; }
            elseif ($row['status'] == 'paid') { $icon = 'fa-check-circle'; $type = 'paid'; }
            
            $time_ago = time_ago(strtotime($row['created_at']));
            $activities[] = [
                'title' => "New inquiry from {$row['customer_name']}",
                'icon' => $icon,
                'type' => $type,
                'time_ago' => $time_ago
            ];
        }
        sendResponse(true, $activities);
    }
    elseif ($action === 'dashboardAlerts') {
        $alerts = [];
        
        // Overdue inquiries (>30 days)
        $overdue = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE aging_days > 30 AND status NOT IN ('closed', 'cancelled')")->fetch_assoc()['count'];
        if ($overdue > 0) {
            $alerts[] = ['message' => 'Inquiries overdue (>30 days)', 'count' => $overdue, 'icon' => 'fa-exclamation-triangle'];
        }
        
        // Expiring quotations
        $expiring = $conn->query("SELECT COUNT(*) as count FROM inquiries WHERE quotation_valid_until < DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND quotation_valid_until > CURDATE() AND status = 'quoted'")->fetch_assoc()['count'];
        if ($expiring > 0) {
            $alerts[] = ['message' => 'Quotations expiring soon', 'count' => $expiring, 'icon' => 'fa-clock'];
        }
        
        // Unpaid invoices
        $unpaid = $conn->query("SELECT COUNT(*) as count FROM invoices WHERE status IN ('draft', 'sent') AND due_date < CURDATE()")->fetch_assoc()['count'];
        if ($unpaid > 0) {
            $alerts[] = ['message' => 'Overdue invoices', 'count' => $unpaid, 'icon' => 'fa-money-bill-wave'];
        }
        
        sendResponse(true, $alerts);
    }
    elseif ($action === 'getAgingSettings') {
        $result = $conn->query("SELECT * FROM aging_settings ORDER BY days_from");
        $settings = [];
        while ($row = $result->fetch_assoc()) {
            $settings[] = $row;
        }
        sendResponse(true, $settings);
    }

  // ========== ADD CANCEL INQUIRY HERE ==========
    elseif ($action === 'cancelInquiry') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data || !isset($data['id'])) {
            sendResponse(false, null, 'Invalid data');
        }
        
        $stmt = $conn->prepare("UPDATE inquiries SET 
            status = 'cancelled',
            cancellation_reason = ?,
            cancellation_date = ?
            WHERE id = ?");
        
        $stmt->bind_param("ssi", 
            $data['cancellation_reason'],
            $data['cancellation_date'],
            $data['id']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, null, 'Inquiry cancelled successfully');
        } else {
            sendResponse(false, null, 'Failed to cancel: ' . $stmt->error);
        }
    }
    elseif ($action === 'getQuotationFormat') {
    $result = $conn->query("SELECT setting_key, setting_value FROM settings WHERE setting_key IN ('quotation_format', 'sequence_digits')");
    $settings = [];
    while ($row = $result->fetch_assoc()) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
    $format = $settings['quotation_format'] ?? 'Q{S}{YY}{MM}{SEQ}{C}';
    $seq_digits = $settings['sequence_digits'] ?? 4;
    sendResponse(true, ['format' => $format, 'sequence_digits' => $seq_digits]);
    }

    elseif ($action === 'getLastQuotationSeq') {
        $month = isset($_GET['month']) ? $_GET['month'] : date('ym');
        $result = $conn->query("SELECT COUNT(*) as last_seq FROM inquiries WHERE quotation_no LIKE '%{$month}%' AND quotation_no IS NOT NULL");
        $row = $result->fetch_assoc();
        sendResponse(true, ['last_seq' => $row['last_seq'] ?? 0]);
    }

    elseif ($action === 'createCustomer') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            sendResponse(false, null, 'Invalid data');
        }
        
        // Generate customer code (CUST001, CUST002, etc.)
        $result = $conn->query("SELECT MAX(CAST(SUBSTRING(customer_code, 5) AS UNSIGNED)) as max_code FROM customers WHERE customer_code LIKE 'CUST%'");
        $row = $result->fetch_assoc();
        $next_number = ($row['max_code'] ?? 0) + 1;
        $customer_code = 'CUST' . str_pad($next_number, 3, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO customers (customer_code, company_name, contact_person, email, phone, tax_id, customer_type, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param("sssssssss",
            $customer_code,
            $data['company_name'],
            $data['contact_person'],
            $data['email'],
            $data['phone'],
            $data['tax_id'],
            $data['customer_type'],
            $data['address'],
            $data['notes']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, ['id' => $conn->insert_id, 'customer_code' => $customer_code], 'Customer added successfully');
        } else {
            sendResponse(false, null, 'Failed to add customer: ' . $stmt->error);
        }
    }

    elseif ($action === 'createSupplier') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            sendResponse(false, null, 'Invalid data');
        }
        
        // Generate supplier code (SUP001, SUP002, etc.)
        $result = $conn->query("SELECT MAX(CAST(SUBSTRING(supplier_code, 4) AS UNSIGNED)) as max_code FROM suppliers WHERE supplier_code LIKE 'SUP%'");
        $row = $result->fetch_assoc();
        $next_number = ($row['max_code'] ?? 0) + 1;
        $supplier_code = 'SUP' . str_pad($next_number, 3, '0', STR_PAD_LEFT);
        
        $stmt = $conn->prepare("INSERT INTO suppliers (supplier_code, supplier_name, contact_person, email, phone, payment_terms, lead_time_default, address, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $stmt->bind_param("sssssssss",
            $supplier_code,
            $data['supplier_name'],
            $data['contact_person'],
            $data['email'],
            $data['phone'],
            $data['payment_terms'],
            $data['lead_time_default'],
            $data['address'],
            $data['notes']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, ['id' => $conn->insert_id, 'supplier_code' => $supplier_code], 'Supplier added successfully');
        } else {
            sendResponse(false, null, 'Failed to add supplier: ' . $stmt->error);
        }
    }

    elseif ($action === 'getCustomerDetails') {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if (!$id) {
            sendResponse(false, null, 'Customer ID required');
        }
        
        $stmt = $conn->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($customer = $result->fetch_assoc()) {
            sendResponse(true, $customer);
        } else {
            sendResponse(false, null, 'Customer not found');
        }
    }

    elseif ($action === 'updateCustomer') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data || !isset($data['id'])) {
            sendResponse(false, null, 'Invalid data');
        }
        
        $stmt = $conn->prepare("UPDATE customers SET 
            company_name = ?,
            contact_person = ?,
            email = ?,
            phone = ?,
            tax_id = ?,
            customer_type = ?,
            address = ?,
            notes = ?
            WHERE id = ?");
        
        $stmt->bind_param("ssssssssi",
            $data['company_name'],
            $data['contact_person'],
            $data['email'],
            $data['phone'],
            $data['tax_id'],
            $data['customer_type'],
            $data['address'],
            $data['notes'],
            $data['id']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, null, 'Customer updated successfully');
        } else {
            sendResponse(false, null, 'Failed to update customer: ' . $stmt->error);
        }
    }    

    elseif ($action === 'getSupplierDetails') {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if (!$id) {
            sendResponse(false, null, 'Supplier ID required');
        }
        
        $stmt = $conn->prepare("SELECT * FROM suppliers WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($supplier = $result->fetch_assoc()) {
            sendResponse(true, $supplier);
        } else {
            sendResponse(false, null, 'Supplier not found');
        }
    }

    elseif ($action === 'updateSupplier') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data || !isset($data['id'])) {
            sendResponse(false, null, 'Invalid data');
        }
        
        $stmt = $conn->prepare("UPDATE suppliers SET 
            supplier_name = ?,
            contact_person = ?,
            email = ?,
            phone = ?,
            payment_terms = ?,
            lead_time_default = ?,
            address = ?,
            notes = ?
            WHERE id = ?");
        
        $stmt->bind_param("ssssssssi",
            $data['supplier_name'],
            $data['contact_person'],
            $data['email'],
            $data['phone'],
            $data['payment_terms'],
            $data['lead_time_default'],
            $data['address'],
            $data['notes'],
            $data['id']
        );
        
        if ($stmt->execute()) {
            sendResponse(true, null, 'Supplier updated successfully');
        } else {
            sendResponse(false, null, 'Failed to update supplier: ' . $stmt->error);
        }
    }

    elseif ($action === 'getPOList') {
        $result = $conn->query("SELECT pt.*, 
                                    i.inquiry_no, 
                                    i.customer_name, 
                                    i.total_amount,
                                    i.quotation_no,
                                    s.name as salesperson_name
                                FROM po_tracking pt 
                                LEFT JOIN inquiries i ON pt.inquiry_id = i.id 
                                LEFT JOIN salespersons s ON i.salesperson_id = s.id
                                ORDER BY pt.created_at DESC");
        $pos = [];
        while ($row = $result->fetch_assoc()) {
            $pos[] = $row;
        }
        sendResponse(true, $pos);
    }

    elseif ($action === 'savePO') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        $inquiry_id = $data['inquiry_id'];
        $po_number = $data['po_number'];
        $po_date = $data['po_date'] ?? date('Y-m-d');
        $po_amount = $data['po_amount'] ?? 0;
        $po_currency = $data['po_currency'] ?? 'THB';
        $shipping_method = $data['shipping_method'] ?? '';
        $shipping_cost = $data['shipping_cost'] ?? 0;
        $delivery_address = $data['delivery_address'] ?? '';
        $payment_terms = $data['payment_terms'] ?? '';
        $expected_delivery = $data['expected_delivery'] ?? null;
        $notes = $data['notes'] ?? '';
        $items = json_encode($data['items'] ?? []);
        $auto_invoice = $data['auto_invoice'] ? 1 : 0;
        
        $stmt = $conn->prepare("INSERT INTO po_tracking (inquiry_id, po_number, po_date, po_amount, po_currency, shipping_method, shipping_cost, delivery_address, payment_terms, expected_delivery, notes, items, auto_invoice, status, received_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'received', CURDATE())");
        $stmt->bind_param("issdssdsssssi", $inquiry_id, $po_number, $po_date, $po_amount, $po_currency, $shipping_method, $shipping_cost, $delivery_address, $payment_terms, $expected_delivery, $notes, $items, $auto_invoice);
        
        if ($stmt->execute()) {
            // Update inquiry with PO number and status
            $update = $conn->prepare("UPDATE inquiries SET po_number = ?, po_date = ?, status = 'po_received', po_received_date = CURDATE() WHERE id = ?");
            $update->bind_param("ssi", $po_number, $po_date, $inquiry_id);
            $update->execute();
            
            // Auto-generate invoice if checked
            if ($auto_invoice) {
                // Redirect or trigger invoice creation
            }
            
            sendResponse(true, null, 'PO recorded successfully');
        } else {
            sendResponse(false, null, 'Failed to record PO');
        }
    }

    elseif ($action === 'getPODetails') {
        $id = isset($_GET['id']) ? intval($_GET['id']) : 0;
        
        if (!$id) {
            sendResponse(false, null, 'PO ID required');
        }
        
        $stmt = $conn->prepare("SELECT * FROM po_tracking WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($po = $result->fetch_assoc()) {
            sendResponse(true, $po);
        } else {
            sendResponse(false, null, 'PO not found');
        }
    }

    // ========== UPLOAD IMAGE ==========
    elseif ($action === 'uploadImage') {
        if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
            $folder = isset($_POST['folder']) ? $_POST['folder'] : 'quotation_pics';
            
            // ใช้ absolute path
            $upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/scnn-business-workflow/uploads/' . $folder . '/';
            
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            
            if (in_array($ext, $allowed)) {
                $filename = 'img_' . time() . '_' . rand(100, 999) . '.' . $ext;
                $filepath = $upload_dir . $filename;
                
                if (move_uploaded_file($_FILES['image']['tmp_name'], $filepath)) {
                    // ส่ง path สำหรับ web
                    $web_path = '/scnn-business-workflow/uploads/' . $folder . '/' . $filename;
                    sendResponse(true, ['path' => $web_path], 'Image uploaded');
                } else {
                    sendResponse(false, null, 'Failed to move uploaded file');
                }
            } else {
                sendResponse(false, null, 'Invalid file type. Allowed: jpg, jpeg, png, gif, webp');
            }
        } else {
            sendResponse(false, null, 'No image uploaded');
        }
    }

    // ========== SAVE QUOTATION SPECIAL ==========
    elseif ($action === 'saveQuotationSpecial') {
        $data = json_decode(file_get_contents('php://input'), true);
        
        if (!$data) {
            sendResponse(false, null, 'Invalid data');
        }
        
        // ตรวจสอบ items
        if (empty($data['items']) || !is_array($data['items'])) {
            sendResponse(false, null, 'Items are required');
        }
        
        // สร้างเลข Quotation
        $year = date('Y');
        $month = date('m');
        $prefix = "QS-{$year}{$month}-";
        
        $result = $conn->query("SELECT MAX(quotation_no) as last_no FROM quotations_special WHERE quotation_no LIKE '{$prefix}%'");
        $row = $result->fetch_assoc();
        $last_no = $row['last_no'];
        
        if ($last_no) {
            $num = intval(substr($last_no, -4)) + 1;
            $quotation_no = $prefix . str_pad($num, 4, '0', STR_PAD_LEFT);
        } else {
            $quotation_no = $prefix . '0001';
        }
        
        // ดึงข้อมูลลูกค้า
        $cust = $conn->prepare("SELECT company_name, address, tax_id, phone FROM customers WHERE id = ?");
        $cust->bind_param("i", $data['customer_id']);
        $cust->execute();
        $customer = $cust->get_result()->fetch_assoc();
        
        // บันทึก quotation
        $stmt = $conn->prepare("INSERT INTO quotations_special (
            quotation_no, customer_id, customer_name, customer_address, customer_tax_id, customer_phone,
            quotation_date, sales_person, attn, po_no, credit_term,
            commercial_conditions, tax_option, terms, delivery, validity, cancellation,
            warranty, message, yours_sincerely, additional_notes, images, total_amount
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        
        $sql = "INSERT INTO quotations_special SET 
            quotation_no = '$quotation_no',
            customer_id = {$data['customer_id']},
            customer_name = '{$customer['company_name']}',
            customer_address = '{$customer['address']}',
            customer_tax_id = '{$customer['tax_id']}',
            customer_phone = '{$customer['phone']}',
            quotation_date = '{$data['quotation_date']}',
            sales_person = '{$data['sales_person']}',
            attn = '{$data['attn']}',
            po_no = '{$data['po_no']}',
            credit_term = '{$data['credit_term']}',
            commercial_conditions = '{$data['commercial_conditions']}',
            tax_option = '{$data['tax_option']}',
            terms = '{$data['terms']}',
            delivery = '{$data['delivery']}',
            validity = '{$data['validity']}',
            cancellation = '{$data['cancellation']}',
            warranty = '{$data['warranty']}',
            message = '{$data['message']}',
            yours_sincerely = '{$data['yours_sincerely']}',
            additional_notes = '{$data['additional_notes']}',
            images = '{$data['images']}',
            total_amount = {$data['total_amount']}";

        if ($conn->query($sql)) {
            $quotation_id = $conn->insert_id;
            // ... ต่อด้วยการ insert items
        } else {
            sendResponse(false, null, 'DB Error: ' . $conn->error);
        }
        
        $quotation_id = $conn->insert_id;
        
        // บันทึก items
        $item_stmt = $conn->prepare("INSERT INTO quotation_special_items (quotation_id, description, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?)");
        
        foreach ($data['items'] as $item) {
            $total = $item['quantity'] * $item['unit_price'];
            $item_stmt->bind_param("isidd", $quotation_id, $item['description'], $item['quantity'], $item['unit_price'], $total);
            $item_stmt->execute();
        }
        
        sendResponse(true, ['id' => $quotation_id, 'quotation_no' => $quotation_no], 'Saved');
    }

    elseif ($action === 'getQuotationsSpecial') {
        $result = $conn->query("SELECT * FROM quotations_special ORDER BY created_at DESC");
        $quotations = [];
        while ($row = $result->fetch_assoc()) {
            $quotations[] = $row;
        }
        sendResponse(true, $quotations);
    }
    
    else {
        sendResponse(false, null, 'Invalid action: ' . $action);
    }
   
} catch (Exception $e) {
    sendResponse(false, null, 'Server error: ' . $e->getMessage());
}

$conn->close();
?>