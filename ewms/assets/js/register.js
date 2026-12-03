// Password visibility toggle
document.getElementById('togglePassword').addEventListener('click', function() {
    const password = document.getElementById('password');
    const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
    password.setAttribute('type', type);
    this.querySelector('i').classList.toggle('fa-eye');
    this.querySelector('i').classList.toggle('fa-eye-slash');
});

// Real-time password strength indicator
document.getElementById('password').addEventListener('input', function() {
    const password = this.value;
    const strength = checkPasswordStrength(password);
    updatePasswordStrengthIndicator(strength);
});

function checkPasswordStrength(password) {
    let strength = 0;
    
    // Length check
    if (password.length >= 8) strength += 25;
    
    // Contains lowercase
    if (password.match(/[a-z]+/)) strength += 25;
    
    // Contains uppercase
    if (password.match(/[A-Z]+/)) strength += 25;
    
    // Contains numbers
    if (password.match(/[0-9]+/)) strength += 25;
    
    return strength;
}

function updatePasswordStrengthIndicator(strength) {
    const indicator = document.getElementById('password-strength') || createStrengthIndicator();
    
    indicator.style.width = strength + '%';
    
    if (strength < 50) {
        indicator.className = 'progress-bar bg-danger';
        indicator.textContent = 'Weak';
    } else if (strength < 75) {
        indicator.className = 'progress-bar bg-warning';
        indicator.textContent = 'Medium';
    } else {
        indicator.className = 'progress-bar bg-success';
        indicator.textContent = 'Strong';
    }
}

function createStrengthIndicator() {
    const passwordField = document.getElementById('password');
    const progressDiv = document.createElement('div');
    progressDiv.className = 'progress mt-2';
    progressDiv.style.height = '20px';
    
    const indicator = document.createElement('div');
    indicator.id = 'password-strength';
    indicator.className = 'progress-bar';
    indicator.style.width = '0%';
    
    progressDiv.appendChild(indicator);
    passwordField.parentElement.parentElement.appendChild(progressDiv);
    
    return indicator;
}

// Password match validation
document.getElementById('confirm_password').addEventListener('input', function() {
    const password = document.getElementById('password').value;
    const confirm = this.value;
    
    if (password !== confirm) {
        this.setCustomValidity('Passwords do not match');
        this.classList.add('is-invalid');
        
        // Create or update error message
        let errorDiv = this.parentElement.parentElement.querySelector('.invalid-feedback');
        if (!errorDiv) {
            errorDiv = document.createElement('div');
            errorDiv.className = 'invalid-feedback';
            this.parentElement.parentElement.appendChild(errorDiv);
        }
        errorDiv.textContent = 'Passwords do not match';
    } else {
        this.setCustomValidity('');
        this.classList.remove('is-invalid');
        this.classList.add('is-valid');
    }
});

// Username availability check (AJAX)
let usernameTimeout;
document.getElementById('username').addEventListener('input', function() {
    clearTimeout(usernameTimeout);
    const username = this.value;
    
    if (username.length >= 3) {
        usernameTimeout = setTimeout(function() {
            checkUsernameAvailability(username);
        }, 500);
    }
});

function checkUsernameAvailability(username) {
    fetch('check_username.php?username=' + encodeURIComponent(username))
        .then(response => response.json())
        .then(data => {
            const usernameField = document.getElementById('username');
            if (data.available) {
                usernameField.setCustomValidity('');
                usernameField.classList.remove('is-invalid');
                usernameField.classList.add('is-valid');
            } else {
                usernameField.setCustomValidity('Username taken');
                usernameField.classList.remove('is-valid');
                usernameField.classList.add('is-invalid');
                
                let errorDiv = usernameField.parentElement.parentElement.querySelector('.invalid-feedback');
                if (!errorDiv) {
                    errorDiv = document.createElement('div');
                    errorDiv.className = 'invalid-feedback';
                    usernameField.parentElement.parentElement.appendChild(errorDiv);
                }
                errorDiv.textContent = 'Username is already taken';
            }
        });
}

// Email validation
document.getElementById('email').addEventListener('blur', function() {
    const email = this.value;
    if (email && !validateEmail(email)) {
        this.setCustomValidity('Invalid email format');
        this.classList.add('is-invalid');
    } else {
        this.setCustomValidity('');
        this.classList.remove('is-invalid');
    }
});

function validateEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
}

// Form submission validation
document.getElementById('registrationForm').addEventListener('submit', function(e) {
    const password = document.getElementById('password').value;
    const confirm = document.getElementById('confirm_password').value;
    
    if (password !== confirm) {
        e.preventDefault();
        alert('Passwords do not match!');
    }
});

// Phone number formatting
document.getElementById('phone').addEventListener('input', function(e) {
    let value = e.target.value.replace(/\D/g, '');
    if (value.length > 10) value = value.slice(0, 10);
    
    if (value.length > 0) {
        if (value.length <= 3) {
            e.target.value = value;
        } else if (value.length <= 6) {
            e.target.value = value.slice(0, 3) + '-' + value.slice(3);
        } else {
            e.target.value = value.slice(0, 3) + '-' + value.slice(3, 6) + '-' + value.slice(6);
        }
    }
});

// Show password strength indicator on focus
document.getElementById('password').addEventListener('focus', function() {
    if (!document.getElementById('password-strength')) {
        createStrengthIndicator();
    }
});