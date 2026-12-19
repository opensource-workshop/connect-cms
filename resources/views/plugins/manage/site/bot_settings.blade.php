@extends('plugins.manage.manage')

@section('manage_content')
<div class="card">
    <div class="card-header p-0">
        @include('plugins.manage.site.site_manage_tab')
    </div>
    <div class="card-body">
        @include('plugins.common.errors_form_line')
        @include('plugins.common.flash_message')

        <div class="alert alert-info">
            <p class="mb-2">実際の閲覧が増えていなくても、自動巡回などにより閲覧数が急に増えることがあります。機械的なアクセスを通常の閲覧と区別するため、サイト全体で共通の bot 判定ルールを設定できます。</p>
            <details>
                <summary class="font-weight-bold text-primary">使い方を見る</summary>
                <ol class="mt-2 mb-0">
                    <li>「カウンターのブラウザ情報を計測」で対象を選び、「計測を開始」を押します。</li>
                    <li>計測結果に「追加キーワードの候補」が表示されたら、該当する候補の「入力欄に追加」を押します。キーワードが分かっている場合は、「追加 bot キーワード」に直接入力できます。</li>
                    <li>計測結果がある場合は「除外範囲の確認」で新たに除外されるアクセスを確認し、「サイト全体の bot 設定を更新」を押して保存します。</li>
                </ol>
            </details>
        </div>

        @include('plugins.manage.site.counter_investigation')

        <hr class="my-4">

        <section aria-labelledby="bot-rules-heading">
            <h2 id="bot-rules-heading" class="h5">bot の判定ルール</h2>
            <p class="mb-2">ブラウザ情報に標準または追加のキーワードが含まれると、通常の閲覧数から除外します。大文字と小文字は区別しません。</p>
            <details class="mb-3">
                <summary>標準 bot キーワードを確認する</summary>
                <ul class="mb-0 mt-2">
                    @foreach ($standard_bot_keywords as $keyword)
                        <li>{{ $keyword }}</li>
                    @endforeach
                </ul>
            </details>

            <form id="bot-settings-form" action="{{ url('/manage/site/saveBotSettings') }}" method="POST">
                @csrf

                @include('plugins.manage.site.counter_investigation_candidates')

                <div class="form-group">
                    <label for="bot_user_agent_keywords" class="col-form-label">追加 bot キーワード</label>
                    @php($bot_keywords = $draft_keywords ?? ($proposed === null ? Configs::getConfigsValueAndOld($configs, 'bot_user_agent_keywords', '') : implode("\n", $proposed['keywords'])))
                    <textarea id="bot_user_agent_keywords" name="bot_user_agent_keywords" class="form-control @error('bot_user_agent_keywords') border-danger @enderror" rows="4" aria-describedby="bot_keywords_help">{{ is_string($bot_keywords) ? $bot_keywords : '' }}</textarea>
                    <small id="bot_keywords_help" class="form-text text-muted">1行に1件ずつ、最大50件、1件100文字以内で入力します。</small>
                    @include('plugins.common.errors_inline', ['name' => 'bot_user_agent_keywords'])
                </div>

                <div class="form-group">
                    <input type="hidden" name="bot_treat_empty_user_agent_as_bot" value="0">
                    <div class="custom-control custom-checkbox">
                        @php($empty_as_bot = $draft_empty_as_bot ?? $proposed['empty_as_bot'] ?? ((string)Configs::getConfigsValueAndOld($configs, 'bot_treat_empty_user_agent_as_bot', '1') === '1'))
                        <input type="checkbox" id="bot_treat_empty_user_agent_as_bot" name="bot_treat_empty_user_agent_as_bot" value="1" class="custom-control-input" {{ $empty_as_bot ? 'checked' : '' }}>
                        <label class="custom-control-label" for="bot_treat_empty_user_agent_as_bot">ブラウザ情報がないアクセスを bot として扱う</label>
                    </div>
                    @include('plugins.common.errors_inline', ['name' => 'bot_treat_empty_user_agent_as_bot'])
                </div>

                @if ($investigation && $investigation['available_count'])
                    <section class="mb-3" id="bot-keyword-preview" aria-labelledby="bot-keyword-preview-heading">
                        <h3 id="bot-keyword-preview-heading" class="h6">除外範囲の確認</h3>
                        <button type="submit" class="btn btn-outline-secondary text-wrap text-left"
                            formaction="{{ url('/manage/site/botSettings') }}?investigation_counter_id={{ $selected_counter_id }}#bot-keyword-preview">
                            「{{ $investigation['counter']->name }}」で除外範囲を確認
                        </button>
                        @if ($show_preview)
                            <div class="mt-2" id="bot-keyword-preview-result" aria-label="除外範囲の確認結果">
                                <p>「{{ $investigation['counter']->name }}」で確認できた通常カウント {{ number_format($investigation['available_count']) }} 件のうち、新たな除外対象は {{ number_format($investigation['matched_count']) }} 件です。</p>
                                @if ($investigation['state']->unavailable_count)
                                    <p>このほかにブラウザ情報を判定できなかった通常カウントが {{ number_format($investigation['state']->unavailable_count) }} 件あります。</p>
                                @endif
                                @if ($investigation['matched_agents']->isNotEmpty())
                                    @include('plugins.manage.site.counter_investigation_agents', [
                                        'agents' => $investigation['matched_agents'],
                                        'caption' => $investigation['has_more_matches'] ? '新たに除外されるブラウザ情報（件数上位20件）' : '新たに除外されるブラウザ情報',
                                    ])
                                @endif
                            </div>
                            <p id="bot-keyword-preview-stale" class="form-text text-muted mb-0" role="status" hidden>入力内容または対象が変わりました。除外範囲を確認し直してください。</p>
                        @endif
                    </section>
                @endif

                <div class="form-group text-center mb-0">
                    <button type="submit" class="btn btn-primary">サイト全体の bot 設定を更新</button>
                </div>
            </form>
        </section>
    </div>
</div>

@include('plugins.manage.site.bot_settings_script')
@endsection
