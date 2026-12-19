{{--
 * 検索画面
 *
 * @author 永原　篤 <nagahara@opensource-workshop.jp>
 * @copyright OpenSource-WorkShop Co.,Ltd. All Rights Reserved
 * @category 検索プラグイン
--}}
@php
    $search_page_id = $destination_frame->page_id ?? $page->id;
    $search_frame_id = $destination_frame->id ?? $frame_id;
@endphp
<form action="{{ route('post_plugin', ['plugin_name' => 'searchs', 'action' => 'search', 'page_id' => $search_page_id, 'frame_id' => $search_frame_id]) }}#frame-{{ $search_frame_id }}" method="post" name="form_approval" class="d-inline" role="search" aria-label="{{$searchs_frame->search_name}}">
    {{ csrf_field() }}
    <div class="input-group">
        {{-- ページ配下の絞込み --}}
        @if (old('narrow_down_page_id'))
            <input type="hidden" name="narrow_down_page_id" value="{{ old('narrow_down_page_id') }}">
        @endif
        <input type="text" name="search_keyword" class="form-control" value="{{old('search_keyword')}}" placeholder="検索はキーワードを入力してください。" title="検索キーワード" />
        <div class="input-group-append">
            <button type="submit" class="btn btn-primary" title="検索" id="button_search">
                <i class="fas fa-search" role="presentation"></i>
            </button>
        </div>
    </div>
    @if ($errors && $errors->has('search_keyword')) <div class="text-danger">{{$errors->first('search_keyword')}}</div> @endif
</form>
