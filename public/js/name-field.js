// Cek nama langsung saat mengetik (aturan sama dengan App\Rules\PersonName di server).
document.querySelectorAll('input[data-person-name]').forEach(function (input) {
    var feedback = input.parentElement.querySelector('.invalid-feedback');
    if (!feedback) {
        feedback = document.createElement('div');
        feedback.className = 'invalid-feedback';
        input.insertAdjacentElement('afterend', feedback);
    }
    function message(value) {
        value = value.trim();
        if (value === '') return '';
        if (/\d/.test(value)) return 'Nama tidak boleh berisi angka.';
        if (!/^\p{L}[\p{L}\p{M} .'’-]*$/u.test(value)) return "Nama hanya boleh berisi huruf, spasi, titik (.), tanda petik ('), dan tanda hubung (-), diawali huruf.";
        if ((value.match(/\p{L}/gu) || []).length < 2) return 'Nama minimal 2 huruf.';
        return '';
    }
    input.addEventListener('input', function () {
        var msg = message(input.value);
        input.setCustomValidity(msg);
        input.classList.toggle('is-invalid', msg !== '');
        if (msg) feedback.textContent = msg;
    });
});
