document.querySelectorAll('[data-delete-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm('Excluir este serviço? Essa ação não pode ser desfeita.')) {
            event.preventDefault();
        }
    });
});
