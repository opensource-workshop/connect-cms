{{--
 * WYSIWYG設定のメインテンプレート
--}}

{{-- 管理画面ベース画面 --}}
@extends('plugins.manage.manage')

{{-- 管理画面メイン部分のコンテンツ section:manage_content で作ること --}}
@section('manage_content')

{{-- WYSIWYG 呼び出し --}}
@include('plugins.common.wysiwyg', ['readonly' => 1, 'height' => 150, 'target_class' => 'wysiwyg-preview'])

<div class="card">
    <div class="card-header p-0">
        {{-- 機能選択タブ --}}
        @include('plugins.manage.site.site_manage_tab')
    </div>
    <div class="card-body">

        {{-- 共通エラーメッセージ 呼び出し --}}
        @include('plugins.common.errors_form_line')

        {{-- 登録後メッセージ表示 --}}
        @include('plugins.common.flash_message')

        @if ($gd_disabled_label)
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-circle"></i>「初期に選択させる画像サイズ」を設定するには、別途PHPライブラリの <code>GD</code> を有効にする必要があります。<br />
            </div>
        @endif

        <div class="alert alert-info" role="alert">
            <i class="fas fa-exclamation-circle"></i> WYSIWYG設定をします。
        </div>

        <div class="form-group">
            <label class="col-form-label">現在のWYSIWYG</label>
            <div class="card border-info">
                <div class="card-body">
                    <textarea class="wysiwyg-preview"></textarea>
                </div>
            </div>
        </div>

        <form action="{{url('/')}}/manage/site/saveWysiwyg" method="POST">
            {{csrf_field()}}

            {{-- 文字サイズ --}}
            <div class="form-group">
                <label class="col-form-label">文字サイズの使用</label>
                <div class="row">
                    <div class="col">

                        @foreach (UseType::getMembers() as $value => $display)
                            <div class="custom-control custom-radio custom-control-inline">
                                @if(Configs::getConfigsValueAndOld($configs, "fontsizeselect") == $value)
                                    <input type="radio" value="{{$value}}" id="fontsizeselect_{{$value}}" name="fontsizeselect" class="custom-control-input" checked="checked">
                                @else
                                    <input type="radio" value="{{$value}}" id="fontsizeselect_{{$value}}" name="fontsizeselect" class="custom-control-input">
                                @endif
                                <label class="custom-control-label" for="fontsizeselect_{{$value}}">{{$display}}</label>
                            </div>
                        @endforeach

                    </div>
                </div>
            </div>

            {{-- 初期に選択させる画像サイズ --}}
            <div class="form-group row">

                @if($gd_disabled_label)
                    <input type="hidden" name="resized_image_size_initial" value="{{Configs::getConfigsValueAndOld($configs, "resized_image_size_initial", ResizedImageSize::getDefault())}}">
                @endif

                <div class="col">
                    <label class="col-form-label">初期に選択させる画像サイズ</label>
                    <select name="resized_image_size_initial" class="form-control" {{$gd_disabled_label}}>
                        @foreach (ResizedImageSize::getMembers() as $enum_value => $enum_label)
                            <div class="custom-control custom-radio custom-control-inline">
                                @if(Configs::getConfigsValueAndOld($configs, "resized_image_size_initial", ResizedImageSize::getDefault()) == $enum_value)
                                    <option value="{{$enum_value}}" selected>{{$enum_label}}</option>
                                @else
                                    <option value="{{$enum_value}}">{{$enum_label}}</option>
                                @endif
                            </div>
                        @endforeach
                    </select>
                    <small class="text-muted">画像のリサイズで利用する設定です。</small>
                </div>
            </div>

            @php
                $iframe_sandbox_exclusions = Configs::getConfigsValueAndOld($configs, 'wysiwyg_iframe_sandbox_exclusions', '');
            @endphp
            <div class="form-group">
                <label class="col-form-label" for="wysiwyg_iframe_sandbox_exclusions">iframeの制限を解除するドメイン</label>
                <div class="alert alert-warning py-2 mb-2" id="wysiwyg_iframe_sandbox_exclusions_warning">
                    <strong><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> セキュリティ上の注意</strong><br>
                    制限を解除すると、埋め込み先でスクリプトの実行やポップアップの表示が可能になり、利用者が不審なページに誘導されるおそれがあります。
                    運営元を確認し、信頼できるドメインだけを登録してください。
                </div>
                <textarea class="form-control @if ($errors->has('wysiwyg_iframe_sandbox_exclusions')) border-danger @endif"
                    id="wysiwyg_iframe_sandbox_exclusions" name="wysiwyg_iframe_sandbox_exclusions" rows="4" maxlength="4096"
                    @if ($errors->has('wysiwyg_iframe_sandbox_exclusions')) aria-invalid="true" @endif
                    aria-describedby="wysiwyg_iframe_sandbox_exclusions_warning wysiwyg_iframe_sandbox_exclusions_error wysiwyg_iframe_sandbox_exclusions_help">{{ is_string($iframe_sandbox_exclusions) ? $iframe_sandbox_exclusions : '' }}</textarea>
                <div id="wysiwyg_iframe_sandbox_exclusions_error">
                    @include('plugins.common.errors_inline', ['name' => 'wysiwyg_iframe_sandbox_exclusions'])
                </div>
                <small class="form-text text-muted" id="wysiwyg_iframe_sandbox_exclusions_help">
                    埋め込み先のドメインを1行に1件入力してください。例えば <code>https://example.com/embed</code> の場合は <code>example.com</code> と入力します。
                </small>
            </div>

            {{-- Submitボタン --}}
            <div class="form-group text-center">
                <button type="submit" class="btn btn-primary form-horizontal"><i class="fas fa-check"></i> 更新</button>
            </div>
        </form>

    </div>
</div>

@endsection
