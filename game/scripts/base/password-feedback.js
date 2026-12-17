/* SteamNova: local password feedback only. Server checks remain authoritative. */
(function (root) {
    'use strict';
    const messages = {
        de: ['Das Passwort muss 15 bis 128 Zeichen lang sein.', 'Die Passwörter stimmen nicht überein.', 'Die Passwörter stimmen überein.', 'Passwort anzeigen', 'Passwort verbergen'],
        en: ['The password must contain 15 to 128 characters.', 'The passwords do not match.', 'The passwords match.', 'Show password', 'Hide password'],
        es: ['La contraseña debe tener entre 15 y 128 caracteres.', 'Las contraseñas no coinciden.', 'Las contraseñas coinciden.', 'Mostrar contraseña', 'Ocultar contraseña'],
        fr: ['Le mot de passe doit contenir 15 à 128 caractères.', 'Les mots de passe ne correspondent pas.', 'Les mots de passe correspondent.', 'Afficher le mot de passe', 'Masquer le mot de passe'],
        pl: ['Hasło musi mieć od 15 do 128 znaków.', 'Hasła nie są identyczne.', 'Hasła są identyczne.', 'Pokaż hasło', 'Ukryj hasło'],
        pt: ['A palavra-passe deve ter entre 15 e 128 caracteres.', 'As palavras-passe não coincidem.', 'As palavras-passe coincidem.', 'Mostrar palavra-passe', 'Ocultar palavra-passe'],
        ru: ['Пароль должен содержать от 15 до 128 символов.', 'Пароли не совпадают.', 'Пароли совпадают.', 'Показать пароль', 'Скрыть пароль'],
        tr: ['Parola 15 ile 128 karakter arasında olmalıdır.', 'Parolalar eşleşmiyor.', 'Parolalar eşleşiyor.', 'Parolayı göster', 'Parolayı gizle']
    };
    function checkPair(first, repeat, optional) {
        if (optional && first === '' && repeat === '') return 'empty';
        const length = Array.from(first).length;
        if (length < 15 || length > 128 || first.includes('\0')) return 'length';
        if (first !== repeat) return 'mismatch';
        return 'match';
    }
    if (typeof module === 'object' && module.exports) {
        module.exports = {checkPair};
    }
    if (typeof document === 'undefined') return;
    const text = messages[(document.documentElement.lang || 'en').toLowerCase().split('-')[0]] || messages.en;
    const checks = new WeakMap();
    function attachPair(repeat) {
        const first = document.getElementById(repeat.dataset.passwordConfirm);
        if (!first || !repeat.form || first.form !== repeat.form) return;
        const form = repeat.form;
        const optional = repeat.hasAttribute('data-password-optional');
        const status = document.createElement('small');
        status.id = repeat.id + '-feedback';
        status.setAttribute('aria-live', 'polite');
        status.style.display = 'block';
        repeat.insertAdjacentElement('afterend', status);
        const describedBy = repeat.getAttribute('aria-describedby');
        repeat.setAttribute('aria-describedby', (describedBy ? describedBy + ' ' : '') + status.id);
        function refresh(force) {
            const state = checkPair(first.value, repeat.value, optional);
            const started = first.value !== '' || repeat.value !== '';
            const lengthError = state === 'length' && (started || force);
            const mismatch = state === 'mismatch';
            first.setCustomValidity(lengthError ? text[0] : '');
            repeat.setCustomValidity(mismatch ? text[1] : '');
            const message = lengthError ? text[0] : mismatch && (repeat.value !== '' || force) ? text[1] : state === 'match' ? text[2] : '';
            if (status.textContent !== message) status.textContent = message;
            if (lengthError) first.setAttribute('aria-invalid', 'true'); else first.removeAttribute('aria-invalid');
            if (mismatch && (repeat.value !== '' || force)) repeat.setAttribute('aria-invalid', 'true'); else repeat.removeAttribute('aria-invalid');
            return state === 'match' || state === 'empty';
        }
        [first, repeat].forEach(field => {
            field.addEventListener('input', () => refresh(false));
            field.addEventListener('change', () => refresh(false));
        });
        const list = checks.get(form) || [];
        list.push(refresh);
        checks.set(form, list);
        if (list.length === 1) {
            form.addEventListener('submit', event => {
                if (!validate(form)) event.preventDefault();
            }, true);
        }
        refresh(false);
    }
    function validate(form) {
        let valid = true;
        for (const refresh of checks.get(form) || []) {
            if (!refresh(true)) valid = false;
        }
        if (!valid) form.reportValidity();
        return valid;
    }
    function attachReveal(field) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-secondary';
        button.style.margin = '0.25rem 0';
        button.textContent = text[3];
        button.setAttribute('aria-pressed', 'false');
        field.insertAdjacentElement('afterend', button);
        button.addEventListener('click', () => {
            const reveal = field.type === 'password';
            field.type = reveal ? 'text' : 'password';
            button.textContent = reveal ? text[4] : text[3];
            button.setAttribute('aria-pressed', String(reveal));
        });
    }
    function init() {
        document.querySelectorAll('[data-password-confirm]').forEach(attachPair);
        document.querySelectorAll('[data-password-reveal]').forEach(attachReveal);
    }
    root.SteamNovaPasswords = {validate};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once: true});
    else init();
}(typeof window === 'undefined' ? globalThis : window));
