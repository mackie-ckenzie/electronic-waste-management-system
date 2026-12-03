<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Reports & Analytics';
$db = getDB();

// Get date range from request (default: last 30 days)
$end_date = date('Y-m-d');
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$report_type = isset($_GET['report_type']) ? $_GET['report_type'] : 'summary';

// Fetch summary statistics
$stats = [];

// Total reports
$result = $db->query("SELECT COUNT(*) as total FROM e_waste_reports");
$stats['total_reports'] = $result->fetch_assoc()['total'];

// Reports by status
$result = $db->query("
    SELECT status, COUNT(*) as count 
    FROM e_waste_reports 
    GROUP BY status
");
while ($row = $result->fetch_assoc()) {
    $stats['reports_by_status'][$row['status']] = $row['count'];
}

// Reports by category
$result = $db->query("
    SELECT c.category_name, COUNT(*) as count 
    FROM e_waste_reports r
    JOIN categories c ON r.category_id = c.category_id
    GROUP BY c.category_id
    ORDER BY count DESC
    LIMIT 5
");
$stats['reports_by_category'] = $result->fetch_all(MYSQLI_ASSOC);

// User statistics
$result = $db->query("
    SELECT 
        COUNT(*) as total_users,
        SUM(CASE WHEN user_type = 'household' THEN 1 ELSE 0 END) as households,
        SUM(CASE WHEN user_type = 'agent' THEN 1 ELSE 0 END) as agents,
        SUM(CASE WHEN user_type = 'recycler' THEN 1 ELSE 0 END) as recyclers
    FROM users
    WHERE user_type != 'admin'
");
$stats['users'] = $result->fetch_assoc();

// Collection performance
$result = $db->query("
    SELECT 
        AVG(TIMESTAMPDIFF(HOUR, r.created_at, a.completed_date)) as avg_collection_time,
        COUNT(DISTINCT a.agent_id) as active_agents,
        SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed_collections
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    WHERE a.completed_date IS NOT NULL
");
$stats['collection_performance'] = $result->fetch_assoc();

// Monthly trend data (last 6 months)
$trend_data = [];
for ($i = 5; $i >= 0; $i--) {
    $month = date('Y-m', strtotime("-$i months"));
    $month_start = date('Y-m-01', strtotime("-$i months"));
    $month_end = date('Y-m-t', strtotime("-$i months"));
    
    $stmt = $db->prepare("
        SELECT COUNT(*) as count 
        FROM e_waste_reports 
        WHERE created_at BETWEEN ? AND ?
    ");
    $stmt->bind_param("ss", $month_start, $month_end);
    $stmt->execute();
    $count = $stmt->get_result()->fetch_assoc()['count'];
    
    $trend_data[] = [
        'month' => date('M Y', strtotime($month)),
        'count' => $count
    ];
}

// Agent performance
$agent_performance = $db->query("
    SELECT 
        u.user_id,
        u.full_name,
        u.email,
        COUNT(a.assignment_id) as total_assignments,
        SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) as pending,
        ROUND(AVG(CASE WHEN a.completed_date IS NOT NULL 
            THEN TIMESTAMPDIFF(HOUR, a.assigned_date, a.completed_date) 
            ELSE NULL END), 1) as avg_completion_hours
    FROM users u
    LEFT JOIN assignments a ON u.user_id = a.agent_id
    WHERE u.user_type = 'agent' AND u.is_active = 1
    GROUP BY u.user_id
    ORDER BY completed DESC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

// Get date range data for detailed report
$date_range_data = [];
if ($report_type == 'detailed') {
    $stmt = $db->prepare("
        SELECT 
            DATE(r.created_at) as report_date,
            COUNT(*) as total_reports,
            SUM(CASE WHEN r.status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN r.status = 'assigned' THEN 1 ELSE 0 END) as assigned,
            SUM(CASE WHEN r.status = 'collected' THEN 1 ELSE 0 END) as collected,
            SUM(CASE WHEN r.status = 'processed' THEN 1 ELSE 0 END) as processed
        FROM e_waste_reports r
        WHERE DATE(r.created_at) BETWEEN ? AND ?
        GROUP BY DATE(r.created_at)
        ORDER BY report_date DESC
    ");
    $stmt->bind_param("ss", $start_date, $end_date);
    $stmt->execute();
    $date_range_data = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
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
                            <a class="nav-link" href="categories.php">
                                <i class="fas fa-tags me-2"></i>Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="reports_analytics.php">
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
                    <h1 class="h2">Reports & Analytics</h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-primary" onclick="exportToPDF()">
                            <i class="fas fa-file-pdf"></i> Export PDF
                        </button>
                        <button class="btn btn-outline-success" onclick="exportToCSV()">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </button>
                        <button class="btn btn-outline-secondary" onclick="window.print()">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>

                <!-- Report Type Tabs -->
                <ul class="nav nav-tabs mb-4">
                    <li class="nav-item">
                        <a class="nav-link <?php echo $report_type == 'summary' ? 'active' : ''; ?>" 
                           href="?report_type=summary">Summary Dashboard</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $report_type == 'detailed' ? 'active' : ''; ?>" 
                           href="?report_type=detailed">Detailed Report</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $report_type == 'agents' ? 'active' : ''; ?>" 
                           href="?report_type=agents">Agent Performance</a>
                    </li>
                </ul>

                <?php if ($report_type == 'summary'): ?>
                    <!-- Summary Dashboard -->
                    
                    <!-- Key Metrics Cards -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card text-white bg-primary">
                                <div class="card-body">
                                    <h6 class="card-title">Total Reports</h6>
                                    <h2><?php echo $stats['total_reports']; ?></h2>
                                    <small>All time</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card text-white bg-success">
                                <div class="card-body">
                                    <h6 class="card-title">Total Users</h6>
                                    <h2><?php echo $stats['users']['total_users']; ?></h2>
                                    <small>
                                        H:<?php echo $stats['users']['households']; ?> 
                                        A:<?php echo $stats['users']['agents']; ?> 
                                        R:<?php echo $stats['users']['recyclers']; ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card text-white bg-info">
                                <div class="card-body">
                                    <h6 class="card-title">Active Agents</h6>
                                    <h2><?php echo $stats['collection_performance']['active_agents'] ?? 0; ?></h2>
                                    <small>Currently active</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card text-white bg-warning">
                                <div class="card-body">
                                    <h6 class="card-title">Avg Collection Time</h6>
                                    <h2><?php echo round($stats['collection_performance']['avg_collection_time'] ?? 0); ?>h</h2>
                                    <small>From report to collection</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Charts Row -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Reports by Status</h5>
                                </div>
                                <div class="card-body">
                                    <canvas id="statusChart" style="height: 300px;"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Monthly Trend (Last 6 Months)</h5>
                                </div>
                                <div class="card-body">
                                    <canvas id="trendChart" style="height: 300px;"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">Top Categories</h5>
                                </div>
                                <div class="card-body">
                                    <canvas id="categoryChart" style="height: 300px;"></canvas>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card">
                                <div class="card-header">
                                    <h5 class="mb-0">User Distribution</h5>
                                </div>
                                <div class="card-body">
                                    <canvas id="userChart" style="height: 300px;"></canvas>
                                </div>
                            </div>
                        </div>
                    </div>

                    <script>
                        // Status Chart
                        new Chart(document.getElementById('statusChart'), {
                            type: 'doughnut',
                            data: {
                                labels: ['Pending', 'Assigned', 'Collected', 'Processed', 'Cancelled'],
                                datasets: [{
                                    data: [
                                        <?php echo $stats['reports_by_status']['pending'] ?? 0; ?>,
                                        <?php echo $stats['reports_by_status']['assigned'] ?? 0; ?>,
                                        <?php echo $stats['reports_by_status']['collected'] ?? 0; ?>,
                                        <?php echo $stats['reports_by_status']['processed'] ?? 0; ?>,
                                        <?php echo $stats['reports_by_status']['cancelled'] ?? 0; ?>
                                    ],
                                    backgroundColor: [
                                        '#ffc107',
                                        '#17a2b8',
                                        '#007bff',
                                        '#28a745',
                                        '#dc3545'
                                    ]
                                }]
                            }
                        });

                        // Trend Chart
                        new Chart(document.getElementById('trendChart'), {
                            type: 'line',
                            data: {
                                labels: <?php echo json_encode(array_column($trend_data, 'month')); ?>,
                                datasets: [{
                                    label: 'Reports',
                                    data: <?php echo json_encode(array_column($trend_data, 'count')); ?>,
                                    borderColor: '#28a745',
                                    tension: 0.1
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false
                            }
                        });

                        // Category Chart
                        new Chart(document.getElementById('categoryChart'), {
                            type: 'bar',
                            data: {
                                labels: <?php echo json_encode(array_column($stats['reports_by_category'], 'category_name')); ?>,
                                datasets: [{
                                    label: 'Number of Reports',
                                    data: <?php echo json_encode(array_column($stats['reports_by_category'], 'count')); ?>,
                                    backgroundColor: '#17a2b8'
                                }]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false
                            }
                        });

                        // User Chart
                        new Chart(document.getElementById('userChart'), {
                            type: 'pie',
                            data: {
                                labels: ['Households', 'Agents', 'Recyclers'],
                                datasets: [{
                                    data: [
                                        <?php echo $stats['users']['households'] ?? 0; ?>,
                                        <?php echo $stats['users']['agents'] ?? 0; ?>,
                                        <?php echo $stats['users']['recyclers'] ?? 0; ?>
                                    ],
                                    backgroundColor: ['#007bff', '#ffc107', '#28a745']
                                }]
                            }
                        });
                    </script>

                <?php elseif ($report_type == 'detailed'): ?>
                    <!-- Detailed Report -->
                    
                    <!-- Date Range Filter -->
                    <div class="card mb-4">
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <input type="hidden" name="report_type" value="detailed">
                                <div class="col-md-4">
                                    <label for="start_date" class="form-label">Start Date</label>
                                    <input type="date" class="form-control" id="start_date" name="start_date" 
                                           value="<?php echo $start_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label for="end_date" class="form-label">End Date</label>
                                    <input type="date" class="form-control" id="end_date" name="end_date" 
                                           value="<?php echo $end_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-4 d-flex align-items-end">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="fas fa-filter"></i> Apply Filter
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Summary for Selected Period -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Total Reports</h6>
                                    <h3><?php echo array_sum(array_column($date_range_data, 'total_reports')); ?></h3>
                                    <small><?php echo $start_date; ?> to <?php echo $end_date; ?></small>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Pending</h6>
                                    <h3 class="text-warning"><?php echo array_sum(array_column($date_range_data, 'pending')); ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Assigned</h6>
                                    <h3 class="text-info"><?php echo array_sum(array_column($date_range_data, 'assigned')); ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Processed</h6>
                                    <h3 class="text-success"><?php echo array_sum(array_column($date_range_data, 'processed')); ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Detailed Table -->
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Daily Report Details</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($date_range_data)): ?>
                                <p class="text-muted text-center">No data available for the selected period.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Date</th>
                                                <th>Total Reports</th>
                                                <th>Pending</th>
                                                <th>Assigned</th>
                                                <th>Collected</th>
                                                <th>Processed</th>
                                                <th>Completion Rate</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($date_range_data as $day): ?>
                                            <tr>
                                                <td><?php echo formatDate($day['report_date'], 'd M Y'); ?></td>
                                                <td><strong><?php echo $day['total_reports']; ?></strong></td>
                                                <td class="text-warning"><?php echo $day['pending']; ?></td>
                                                <td class="text-info"><?php echo $day['assigned']; ?></td>
                                                <td class="text-primary"><?php echo $day['collected']; ?></td>
                                                <td class="text-success"><?php echo $day['processed']; ?></td>
                                                <td>
                                                    <?php 
                                                    $rate = $day['total_reports'] > 0 
                                                        ? round(($day['processed'] / $day['total_reports']) * 100, 1) 
                                                        : 0;
                                                    ?>
                                                    <div class="progress">
                                                        <div class="progress-bar bg-success" style="width: <?php echo $rate; ?>%">
                                                            <?php echo $rate; ?>%
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php elseif ($report_type == 'agents'): ?>
                    <!-- Agent Performance Report -->
                    
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">Agent Performance Metrics</h5>
                        </div>
                        <div class="card-body">
                            <?php if (empty($agent_performance)): ?>
                                <p class="text-muted text-center">No agents found.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Agent</th>
                                                <th>Email</th>
                                                <th>Total Assignments</th>
                                                <th>Completed</th>
                                                <th>Pending</th>
                                                <th>Completion Rate</th>
                                                <th>Avg Time (hrs)</th>
                                                <th>Performance</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($agent_performance as $agent): ?>
                                            <tr>
                                                <td><strong><?php echo htmlspecialchars($agent['full_name']); ?></strong></td>
                                                <td><?php echo htmlspecialchars($agent['email']); ?></td>
                                                <td><?php echo $agent['total_assignments']; ?></td>
                                                <td class="text-success"><?php echo $agent['completed']; ?></td>
                                                <td class="text-warning"><?php echo $agent['pending']; ?></td>
                                                <td>
                                                    <?php 
                                                    $completion_rate = $agent['total_assignments'] > 0 
                                                        ? round(($agent['completed'] / $agent['total_assignments']) * 100, 1) 
                                                        : 0;
                                                    ?>
                                                    <span class="badge bg-<?php 
                                                        echo $completion_rate >= 80 ? 'success' : 
                                                            ($completion_rate >= 50 ? 'warning' : 'danger'); 
                                                    ?>">
                                                        <?php echo $completion_rate; ?>%
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php echo $agent['avg_completion_hours'] ? round($agent['avg_completion_hours'], 1) . 'h' : '-'; ?>
                                                </td>
                                                <td>
                                                    <div class="progress" style="height: 20px;">
                                                        <div class="progress-bar bg-<?php 
                                                            echo $completion_rate >= 80 ? 'success' : 
                                                                ($completion_rate >= 50 ? 'warning' : 'danger'); 
                                                        ?>" style="width: <?php echo $completion_rate; ?>%">
                                                            <?php echo $completion_rate; ?>%
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>

                                <!-- Agent Performance Summary -->
                                <div class="row mt-4">
                                    <div class="col-md-4">
                                        <div class="card bg-success text-white">
                                            <div class="card-body">
                                                <h6>Top Performer</h6>
                                                <?php 
                                                $top_agent = array_reduce($agent_performance, function($carry, $item) {
                                                    if (!$carry) return $item;
                                                    $carry_rate = $carry['total_assignments'] > 0 ? ($carry['completed'] / $carry['total_assignments']) : 0;
                                                    $item_rate = $item['total_assignments'] > 0 ? ($item['completed'] / $item['total_assignments']) : 0;
                                                    return $item_rate > $carry_rate ? $item : $carry;
                                                });
                                                ?>
                                                <h5><?php echo htmlspecialchars($top_agent['full_name']); ?></h5>
                                                <small><?php echo $top_agent['completed']; ?> completed assignments</small>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="card bg-info text-white">
                                            <div class="card-body">
                                                <h6>Average Completion Rate</h6>
                                                <?php 
                                                $avg_rate = array_reduce($agent_performance, function($sum, $item) {
                                                    return $sum + ($item['total_assignments'] > 0 ? ($item['completed'] / $item['total_assignments']) : 0);
                                                }, 0);
                                                $avg_rate = count($agent_performance) > 0 ? round(($avg_rate / count($agent_performance)) * 100, 1) : 0;
                                                ?>
                                                <h5><?php echo $avg_rate; ?>%</h5>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="card bg-warning text-white">
                                            <div class="card-body">
                                                <h6>Total Pending</h6>
                                                <h5><?php echo array_sum(array_column($agent_performance, 'pending')); ?></h5>
                                                <small>Awaiting collection</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function exportToPDF() {
            // In a real implementation, you'd use a library like jsPDF
            // For now, we'll use the browser's print functionality
            window.print();
        }

        function exportToCSV() {
            // Get current report type
            const reportType = '<?php echo $report_type; ?>';
            window.location.href = `export_report.php?type=${reportType}&start_date=<?php echo $start_date; ?>&end_date=<?php echo $end_date; ?>`;
        }

        // Validate date range
        document.querySelector('form')?.addEventListener('submit', function(e) {
            const start = new Date(document.getElementById('start_date').value);
            const end = new Date(document.getElementById('end_date').value);
            
            if (start > end) {
                e.preventDefault();
                alert('Start date must be before end date');
            }
        });
    </script>
</body>
</html>