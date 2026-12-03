<?php
require_once '../includes/functions.php';
requireRole('agent');

$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get filter parameters (same as collection_history.php)
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$hazard_filter = isset($_GET['hazard']) ? sanitize($_GET['hazard']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Build query (same as collection_history.php)
$where_clauses = ["a.agent_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if (!empty($search)) {
    $where_clauses[] = "(c.category_name LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR r.pickup_address LIKE ? OR a.completion_notes LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term, $search_term]);
    $types .= "sssss";
}

if (!empty($status_filter)) {
    $where_clauses[] = "a.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if (!empty($hazard_filter)) {
    $where_clauses[] = "c.hazard_level = ?";
    $params[] = $hazard_filter;
    $types .= "s";
}

if (!empty($date_from)) {
    $where_clauses[] = "DATE(a.completed_date) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if (!empty($date_to)) {
    $where_clauses[] = "DATE(a.completed_date) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$where_clauses[] = "a.status IN ('completed', 'failed')";
$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get all records for export (no pagination)
$sql = "
    SELECT 
        a.assignment_id,
        a.status,
        a.assigned_date,
        a.completed_date,
        a.completion_notes,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.email as reporter_email,
        u.address as reporter_address,
        TIMESTAMPDIFF(HOUR, a.assigned_date, a.completed_date) as hours_to_complete,
        po.processing_method,
        po.certificate_number,
        recycler.full_name as recycler_name
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    LEFT JOIN processing_outcomes po ON a.assignment_id = po.assignment_id
    LEFT JOIN users recycler ON po.recycler_id = recycler.user_id
    $where_sql
    ORDER BY a.completed_date DESC
";

$stmt = $db->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$records = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Set headers for CSV download
$filename = 'collection_history_' . date('Y-m-d_His') . '.csv';
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// Create output stream
$output = fopen('php://output', 'w');

// Add UTF-8 BOM for Excel compatibility
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// Add headers
fputcsv($output, [
    'Assignment ID',
    'Report ID',
    'Status',
    'Assigned Date',
    'Completed Date',
    'Category',
    'Hazard Level',
    'Quantity',
    'Unit',
    'Description',
    'Pickup Address',
    'Reporter Name',
    'Reporter Phone',
    'Reporter Email',
    'Reporter Address',
    'Hours to Complete',
    'Completion Notes',
    'Processing Method',
    'Certificate Number',
    'Recycler Name'
]);

// Add data rows
foreach ($records as $record) {
    fputcsv($output, [
        $record['assignment_id'],
        $record['report_id'],
        $record['status'],
        $record['assigned_date'],
        $record['completed_date'],
        $record['category_name'],
        $record['hazard_level'],
        $record['quantity'],
        $record['quantity_unit'],
        $record['description'],
        $record['pickup_address'],
        $record['reporter_name'],
        $record['reporter_phone'],
        $record['reporter_email'],
        $record['reporter_address'],
        $record['hours_to_complete'] ? round($record['hours_to_complete'], 1) : '',
        $record['completion_notes'],
        $record['processing_method'],
        $record['certificate_number'],
        $record['recycler_name']
    ]);
}

// Add summary section
fputcsv($output, []); // Empty line
fputcsv($output, ['SUMMARY STATISTICS']);
fputcsv($output, ['Generated:', date('Y-m-d H:i:s')]);
fputcsv($output, ['Agent:', $user['full_name']]);
fputcsv($output, ['Total Records:', count($records)]);

// Calculate success rate
$completed = count(array_filter($records, function($r) { return $r['status'] == 'completed'; }));
$success_rate = count($records) > 0 ? round(($completed / count($records)) * 100, 1) : 0;
fputcsv($output, ['Success Rate:', $success_rate . '%']);

fclose($output);
exit();
?>