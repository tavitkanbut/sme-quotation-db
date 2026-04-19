<?php
require_once 'includes/config.php';
require_once 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

$inquiry_id = isset($_GET['inquiry_id']) ? intval($_GET['inquiry_id']) : 0;

if (!$inquiry_id) {
    die('No inquiry selected');
}

$conn = getConnection();

// ดึงข้อมูล
$stmt = $conn->prepare("SELECT i.*, s.name as salesperson_name 
                        FROM inquiries i 
                        LEFT JOIN salespersons s ON i.salesperson_id = s.id 
                        WHERE i.id = ?");
$stmt->bind_param("i", $inquiry_id);
$stmt->execute();
$inquiry = $stmt->get_result()->fetch_assoc();

$po = null;
$po_stmt = $conn->prepare("SELECT * FROM po_tracking WHERE inquiry_id = ? ORDER BY created_at DESC LIMIT 1");
$po_stmt->bind_param("i", $inquiry_id);
$po_stmt->execute();
$po = $po_stmt->get_result()->fetch_assoc();

$items_stmt = $conn->prepare("SELECT * FROM inquiry_items WHERE inquiry_id = ?");
$items_stmt->bind_param("i", $inquiry_id);
$items_stmt->execute();
$items = $items_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$settings = [];
$set_result = $conn->query("SELECT setting_key, setting_value FROM settings");
while ($row = $set_result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$invoice_no = 'INV-' . date('Y-m-d') . '-' . rand(100, 999);

$total_amount = 0;
foreach ($items as $item) {
    $total_amount += $item['quantity'] * $item['unit_price'];
}
$vat = $total_amount * 0.07;
$grand_total = $total_amount + $vat;

// ฟังก์ชันแปลงตัวเลข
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

// โหลด Template
$template_file = 'invoice_template/Invoice_Template_Blank.xls';
if (!file_exists($template_file)) {
    die('Template file not found');
}

$spreadsheet = IOFactory::load($template_file);
$sheet = $spreadsheet->getActiveSheet();

// กำหนดข้อมูลตามตำแหน่ง
$sheet->setCellValue('B2', $inquiry['customer_company'] ?? $inquiry['customer_name']);
$sheet->setCellValue('C2', date('d/m/Y'));
$sheet->setCellValue('E2', $invoice_no);

// ที่อยู่บริษัท (แบ่งบรรทัด)
$company_address = $settings['company_address'] ?? '';
$address_lines = explode("\n", wordwrap($company_address, 50, "\n"));
$sheet->setCellValue('B3', $address_lines[0] ?? '');
$sheet->setCellValue('B4', $address_lines[1] ?? '');
$sheet->setCellValue('B5', $address_lines[2] ?? '');

$sheet->setCellValue('C3', $po['po_number'] ?? '-');
$sheet->setCellValue('E3', $inquiry['quotation_no'] ?? '-');
$sheet->setCellValue('C5', $inquiry['customer_name'] ?? '-');
$sheet->setCellValue('E5', $inquiry['salesperson_name'] ?? '-');

// รายการสินค้า (แถว 8-24 = 17 แถว)
$row = 8;
foreach ($items as $index => $item) {
    if ($row > 24) break; // ไม่เกิน 17 รายการ
    $sheet->setCellValue('A' . $row, $index + 1);
    $sheet->setCellValue('B' . $row, $item['description']);
    $sheet->setCellValue('C' . $row, $item['quantity']);
    $sheet->setCellValue('D' . $row, $item['unit_price']);
    $sheet->setCellValue('E' . $row, $item['quantity'] * $item['unit_price']);
    $row++;
}

// ยอดรวม (ตำแหน่งตายตัว)
$sheet->setCellValue('E26', $total_amount);
$sheet->setCellValue('E27', $vat);
$sheet->setCellValue('E29', $grand_total);
$sheet->setCellValue('B29', bahtText($grand_total));

// รูปแบบตัวเลข
$sheet->getStyle('E26:E29')->getNumberFormat()->setFormatCode('#,##0.00');
$sheet->getStyle('E8:E24')->getNumberFormat()->setFormatCode('#,##0.00');

// ส่งออกไฟล์
header('Content-Type: application/vnd.ms-excel');
header('Content-Disposition: attachment; filename="Invoice_' . $invoice_no . '.xls"');

$writer = IOFactory::createWriter($spreadsheet, 'Xls');
$writer->save('php://output');

$conn->close();
?>