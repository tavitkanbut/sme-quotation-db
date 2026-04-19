<?php
require_once 'includes/config.php';

// รับค่าจาก URL
$customerName = $_GET['customerName'] ?? '';
$customerAddress = $_GET['customerAddress'] ?? '';
$customerTaxId = $_GET['customerTaxId'] ?? '';
$customerPhone = $_GET['customerPhone'] ?? '';
$attn = $_GET['attn'] ?? '';
$creditTerm = $_GET['creditTerm'] ?? '';
$salesPerson = $_GET['salesPerson'] ?? '';
$poNo = $_GET['poNo'] ?? '';
$quotationDate = $_GET['quotationDate'] ?? date('d/m/Y');
$items = json_decode($_GET['items'] ?? '[]', true);
$total = $_GET['total'] ?? '0';
$total = floatval(str_replace(',', '', $total));
$images = json_decode($_GET['images'] ?? '[]', true);
$commercial_conditions = $_GET['commercial_conditions'] ?? '';
$tax_option = $_GET['tax_option'] ?? 'Exclude any Tax';
$terms = $_GET['terms'] ?? '';
$delivery = $_GET['delivery'] ?? '';
$validity = $_GET['validity'] ?? '';
$cancellation = $_GET['cancellation'] ?? '';
$warranty = $_GET['warranty'] ?? '';
$message = $_GET['message'] ?? '';
$yours_sincerely = $_GET['yours_sincerely'] ?? '';
$additional_notes = $_GET['additional_notes'] ?? '';

// สร้างเลข Quotation ชั่วคราว
$quotation_no = 'SPECIAL_' . date('Ymd') . '_' . rand(100, 999);

// ฟังก์ชันจัดรูปแบบตัวเลข
function formatNumber($num) {
    return number_format(floatval($num), 2);
}

// ฟังก์ชันตัด HTML
function escapeHtml($str) {
    return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Quotation Special Preview</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #e0e0e0;
            padding: 20px;
        }
        .no-print {
            text-align: center;
            margin-bottom: 20px;
            position: sticky;
            top: 20px;
            z-index: 100;
        }
        .print-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            margin: 0 10px;
        }
        .close-btn { background: #666; }
        
        .quotation-container {
            max-width: 1100px;
            margin: 0 auto;
            background: white;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
        }
        .quotation {
            padding: 30px;
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #667eea;
        }
        .logo-area img {
            max-height: 60px;
            max-width: 120px;
        }
        .company-info {
            text-align: right;
        }
        .company-name {
            font-size: 20px;
            font-weight: bold;
            color: #667eea;
        }
        .company-address {
            font-size: 9px;
            color: #666;
        }
        .customer-row {
            display: flex;
            justify-content: space-between;
            margin: 15px 0 10px 0;
        }
        .customer-left {
            text-align: left;
            font-size: 11px;
            line-height: 1.5;
        }
        .customer-right {
            text-align: right;
            font-size: 11px;
            line-height: 1.5;
        }
        .divider {
            border-bottom: 1px solid #ccc;
            margin: 10px 0;
        }
        .attention {
            font-size: 11px;
            margin: 10px 0;
            font-weight: bold;
        }
        .images-container {
            margin: 20px 0;
            text-align: center;
        }
        .image-item {
            margin-bottom: 20px;
        }
        .image-item img {
            max-width: 70%;
            max-height: 400px;
            object-fit: contain;
        }
        .commercial-title {
            font-size: 14px;
            font-weight: bold;
            margin: 15px 0 8px 0;
        }
        .commercial-text {
            font-size: 11px;
            line-height: 1.5;
            margin-bottom: 10px;
        }
        .price-row {
            display: flex;
            gap: 30px;
            margin: 10px 0;
            font-size: 11px;
        }
        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
            font-size: 10px;
        }
        .items-table th, .items-table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        .items-table th {
            background: #f8f9fc;
            font-weight: bold;
        }
        .items-table td:nth-child(3),
        .items-table td:nth-child(4),
        .items-table td:nth-child(5) {
            text-align: right;
        }
        .terms-section {
            margin: 15px 0;
            font-size: 10px;
            line-height: 1.5;
        }
        .terms-label {
            font-weight: bold;
            display: inline-block;
            width: 100px;
        }
        .message {
            margin: 15px 0;
            font-size: 10px;
            font-style: italic;
        }
        .signature-area {
            margin: 20px 0;
        }
        .signature-img {
            max-height: 60px;
            margin-top: 5px;
        }
        .footer {
            margin-top: 30px;
            font-size: 9px;
            color: #999;
            text-align: center;
            border-top: 1px solid #eee;
            padding-top: 10px;
        }
        
        @media print {
            body { background: white; padding: 0; }
            .no-print { display: none; }
            .quotation { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button onclick="window.print()" class="print-btn">🖨️ Print / Save as PDF</button>
        <button onclick="window.close()" class="print-btn close-btn">❌ Close</button>
    </div>
    
    <div class="quotation-container">
        <div class="quotation">
            <!-- Header -->
            <div class="header">
                <div class="logo-area">
                    <img src="uploads/logo.png" style="max-height: 60px;" onerror="this.parentElement.innerHTML='🚗'">
                </div>
                <div class="company-info">
                    <div class="company-name">SCS Co.,ltd</div>
                    <div class="company-address">
                        Head Office : 666/8989 Pahonyotin 89, Kuhgoh Lamtookka, Patumtani 12130, Thailand<br>
                        Tel: 088 6781231, 02 567899 | Tax ID : 0134567810998
                    </div>
                </div>
            </div>
            
            <!-- Customer Info -->
            <div class="customer-row">
                <div class="customer-left">
                    To: <?php echo escapeHtml($customerName); ?><br>
                    <?php echo nl2br(escapeHtml($customerAddress)); ?>
                </div>
                <div class="customer-right">
                    Date: <?php echo escapeHtml($quotationDate); ?><br>
                    Quote No: <?php echo $quotation_no; ?>
                </div>
            </div>
            
            <div class="divider"></div>
            
            <div class="attention">Attention: <?php echo escapeHtml($attn); ?></div>
            
            <div class="divider"></div>
            
            <!-- Images -->
            <?php if (!empty($images)): ?>
            <div class="images-container">
                <?php foreach ($images as $img): ?>
                <div class="image-item" style="margin-bottom:20px; text-align:center;">
                    <img src="<?php echo $img; ?>?t=<?php echo time(); ?>" style="max-width:70%; max-height:400px; object-fit:contain; border:1px solid #ddd; border-radius:8px;">
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <!-- Commercial Conditions -->
            <div class="commercial-title">COMMERCIAL CONDITIONS</div>
            <div class="commercial-text"><?php echo nl2br(escapeHtml($commercial_conditions)); ?></div>
            
            <!-- THB Total -->
            <div class="price-row">
                <span><strong>THB <?php echo number_format($total, 2); ?></strong></span>
                <span><?php echo escapeHtml($tax_option); ?></span>
            </div>
            
            <!-- Items Table -->
            <?php if (!empty($items)): ?>
            <table class="items-table">
                <thead>
                    <tr><th>#</th><th>Description</th><th>Qty</th><th>Unit Price</th><th>Total</th></tr>
                </thead>
                <tbody>
                    <?php $idx = 1; foreach ($items as $item): ?>
                    <tr>
                        <td><?php echo $idx++; ?></td>
                        <td><?php echo escapeHtml($item['description']); ?></td>
                        <td><?php echo $item['quantity']; ?></td>
                        <td><?php echo formatNumber($item['unit_price']); ?></td>
                        <td><?php echo formatNumber($item['quantity'] * $item['unit_price']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <tr class="total-row">
                        <td colspan="4" style="text-align:right"><strong>Total:</strong></td>
                        <td><strong><?php echo number_format($total, 2); ?></strong></td>
                    </tr>
                </tbody>
            </table>
            <?php endif; ?>
            
            <!-- Terms -->
            <div class="terms-section">
                <div><span class="terms-label">TERMS:</span> <?php echo escapeHtml($terms); ?></div>
                <div><span class="terms-label">DELIVERY:</span> <?php echo escapeHtml($delivery); ?></div>
                <div><span class="terms-label">VALIDITY:</span> <?php echo escapeHtml($validity); ?></div>
                <div><span class="terms-label">CANCELLATION:</span></div>
                <div style="margin-left: 100px;"><?php echo nl2br(escapeHtml($cancellation)); ?></div>
                <div><span class="terms-label">WARRANTY:</span> <?php echo escapeHtml($warranty); ?></div>
            </div>
            
            <!-- Message -->
            <div class="message"><?php echo nl2br(escapeHtml($message)); ?></div>
            <div class="message"><?php echo escapeHtml($yours_sincerely); ?></div>
            
            <!-- Signature -->
            <div class="signature-area">
                <div>Signature:</div>
                <img src="uploads/signature.png" class="signature-img" onerror="this.style.display='none'">
            </div>
            
            <?php if (!empty($additional_notes)): ?>
            <div><strong>Additional Notes:</strong><br><?php echo nl2br(escapeHtml($additional_notes)); ?></div>
            <?php endif; ?>
            
            <div class="footer">For Customer</div>
        </div>
    </div>
</body>
</html>