document.addEventListener('DOMContentLoaded', () => {
    requestAnimationFrame(() => document.querySelector('[data-setup-card]')?.classList.add('is-visible'));
    document.querySelector('[data-setup-form]')?.addEventListener('submit', event => {
        const button = event.currentTarget.querySelector('button');
        button.disabled = true;
        button.textContent = 'Criando acesso…';
    });
});
