<?php
require_once '../includes/functions.php';
requireRole('admin');

header('Content-Type: application/json');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    echo json_encode(['error' => 'Invalid user ID']);
    exit();
}

$user_id = (int)$_GET['id'];
$db = getDB();

$stmt = $db->prepare("
    SELECT user_id, username, email, full_name, phone, address, user_type, is_active 
    FROM users 
    WHERE user_id = ? AND user_type != 'admin'
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['error' => 'User not found']);
    exit();
}

$user = $result->fetch_assoc();
echo json_encode($user);
?>