document.querySelectorAll('.password-toggle').forEach((button) => {
    button.addEventListener('click', () => {
        const field = document.getElementById(button.getAttribute('aria-controls'));
        const visible = field.type === 'password';
        field.type = visible ? 'text' : 'password';
        button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
        button.querySelector('.show-password').hidden = visible;
        button.querySelector('.hide-password').hidden = !visible;
    });
});

const menuButton = document.querySelector('.menu-toggle');
if (menuButton) {
    menuButton.addEventListener('click', () => {
        const expanded = menuButton.getAttribute('aria-expanded') === 'true';
        menuButton.setAttribute('aria-expanded', String(!expanded));
        document.getElementById('sidebar').classList.toggle('sidebar-open', !expanded);
    });
}
