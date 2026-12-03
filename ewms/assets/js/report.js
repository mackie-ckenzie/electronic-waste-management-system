// Form validation
document.getElementById('reportForm').addEventListener('submit', function(e) {
    const quantity = document.getElementById('quantity').value;
    const category = document.getElementById('category_id').value;
    const address = document.getElementById('pickup_address').value;
    
    if (!category) {
        e.preventDefault();
        alert('Please select a waste category');
        return;
    }
    
    if (quantity <= 0) {
        e.preventDefault();
        alert('Please enter a valid quantity');
        return;
    }
    
    if (!address.trim()) {
        e.preventDefault();
        alert('Please enter a pickup address');
        return;
    }
});

// Set minimum date to today
document.addEventListener('DOMContentLoaded', function() {
    const dateInput = document.getElementById('preferred_date');
    if (dateInput) {
        const today = new Date().toISOString().split('T')[0];
        dateInput.min = today;
    }
});

// Preview address from user profile
document.getElementById('use_profile_address').addEventListener('click', function() {
    // This would need profile address passed from PHP
    // We'll implement this later
});

// Quantity validation
document.getElementById('quantity').addEventListener('input', function(e) {
    let value = parseFloat(e.target.value);
    if (value < 0) {
        e.target.value = 0;
    }
});

// Category info display
document.getElementById('category_id').addEventListener('change', function(e) {
    const selected = e.target.options[e.target.selectedIndex];
    if (selected.value) {
        const hazardLevel = selected.text.match(/\((.*?)\)/);
        if (hazardLevel) {
            showCategoryInfo(hazardLevel[1]);
        }
    }
});

function showCategoryInfo(hazardLevel) {
    const infoDiv = document.getElementById('category_info') || createCategoryInfo();
    
    let message = '';
    let alertClass = 'info';
    
    switch(hazardLevel.toLowerCase()) {
        case 'high':
            message = '⚠️ This category contains highly hazardous materials. Please handle with care and ensure proper packaging.';
            alertClass = 'danger';
            break;
        case 'medium':
            message = '⚠️ This category contains materials that require careful handling.';
            alertClass = 'warning';
            break;
        case 'low':
            message = '✅ This category has low hazard level. Still, please ensure proper packaging.';
            alertClass = 'success';
            break;
    }
    
    infoDiv.innerHTML = `
        <div class="alert alert-${alertClass} mt-2">
            <i class="fas fa-info-circle me-2"></i>${message}
        </div>
    `;
}

function createCategoryInfo() {
    const infoDiv = document.createElement('div');
    infoDiv.id = 'category_info';
    document.getElementById('category_id').parentElement.appendChild(infoDiv);
    return infoDiv;
}
// Prevent double form submission
document.getElementById('reportForm')?.addEventListener('submit', function(e) {
    const submitButton = this.querySelector('button[type="submit"]');
    if (submitButton.disabled) {
        e.preventDefault();
        return;
    }
    submitButton.disabled = true;
    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Submitting...';
});