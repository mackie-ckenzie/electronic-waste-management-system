<?php
require_once '../includes/functions.php';
requireRole('household');

// Check for rapid duplicate submission
if (isset($_SESSION['last_submission']) && $_SESSION['last_submission'] > time() - 5) {
    $_SESSION['error'] = 'Please wait a few seconds before submitting another report.';
    header('Location: submit_report.php');
    exit();
}

$page_title = 'Report E-Waste';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Get categories for dropdown
$categories = getCategories();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        // Get and sanitize form data
        $category_id = (int)$_POST['category_id'];
        $quantity = (float)$_POST['quantity'];
        $quantity_unit = sanitize($_POST['quantity_unit']);
        $description = sanitize($_POST['description']);
        $pickup_address = sanitize($_POST['pickup_address']);
        $preferred_date = $_POST['preferred_date'];
        $preferred_time = $_POST['preferred_time'];
        
        // Validate input
        if (empty($category_id) || empty($quantity) || empty($pickup_address)) {
            $error = 'Please fill in all required fields.';
        } elseif ($quantity <= 0) {
            $error = 'Quantity must be greater than 0.';
        } 
        // Validate pieces are whole numbers
        elseif ($quantity_unit == 'pieces' && floor($quantity) != $quantity) {
            $error = 'When reporting in pieces, please use whole numbers only (e.g., 1, 2, 3, not 0.4 or 1.5).';
        }
        // Validate pieces maximum
        elseif ($quantity_unit == 'pieces' && $quantity > 1000) {
            $error = 'Maximum 1000 pieces per report. For bulk items, please contact support.';
        }
        // Validate grams maximum (10kg = 10,000 grams)
        elseif ($quantity_unit == 'grams' && $quantity > 10000) {
            $error = 'Maximum 10,000 grams (10kg) per report. For larger amounts, please use kilograms.';
        }
        // Validate kg maximum
        elseif ($quantity_unit == 'kg' && $quantity > 10000) {
            $error = 'Maximum 10,000 kg per report. For bulk items, please contact support.';
        }
        // Validate tonnes maximum
        elseif ($quantity_unit == 'tonnes' && $quantity > 10) {
            $error = 'Maximum 10 tonnes per report. For bulk items, please contact support.';
        }
        // Validate minimum for weight units
        elseif (in_array($quantity_unit, ['grams', 'kg', 'tonnes']) && $quantity < 0.001) {
            $error = 'Minimum quantity is 0.001 for weight units.';
        } else {
            // Insert report
            $stmt = $db->prepare("
                INSERT INTO e_waste_reports 
                (user_id, category_id, quantity, quantity_unit, description, pickup_address, preferred_date, preferred_time, status) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->bind_param("iidsssss", 
                $_SESSION['user_id'], 
                $category_id, 
                $quantity, 
                $quantity_unit, 
                $description, 
                $pickup_address, 
                $preferred_date, 
                $preferred_time
            );
            
            if ($stmt->execute()) {
                $report_id = $db->insert_id;
                
                // Set submission timestamp
                $_SESSION['last_submission'] = time();
                
                // Log the activity
                logActivity($_SESSION['user_id'], 'REPORT_SUBMITTED', "Submitted e-waste report #$report_id");
                
                // Set success message in session
                $_SESSION['success'] = 'E-waste report submitted successfully! Your report ID is #' . $report_id;
                
                // Redirect to my reports page (PRG pattern)
                header('Location: my_reports.php');
                exit();
            } else {
                $error = 'Failed to submit report. Please try again.';
            }
            $stmt->close();
        }
    }
}

// Check for session messages
$success = $_SESSION['success'] ?? '';
unset($_SESSION['success']);

// Generate CSRF token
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
                            <a class="nav-link active" href="submit_report.php">
                                <i class="fas fa-plus-circle me-2"></i>Report E-Waste
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_reports.php">
                                <i class="fas fa-list me-2"></i>My Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="track_status.php">
                                <i class="fas fa-truck me-2"></i>Track Collections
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
                    <h1 class="h2">Report E-Waste</h1>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-recycle me-2"></i>E-Waste Report Form</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="" id="reportForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="category_id" class="form-label">Waste Category <span class="text-danger">*</span></label>
                                    <select class="form-select" id="category_id" name="category_id" required>
                                        <option value="">Select Category</option>
                                        <?php foreach ($categories as $category): ?>
                                            <option value="<?php echo $category['category_id']; ?>" 
                                                <?php echo (isset($_POST['category_id']) && $_POST['category_id'] == $category['category_id']) ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($category['category_name']); ?> 
                                                (<?php echo ucfirst($category['hazard_level']); ?> hazard)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="quantity" class="form-label">Quantity <span class="text-danger">*</span></label>
                                    <input type="number" step="any" min="0.001" class="form-control" id="quantity" 
                                           name="quantity" value="<?php echo htmlspecialchars($_POST['quantity'] ?? ''); ?>" required>
                                    <small id="quantityHelp" class="text-muted">Enter a valid number</small>
                                </div>
                                
                                <div class="col-md-3 mb-3">
                                    <label for="quantity_unit" class="form-label">Unit <span class="text-danger">*</span></label>
                                    <select class="form-select" id="quantity_unit" name="quantity_unit" required>
                                        <option value="grams" <?php echo (isset($_POST['quantity_unit']) && $_POST['quantity_unit'] == 'grams') ? 'selected' : ''; ?>>Grams (g)</option>
                                        <option value="kg" <?php echo (isset($_POST['quantity_unit']) && $_POST['quantity_unit'] == 'kg') ? 'selected' : ''; ?>>Kilograms (kg)</option>
                                        <option value="tonnes" <?php echo (isset($_POST['quantity_unit']) && $_POST['quantity_unit'] == 'tonnes') ? 'selected' : ''; ?>>Tonnes (t)</option>
                                        <option value="pieces" <?php echo (isset($_POST['quantity_unit']) && $_POST['quantity_unit'] == 'pieces') ? 'selected' : ''; ?>>Pieces</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Unit Helper Text -->
                            <div class="row mb-3">
                                <div class="col-12">
                                    <div id="unitInfo" class="alert alert-info py-2 small" style="display: none;">
                                        <i class="fas fa-info-circle me-1"></i>
                                        <span id="unitInfoText"></span>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label">Description of Items</label>
                                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                                <small class="text-muted">Describe the items you're disposing (e.g., brand, condition, model)</small>
                            </div>

                            <div class="mb-3">
                                <label for="pickup_address" class="form-label">Pickup Address <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="pickup_address" name="pickup_address" rows="2" required><?php echo htmlspecialchars($_POST['pickup_address'] ?? $user['address']); ?></textarea>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="preferred_date" class="form-label">Preferred Collection Date</label>
                                    <input type="date" class="form-control" id="preferred_date" name="preferred_date" 
                                           value="<?php echo htmlspecialchars($_POST['preferred_date'] ?? date('Y-m-d', strtotime('+2 days'))); ?>"
                                           min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="preferred_time" class="form-label">Preferred Collection Time</label>
                                    <input type="time" class="form-control" id="preferred_time" name="preferred_time" 
                                           value="<?php echo htmlspecialchars($_POST['preferred_time'] ?? ''); ?>">
                                </div>
                            </div>

                            <hr class="my-4">

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Important Information:</strong>
                                <ul class="mb-0 mt-2">
                                    <li>Please ensure your e-waste is properly packaged for collection</li>
                                    <li>Our agents will contact you to confirm the collection</li>
                                    <li>Hazardous items require special handling - please mention them in the description</li>
                                    <li><strong>Pieces must be whole numbers</strong> (e.g., 1, 2, 3 - not 0.4 or 1.5)</li>
                                </ul>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg" id="submitBtn">
                                    <i class="fas fa-paper-plane me-2"></i>Submit Report
                                </button>
                                <a href="dashboard.php" class="btn btn-outline-secondary">Cancel</a>
                            </div>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Unit change handler
        document.getElementById('quantity_unit').addEventListener('change', function() {
            const quantityInput = document.getElementById('quantity');
            const unitInfo = document.getElementById('unitInfo');
            const unitInfoText = document.getElementById('unitInfoText');
            const unit = this.value;
            
            // Reset step and display
            if (unit === 'pieces') {
                quantityInput.step = '1';
                quantityInput.min = '1';
                quantityInput.placeholder = 'Enter whole number';
                unitInfo.style.display = 'block';
                unitInfoText.innerHTML = '⚠️ <strong>Pieces must be whole numbers</strong> (e.g., 1, 2, 3 - not 0.4 or 1.5). Maximum 1000 pieces.';
                unitInfo.className = 'alert alert-warning py-2 small';
            } else if (unit === 'grams') {
                quantityInput.step = '0.1';
                quantityInput.min = '0.1';
                quantityInput.placeholder = 'Enter weight in grams';
                unitInfo.style.display = 'block';
                unitInfoText.innerHTML = '📊 <strong>Grams:</strong> 1000g = 1kg. Maximum 10,000g (10kg) per report.';
                unitInfo.className = 'alert alert-info py-2 small';
            } else if (unit === 'kg') {
                quantityInput.step = '0.01';
                quantityInput.min = '0.01';
                quantityInput.placeholder = 'Enter weight in kg';
                unitInfo.style.display = 'block';
                unitInfoText.innerHTML = '📊 <strong>Kilograms:</strong> 1kg = 1000g. Maximum 10,000kg per report.';
                unitInfo.className = 'alert alert-info py-2 small';
            } else if (unit === 'tonnes') {
                quantityInput.step = '0.001';
                quantityInput.min = '0.001';
                quantityInput.placeholder = 'Enter weight in tonnes';
                unitInfo.style.display = 'block';
                unitInfoText.innerHTML = '📊 <strong>Tonnes:</strong> 1 tonne = 1000kg. Maximum 10 tonnes per report.';
                unitInfo.className = 'alert alert-info py-2 small';
            }
            
            // Clear invalid value if it doesn't match new unit rules
            validateQuantity();
        });

        // Validate quantity on input
        document.getElementById('quantity').addEventListener('input', validateQuantity);

        function validateQuantity() {
            const unit = document.getElementById('quantity_unit').value;
            const quantity = parseFloat(document.getElementById('quantity').value);
            const submitBtn = document.getElementById('submitBtn');
            
            if (isNaN(quantity) || quantity <= 0) {
                return;
            }
            
            if (unit === 'pieces' && !Number.isInteger(quantity)) {
                document.getElementById('quantity').classList.add('is-invalid');
                submitBtn.disabled = true;
            } else {
                document.getElementById('quantity').classList.remove('is-invalid');
                submitBtn.disabled = false;
            }
        }

        // Form submission validation
        document.getElementById('reportForm').addEventListener('submit', function(e) {
            const unit = document.getElementById('quantity_unit').value;
            const quantity = parseFloat(document.getElementById('quantity').value);
            
            if (unit === 'pieces' && !Number.isInteger(quantity)) {
                e.preventDefault();
                alert('❌ Invalid quantity: When reporting in pieces, please use whole numbers only (e.g., 1, 2, 3, not 0.4 or 1.5).');
                return;
            }
            
            if (unit === 'pieces' && quantity > 1000) {
                e.preventDefault();
                alert('❌ Maximum 1000 pieces per report. For bulk items, please contact support.');
                return;
            }
            
            if (unit === 'grams' && quantity > 10000) {
                e.preventDefault();
                alert('❌ Maximum 10,000 grams (10kg) per report. For larger amounts, please use kilograms.');
                return;
            }
            
            if (unit === 'kg' && quantity > 10000) {
                e.preventDefault();
                alert('❌ Maximum 10,000 kg per report. For bulk items, please contact support.');
                return;
            }
            
            if (unit === 'tonnes' && quantity > 10) {
                e.preventDefault();
                alert('❌ Maximum 10 tonnes per report. For bulk items, please contact support.');
                return;
            }
            
            // Disable submit button to prevent double submission
            document.getElementById('submitBtn').disabled = true;
        });

        // Trigger initial unit info
        document.getElementById('quantity_unit').dispatchEvent(new Event('change'));
    </script>
</body>
</html>