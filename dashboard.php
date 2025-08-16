<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = getCurrentUserId();

// Get user info
$stmt = $conn->prepare("SELECT first_name, last_name, bio, location FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

// Get user's profile picture
$profile_pic = null;
$stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $profile_pic = $result->fetch_assoc()['image_data'];
}

// Get user tasks
$tasks = [];
$stmt = $conn->prepare("SELECT id, task_name, is_completed FROM user_tasks WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $tasks[] = $row;
}

// Get suggested matches (excluding yourself and people you've already messaged)
$matches = [];
$stmt = $conn->prepare("
    SELECT u.id, u.first_name, u.last_name 
    FROM users u
    WHERE u.id != ? 
    AND u.id NOT IN (
        SELECT receiver_id FROM messages WHERE sender_id = ?
        UNION
        SELECT sender_id FROM messages WHERE receiver_id = ?
    )
    ORDER BY RAND() LIMIT 6
");
$stmt->bind_param("iii", $user_id, $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    // Get match's profile picture
    $pic_stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
    $pic_stmt->bind_param("i", $row['id']);
    $pic_stmt->execute();
    $pic_result = $pic_stmt->get_result();
    $row['profile_pic'] = $pic_result->num_rows > 0 ? $pic_result->fetch_assoc()['image_data'] : null;
    $matches[] = $row;
}

// Get recent conversations for the messages card
$recent_messages = [];
$stmt = $conn->prepare("
    SELECT u.id, u.first_name, u.last_name, m.message, m.sent_at
    FROM messages m
    JOIN users u ON (m.sender_id = u.id OR m.receiver_id = u.id) AND u.id != ?
    WHERE (m.sender_id = ? OR m.receiver_id = ?)
    AND m.id IN (
        SELECT MAX(id) FROM messages
        WHERE sender_id = ? OR receiver_id = ?
        GROUP BY LEAST(sender_id, receiver_id), GREATEST(sender_id, receiver_id)
    )
    ORDER BY m.sent_at DESC
    LIMIT 2
");
$stmt->bind_param("iiiii", $user_id, $user_id, $user_id, $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    // Get profile picture for each message
    $pic_stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
    $pic_stmt->bind_param("i", $row['id']);
    $pic_stmt->execute();
    $pic_result = $pic_stmt->get_result();
    $row['profile_pic'] = $pic_result->num_rows > 0 ? $pic_result->fetch_assoc()['image_data'] : null;
    $recent_messages[] = $row;
}

// Check if all tasks are completed for video call feature
$all_tasks_completed = true;
foreach ($tasks as $task) {
    if (!$task['is_completed']) {
        $all_tasks_completed = false;
        break;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LoveLink - Dashboard</title>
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
        /* Add any additional styles here */
        .match-actions a.btn-message {
            display: inline-block;
            padding: 0.3rem 0.6rem;
            font-size: 0.8rem;
            background-color: var(--secondary-color);
            color: white;
            border-radius: 4px;
            text-decoration: none;
        }
        
        .match-actions a.btn-message:hover {
            background-color: var(--secondary-dark);
        }
        
        .message-item {
            display: flex;
            padding: 0.8rem;
            border-bottom: 1px solid #eee;
            cursor: pointer;
        }
        
        .message-item:hover {
            background-color: #f9f9f9;
        }
        
        .message-sender-pic {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--light-color);
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .message-sender-pic img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
        }
        
        .message-content {
            flex: 1;
        }
        
        .message-content h4 {
            margin-bottom: 0.3rem;
        }
        
        .message-content p {
            color: var(--dark-gray);
            font-size: 0.9rem;
        }
        
        .message-time {
            font-size: 0.7rem;
            color: var(--gray-color);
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
                <?php if ($profile_pic): ?>
                    <img src="data:image/jpeg;base64,<?php echo base64_encode($profile_pic); ?>" alt="Profile Picture" class="profile-pic">
                <?php else: ?>
                    <div class="profile-pic default"><i class="fas fa-user"></i></div>
                <?php endif; ?>
                <h3><?php echo htmlspecialchars($user['first_name'] . ' ' . htmlspecialchars($user['last_name'])); ?></h3>
                <p><?php echo htmlspecialchars($user['location'] ?? 'Unknown location'); ?></p>
            </div>
            
            <nav class="nav-menu">
                <ul>
                    <li class="active"><a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a></li>
                    <li><a href="profile.php"><i class="fas fa-user"></i> My Profile</a></li>
                    <li><a href="matches.php"><i class="fas fa-heart"></i> Matches</a></li>
                    <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                    <?php if ($all_tasks_completed): ?>
                        <li><a href="video-call.php"><i class="fas fa-video"></i> Video Call</a></li>
                    <?php endif; ?>
                    <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </nav>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <h2>Welcome back, <?php echo htmlspecialchars($user['first_name']); ?>!</h2>
                <div class="search-box">
                    <input type="text" placeholder="Search for matches...">
                    <button><i class="fas fa-search"></i></button>
                </div>
            </header>
            
            <div class="content-grid">
                <!-- Tasks Section -->
                <div class="card tasks-card">
                    <h3>Your Tasks</h3>
                    <p>Complete these tasks to unlock video calling:</p>
                    
                    <ul class="tasks-list">
                        <?php foreach ($tasks as $task): ?>
                            <li class="<?php echo $task['is_completed'] ? 'completed' : ''; ?>">
                                <i class="fas fa-<?php echo $task['is_completed'] ? 'check-circle' : 'circle'; ?>"></i>
                                <?php echo htmlspecialchars($task['task_name']); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    
                    <?php if ($all_tasks_completed): ?>
                        <div class="success-message">
                            <i class="fas fa-check-circle"></i>
                            <p>All tasks completed! Video calling is now unlocked.</p>
                        </div>
                    <?php else: ?>
                        <p class="task-progress">Complete all tasks to unlock video calling.</p>
                    <?php endif; ?>
                </div>
                
                <!-- Suggested Matches -->
                <div class="card matches-card">
                    <h3>Suggested Matches</h3>
                    <div class="matches-grid">
                        <?php foreach ($matches as $match): ?>
                            <div class="match-card">
                                <?php if ($match['profile_pic']): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($match['profile_pic']); ?>" alt="<?php echo htmlspecialchars($match['first_name']); ?>">
                                <?php else: ?>
                                    <div class="match-default-pic"><i class="fas fa-user"></i></div>
                                <?php endif; ?>
                                <h4><?php echo htmlspecialchars($match['first_name'] . ' ' . htmlspecialchars($match['last_name'])); ?></h4>
                                <div class="match-actions">
                                    <button class="btn-like"><i class="fas fa-heart"></i> Like</button>
                                    <a href="messages.php?user_id=<?php echo $match['id']; ?>" class="btn-message"><i class="fas fa-envelope"></i> Message</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <a href="matches.php" class="view-all">View All Matches <i class="fas fa-arrow-right"></i></a>
                </div>
                
                <!-- Recent Messages -->
                <div class="card messages-card">
                    <h3>Recent Messages</h3>
                    <div class="messages-list">
                        <?php if (!empty($recent_messages)): ?>
                            <?php foreach ($recent_messages as $message): ?>
                                <a href="messages.php?user_id=<?php echo $message['id']; ?>" class="message-item">
                                    <div class="message-sender-pic">
                                        <?php if ($message['profile_pic']): ?>
                                            <img src="data:image/jpeg;base64,<?php echo base64_encode($message['profile_pic']); ?>" alt="<?php echo htmlspecialchars($message['first_name']); ?>">
                                        <?php else: ?>
                                            <i class="fas fa-user"></i>
                                        <?php endif; ?>
                                    </div>
                                    <div class="message-content">
                                        <h4><?php echo htmlspecialchars($message['first_name'] . ' ' . htmlspecialchars($message['last_name'])); ?></h4>
                                        <p><?php echo htmlspecialchars($message['message']); ?></p>
                                        <span class="message-time"><?php echo date('M j, g:i a', strtotime($message['sent_at'])); ?></span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-messages">
                                <p>You have no recent messages. Start a conversation!</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    <a href="messages.php" class="view-all">View All Messages <i class="fas fa-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
    
    <script src="js/script.js"></script>
    <script>
        // Like button functionality
        document.querySelectorAll('.btn-like').forEach(button => {
            button.addEventListener('click', function(e) {
                e.preventDefault();
                const matchCard = this.closest('.match-card');
                const userId = matchCard.querySelector('a.btn-message').href.split('user_id=')[1];
                
                // Send like to server (simulated)
                fetch('like_user.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `user_id=${userId}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        this.innerHTML = '<i class="fas fa-heart"></i> Liked';
                        this.classList.add('liked');
                        setTimeout(() => {
                            this.innerHTML = '<i class="fas fa-heart"></i> Like';
                            this.classList.remove('liked');
                        }, 2000);
                    }
                });
            });
        });
    </script>
</body>
</html>