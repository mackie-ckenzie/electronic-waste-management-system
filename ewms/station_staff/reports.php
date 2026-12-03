<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Generate Reports';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to generate reports
if (!can('can_generate_reports', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Handle report generation
$report_data = null;
$report_type = isset($_GET['type']) ? $_GET['type'] : 'monthly';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-01');
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

if (isset($_GET['generate'])) {
    switch ($report_type) {
        case 'monthly':
            $query = "
                SELECT 
                    DATE_FORMAT(po.processed_date, '%Y-%m') as month,
                    COUNT(DISTINCT po.outcome_id) as total_items,
                    SUM(po.weight_processed) as total_weight,
                    COUNT(DISTINCT po.recycler_id) as staff_involved,
                    AVG(po.weight_processed) as avg_weight,
                    SUM(CASE WHEN po.processing_method = 'recycled' THEN 1 ELSE 0 END) as recycled_count,
                    SUM(CASE WHEN po.processing_method = 'refurbished' THEN 1 ELSE 0 END) as refurbished_count,
                    SUM(CASE WHEN po.processing_method = 'disposed' THEN 1 ELSE 0 END) as disposed_count,
                    SUM(CASE WHEN po.processing_method = 'donated' THEN 1 ELSE 0 END) as donated_count
                FROM processing_outcomes po
                JOIN assignments a ON po.assignment_id = a.assignment_id
                WHERE a.station_id = ? 
                    AND po.processed_date BETWEEN ? AND ?
                GROUP BY DATE_FORMAT(po.processed_date, '%Y-%m')
                ORDER BY month DESC
            ";
            break;
            
        case 'category':
            $query = "
                SELECT 
                    c.category_name,
                    c.hazard_level,
                    COUNT(DISTINCT po.outcome_id) as total_items,
                    SUM(po.weight_processed) as total_weight,
                    AVG(po.weight_processed) as avg_weight,
                    COUNT(DISTINCT r.user_id) as unique_reporters
                FROM processing_outcomes po
                JOIN assignments a ON po.assignment_id = a.assignment_id
                JOIN e_waste_reports r ON a.report_id = r.report_id
                JOIN categories c ON r.category_id = c.category_id
                WHERE a.station_id = ? 
                    AND po.processed_date BETWEEN ? AND ?
                GROUP BY c.category_id
                ORDER BY total_weight DESC
            ";
            break;
            
        case 'staff':
            $query = "
                SELECT 
                    u.full_name,
                    u.position,
                    COUNT(DISTINCT po.outcome_id) as items_processed,
                    SUM(po.weight_processed) as total_weight,
                    AVG(po.weight_processed) as avg_weight,
                    COUNT(DISTINCT DATE(po.processed_date)) as days_active
                FROM processing_outcomes po
                JOIN assignments a ON po.assignment_id = a.assignment_id
                JOIN users u ON po.recycler_id = u.user_id
                WHERE a.station_id = ? 
                    AND po.processed_date BETWEEN ? AND ?
                GROUP BY po.recycler_id
                ORDER BY total_weight DESC
            ";
            break;
            
        case 'daily':
            $query = "
                SELECT 
                    DATE(po.processed_date) as process_date,
                    COUNT(DISTINCT po.outcome_id) as total_items,
                    SUM(po.weight_processed) as total_weight,
                    COUNT(DISTINCT po.recycler_id) as staff_count,
                    COUNT(DISTINCT r.user_id) as reporter_count
                FROM processing_outcomes po
                JOIN assignments a ON po.assignment_id = a.assignment_id
                JOIN e_waste_reports r ON a.report_id = r.report_id
                WHERE a.station_id = ? 
                    AND po.processed_date BETWEEN ? AND ?
                GROUP BY DATE(po.processed_date)
                ORDER BY process_date DESC
            ";
            break;
    }
    
    $stmt = $db->prepare($query);
    $stmt->bind_param("iss", $station_id, $date_from, $date_to);
    $stmt->execute();
    $report_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    $summary_query = "
        SELECT 
            COUNT(DISTINCT po.outcome_id) as total_items,
            SUM(po.weight_processed) as total_weight,
            COUNT(DISTINCT po.recycler_id) as total_staff,
            COUNT(DISTINCT r.user_id) as total_reporters,
            AVG(po.weight_processed) as avg_weight
        FROM processing_outcomes po
        JOIN assignments a ON po.assignment_id = a.assignment_id
        JOIN e_waste_reports r ON a.report_id = r.report_id
        WHERE a.station_id = ? AND po.processed_date BETWEEN ? AND ?
    ";
    $sum_stmt = $db->prepare($summary_query);
    $sum_stmt->bind_param("iss", $station_id, $date_from, $date_to);
    $sum_stmt->execute();
    $summary = $sum_stmt->get_result()->fetch_assoc();
}

$current_page_file = basename($_SERVER['PHP_SELF']);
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .report-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
            border-left: 4px solid #1b8368;
        }
        .summary-stat {
            background: linear-gradient(135deg, #f8f9fa, #ffffff);
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            border: 1px solid #e9ecef;
        }
        .summary-stat h3 {
            color: #1b8368;
            margin: 5px 0 0;
        }
        .export-btn {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 1000;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Generate Reports</h1>
                </div>

                <div class="report-card">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Report Type</label>
                            <select name="type" class="form-select">
                                <option value="monthly" <?php echo $report_type == 'monthly' ? 'selected' : ''; ?>>Monthly Summary</option>
                                <option value="daily" <?php echo $report_type == 'daily' ? 'selected' : ''; ?>>Daily Breakdown</option>
                                <option value="category" <?php echo $report_type == 'category' ? 'selected' : ''; ?>>By Category</option>
                                <option value="staff" <?php echo $report_type == 'staff' ? 'selected' : ''; ?>>Staff Performance</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">To Date</label>
                            <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>" required>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" name="generate" value="1" class="btn btn-primary-ewms w-100">
                                <i class="fas fa-chart-bar me-2"></i>Generate Report
                            </button>
                        </div>
                    </form>
                </div>

                <?php if ($report_data !== null): ?>
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="summary-stat">
                                <i class="fas fa-recycle fa-2x text-success mb-2"></i>
                                <small class="text-muted">Total Items</small>
                                <h3><?php echo $summary['total_items'] ?? 0; ?></h3>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-stat">
                                <i class="fas fa-weight fa-2x text-success mb-2"></i>
                                <small class="text-muted">Total Weight</small>
                                <h3><?php echo round((float)($summary['total_weight'] ?? 0)); ?> kg</h3>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-stat">
                                <i class="fas fa-users fa-2x text-success mb-2"></i>
                                <small class="text-muted">Staff Involved</small>
                                <h3><?php echo $summary['total_staff'] ?? 0; ?></h3>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="summary-stat">
                                <i class="fas fa-user-friends fa-2x text-success mb-2"></i>
                                <small class="text-muted">Avg Weight/Item</small>
                                <h3><?php echo round((float)($summary['avg_weight'] ?? 0), 2); ?> kg</h3>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-4">
                        <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                            <h5 class="mb-0">
                                <i class="fas fa-<?php 
                                    echo $report_type == 'monthly' ? 'calendar' : 
                                        ($report_type == 'daily' ? 'clock' : 
                                        ($report_type == 'category' ? 'tags' : 'user')); 
                                ?> me-2"></i>
                                <?php 
                                echo $report_type == 'monthly' ? 'Monthly Summary' : 
                                    ($report_type == 'daily' ? 'Daily Breakdown' : 
                                    ($report_type == 'category' ? 'Category Analysis' : 'Staff Performance')); 
                                ?>
                            </h5>
                            <button class="btn btn-sm btn-light" onclick="exportToCSV()">
                                <i class="fas fa-download me-1"></i> Export CSV
                            </button>
                        </div>
                        <div class="card-body">
                            <?php if (empty($report_data)): ?>
                                <p class="text-muted text-center py-4">No data available for selected period.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover" id="reportTable">
                                        <thead>
                                            32
                                                <?php if ($report_type == 'monthly'): ?>
                                                    <th>Month</th>
                                                    <th>Items</th>
                                                    <th>Weight (kg)</th>
                                                    <th>Staff</th>
                                                    <th>Recycled</th>
                                                    <th>Refurbished</th>
                                                    <th>Disposed</th>
                                                    <th>Donated</th>
                                                <?php elseif ($report_type == 'daily'): ?>
                                                    <th>Date</th>
                                                    <th>Items</th>
                                                    <th>Weight (kg)</th>
                                                    <th>Staff</th>
                                                    <th>Reporters</th>
                                                <?php elseif ($report_type == 'category'): ?>
                                                    <th>Category</th>
                                                    <th>Hazard Level</th>
                                                    <th>Items</th>
                                                    <th>Weight (kg)</th>
                                                    <th>Avg Weight</th>
                                                    <th>Unique Reporters</th>
                                                <?php elseif ($report_type == 'staff'): ?>
                                                    <th>Staff Name</th>
                                                    <th>Position</th>
                                                    <th>Items</th>
                                                    <th>Weight (kg)</th>
                                                    <th>Avg Weight</th>
                                                    <th>Days Active</th>
                                                <?php endif; ?>
                                            </thead>
                                        <tbody>
                                            <?php foreach ($report_data as $row): ?>
                                                <tr>
                                                    <?php if ($report_type == 'monthly'): ?>
                                                        <td><?php echo date('M Y', strtotime($row['month'] . '-01')); ?></td>
                                                        <td><?php echo $row['total_items']; ?></td>
                                                        <td><?php echo round((float)($row['total_weight'] ?? 0)); ?></td>
                                                        <td><?php echo $row['staff_involved']; ?></td>
                                                        <td><?php echo $row['recycled_count']; ?></td>
                                                        <td><?php echo $row['refurbished_count']; ?></td>
                                                        <td><?php echo $row['disposed_count']; ?></td>
                                                        <td><?php echo $row['donated_count']; ?></td>
                                                    <?php elseif ($report_type == 'daily'): ?>
                                                        <td><?php echo formatDate($row['process_date'], 'd M Y'); ?></td>
                                                        <td><?php echo $row['total_items']; ?></td>
                                                        <td><?php echo round((float)($row['total_weight'] ?? 0)); ?></td>
                                                        <td><?php echo $row['staff_count']; ?></td>
                                                        <td><?php echo $row['reporter_count']; ?></td>
                                                    <?php elseif ($report_type == 'category'): ?>
                                                        <td><?php echo htmlspecialchars($row['category_name']); ?></td>
                                                        <td>
                                                            <span class="badge bg-<?php 
                                                                echo $row['hazard_level'] == 'high' ? 'danger' : 
                                                                    ($row['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                            ?>">
                                                                <?php echo ucfirst($row['hazard_level']); ?>
                                                            </span>
                                                        </td>
                                                        <td><?php echo $row['total_items']; ?></td>
                                                        <td><?php echo round((float)($row['total_weight'] ?? 0)); ?></td>
                                                        <td><?php echo round((float)($row['avg_weight'] ?? 0), 2); ?></td>
                                                        <td><?php echo $row['unique_reporters']; ?></td>
                                                    <?php elseif ($report_type == 'staff'): ?>
                                                        <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                                        <td><?php echo ucfirst(str_replace('_', ' ', $row['position'])); ?></td>
                                                        <td><?php echo $row['items_processed']; ?></td>
                                                        <td><?php echo round((float)($row['total_weight'] ?? 0)); ?></td>
                                                        <td><?php echo round((float)($row['avg_weight'] ?? 0), 2); ?></td>
                                                        <td><?php echo $row['days_active']; ?></td>
                                                    <?php endif; ?>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header bg-info text-white">
                            <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Visual Analysis</h5>
                        </div>
                        <div class="card-body">
                            <canvas id="reportChart" style="max-height: 400px;"></canvas>
                        </div>
                    </div>

                    <script>
                        const ctx = document.getElementById('reportChart').getContext('2d');
                        const reportData = <?php echo json_encode($report_data); ?>;
                        
                        let labels = [];
                        let values = [];
                        
                        <?php if ($report_type == 'monthly'): ?>
                            labels = reportData.map(d => d.month);
                            values = reportData.map(d => d.total_weight);
                            new Chart(ctx, {
                                type: 'bar',
                                data: {
                                    labels: labels,
                                    datasets: [{
                                        label: 'Weight Processed (kg)',
                                        data: values,
                                        backgroundColor: '#1b8368'
                                    }]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false
                                }
                            });
                        <?php elseif ($report_type == 'category'): ?>
                            labels = reportData.map(d => d.category_name);
                            values = reportData.map(d => d.total_weight);
                            new Chart(ctx, {
                                type: 'pie',
                                data: {
                                    labels: labels,
                                    datasets: [{
                                        data: values,
                                        backgroundColor: ['#1b8368', '#28a745', '#ffc107', '#dc3545', '#17a2b8']
                                    }]
                                }
                            });
                        <?php elseif ($report_type == 'staff'): ?>
                            labels = reportData.map(d => d.full_name);
                            values = reportData.map(d => d.total_weight);
                            new Chart(ctx, {
                                type: 'bar',
                                data: {
                                    labels: labels,
                                    datasets: [{
                                        label: 'Weight Processed (kg)',
                                        data: values,
                                        backgroundColor: '#1b8368'
                                    }]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    indexAxis: 'y'
                                }
                            });
                        <?php endif; ?>
                        
                        function exportToCSV() {
                            const table = document.getElementById('reportTable');
                            const rows = table.querySelectorAll('tr');
                            let csv = [];
                            
                            rows.forEach(row => {
                                const cells = row.querySelectorAll('td, th');
                                const rowData = [];
                                cells.forEach(cell => {
                                    rowData.push('"' + cell.innerText.replace(/"/g, '""') + '"');
                                });
                                csv.push(rowData.join(','));
                            });
                            
                            const blob = new Blob([csv.join('\n')], { type: 'text/csv' });
                            const url = window.URL.createObjectURL(blob);
                            const a = document.createElement('a');
                            a.href = url;
                            a.download = 'station_report_<?php echo date('Y-m-d'); ?>.csv';
                            a.click();
                        }
                    </script>
                <?php endif; ?>

                <div class="export-btn">
                    <a href="reports.php" class="btn btn-outline-secondary btn-lg rounded-circle shadow">
                        <i class="fas fa-redo-alt"></i>
                    </a>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>