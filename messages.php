<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = getCurrentUserId();

// Get all conversations with the latest message
$conversations = [];
$stmt = $conn->prepare("
    SELECT 
        u.id as user_id, 
        u.first_name, 
        u.last_name,
        (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = FALSE) as unread_count,
        (SELECT message FROM messages WHERE (sender_id = u.id AND receiver_id = ?) OR (sender_id = ? AND receiver_id = u.id) ORDER BY sent_at DESC LIMIT 1) as last_message,
        (SELECT sent_at FROM messages WHERE (sender_id = u.id AND receiver_id = ?) OR (sender_id = ? AND receiver_id = u.id) ORDER BY sent_at DESC LIMIT 1) as last_message_time
    FROM users u
    WHERE u.id IN (
        SELECT sender_id FROM messages WHERE receiver_id = ?
        UNION
        SELECT receiver_id FROM messages WHERE sender_id = ?
    )
    ORDER BY last_message_time DESC
");
$stmt->bind_param("iiiiiii", $user_id, $user_id, $user_id, $user_id, $user_id, $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    // Get profile picture
    $pic_stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
    $pic_stmt->bind_param("i", $row['user_id']);
    $pic_stmt->execute();
    $pic_result = $pic_stmt->get_result();
    $row['profile_pic'] = $pic_result->num_rows > 0 ? $pic_result->fetch_assoc()['image_data'] : null;
    $conversations[] = $row;
}

// Handle selected conversation
$selected_user_id = $_GET['user_id'] ?? null;
$messages = [];
$selected_user = null;

if ($selected_user_id) {
    // Validate the selected user exists and has conversation with current user
    $stmt = $conn->prepare("
        SELECT id, first_name, last_name FROM users 
        WHERE id = ? AND id IN (
            SELECT sender_id FROM messages WHERE receiver_id = ?
            UNION
            SELECT receiver_id FROM messages WHERE sender_id = ?
        )
    ");
    $stmt->bind_param("iii", $selected_user_id, $user_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $selected_user = $result->fetch_assoc();
        
        // Mark messages as read
        $stmt = $conn->prepare("UPDATE messages SET is_read = TRUE WHERE sender_id = ? AND receiver_id = ?");
        $stmt->bind_param("ii", $selected_user_id, $user_id);
        $stmt->execute();
        
        // Get messages
        $stmt = $conn->prepare("
            SELECT m.*, u.first_name, u.last_name 
            FROM messages m
            JOIN users u ON m.sender_id = u.id
            WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
            ORDER BY m.sent_at ASC
        ");
        $stmt->bind_param("iiii", $selected_user_id, $user_id, $user_id, $selected_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $messages[] = $row;
        }
        
        // Get selected user's profile picture
        $stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
        $stmt->bind_param("i", $selected_user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $selected_user_pic = $result->num_rows > 0 ? $result->fetch_assoc()['image_data'] : null;
    } else {
        $selected_user_id = null;
    }
}

// Handle sending a new message
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message']) && $selected_user_id) {
    $message = trim($_POST['message']);
    
    if (!empty($message)) {
        $stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message) VALUES (?, ?, ?)");
        $stmt->bind_param("iis", $user_id, $selected_user_id, $message);
        $stmt->execute();
        
        // Mark "Send your first message" task as completed if it exists
        $task_stmt = $conn->prepare("
            UPDATE user_tasks 
            SET is_completed = TRUE, completed_at = NOW() 
            WHERE user_id = ? AND task_name = 'Send your first message' AND is_completed = FALSE
        ");
        $task_stmt->bind_param("i", $user_id);
        $task_stmt->execute();
        
        // Redirect to prevent form resubmission
        redirect("messages.php?user_id=$selected_user_id");
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LoveLink - Messages</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
    <style>
        /* Global Styles */
:root {
    --primary-color: #ff6b6b;
    --primary-dark: #ff4757;
    --secondary-color: #70a1ff;
    --secondary-dark: #5352ed;
    --dark-color: #2f3542;
    --light-color: #f1f2f6;
    --success-color: #2ed573;
    --danger-color: #ff4757;
    --warning-color: #ffa502;
    --info-color: #1e90ff;
    --gray-color: #a4b0be;
    --dark-gray: #747d8c;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Poppins', sans-serif;
    background-color: #f8f9fa;
    color: #333;
    line-height: 1.6;
}

a {
    text-decoration: none;
    color: inherit;
}

ul {
    list-style: none;
}

button, input, textarea, select {
    font-family: inherit;
    font-size: inherit;
}

.btn {
    display: inline-block;
    padding: 0.5rem 1rem;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.3s ease;
}

.btn-primary {
    background-color: var(--primary-color);
    color: white;
}

.btn-primary:hover {
    background-color: var(--primary-dark);
}

.btn-secondary {
    background-color: var(--secondary-color);
    color: white;
}

.btn-secondary:hover {
    background-color: var(--secondary-dark);
}

.btn-danger {
    background-color: var(--danger-color);
    color: white;
}

.btn-danger:hover {
    background-color: #e84118;
}

.btn-like {
    background-color: var(--success-color);
    color: white;
    padding: 0.3rem 0.6rem;
    font-size: 0.8rem;
}

.btn-message {
    background-color: var(--secondary-color);
    color: white;
    padding: 0.3rem 0.6rem;
    font-size: 0.8rem;
}

.btn-call {
    background-color: var(--primary-color);
    color: white;
    width: 100%;
    padding: 0.5rem;
    margin-top: 0.5rem;
}

.btn-call:hover {
    background-color: var(--primary-dark);
}

.btn-call-control {
    background-color: white;
    color: var(--dark-color);
    width: 50px;
    height: 50px;
    border-radius: 50%;
    margin: 0 0.5rem;
    font-size: 1.2rem;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
}

.btn-call-control.end-call {
    background-color: var(--danger-color);
    color: white;
}

.btn-call-control.active {
    background-color: var(--dark-color);
    color: white;
}

.alert {
    padding: 0.8rem 1rem;
    margin-bottom: 1rem;
    border-radius: 4px;
}

.alert.success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.alert.error {
    background-color: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.card {
    background-color: white;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
    padding: 1.5rem;
    margin-bottom: 1.5rem;
}

.card h3 {
    margin-bottom: 1rem;
    color: var(--dark-color);
}

.form-group {
    margin-bottom: 1rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: 500;
}

.form-group input,
.form-group textarea,
.form-group select {
    width: 100%;
    padding: 0.8rem;
    border: 1px solid #ddd;
    border-radius: 4px;
    font-size: 1rem;
}

.form-group textarea {
    min-height: 100px;
    resize: vertical;
}

.input-group {
    display: flex;
}

.input-group input {
    flex: 1;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}

.input-group button {
    border-top-left-radius: 0;
    border-bottom-left-radius: 0;
}

/* Auth Pages */
.auth-container {
    display: flex;
    justify-content: center;
    align-items: center;
    min-height: 100vh;
    background-color: var(--light-color);
}

.auth-form {
    width: 100%;
    max-width: 500px;
    background-color: white;
    padding: 2rem;
    border-radius: 8px;
    box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
}

.auth-form .logo {
    text-align: center;
    margin-bottom: 2rem;
}

.auth-form .logo h1 {
    color: var(--primary-color);
    font-size: 2.5rem;
    margin-bottom: 0.5rem;
}

.auth-form .logo p {
    color: var(--dark-gray);
}

.auth-footer {
    text-align: center;
    margin-top: 1.5rem;
    color: var(--dark-gray);
}

.auth-footer a {
    color: var(--primary-color);
    font-weight: 500;
}

/* Dashboard Layout */
.dashboard-container {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 250px;
    background-color: white;
    box-shadow: 2px 0 10px rgba(0, 0, 0, 0.05);
    padding: 1.5rem 1rem;
    position: fixed;
    height: 100%;
}

.sidebar .logo {
    padding: 0 0.5rem;
    margin-bottom: 2rem;
}

.sidebar .logo h1 {
    color: var(--primary-color);
    font-size: 1.8rem;
}

.user-profile {
    text-align: center;
    margin-bottom: 2rem;
}

.profile-pic {
    width: 80px;
    height: 80px;
    border-radius: 50%;
    object-fit: cover;
    margin: 0 auto 1rem;
}

.profile-pic.default {
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
    color: var(--dark-gray);
}

.user-profile h3 {
    font-size: 1.2rem;
    margin-bottom: 0.3rem;
}

.user-profile p {
    color: var(--dark-gray);
    font-size: 0.9rem;
}

.nav-menu ul li {
    margin-bottom: 0.5rem;
}

.nav-menu ul li a {
    display: block;
    padding: 0.8rem 1rem;
    border-radius: 4px;
    color: var(--dark-color);
    transition: all 0.3s ease;
}

.nav-menu ul li a:hover {
    background-color: var(--light-color);
    color: var(--primary-color);
}

.nav-menu ul li a i {
    margin-right: 0.8rem;
    width: 20px;
    text-align: center;
}

.nav-menu ul li.active a {
    background-color: rgba(255, 107, 107, 0.1);
    color: var(--primary-color);
    font-weight: 500;
}

.main-content {
    flex: 1;
    margin-left: 250px;
    padding: 2rem;
}

.header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 2rem;
}

.header h2 {
    color: var(--dark-color);
}

.search-box {
    display: flex;
    width: 300px;
}

.search-box input {
    flex: 1;
    padding: 0.8rem;
    border: 1px solid #ddd;
    border-radius: 4px 0 0 4px;
    font-size: 1rem;
}

.search-box button {
    background-color: var(--primary-color);
    color: white;
    border: none;
    border-radius: 0 4px 4px 0;
    padding: 0 1rem;
    cursor: pointer;
}

.search-box button:hover {
    background-color: var(--primary-dark);
}

.content-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
    gap: 1.5rem;
}

/* Tasks */
.tasks-list {
    margin: 1rem 0;
}

.tasks-list li {
    display: flex;
    align-items: center;
    padding: 0.8rem 0;
    border-bottom: 1px solid #eee;
}

.tasks-list li:last-child {
    border-bottom: none;
}

.tasks-list li i {
    margin-right: 0.8rem;
    color: var(--gray-color);
}

.tasks-list li.completed i {
    color: var(--success-color);
}

.task-progress {
    color: var(--dark-gray);
    font-size: 0.9rem;
    margin-top: 1rem;
}

.success-message {
    display: flex;
    align-items: center;
    background-color: rgba(46, 213, 115, 0.1);
    padding: 0.8rem;
    border-radius: 4px;
    margin-top: 1rem;
}

.success-message i {
    color: var(--success-color);
    margin-right: 0.8rem;
    font-size: 1.2rem;
}

/* Matches */
.matches-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 1rem;
    margin: 1rem 0;
}

.match-card {
    background-color: white;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    transition: transform 0.3s ease;
}

.match-card:hover {
    transform: translateY(-5px);
}

.match-card img, .match-default-pic {
    width: 100%;
    height: 180px;
    object-fit: cover;
}

.match-default-pic {
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 3rem;
    color: var(--dark-gray);
}

.match-card h4 {
    padding: 0.8rem;
    text-align: center;
    font-size: 1rem;
}

.match-actions {
    display: flex;
    justify-content: space-between;
    padding: 0 0.8rem 0.8rem;
}

.view-all {
    display: inline-block;
    color: var(--primary-color);
    font-weight: 500;
    margin-top: 0.5rem;
}

.view-all i {
    margin-left: 0.3rem;
}

/* Messages */
.messages-container {
    display: flex;
    height: calc(100vh - 150px);
    border: 1px solid #eee;
    border-radius: 8px;
    overflow: hidden;
}

.conversations-list {
    width: 300px;
    border-right: 1px solid #eee;
    background-color: white;
    display: flex;
    flex-direction: column;
}

.search-conversations {
    padding: 1rem;
    border-bottom: 1px solid #eee;
    display: flex;
}

.search-conversations input {
    flex: 1;
    padding: 0.8rem;
    border: 1px solid #ddd;
    border-radius: 4px 0 0 4px;
    font-size: 0.9rem;
}

.search-conversations button {
    background-color: var(--primary-color);
    color: white;
    border: none;
    border-radius: 0 4px 4px 0;
    padding: 0 1rem;
    cursor: pointer;
}

.conversations {
    flex: 1;
    overflow-y: auto;
}

.conversation {
    display: flex;
    padding: 1rem;
    border-bottom: 1px solid #eee;
    transition: background-color 0.3s ease;
}

.conversation:hover {
    background-color: #f9f9f9;
}

.conversation.active {
    background-color: rgba(255, 107, 107, 0.1);
}

.conversation-pic {
    width: 50px;
    height: 50px;
    border-radius: 50%;
    overflow: hidden;
    margin-right: 1rem;
    flex-shrink: 0;
}

.conversation-pic img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.conversation-pic .default-pic {
    width: 100%;
    height: 100%;
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--dark-gray);
}

.conversation-info {
    flex: 1;
    min-width: 0;
}

.conversation-info h4 {
    font-size: 1rem;
    margin-bottom: 0.3rem;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.conversation-info p {
    font-size: 0.8rem;
    color: var(--dark-gray);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.conversation-time {
    font-size: 0.7rem;
    color: var(--dark-gray);
    margin-left: 0.5rem;
    flex-shrink: 0;
}

.no-conversations {
    padding: 2rem 1rem;
    text-align: center;
    color: var(--dark-gray);
}

.messages-area {
    flex: 1;
    display: flex;
    flex-direction: column;
    background-color: #f5f5f5;
}

.messages-header {
    padding: 1rem;
    background-color: white;
    border-bottom: 1px solid #eee;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.recipient-info {
    display: flex;
    align-items: center;
}

.recipient-pic {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    overflow: hidden;
    margin-right: 1rem;
}

.recipient-pic img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.recipient-pic.default {
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--dark-gray);
}

.message-actions button {
    background: none;
    border: none;
    color: var(--dark-gray);
    font-size: 1rem;
    margin-left: 1rem;
    cursor: pointer;
}

.message-actions button:hover {
    color: var(--primary-color);
}

.messages-list {
    flex: 1;
    padding: 1rem;
    overflow-y: auto;
}

.message {
    display: flex;
    margin-bottom: 1rem;
}

.message.received {
    justify-content: flex-start;
}

.message.sent {
    justify-content: flex-end;
}

.message-content {
    max-width: 70%;
    padding: 0.8rem 1rem;
    border-radius: 8px;
    position: relative;
}

.message.received .message-content {
    background-color: white;
    border-top-left-radius: 0;
}

.message.sent .message-content {
    background-color: var(--primary-color);
    color: white;
    border-top-right-radius: 0;
}

.message-time {
    display: block;
    font-size: 0.7rem;
    margin-top: 0.3rem;
    opacity: 0.8;
}

.message.sent .message-time {
    text-align: right;
}

.message-input {
    padding: 1rem;
    background-color: white;
    border-top: 1px solid #eee;
}

.no-conversation-selected {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
}

.empty-state {
    text-align: center;
    color: var(--dark-gray);
}

.empty-state i {
    font-size: 3rem;
    margin-bottom: 1rem;
    color: var(--gray-color);
}

.empty-state h3 {
    margin-bottom: 0.5rem;
}

/* Profile Page */
.profile-content {
    display: grid;
    grid-template-columns: 300px 1fr;
    gap: 1.5rem;
}

.profile-picture-card {
    text-align: center;
}

.large-profile-pic {
    width: 200px;
    height: 200px;
    border-radius: 50%;
    object-fit: cover;
    margin: 0 auto 1.5rem;
}

.large-profile-pic.default {
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 4rem;
    color: var(--dark-gray);
}

.upload-form {
    margin-top: 1.5rem;
}

/* Messages Enhancements */
.unread-count {
    background-color: var(--primary-color);
    color: white;
    border-radius: 50%;
    width: 20px;
    height: 20px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.7rem;
    margin-left: 0.5rem;
}

.read-receipt {
    margin-left: 0.3rem;
    color: var(--secondary-color);
    font-size: 0.8rem;
}

.no-conversations {
    text-align: center;
    padding: 2rem;
    color: var(--dark-gray);
}

.no-conversations i {
    font-size: 2rem;
    margin-bottom: 1rem;
    color: var(--gray-color);
}

.no-conversations .btn-primary {
    margin-top: 1rem;
}

.message-input {
    padding: 1rem;
    background-color: white;
    border-top: 1px solid #eee;
}

.message-input .input-group input {
    border: 1px solid #ddd;
    border-radius: 4px;
    padding: 0.8rem 1rem;
    font-size: 1rem;
}

.message-input .input-group button {
    background-color: var(--primary-color);
    color: white;
    border: none;
    border-radius: 4px;
    padding: 0 1.5rem;
    cursor: pointer;
}

.message-input .input-group button:hover {
    background-color: var(--primary-dark);
}

/* Animation for new messages */
@keyframes fadeIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}

.message:last-child {
    animation: fadeIn 0.3s ease-out;
}

/* Gallery */
.gallery-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 1rem;
    margin-top: 1rem;
}

.gallery-item {
    position: relative;
    border-radius: 8px;
    overflow: hidden;
    height: 150px;
}

.gallery-item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.gallery-actions {
    position: absolute;
    top: 0.5rem;
    right: 0.5rem;
    opacity: 0;
    transition: opacity 0.3s ease;
}

.gallery-item:hover .gallery-actions {
    opacity: 1;
}

.upload-item {
    background-color: var(--light-color);
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}

.upload-item label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    height: 100%;
    cursor: pointer;
}

.upload-item i {
    font-size: 2rem;
    color: var(--dark-gray);
    margin-bottom: 0.5rem;
}

/* Video Call */
.video-call-content {
    max-width: 1000px;
    margin: 0 auto;
}

.pending-requests {
    margin-bottom: 2rem;
}

.requests-list {
    margin-top: 1rem;
}

.request-item {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem;
    border-bottom: 1px solid #eee;
}

.request-item:last-child {
    border-bottom: none;
}

.request-info h4 {
    margin-bottom: 0.3rem;
}

.request-info p {
    font-size: 0.8rem;
    color: var(--dark-gray);
}

.request-actions button {
    padding: 0.5rem 1rem;
    margin-left: 0.5rem;
    border: none;
    border-radius: 4px;
    cursor: pointer;
}

.btn-accept {
    background-color: var(--success-color);
    color: white;
}

.btn-decline {
    background-color: var(--danger-color);
    color: white;
}

.no-matches {
    text-align: center;
    padding: 2rem 0;
}

.call-interface {
    margin-top: 2rem;
}

.call-participants {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem;
    margin-bottom: 1.5rem;
}

.participant-video {
    background-color: var(--dark-color);
    border-radius: 8px;
    overflow: hidden;
    height: 300px;
    position: relative;
}

.participant-video video {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.participant-info {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background-color: rgba(0, 0, 0, 0.5);
    color: white;
    padding: 0.8rem;
}

.call-controls {
    display: flex;
    justify-content: center;
    margin-top: 1.5rem;
}

/* Responsive Styles */
@media (max-width: 992px) {
    .sidebar {
        width: 200px;
    }
    
    .main-content {
        margin-left: 200px;
    }
    
    .profile-content {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .sidebar {
        width: 70px;
        padding: 1rem 0.5rem;
    }
    
    .sidebar .logo h1 {
        font-size: 1.2rem;
    }
    
    .user-profile h3, 
    .user-profile p,
    .nav-menu ul li a span {
        display: none;
    }
    
    .profile-pic {
        width: 50px;
        height: 50px;
    }
    
    .nav-menu ul li a {
        padding: 0.8rem;
        text-align: center;
    }
    
    .nav-menu ul li a i {
        margin-right: 0;
        font-size: 1.2rem;
    }
    
    .main-content {
        margin-left: 70px;
    }
    
    .messages-container {
        flex-direction: column;
        height: auto;
    }
    
    .conversations-list {
        width: 100%;
        border-right: none;
        border-bottom: 1px solid #eee;
    }
    
    .messages-area {
        height: 500px;
    }
}

@media (max-width: 576px) {
    .header {
        flex-direction: column;
        align-items: flex-start;
    }
    
    .search-box {
        width: 100%;
        margin-top: 1rem;
    }
    
    .content-grid {
        grid-template-columns: 1fr;
    }
    
    .matches-grid {
        grid-template-columns: 1fr 1fr;
    }
}
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="logo">
                <h1>LoveLink</h1>
            </div>
            
            <div class="user-profile">
                <?php 
                // Get current user's profile pic
                $stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $sidebar_pic = $result->num_rows > 0 ? $result->fetch_assoc()['image_data'] : null;
                ?>
                
                <?php if ($sidebar_pic): ?>
                    <img src="data:image/jpeg;base64,<?php echo base64_encode($sidebar_pic); ?>" alt="Profile Picture" class="profile-pic">
                <?php else: ?>
                    <div class="profile-pic default"><i class="fas fa-user"></i></div>
                <?php endif; ?>
                
                <h3><?php 
                $stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $current_user = $result->fetch_assoc();
                echo htmlspecialchars($current_user['first_name'] . ' ' . $current_user['last_name']);
                ?></h3>
            </div>
            
            <nav class="nav-menu">
                <ul>
                    <li><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="profile.php"><i class="fas fa-user"></i> My Profile</a></li>
                    <li><a href="matches.php"><i class="fas fa-heart"></i> Matches</a></li>
                    <li class="active"><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                    <?php 
                    // Check if video call is available
                    $task_stmt = $conn->prepare("SELECT COUNT(*) as incomplete FROM user_tasks WHERE user_id = ? AND is_completed = FALSE");
                    $task_stmt->bind_param("i", $user_id);
                    $task_stmt->execute();
                    $task_result = $task_stmt->get_result();
                    $incomplete_tasks = $task_result->fetch_assoc()['incomplete'];
                    
                    if ($incomplete_tasks == 0): ?>
                        <li><a href="video-call.php"><i class="fas fa-video"></i> Video Call</a></li>
                    <?php endif; ?>
                    <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </nav>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <h2>Messages</h2>
                <div class="search-box">
                    <input type="text" placeholder="Search messages..." id="search-messages">
                    <button><i class="fas fa-search"></i></button>
                </div>
            </header>
            
            <div class="messages-container">
                <!-- Conversations List -->
                <div class="conversations-list">
                    <div class="search-conversations">
                        <input type="text" placeholder="Search conversations..." id="search-conversations">
                        <button><i class="fas fa-search"></i></button>
                    </div>
                    
                    <div class="conversations">
                        <?php foreach ($conversations as $conversation): ?>
                            <a href="messages.php?user_id=<?php echo $conversation['user_id']; ?>" class="conversation <?php echo $selected_user_id == $conversation['user_id'] ? 'active' : ''; ?>">
                                <div class="conversation-pic">
                                    <?php if ($conversation['profile_pic']): ?>
                                        <img src="data:image/jpeg;base64,<?php echo base64_encode($conversation['profile_pic']); ?>" alt="<?php echo htmlspecialchars($conversation['first_name']); ?>">
                                    <?php else: ?>
                                        <div class="default-pic"><i class="fas fa-user"></i></div>
                                    <?php endif; ?>
                                </div>
                                <div class="conversation-info">
                                    <h4><?php echo htmlspecialchars($conversation['first_name'] . ' ' . $conversation['last_name']); ?>
                                        <?php if ($conversation['unread_count'] > 0): ?>
                                            <span class="unread-count"><?php echo $conversation['unread_count']; ?></span>
                                        <?php endif; ?>
                                    </h4>
                                    <p class="last-message"><?php 
                                        $last_msg = $conversation['last_message'] ?? '';
                                        $is_sender = strpos($last_msg, $current_user['first_name']) === false;
                                        echo ($is_sender ? '' : 'You: ') . htmlspecialchars(substr($last_msg, 0, 30) . (strlen($last_msg) > 30 ? '...' : ''));
                                    ?></p>
                                </div>
                                <div class="conversation-time">
                                    <?php 
                                    if ($conversation['last_message_time']) {
                                        $time = strtotime($conversation['last_message_time']);
                                        echo date('M j', $time);
                                    }
                                    ?>
                                </div>
                            </a>
                        <?php endforeach; ?>
                        
                        <?php if (empty($conversations)): ?>
                            <div class="no-conversations">
                                <i class="fas fa-comments"></i>
                                <p>You have no messages yet. Start a conversation with someone!</p>
                                <a href="matches.php" class="btn-primary">Find Matches</a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Messages Area -->
                <div class="messages-area">
                    <?php if ($selected_user_id): ?>
                        <!-- Messages Header -->
                        <div class="messages-header">
                            <div class="recipient-info">
                                <?php if ($selected_user_pic): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($selected_user_pic); ?>" alt="<?php echo htmlspecialchars($selected_user['first_name']); ?>" class="recipient-pic">
                                <?php else: ?>
                                    <div class="recipient-pic default"><i class="fas fa-user"></i></div>
                                <?php endif; ?>
                                <h3><?php echo htmlspecialchars($selected_user['first_name'] . ' ' . $selected_user['last_name']); ?></h3>
                            </div>
                            <div class="message-actions">
                                <button class="btn-action" title="View Profile" onclick="window.location.href='profile.php?user_id=<?php echo $selected_user_id; ?>'">
                                    <i class="fas fa-user"></i>
                                </button>
                                <button class="btn-action" title="Start Video Call" onclick="startVideoCall(<?php echo $selected_user_id; ?>)">
                                    <i class="fas fa-video"></i>
                                </button>
                            </div>
                        </div>
                        
                        <!-- Messages List -->
                        <div class="messages-list" id="messages-list">
                            <?php foreach ($messages as $message): ?>
                                <div class="message <?php echo $message['sender_id'] == $user_id ? 'sent' : 'received'; ?>">
                                    <div class="message-content">
                                        <p><?php echo htmlspecialchars($message['message']); ?></p>
                                        <span class="message-time">
                                            <?php echo date('h:i A', strtotime($message['sent_at'])); ?>
                                            <?php if ($message['sender_id'] == $user_id && $message['is_read']): ?>
                                                <i class="fas fa-check-double read-receipt"></i>
                                            <?php endif; ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <!-- Message Input -->
                        <form action="messages.php?user_id=<?php echo $selected_user_id; ?>" method="POST" class="message-input">
                            <div class="input-group">
                                <input type="text" name="message" placeholder="Type your message here..." required autocomplete="off">
                                <button type="submit" name="send_message" class="btn-send"><i class="fas fa-paper-plane"></i></button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="no-conversation-selected">
                            <div class="empty-state">
                                <i class="fas fa-comments"></i>
                                <h3>Select a conversation</h3>
                                <p>Choose a conversation from the list to start messaging</p>
                                <?php if (!empty($conversations)): ?>
                                    <p>or</p>
                                    <a href="matches.php" class="btn-primary">Start a new conversation</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <script src="js/script.js"></script>
    <script>
        // Scroll to bottom of messages
        const messagesList = document.getElementById('messages-list');
        if (messagesList) {
            messagesList.scrollTop = messagesList.scrollHeight;
        }
        
        // Start video call
        function startVideoCall(userId) {
            // Check if video call is available
            fetch('check_video_call.php')
                .then(response => response.json())
                .then(data => {
                    if (data.available) {
                        window.location.href = `video-call.php?user_id=${userId}`;
                    } else {
                        alert('Please complete all tasks to unlock video calling.');
                    }
                });
        }
        
        // Search conversations
        document.getElementById('search-conversations').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const conversations = document.querySelectorAll('.conversations .conversation');
            
            conversations.forEach(convo => {
                const name = convo.querySelector('h4').textContent.toLowerCase();
                const lastMsg = convo.querySelector('.last-message').textContent.toLowerCase();
                
                if (name.includes(searchTerm) || lastMsg.includes(searchTerm)) {
                    convo.style.display = 'flex';
                } else {
                    convo.style.display = 'none';
                }
            });
        });
        
        // Search messages in current conversation
        document.getElementById('search-messages').addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase();
            const messages = document.querySelectorAll('.messages-list .message');
            
            messages.forEach(msg => {
                const content = msg.querySelector('p').textContent.toLowerCase();
                
                if (content.includes(searchTerm)) {
                    msg.style.display = 'flex';
                } else {
                    msg.style.display = 'none';
                }
            });
        });
        
        // Simulate real-time updates (in a real app, use WebSockets)
        function checkForNewMessages() {
            if (!<?php echo $selected_user_id ? 'true' : 'false'; ?>) return;
            
            fetch(`get_new_messages.php?user_id=<?php echo $selected_user_id; ?>&last_id=<?php echo !empty($messages) ? end($messages)['id'] : 0; ?>`)
                .then(response => response.json())
                .then(messages => {
                    if (messages.length > 0) {
                        const messagesList = document.getElementById('messages-list');
                        
                        messages.forEach(msg => {
                            const messageDiv = document.createElement('div');
                            messageDiv.className = `message ${msg.sender_id == <?php echo $user_id; ?> ? 'sent' : 'received'}`;
                            messageDiv.innerHTML = `
                                <div class="message-content">
                                    <p>${msg.message}</p>
                                    <span class="message-time">
                                        ${new Date(msg.sent_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}
                                        ${msg.sender_id == <?php echo $user_id; ?> && msg.is_read ? '<i class="fas fa-check-double read-receipt"></i>' : ''}
                                    </span>
                                </div>
                            `;
                            messagesList.appendChild(messageDiv);
                        });
                        
                        messagesList.scrollTop = messagesList.scrollHeight;
                    }
                });
        }
        
        // Check for new messages every 5 seconds
        setInterval(checkForNewMessages, 5000);
    </script>
</body>
</html>