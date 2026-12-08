<section class="card" id="counter-investigation" aria-labelledby="counter-investigation-heading">
    <h2 id="counter-investigation-heading" class="card-header h5">ブラウザ情報の一時計測</h2>
    <div class="card-body">
        <div class="alert alert-info">
            <p class="mb-2">通常カウントの急増が続いているときは、増加が見られるカウンターを選び、計測を開始します。</p>
            <p class="mb-2">開始後に通常カウントへ加算されたアクセスをブラウザ情報別に集計します。候補キーワードや計測結果を参考に追加キーワードを入力し、「除外範囲を確認」で保存前に影響を確認できます。</p>
            <p class="mb-0">カウンターごとに同時に計測できます。同じカウンターで新しい計測を開始すると、そのカウンターの前回の結果が削除されます。</p>
        </div>

        @if ($counter_unavailable)
            <p class="alert alert-warning" role="alert">指定されたカウンターを表示できません。計測対象を選び直してください。</p>
        @endif
        @if ($investigation_counters->isNotEmpty())
            <div class="mb-3">
                <div class="form-group">
                    <label for="investigation_counter_id">計測対象のカウンター</label>
                    <select class="form-control" id="investigation_counter_id" name="investigation_counter_id" form="bot-settings-form">
                        @if ($selected_counter_id === null)
                            <option value="" selected disabled>カウンターを選択してください</option>
                        @endif
                        @foreach ($investigation_counters as $investigation_counter)
                            <option value="{{ $investigation_counter->id }}" {{ $selected_counter_id === $investigation_counter->id ? 'selected' : '' }}>
                                {{ $investigation_counter->name }}（{{ !$investigation_counter->ends_at ? '未計測' : ($investigation_counter->ends_at > $investigation_now ? '計測中' : '計測終了') }}）
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-secondary" form="bot-settings-form" name="switch_counter" value="1"
                    formaction="{{ url('/manage/site/botSettings') }}#counter-investigation">選択したカウンターを表示</button>
            </div>
            @include('plugins.common.errors_inline', ['name' => 'investigation_counter_id'])
        @endif

        @if ($investigation)
            <div class="alert alert-secondary">
                「{{ $investigation['counter']->name }}」
                <span class="badge {{ $investigation['active'] ? 'badge-success' : 'badge-secondary' }}">{{ $investigation['active'] ? '計測中' : '計測終了' }}</span>
                <dl class="row mb-0 mt-2">
                    <dt class="col-sm-4 col-lg-3">計測開始日時</dt>
                    <dd class="col-sm-8 col-lg-9">{{ $investigation['state']->started_at }}</dd>
                    <dt class="col-sm-4 col-lg-3">{{ $investigation['active'] ? '計測終了予定日時' : '計測終了日時' }}</dt>
                    <dd class="col-sm-8 col-lg-9 mb-0">{{ $investigation['state']->ends_at }}</dd>
                </dl>
            </div>
            @if ($investigation['keyword_candidates'])
                <h3 class="h6">追加キーワードの候補</h3>
                <p id="bot-keyword-candidates-help">このカウンターの計測結果で確認できた {{ number_format($investigation['available_count']) }} 件のうち、候補を加えると新たに除外される件数です。候補を入力欄に追加したら、<a href="#bot-keyword-preview-action">除外範囲を確認</a>してください。</p>
                <div class="table-responsive">
                    <table class="table table-hover table-sm" aria-describedby="bot-keyword-candidates-help">
                        <thead>
                            <tr>
                                <th scope="col">候補</th>
                                <th scope="col" class="text-right text-nowrap">一致件数</th>
                                <th scope="col">ブラウザ情報の例</th>
                                <th scope="col">操作</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($investigation['keyword_candidates'] as $candidate)
                                <tr>
                                    <th scope="row"><code>{{ $candidate['keyword'] }}</code></th>
                                    <td class="text-right">{{ number_format($candidate['count']) }}</td>
                                    <td class="text-break">{{ $candidate['example'] }}</td>
                                    <td>
                                        <button type="submit" class="btn btn-outline-secondary btn-sm text-nowrap"
                                            form="bot-settings-form" name="candidate_keyword" value="{{ $candidate['keyword'] }}"
                                            formaction="{{ url('/manage/site/botSettings') }}?investigation_counter_id={{ $selected_counter_id }}#bot_user_agent_keywords"
                                            aria-label="{{ $candidate['keyword'] }} を追加キーワードの入力欄に追加">入力欄に追加</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif ($investigation['available_count'])
                <p>計測結果から追加キーワードの候補は見つかりませんでした。</p>
            @endif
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
            @if ($investigation['available_count'])
                <p><a href="#bot_user_agent_keywords">追加 bot キーワードを入力する</a></p>
            @endif
        @elseif ($selected_counter_id !== null)
            <p><span class="badge badge-light border">未計測</span></p>
        @endif

        @if ($investigation && $investigation['active'])
            <form action="{{ url('/manage/site/stopCounterInvestigation') }}" method="POST">
                @csrf
                <input type="hidden" name="investigation_counter_id" value="{{ $selected_counter_id }}">
                <input type="hidden" name="investigation_run_id" value="{{ $investigation['state']->run_id }}">
                <button type="submit" class="btn btn-secondary">計測を停止</button>
            </form>
        @elseif ($selected_counter_id !== null)
            <p>選択したカウンターの通常カウントを開始後{{ $investigation_hours }}時間、最大{{ $investigation_user_agent_limit }}種類のブラウザ情報を計測します。結果は次の計測を開始するまで確認できます。</p>
            <form action="{{ url('/manage/site/startCounterInvestigation') }}" method="POST">
                @csrf
                <input type="hidden" name="investigation_counter_id" value="{{ $selected_counter_id }}">
                <button type="submit" class="btn btn-primary">計測を開始</button>
            </form>
        @elseif ($investigation_counters->isEmpty())
            <p class="mb-0">計測できるカウンターがありません。</p>
        @endif
    </div>
</section>
