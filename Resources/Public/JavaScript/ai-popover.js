/**
 * AI Image Transparency — popover initialiser.
 *
 * Handles three modes without a hard dependency:
 *  - native: a small self-contained popover (no Bootstrap required)
 *  - bs4:    initialises Bootstrap 4 popovers if jQuery + $.fn.popover exist
 *  - bs5:    initialises Bootstrap 5 popovers if window.bootstrap.Popover exists
 */
(function () {
    'use strict';

    function initNative(root) {
        var triggers = root.querySelectorAll('[data-ai-popover-mode="native"]');
        Array.prototype.forEach.call(triggers, function (trigger) {
            if (trigger.getAttribute('data-ai-popover-ready') === '1') {
                return;
            }
            trigger.setAttribute('data-ai-popover-ready', '1');

            var content = trigger.getAttribute('data-ai-popover-content') || '';
            var title = trigger.getAttribute('data-ai-popover-title') || '';
            var box = document.createElement('span');
            box.className = 'ai-transparency__popover';
            box.setAttribute('role', 'tooltip');
            // Associate the box with the trigger for assistive technology.
            var boxId = trigger.getAttribute('aria-describedby');
            if (boxId) {
                box.id = boxId;
            }
            box.hidden = true;
            if (title !== '') {
                var header = document.createElement('span');
                header.className = 'ai-transparency__popover-title';
                header.textContent = title;
                box.appendChild(header);
            }
            var body = document.createElement('span');
            body.className = 'ai-transparency__popover-body';
            body.textContent = content;
            box.appendChild(body);

            // Optional "Content Credentials verified" badge, after the text.
            if (trigger.getAttribute('data-ai-popover-verified') === '1') {
                var verifiedLabel = trigger.getAttribute('data-ai-popover-verified-label') || '';
                var verified = document.createElement('span');
                verified.className = 'ai-transparency__popover-verified';
                verified.textContent = '✓ ' + verifiedLabel;
                box.appendChild(verified);
            }

            trigger.appendChild(box);

            var toggle = function (show) {
                var visible = typeof show === 'boolean' ? show : box.hidden;
                box.hidden = !visible;
                trigger.setAttribute('aria-expanded', visible ? 'true' : 'false');
            };

            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                toggle();
            });
            trigger.addEventListener('mouseenter', function () { toggle(true); });
            trigger.addEventListener('mouseleave', function () { toggle(false); });
            trigger.addEventListener('focus', function () { toggle(true); });
            trigger.addEventListener('blur', function () { toggle(false); });
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                    // Activate like a button (role="button").
                    e.preventDefault();
                    toggle();
                } else if (e.key === 'Escape') {
                    toggle(false);
                }
            });
        });
    }

    function initBootstrap4(root) {
        if (typeof window.jQuery === 'undefined' || typeof window.jQuery.fn.popover === 'undefined') {
            return;
        }
        window.jQuery(root).find('[data-toggle="popover"]').popover();
    }

    function initBootstrap5(root) {
        if (!window.bootstrap || typeof window.bootstrap.Popover === 'undefined') {
            return;
        }
        var triggers = root.querySelectorAll('[data-bs-toggle="popover"]');
        Array.prototype.forEach.call(triggers, function (trigger) {
            if (trigger.getAttribute('data-ai-popover-ready') === '1') {
                return;
            }
            trigger.setAttribute('data-ai-popover-ready', '1');
            new window.bootstrap.Popover(trigger);
        });
    }

    function init() {
        var root = document;
        initNative(root);
        initBootstrap4(root);
        initBootstrap5(root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
