@php
    use App\Enums\SearchsFrameConfig;

    $destination_field = SearchsFrameConfig::searchs_destination_frame;
@endphp

@extends('core.cms_frame_base_setting')

@section("core.cms_frame_edit_tab_$frame->id")
    @include('plugins.user.searchs.searchs_frame_edit_tab')
@endsection

@section("plugin_setting_$frame->id")
    @if (empty($searchs_frame->id))
        <div class="alert alert-warning mt-2">サイト内検索選択画面から、使用する検索設定を選択してください。</div>
    @else
        @isset($message)
            <div class="alert alert-success mt-2" role="status">{{ $message }}</div>
        @endisset

        <form action="{{ route('post_plugin', ['plugin_name' => 'searchs', 'action' => 'saveView', 'page_id' => $page->id, 'frame_id' => $frame->id]) }}#frame-{{ $frame->id }}" method="post" class="mt-3">
            @csrf
            <div class="form-group row">
                <label for="{{ $destination_field }}_{{ $frame->id }}" class="{{ $frame->getSettingLabelClass() }}">{{ SearchsFrameConfig::getDescription($destination_field) }}</label>
                <div class="{{ $frame->getSettingInputClass() }}">
                    <select class="form-control" id="{{ $destination_field }}_{{ $frame->id }}" name="{{ $destination_field }}" aria-describedby="searchs_destination_help_{{ $frame->id }}">
                        <option value="0">このフレーム（初期設定）</option>
                        @foreach ($destination_frames as $destination)
                            <option value="{{ $destination->id }}" @if (old($destination_field, $destination_id) == $destination->id) selected @endif>
                                {{ $destination->page_name }} − {{ $destination->frame_title ?: 'サイト内検索（' . $destination->id . '）' }}
                            </option>
                        @endforeach
                    </select>
                    <small id="searchs_destination_help_{{ $frame->id }}" class="form-text text-muted">別ページに結果を表示するには、そのページに同じ検索設定のサイト内検索を配置してください。</small>
                    @include('plugins.common.errors_inline', ['name' => $destination_field])
                </div>
            </div>
            <div class="form-group text-center">
                <button type="submit" class="btn btn-primary"><i class="fas fa-check" aria-hidden="true"></i> 変更確定</button>
            </div>
        </form>
    @endif
@endsection
