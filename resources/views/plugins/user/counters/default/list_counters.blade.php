{{--
 * カウント一覧画面テンプレート
--}}
@extends('core.cms_frame_base_setting')

@section("core.cms_frame_edit_tab_$frame->id")
    {{-- プラグイン側のフレームメニュー --}}
    @include('plugins.user.counters.counters_frame_edit_tab')
@endsection

@section("plugin_setting_$frame->id")

<script>
    $(function () {
        $('#counter-excluded-tooltip-{{ $frame->id }}').tooltip({container: 'body'});
    });
</script>

@can('admin_site')
    <p class="small text-muted">
        bot の除外ルールは「<a href="{{ url('/manage/site/botSettings') }}">bot 設定</a>」で変更できます。
        <a href="{{ url('/manage/site/botSettings') }}?investigation_counter_id={{ $counter->id }}#counter-investigation">このカウンターのブラウザ情報を計測する</a>
    </p>
@endcan

<div class="form-group table-responsive">
    <table class="table table-hover table-sm table-striped">
        <thead>
            <tr>
                <th>日付</th>
                <th>通常カウント</th>
                <th>累計</th>
                <th>
                    除外アクセス
                    <i id="counter-excluded-tooltip-{{ $frame->id }}" class="fas fa-info-circle text-muted"
                        tabindex="0" data-toggle="tooltip" data-placement="top"
                        title="bot と判定され、通常の閲覧数から除外された件数です。"></i>
                </th>
            </tr>
        </thead>
        <tbody>
            @foreach($counter_counts as $counter_count)
                <tr>
                    @php
                        // 曜日class
                        $day_of_week_class = '';
                        if ($counter_count->counted_at->dayOfWeek == 0) {
                            $day_of_week_class = 'cc-color-sunday';
                        } elseif ($counter_count->counted_at->dayOfWeek == 6) {
                            $day_of_week_class = 'cc-color-saturday';
                        }
                    @endphp

                    <td class="{{$day_of_week_class}}">{{ $counter_count->counted_at->isoFormat('YYYY/MM/DD (ddd)') }}</td>
                    <td>{{$counter_count->day_count}}</td>
                    <td>{{$counter_count->total_count}}</td>
                    <td>{{ $counter_count->excluded_count ?? '未計測' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

{{-- ページング処理 --}}
@include('plugins.common.user_paginate', ['posts' => $counter_counts, 'frame' => $frame, 'aria_label_name' => $counter->name, 'class' => 'form-group'])

{{-- ボタン --}}
<div class="text-center">
    <div class="row">
        <div class="col">
            <a href="{{url('/')}}/plugin/{{$frame->plugin_name}}/listBuckets/{{$page->id}}/{{$frame->id}}#frame-{{$frame->id}}">
                <span class="btn btn-info"><i class="fas fa-list"></i> <span class="d-none d-sm-inline">カウンター選択へ</span></span>
            </a>
        </div>
    </div>
</div>

@endsection
