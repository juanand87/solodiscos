document.addEventListener('click', function (event) {
    const button = event.target.closest('.sd-template-field');
    if (!button) return;
    const id = button.dataset.editor;
    const field = button.dataset.field;
    const editor = window.tinymce && window.tinymce.get(id);
    if (editor && !editor.isHidden()) {
        editor.focus();
        editor.insertContent(field);
        editor.save();
    } else {
        const input = document.getElementById(id);
        if (!input) return;
        const start = input.selectionStart === null ? input.value.length : input.selectionStart;
        const end = input.selectionEnd === null ? start : input.selectionEnd;
        input.setRangeText(field, start, end, 'end');
        input.focus();
        input.dispatchEvent(new Event('input', {bubbles: true}));
    }
});
