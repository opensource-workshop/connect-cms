<div class="table-responsive">
    <table class="table table-hover table-sm">
        <caption class="sr-only">{{ $caption }}</caption>
        <thead>
            <tr>
                <th scope="col">{{ $caption }}</th>
                <th scope="col" class="text-right text-nowrap">件数</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($agents as $agent)
                <tr>
                    <td class="text-break">{{ $agent->user_agent === '' ? 'ブラウザ情報なし' : $agent->user_agent }}</td>
                    <td class="text-right">{{ number_format($agent->access_count) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
