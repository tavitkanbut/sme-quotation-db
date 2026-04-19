<?php
require_once 'includes/config.php';

$invoice_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$template_id = isset($_GET['template']) ? intval($_GET['template']) : 1;

if (!$invoice_id) {
    die('No invoice selected');
}

$conn = getConnection();

// Get invoice data
$stmt = $conn->prepare("SELECT i.*, inq.inquiry_no, inq.customer_name, inq.customer_email, inq.customer_phone, inq.customer_company, inq.customer_address, inq.po_number, inq.lead_time, inq.notes 
                        FROM invoices i 
                        LEFT JOIN inquiries inq ON i.inquiry_id = inq.id 
                        WHERE i.id = ?");
$stmt->bind_param("i", $invoice_id);
$stmt->execute();
$invoice = $stmt->get_result()->fetch_assoc();

// Get items
$stmt = $conn->prepare("SELECT * FROM inquiry_items WHERE inquiry_id = ?");
$stmt->bind_param("i", $invoice['inquiry_id']);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
// Get PO data if available
$po_data = [];
if ($invoice['inquiry_id']) {
    $po_stmt = $conn->prepare("SELECT * FROM po_tracking WHERE inquiry_id = ? ORDER BY created_at DESC LIMIT 1");
    $po_stmt->bind_param("i", $invoice['inquiry_id']);
    $po_stmt->execute();
    $po_result = $po_stmt->get_result();
    if ($po_row = $po_result->fetch_assoc()) {
        $po_data = $po_row;
        // Parse items if stored as JSON
        if (!empty($po_data['items'])) {
            $po_data['items_array'] = json_decode($po_data['items'], true);
        }
    }
}

// Get template boxes
$stmt = $conn->prepare("SELECT * FROM invoice_template_boxes WHERE template_id = ? ORDER BY box_number");
$stmt->bind_param("i", $template_id);
$stmt->execute();
$boxes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Prepare data for boxes
$data = [
    'inquiry' => $invoice,
    'invoice' => $invoice,
    'po' => $po_data,  // ← ADD THIS LINE
    'calculation' => [
        'subtotal' => $invoice['subtotal'],
        'tax_amount' => $invoice['tax_amount'],
        'total_amount' => $invoice['total_amount']
    ],
    'settings' => [
        'signature_name' => 'Managing Director',
        'signature_title' => 'Authorized Director'
    ]
];

// Add items data for individual item boxes (if any)
foreach ($items as $index => $item) {
    $data["item_" . ($index + 1)] = $item;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Invoice - <?php echo $invoice['invoice_no']; ?></title>
    <style>
        @media print {
            .no-print { display: none; }
            body { margin: 0; padding: 0; background: white; }
        }
        
        body {
            font-family: 'Arial', sans-serif;
            background: #e0e0e0;
            padding: 20px;
            margin: 0;
        }
        
        .invoice-canvas {
            position: relative;
            width: 210mm;
            height: 297mm;
            margin: 0 auto;
            background: white;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            page-break-after: avoid;
        }
        
        .box {
            position: absolute;
            overflow: visible;
            font-size: 10px;
            padding: 4px;
            box-sizing: border-box;
        }
        
        .box-content {
            width: 100%;
            height: 100%;
            line-height: 1.3;
        }
        
        .items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
        }
        
        .items-table th {
            border: 1px solid #000;
            padding: 6px 4px;
            background: #f0f0f0;
            font-weight: bold;
            text-align: center;
        }
        
        .items-table td {
            border: 1px solid #ddd;
            padding: 5px 4px;
            vertical-align: top;
        }
        
        .items-table .description-cell {
            text-align: left;
        }
        
        .items-table .qty-cell,
        .items-table .price-cell,
        .items-table .discount-cell,
        .items-table .amount-cell {
            text-align: right;
        }
        
        <?php foreach ($boxes as $box): ?>
        .box-<?php echo $box['box_number']; ?> {
            left: <?php echo $box['position_x']; ?>mm;
            top: <?php echo $box['position_y']; ?>mm;
            width: <?php echo $box['width']; ?>mm;
            height: <?php echo $box['height']; ?>mm;
        }
        <?php endforeach; ?>
        
        .no-print {
            text-align: center;
            margin-top: 20px;
            padding: 15px;
            background: #f0f0f0;
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
        }
        
        .btn-print, .btn-back {
            padding: 10px 24px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            margin: 0 8px;
        }
        
        .btn-print {
            background: #667eea;
            color: white;
        }
        
        .btn-back {
            background: #6c757d;
            color: white;
            text-decoration: none;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="invoice-canvas">
        <?php foreach ($boxes as $box): ?>
            <?php if ($box['data_source'] === 'items_table'): ?>
                <!-- Dynamic Items Table Box -->
                <?php
                // Calculate dynamic height based on number of items
                $row_count = count($items);
                $row_height = 6; // mm per row
                $header_height = 8; // mm for header
                $total_height = $header_height + ($row_count * $row_height);
                $height = min(max($total_height, 30), 180); // Min 30mm, Max 180mm
                ?>
                <div class="box box-<?php echo $box['box_number']; ?>" 
                     style="position: absolute; 
                            left: <?php echo $box['position_x']; ?>mm; 
                            top: <?php echo $box['position_y']; ?>mm; 
                            width: <?php echo $box['width']; ?>mm; 
                            height: <?php echo $height; ?>mm; 
                            overflow: visible;">
                    <div class="box-content">
                        <table class="items-table">
                            <thead>
                                 <tr>
                                    <th style="width: 45%;">Description</th>
                                    <th style="width: 12%;">Qty</th>
                                    <th style="width: 18%;">Unit Price</th>
                                    <th style="width: 10%;">Disc %</th>
                                    <th style="width: 15%;">Amount</th>
                                 </tr>
                            </thead>
                            <tbody>
                                <?php if (count($items) > 0): ?>
                                    <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td class="description-cell"><?php echo nl2br(htmlspecialchars($item['description'])); ?></td>
                                        <td class="qty-cell"><?php echo $item['quantity']; ?></td>
                                        <td class="price-cell"><?php echo number_format($item['unit_price'], 2); ?></td>
                                        <td class="discount-cell">0%</td>
                                        <td class="amount-cell"><?php echo number_format($item['total_price'], 2); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center;">No items</td>
                                    </tr>
                                <?php endif; ?>
                                
                                <!-- Add empty rows to fill space (optional) -->
                                <?php 
                                $empty_rows = max(0, 8 - count($items));
                                for ($i = 0; $i < $empty_rows; $i++): 
                                ?>
                                <tr>
                                    <td>&nbsp;</td>
                                    <td>&nbsp;</td>
                                    <td>&nbsp;</td>
                                    <td>&nbsp;</td>
                                    <td>&nbsp;</td>
                                </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
            <?php else: ?>
                <!-- Normal Box -->
                <div class="box box-<?php echo $box['box_number']; ?>">
                    <div class="box-content">
                        <?php
                        $fields = explode(',', $box['data_fields']);
                        $source = $box['data_source'];
                        
                        if ($source == 'static') {
                            echo nl2br(htmlspecialchars($box['data_fields']));
                        } 
                        // ========== ADD PO DATA SOURCE ==========
                        elseif ($source == 'po' && isset($data['po'])) {
                            foreach ($fields as $field) {
                                $field = trim($field);
                                $value = $data['po'][$field] ?? '';
                                if (!empty($value)) {
                                    if ($field === 'items_array' && is_array($value)) {
                                        echo '<div><strong>PO Items:</strong></div>';
                                        foreach ($value as $item) {
                                            echo '<div>- ' . htmlspecialchars($item['description']) . ': ' . $item['quantity'] . ' x ' . number_format($item['unit_price'], 2) . '</div>';
                                        }
                                    } else {
                                        echo '<div>' . htmlspecialchars($value) . '</div>';
                                    }
                                }
                            }
                        }
                        // ========== END PO DATA SOURCE ==========
                        elseif (isset($data[$source])) {
                            foreach ($fields as $field) {
                                $field = trim($field);
                                $value = $data[$source][$field] ?? '';
                                if (!empty($value)) {
                                    echo '<div>' . htmlspecialchars($value) . '</div>';
                                }
                            }
                        }
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
    
    <div class="no-print">
        <button class="btn-print" onclick="window.print()">🖨️ Print Invoice</button>
        <a href="invoice-create.html" class="btn-back">← Back to Create</a>
        <a href="invoices.html" class="btn-back">→ View All Invoices</a>
    </div>
</body>
</html>
<?php $conn->close(); ?>