document.querySelectorAll('[data-delete-form]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm('Excluir esta imagem? Essa ação não pode ser desfeita.')) {
            event.preventDefault();
        }
    });
});

const imageInput = document.querySelector('[data-image-input]');
const fileName = document.querySelector('[data-file-name]');

if (imageInput && fileName) {
    imageInput.addEventListener('change', () => {
        fileName.textContent = imageInput.files[0]?.name || 'Selecionar imagem';
    });
}
