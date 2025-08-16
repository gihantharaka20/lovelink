<?php
require_once 'config.php';

if (!isLoggedIn()) {
    header('HTTP/1.1 401 Unauthorized');
    exit;
}

$user_id = getCurrentUserId();
$other_user_id = $_GET['user_id'] ?? null;
$last_message_id = $_GET['last_id'] ?? 0;

if (!$other_user_id || !is_numeric($other_user_id)) {
    header('HTTP/1.1 400 Bad Request');
    exit;
}

// Get new messages
$stmt = $conn->prepare("
    SELECT m.id, m.sender_id, m.message, m.sent_at, m.is_read, u.first_name, u.last_name
    FROM messages m
    JOIN users u ON m.sender_id = u.id
    WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
    AND m.id > ?
    ORDER BY m.sent_at ASC
");
$stmt->bind_param("iiiii", $other_user_id, $user_id, $user_id, $other_user_id, $last_message_id);
$stmt->execute();
$result = $stmt->get_result();

$messages = [];
while ($row = $result->fetch_assoc()) {
    $messages[] = $row;
}

// Mark received messages as read
if (!empty($messages)) {
    $stmt = $conn->prepare("
        UPDATE messages 
        SET is_read = TRUE 
        WHERE sender_id = ? AND receiver_id = ? AND id IN (
            SELECT id FROM (
                SELECT id FROM messages 
                WHERE sender_id = ? AND receiver_id = ? AND id > ?
            ) AS temp
        )
    ");
    $stmt->bind_param("iiiii", $other_user_id, $user_id, $other_user_id, $user_id, $last_message_id);
    $stmt->execute();
}

header('Content-Type: application/json');
echo json_encode($messages);
?>