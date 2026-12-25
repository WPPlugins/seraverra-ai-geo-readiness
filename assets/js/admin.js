(function () {
    var btn = document.getElementById('seraverra-run');
    if (!btn) { return; }
    var input = document.getElementById('seraverra-url');
    var out = document.getElementById('seraverra-result');
    var spinner = document.getElementById('seraverra-spinner');
    var strings = (window.SeraverraCheck && window.SeraverraCheck.i18n) || {};

    /* Translated text from the page, or the English fallback. */
    function text(key, fallback) { return strings[key] || fallback; }

    /* The failure card: title and message set as text, never as markup. */
    function showError(message) {
        out.innerHTML = '<div class="card seraverra-result"><h2></h2><p></p></div>';
        out.querySelector('h2').textContent = text('failedTitle', 'The check could not be run');
        out.querySelector('p').textContent = message;
    }

    btn.addEventListener('click', function () {
        var url = (input.value || '').trim();
        if (!url) { input.focus(); return; }
        btn.disabled = true;
        if (spinner) { spinner.classList.add('is-active'); }
        var body = new URLSearchParams();
        body.set('action', 'seraverra_run_check');
        body.set('nonce', window.SeraverraCheck.nonce);
        body.set('url', url);
        fetch(window.SeraverraCheck.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data && data.success && data.data && data.data.html) {
                    out.innerHTML = data.data.html;
                } else {
                    var msg = (data && data.data && data.data.message) || text('failedText', 'The check could not be run.');
                    showError(msg);
                }
            })
            .catch(function () {
                showError(text('networkText', 'Your site could not reach the check service. Please try again.'));
            })
            .finally(function () {
                btn.disabled = false;
                if (spinner) { spinner.classList.remove('is-active'); }
            });
    });
})();
