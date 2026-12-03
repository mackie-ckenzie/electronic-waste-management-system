<?php
require_once '../includes/functions.php';
requireRole('recycler');

$page_title = 'Record Processing Outcome';
$db = getDB();
$user = getUserById($_SESSION['user_id']);
$error = '';
$success = '';

// Get assignment ID from URL
$assignment_id = isset($_GET['assignment_id']) ? (int)$_GET['assignment_id'] : 0;

// Get assignment details if ID provided
$assignment = null;
if ($assignment_id > 0) {
    $stmt = $db->prepare("
        SELECT 
            a.*,
            r.report_id,
            r.quantity,
            r.quantity_unit,
            r.description,
            r.pickup_address,
            c.category_id,
            c.category_name,
            c.hazard_level,
            u.full_name as collector_name,
            u.phone as collector_phone,
            reporter.full_name as reporter_name,
            reporter.phone as reporter_phone,
            reporter.address as reporter_address,
            CASE 
                WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
                WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
                WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
                WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
                ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
            END as formatted_quantity
        FROM assignments a
        JOIN e_waste_reports r ON a.report_id = r.report_id
        JOIN categories c ON r.category_id = c.category_id
        JOIN users u ON a.agent_id = u.user_id
        JOIN users reporter ON r.user_id = reporter.user_id
        WHERE a.assignment_id = ? AND a.status = 'completed' AND r.status = 'collected'
    ");
    $stmt->bind_param("i", $assignment_id);
    $stmt->execute();
    $assignment = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $assignment_id = (int)$_POST['assignment_id'];
        $processing_method = sanitize($_POST['processing_method']);
        $weight_processed = !empty($_POST['weight_processed']) ? (float)$_POST['weight_processed'] : null;
        $recyclable_material = sanitize($_POST['recyclable_material']);
        $hazardous_material = sanitize($_POST['hazardous_material']);
        $certificate_number = !empty($_POST['certificate_number']) ? sanitize($_POST['certificate_number']) : null;
        $notes = sanitize($_POST['notes']);
        
        // Validate
        if (empty($processing_method)) {
            $error = 'Please select a processing method.';
        } else {
            // Begin transaction
            $db->begin_transaction();
            
            try {
                // Insert processing outcome
                $stmt = $db->prepare("
                    INSERT INTO processing_outcomes 
                    (assignment_id, recycler_id, processing_method, weight_processed, 
                     recyclable_material, hazardous_material, certificate_number, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param("iisdssss", 
                    $assignment_id, 
                    $_SESSION['user_id'], 
                    $processing_method, 
                    $weight_processed,
                    $recyclable_material,
                    $hazardous_material,
                    $certificate_number,
                    $notes
                );
                $stmt->execute();
                $outcome_id = $db->insert_id;
                
                // Update assignment status
                $stmt = $db->prepare("UPDATE assignments SET status = 'processed' WHERE assignment_id = ?");
                $stmt->bind_param("i", $assignment_id);
                $stmt->execute();
                
                // Update report status
                $stmt = $db->prepare("
                    UPDATE e_waste_reports r
                    JOIN assignments a ON r.report_id = a.report_id
                    SET r.status = 'processed'
                    WHERE a.assignment_id = ?
                ");
                $stmt->bind_param("i", $assignment_id);
                $stmt->execute();
                
                $db->commit();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'PROCESSING_RECORDED', 
                    "Recorded processing outcome #$outcome_id for assignment #$assignment_id");
                
                $_SESSION['success'] = 'Processing outcome recorded successfully!';
                
                // Redirect to view the outcome
                header("Location: view_processing.php?id=$outcome_id");
                exit();
                
            } catch (Exception $e) {
                $db->rollback();
                $error = 'Failed to record processing outcome: ' . $e->getMessage();
            }
        }
    }
}

// Get all collected assignments for dropdown - FIXED: a.status = 'completed' NOT 'collected'
$collected_items = $db->query("
    SELECT 
        a.assignment_id,
        c.category_name,
        r.quantity,
        r.quantity_unit,
        u.full_name as collector_name,
        a.completed_date,
        CASE 
            WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
            WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
            WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
            WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
            ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
        END as formatted_quantity,
        CONCAT('#', a.assignment_id, ' - ', c.category_name, ' (', 
            CASE 
                WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
                WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
                WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
                WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' pieces')
                ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
            END, ') - Collected by ', u.full_name
        ) as item_description
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON a.agent_id = u.user_id
    WHERE a.status = 'completed' AND r.status = 'collected'
    ORDER BY a.completed_date DESC
")->fetch_all(MYSQLI_ASSOC);

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h5><?php echo APP_NAME; ?></h5>
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="pending_processing.php">
                                <i class="fas fa-clock me-2"></i>Pending Processing
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="record_outcome.php">
                                <i class="fas fa-check-circle me-2"></i>Record Outcome
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="processing_history.php">
                                <i class="fas fa-history me-2"></i>Processing History
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="certificates.php">
                                <i class="fas fa-certificate me-2"></i>Certificates
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Record Processing Outcome</h1>
                    <a href="pending_processing.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Pending
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-recycle me-2"></i>Processing Details</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="processingForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <?php if ($assignment): ?>
                                <!-- Hidden assignment ID when preselected -->
                                <input type="hidden" name="assignment_id" value="<?php echo $assignment_id; ?>">
                                
                                <!-- Display Assignment Details -->
                                <div class="alert alert-info mb-4">
                                    <h6 class="alert-heading">Processing Item: <?php echo htmlspecialchars($assignment['category_name']); ?></h6>
                                    <hr>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <small class="text-muted d-block">Quantity</small>
                                            <strong><?php echo $assignment['formatted_quantity']; ?></strong>
                                        </div>
                                        <div class="col-md-4">
                                            <small class="text-muted d-block">Collected By</small>
                                            <strong><?php echo htmlspecialchars($assignment['collector_name']); ?></strong>
                                        </div>
                                        <div class="col-md-4">
                                            <small class="text-muted d-block">Collection Date</small>
                                            <strong><?php echo formatDate($assignment['completed_date']); ?></strong>
                                        </div>
                                    </div>
                                    <?php if ($assignment['description']): ?>
                                        <div class="mt-2">
                                            <small class="text-muted d-block">Description</small>
                                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($assignment['description'])); ?></p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <!-- Assignment Selection Dropdown -->
                                <div class="mb-4">
                                    <label for="assignment_id" class="form-label">Select Item to Process <span class="text-danger">*</span></label>
                                    <select class="form-select" id="assignment_id" name="assignment_id" required>
                                        <option value="">Choose an item...</option>
                                        <?php foreach ($collected_items as $item): ?>
                                            <option value="<?php echo $item['assignment_id']; ?>" <?php echo ($assignment_id == $item['assignment_id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($item['item_description']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <small class="text-muted">
                                        <?php echo count($collected_items); ?> item(s) waiting for processing
                                    </small>
                                </div>
                            <?php endif; ?>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="processing_method" class="form-label">Processing Method <span class="text-danger">*</span></label>
                                    <select class="form-select" id="processing_method" name="processing_method" required>
                                        <option value="">Select Method</option>
                                        <option value="recycled">♻️ Recycled</option>
                                        <option value="refurbished">🔧 Refurbished</option>
                                        <option value="disposed">🗑️ Disposed</option>
                                        <option value="donated">🎁 Donated</option>
                                    </select>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="weight_processed" class="form-label">Weight Processed (kg)</label>
                                    <input type="number" step="0.01" min="0" class="form-control" id="weight_processed" name="weight_processed">
                                    <small class="text-muted">Required for recycling</small>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="recyclable_material" class="form-label">Recyclable Materials Recovered</label>
                                <textarea class="form-control" id="recyclable_material" name="recyclable_material" rows="2" 
                                          placeholder="e.g., Plastic, Copper, Steel, Glass..."></textarea>
                            </div>

                            <div class="mb-3">
                                <label for="hazardous_material" class="form-label">Hazardous Materials Handled</label>
                                <textarea class="form-control" id="hazardous_material" name="hazardous_material" rows="2"
                                          placeholder="e.g., Lead, Mercury, Cadmium..."></textarea>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="certificate_number" class="form-label">Certificate Number</label>
                                    <input type="text" class="form-control" id="certificate_number" name="certificate_number"
                                           placeholder="e.g., CERT-2025-001">
                                    <small class="text-muted">Optional - generate later if needed</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="notes" class="form-label">Additional Notes</label>
                                    <input type="text" class="form-control" id="notes" name="notes"
                                           placeholder="Any additional information">
                                </div>
                            </div>

                            <hr class="my-4">

                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <strong>Important:</strong> By submitting this form, you confirm that the e-waste has been properly processed according to environmental regulations.
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-check-circle me-2"></i>Record Processing Outcome
                                </button>
                                <a href="pending_processing.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Processing Guidelines -->
                <div class="card mt-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Processing Guidelines</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <div class="text-center">
                                    <span class="badge bg-success p-3 mb-2">
                                        <i class="fas fa-recycle fa-2x"></i>
                                    </span>
                                    <h6>Recycled</h6>
                                    <small class="text-muted">Materials processed for reuse</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center">
                                    <span class="badge bg-info p-3 mb-2">
                                        <i class="fas fa-tools fa-2x"></i>
                                    </span>
                                    <h6>Refurbished</h6>
                                    <small class="text-muted">Repaired for continued use</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center">
                                    <span class="badge bg-warning p-3 mb-2">
                                        <i class="fas fa-trash fa-2x"></i>
                                    </span>
                                    <h6>Disposed</h6>
                                    <small class="text-muted">Environmentally safe disposal</small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="text-center">
                                    <span class="badge bg-primary p-3 mb-2">
                                        <i class="fas fa-gift fa-2x"></i>
                                    </span>
                                    <h6>Donated</h6>
                                    <small class="text-muted">Given to charitable organizations</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-calculate weight based on quantity (optional feature)
        document.getElementById('processing_method').addEventListener('change', function() {
            const method = this.value;
            const weightField = document.getElementById('weight_processed');
            
            if (method === 'recycled') {
                weightField.required = true;
                weightField.placeholder = 'Required for recycling';
                weightField.parentElement.querySelector('small').style.display = 'block';
            } else {
                weightField.required = false;
                weightField.placeholder = 'Optional';
                weightField.parentElement.querySelector('small').style.display = 'none';
            }
        });

        // Generate certificate number suggestion
        document.getElementById('certificate_number').addEventListener('focus', function() {
            if (!this.value) {
                const date = new Date();
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
                this.value = `CERT-${year}${month}${day}-${random}`;
            }
        });

        // Form validation
        document.getElementById('processingForm').addEventListener('submit', function(e) {
            const method = document.getElementById('processing_method').value;
            const weight = document.getElementById('weight_processed').value;
            
            if (method === 'recycled' && (!weight || weight <= 0)) {
                e.preventDefault();
                alert('Please enter the weight processed for recycled items.');
            }
        });

        // Trigger initial method check
        document.getElementById('processing_method').dispatchEvent(new Event('change'));
    </script>
</body>
</html>