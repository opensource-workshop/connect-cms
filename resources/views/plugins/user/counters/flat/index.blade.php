{{--
 * カウンター画面テンプレート。
--}}
@extends('core.cms_frame_base')

@section("plugin_contents_$frame->id")

@php
// 表示設定がない時（※）は、数字（カンマなし）で表示。
// ※ 表示設定はある想定のため、基本ありえない。
$design_type = $plugin_frame->design_type ?? CounterDesignType::numeric;
@endphp

<div class="row text-center">
@if ($plugin_frame->use_total_count)
    <div class="col" id="counter-total_count-{{ $frame->id }}">
        @include('plugins.user.counters.default.index_design_' . $design_type, [
            'count_title' => $plugin_frame->total_count_title,
            'count' => $counter_count->total_count,
            'count_after' => $plugin_frame->total_count_after,
        ])
    </div>
@endif

@if ($plugin_frame->use_today_count)
    <div class="col" id="counter-today_count-{{ $frame->id }}">
        @include('plugins.user.counters.default.index_design_' . $design_type, [
            'count_title' => $plugin_frame->today_count_title,
            'count' => $counter_count->day_count,
            'count_after' => $plugin_frame->today_count_after,
        ])
    </div>
@endif

@if ($plugin_frame->use_yesterday_count)
    <div class="col" id="counter-yesterday_count-{{ $frame->id }}">
        @include('plugins.user.counters.default.index_design_' . $design_type, [
            'count_title' => $plugin_frame->yesterday_count_title,
            'count' => $counter_count->yesterday_count,
            'count_after' => $plugin_frame->yesterday_count_after,
        ])
    </div>
@endif
</div>

@include('plugins.user.counters.count_request')

@endsection
