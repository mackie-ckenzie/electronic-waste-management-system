<?php
require_once 'includes/functions.php';

header('Content-Type: application/json');

if (!isset($_GET['username']) || empty($_GET['username'])) {
    echo json_encode(['available' => false, 'error' => 'No username provided']);
    exit();
}

$username = sanitize($_GET['username']);

// Validate username format
if (!preg_match('/^[a-zA-Z0-9_]{3,20}$/', $username)) {
    echo json_encode(['available' => false, 'error' => 'Invalid username format']);
    exit();
}

$db = getDB();
$stmt = $db->prepare("SELECT user_id FROM users WHERE username = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

$available = $result->num_rows === 0;

echo json_encode([
    'available' => $available,
    'username' => $username,
    'message' => $available ? 'Username is available' : 'Username is already taken'
]);

$stmt->close();
?>