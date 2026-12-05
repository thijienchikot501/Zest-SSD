/**
 * ============================================================
 * practice.js - AI Practice Question Generator JavaScript
 * ZEST SSD E-Learning Platform
 * ============================================================
 */

/**
 * Initialize the practice page
 */
function initializePracticePage() {
    console.log('AI Practice Generator initialized');
    
    // Setup sidebar toggle
    setupSidebarToggle();
    
    // Setup profile dropdown
    setupProfileDropdown();
    
    // Setup notification button
    setupNotificationButton();
    
    // Setup settings button
    setupSettingsButton();
    
    // Load recommendation count
    loadRecommendationCount();
}

/**
 * Setup sidebar toggle for mobile
 */
function setupSidebarToggle() {
    const toggleBtn = document.querySelector('.sidebar-toggle');
    const sidebar = document.querySelector('.sidebar');
    
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function() {
            sidebar.classList.toggle('active');
            document.body.classList.toggle('sidebar-open');
        });
    }
}

/**
 * Setup profile dropdown
 */
function setupProfileDropdown() {
    const profileBtn = document.querySelector('.profile-btn');
    const dropdown = document.querySelector('.dropdown-menu');
    
    if (profileBtn && dropdown) {
        profileBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            dropdown.classList.toggle('active');
        });
        
        document.addEventListener('click', function(e) {
            if (!dropdown.contains(e.target) && !profileBtn.contains(e.target)) {
                dropdown.classList.remove('active');
            }
        });
    }
}

/**
 * Setup notification button
 */
function setupNotificationButton() {
    const notifBtn = document.getElementById('notificationBtn');
    if (notifBtn) {
        notifBtn.addEventListener('click', function() {
            showToast('No new notifications', 'info');
        });
    }
}

/**
 * Setup settings button
 */
function setupSettingsButton() {
    const settingsBtn = document.getElementById('settingsBtn');
    if (settingsBtn) {
        settingsBtn.addEventListener('click', function() {
            window.location.href = '../settings.php';
        });
    }
}

/**
 * Load recommendation count
 */
function loadRecommendationCount() {
    fetch('../api/get_recommendation_count.php', {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.count > 0) {
            const badge = document.getElementById('recommendation-badge');
            if (badge) {
                badge.textContent = data.count;
                badge.style.display = 'inline';
            }
        }
    })
    .catch(error => {
        console.error('Error loading recommendations:', error);
    });
}

/**
 * Handle generate form submission
 */
function handleGenerateSubmit(e) {
    e.preventDefault();
    
    const form = e.target;
    const formData = new FormData(form);
    const generateBtn = document.getElementById('generateBtn');
    
    // Validate form
    if (!form.checkValidity()) {
        form.reportValidity();
        return;
    }
    
    // Disable button and show loading
    generateBtn.disabled = true;
    generateBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
    
    // Show loading overlay
    showLoadingOverlay();
    
    // Submit form using Fetch API
    fetch(form.action, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Hide loading overlay
            hideLoadingOverlay();
            
            // Show success message
            showToast('Questions generated successfully!', 'success');
            
            // Display the generated paper
            displayGeneratedPaper(data);
            
            // Enable button
            generateBtn.disabled = false;
            generateBtn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Generate Questions';
        } else {
            throw new Error(data.message || 'Failed to generate questions');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        hideLoadingOverlay();
        showToast(error.message || 'An error occurred while generating questions', 'error');
        
        // Enable button
        generateBtn.disabled = false;
        generateBtn.innerHTML = '<i class="fas fa-wand-magic-sparkles"></i> Generate Questions';
    });
}

/**
 * Show loading overlay with progress simulation
 */
function showLoadingOverlay() {
    const overlay = document.getElementById('loadingOverlay');
    const progressBar = document.getElementById('progressBar');
    const loadingStatus = document.getElementById('loadingStatus');
    const loadingTip = document.getElementById('loadingTip');
    
    if (!overlay) return;
    
    // Show overlay
    overlay.style.display = 'flex';
    
    // Reset progress
    let progress = 0;
    progressBar.style.width = '0%';
    
    // Tips array
    const tips = [
        'AI is analyzing your requirements',
        'Generating personalized questions just for you',
        'Creating comprehensive marking scheme',
        'Preparing detailed teacher notes',
        'Almost ready...'
    ];
    
    // Simulate progress
    const interval = setInterval(() => {
        progress += Math.random() * 5 + 1;
        if (progress > 100) progress = 100;
        
        progressBar.style.width = progress + '%';
        
        // Update status based on progress
        if (progress < 30) {
            loadingStatus.textContent = 'Analyzing requirements...';
            loadingTip.textContent = tips[0];
        } else if (progress < 60) {
            loadingStatus.textContent = 'Generating questions...';
            loadingTip.textContent = tips[1];
        } else if (progress < 80) {
            loadingStatus.textContent = 'Creating marking scheme...';
            loadingTip.textContent = tips[2];
        } else if (progress < 95) {
            loadingStatus.textContent = 'Preparing teacher notes...';
            loadingTip.textContent = tips[3];
        } else {
            loadingStatus.textContent = 'Finalizing your paper...';
            loadingTip.textContent = tips[4];
        }
        
        if (progress >= 100) {
            clearInterval(interval);
        }
    }, 300);
    
    // Store interval for cleanup
    overlay.dataset.progressInterval = interval;
}

/**
 * Hide loading overlay
 */
function hideLoadingOverlay() {
    const overlay = document.getElementById('loadingOverlay');
    if (overlay) {
        // Clear progress interval
        if (overlay.dataset.progressInterval) {
            clearInterval(parseInt(overlay.dataset.progressInterval));
        }
        overlay.style.display = 'none';
    }
}

/**
 * Display generated paper
 */
function displayGeneratedPaper(data) {
    // This function will display the generated paper
    // Implementation will be in the exam display section
    console.log('Displaying generated paper:', data);
    
    // Redirect to exam page or display in modal
    if (data.practice_id) {
        window.location.href = `exam.php?id=${data.practice_id}`;
    }
}

/**
 * Load saved paper
 */
function loadSavedPaper(paperId) {
    showToast('Loading paper...', 'info');
    
    fetch(`load_practice.php?id=${paperId}`, {
        method: 'GET',
        headers: {
            'Content-Type': 'application/json'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            displayGeneratedPaper(data);
        } else {
            showToast(data.message || 'Failed to load paper', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showToast('An error occurred while loading the paper', 'error');
    });
}

/**
 * Delete saved paper with confirmation
 */
function deleteSavedPaper(paperId) {
    showConfirmationDialog(
        'Delete Paper',
        'Are you sure you want to delete this saved paper? This action cannot be undone.',
        () => {
            showToast('Deleting paper...', 'info');
            
            fetch(`delete_practice.php?id=${paperId}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': document.querySelector('[name="csrf_token"]').value
                }
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Paper deleted successfully', 'success');
                    // Remove from UI
                    const paperItem = document.querySelector(`.saved-paper-item[data-id="${paperId}"]`);
                    if (paperItem) {
                        paperItem.remove();
                    }
                } else {
                    showToast(data.message || 'Failed to delete paper', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('An error occurred while deleting the paper', 'error');
            });
        }
    );
}

/**
 * Perform global search
 */
function performSearch(query) {
    if (query.trim().length < 2) {
        showToast('Please enter at least 2 characters to search', 'warning');
        return;
    }
    
    showToast(`Searching for "${query}"...`, 'info');
    
    // Redirect to search results page
    window.location.href = `../search.php?q=${encodeURIComponent(query)}`;
}

/**
 * Show toast notification
 */
function showToast(message, type = 'info', duration = 4000) {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    
    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info-circle'
    };
    
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    toast.innerHTML = `
        <div class="toast-icon">
            <i class="fas ${icons[type] || icons.info}"></i>
        </div>
        <div class="toast-content">${message}</div>
        <button class="toast-close" aria-label="Close notification">
            <i class="fas fa-times"></i>
        </button>
    `;
    
    container.appendChild(toast);
    
    // Add close handler
    toast.querySelector('.toast-close').addEventListener('click', function() {
        toast.remove();
    });
    
    // Auto remove after duration
    setTimeout(() => {
        if (toast.parentNode) {
            toast.remove();
        }
    }, duration);
}

/**
 * Show confirmation dialog
 */
function showConfirmationDialog(title, message, onConfirm) {
    // Create modal overlay
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
        <div class="modal-content">
            <div class="modal-header">
                <h3>${title}</h3>
                <button class="modal-close" aria-label="Close">
                    <i class="fas fa-times"></i>
                </button>
            </div>
            <div class="modal-body">
                <p>${message}</p>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-cancel">Cancel</button>
                <button class="btn btn-danger modal-confirm">Confirm</button>
            </div>
        </div>
    `;
    
    document.body.appendChild(overlay);
    
    // Handle confirmation
    overlay.querySelector('.modal-confirm').addEventListener('click', function() {
        overlay.remove();
        if (typeof onConfirm === 'function') {
            onConfirm();
        }
    });
    
    // Handle cancellation
    overlay.querySelector('.modal-cancel').addEventListener('click', function() {
        overlay.remove();
    });
    
    overlay.querySelector('.modal-close').addEventListener('click', function() {
        overlay.remove();
    });
    
    // Click outside to close
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) {
            overlay.remove();
        }
    });
}

/**
 * Keyboard shortcuts
 */
document.addEventListener('keydown', function(e) {
    // Ctrl+Enter to submit form
    if (e.ctrlKey && e.key === 'Enter') {
        const form = document.getElementById('questionGeneratorForm');
        if (form) {
            e.preventDefault();
            form.dispatchEvent(new Event('submit'));
        }
    }
    
    // Escape to close modals
    if (e.key === 'Escape') {
        const modals = document.querySelectorAll('.modal-overlay');
        modals.forEach(modal => modal.remove());
        
        const toasts = document.querySelectorAll('.toast');
        toasts.forEach(toast => toast.remove());
    }
});

/**
 * Auto-save functionality
 */
let autoSaveInterval = null;

function startAutoSave(practiceId) {
    if (autoSaveInterval) {
        clearInterval(autoSaveInterval);
    }
    
    const interval = parseInt(document.querySelector('[name="auto_save_interval"]')?.value || 30) * 1000;
    
    autoSaveInterval = setInterval(() => {
        autoSaveProgress(practiceId);
    }, interval);
}

function stopAutoSave() {
    if (autoSaveInterval) {
        clearInterval(autoSaveInterval);
        autoSaveInterval = null;
    }
}

function autoSaveProgress(practiceId) {
    // This will be implemented when answering mode is active
    console.log('Auto-saving progress...');
}

/**
 * Export functionality
 */
function exportPaper(practiceId, format) {
    const endpoints = {
        pdf: 'export_pdf.php',
        word: 'export_word.php',
        print: 'print'
    };
    
    if (format === 'print') {
        window.print();
        return;
    }
    
    const url = `${endpoints[format] || endpoints.pdf}?id=${practiceId}`;
    window.open(url, '_blank');
}

/**
 * Share functionality
 */
function sharePaper(practiceId, method) {
    const shareUrl = `${window.location.origin}/student/ai/share.php?id=${practiceId}`;
    
    switch (method) {
        case 'email':
            window.location.href = `mailto:?subject=Check out this practice paper&body=I generated this practice paper using ZEST SSD AI. View it here: ${shareUrl}`;
            break;
        case 'whatsapp':
            window.open(`https://wa.me/?text=Check out this practice paper I generated using ZEST SSD AI: ${shareUrl}`, '_blank');
            break;
        case 'link':
            navigator.clipboard.writeText(shareUrl).then(() => {
                showToast('Link copied to clipboard!', 'success');
            }).catch(() => {
                showToast('Failed to copy link', 'error');
            });
            break;
        default:
            showToast('Share method not supported', 'error');
    }
}