<?php
require_once 'includes/config.php';

$conn = getConnection();
$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit;
}

$template_id = $data['template_id'];
$boxes = $data['boxes'];

// Delete existing boxes
$conn->query("DELETE FROM invoice_template_boxes WHERE template_id = $template_id");

// Insert new boxes
$stmt = $conn->prepare("INSERT INTO invoice_template_boxes (template_id, box_number, box_name, position_x, position_y, width, height, data_source, data_fields) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");

foreach ($boxes as $box) {
    $stmt->bind_param("iisddddss", 
        $template_id,
        $box['box_number'],
        $box['box_name'],
        $box['position_x'],
        $box['position_y'],
        $box['width'],
        $box['height'],
        $box['data_source'],
        $box['data_fields']
    );
    $stmt->execute();
}

echo json_encode(['success' => true]);
$conn->close();
?>