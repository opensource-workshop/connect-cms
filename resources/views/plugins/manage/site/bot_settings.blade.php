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

        <div class="alert alert-info" role="alert">
            <p class="mb-2">ブラウザ情報に標準または追加のキーワードが含まれる場合、アクセスを bot として扱います。大文字と小文字は区別しません。</p>
            <p class="mb-0">カウンタープラグインでは、bot と判定したアクセスを通常の閲覧数から除外します。</p>
        </div>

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

        <form action="{{ url('/manage/site/saveBotSettings') }}" method="POST">
            @csrf

            <div class="form-group">
                <label for="bot_user_agent_keywords" class="col-form-label">追加 bot キーワード</label>
                @php($bot_keywords = Configs::getConfigsValueAndOld($configs, 'bot_user_agent_keywords', ''))
                <textarea id="bot_user_agent_keywords" name="bot_user_agent_keywords" class="form-control @error('bot_user_agent_keywords') border-danger @enderror" rows="4" aria-describedby="bot_keywords_help">{{ is_string($bot_keywords) ? $bot_keywords : '' }}</textarea>
                <small id="bot_keywords_help" class="form-text text-muted">1行に1件ずつ、最大50件、1件100文字以内で入力します。</small>
                @include('plugins.common.errors_inline', ['name' => 'bot_user_agent_keywords'])
            </div>

            <div class="form-group">
                <input type="hidden" name="bot_treat_empty_user_agent_as_bot" value="0">
                <div class="custom-control custom-checkbox">
                    <input type="checkbox" id="bot_treat_empty_user_agent_as_bot" name="bot_treat_empty_user_agent_as_bot" value="1" class="custom-control-input" {{ (string)Configs::getConfigsValueAndOld($configs, 'bot_treat_empty_user_agent_as_bot', '1') === '1' ? 'checked' : '' }}>
                    <label class="custom-control-label" for="bot_treat_empty_user_agent_as_bot">ブラウザ情報がないアクセスを bot として扱う</label>
                </div>
                @include('plugins.common.errors_inline', ['name' => 'bot_treat_empty_user_agent_as_bot'])
            </div>

            <div class="form-group text-center">
                <button type="submit" class="btn btn-primary">更新</button>
            </div>
        </form>
    </div>
</div>
@endsection
