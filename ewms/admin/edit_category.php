<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: categories.php');
    exit();
}

$category_id = (int)$_GET['id'];
$db = getDB();
$error = '';
$success = '';

// Get category details
$stmt = $db->prepare("SELECT * FROM categories WHERE category_id = ?");
$stmt->bind_param("i", $category_id);
$stmt->execute();
$category = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$category) {
    header('Location: categories.php');
    exit();
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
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
                $update_stmt = $db->prepare("UPDATE categories SET category_name = ?, description = ?, hazard_level = ? WHERE category_id = ?");
                $update_stmt->bind_param("sssi", $category_name, $description, $hazard_level, $category_id);
                
                if ($update_stmt->execute()) {
                    $_SESSION['success'] = 'Category updated successfully!';
                    logActivity($_SESSION['user_id'], 'CATEGORY_UPDATED', "Updated category ID: $category_id");
                    header('Location: categories.php');
                    exit();
                } else {
                    $error = 'Failed to update category.';
                }
                $update_stmt->close();
            }
            $check_stmt->close();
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
    <title>Edit Category - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar (same as categories.php) -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <!-- ... sidebar content ... -->
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Edit Category</h1>
                    <a href="categories.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Categories
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><?php echo htmlspecialchars($category['category_name']); ?></h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="mb-3">
                                <label for="category_name" class="form-label">Category Name</label>
                                <input type="text" class="form-control" id="category_name" name="category_name" 
                                       value="<?php echo htmlspecialchars($category['category_name']); ?>" required>
                            </div>
                            
                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($category['description']); ?></textarea>
                            </div>
                            
                            <div class="mb-3">
                                <label for="hazard_level" class="form-label">Hazard Level</label>
                                <select class="form-select" id="hazard_level" name="hazard_level" required>
                                    <option value="low" <?php echo $category['hazard_level'] == 'low' ? 'selected' : ''; ?>>Low Hazard</option>
                                    <option value="medium" <?php echo $category['hazard_level'] == 'medium' ? 'selected' : ''; ?>>Medium Hazard</option>
                                    <option value="high" <?php echo $category['hazard_level'] == 'high' ? 'selected' : ''; ?>>High Hazard</option>
                                </select>
                            </div>
                            
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i> Update Category
                            </button>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>