<?php

namespace App\Plugins\User\Counters;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\User\Counters\Counter;
use App\Models\User\Counters\CounterFrame;
use App\Models\User\Counters\CounterCount;
use App\Services\Counters\CounterAccessStatistics;

use App\Plugins\User\UserPluginBase;
use App\Enums\CounterDesignType;
use App\Enums\CsvCharacterCode;
use App\Utilities\Csv\CsvUtils;
use App\Utilities\Request\RequestUtils;

/**
 * カウンター・プラグイン
 *
 * @author 牟田口 満 <mutaguchi@opensource-workshop.jp>
 * @copyright OpenSource-WorkShop Co.,Ltd. All Rights Reserved
 * @category カウンター・プラグイン
 * @package Controller
 * @plugin_title カウンター
 * @plugin_desc カウンターを作成できるプラグインです。日ごとの履歴もダウンロードできます。
 */
class CountersPlugin extends UserPluginBase
{
    /* オブジェクト変数 */

    /**
     * POST チェックに使用する getPost() 関数を使うか
     */
    public $use_getpost = false;

    /* コアから呼び出す関数 */

    /**
     * 関数定義（コアから呼び出す）
     */
    public function getPublicFunctions()
    {
        // 標準関数以外で画面などから呼ばれる関数の定義
        $functions = array();
        $functions['get']  = ['listCounters'];
        $functions['post'] = ['count'];
        return $functions;
    }

    /**
     * 権限定義
     */
    public function declareRole()
    {
        // 権限チェックテーブル
        $role_check_table = [];
        $role_check_table["listCounters"] = ['frames.edit'];
        $role_check_table["downloadCsv"] = ['frames.edit'];

        return $role_check_table;
    }

    /* private関数 */

    /**
     * プラグインのフレーム
     */
    private function getPluginFrame($frame_id)
    {
        return CounterFrame::firstOrNew(['frame_id' => $frame_id], [
            'design_type' => CounterDesignType::numeric,
            'use_total_count' => 1,
            'use_today_count' => 1,
            'use_yesterday_count' => 1,
            'total_count_title' => '累計',
            'today_count_title' => '今日',
            'yesterday_count_title' => '昨日',
        ]);
    }

    /**
     * プラグインのバケツ取得関数
     */
    private function getPluginBucket($bucket_id)
    {
        // プラグインのメインデータを取得する。
        return Counter::firstOrNew(['bucket_id' => $bucket_id]);
    }

    /* スタティック関数 */

    /**
     * 新着情報用メソッド
     */
    // public static function getWhatsnewArgs()
    // {
    //     // 戻り値('sql_method'、'link_pattern'、'link_base')
    //     $return = [];
    //     return $return;
    // }

    /**
     * 検索用メソッド
     */
    // public static function getSearchArgs($search_keyword)
    // {
    //     $return = [];
    //     return $return;
    // }

    /* 画面アクション関数 */

    /**
     * データ初期表示関数
     * コアがページ表示の際に呼び出す関数
     *
     * @method_title カウンター表示
     * @method_desc カウンターを表示します。
     * @method_detail 指定された形式でカウンターを表示します。
     */
    public function index($request, $page_id, $frame_id)
    {
        if (!$this->frame->bucket_id) {
            return $this->commonView('empty_bucket');
        }

        $counter = $this->getCountableCounter();
        $token = null;
        if ($counter && $request->hasSession()) {
            $expires_at = now()->addMinutes(10)->timestamp;
            $token = $expires_at . '.' . $this->signCountToken($request, $counter, $expires_at);
        }

        $counter_view = $this->view('index', [
            'plugin_frame' => $this->getPluginFrame($frame_id),
            'counter_count' => $counter
                ? CounterCount::getDisplayCount($counter->id, now()->toDateString()) : new CounterCount(),
        ]);

        return view('plugins.user.counters.counter_display', [
            'counter_view' => $counter_view,
            'page' => $this->page,
            'frame' => $this->frame,
            'count_token' => $token,
        ]);
    }

    /**
     * 表示済みのカウンターフレームから届いた閲覧を集計する。
     */
    public function count($request, $page_id, $frame_id)
    {
        abort_unless($request->routeIs('post_json') && $request->isMethod('post'), 404);
        abort_unless($request->route('plugin_name') === 'counters'
            && (int)$this->page->id === (int)$page_id
            && (int)$this->frame->id === (int)$frame_id
            && !$this->frame->isInvisiblePrivateFrame(), 404);

        $counter = $this->getCountableCounter();
        abort_unless($counter, 404);

        $token = $request->input('count_token');
        if (!is_string($token) || !preg_match('/\A([0-9]{1,10})\.([a-f0-9]{64})\z/', $token, $matches)
            || (int)$matches[1] <= now()->timestamp
            || !hash_equals($this->signCountToken($request, $counter, (int)$matches[1]), $matches[2])) {
            return response()->json(['message' => 'カウント要求が無効です。'], 403);
        }

        $excluded = RequestUtils::isBot($request);

        $history = $request->session()->get('counter_histories', '');
        if (in_array((string)$counter->id, explode(':', $history), true)) {
            $counts = CounterCount::getDisplayCount($counter->id, now()->toDateString());
        } else {
            $counts = DB::transaction(function () use ($counter, $excluded, $request) {
                Counter::whereKey($counter->id)->where('bucket_id', $counter->bucket_id)->lockForUpdate()->firstOrFail();
                abort_unless(Frame::whereKey($this->frame->id)->where('plugin_name', 'counters')
                    ->where('bucket_id', $counter->bucket_id)->lockForUpdate()->first(), 404);

                $counted_at = now()->toImmutable();
                $count = CounterCount::getCountOrCreate($counter->id, $counted_at->toDateString());
                if ($excluded) {
                    $count->excluded_count = (int)$count->excluded_count + 1;
                } else {
                    $count->day_count++;
                    $count->total_count++;
                    $count->excluded_count = $count->excluded_count ?? 0;
                }

                $count->save();
                if (!$excluded) {
                    app(CounterAccessStatistics::class)->recordUserAgent($counter->id, $counted_at, (string)$request->header('User-Agent'));
                }

                return $count;
            }, 3);
            $request->session()->put('counter_histories', ltrim($history . ':' . $counter->id, ':'));
        }

        // 公開テンプレートと同じ部品で桁区切りや装飾を適用する。
        $frame = $this->getPluginFrame($frame_id);
        $design_type = $frame->design_type ?? CounterDesignType::numeric;
        if (!isset(CounterDesignType::enum[$design_type])) {
            $design_type = CounterDesignType::numeric;
        }
        $fragments = [];
        $values = [
            'total_count' => (int)$counts->total_count,
            'today_count' => (int)$counts->day_count,
            'yesterday_count' => (int)$counts->yesterday_count,
        ];
        foreach ($values as $field => $value) {
            if ($frame->{'use_' . $field}) {
                $fragments[$field] = view('plugins.user.counters.default.index_design_' . $design_type, [
                    'count_title' => $frame->{$field . '_title'},
                    'count' => $value,
                    'count_after' => $frame->{$field . '_after'},
                ])->render();
            }
        }

        return response()->json(['counts' => $values, 'fragments' => $fragments]);
    }

    private function getCountableCounter(): ?Counter
    {
        if ($this->frame->plugin_name !== 'counters' || ($this->buckets->plugin_name ?? null) !== 'counters') {
            return null;
        }

        return Counter::where('bucket_id', $this->buckets->id)->first();
    }

    private function signCountToken($request, Counter $counter, int $expires_at): string
    {
        $context = implode(':', [
            'counter-count',
            $request->session()->getId(),
            $this->page->id,
            $this->frame->id,
            $counter->id,
            $expires_at,
        ]);

        return hash_hmac('sha256', $context, config('app.key'));
    }

    /**
     * カウンター選択一覧と同じ有効なバケツに対象を限定する。
     */
    private function manageableCounters()
    {
        return Counter::withCounterBucket();
    }

    /**
     * プラグインのバケツ選択表示関数
     *
     * @method_title 選択
     * @method_desc このフレームに表示するカウンターを選択します。
     * @method_detail
     */
    public function listBuckets($request, $page_id, $frame_id, $id = null)
    {
        // $plugin_buckets = Counter::orderBy('created_at', 'desc')->paginate(10);
        $plugin_buckets = $this->manageableCounters()
                ->select(
                    'counters.id',
                    'counters.bucket_id',
                    'counters.created_at',
                    'counters.name',
                    DB::raw('max(counter_counts.total_count) as total_count')
                    // DB::raw('max(counter_counts.counted_at) as counted_at')
                )
                ->leftJoin('counter_counts', 'counter_counts.counter_id', '=', 'counters.id')
                ->groupBy(
                    'counters.id',
                    'counters.bucket_id',
                    'counters.created_at',
                    'counters.name'
                )
                ->orderBy('created_at', 'desc')
                ->paginate(10);

        if ($plugin_buckets->isEmpty()) {
            // バケツ空テンプレートを呼び出す。
            return $this->commonView('empty_bucket_setting');
        }

        // 表示テンプレートを呼び出す。
        return $this->view('list_buckets', [
            'plugin_buckets' => $plugin_buckets,
        ]);
    }

    /**
     * バケツ新規作成画面
     *
     * @method_title 作成
     * @method_desc カウンターを新しく作成します。
     * @method_detail カウンター名を入力してカウンターを作成できます。
     */
    public function createBuckets($request, $page_id, $frame_id)
    {
        // 処理的には編集画面を呼ぶ
        return $this->editBuckets($request, $page_id, $frame_id);
    }

    /**
     * フレーム表示設定画面の表示
     *
     * @method_title 表示設定
     * @method_desc このフレームに表示する際のカウンターをカスタマイズできます。
     * @method_detail 表示形式、カウント前後の文字などを設定できます。
     */
    public function editView($request, $page_id, $frame_id)
    {
        // 表示中のバケツデータ
        $counter = $this->getPluginBucket($this->getBucketId());

        if (empty($counter->id)) {
            // バケツ空テンプレートを呼び出す。
            return $this->commonView('empty_bucket_setting');
        }

        // 表示テンプレートを呼び出す。
        return $this->view('frame', [
            // 表示中のバケツデータ
            'counter' => $counter,
            'counter_frame' => $this->getPluginFrame($frame_id),
            'counter_count' => CounterCount::getDisplayCount($counter->id, now()->toDateString()),
        ]);
    }

    /**
     * フレーム表示設定の保存
     */
    public function saveView($request, $page_id, $frame_id, $counter_id)
    {
        // フレームごとの表示設定の更新
        $counter_frame = CounterFrame::updateOrCreate(
            ['frame_id' => $frame_id],
            [
                'design_type' => $request->design_type,
                'use_total_count'  => (int)$request->use_total_count,
                'use_today_count' => (int)$request->use_today_count,
                'use_yesterday_count' => (int)$request->use_yesterday_count,
                'total_count_title' => $request->total_count_title,
                'today_count_title' => $request->today_count_title,
                'yesterday_count_title' => $request->yesterday_count_title,
                'total_count_after' => $request->total_count_after,
                'today_count_after' => $request->today_count_after,
                'yesterday_count_after' => $request->yesterday_count_after,
            ],
        );

        return;
    }

    /**
     * バケツ設定変更画面の表示
     */
    public function editBuckets($request, $page_id, $frame_id)
    {
        // コアがbucket_id なしで呼び出してくるため、bucket_id は frame_id から探す。
        if ($this->action == 'createBuckets') {
            $bucket_id = null;
        } else {
            $bucket_id = $this->getBucketId();
        }

        // 表示中のバケツデータ
        $counter = $this->getPluginBucket($bucket_id);

        if (empty($counter->id) && $this->action != 'createBuckets') {
            // バケツ空テンプレートを呼び出す。
            return $this->commonView('empty_bucket_setting');
        }

        // 表示テンプレートを呼び出す。
        return $this->view('bucket', [
            'counter' => $counter,
        ]);
    }

    /**
     * バケツ登録処理
     */
    public function saveBuckets($request, $page_id, $frame_id, $bucket_id = null)
    {
        // 項目のエラーチェック
        $validator = Validator::make($request->all(), [
            'name' => ['required'],
            'initial_count' => ['nullable', 'numeric'],
        ]);
        $validator->setAttributeNames([
            'name' => 'カウンター名',
            'initial_count' => '初期カウント数',
        ]);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // バケツの取得。なければ登録。
        $bucket = Buckets::updateOrCreate(
            ['id' => $bucket_id],
            ['bucket_name' => $request->name, 'plugin_name' => 'counters'],
        );

        // フレームにバケツの紐づけ
        $frame = Frame::find($frame_id)->update(['bucket_id' => $bucket->id]);

        // プラグインバケツを取得(なければ新規オブジェクト)
        // プラグインバケツにデータを設定して保存
        $counter = $this->getPluginBucket($bucket->id);
        $counter->name = $request->name;
        $counter->save();

        // プラグインフレームが無ければ作成
        // bugfix: 新規作成時に表示設定が初期化されるバグ修正
        // $counter_frame = CounterFrame::updateOrCreate(
        $counter_frame = CounterFrame::firstOrCreate(
            ['frame_id' => $frame_id],
            [
                'frame_id' => $frame_id,
                // 項目名初期値
                'design_type' => CounterDesignType::numeric,
                'total_count_title' => '累計',
                'today_count_title' => '今日',
                'yesterday_count_title' => '昨日',
            ]
        );

        // 登録時
        if (is_null($bucket_id)) {
            $counter_count = CounterCount::create([
                'counter_id' => $counter->id,
                'counted_at' => now()->format('Y-m-d'),
                'day_count' => (int)$request->initial_count ?? 0,
                'total_count' => (int)$request->initial_count ?? 0,
            ]);
        }

        // 登録後はリダイレクトして編集ページを開く。
        return new Collection(['redirect_path' => url('/') . "/plugin/counters/editBuckets/" . $page_id . "/" . $frame_id . "/" . $bucket->id . "#frame-" . $frame_id]);
    }

    /**
     * 削除処理
     */
    public function destroyBuckets($request, $page_id, $frame_id, $counter_id)
    {
        DB::transaction(function () use ($counter_id) {
            $counter = $this->manageableCounters()->lockForUpdate()->find($counter_id);
            if (!$counter) {
                return;
            }

            CounterCount::destroy(CounterCount::where('counter_id', $counter->id)->pluck('id'));
            app(CounterAccessStatistics::class)->deleteForCounter($counter->id);

            Frame::where('bucket_id', $counter->bucket_id)->update(['bucket_id' => null]);
            Buckets::destroy($counter->bucket_id);
            $counter->delete();
        }, 3);
    }

    /**
     * データ紐づけ変更関数
     */
    public function changeBuckets($request, $page_id, $frame_id)
    {
        // FrameのバケツIDの更新
        Frame::where('id', $frame_id)->update(['bucket_id' => $request->select_bucket]);

        // delete: バケツ切替時、表示設定のフレームIDは同じため、更新不要
        // // Counters の特定
        // $plugin_bucket = $this->getPluginBucket($request->select_bucket);

        // // フレームごとの表示設定の更新
        // $counter_frame = $this->getPluginFrame($frame_id);
        // $counter_frame->counter_id = $plugin_bucket->id;
        // $counter_frame->frame_id = $frame_id;
        // $counter_frame->save();
    }

    /**
     * データベースデータダウンロード
     */
    public function downloadCsv($request, $page_id, $frame_id, $id)
    {
        abort_unless($this->frame->plugin_name === 'counters' && $request->route('plugin_name') === 'counters', 404);
        $counter = $this->manageableCounters()->findOrFail($id);
        $counter_counts = CounterCount::where('counter_id', $counter->id)->orderBy('counted_at')->get();

        $csv_array = [['カウント日', '累計カウント', '当日カウント', '除外アクセス数']];
        foreach ($counter_counts as $count) {
            $csv_array[] = [
                $count->counted_at->format('Y/m/d'),
                $count->total_count,
                $count->day_count,
                $count->excluded_count ?? '未計測',
            ];
        }

        // レスポンス版
        // $filename = 'counter_counts.csv';
        $filename = $counter->name . '.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        // データ
        $csv_data = CsvUtils::getResponseCsvData($csv_array, $request->character_code);

        return response()->make($csv_data, 200, $headers);
    }

    /**
     * カウント一覧
     *
     * @method_title カウント一覧
     * @method_desc 日ごとのカウント一覧を表示します。
     * @method_detail 日付、日ごとのカウント、累計の一覧です。
     */
    public function listCounters($request, $page_id, $frame_id, $id = null)
    {
        abort_unless($this->frame->plugin_name === 'counters' && $request->route('plugin_name', 'counters') === 'counters', 404);
        $counter = $id === null
            ? $this->manageableCounters()->where('bucket_id', $this->getBucketId())->first()
            : $this->manageableCounters()->findOrFail($id);

        if (!$counter) {
            return $this->commonView('empty_bucket_setting');
        }

        $counter_counts = CounterCount::where('counter_id', $counter->id)
            ->orderByDesc('counted_at')->paginate(30);

        return $this->view('list_counters', [
            'counter_counts' => $counter_counts,
            'counter' => $counter,
        ]);
    }
}
