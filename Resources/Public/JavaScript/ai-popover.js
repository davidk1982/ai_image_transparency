/**
 * AI Image Transparency — popover initialiser.
 *
 * Handles two modes without a hard dependency:
 *  - native: a small self-contained popover (no Bootstrap required)
 *  - bs5:    initialises Bootstrap 5 popovers if window.bootstrap.Popover exists
 */
(function () {
    'use strict';

    // Keep an absolutely-positioned box within the viewport horizontally, so the
    // native popover never runs off-screen (important on mobile / near edges).
    function clampHorizontally(box) {
        var margin = 8;
        box.style.left = '0px';
        var rect = box.getBoundingClientRect();
        var viewportWidth = document.documentElement.clientWidth;
        var shift = 0;
        if (rect.right > viewportWidth - margin) {
            shift = rect.right - (viewportWidth - margin);
        }
        if (rect.left - shift < margin) {
            shift = rect.left - margin;
        }
        box.style.left = (shift > 0 ? -Math.round(shift) : 0) + 'px';
    }

    function initNative(root) {
        var triggers = root.querySelectorAll('[data-ai-popover-mode="native"]');
        Array.prototype.forEach.call(triggers, function (trigger) {
            if (trigger.getAttribute('data-ai-popover-ready') === '1') {
                return;
            }
            trigger.setAttribute('data-ai-popover-ready', '1');

            var content = trigger.getAttribute('data-ai-popover-content') || '';
            var box = document.createElement('span');
            box.className = 'ai-transparency__popover';
            // Associate the box with the trigger for assistive technology.
            var boxId = trigger.getAttribute('aria-describedby');
            if (boxId) {
                box.id = boxId;
            }
            box.hidden = true;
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

            // Close button (tap/click to dismiss — no hover, avoids the mobile double-tap).
            var closeBtn = document.createElement('button');
            closeBtn.type = 'button';
            closeBtn.className = 'ai-transparency__popover-close';
            closeBtn.setAttribute('aria-label', trigger.getAttribute('data-ai-popover-close-label') || 'Close');
            // Static, trusted SVG "close" icon (inherits colour via currentColor).
            closeBtn.innerHTML = '<svg viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">'
                + '<path d="M4 4l8 8M12 4l-8 8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>'
                + '</svg>';
            box.appendChild(closeBtn);

            trigger.appendChild(box);

            var toggle = function (show) {
                var visible = typeof show === 'boolean' ? show : box.hidden;
                box.hidden = !visible;
                trigger.setAttribute('aria-expanded', visible ? 'true' : 'false');
                if (visible) {
                    clampHorizontally(box);
                }
            };

            // A single tap/click toggles the popover (no hover/focus open, so touch
            // devices don't need two taps).
            trigger.addEventListener('click', function (e) {
                e.preventDefault();
                toggle();
            });
            trigger.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
                    // Activate like a button (role="button").
                    e.preventDefault();
                    toggle();
                } else if (e.key === 'Escape') {
                    toggle(false);
                }
            });
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                toggle(false);
                trigger.focus();
            });
        });

        bindGlobalDismiss();
    }

    // Close open native popovers on outside click and on Escape (bound once).
    var globalDismissBound = false;
    function bindGlobalDismiss() {
        if (globalDismissBound) {
            return;
        }
        globalDismissBound = true;
        document.addEventListener('click', function (e) {
            closeOpenPopovers(function (trigger) { return !trigger.contains(e.target); });
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeOpenPopovers(function () { return true; });
            }
        });
    }

    function closeOpenPopovers(shouldClose) {
        var boxes = document.querySelectorAll('.ai-transparency__popover');
        Array.prototype.forEach.call(boxes, function (box) {
            if (box.hidden) {
                return;
            }
            var trigger = box.parentElement;
            if (trigger && shouldClose(trigger)) {
                box.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
            }
        });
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

    function appendVerified(tooltip, icon) {
        if (icon.getAttribute('data-ai-badge-verified') !== '1') {
            return;
        }
        var verified = document.createElement('span');
        verified.className = 'ai-transparency__popover-verified';
        verified.textContent = '✓ ' + (icon.getAttribute('data-ai-badge-verified-label') || '');
        tooltip.appendChild(verified);
    }

    function replaceTooltip(button, tooltip) {
        if (tooltip) {
            tooltip.remove();
        }
        button.removeAttribute('aria-describedby');
    }

    function enhanceBadge(button, tooltip) {
        var icon = button ? button.querySelector('img[data-ai-badge-mode]') : null;
        if (!icon || button.getAttribute('data-ai-badge-ready') === '1') {
            return;
        }
        button.setAttribute('data-ai-badge-ready', '1');

        var mode = icon.getAttribute('data-ai-badge-mode');
        var html = icon.getAttribute('data-ai-badge-html') || '';
        var options = { trigger: 'focus', placement: 'top', html: true, content: html };

        if (mode === 'bs5' && window.bootstrap && typeof window.bootstrap.Popover !== 'undefined') {
            replaceTooltip(button, tooltip);
            new window.bootstrap.Popover(button, options);
            return;
        }
        if (tooltip) {
            appendVerified(tooltip, icon);
        }
    }

    function initBadges(root) {
        var icons = root.querySelectorAll('button.image-badge img[data-ai-badge-mode]');
        Array.prototype.forEach.call(icons, function (icon) {
            var button = icon.closest('button');
            var tooltipId = button ? button.getAttribute('aria-describedby') : null;
            enhanceBadge(button, tooltipId ? document.getElementById(tooltipId) : null);
        });
    }

    document.addEventListener('themebase:image-badge-enhanced', function (e) {
        if (e.detail) {
            enhanceBadge(e.detail.button, e.detail.tooltip);
        }
    });

    function init() {
        var root = document;
        initNative(root);
        initBootstrap5(root);
        initBadges(root);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
