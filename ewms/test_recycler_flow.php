<?php
require_once 'includes/functions.php';

echo "<h1>🔍 Testing Recycler Visibility Flow</h1>";

$db = getDB();

// Test 1: Check if there are any collected items
echo "<h2>Test 1: Check for collected items</h2>";
$result = $db->query("
    SELECT 
        r.report_id,
        r.status as report_status,
        r.quantity,
        r.quantity_unit,
        a.assignment_id,
        a.status as assignment_status,
        a.completed_date
    FROM e_waste_reports r
    LEFT JOIN assignments a ON r.report_id = a.report_id
    WHERE r.status = 'collected'
    ORDER BY r.updated_at DESC
");

if ($result->num_rows > 0) {
    echo "<p style='color: green;'>✅ Found " . $result->num_rows . " collected items</p>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Report ID</th><th>Report Status</th><th>Quantity</th><th>Assignment Status</th><th>Completed Date</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>#" . $row['report_id'] . "</td>";
        echo "<td>" . $row['report_status'] . "</td>";
        echo "<td>" . $row['quantity'] . " " . $row['quantity_unit'] . "</td>";
        echo "<td>" . ($row['assignment_status'] ?? 'No assignment') . "</td>";
        echo "<td>" . ($row['completed_date'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No items with status 'collected' found</p>";
}

// Test 2: Check assignments that are completed
echo "<h2>Test 2: Check completed assignments</h2>";
$result = $db->query("
    SELECT 
        a.assignment_id,
        a.status as assignment_status,
        a.completed_date,
        r.report_id,
        r.status as report_status
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    WHERE a.status = 'completed'
");

if ($result->num_rows > 0) {
    echo "<p style='color: green;'>✅ Found " . $result->num_rows . " completed assignments</p>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Assignment ID</th><th>Assignment Status</th><th>Report Status</th><th>Completed Date</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>#" . $row['assignment_id'] . "</td>";
        echo "<td>" . $row['assignment_status'] . "</td>";
        echo "<td>" . $row['report_status'] . "</td>";
        echo "<td>" . ($row['completed_date'] ?? 'N/A') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No completed assignments found</p>";
}

// Test 3: Check what recyclers should see
echo "<h2>Test 3: What recyclers SHOULD see</h2>";
$result = $db->query("
    SELECT 
        a.assignment_id,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        a.completed_date
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE a.status = 'completed' AND r.status = 'collected'
    ORDER BY a.completed_date DESC
");

if ($result->num_rows > 0) {
    echo "<p style='color: green;'>✅ Recyclers should see " . $result->num_rows . " items</p>";
    echo "<table border='1' cellpadding='5'>";
    echo "<tr><th>Assignment ID</th><th>Report ID</th><th>Category</th><th>Quantity</th><th>Completed Date</th></tr>";
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>#" . $row['assignment_id'] . "</td>";
        echo "<td>#" . $row['report_id'] . "</td>";
        echo "<td>" . $row['category_name'] . "</td>";
        echo "<td>" . $row['quantity'] . " " . $row['quantity_unit'] . "</td>";
        echo "<td>" . $row['completed_date'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: red;'>❌ No items match the criteria for recyclers</p>";
}

// Test 4: Check the recycler's pending query
echo "<h2>Test 4: Your current recycler query</h2>";
echo "<p>Current query uses: <code>a.status = 'collected' AND r.status = 'collected'</code></p>";
echo "<p>But assignments are marked as 'completed', not 'collected'!</p>";

// Test 5: Fix suggestion
echo "<h2>✅ Recommended Fix</h2>";
echo "<p>Change the recycler query to:</p>";
echo "<pre style='background: #f4f4f4; padding: 10px;'>";
echo "WHERE a.status = 'completed' AND r.status = 'collected'";
echo "</pre>";

echo "<hr>";
echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>If there are no items with status 'collected', we need an agent to mark a collection as completed</li>";
echo "<li>If there are completed assignments but report status is not 'collected', we need to fix the agent update script</li>";
echo "<li>If both exist but query is wrong, we need to update recyclers/pending_processing.php</li>";
echo "</ol>";
?>