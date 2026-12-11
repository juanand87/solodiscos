(() => {
    const field = document.querySelector('[data-merchant-feed]');
    const form = field.closest('form');
    const { platform, default_condition, merchant_feed_url } = form.elements;
    function updateFields() {
        const xml = platform.value === 'merchant_xml';
        field.style.display = xml ? '' : 'none';
        merchant_feed_url.disabled = !xml;
        default_condition.closest('label').style.display = xml ? 'none' : '';
        form.querySelector('.condition-categories').style.display = xml ? 'none' : '';
    }
    platform.addEventListener('change', updateFields);
    updateFields();
})();
