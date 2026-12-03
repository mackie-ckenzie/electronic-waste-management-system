<?php
require_once '../includes/functions.php';
requireRole('agent');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: my_assignments.php');
    exit();
}

$assignment_id = (int)$_GET['id'];
$db = getDB();
$user = getUserById($_SESSION['user_id']);
$error = '';
$success = '';

// Get assignment details
$stmt = $db->prepare("
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.email as reporter_email
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    WHERE a.assignment_id = ? AND a.agent_id = ?
");
$stmt->bind_param("ii", $assignment_id, $_SESSION['user_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();

if (!$assignment) {
    header('Location: my_assignments.php');
    exit();
}

// Handle status update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $new_status = sanitize($_POST['status']);
        $completion_notes = sanitize($_POST['completion_notes']);
        $collection_photo = ''; // Would handle file upload here
        
        // Validate
        $valid_statuses = ['in_progress', 'completed', 'failed'];
        if (!in_array($new_status, $valid_statuses)) {
            $error = 'Invalid status selected.';
        } else {
            // Begin transaction
            $db->begin_transaction();
            
            try {
                // Update assignment
                $update_data = [];
                $update_params = [];
                $update_types = "";
                
                if ($new_status == 'completed') {
                    $update_data[] = "status = 'completed'";
                    $update_data[] = "completed_date = NOW()";
                    $update_data[] = "completion_notes = ?";
                    $update_params[] = $completion_notes;
                    $update_types .= "s";
                    
                    // Also update report status to 'collected'
                    $stmt = $db->prepare("UPDATE e_waste_reports SET status = 'collected', updated_at = NOW() WHERE report_id = ?");
                    $stmt->bind_param("i", $assignment['report_id']);
                    $stmt->execute();
                } elseif ($new_status == 'failed') {
                    $update_data[] = "status = 'failed'";
                    $update_data[] = "completed_date = NOW()";
                    $update_data[] = "completion_notes = ?";
                    $update_params[] = $completion_notes;
                    $update_types .= "s";
                } else {
                    $update_data[] = "status = 'in_progress'";
                }
                
                $update_sql = "UPDATE assignments SET " . implode(", ", $update_data) . " WHERE assignment_id = ?";
                $update_params[] = $assignment_id;
                $update_types .= "i";
                
                $stmt = $db->prepare($update_sql);
                $stmt->bind_param($update_types, ...$update_params);
                $stmt->execute();
                
                $db->commit();
                
                // Log activity
                logActivity($_SESSION['user_id'], 'ASSIGNMENT_UPDATED', 
                    "Updated assignment #$assignment_id to status: $new_status");
                
                $_SESSION['success'] = 'Assignment status updated successfully!';
                header('Location: my_assignments.php');
                exit();
                
            } catch (Exception $e) {
                $db->rollback();
                $error = 'Failed to update status: ' . $e->getMessage();
            }
        }
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Update Status - <?php echo APP_NAME; ?></title>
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
                            <a class="nav-link" href="my_assignments.php">
                                <i class="fas fa-tasks me-2"></i>My Assignments
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="collection_history.php">
                                <i class="fas fa-history me-2"></i>Collection History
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
                    <h1 class="h2">Update Assignment Status</h1>
                    <a href="my_assignments.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Assignments
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <div class="row">
                    <!-- Assignment Details -->
                    <div class="col-md-5">
                        <div class="card mb-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">Assignment Details</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th>Assignment ID:</th>
                                        <td><strong>#<?php echo $assignment['assignment_id']; ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Category:</th>
                                        <td>
                                            <?php echo htmlspecialchars($assignment['category_name']); ?>
                                            <span class="badge bg-<?php 
                                                echo $assignment['hazard_level'] == 'high' ? 'danger' : 
                                                    ($assignment['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                            ?> ms-2">
                                                <?php echo ucfirst($assignment['hazard_level']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Quantity:</th>
                                        <td><?php echo $assignment['quantity'] . ' ' . $assignment['quantity_unit']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Description:</th>
                                        <td><?php echo nl2br(htmlspecialchars($assignment['description'] ?: 'No description')); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Pickup Address:</th>
                                        <td><?php echo nl2br(htmlspecialchars($assignment['pickup_address'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Current Status:</th>
                                        <td>
                                            <span class="badge bg-<?php echo getStatusBadgeClass($assignment['status']); ?> p-2">
                                                <?php echo ucfirst($assignment['status']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>

                        <!-- Reporter Info -->
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">Reporter Information</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th>Name:</th>
                                        <td><?php echo htmlspecialchars($assignment['reporter_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Phone:</th>
                                        <td>
                                            <a href="tel:<?php echo $assignment['reporter_phone']; ?>">
                                                <?php echo $assignment['reporter_phone']; ?>
                                            </a>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Email:</th>
                                        <td>
                                            <a href="mailto:<?php echo $assignment['reporter_email']; ?>">
                                                <?php echo $assignment['reporter_email']; ?>
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Status Update Form -->
                    <div class="col-md-7">
                        <div class="card">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0">Update Status</h5>
                            </div>
                            <div class="card-body">
                                <form method="POST" id="statusForm">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                    
                                    <div class="mb-4">
                                        <label class="form-label">Select New Status</label>
                                        <div class="d-flex gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="status" 
                                                       id="statusProgress" value="in_progress" 
                                                       <?php echo $assignment['status'] == 'pending' ? 'checked' : ''; ?>
                                                       <?php echo $assignment['status'] == 'completed' ? 'disabled' : ''; ?>>
                                                <label class="form-check-label" for="statusProgress">
                                                    <span class="badge bg-info">In Progress</span>
                                                    <br><small>Started collection</small>
                                                </label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="status" 
                                                       id="statusComplete" value="completed"
                                                       <?php echo $assignment['status'] == 'completed' ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="statusComplete">
                                                    <span class="badge bg-success">Completed</span>
                                                    <br><small>Successfully collected</small>
                                                </label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="status" 
                                                       id="statusFailed" value="failed">
                                                <label class="form-check-label" for="statusFailed">
                                                    <span class="badge bg-danger">Failed</span>
                                                    <br><small>Could not collect</small>
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-3" id="notesSection">
                                        <label for="completion_notes" class="form-label">Collection Notes</label>
                                        <textarea class="form-control" id="completion_notes" name="completion_notes" 
                                                  rows="4" placeholder="Add any notes about the collection..."></textarea>
                                        <small class="text-muted">
                                            Include details like condition of items, any issues encountered, 
                                            or special handling required.
                                        </small>
                                    </div>

                                    <div class="mb-3" id="photoSection" style="display: none;">
                                        <label for="collection_photo" class="form-label">Collection Photo (Optional)</label>
                                        <input type="file" class="form-control" id="collection_photo" name="collection_photo" accept="image/*">
                                        <small class="text-muted">Take a photo of the collected items as proof</small>
                                    </div>

                                    <hr>

                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle me-2"></i>
                                        <strong>Collection Checklist:</strong>
                                        <ul class="mb-0 mt-2">
                                            <li>Verify the items match the description</li>
                                            <li>Check for any hazardous materials</li>
                                            <li>Get reporter's signature/confirmation</li>
                                            <li>Leave a collection receipt</li>
                                        </ul>
                                    </div>

                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-warning btn-lg">
                                            <i class="fas fa-save me-2"></i>Update Status
                                        </button>
                                        <a href="my_assignments.php" class="btn btn-outline-secondary">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Show/hide notes based on status selection
        document.querySelectorAll('input[name="status"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const notesSection = document.getElementById('completion_notes');
                if (this.value === 'completed' || this.value === 'failed') {
                    notesSection.required = true;
                    notesSection.placeholder = this.value === 'completed' 
                        ? 'Describe the collection outcome, condition of items...' 
                        : 'Explain why collection failed (e.g., no access, wrong address, etc.)';
                } else {
                    notesSection.required = false;
                    notesSection.placeholder = 'Optional progress notes...';
                }
            });
        });
    </script>
</body>
</html>