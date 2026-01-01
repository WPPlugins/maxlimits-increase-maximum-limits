jQuery(document).ready(function($) {
    
    // --- Tabs Logic ---
    function initTabs() {
        const triggers = $('.tab-btn');
        const contents = $('.tab-content');

        triggers.on('click', function(e) {
            e.preventDefault();
            const target = $(this).data('target');
            
            triggers.removeClass('active');
            $(this).addClass('active');
            
            contents.removeClass('active');
            $('#' + target).addClass('active');
        });
    }
    initTabs();

    // --- Custom Input Limits Toggle ---
    function handleCustomInputs() {
        $('.maxlimits-select').each(function() {
            const select = $(this);
            const wrapper = select.closest('.input-wrapper');
            const customInput = wrapper.find('.maxlimits-custom-input');
            
            function update() {
                if (select.val() === 'custom') {
                    customInput.fadeIn(200).focus();
                    select.css('max-width', '140px');
                } else {
                    customInput.hide();
                    select.css('max-width', '100%');
                }
            }
            
            select.on('change', update);
            update(); // Init
        });
    }
    handleCustomInputs();

    // --- AJAX Save Settings ---
    $('#maxlimits-main-form').on('submit', function(e) {
        e.preventDefault();
        
        const form = $(this);
        const btn = form.find('.submit-btn');
        const originalText = btn.find('.text').text();
        
        // Add loading state
        btn.addClass('loading').prop('disabled', true);
        btn.find('.text').text('Saving...');
        
        // Prepare data
        const formData = new FormData(this);
        formData.append('action', 'maxlimits_save_settings');
        formData.append('security', maxlimitsParams.nonce);

        $.ajax({
            url: maxlimitsParams.ajaxurl,
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function(response) {
                if (response.success) {
                    showToast(response.data.message || 'Settings saved successfully!', 'success');
                    // Refresh server limits display
                    refreshServerLimits();
                } else {
                    showToast(response.data.message || 'Error saving settings.', 'error');
                }
            },
            error: function() {
                showToast('Server error. Please try again.', 'error');
            },
            complete: function() {
                btn.removeClass('loading').prop('disabled', false);
                btn.find('.text').text(originalText);
            }
        });
    });

    // --- Refresh Server Limits (Real-time update) ---
    function refreshServerLimits() {
        const list = $('#maxlimits-server-values');
        list.css('opacity', '0.5');

        $.ajax({
            url: maxlimitsParams.ajaxurl,
            type: 'POST',
            data: {
                action: 'maxlimits_get_server_limits',
                security: maxlimitsParams.nonce
            },
            success: function(response) {
                if (response.success) {
                    list.html(response.data.html);
                }
            },
            complete: function() {
                list.animate({ opacity: 1 }, 200);
            }
        });
    }

    // --- Toast Notification ---
    function showToast(message, type = 'success') {
        // Remove existing
        $('.ml-toast').remove();
        
        const icon = type === 'success' 
            ? '<svg class="ml-toast-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>' 
            : '<svg class="ml-toast-icon" style="color:var(--ml-error)" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>';
            
        const borderClass = type === 'success' ? '' : 'border-left: 4px solid var(--ml-error);';

        const toast = $(`
            <div class="ml-toast" style="${borderClass}">
                ${icon}
                <div class="ml-toast-content">
                    <p>${message}</p>
                </div>
            </div>
        `);
        
        $('body').append(toast);
        
        // Force reflow
        toast[0].offsetWidth;
        
        toast.addClass('show');
        
        setTimeout(() => {
            toast.removeClass('show');
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
});
