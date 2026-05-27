/**
 * Plugin Repository - UI Scripts
 */
document.addEventListener('DOMContentLoaded', function () {

    // Sidebar Mobile Toggle
    const toggleBtn = document.getElementById('mobile-menu-toggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    if (toggleBtn) {
        toggleBtn.addEventListener('click', function (e) {
            e.preventDefault();
            console.log('Toggle clicked');
            sidebar.classList.add('open');
            overlay.classList.add('show');
        });
    }

    if (overlay) {
        overlay.addEventListener('click', function () {
            sidebar.classList.remove('open');
            overlay.classList.remove('show');
        });
    }

    // Modal Helpers
    window.openModal = function (id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }
    };

    window.closeModal = function (id) {
        const modal = document.getElementById(id);
        if (modal) {
            modal.classList.remove('active');
            document.body.style.overflow = 'auto';
        }
    };

    // Close modal on background click
    window.onclick = function (event) {
        if (event.target.classList.contains('modal-overlay')) {
            event.target.classList.remove('active');
            document.body.style.overflow = 'auto';
        }
    };

    // Custom File input labels
    document.querySelectorAll('.custom-file-input').forEach(input => {
        input.addEventListener('change', function (e) {
            const fileName = e.target.files[0] ? e.target.files[0].name : 'Escolher arquivo...';
            const label = this.nextElementSibling;
            if (label && label.classList.contains('custom-file-label')) {
                label.textContent = fileName;
            }
        });
    });

});

/**
 * Notification System (Toast)
 * Matches Meu Plantão design
 */
let notificationContainer = null;

function showNotification(message, type = 'success') {
    // Create container if it doesn't exist
    if (!notificationContainer) {
        notificationContainer = document.createElement('div');
        notificationContainer.id = 'notification-container';
        document.body.appendChild(notificationContainer);
    }

    // Icon mapping
    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        info: 'fa-info-circle'
    };

    // Titles mapping
    const titles = {
        success: 'Sucesso!',
        error: 'Erro!',
        info: 'Informação'
    };

    // Create notification element
    const notification = document.createElement('div');
    notification.className = `wam-notification ${type}`;
    notification.innerHTML = `
        <i class="fas ${icons[type] || icons.info}"></i>
        <div class="wam-notification-content">
            <div class="wam-notification-title">${titles[type] || titles.info}</div>
            <div class="wam-notification-message">${message}</div>
        </div>
    `;

    notificationContainer.appendChild(notification);

    // Trigger animation
    setTimeout(() => {
        notification.classList.add('show');
    }, 100);

    // Auto remove after 4 seconds
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => {
            notification.remove();
        }, 500);
    }, 4000);
}

// Alias for compatibility
window.showSuccess = function (message) {
    showNotification(message, 'success');
};

window.showError = function (message) {
    showNotification(message, 'error');
};

window.showInfo = function (message) {
    showNotification(message, 'info');
};

window.showNotification = showNotification;
