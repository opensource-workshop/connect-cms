<section id="counter-investigation" aria-labelledby="counter-investigation-heading">
    <h2 id="counter-investigation-heading" class="h5">カウンターのブラウザ情報を計測</h2>
    <p>ブラウザ情報ごとに件数を集計し、急増時に多かったアクセスの特徴を調べ、bot として除外するキーワードの手がかりにできます。<br>
    通常カウントに加算されたブラウザ情報を、最大{{ $investigation_hours }}時間・{{ $investigation_user_agent_limit }}種類まで記録します。計測を開始すると、対象カウンターの前回結果が置き換わります。</p>

    @if ($investigation_counters->isEmpty())
        <p class="alert alert-warning" role="alert">計測できるカウンターがありません。</p>
    @else
        @if ($counter_unavailable)
            <p class="alert alert-warning" role="alert">指定されたカウンターを表示できません。計測対象を選び直してください。</p>
        @endif

        <div class="form-group">
            <label for="investigation_counter_id">計測対象のカウンター</label>
            <div class="d-flex flex-wrap align-items-start">
                <select class="form-control w-auto mw-100 mr-2 mb-2" id="investigation_counter_id" name="selected_investigation_counter_id"
                    form="bot-settings-form" data-switch-action="{{ url('/manage/site/botSettings') }}?switch_counter=1#counter-investigation">
                    @if ($selected_counter_id === null)
                        <option value="" selected disabled>カウンターを選択してください</option>
                    @endif
                    @foreach ($investigation_counters as $investigation_counter)
                        <option value="{{ $investigation_counter->id }}" {{ $selected_counter_id === $investigation_counter->id ? 'selected' : '' }}>
                            {{ $investigation_counter->name }}（{{ !$investigation_counter->ends_at ? '未計測' : ($investigation_counter->ends_at > $investigation_now ? '計測中' : '計測終了') }}）
                        </option>
                    @endforeach
                </select>
                @if ($selected_counter_id !== null)
                    @if ($investigation && $investigation['active'])
                        <input type="hidden" name="investigation_run_id" value="{{ $investigation['state']->run_id }}" form="bot-settings-form">
                    @endif
                    <button type="submit" class="btn {{ $investigation && $investigation['active'] ? 'btn-danger' : 'btn-primary' }} mb-2"
                        form="bot-settings-form" name="investigation_counter_id"
                        value="{{ $selected_counter_id }}"
                        formaction="{{ url($investigation && $investigation['active'] ? '/manage/site/stopCounterInvestigation' : '/manage/site/startCounterInvestigation') }}">
                        {{ $investigation && $investigation['active'] ? '計測を停止' : '計測を開始' }}
                    </button>
                @endif
            </div>
            @include('plugins.common.errors_inline', ['name' => 'investigation_counter_id'])
        </div>
    @endif

    @if ($investigation)
        <p class="mb-2">
            「{{ $investigation['counter']->name }}」
            <span class="small">
                計測期間: {{ $investigation['state']->started_at }} 〜 {{ $investigation['state']->ends_at }}{{ $investigation['active'] ? '（予定）' : '' }}
            </span>
        </p>
        <details>
            <summary>計測結果の詳細（{{ number_format($investigation['available_count']) }} 件）</summary>
            @if ($investigation['agents']->isNotEmpty())
                @include('plugins.manage.site.counter_investigation_agents', [
                    'agents' => $investigation['agents'],
                    'caption' => $investigation['has_more_agents'] ? '通常カウントのブラウザ情報（件数上位20件）' : '通常カウントのブラウザ情報',
                ])
            @else
                <p>表示できるブラウザ情報はまだありません。</p>
            @endif
            @if ($investigation['state']->unavailable_count)
                <p>ブラウザ情報を記録できなかった通常カウントが {{ number_format($investigation['state']->unavailable_count) }} 件あります。</p>
            @endif
        </details>
    @endif
</section>
