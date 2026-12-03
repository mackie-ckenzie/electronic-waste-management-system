<?php
require_once '../includes/functions.php';
requireRole('admin');

$db = getDB();
$type = $_GET['type'] ?? 'summary';
$start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
$end_date = $_GET['end_date'] ?? date('Y-m-d');

// Set headers for CSV download
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="ewms_report_' . $type . '_' . date('Y-m-d') . '.csv"');

// Create output stream
$output = fopen('php://output', 'w');

switch ($type) {
    case 'summary':
        // Export summary data
        fputcsv($output, ['Report Type', 'Value']);
        
        // Total reports
        $result = $db->query("SELECT COUNT(*) as count FROM e_waste_reports");
        $row = $result->fetch_assoc();
        fputcsv($output, ['Total Reports', $row['count']]);
        
        // Reports by status
        fputcsv($output, []);
        fputcsv($output, ['Reports by Status']);
        $result = $db->query("SELECT status, COUNT(*) as count FROM e_waste_reports GROUP BY status");
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [ucfirst($row['status']), $row['count']]);
        }
        
        // User statistics
        fputcsv($output, []);
        fputcsv($output, ['User Statistics']);
        $result = $db->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN user_type = 'household' THEN 1 ELSE 0 END) as households,
                SUM(CASE WHEN user_type = 'agent' THEN 1 ELSE 0 END) as agents,
                SUM(CASE WHEN user_type = 'recycler' THEN 1 ELSE 0 END) as recyclers
            FROM users WHERE user_type != 'admin'
        ");
        $row = $result->fetch_assoc();
        fputcsv($output, ['Total Users', $row['total']]);
        fputcsv($output, ['Households', $row['households']]);
        fputcsv($output, ['Agents', $row['agents']]);
        fputcsv($output, ['Recyclers', $row['recyclers']]);
        break;
        
    case 'detailed':
        // Export detailed daily report
        fputcsv($output, ['Date', 'Total Reports', 'Pending', 'Assigned', 'Collected', 'Processed', 'Cancelled']);
        
        $stmt = $db->prepare("
            SELECT 
                DATE(created_at) as report_date,
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
                SUM(CASE WHEN status = 'collected' THEN 1 ELSE 0 END) as collected,
                SUM(CASE WHEN status = 'processed' THEN 1 ELSE 0 END) as processed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
            FROM e_waste_reports
            WHERE DATE(created_at) BETWEEN ? AND ?
            GROUP BY DATE(created_at)
            ORDER BY report_date DESC
        ");
        $stmt->bind_param("ss", $start_date, $end_date);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            fputcsv($output, [
                $row['report_date'],
                $row['total'],
                $row['pending'],
                $row['assigned'],
                $row['collected'],
                $row['processed'],
                $row['cancelled']
            ]);
        }
        break;
        
    case 'agents':
        // Export agent performance
        fputcsv($output, ['Agent Name', 'Email', 'Total Assignments', 'Completed', 'Pending', 'In Progress', 'Failed', 'Completion Rate (%)']);
        
        $result = $db->query("
            SELECT 
                u.full_name,
                u.email,
                COUNT(a.assignment_id) as total,
                SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN a.status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN a.status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN a.status = 'failed' THEN 1 ELSE 0 END) as failed
            FROM users u
            LEFT JOIN assignments a ON u.user_id = a.agent_id
            WHERE u.user_type = 'agent' AND u.is_active = 1
            GROUP BY u.user_id
            ORDER BY completed DESC
        ");
        
        while ($row = $result->fetch_assoc()) {
            $completion_rate = $row['total'] > 0 ? round(($row['completed'] / $row['total']) * 100, 1) : 0;
            fputcsv($output, [
                $row['full_name'],
                $row['email'],
                $row['total'],
                $row['completed'],
                $row['pending'],
                $row['in_progress'],
                $row['failed'],
                $completion_rate . '%'
            ]);
        }
        break;
}

fclose($output);
exit();
?>