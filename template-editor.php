<?php
require_once 'includes/config.php';

$conn = getConnection();

// Get existing template
$template_id = isset($_GET['id']) ? intval($_GET['id']) : 1;

// Get template info
$stmt = $conn->prepare("SELECT * FROM invoice_templates WHERE id = ?");
$stmt->bind_param("i", $template_id);
$stmt->execute();
$template = $stmt->get_result()->fetch_assoc();

if (!$template) {
    // Create default template if not exists
    $conn->query("INSERT INTO invoice_templates (template_name) VALUES ('Standard Invoice')");
    $template_id = $conn->insert_id;
    $template = ['id' => $template_id, 'template_name' => 'Standard Invoice', 'page_width' => 210, 'page_height' => 297];
}

// Get existing boxes
$boxes = [];
$stmt = $conn->prepare("SELECT * FROM invoice_template_boxes WHERE template_id = ? ORDER BY box_number");
$stmt->bind_param("i", $template_id);
$stmt->execute();
$result = $stmt->get_result();

// Debug - check how many boxes
$box_count = $result->num_rows;
echo "<!-- Debug: Found $box_count boxes for template ID $template_id -->\n";

while ($row = $result->fetch_assoc()) {
    $boxes[] = $row;
}

// Debug - output box numbers
echo "<!-- Debug: Box numbers: ";
foreach ($boxes as $b) {
    echo $b['box_number'] . ",";
}
echo " -->\n";

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice Template Editor</title>
    <link rel="stylesheet" href="css/style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            user-select: none;
        }
        
        body {
            background: #f0f0f0;
            font-family: 'Arial', sans-serif;
        }
        
        .editor-container {
            display: flex;
            gap: 20px;
            padding: 20px;
            max-width: 1400px;
            margin: 0 auto;
        }
        
        .canvas-area {
            flex: 2;
            background: #e0e0e0;
            padding: 20px;
            border-radius: 10px;
            overflow: auto;
        }
        
        .canvas {
            position: relative;
            width: <?php echo $template['page_width']; ?>mm;
            height: <?php echo $template['page_height']; ?>mm;
            background: white;
            margin: 0 auto;
            box-shadow: 0 0 20px rgba(0,0,0,0.2);
            cursor: crosshair;
        }
        
        .box {
            position: absolute;
            border: 2px dashed #667eea;
            background: rgba(102, 126, 234, 0.1);
            cursor: move;
            transition: all 0.1s ease;
        }
        
        .box:hover {
            background: rgba(102, 126, 234, 0.3);
            border: 2px solid #667eea;
        }
        
        .box.selected {
            background: rgba(102, 126, 234, 0.4);
            border: 3px solid #764ba2;
            z-index: 10;
        }
        
        .box-label {
            position: absolute;
            top: -20px;
            left: 0;
            background: #667eea;
            color: white;
            font-size: 9px;
            padding: 2px 5px;
            border-radius: 3px;
            white-space: nowrap;
        }
        
        .controls-panel {
            flex: 1;
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: fit-content;
            position: sticky;
            top: 20px;
        }
        
        .control-group {
            margin-bottom: 15px;
        }
        
        .control-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #555;
        }
        
        .control-group input, .control-group select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 5px;
        }
        
        .btn-save {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            width: 100%;
            font-size: 16px;
            margin-top: 10px;
        }
        
        .btn-save:hover {
            transform: translateY(-1px);
        }
        
        .data-source-badge {
            display: inline-block;
            background: #e0e0e0;
            padding: 2px 6px;
            border-radius: 10px;
            font-size: 9px;
            margin-top: 2px;
        }
        
        .resize-handle {
            position: absolute;
            bottom: 0;
            right: 0;
            width: 10px;
            height: 10px;
            background: #667eea;
            cursor: nw-resize;
        }
        
        @media print {
            .controls-panel, .canvas-area .no-print {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="editor-container">
        <!-- Canvas Area (Left Side) -->
        <div class="canvas-area">
            <div class="canvas" id="canvas"></div>
        </div>
        <!-- Controls Panel (Right Side) -->
        <div class="controls-panel">
            <h3><i class="fas fa-edit"></i> Box Settings</h3>
            <div id="boxControls">
                <p>Click on a box to edit its properties</p>
            </div>
            <button class="btn-save" onclick="saveTemplate()">
                <i class="fas fa-save"></i> Save Template
            </button>
            <button class="btn-save" style="background: #6c757d; margin-top: 10px;" onclick="resetTemplate()">
                <i class="fas fa-undo"></i> Reset to Default
            </button>
            <div style="display: flex; gap: 10px; margin-top: 10px;">
                <button class="btn-save" style="background: #28a745; flex: 1;" onclick="addNewBox()">
                    <i class="fas fa-plus"></i> Add Box
                </button>
                <button class="btn-save" style="background: #dc3545; flex: 1;" onclick="removeSelectedBox()">
                    <i class="fas fa-trash"></i> Remove Box
                </button>
                <button class="btn-save" style="background: #ff9800; flex: 1;" onclick="clearAllBoxes()">
                    <i class="fas fa-trash-alt"></i> Clear All Boxes
                </button>
            </div>
            <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #e0e0e0;">
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <a href="index.html" class="btn-save" style="background: #667eea; flex: 1; text-align: center; text-decoration: none;">
                        <i class="fas fa-home"></i> Dashboard
                    </a>
                    <a href="inquiries.html" class="btn-save" style="background: #6c757d; flex: 1; text-align: center; text-decoration: none;">
                        <i class="fas fa-envelope"></i> Inquiries
                    </a>
                    <a href="po-received.html" class="btn-save" style="background: #265074; flex: 1; text-align: center; text-decoration: none;">
                        <i class="fas fa-file-upload"></i> PO Received
                    </a>
                </div>
            </div>
        </div>
</div>

    <script>
        // Default boxes if none exist (updated with items table)
        const defaultBoxes = [
            { box_number: 1, box_name: 'Customer Name & Address', position_x: 10, position_y: 50, width: 120, height: 50, data_source: 'inquiry', data_fields: 'customer_name,customer_company,customer_address' },
            { box_number: 2, box_name: 'Invoice Details', position_x: 140, position_y: 50, width: 60, height: 30, data_source: 'invoice', data_fields: 'invoice_no,invoice_date' },
            { box_number: 3, box_name: 'PO & Inquiry Details', position_x: 140, position_y: 85, width: 60, height: 30, data_source: 'inquiry', data_fields: 'inquiry_no,po_number' },
            { box_number: 4, box_name: 'Items Table', position_x: 10, position_y: 120, width: 190, height: 150, data_source: 'items_table', data_fields: 'dynamic', table_style: 'standard', min_rows: 8, row_height: 6 },
            { box_number: 5, box_name: 'Subtotal', position_x: 150, position_y: 280, width: 85, height: 20, data_source: 'calculation', data_fields: 'subtotal' },
            { box_number: 6, box_name: 'Tax (7%)', position_x: 150, position_y: 305, width: 85, height: 20, data_source: 'calculation', data_fields: 'tax_amount' },
            { box_number: 7, box_name: 'Total Amount', position_x: 150, position_y: 330, width: 85, height: 25, data_source: 'calculation', data_fields: 'total_amount' },
            { box_number: 8, box_name: 'Company Signature', position_x: 10, position_y: 360, width: 80, height: 25, data_source: 'settings', data_fields: 'signature_name,signature_title' },
            { box_number: 9, box_name: 'Customer Signature', position_x: 120, position_y: 360, width: 80, height: 25, data_source: 'static', data_fields: 'Signature: _________________' },
            { box_number: 10, box_name: 'Date Stamp', position_x: 10, position_y: 390, width: 80, height: 15, data_source: 'static', data_fields: 'Date: _________________' },
            { box_number: 11, box_name: 'Notes', position_x: 10, position_y: 410, width: 200, height: 30, data_source: 'invoice', data_fields: 'notes' }
        ];
        
        // Load boxes from PHP
        const phpBoxes = <?php echo json_encode($boxes); ?>;
        
        // Initialize boxes
        let boxes = [];
        if (phpBoxes && phpBoxes.length > 0) {
            boxes = phpBoxes;
            console.log('Loaded', boxes.length, 'boxes from database');
        } else {
            boxes = defaultBoxes;
            console.log('Using default boxes');
        }
        
        let selectedBox = null;
        let dragStart = null;
        let isDragging = false;
        let dragBox = null;
        let dragStartX, dragStartY;
        let resizeBox = null;
        const canvas = document.getElementById('canvas');
        
        console.log('Boxes to render:', boxes);
        
        function renderCanvas() {
            if (!canvas) {
                console.error('Canvas element not found!');
                return;
            }
            canvas.innerHTML = '';
            boxes.forEach(box => {
                const div = document.createElement('div');
                div.className = 'box';
                if (selectedBox && selectedBox.box_number === box.box_number) {
                    div.classList.add('selected');
                }
                div.style.left = box.position_x + 'mm';
                div.style.top = box.position_y + 'mm';
                div.style.width = box.width + 'mm';
                div.style.height = box.height + 'mm';
                div.setAttribute('data-box', box.box_number);
                
                const label = document.createElement('div');
                label.className = 'box-label';
                label.textContent = `#${box.box_number}: ${box.box_name}`;
                div.appendChild(label);
                
                // Add data source badge
                const badge = document.createElement('div');
                badge.className = 'data-source-badge';
                badge.textContent = box.data_source;
                badge.style.position = 'absolute';
                badge.style.bottom = '2px';
                badge.style.right = '2px';
                div.appendChild(badge);
                
                // Add resize handle
                const resizeHandle = document.createElement('div');
                resizeHandle.className = 'resize-handle';
                div.appendChild(resizeHandle);
                
                div.addEventListener('mousedown', (e) => {
                    if (e.target === resizeHandle) {
                        startResize(e, box);
                    } else {
                        selectBox(box.box_number);
                        startDrag(e, box);
                    }
                    e.stopPropagation();
                });
                
                canvas.appendChild(div);
            });
            console.log('Rendered', boxes.length, 'boxes');
        }
        
        function startDrag(e, box) {
            dragBox = box;
            dragStartX = e.clientX - box.position_x;
            dragStartY = e.clientY - box.position_y;
            isDragging = true;
            
            document.addEventListener('mousemove', onDrag);
            document.addEventListener('mouseup', stopDrag);
        }
        
        function onDrag(e) {
            if (dragBox && isDragging) {
                const newX = Math.max(0, Math.min(210 - dragBox.width, e.clientX - dragStartX));
                const newY = Math.max(0, Math.min(297 - dragBox.height, e.clientY - dragStartY));
                dragBox.position_x = Math.round(newX);
                dragBox.position_y = Math.round(newY);
                renderCanvas();
                if (selectedBox && selectedBox.box_number === dragBox.box_number) {
                    selectBox(dragBox.box_number);
                }
            }
        }
        
        function stopDrag() {
            isDragging = false;
            dragBox = null;
            document.removeEventListener('mousemove', onDrag);
            document.removeEventListener('mouseup', stopDrag);
        }
        
        function startResize(e, box) {
            resizeBox = box;
            const startWidth = box.width;
            const startHeight = box.height;
            const startX = e.clientX;
            const startY = e.clientY;
            
            function onResize(ev) {
                if (resizeBox) {
                    const deltaX = ev.clientX - startX;
                    const deltaY = ev.clientY - startY;
                    resizeBox.width = Math.max(20, Math.min(210 - resizeBox.position_x, startWidth + deltaX));
                    resizeBox.height = Math.max(15, Math.min(297 - resizeBox.position_y, startHeight + deltaY));
                    renderCanvas();
                    if (selectedBox && selectedBox.box_number === resizeBox.box_number) {
                        selectBox(resizeBox.box_number);
                    }
                }
            }
            
            function stopResize() {
                resizeBox = null;
                document.removeEventListener('mousemove', onResize);
                document.removeEventListener('mouseup', stopResize);
            }
            
            document.addEventListener('mousemove', onResize);
            document.addEventListener('mouseup', stopResize);
            e.stopPropagation();
        }
        
        function selectBox(boxNumber) {
            selectedBox = boxes.find(b => b.box_number === boxNumber);
            renderCanvas();
            
            const controlsDiv = document.getElementById('boxControls');
            
            // Base controls for all boxes
            let controlsHtml = `
                <div class="control-group">
                    <label>Box #${selectedBox.box_number}: ${selectedBox.box_name}</label>
                </div>
                <div class="control-group">
                    <label>Position X (mm)</label>
                    <input type="number" id="posX" value="${selectedBox.position_x}" step="1" onchange="updateBox('position_x', this.value)">
                </div>
                <div class="control-group">
                    <label>Position Y (mm)</label>
                    <input type="number" id="posY" value="${selectedBox.position_y}" step="1" onchange="updateBox('position_y', this.value)">
                </div>
                <div class="control-group">
                    <label>Width (mm)</label>
                    <input type="number" id="boxWidth" value="${selectedBox.width}" step="1" onchange="updateBox('width', this.value)">
                </div>
                <div class="control-group">
                    <label>Height (mm)</label>
                    <input type="number" id="boxHeight" value="${selectedBox.height}" step="1" onchange="updateBox('height', this.value)">
                </div>
                <div class="control-group">
                    <label>Data Source</label>
                    <select id="dataSource" onchange="updateBox('data_source', this.value)">
                        <option value="inquiry" ${selectedBox.data_source === 'inquiry' ? 'selected' : ''}>Inquiry</option>
                        <option value="invoice" ${selectedBox.data_source === 'invoice' ? 'selected' : ''}>Invoice</option>
                        <option value="po" ${selectedBox.data_source === 'po' ? 'selected' : ''}>PO Received</option>
                        <option value="calculation" ${selectedBox.data_source === 'calculation' ? 'selected' : ''}>Calculation</option>
                        <option value="settings" ${selectedBox.data_source === 'settings' ? 'selected' : ''}>Settings</option>
                        <option value="items_table" ${selectedBox.data_source === 'items_table' ? 'selected' : ''}>Items Table (Dynamic)</option>
                        <option value="static" ${selectedBox.data_source === 'static' ? 'selected' : ''}>Static Text</option>
                    </select>
                </div>
                <div class="control-group">
                    <label>Data Fields (comma separated)</label>
                    <input type="text" id="dataFields" value="${selectedBox.data_fields}" style="width:100%" onchange="updateBox('data_fields', this.value)">
                </div>
                <div class="control-group">
                    <label>Box Name</label>
                    <input type="text" id="boxName" value="${selectedBox.box_name}" onchange="updateBox('box_name', this.value)">
                </div>
            `;
            
            // Special controls for Items Table
            if (selectedBox.data_source === 'items_table') {
                controlsHtml += `
                    <div class="control-group" style="margin-top: 15px; padding-top: 10px; border-top: 1px solid #ddd;">
                        <label style="color: #667eea;"><i class="fas fa-table"></i> Items Table Settings</label>
                    </div>
                    <div class="control-group">
                        <label>Table Style</label>
                        <select id="tableStyle" onchange="updateBox('table_style', this.value)">
                            <option value="standard" ${selectedBox.table_style === 'standard' ? 'selected' : ''}>Standard (with Discount)</option>
                            <option value="simple" ${selectedBox.table_style === 'simple' ? 'selected' : ''}>Simple (no Discount)</option>
                            <option value="compact" ${selectedBox.table_style === 'compact' ? 'selected' : ''}>Compact</option>
                        </select>
                    </div>
                    <div class="control-group">
                        <label>Rows to Show (minimum)</label>
                        <input type="number" id="minRows" value="${selectedBox.min_rows || 8}" min="1" max="20" onchange="updateBox('min_rows', this.value)">
                        <small>Empty rows will be added to fill space</small>
                    </div>
                    <div class="control-group">
                        <label>Row Height (mm)</label>
                        <input type="number" id="rowHeight" value="${selectedBox.row_height || 6}" step="0.5" min="4" max="12" onchange="updateBox('row_height', this.value)">
                    </div>
                `;
            }
            
            controlsDiv.innerHTML = controlsHtml;
        }
        
        function updateBox(field, value) {
            if (selectedBox) {
                selectedBox[field] = field === 'data_fields' ? value : parseFloat(value);
                if (field === 'position_x' || field === 'position_y' || field === 'width' || field === 'height') {
                    renderCanvas();
                    selectBox(selectedBox.box_number);
                }
            }
        }
        
        async function saveTemplate() {
            try {
                const response = await fetch('save-template-ajax.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ boxes: boxes, template_id: <?php echo $template_id; ?> })
                });
                const result = await response.json();
                if (result.success) {
                    alert('Template saved successfully!');
                } else {
                    alert('Error: ' + result.message);
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Error saving template');
            }
        }
        
        function resetTemplate() {
            if (confirm('Reset all boxes to default positions?')) {
                boxes = JSON.parse(JSON.stringify(defaultBoxes));
                selectedBox = null;
                renderCanvas();
                document.getElementById('boxControls').innerHTML = '<p>Click on a box to edit its properties</p>';
            }
        }

        function addNewBox() {
            // Find the next available box number
            let maxBoxNumber = 0;
            boxes.forEach(box => {
                if (box.box_number > maxBoxNumber) maxBoxNumber = box.box_number;
            });
            const newBoxNumber = maxBoxNumber + 1;
            
            // Create new box at default position
            const newBox = {
                box_number: newBoxNumber,
                box_name: `New Box ${newBoxNumber}`,
                position_x: 10,
                position_y: 400,
                width: 100,
                height: 30,
                data_source: 'static',
                data_fields: 'Enter your text here'
            };
            
            boxes.push(newBox);
            renderCanvas();
            selectBox(newBoxNumber);
            
            // Auto-scroll to show new box
            const newBoxElement = document.querySelector(`.box[data-box="${newBoxNumber}"]`);
            if (newBoxElement) {
                newBoxElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            
            alert(`Box #${newBoxNumber} added! Position it and save template.`);
        }

        function removeSelectedBox() {
            if (!selectedBox) {
                alert('Please select a box to remove first');
                return;
            }
            
            // Don't allow removing essential boxes? (optional)
            const essentialBoxes = [1, 2, 3, 4]; // Customer, Invoice, PO, Items Table
            if (essentialBoxes.includes(selectedBox.box_number)) {
                if (!confirm(`Box #${selectedBox.box_number} is essential. Are you sure you want to remove it?`)) {
                    return;
                }
            } else {
                if (!confirm(`Remove Box #${selectedBox.box_number}: ${selectedBox.box_name}?`)) {
                    return;
                }
            }
            
            // Remove the box
            const index = boxes.findIndex(b => b.box_number === selectedBox.box_number);
            if (index !== -1) {
                boxes.splice(index, 1);
            }
            
            selectedBox = null;
            renderCanvas();
            document.getElementById('boxControls').innerHTML = '<p>Click on a box to edit its properties</p>';
            
            alert('Box removed. Save template to keep changes.');
        }

        function clearAllBoxes() {
            if (confirm('⚠️ WARNING: This will remove ALL boxes. Are you absolutely sure?')) {
                boxes = [];
                selectedBox = null;
                renderCanvas();
                document.getElementById('boxControls').innerHTML = '<p>All boxes removed. Click "Add Box" to create new boxes.</p>';
                alert('All boxes removed. Click "Save Template" to keep changes or "Reset to Default" to restore.');
            }
        }
        
        // Start rendering
        renderCanvas();
    </script>
</body>
</html>