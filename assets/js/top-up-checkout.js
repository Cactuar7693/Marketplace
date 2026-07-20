(function($) {
    'use strict';

    class TopUpCheckout {
        constructor() {
            this.form = document.getElementById('top-up-form');
            this.popup = document.getElementById('checkout-popup');
            this.popupContent = this.popup?.querySelector('.popup__content');
            this.amountInput = document.getElementById('top-up-amount');
            this.quickButtons = document.querySelectorAll('.top-up-btn');
            this.cartIsActive = false;
            
            if (!this.form || !this.popup) return;
            
            this.init();
        }

        init() {
            // Quick amount buttons
            this.quickButtons.forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const value = btn.dataset.value;
                    this.amountInput.value = value;
                });
            });

            // Submit button click - load checkout via AJAX before popup opens
            const submitBtn = document.getElementById('top-up-submit');
            if (submitBtn) {
                submitBtn.addEventListener('click', (e) => {
                    e.preventDefault();
                    this.handleSubmit();
                });
            }

            // Popup close handler - unlock scroll + clear cart
            this.popup.addEventListener('close', () => {
                document.body.style.overflow = '';
            });

            // Page leave handler - clear cart
            window.addEventListener('beforeunload', () => {
                if (this.popup.open) {
                    this.clearCart();
                }
            });

            // Clear cart on page visibility change (when leaving tab)
            document.addEventListener('visibilitychange', () => {
                if (document.hidden && this.popup.open) {
                    this.clearCart();
                }
            });
        }

        async handleSubmit() {
            const formData = new FormData(this.form);
            const productId = formData.get('add-to-cart');
            const quantity = this.amountInput.value;

            // Validate
            if (!quantity || parseFloat(quantity) <= 0) {
                alert('Please enter a valid amount');
                return;
            }

            // Show loading state + open popup + lock scroll
            this.showLoading();
            this.popup.showModal();
            document.body.style.overflow = 'hidden';

            try {
                const response = await fetch(rmTopUp.ajax_url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'rm_top_up_add_to_cart',
                        nonce: rmTopUp.nonce,
                        product_id: productId,
                        quantity: quantity
                    })
                });

                const data = await response.json();

                if (data.success) {
                    this.cartIsActive = true;
                    this.showCheckout(data.data.checkout_html);
                    this.reinitCheckout();
                } else {
                    console.error('Error:', data.data.message);
                    alert(data.data.message || 'Something went wrong');
                    this.popup.close();
                }
            } catch (error) {
                console.error('Error:', error);
                alert('Connection error. Please try again.');
                this.popup.close();
            }
        }

        showLoading() {
            if (!this.popupContent) return;
            this.popupContent.innerHTML = '<div class="checkout-loading">Loading checkout...</div>';
        }

        showCheckout(html) {
            if (!this.popupContent) return;
            this.popupContent.innerHTML = html;
        }

        reinitCheckout() {
            if (typeof jQuery !== 'undefined') {
                jQuery(document.body).trigger('init_checkout');
            }
            this.initSelect();
        }

        initSelect() {
            const selects = this.popupContent.querySelectorAll('select:not(.ts-initialized)');
            
            selects.forEach(el => {
                new TomSelect(el, {
                    allowEmptyOption: true,
                    controlInput: null, // removes search input for simple selects
                    maxOptions: null,
                });
            });
        }

    }

    // Initialize on DOM ready
    document.addEventListener('DOMContentLoaded', () => {
        new TopUpCheckout();
    });

})(jQuery);