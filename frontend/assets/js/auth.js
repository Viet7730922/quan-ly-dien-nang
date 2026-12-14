(() => {
    // Toggle password visibility
    document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : null;
            if (!input) return;

            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            const icon = btn.querySelector('i');
            if (icon) {
                icon.classList.toggle('bi-eye', !isPassword);
                icon.classList.toggle('bi-eye-slash', isPassword);
            }
            btn.setAttribute('aria-label', isPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        });
    });

    // Caps Lock detection on password fields
    document.querySelectorAll('input[type="password"][data-capslock-target]').forEach((input) => {
        const targetId = input.getAttribute('data-capslock-target');
        const indicator = targetId ? document.getElementById(targetId) : null;
        if (!indicator) return;

        const updateCapsLock = (e) => {
            if (typeof e.getModifierState === 'function') {
                indicator.classList.toggle('d-none', !e.getModifierState('CapsLock'));
            }
        };

        input.addEventListener('keydown', updateCapsLock);
        input.addEventListener('keyup', updateCapsLock);
        input.addEventListener('blur', () => indicator.classList.add('d-none'));
    });

    // Register form live validation & password strength meter
    const registerForm = document.getElementById('registerForm');
    if (registerForm) {
        const usernameInput = document.getElementById('username');
        const passwordInput = document.getElementById('password');
        const confirmInput = document.getElementById('passwordConfirmation');
        const strengthBar = document.getElementById('passwordStrengthBar');
        const strengthText = document.getElementById('passwordStrengthText');
        const matchFeedback = document.getElementById('passwordMatchFeedback');

        if (usernameInput) {
            usernameInput.addEventListener('input', () => {
                const val = usernameInput.value.trim();
                if (val === '') {
                    usernameInput.classList.remove('is-valid', 'is-invalid');
                    return;
                }
                const valid = /^[A-Za-z0-9._-]{3,50}$/.test(val);
                usernameInput.classList.toggle('is-valid', valid);
                usernameInput.classList.toggle('is-invalid', !valid);
            });
        }

        const evaluateStrength = (pwd) => {
            let score = 0;
            if (pwd.length >= 12) score += 2;
            else if (pwd.length >= 8) score += 1;
            if (/[a-z]/.test(pwd) && /[A-Z]/.test(pwd)) score += 1;
            if (/\d/.test(pwd)) score += 1;
            if (/[^A-Za-z0-9]/.test(pwd)) score += 1;
            return Math.min(score, 5);
        };

        const updateMatch = () => {
            if (!passwordInput || !confirmInput || !matchFeedback) return;
            const pwd = passwordInput.value;
            const conf = confirmInput.value;
            if (conf === '') {
                confirmInput.classList.remove('is-valid', 'is-invalid');
                matchFeedback.textContent = '';
                return;
            }
            const matched = pwd === conf && pwd.length >= 12;
            confirmInput.classList.toggle('is-valid', matched);
            confirmInput.classList.toggle('is-invalid', !matched);
            matchFeedback.textContent = pwd === conf
                ? (pwd.length >= 12 ? 'Mật khẩu khớp.' : 'Mật khẩu khớp nhưng cần ít nhất 12 ký tự.')
                : 'Mật khẩu xác nhận chưa khớp.';
            matchFeedback.className = 'form-text ' + (matched ? 'text-success' : 'text-danger');
        };

        if (passwordInput && strengthBar && strengthText) {
            passwordInput.addEventListener('input', () => {
                const pwd = passwordInput.value;
                if (pwd === '') {
                    strengthBar.style.width = '0%';
                    strengthBar.className = 'progress-bar';
                    strengthText.textContent = 'Ít nhất 12 ký tự.';
                    strengthText.className = 'form-text text-secondary';
                    updateMatch();
                    return;
                }

                const score = evaluateStrength(pwd);
                const levels = [
                    { pct: '20%', cls: 'bg-danger', label: 'Rất yếu (cần ít nhất 12 ký tự)' },
                    { pct: '40%', cls: 'bg-warning', label: 'Yếu' },
                    { pct: '60%', cls: 'bg-info', label: 'Trung bình' },
                    { pct: '80%', cls: 'bg-primary', label: 'Khá mạnh' },
                    { pct: '100%', cls: 'bg-success', label: 'Mạnh' },
                ];
                const level = levels[Math.max(0, score - 1)];
                strengthBar.style.width = level.pct;
                strengthBar.className = 'progress-bar ' + level.cls;
                strengthText.textContent = 'Độ mạnh: ' + level.label;
                strengthText.className = 'form-text text-secondary';
                updateMatch();
            });
        }

        if (confirmInput) {
            confirmInput.addEventListener('input', updateMatch);
        }
    }

    // Submit loading state
    document.querySelectorAll('form[data-auth-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const submitBtn = form.querySelector('button[type="submit"]');
            if (!submitBtn) return;
            const loadingText = submitBtn.getAttribute('data-loading-text') || 'Đang xử lý...';
            submitBtn.disabled = true;
            submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>${loadingText}`;
        });
    });
})();
