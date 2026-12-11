(function () {
    'use strict';

    function openLoginModal(loginUrl) {
        if (typeof window.developerStarterShowLoginModal === 'function') {
            window.developerStarterShowLoginModal('login');
            return true;
        }

        if (typeof window.dsOpenLoginModal === 'function') {
            return window.dsOpenLoginModal('login', loginUrl) === true;
        }

        var headerLoginBtn = document.getElementById('header-login-toggle');
        if (headerLoginBtn) {
            headerLoginBtn.click();
            return true;
        }

        var modalOnly = !!(window.developerStarterData && window.developerStarterData.loginModal && window.developerStarterData.loginModal.modalOnly);
        if (!modalOnly && loginUrl && loginUrl.charAt(0) !== '#') {
            window.location.href = loginUrl;
            return true;
        }

        return false;
    }

    document.addEventListener('click', function (event) {
        var target = event.target && event.target.closest ? event.target.closest('.comment-reply-login, .js-comment-login') : null;
        if (!target) {
            return;
        }

        var loginUrl = target.getAttribute('data-login-url') || target.getAttribute('href') || '';
        if (openLoginModal(loginUrl)) {
            event.preventDefault();
        }
    });
}());
