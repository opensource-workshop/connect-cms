<script>
(function () {
    const keywords = document.getElementById('bot_user_agent_keywords');
    const emptyAsBot = document.getElementById('bot_treat_empty_user_agent_as_bot');
    const previewResult = document.getElementById('bot-keyword-preview-result');
    const staleMessage = document.getElementById('bot-keyword-preview-stale');
    const counterSelect = document.getElementById('investigation_counter_id');
    const candidateButtons = document.querySelectorAll('button[name="candidate_keyword"]');
    const candidateStatus = document.getElementById('bot-keyword-candidate-status');

    function invalidatePreview() {
        if (previewResult) {
            previewResult.hidden = true;
            staleMessage.hidden = false;
        }
    }

    function updateCandidateButtons() {
        const lines = new Set(keywords.value.split('\n').map(line => line.trim().toLowerCase()));
        candidateButtons.forEach(function (button) {
            const added = lines.has(button.value.toLowerCase());
            button.setAttribute('aria-disabled', String(added));
            button.setAttribute('aria-label', button.value + (added ? ' は追加済み' : ' を入力欄に追加'));
            button.textContent = added ? '追加済み' : '入力欄に追加';
        });
    }

    keywords.addEventListener('input', function () {
        updateCandidateButtons();
        invalidatePreview();
    });
    emptyAsBot.addEventListener('change', invalidatePreview);

    candidateButtons.forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            if (button.getAttribute('aria-disabled') === 'true') {
                return;
            }

            const separator = keywords.value && !keywords.value.endsWith('\n') ? '\n' : '';
            keywords.value += separator + button.value;
            updateCandidateButtons();
            invalidatePreview();
            candidateStatus.textContent = button.value + ' を追加しました。';
        });
    });
    updateCandidateButtons();

    if (counterSelect) {
        counterSelect.addEventListener('change', function () {
            invalidatePreview();
            counterSelect.form.action = counterSelect.dataset.switchAction;
            counterSelect.form.requestSubmit();
        });
    }
})();
</script>
