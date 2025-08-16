// General DOM ready function
document.addEventListener('DOMContentLoaded', function() {
    // Mobile menu toggle (for responsive design)
    const mobileMenuToggle = document.getElementById('mobile-menu-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (mobileMenuToggle && sidebar) {
        mobileMenuToggle.addEventListener('click', function() {
            sidebar.classList.toggle('active');
        });
    }
    
    // Form validations
    const forms = document.querySelectorAll('form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = form.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    isValid = false;
                    field.classList.add('error');
                } else {
                    field.classList.remove('error');
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });
    });
    
    // Image preview for profile picture upload
    const profilePicInput = document.getElementById('profile_picture');
    if (profilePicInput) {
        profilePicInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.querySelector('.large-profile-pic');
                    if (preview.tagName === 'IMG') {
                        preview.src = e.target.result;
                    } else {
                        const img = document.createElement('img');
                        img.src = e.target.result;
                        img.className = 'large-profile-pic';
                        preview.replaceWith(img);
                    }
                }
                reader.readAsDataURL(file);
            }
        });
    }
    
    // Gallery image upload preview
    const galleryUploadInput = document.getElementById('new_photo');
    if (galleryUploadInput) {
        galleryUploadInput.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                // In a real app, you would upload the image here
                alert('Image selected. In a real app, this would upload the image.');
                this.form.submit();
            }
        });
    }
    
    // Delete gallery image
    const deleteButtons = document.querySelectorAll('.gallery-actions button');
    deleteButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            if (confirm('Are you sure you want to delete this photo?')) {
                // In a real app, you would send a request to delete the image
                this.closest('.gallery-item').remove();
            }
        });
    });
    
    // Like button functionality
    const likeButtons = document.querySelectorAll('.btn-like');
    likeButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            this.innerHTML = '<i class="fas fa-heart"></i> Liked';
            this.classList.add('liked');
            
            // In a real app, you would send an AJAX request to save the like
            setTimeout(() => {
                this.innerHTML = '<i class="fas fa-heart"></i> Like';
                this.classList.remove('liked');
            }, 1000);
        });
    });
    
    // Message button functionality
    const messageButtons = document.querySelectorAll('.btn-message');
    messageButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            const userId = this.getAttribute('data-user-id');
            // In a real app, this would redirect to messages with that user
            window.location.href = `messages.php?user_id=${userId}`;
        });
    });
    
    // Simulate real-time messaging
    const messagesList = document.getElementById('messages-list');
    if (messagesList) {
        // Scroll to bottom of messages
        messagesList.scrollTop = messagesList.scrollHeight;
        
        // In a real app, you would use WebSockets for real-time updates
        // This is just a simulation
        setInterval(() => {
            const lastMessage = messagesList.lastElementChild;
            if (lastMessage && lastMessage.classList.contains('received')) {
                const newMessage = document.createElement('div');
                newMessage.className = 'message received';
                newMessage.innerHTML = `
                    <div class="message-content">
                        <p>Thanks for your message! I'll get back to you soon.</p>
                        <span class="message-time">Just now</span>
                    </div>
                `;
                messagesList.appendChild(newMessage);
                messagesList.scrollTop = messagesList.scrollHeight;
            }
        }, 10000);
    }
});

// Video call simulation
function startVideoCall() {
    // In a real app, this would use WebRTC to establish a video call
    alert('Starting video call... This would connect using WebRTC in a real app.');
    
    // Get user media
    navigator.mediaDevices.getUserMedia({ video: true, audio: true })
        .then(stream => {
            const localVideo = document.getElementById('local-video');
            if (localVideo) {
                localVideo.srcObject = stream;
            }
        })
        .catch(err => {
            console.error('Error accessing media devices:', err);
        });
}

// End video call
function endVideoCall() {
    // In a real app, this would clean up the WebRTC connection
    alert('Ending video call...');
    
    const localVideo = document.getElementById('local-video');
    if (localVideo && localVideo.srcObject) {
        localVideo.srcObject.getTracks().forEach(track => track.stop());
    }
}

