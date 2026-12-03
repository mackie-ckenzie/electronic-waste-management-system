<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Manage Categories';
$db = getDB();
$success = '';
$error = '';

// Handle session messages
$success = $_SESSION['success'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['success'], $_SESSION['error']);

// Handle add category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $category_name = sanitize($_POST['category_name']);
        $description = sanitize($_POST['description']);
        $hazard_level = sanitize($_POST['hazard_level']);
        
        if (empty($category_name)) {
            $error = 'Category name is required.';
        } else {
            // Check if category already exists
            $check_stmt = $db->prepare("SELECT category_id FROM categories WHERE category_name = ?");
            $check_stmt->bind_param("s", $category_name);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $error = 'Category with this name already exists.';
            } else {
                $stmt = $db->prepare("INSERT INTO categories (category_name, description, hazard_level) VALUES (?, ?, ?)");
                $stmt->bind_param("sss", $category_name, $description, $hazard_level);
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = 'Category added successfully!';
                    logActivity($_SESSION['user_id'], 'CATEGORY_ADDED', "Added category: $category_name");
                    header('Location: categories.php');
                    exit();
                } else {
                    $error = 'Failed to add category.';
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Handle edit category
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_category'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $category_id = (int)$_POST['category_id'];
        $category_name = sanitize($_POST['category_name']);
        $description = sanitize($_POST['description']);
        $hazard_level = sanitize($_POST['hazard_level']);
        
        if (empty($category_name)) {
            $error = 'Category name is required.';
        } else {
            // Check if category name exists for other categories
            $check_stmt = $db->prepare("SELECT category_id FROM categories WHERE category_name = ? AND category_id != ?");
            $check_stmt->bind_param("si", $category_name, $category_id);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $error = 'Another category with this name already exists.';
            } else {
                $stmt = $db->prepare("UPDATE categories SET category_name = ?, description = ?, hazard_level = ? WHERE category_id = ?");
                $stmt->bind_param("sssi", $category_name, $description, $hazard_level, $category_id);
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = 'Category updated successfully!';
                    logActivity($_SESSION['user_id'], 'CATEGORY_UPDATED', "Updated category ID: $category_id");
                    header('Location: categories.php');
                    exit();
                } else {
                    $error = 'Failed to update category.';
                }
                $stmt->close();
            }
            $check_stmt->close();
        }
    }
}

// Handle delete category
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    if (!isset($_GET['csrf_token']) || !verifyCSRFToken($_GET['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $category_id = (int)$_GET['delete'];
        
        // Check if category has reports
        $stmt = $db->prepare("SELECT COUNT(*) as count FROM e_waste_reports WHERE category_id = ?");
        $stmt->bind_param("i", $category_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $count = $result->fetch_assoc()['count'];
        
        if ($count > 0) {
            $_SESSION['error'] = 'Cannot delete category with existing reports.';
        } else {
            $stmt = $db->prepare("DELETE FROM categories WHERE category_id = ?");
            $stmt->bind_param("i", $category_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = 'Category deleted successfully!';
                logActivity($_SESSION['user_id'], 'CATEGORY_DELETED', "Deleted category ID: $category_id");
            } else {
                $_SESSION['error'] = 'Failed to delete category.';
            }
            $stmt->close();
        }
        header('Location: categories.php');
        exit();
    }
}

// Get category for editing
$edit_category = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    $edit_id = (int)$_GET['edit'];
    $stmt = $db->prepare("SELECT * FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $edit_id);
    $stmt->execute();
    $edit_category = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Get all categories with statistics
$categories = $db->query("
    SELECT c.*, 
           COUNT(r.report_id) as report_count,
           SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END) as pending_count
    FROM categories c
    LEFT JOIN e_waste_reports r ON c.category_id = r.category_id
    GROUP BY c.category_id
    ORDER BY 
        CASE c.hazard_level
            WHEN 'high' THEN 1
            WHEN 'medium' THEN 2
            WHEN 'low' THEN 3
        END,
        c.category_name
")->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats = [];
$result = $db->query("
    SELECT 
        COUNT(*) as total_categories,
        SUM(CASE WHEN hazard_level = 'high' THEN 1 ELSE 0 END) as high_hazard,
        SUM(CASE WHEN hazard_level = 'medium' THEN 1 ELSE 0 END) as medium_hazard,
        SUM(CASE WHEN hazard_level = 'low' THEN 1 ELSE 0 END) as low_hazard
    FROM categories
");
$stats = $result->fetch_assoc();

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
                        <small>Admin Panel</small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_users.php">
                                <i class="fas fa-users me-2"></i>Manage Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_reports.php">
                                <i class="fas fa-file-alt me-2"></i>All Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="assign_collection.php">
                                <i class="fas fa-tasks me-2"></i>Assign Collections
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="categories.php">
                                <i class="fas fa-tags me-2"></i>Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports_analytics.php">
                                <i class="fas fa-chart-bar me-2"></i>Analytics
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="system_logs.php">
                                <i class="fas fa-history me-2"></i>System Logs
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
                    <h1 class="h2">Manage E-Waste Categories</h1>
                </div>

                <!-- Messages -->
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

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Total Categories</h6>
                                <h3><?php echo $stats['total_categories']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-danger">
                            <div class="card-body">
                                <h6 class="card-title">High Hazard</h6>
                                <h3><?php echo $stats['high_hazard']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">Medium Hazard</h6>
                                <h3><?php echo $stats['medium_hazard']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Low Hazard</h6>
                                <h3><?php echo $stats['low_hazard']; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Add/Edit Category Form -->
                <div class="card mb-4">
                    <div class="card-header bg-<?php echo $edit_category ? 'primary' : 'success'; ?> text-white">
                        <h5 class="mb-0">
                            <i class="fas fa-<?php echo $edit_category ? 'edit' : 'plus-circle'; ?> me-2"></i>
                            <?php echo $edit_category ? 'Edit Category' : 'Add New Category'; ?>
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <?php if ($edit_category): ?>
                                <input type="hidden" name="category_id" value="<?php echo $edit_category['category_id']; ?>">
                            <?php endif; ?>
                            
                            <div class="col-md-4">
                                <label for="category_name" class="form-label">Category Name</label>
                                <input type="text" class="form-control" id="category_name" name="category_name" 
                                       value="<?php echo $edit_category ? htmlspecialchars($edit_category['category_name']) : ''; ?>" 
                                       placeholder="e.g., Mobile Phones" required>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="hazard_level" class="form-label">Hazard Level</label>
                                <select class="form-select" id="hazard_level" name="hazard_level" required>
                                    <option value="">Select Level</option>
                                    <option value="low" <?php echo $edit_category && $edit_category['hazard_level'] == 'low' ? 'selected' : ''; ?>>Low Hazard</option>
                                    <option value="medium" <?php echo $edit_category && $edit_category['hazard_level'] == 'medium' ? 'selected' : ''; ?>>Medium Hazard</option>
                                    <option value="high" <?php echo $edit_category && $edit_category['hazard_level'] == 'high' ? 'selected' : ''; ?>>High Hazard</option>
                                </select>
                            </div>
                            
                            <div class="col-md-5">
                                <label for="description" class="form-label">Description</label>
                                <div class="input-group">
                                    <input type="text" class="form-control" id="description" name="description" 
                                           value="<?php echo $edit_category ? htmlspecialchars($edit_category['description']) : ''; ?>" 
                                           placeholder="Brief description of this category">
                                    <button type="submit" name="<?php echo $edit_category ? 'edit_category' : 'add_category'; ?>" 
                                            class="btn btn-<?php echo $edit_category ? 'primary' : 'success'; ?>">
                                        <i class="fas fa-<?php echo $edit_category ? 'save' : 'plus'; ?> me-2"></i>
                                        <?php echo $edit_category ? 'Update Category' : 'Add Category'; ?>
                                    </button>
                                </div>
                            </div>
                            
                            <?php if ($edit_category): ?>
                                <div class="col-12">
                                    <a href="categories.php" class="btn btn-outline-secondary">
                                        <i class="fas fa-times"></i> Cancel Edit
                                    </a>
                                </div>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>

                <!-- Categories List -->
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Categories List</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($categories)): ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                No categories found. Click "Add New Category" to create one.
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Category Name</th>
                                            <th>Description</th>
                                            <th>Hazard Level</th>
                                            <th>Total Reports</th>
                                            <th>Pending</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($categories as $category): ?>
                                        <tr>
                                            <td>#<?php echo $category['category_id']; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($category['category_name']); ?></strong>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($category['description'] ?: '-'); ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $category['hazard_level'] == 'high' ? 'danger' : 
                                                        ($category['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?> p-2">
                                                    <i class="fas fa-<?php 
                                                        echo $category['hazard_level'] == 'high' ? 'exclamation-triangle' : 
                                                            ($category['hazard_level'] == 'medium' ? 'exclamation-circle' : 'check-circle'); 
                                                    ?> me-1"></i>
                                                    <?php echo ucfirst($category['hazard_level']); ?> Hazard
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-secondary"><?php echo $category['report_count']; ?></span>
                                            </td>
                                            <td>
                                                <?php if ($category['pending_count'] > 0): ?>
                                                    <span class="badge bg-warning"><?php echo $category['pending_count']; ?> pending</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">None</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="?edit=<?php echo $category['category_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" 
                                                       title="Edit Category">
                                                        <i class="fas fa-edit"></i>
                                                    </a>
                                                    
                                                    <?php if ($category['report_count'] == 0): ?>
                                                        <a href="?delete=<?php echo $category['category_id']; ?>&csrf_token=<?php echo $csrf_token; ?>" 
                                                           class="btn btn-sm btn-outline-danger"
                                                           onclick="return confirm('Are you sure you want to delete this category? This action cannot be undone.')"
                                                           title="Delete Category">
                                                            <i class="fas fa-trash"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <button type="button" 
                                                                class="btn btn-sm btn-outline-secondary" 
                                                                disabled
                                                                title="Cannot delete - has <?php echo $category['report_count']; ?> reports">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    
                                                    <a href="../users/submit_report.php?category=<?php echo $category['category_id']; ?>" 
                                                       class="btn btn-sm btn-outline-info"
                                                       title="View sample reports">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Hazard Level Legend -->
                            <div class="row mt-4">
                                <div class="col-12">
                                    <div class="card bg-light">
                                        <div class="card-body">
                                            <h6 class="card-title">Hazard Level Guidelines</h6>
                                            <div class="row">
                                                <div class="col-md-4">
                                                    <span class="badge bg-danger p-2">High Hazard</span>
                                                    <small class="text-muted d-block mt-1">Contains toxic materials requiring special handling (CRT monitors, batteries, etc.)</small>
                                                </div>
                                                <div class="col-md-4">
                                                    <span class="badge bg-warning p-2">Medium Hazard</span>
                                                    <small class="text-muted d-block mt-1">Contains some hazardous components (printers, computers, etc.)</small>
                                                </div>
                                                <div class="col-md-4">
                                                    <span class="badge bg-success p-2">Low Hazard</span>
                                                    <small class="text-muted d-block mt-1">Minimal hazardous content (cables, keyboards, etc.)</small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.classList.remove('show');
                setTimeout(() => alert.remove(), 300);
            });
        }, 5000);
    </script>
</body>
</html>