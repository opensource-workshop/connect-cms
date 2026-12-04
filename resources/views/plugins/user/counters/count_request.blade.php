@if (!empty($count_token))
    @php
        $count_url = route('post_json', [
            'plugin_name' => 'counters',
            'action' => 'count',
            'page_id' => $page->id,
            'frame_id' => $frame->id,
        ]);
    @endphp
    <script>
        (() => {
            const sendCount = () => {
                const frameId = @json($frame->id);
                fetch(@json($count_url), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token())
                    },
                    body: JSON.stringify({count_token: @json($count_token)})
                }).then(response => response.ok ? response.json() : null).then(data => {
                    if (!data) {
                        return;
                    }
                    for (const [field, html] of Object.entries(data.fragments)) {
                        const element = document.getElementById('counter-' + field + '-' + frameId);
                        if (element) {
                            element.innerHTML = html;
                        }
                    }
                }).catch(() => {
                    // カウント要求に失敗した場合は、初期表示の値を残す。
                });
            };
            if (document.readyState === 'complete') {
                sendCount();
            } else {
                window.addEventListener('load', sendCount, {once: true});
            }
        })();
    </script>
@endif
