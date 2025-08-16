<?php
require_once 'config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $gender = $_POST['gender'];
    $dob = $_POST['dob'];
    
    // Validate inputs
    if (empty($email) || empty($password) || empty($first_name) || empty($last_name) || empty($gender) || empty($dob)) {
        $error = 'All fields are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } else {
        // Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        
        if ($stmt->num_rows > 0) {
            $error = 'Email already registered.';
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert new user
            $stmt = $conn->prepare("INSERT INTO users (email, password, first_name, last_name, gender, dob) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssssss", $email, $hashed_password, $first_name, $last_name, $gender, $dob);
            
            if ($stmt->execute()) {
                $user_id = $stmt->insert_id;
                
                // Add default tasks for the user
                $tasks = [
                    'Complete your profile',
                    'Upload a profile picture',
                    'Browse 5 profiles',
                    'Send your first message',
                    'Like 3 profiles'
                ];
                
                $task_stmt = $conn->prepare("INSERT INTO user_tasks (user_id, task_name) VALUES (?, ?)");
                foreach ($tasks as $task) {
                    $task_stmt->bind_param("is", $user_id, $task);
                    $task_stmt->execute();
                }
                
                $success = 'Registration successful! You can now login.';
            } else {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LoveLink - Register</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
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
    </style>
</head>
<body>
    <div class="auth-container">
        <div class="auth-form">
            <div class="logo">
                <h1>LoveLink</h1>
                <p>Find your perfect match today</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <form action="register.php" method="POST">
                <div class="form-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                </div>
                
                <div class="form-group">
                    <label for="first_name">First Name</label>
                    <input type="text" id="first_name" name="first_name" required>
                </div>
                
                <div class="form-group">
                    <label for="last_name">Last Name</label>
                    <input type="text" id="last_name" name="last_name" required>
                </div>
                
                <div class="form-group">
                    <label for="gender">Gender</label>
                    <select id="gender" name="gender" required>
                        <option value="">Select Gender</option>
                        <option value="male">Male</option>
                        <option value="female">Female</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="dob">Date of Birth</label>
                    <input type="date" id="dob" name="dob" required>
                </div>
                
                <button type="submit" class="btn-primary">Register</button>
            </form>
            
            <div class="auth-footer">
                Already have an account? <a href="login.php">Login here</a>
            </div>
        </div>
    </div>
</body>
</html>