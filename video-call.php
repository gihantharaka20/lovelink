<?php
require_once 'config.php';

if (!isLoggedIn()) {
    redirect('login.php');
}

$user_id = getCurrentUserId();

// Check if all tasks are completed
$all_tasks_completed = true;
$stmt = $conn->prepare("SELECT is_completed FROM user_tasks WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    if (!$row['is_completed']) {
        $all_tasks_completed = false;
        break;
    }
}

if (!$all_tasks_completed) {
    $_SESSION['error_message'] = 'You must complete all tasks to unlock video calling.';
    redirect('dashboard.php');
}

// Handle video call request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_call'])) {
    $receiver_id = $_POST['receiver_id'];
    
    // Check if receiver exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE id = ?");
    $stmt->bind_param("i", $receiver_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        // Insert call request
        $stmt = $conn->prepare("INSERT INTO video_call_requests (caller_id, receiver_id) VALUES (?, ?)");
        $stmt->bind_param("ii", $user_id, $receiver_id);
        $stmt->execute();
        
        $_SESSION['success_message'] = 'Video call request sent! Waiting for response...';
    } else {
        $_SESSION['error_message'] = 'Invalid user selected.';
    }
}

// Get available matches for video call
$matches = [];
$stmt = $conn->prepare("
    SELECT u.id, u.first_name, u.last_name 
    FROM users u
    WHERE u.id != ? AND u.id IN (
        SELECT sender_id FROM messages WHERE receiver_id = ?
        UNION
        SELECT receiver_id FROM messages WHERE sender_id = ?
    )
    ORDER BY RAND()
    LIMIT 10
");
$stmt->bind_param("iii", $user_id, $user_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    // Get profile picture
    $pic_stmt = $conn->prepare("SELECT image_data FROM user_images WHERE user_id = ? AND is_profile_picture = TRUE LIMIT 1");
    $pic_stmt->bind_param("i", $row['id']);
    $pic_stmt->execute();
    $pic_result = $pic_stmt->get_result();
    $row['profile_pic'] = $pic_result->num_rows > 0 ? $pic_result->fetch_assoc()['image_data'] : null;
    $matches[] = $row;
}

// Get pending call requests
$pending_requests = [];
$stmt = $conn->prepare("
    SELECT vcr.id, u.first_name, u.last_name, vcr.requested_at 
    FROM video_call_requests vcr
    JOIN users u ON vcr.caller_id = u.id
    WHERE vcr.receiver_id = ? AND vcr.accepted = FALSE AND vcr.call_started_at IS NULL
    ORDER BY vcr.requested_at DESC
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $pending_requests[] = $row;
}

// Display messages
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>LoveLink - Video Call</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar (same as dashboard.php) -->
        <div class="sidebar">
            <div class="logo">
                <h1>LoveLink</h1>
            </div>
            
            <div class="user-profile">
                <?php 
                // Get current user's profile pic for sidebar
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
                    <li><a href="messages.php"><i class="fas fa-envelope"></i> Messages</a></li>
                    <li class="active"><a href="video-call.php"><i class="fas fa-video"></i> Video Call</a></li>
                    <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
                </ul>
            </nav>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <header class="header">
                <h2>Video Call</h2>
            </header>
            
            <?php if ($success_message): ?>
                <div class="alert success"><?php echo $success_message; ?></div>
            <?php endif; ?>
            
            <?php if ($error_message): ?>
                <div class="alert error"><?php echo $error_message; ?></div>
            <?php endif; ?>
            
            <div class="video-call-content">
                <!-- Pending Requests -->
                <?php if (!empty($pending_requests)): ?>
                    <div class="card pending-requests">
                        <h3>Pending Call Requests</h3>
                        <div class="requests-list">
                            <?php foreach ($pending_requests as $request): ?>
                                <div class="request-item">
                                    <div class="request-info">
                                        <h4><?php echo htmlspecialchars($request['first_name'] . ' ' . $request['last_name']); ?></h4>
                                        <p>Requested at: <?php echo date('M j, h:i A', strtotime($request['requested_at'])); ?></p>
                                    </div>
                                    <div class="request-actions">
                                        <button class="btn-accept" data-request-id="<?php echo $request['id']; ?>"><i class="fas fa-check"></i> Accept</button>
                                        <button class="btn-decline" data-request-id="<?php echo $request['id']; ?>"><i class="fas fa-times"></i> Decline</button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Start a New Call -->
                <div class="card new-call">
                    <h3>Start a Video Call</h3>
                    <p>Select someone you've messaged with to start a video call:</p>
                    
                    <div class="matches-grid">
                        <?php foreach ($matches as $match): ?>
                            <div class="match-card">
                                <?php if ($match['profile_pic']): ?>
                                    <img src="data:image/jpeg;base64,<?php echo base64_encode($match['profile_pic']); ?>" alt="<?php echo htmlspecialchars($match['first_name']); ?>">
                                <?php else: ?>
                                    <div class="match-default-pic"><i class="fas fa-user"></i></div>
                                <?php endif; ?>
                                <h4><?php echo htmlspecialchars($match['first_name'] . ' ' . $match['last_name']); ?></h4>
                                <form method="POST">
                                    <input type="hidden" name="receiver_id" value="<?php echo $match['id']; ?>">
                                    <button type="submit" name="request_call" class="btn-call"><i class="fas fa-video"></i> Request Call</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <?php if (empty($matches)): ?>
                        <div class="no-matches">
                            <p>You need to message someone first before you can video call them.</p>
                            <a href="matches.php" class="btn-primary">Find Matches</a>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- Call Interface (hidden by default) -->
                <div class="card call-interface" id="call-interface" style="display: none;">
                    <div class="call-participants">
                        <div class="participant-video" id="local-video">
                            <video autoplay muted></video>
                            <div class="participant-info">
                                <h4>You</h4>
                            </div>
                        </div>
                        <div class="participant-video" id="remote-video">
                            <video autoplay></video>
                            <div class="participant-info">
                                <h4 id="remote-participant-name">Connecting...</h4>
                            </div>
                        </div>
                    </div>
                    
                    <div class="call-controls">
                        <button class="btn-call-control" id="mute-btn"><i class="fas fa-microphone"></i></button>
                        <button class="btn-call-control" id="video-btn"><i class="fas fa-video"></i></button>
                        <button class="btn-call-control end-call" id="end-call-btn"><i class="fas fa-phone-slash"></i></button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="js/script.js"></script>
    <script>
        // Handle call request actions
        document.querySelectorAll('.btn-accept').forEach(btn => {
            btn.addEventListener('click', function() {
                const requestId = this.getAttribute('data-request-id');
                // In a real app, this would initiate the call
                alert('Call accepted! Setting up the video call...');
                document.getElementById('call-interface').style.display = 'block';
                document.getElementById('remote-participant-name').textContent = this.closest('.request-item').querySelector('h4').textContent;
                
                // Simulate getting local and remote video streams
                navigator.mediaDevices.getUserMedia({ video: true, audio: true })
                    .then(stream => {
                        document.getElementById('local-video').querySelector('video').srcObject = stream;
                        // In a real app, you'd connect to the remote peer here
                    })
                    .catch(err => {
                        console.error('Error accessing media devices:', err);
                    });
            });
        });
        
        document.querySelectorAll('.btn-decline').forEach(btn => {
            btn.addEventListener('click', function() {
                const requestId = this.getAttribute('data-request-id');
                // In a real app, this would send a decline to the server
                alert('Call declined.');
                this.closest('.request-item').remove();
            });
        });
        
        // Call control buttons
        document.getElementById('mute-btn').addEventListener('click', function() {
            this.classList.toggle('active');
            const icon = this.querySelector('i');
            if (this.classList.contains('active')) {
                icon.classList.remove('fa-microphone');
                icon.classList.add('fa-microphone-slash');
            } else {
                icon.classList.remove('fa-microphone-slash');
                icon.classList.add('fa-microphone');
            }
        });
        
        document.getElementById('video-btn').addEventListener('click', function() {
            this.classList.toggle('active');
            const icon = this.querySelector('i');
            if (this.classList.contains('active')) {
                icon.classList.remove('fa-video');
                icon.classList.add('fa-video-slash');
            } else {
                icon.classList.remove('fa-video-slash');
                icon.classList.add('fa-video');
            }
        });
        
        document.getElementById('end-call-btn').addEventListener('click', function() {
            // In a real app, this would end the call and clean up
            document.getElementById('call-interface').style.display = 'none';
            const localVideo = document.getElementById('local-video').querySelector('video');
            if (localVideo.srcObject) {
                localVideo.srcObject.getTracks().forEach(track => track.stop());
            }
        });
    </script>
</body>
</html>