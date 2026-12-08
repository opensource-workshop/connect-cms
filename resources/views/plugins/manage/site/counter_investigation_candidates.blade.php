@if ($investigation && $investigation['available_count'])
    <h3 class="h6" id="bot-keyword-candidates">追加キーワードの候補</h3>
    @if ($investigation['keyword_candidates'])
        <p id="bot-keyword-candidates-help">このカウンターの計測結果で確認できた {{ number_format($investigation['available_count']) }} 件のうち、候補を加えると新たに除外される件数です。</p>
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
                                    name="candidate_keyword" value="{{ $candidate['keyword'] }}"
                                    formaction="{{ url('/manage/site/botSettings') }}?investigation_counter_id={{ $selected_counter_id }}#bot-keyword-candidates"
                                    aria-label="{{ $candidate['keyword'] }} を入力欄に追加">入力欄に追加</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p id="bot-keyword-candidate-status" class="sr-only" role="status"></p>
    @else
        <p>計測結果から追加キーワードの候補は見つかりませんでした。</p>
    @endif
@endif
