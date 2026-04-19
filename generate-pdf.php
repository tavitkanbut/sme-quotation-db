<?php
require_once 'includes/config.php';

$inquiry_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$is_preview = isset($_GET['preview']) && $_GET['preview'] == 'true';

if (!$inquiry_id) {
    die('No inquiry selected');
}

$conn = getConnection();

// Get inquiry data
$stmt = $conn->prepare("SELECT * FROM inquiries WHERE id = ?");
$stmt->bind_param("i", $inquiry_id);
$stmt->execute();
$inquiry = $stmt->get_result()->fetch_assoc();

if (!$inquiry) {
    die('Inquiry not found');
}

// Get company settings from database
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Debug signature - remove after testing
error_log("Signature path: " . ($signature_image ?? 'NOT SET'));

// DEBUG: Check if logo is loaded
echo "<!-- DEBUG: company_logo = " . ($settings['company_logo'] ?? 'NOT SET') . " -->\n";
echo "<!-- DEBUG: file_exists = " . (file_exists($settings['company_logo'] ?? '') ? 'YES' : 'NO') . " -->\n";

// Company info from settings
$company_name = $settings['company_name'] ?? 'SCCo.,ltd';
$company_address = $settings['company_address'] ?? 'Head Office : 666/8989 Pahonyotin 89, Kughod Lamtookka, Patumtani 12130, Thailand';
$company_phone = $settings['company_phone'] ?? '088 6781231, 02 567899';
$company_tax_id = $settings['company_tax_id'] ?? '0134567810998';
$company_logo = $settings['company_logo'] ?? '';
// Get company settings from database
$settings = [];
$result = $conn->query("SELECT setting_key, setting_value FROM settings");
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Company info from settings
$company_name = $settings['company_name'] ?? 'SCCo.,ltd';
$company_address = $settings['company_address'] ?? 'Head Office : 666/8989 Pahonyotin 89...';
$company_phone = $settings['company_phone'] ?? '088 6781231, 02 567899';
$company_tax_id = $settings['company_tax_id'] ?? '0134567810998';
$company_logo = $settings['company_logo'] ?? '';

// MANUAL TEST - FORCE THE SIGNATURE PATH
$signature_image = 'uploads/signature_1774524057.png';  // ← ADD THIS LINE FOR TESTING

// Default values from settings
$default_currency = $settings['default_currency'] ?? 'THB';
$default_valid_days = $settings['default_valid_days'] ?? '30';
$default_lead_time = $settings['default_lead_time'] ?? '10 weeks after receipt of purchase order';
$default_payment_terms = $settings['default_payment_terms'] ?? '50% down payment and 50% before delivery';
$default_credit_term = $settings['default_credit_term'] ?? '60 days';
$signature_name = $settings['signature_authorized_name'] ?? 'Managing Director';
$signature_title = $settings['signature_authorized_title'] ?? 'Authorized Director';

// Get items
$stmt = $conn->prepare("SELECT * FROM inquiry_items WHERE inquiry_id = ?");
$stmt->bind_param("i", $inquiry_id);
$stmt->execute();
$items_result = $stmt->get_result();

$items = [];
$subtotal = 0;
while ($item = $items_result->fetch_assoc()) {
    $items[] = $item;
    $subtotal += $item['total_price'];
}

$vat = $subtotal * 0.07;
$total = $subtotal + $vat;

// Parse notes for additional info
$additional = [];
if ($inquiry['notes']) {
    $additional = json_decode($inquiry['notes'], true);
    if (!is_array($additional)) {
        $additional = [];
    }
}

// Get currency and exchange rate
$currency = $additional['currency'] ?? $inquiry['currency'] ?? 'THB';
$exchange_rate = $additional['exchange_rate'] ?? $inquiry['exchange_rate'] ?? 1.0000;

// Currency symbol function
function getCurrencySymbol($currency) {
    $symbols = [
        'THB' => '฿',
        'USD' => '$',
        'EUR' => '€',
        'CNY' => '¥',
        'JPY' => '¥',
        'GBP' => '£'
    ];
    return $symbols[$currency] ?? '฿';
}

$currency_symbol = getCurrencySymbol($currency);

// Thai Baht function
function bahtText($amount) {
    $baht = floor($amount);
    $satang = round(($amount - $baht) * 100);
    
    function numberToThaiText($num) {
        $units = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine'];
        $teens = ['Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
        $tens = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
        
        if ($num < 10) return $units[$num];
        if ($num < 20) return $teens[$num - 10];
        if ($num < 100) return $tens[floor($num / 10)] . ($num % 10 ? ' ' . $units[$num % 10] : '');
        if ($num < 1000) return $units[floor($num / 100)] . ' Hundred' . ($num % 100 ? ' ' . numberToThaiText($num % 100) : '');
        if ($num < 1000000) return numberToThaiText(floor($num / 1000)) . ' Thousand' . ($num % 1000 ? ' ' . numberToThaiText($num % 1000) : '');
        return numberToThaiText(floor($num / 1000000)) . ' Million' . ($num % 1000000 ? ' ' . numberToThaiText($num % 1000000) : '');
    }
    
    $bahtText = numberToThaiText($baht) . 'Baht';
    if ($satang > 0) {
        $bahtText .= ' ' . numberToThaiText($satang) . 'Satang';
    } else {
        $bahtText .= ' Only';
    }
    return $bahtText;
}

// Prepare data
$quotation_no = $inquiry['quotation_no'] ?? ('Q' . date('md') . date('y') . 'F');
$customer_name = $inquiry['customer_name'] ?? 'ABC CO., LTD.';
$customer_address = $additional['customer_address'] ?? 'Head Office : 8/8 Moo 8, Tambol Klong Tueng, Amphur Klongluang, Pathumthani Province 12120';
$customer_tax = $additional['customer_tax'] ?? '0115542883888';
$customer_phone = $additional['customer_phone'] ?? '(662)-888-8888';
$attn = $additional['attn'] ?? 'Mr ABC';
$po_no = $additional['po_number'] ?? '';
$credit_term = $additional['credit_term'] ?? '60 days';
$sales_person = $additional['sales_person'] ?? 'Mr Sale';
$delivery_time = $additional['lead_time'] ?? '10 weeks after receipt of purchase order';
$valid_days = $additional['valid_days'] ?? '60';
$payment_terms = $additional['payment_terms'] ?? '50% down payment and 50% before delivery.';

// Generate items table rows
$items_rows = '';
$item_num = 1;
foreach ($items as $item) {
    $items_rows .= '<tr>';
    $items_rows .= '<td style="border:1px solid #000; padding:8px; text-align:center;">' . $item_num++ . '</td>';
    $items_rows .= '<td style="border:1px solid #000; padding:8px;">' . nl2br(htmlspecialchars($item['description'])) . '</td>';
    $items_rows .= '<td style="border:1px solid #000; padding:8px; text-align:center;">' . $item['quantity'] . '</td>';
    $items_rows .= '<td style="border:1px solid #000; padding:8px; text-align:right;">' . number_format($item['unit_price'], 2) . ' ' . $currency_symbol . '</td>';
    $items_rows .= '<td style="border:1px solid #000; padding:8px; text-align:right;">' . number_format($item['total_price'], 2) . ' ' . $currency_symbol . '</td>';
    $items_rows .= '</tr>';
}

// Set headers for non-preview
if (!$is_preview) {
    header('Content-Type: text/html; charset=utf-8');
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Quotation - <?php echo $quotation_no; ?></title>
    <style>
        /* A4 Portrait Size */
        @media print {
            body {
                margin: 0;
                padding: 0;
                background: white;
            }
            
            .quotation-box {
                width: 210mm;
                min-height: 297mm;
                margin: 0 auto;
                padding: 15mm;
                box-shadow: none;
                background: white;
            }
            
            .no-print {
                display: none;
            }
        }

        /* Screen preview styling */
        @media screen {
            .quotation-box {
                max-width: 210mm;
                margin: 0 auto;
                background: white;
                padding: 15mm;
                box-shadow: 0 0 20px rgba(0,0,0,0.1);
            }
        }

        /* Base styles for both screen and print */
        .quotation-box {
            width: 100%;
            box-sizing: border-box;
            font-family: Arial, sans-serif;
            font-size: 11px;
        }

        @media print {
            .no-print { display: none; }
            body { margin: 0; padding: 0; background: white; }
            .quotation-box { box-shadow: none; padding: 20px; }
        }
        
        body {
            font-family: 'Arial', 'Tahoma', sans-serif;
            background: #e0e0e0;
            padding: 20px;
            margin: 0;
        }

        @media print {
            body {
                background: white;
                padding: 0;
            }
        }
        
        .quotation-box {
            max-width: 1100px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            box-shadow: <?php echo $is_preview ? '0 2px 10px rgba(0,0,0,0.1)' : '0 0 20px rgba(0,0,0,0.1)'; ?>;
        }
        
        /* Company Header */
        .company-header {
            text-align: center;
            border-bottom: 2px solid #000;
            padding-bottom: 12px;
            margin-bottom: 20px;
        }
        
        .company-name {
            font-size: 18px;
            font-weight: bold;
        }
        
        .company-address {
            font-size: 9px;
            color: #666;
            margin-top: 5px;
        }
        
        /* QUOTATION Title */
        .quotation-title {
            text-align: right;
            font-size: 22px;
            font-weight: bold;
            margin: 15px 0;
        }
        
        /* Customer Box */
        .customer-box {
            border: 1px solid #000;
            padding: 12px;
            margin: 15px 0;
            font-size: 10px;
            line-height: 1.4;
            background: #fafafa;
        }
        
        /* Info Table */
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 10px;
        }
        
        .info-table td {
            border: 1px solid #ccc;
            padding: 6px 8px;
        }
        
        .info-table td:first-child {
            background: #f5f5f5;
            font-weight: bold;
        }
        
        /* Items Table */
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            font-size: 10px;
        }
        
        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 8px;
            vertical-align: top;
        }
        
        .items-table th {
            background: #f0f0f0;
            text-align: center;
            font-weight: bold;
        }
        
        /* Terms Section */
        .terms-section {
            margin: 15px 0;
            font-size: 10px;
            line-height: 1.4;
        }
        
        /* Totals Table */
        .totals-table {
            width: 280px;
            margin-left: auto;
            border-collapse: collapse;
            margin-top: 15px;
            font-size: 10px;
        }
        
        .totals-table td {
            padding: 5px 8px;
            border: 1px solid #ccc;
        }
        
        .totals-table td:first-child {
            font-weight: bold;
        }
        
        .totals-table td:last-child {
            text-align: right;
        }
        
        .grand-total td {
            border-top: 2px solid #000;
            font-weight: bold;
        }
        
        .amount-words {
            margin-top: 15px;
            padding: 8px 12px;
            background: #f9f9f9;
            font-weight: bold;
            font-size: 10px;
            border-left: 3px solid #667eea;
        }
        
        /* Signature Section */
        .signature-section {
            display: flex;
            justify-content: space-between;
            margin-top: 50px;
        }
        
        <!-- Right Side - Company with Signature Image -->
        <div class="signature-box" style="text-align: center; width: 250px;">
            <?php 
            if (!empty($signature_image) && file_exists($signature_image)): 
            ?>
                <img src="<?php echo htmlspecialchars($signature_image); ?>" alt="Signature" style="max-height: 80px; margin-bottom: 10px;">
            <?php else: ?>
                <div class="signature-line" style="margin-top: 40px; border-top: 1px solid #000; width: 200px; margin-left: auto; margin-right: auto;"></div>
            <?php endif; ?>
            <div class="signature-label">for <?php echo htmlspecialchars($company_name); ?></div>
            <div class="signature-label" style="margin-top:15px"><?php echo htmlspecialchars($signature_name); ?></div>
            <div class="signature-label">(<?php echo htmlspecialchars($signature_title); ?>)</div>
            <div class="signature-label">Date</div>
        </div>

        .signature-box {
            text-align: center;
            width: 250px;
        }
        
        .signature-line {
            margin-top: 40px;
            border-top: 1px solid #000;
            width: 200px;
            margin-left: auto;
            margin-right: auto;
        }
        
        .signature-label {
            font-size: 9px;
            margin-top: 5px;
        }
        
        .no-print {
            text-align: center;
            margin-top: 20px;
            padding: 15px;
            background: #f0f0f0;
            <?php if (!$is_preview): ?>position: fixed; bottom: 0; left: 0; right: 0;<?php endif; ?>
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
        
        <?php if ($is_preview): ?>
        .preview-note {
            text-align: center;
            padding: 10px;
            background: #fff3cd;
            border: 1px solid #ffc107;
            margin-bottom: 20px;
            font-size: 12px;
        }
        <?php endif; ?>
    </style>
</head>
<body>
<div class="quotation-box">
    <?php if ($is_preview): ?>
    <div class="preview-note">
        <i class="fas fa-eye"></i> PREVIEW MODE - Click "Generate PDF" button to save/print
    </div>
    <?php endif; ?>
    
    <!-- Company Header -->
    <div class="company-header" style="display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #000; padding-bottom: 15px; margin-bottom: 20px;">
        <div class="company-info" style="text-align: left;">
            <div class="company-name" style="font-size: 18px; font-weight: bold;"><?php echo htmlspecialchars($company_name); ?></div>
            <div class="company-address" style="font-size: 9px; color: #666; margin-top: 5px;">
                <?php echo nl2br(htmlspecialchars($company_address)); ?><br>
                Tel: <?php echo htmlspecialchars($company_phone); ?> | Tax ID: <?php echo htmlspecialchars($company_tax_id); ?>
            </div>
        </div>
        <div class="logo-area" style="text-align: right;">
            <?php if (!empty($company_logo) && file_exists($company_logo)): ?>
                <img src="<?php echo htmlspecialchars($company_logo); ?>" alt="Logo" style="max-height: 60px; max-width: 150px;">
            <?php else: ?>
                <i class="fas fa-microchip" style="font-size: 48px; color: #667eea;"></i>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- QUOTATION Title -->
    <div class="quotation-title">QUOTATION</div>
    
    <!-- Customer Box -->
    <div class="customer-box">
        <strong>Customer :</strong> <?php echo htmlspecialchars($customer_name); ?><br>
        <strong>Address :</strong> <?php echo htmlspecialchars($customer_address); ?><br>
        <strong>Tax ID :</strong> <?php echo htmlspecialchars($customer_tax); ?> &nbsp;&nbsp; <strong>Phone :</strong> <?php echo htmlspecialchars($customer_phone); ?>
    </div>
    
    <!-- Info Table -->
    <table class="info-table">
        <tr>
            <td width="90">Date</td>
            <td width="120"><?php echo date('m/d/Y'); ?></td>
            <td width="80">Attn:</td>
            <td width="120"><?php echo htmlspecialchars($attn); ?></td>
            <td width="80">PO No.</td>
            <td width="120"><?php echo htmlspecialchars($po_no); ?></td>
            <td width="90">Credit Term</td>
            <td><?php echo htmlspecialchars($credit_term); ?></td>
        </tr>
        <tr>
            <td>Quotation No.</td>
            <td><?php echo htmlspecialchars($quotation_no); ?></td>
            <td>Sales</td>
            <td><?php echo htmlspecialchars($sales_person); ?></td>
            <td colspan="4"></td>
        </tr>
    </table>
    
    <!-- Items Table -->
    <table class="items-table">
        <thead>
            <tr>
                <th width="40">Item</th>
                <th>Description</th>
                <th width="90">Quantity SET</th>
                <th width="100">Unit Price (Baht)</th>
                <th width="100">Amount (Baht)</th>
            </tr>
        </thead>
        <tbody>
            <?php echo $items_rows; ?>
        </tbody>
    </table>
    
    <!-- Delivery & Terms -->
    <div class="terms-section">
        <strong>Delivery :</strong> <?php echo htmlspecialchars($delivery_time); ?><br>
        <strong>Pricing is valid for <?php echo $valid_days; ?> days</strong> TERMS: <?php echo htmlspecialchars($payment_terms); ?><br>
        <em>to be reconfirmed when placing order</em>
    </div>
    
    <!-- Totals -->
    <table class="totals-table">
        <tr><td>Total</td><td style="text-align:right"><?php echo number_format($subtotal, 2); ?> <?php echo $currency_symbol; ?></td></tr>
        <tr><td>Discount</td><td style="text-align:right">0.00 <?php echo $currency_symbol; ?></td></tr>
        <tr><td>Grand Total</td><td style="text-align:right"><?php echo number_format($subtotal, 2); ?> <?php echo $currency_symbol; ?></td></tr>
        <tr><td>Vat 7%</td><td style="text-align:right"><?php echo number_format($vat, 2); ?> <?php echo $currency_symbol; ?></td></tr>
        <tr class="grand-total"><td><strong>Net Price</strong></td><td style="text-align:right"><strong><?php echo number_format($total, 2); ?> <?php echo $currency_symbol; ?></strong></td></tr>
    </table>
 
    <!-- Exchange Rate Note -->
    <?php if ($currency != 'THB'): ?>
    <div style="font-size: 9px; color: #666; margin-top: 10px; text-align: right;">
        Exchange Rate: 1 <?php echo $currency; ?> = <?php echo number_format($exchange_rate, 4); ?> THB
    </div>
    <?php endif; ?>

    <!-- Amount in Words -->
    <div class="amount-words">
        <?php echo bahtText($total); ?> (<?php echo $currency_symbol; ?>)
        <?php if ($currency != 'THB'): ?>
        <br><small>Approx. <?php echo number_format($total * $exchange_rate, 2); ?> THB</small>
        <?php endif; ?>
    </div>
    
    <!-- Signature Section -->
    <div class="signature-section" style="display: flex; justify-content: space-between; margin-top: 50px;">
        <!-- Left Side - Customer Signature -->
        <div class="signature-box" style="text-align: center; width: 250px;">
            <div class="signature-line" style="margin-top: 40px; border-top: 1px solid #000; width: 200px; margin-left: auto; margin-right: auto;"></div>
            <div class="signature-label">for Customer</div>
            <div class="signature-label">Confirm the order by this quotation.</div>
            <div class="signature-label" style="margin-top:15px">Signature</div>
            <div class="signature-label">(Buyer)</div>
            <div class="signature-label">Date</div>
        </div>
        
        <!-- Right Side - Company Signature with Image -->
        <div class="signature-box" style="text-align: center; width: 250px;">
            <?php if (!empty($signature_image) && file_exists($signature_image)): ?>
                <img src="<?php echo htmlspecialchars($signature_image); ?>" alt="Signature" style="max-height: 80px; margin-bottom: 10px;">
            <?php else: ?>
                <div class="signature-line" style="margin-top: 40px; border-top: 1px solid #000; width: 200px; margin-left: auto; margin-right: auto;"></div>
            <?php endif; ?>
            <div class="signature-label">for <?php echo htmlspecialchars($company_name); ?></div>
            <div class="signature-label" style="margin-top:15px"><?php echo htmlspecialchars($signature_name); ?></div>
            <div class="signature-label">(<?php echo htmlspecialchars($signature_title); ?>)</div>
            <div class="signature-label">Date</div>
        </div>
    </div>
</div>

<?php if (!$is_preview): ?>
<div class="no-print">
    <button class="btn-print" onclick="window.print()">🖨️ Save as PDF / Print</button>
    <a href="quotation-generate.html" class="btn-back">← Back to Generator</a>
</div>
<?php endif; ?>

</body>
</html>
<?php $conn->close(); ?>