// Password visibility toggle
document.getElementById('togglePassword').addEventListener('click', function() {
    const password = document.getElementById('password');
    const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
    password.setAttribute('type', type);
    this.querySelector('i').classList.toggle('fa-eye');
    this.querySelector('i').classList.toggle('fa-eye-slash');
});

// Form validation
document.getElementById('loginForm').addEventListener('submit', function(e) {
    const username = document.getElementById('username').value.trim();
    const password = document.getElementById('password').value;
    
    if (!username || !password) {
        e.preventDefault();
        alert('Please enter both username and password');
    }
});

// Remember me functionality
document.addEventListener('DOMContentLoaded', function() {
    // Check for saved username
    const savedUsername = localStorage.getItem('rememberedUsername');
    if (savedUsername) {
        document.getElementById('username').value = savedUsername;
        document.getElementById('remember').checked = true;
    }
});

// Save username when remember me is checked
document.getElementById('remember').addEventListener('change', function() {
    if (this.checked) {
        const username = document.getElementById('username').value.trim();
        if (username) {
            localStorage.setItem('rememberedUsername', username);
        }
    } else {
        localStorage.removeItem('rememberedUsername');
    }
});