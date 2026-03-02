// Admin specific JavaScript

// File upload functionality
document.addEventListener('DOMContentLoaded', function() {
    // File upload
    const uploadArea = document.querySelector('.upload-area');
    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.accept = 'image/*';
    fileInput.style.display = 'none';
    
    if (uploadArea) {
        uploadArea.addEventListener('click', () => {
            fileInput.click();
        });
        
        fileInput.addEventListener('change', function(e) {
            const files = e.target.files;
            if (files.length > 0) {
                // In real app, upload to server
                console.log('Files selected:', files);
                showAdminNotification('Files uploaded successfully!', 'success');
            }
        });
    }
    
    // Table row actions
    document.querySelectorAll('.table-action-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const action = this.querySelector('i').className;
            const row = this.closest('tr');
            const itemId = row.querySelector('td:first-child').textContent;
            
            console.log(`${action} clicked for item ${itemId}`);
        });
    });
    
    // Modal handling
    const modals = document.querySelectorAll('.admin-modal');
    const modalTriggers = document.querySelectorAll('[data-modal-target]');
    const modalCloses = document.querySelectorAll('.modal-close');
    
    modalTriggers.forEach(trigger => {
        trigger.addEventListener('click', function() {
            const modalId = this.getAttribute('data-modal-target');
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.style.display = 'flex';
            }
        });
    });
    
    modalCloses.forEach(close => {
        close.addEventListener('click', function() {
            const modal = this.closest('.admin-modal');
            if (modal) {
                modal.style.display = 'none';
            }
        });
    });
    
    // Close modal when clicking outside
    modals.forEach(modal => {
        modal.addEventListener('click', function(e) {
            if (e.target === this) {
                this.style.display = 'none';
            }
        });
    });
    
    // Form validation
    const adminForms = document.querySelectorAll('.admin-form');
    adminForms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let valid = true;
            
            requiredFields.forEach(field => {
                if (!field.value.trim()) {
                    field.style.borderColor = 'var(--danger)';
                    valid = false;
                } else {
                    field.style.borderColor = '';
                }
            });
            
            if (!valid) {
                e.preventDefault();
                showAdminNotification('Please fill in all required fields', 'error');
            }
        });
    });
});

// Admin notification function
function showAdminNotification(message, type = 'info') {
    // Remove existing notifications
    const existingNotifications = document.querySelectorAll('.admin-notification');
    existingNotifications.forEach(notification => {
        notification.remove();
    });
    
    // Create notification element
    const notification = document.createElement('div');
    notification.className = `admin-notification alert-${type}`;
    notification.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        padding: 15px 20px;
        border-radius: 10px;
        box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        animation: slideInRight 0.3s ease;
        max-width: 400px;
    `;
    
    // Set background based on type
    const colors = {
        success: { bg: 'rgba(0,184,148,0.1)', border: 'rgba(0,184,148,0.3)', color: 'var(--success)' },
        error: { bg: 'rgba(214,48,49,0.1)', border: 'rgba(214,48,49,0.3)', color: 'var(--danger)' },
        info: { bg: 'rgba(9,132,227,0.1)', border: 'rgba(9,132,227,0.3)', color: 'var(--info)' }
    };
    
    notification.style.background = colors[type].bg;
    notification.style.border = `1px solid ${colors[type].border}`;
    notification.style.color = colors[type].color;
    
    notification.innerHTML = `
        <div class="d-flex align-items-center">
            <i class="fas fa-${getIconForType(type)} me-2"></i>
            <span>${message}</span>
        </div>
    `;
    
    document.body.appendChild(notification);
    
    // Remove notification after 5 seconds
    setTimeout(() => {
        notification.style.animation = 'slideOutRight 0.3s ease';
        setTimeout(() => {
            if (notification.parentNode) {
                document.body.removeChild(notification);
            }
        }, 300);
    }, 5000);
}

function getIconForType(type) {
    const icons = {
        success: 'check-circle',
        error: 'exclamation-circle',
        info: 'info-circle'
    };
    return icons[type] || 'info-circle';
}

// Add animation keyframes for admin
const adminStyle = document.createElement('style');
adminStyle.textContent = `
    @keyframes slideInRight {
        from {
            transform: translateX(100%);
            opacity: 0;
        }
        to {
            transform: translateX(0);
            opacity: 1;
        }
    }
    
    @keyframes slideOutRight {
        from {
            transform: translateX(0);
            opacity: 1;
        }
        to {
            transform: translateX(100%);
            opacity: 0;
        }
    }
`;
document.head.appendChild(adminStyle);

// Toggle sidebar for admin (if using sidebar layout)
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');

if (menuToggle && sidebar) {
    menuToggle.addEventListener('click', () => {
        sidebar.classList.toggle('active');
    });
}