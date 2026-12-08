@extends('plugins.manage.manage')

@section('manage_content')
<style>
    .standard-bot-keywords:not([open]) .standard-bot-keywords-hide,
    .standard-bot-keywords[open] .standard-bot-keywords-show {
        display: none;
    }
</style>

<div class="card">
    <div class="card-header p-0">
        @include('plugins.manage.site.site_manage_tab')
    </div>
    <div class="card-body">
        @include('plugins.common.errors_form_line')
        @include('plugins.common.flash_message')

        <div class="alert alert-info">
            <p class="mb-2">ブラウザ情報に標準または追加のキーワードが含まれる場合、アクセスを bot として扱います。大文字と小文字は区別しません。</p>
            <p class="mb-0">カウンタープラグインでは、bot と判定したアクセスを通常の閲覧数から除外します。</p>
        </div>

        <section class="card mb-3" aria-labelledby="bot-rules-heading">
            <h2 id="bot-rules-heading" class="card-header h5">bot の判定ルール</h2>
            <div class="card-body">
                <details class="standard-bot-keywords mb-3">
                    <summary>
                        標準 bot キーワード
                        <span class="standard-bot-keywords-show">を確認する</span>
                        <span class="standard-bot-keywords-hide">を隠す</span>
                    </summary>
                    <ul class="mb-0 mt-2">
                        @foreach ($standard_bot_keywords as $keyword)
                            <li>{{ $keyword }}</li>
                        @endforeach
                    </ul>
                </details>

                <form id="bot-settings-form" action="{{ url('/manage/site/saveBotSettings') }}" method="POST">
                    @csrf

                    <div class="form-group">
                        <label for="bot_user_agent_keywords" class="col-form-label">追加 bot キーワード</label>
                        @php($bot_keywords = $draft_keywords ?? ($proposed === null ? Configs::getConfigsValueAndOld($configs, 'bot_user_agent_keywords', '') : implode("\n", $proposed['keywords'])))
                        <textarea id="bot_user_agent_keywords" name="bot_user_agent_keywords" class="form-control @error('bot_user_agent_keywords') border-danger @enderror" rows="4" aria-describedby="bot_keywords_help">{{ is_string($bot_keywords) ? $bot_keywords : '' }}</textarea>
                        <small id="bot_keywords_help" class="form-text text-muted">1行に1件ずつ、最大50件、1件100文字以内で入力します。</small>
                        @include('plugins.common.errors_inline', ['name' => 'bot_user_agent_keywords'])
                        <p class="form-text small mb-0">
                            通常カウントが急に増え、追加するキーワードの手がかりを探す場合は
                            <a href="#counter-investigation">ブラウザ情報の一時計測</a>を利用できます。
                        </p>
                        @if ($investigation)
                            <div class="mt-3 mb-2">
                                <button type="submit" class="btn btn-outline-secondary text-wrap text-left" id="bot-keyword-preview-action"
                                    formaction="{{ url('/manage/site/botSettings') }}?investigation_counter_id={{ $selected_counter_id }}#bot-keyword-preview">
                                    「{{ $investigation['counter']->name }}」の計測結果で除外範囲を確認する
                                </button>
                            </div>
                            @if ($show_preview)
                                <section class="card mb-3" id="bot-keyword-preview" aria-label="除外範囲の確認結果">
                                    <div class="card-body">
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
                                </section>
                            @endif
                        @elseif ($show_preview)
                            <p class="mt-3 mb-0" id="bot-keyword-preview">有効なブラウザ情報の計測結果がありません。</p>
                        @endif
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

                    <div class="form-group text-center">
                        <button type="submit" class="btn btn-primary">更新</button>
                    </div>
                    <p class="small text-muted text-center">更新すると、サイト内のすべてのカウンターに適用されます。</p>
                </form>
            </div>
        </section>

        @include('plugins.manage.site.counter_investigation')
    </div>
</div>
@endsection
