document.addEventListener('DOMContentLoaded', function () {

    const input = document.getElementById('top-up-amount');
    const buttons = document.querySelectorAll('.top-up-btn');
    const submitBtn = document.getElementById('top-up-submit');

    if (!input || !buttons.length || !submitBtn) return;

    // Get min/max values from input attributes
    const min = parseFloat(input.getAttribute('min')) || 1;
    const max = parseFloat(input.getAttribute('max')) || 1000;

    // Function to validate and enable/disable submit button
    function validateInput() {
        const value = input.value;
        const numValue = parseFloat(value);
        
        // Check if valid and within range
        if (value === '' || isNaN(numValue) || numValue < min || numValue > max) {
            submitBtn.disabled = true;
            submitBtn.style.opacity = '0.5';
            submitBtn.style.cursor = 'not-allowed';
            return false;
        } else {
            submitBtn.disabled = false;
            submitBtn.style.opacity = '1';
            submitBtn.style.cursor = 'pointer';
            return true;
        }
    }

    // Auto-fix on blur (when user leaves the field)
    input.addEventListener('blur', function() {
        let value = input.value;
        
        // Skip if empty
        if (value === '') return;
        
        // Remove any non-numeric characters except decimal point
        value = value.replace(/[^\d.]/g, '');
        
        // Allow only one decimal point
        const parts = value.split('.');
        if (parts.length > 2) {
            value = parts[0] + '.' + parts.slice(1).join('');
        }
        
        let numValue = parseFloat(value);
        
        // If invalid number, set to min
        if (isNaN(numValue)) {
            input.value = min.toFixed(2);
            validateInput();
            return;
        }
        
        // Fix if more than 2 decimals - round to 2 decimals
        if (parts.length === 2 && parts[1].length > 2) {
            numValue = Math.round(numValue * 100) / 100;
        }
        
        // Auto-fix: if exceeds max, set to max
        if (numValue > max) {
            numValue = max;
        }
        
        // Auto-fix: if below min, set to min
        if (numValue < min) {
            numValue = min;
        }
        
        // Format to 2 decimal places
        input.value = numValue.toFixed(2);
        validateInput();
    });

    // Validate on input change (just for button state)
    input.addEventListener('input', validateInput);
    
    // Prevent pasting invalid content
    input.addEventListener('paste', function(e) {
        setTimeout(validateInput, 0);
    });

    // Initial validation
    validateInput();

    // Quick select buttons
    buttons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            const value = parseInt(this.dataset.value, 10);

            if (isNaN(value)) return;
            if (value < min || value > max) return;

            input.value = value.toFixed(2);
            validateInput();
        });
    });
});




