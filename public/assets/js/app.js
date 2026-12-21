(function () {
    'use strict';

    var THEME_KEY = 'origir-cc-theme';
    var root = document.documentElement;

    /* Theme toggle ------------------------------------------------------- */
    function applyTheme(theme) {
        root.dataset.theme = theme === 'light' ? 'light' : 'dark';
        try {
            localStorage.setItem(THEME_KEY, root.dataset.theme);
        } catch (err) { /* storage unavailable */ }
    }

    function toggleTheme() {
        applyTheme(root.dataset.theme === 'light' ? 'dark' : 'light');
    }

    document.addEventListener('click', function (event) {
        var target = event.target;

        var themeBtn = target.closest('[data-theme-toggle]');
        if (themeBtn) {
            toggleTheme();
            return;
        }

        /* Public mobile navigation -------------------------------------- */
        var navBtn = target.closest('[data-nav-toggle]');
        if (navBtn) {
            var nav = document.querySelector('[data-site-nav]');
            if (nav) {
                var open = nav.classList.toggle('is-open');
                navBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            return;
        }

        /* Admin off-canvas navigation ----------------------------------- */
        var adminBtn = target.closest('[data-admin-nav-toggle]');
        if (adminBtn) {
            var side = document.querySelector('.admin-side');
            if (side) {
                var adminOpen = side.classList.toggle('is-open');
                document.body.classList.toggle('admin-nav-open', adminOpen);
                adminBtn.setAttribute('aria-expanded', adminOpen ? 'true' : 'false');
            }
            return;
        }

        if (document.body.classList.contains('admin-nav-open') && !target.closest('.admin-side')) {
            closeAdminNav();
            return;
        }

        if (target.closest('.site-nav a')) {
            var siteNav = document.querySelector('[data-site-nav]');
            var siteBtn = document.querySelector('[data-nav-toggle]');
            if (siteNav) {
                siteNav.classList.remove('is-open');
            }
            if (siteBtn) {
                siteBtn.setAttribute('aria-expanded', 'false');
            }
            return;
        }

        /* Dismiss flash messages ---------------------------------------- */
        var dismiss = target.closest('[data-dismiss="flash"]');
        if (dismiss) {
            var flash = dismiss.closest('.flash');
            if (flash) {
                flash.remove();
            }
            return;
        }

        /* Copy buttons --------------------------------------------------- */
        var copyBtn = target.closest('[data-copy-text]');
        if (copyBtn) {
            copyText(copyBtn.getAttribute('data-copy-text') || '', copyBtn);
            return;
        }
    });

    function closeAdminNav() {
        var side = document.querySelector('.admin-side');
        var btn = document.querySelector('[data-admin-nav-toggle]');
        if (side) {
            side.classList.remove('is-open');
        }
        document.body.classList.remove('admin-nav-open');
        if (btn) {
            btn.setAttribute('aria-expanded', 'false');
        }
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeAdminNav();
            var nav = document.querySelector('[data-site-nav]');
            var navBtn = document.querySelector('[data-nav-toggle]');
            if (nav) {
                nav.classList.remove('is-open');
            }
            if (navBtn) {
                navBtn.setAttribute('aria-expanded', 'false');
            }
        }

        /* "/" focuses project search when not typing in a field ---------- */
        if (event.key === '/' && !isTyping(event.target)) {
            var search = document.querySelector('[data-project-search]');
            if (search) {
                event.preventDefault();
                search.focus();
            }
        }
    });

    function isTyping(el) {
        if (!el || !el.tagName) {
            return false;
        }
        var tag = el.tagName.toLowerCase();
        return tag === 'input' || tag === 'textarea' || tag === 'select' || el.isContentEditable;
    }

    /* Clipboard ------------------------------------------------------------ */
    function copyText(text, button) {
        if (!text) {
            return;
        }
        var done = function () {
            if (button) {
                button.classList.add('is-copied');
                window.setTimeout(function () {
                    button.classList.remove('is-copied');
                }, 1600);
            }
            showToast(button && button.getAttribute('data-toast') ? button.getAttribute('data-toast') : '已复制到剪贴板');
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done).catch(function () {
                fallbackCopy(text, done);
            });
        } else {
            fallbackCopy(text, done);
        }
    }

    function fallbackCopy(text, done) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.left = '-9999px';
        area.style.top = '0';
        document.body.appendChild(area);
        area.select();
        try {
            document.execCommand('copy');
            done();
        } catch (err) {
            showToast('复制失败，请手动选择文本复制', true);
        }
        document.body.removeChild(area);
    }

    /* Toasts --------------------------------------------------------------- */
    var toastStack = document.getElementById('toast-stack');

    function showToast(message, isError) {
        if (!toastStack) {
            return;
        }
        var toast = document.createElement('div');
        toast.className = 'toast' + (isError ? ' is-error' : '');
        toast.textContent = message;
        toastStack.appendChild(toast);
        window.requestAnimationFrame(function () {
            toast.classList.add('is-visible');
        });
        window.setTimeout(function () {
            toast.classList.remove('is-visible');
            window.setTimeout(function () {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 240);
        }, 2200);
    }

    /* Project search on the home page -------------------------------------- */
    var searchInput = document.querySelector('[data-project-search]');
    var projectCards = Array.prototype.slice.call(document.querySelectorAll('[data-project-card]'));
    var emptyNote = document.querySelector('[data-project-empty]');

    if (searchInput && projectCards.length) {
        var filterProjects = function () {
            var query = searchInput.value.trim().toLowerCase();
            var visible = 0;
            projectCards.forEach(function (card) {
                var haystack = (card.getAttribute('data-search') || '').toLowerCase();
                var match = query === '' || haystack.indexOf(query) !== -1;
                card.hidden = !match;
                if (match) {
                    visible++;
                }
            });
            if (emptyNote) {
                emptyNote.hidden = visible !== 0;
            }
        };
        searchInput.addEventListener('input', filterProjects);
    }

    /* Confirmation dialogs + loading state --------------------------------- */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.matches) {
            return;
        }
        var confirmText = form.getAttribute('data-confirm');
        if (confirmText && !window.confirm(confirmText)) {
            event.preventDefault();
            return;
        }
        if (form.hasAttribute('data-loading-form')) {
            var submit = form.querySelector('button[type="submit"]');
            if (submit && !submit.disabled) {
                submit.classList.add('is-loading');
                var label = submit.querySelector('[data-loading-label]');
                if (label) {
                    submit.setAttribute('data-original-label', label.textContent || '');
                    label.textContent = label.getAttribute('data-loading-label') || '处理中…';
                }
            }
        }
    });

    /* Restore forms when navigating back via bfcache ------------------------ */
    window.addEventListener('pageshow', function () {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-loading-form] .is-loading'), function (btn) {
            btn.classList.remove('is-loading');
            var label = btn.querySelector('[data-loading-label]');
            if (label && btn.hasAttribute('data-original-label')) {
                label.textContent = btn.getAttribute('data-original-label') || label.textContent;
            }
        });
    });

    /* Close admin nav on resize to desktop ---------------------------------- */
    window.addEventListener('resize', function () {
        if (window.innerWidth > 900) {
            closeAdminNav();
        }
    });
})();
