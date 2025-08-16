<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('HTTP/1.1 401 Unauthorized');
    exit;
}

$user_id = getCurrentUserId();

// Check if all tasks are completed
$stmt = $conn->prepare("SELECT COUNT(*) as incomplete FROM user_tasks WHERE user_id = ? AND is_completed = FALSE");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$incomplete_tasks = $result->fetch_assoc()['incomplete'];

header('Content-Type: application/json');
echo json_encode(['available' => $incomplete_tasks == 0]);
?>