<?php
require_once 'includes/config.php';

$data = json_decode(file_get_contents('php://input'), true);
$template_id = $data['id'] ?? 0;

if (!$template_id) {
    echo json_encode(['success' => false, 'message' => 'No template ID']);
    exit;
}

$conn = getConnection();

// Get original template
$stmt = $conn->prepare("SELECT * FROM invoice_templates WHERE id = ?");
$stmt->bind_param("i", $template_id);
$stmt->execute();
$template = $stmt->get_result()->fetch_assoc();

if (!$template) {
    echo json_encode(['success' => false, 'message' => 'Template not found']);
    exit;
}

// Insert new template
$new_name = $template['template_name'] . ' (Copy)';
$stmt = $conn->prepare("INSERT INTO invoice_templates (template_name, page_width, page_height, margin_top, margin_left, margin_right, margin_bottom) VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param("sdddddd", 
    $new_name,
    $template['page_width'],
    $template['page_height'],
    $template['margin_top'],
    $template['margin_left'],
    $template['margin_right'],
    $template['margin_bottom']
);
$stmt->execute();
$new_template_id = $conn->insert_id;

// Copy all boxes
$stmt = $conn->prepare("INSERT INTO invoice_template_boxes (template_id, box_number, box_name, position_x, position_y, width, height, data_source, data_fields, table_style, min_rows, row_height) 
                        SELECT ?, box_number, box_name, position_x, position_y, width, height, data_source, data_fields, table_style, min_rows, row_height 
                        FROM invoice_template_boxes WHERE template_id = ?");
$stmt->bind_param("ii", $new_template_id, $template_id);
$stmt->execute();

echo json_encode(['success' => true]);
$conn->close();
?>