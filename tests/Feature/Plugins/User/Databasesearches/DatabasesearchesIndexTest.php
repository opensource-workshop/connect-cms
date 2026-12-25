<?php

namespace Tests\Feature\Plugins\User\Databasesearches;

use App\Enums\DatabaseColumnType;
use App\Enums\DatabaseSearcherSortType;
use App\Enums\StatusType;
use App\Models\Common\Buckets;
use App\Models\Common\Frame;
use App\Models\Common\Page;
use App\Models\User\Databases\Databases;
use App\Models\User\Databases\DatabasesColumns;
use App\Models\User\Databases\DatabasesFrames;
use App\Models\User\Databases\DatabasesInputCols;
use App\Models\User\Databases\DatabasesInputs;
use App\Models\User\Databasesearches\Databasesearches;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Plugins\User\DefaultBucketRolesFeatureTestTrait;
use Tests\TestCase;

/**
 * データベース検索の一覧について、表示対象・並び順・ページ送りと、不要な全件検索をしないことを画面表示から検証する。
 */
class DatabasesearchesIndexTest extends TestCase
{
    use DefaultBucketRolesFeatureTestTrait;
    use RefreshDatabase;

    /** @var Page データベース検索を配置したページ */
    private $page;

    /** @var Frame データベース検索のフレーム */
    private $frame;

    /** @var Databases 検索対象のデータベース */
    private $database;

    /** @var Frame 検索対象のデータベースのフレーム */
    private $database_frame;

    /** @var DatabasesColumns[] 検索対象の項目（項目名 => 項目） */
    private $columns = [];

    /**
     * 検索対象のデータベースと、それを参照するデータベース検索を用意する。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->travelTo(Carbon::parse('2026-06-20 12:00:00'));

        $this->database_frame = $this->createDatabase('検索対象');

        [$this->page, $this->frame] = $this->createPluginFrame('databasesearches');
        // ファクトリのURLはランダムな単語で、データベースのページと重複することがあるため固定する。
        $this->page->update(['permanent_link' => '/databasesearches-index-test']);
        $bucket = Buckets::factory()->create(['plugin_name' => 'databasesearches']);
        $this->frame->update(['bucket_id' => $bucket->id]);
        Databasesearches::create([
            'bucket_id' => $bucket->id,
            'databasesearches_name' => '一覧',
            'view_count' => 100,
            'view_columns' => '名称,地域',
            'sort_type' => DatabaseSearcherSortType::display_asc,
            'frame_select' => 1,
            'target_frame_ids' => (string) $this->database_frame->id,
        ]);
    }

    /**
     * 公開中かつ公開期間内で、項目の値が登録されている行だけを表示する。
     */
    public function testOnlyPublishedRecordsWithinThePeriodAreListed(): void
    {
        $no_expiry = $this->createRecord(['名称' => '期限なし']);
        $before_expiry = $this->createRecord(['名称' => '期限前'], ['expires_at' => now()->addSecond()]);
        $posted_now = $this->createRecord(['名称' => '公開直後'], ['posted_at' => now()]);
        $this->createRecord(['名称' => '期限切れ'], ['expires_at' => now()]);
        $this->createRecord(['名称' => '公開前'], ['posted_at' => now()->addSecond()]);
        $this->createRecord(['名称' => '一時保存'], ['status' => StatusType::temporary]);
        $this->createRecord(['名称' => '承認待ち'], ['status' => StatusType::approval_pending]);
        $this->createRecord([]);

        $this->assertSame([$no_expiry->id, $before_expiry->id, $posted_now->id], $this->listedIds());
    }

    /**
     * 選択した並び順で表示する。
     *
     * @dataProvider sortTypeProvider
     */
    public function testRecordsAreSortedByTheSelectedOrder(string $sort_type, string $column, bool $is_desc): void
    {
        $ids = [];
        foreach ([2, 3, 1] as $value) {
            $sort_value = in_array($column, ['views', 'display_sequence']) ? $value : now()->subDays(10 - $value);
            $ids[$value] = $this->createRecord(['名称' => "行{$value}"], [$column => $sort_value])->id;
        }
        $this->updateSetting(['sort_type' => $sort_type]);

        $expected = $is_desc ? [$ids[3], $ids[2], $ids[1]] : [$ids[1], $ids[2], $ids[3]];
        $this->assertSame($expected, $this->listedIds());
    }

    /**
     * 並び順の種類と、並び替えに使う値
     */
    public function sortTypeProvider(): array
    {
        return [
            '登録日（古い順）' => [DatabaseSearcherSortType::created_asc, 'created_at', false],
            '登録日（新しい順）' => [DatabaseSearcherSortType::created_desc, 'created_at', true],
            '更新日（古い順）' => [DatabaseSearcherSortType::updated_asc, 'updated_at', false],
            '更新日（新しい順）' => [DatabaseSearcherSortType::updated_desc, 'updated_at', true],
            '表示件数（昇順）' => [DatabaseSearcherSortType::views_asc, 'views', false],
            '表示件数（降順）' => [DatabaseSearcherSortType::views_desc, 'views', true],
            '公開日（古い順）' => [DatabaseSearcherSortType::posted_asc, 'posted_at', false],
            '公開日（新しい順）' => [DatabaseSearcherSortType::posted_desc, 'posted_at', true],
            '表示順（昇順）' => [DatabaseSearcherSortType::display_asc, 'display_sequence', false],
            '表示順（降順）' => [DatabaseSearcherSortType::display_desc, 'display_sequence', true],
        ];
    }

    /**
     * ランダム（セッション）はページを送っても、行の重複や欠けがない。
     */
    public function testSessionRandomOrderKeepsEveryRecordAcrossPages(): void
    {
        $ids = $this->createRecords(7);
        $this->updateSetting(['sort_type' => DatabaseSearcherSortType::random_session, 'view_count' => 3]);

        $listed_ids = array_merge($this->listedIds(), $this->listedIds(2), $this->listedIds(3));

        $this->assertCount(7, $listed_ids);
        $this->assertEqualsCanonicalizing($ids, $listed_ids);
    }

    /**
     * ランダム（毎回）は、表示対象の行を過不足なく表示する。
     */
    public function testEveryTimeRandomOrderListsEveryRecord(): void
    {
        $ids = $this->createRecords(5);
        $this->updateSetting(['sort_type' => DatabaseSearcherSortType::random_every]);

        $this->assertEqualsCanonicalizing($ids, $this->listedIds());
    }

    /**
     * 並び替えの値が同じ行は登録順に並び、ページをまたいで重複や欠けがない。
     */
    public function testTiedRecordsAreOrderedByIdAcrossPages(): void
    {
        $ids = [];
        foreach ([1, 0, 1, 0, 1, 0, 1] as $views) {
            $ids[$views][] = $this->createRecord(['名称' => '同順位'], ['views' => $views])->id;
        }
        $this->updateSetting(['sort_type' => DatabaseSearcherSortType::views_desc, 'view_count' => 3]);

        $listed_ids = array_merge($this->listedIds(), $this->listedIds(2), $this->listedIds(3));

        $this->assertSame(array_merge($ids[1], $ids[0]), $listed_ids);
    }

    /**
     * 検索方法に応じて、指定した項目の値が一致する行だけを表示する。
     *
     * @dataProvider whereProvider
     */
    public function testConditionFiltersByColumnValue(string $where, string $keyword, array $expected_numbers): void
    {
        $ids = [];
        foreach (['0100', '0110', '0200'] as $number) {
            $ids[$number] = $this->createRecord(['名称' => '0110', '番号' => $number])->id;
        }
        $this->updateSetting(['condition' => json_encode(
            ['name' => '番号', 'where' => $where, 'request_default' => $keyword]
        )]);

        $expected = array_map(function ($number) use ($ids) {
            return $ids[$number];
        }, $expected_numbers);
        $this->assertSame($expected, $this->listedIds());
    }

    /**
     * 検索方法、キーワード、表示される番号
     */
    public function whereProvider(): array
    {
        return [
            '完全一致' => ['ALL', '0110', ['0110']],
            '部分一致' => ['PART', '11', ['0110']],
            '前方一致' => ['FRONT', '01', ['0100', '0110']],
            '後方一致' => ['REAR', '00', ['0100', '0200']],
            'より大きい' => ['GT', '0110', ['0200']],
            'より小さい' => ['LT', '0110', ['0100']],
            '以上' => ['GE', '0110', ['0110', '0200']],
            '以下' => ['LE', '0110', ['0100', '0110']],
            '該当なし' => ['ALL', '9999', []],
        ];
    }

    /**
     * 複数の条件は、別々の項目に対する条件でも全てに合致する行だけを表示する。
     */
    public function testMultipleConditionsAreCombinedWithAnd(): void
    {
        $matched = $this->createRecord(['地域' => '東', '番号' => '0100']);
        $this->createRecord(['地域' => '東', '番号' => '0900']);
        $this->createRecord(['地域' => '西', '番号' => '0100']);
        $this->updateSetting(['view_columns' => '地域', 'condition' => json_encode([
            ['name' => '地域', 'where' => 'ALL', 'request_default' => '東'],
            ['name' => '番号', 'where' => 'LE', 'request_default' => '0500'],
        ])]);

        $this->assertSame([$matched->id], $this->listedIds());
    }

    /**
     * 項目名だけの条件では、その項目の値を持つ行だけを表示する。
     */
    public function testColumnNameOnlyConditionRequiresTheColumn(): void
    {
        $matched = $this->createRecord(['名称' => '番号あり', '番号' => '1']);
        $this->createRecord(['名称' => '番号なし']);
        $this->updateSetting(['condition' => json_encode(['name' => '番号'])]);

        $this->assertSame([$matched->id], $this->listedIds());
    }

    /**
     * 送信した検索キーワードはセッションに保持され、次の表示でも使われる。
     */
    public function testRequestedKeywordIsKeptInSession(): void
    {
        $east = $this->createRecord(['名称' => '東の行', '地域' => '東']);
        $west = $this->createRecord(['名称' => '西の行', '地域' => '西']);
        $this->updateSetting(['condition' => json_encode(['name' => '地域', 'where' => 'PART', 'request' => 'area'])]);

        $this->assertSame([$east->id, $west->id], $this->listedIds());
        $this->assertSame([$east->id], $this->listedIds(1, ['area' => '東']));
        $this->assertSame('東', session('area'));
        $this->assertSame([$east->id], $this->listedIds());
    }

    /**
     * 行を絞り込まない条件でも、送信した検索キーワードはセッションに保持される。
     */
    public function testKeywordIsKeptInSessionEvenWithoutFiltering(): void
    {
        $record = $this->createRecord(['名称' => '行']);
        $this->updateSetting(['condition' => json_encode(['name' => 'ALL', 'request' => 'area'])]);

        $this->assertSame([$record->id], $this->listedIds(1, ['area' => '東']));
        $this->assertSame('東', session('area'));
    }

    /**
     * 参照先フレームの表示設定（キーワード・項目）の絞り込みは、有効な場合だけ反映される。
     */
    public function testFrameFilterSettingsAreApplied(): void
    {
        $east = $this->createRecord(['名称' => '東の行', '地域' => '東']);
        $west = $this->createRecord(['名称' => '西の行', '地域' => '西']);

        $filter = $this->createDatabasesFrame($this->database_frame, ['use_filter_flag' => 1, 'filter_search_keyword' => '東']);
        $this->assertSame([$east->id], $this->listedIds());

        $filter->update(['use_filter_flag' => 0]);
        $this->assertSame([$east->id, $west->id], $this->listedIds());

        $filter->update(['use_filter_flag' => 1, 'filter_search_keyword' => null, 'filter_search_columns' => json_encode([
            ['name' => '地域', 'columns_id' => $this->columns['地域']->id, 'value' => '西', 'where' => 'ALL'],
        ])]);
        $this->assertSame([$west->id], $this->listedIds());
    }

    /**
     * 同じデータベースを複数フレームで指定すると、フレーム毎に行を表示する。
     *
     * 片方のフレームだけ絞り込んでも、もう片方で該当する行は両方のフレーム分を表示する（従来の動作）。
     */
    public function testSameDatabaseInMultipleFramesIsListedForEachFrame(): void
    {
        $east = $this->createRecord(['名称' => '東の行']);
        $west = $this->createRecord(['名称' => '西の行']);
        [, $other_frame] = $this->createPluginFrame('databases');
        $other_frame->update(['bucket_id' => $this->database->bucket_id]);
        $this->updateSetting(['target_frame_ids' => $this->database_frame->id . ',' . $other_frame->id]);

        $expected = [
            "{$this->database_frame->id}:{$east->id}",
            "{$this->database_frame->id}:{$west->id}",
            "{$other_frame->id}:{$east->id}",
            "{$other_frame->id}:{$west->id}",
        ];
        $this->assertEqualsCanonicalizing($expected, $this->listedFrameAndIds());

        $this->createDatabasesFrame($this->database_frame, ['use_filter_flag' => 1, 'filter_search_keyword' => '東']);
        $this->assertEqualsCanonicalizing($expected, $this->listedFrameAndIds());
    }

    /**
     * 同じデータベースを複数フレームで指定しても、該当した行ID を重複させず、件数に上限のあるプレースホルダも使わずに検索する。
     */
    public function testMatchedRecordIdsAreUniqueAndNotBoundAsPlaceholders(): void
    {
        $ids = $this->createRecords(3);
        [, $other_frame] = $this->createPluginFrame('databases');
        $other_frame->update(['bucket_id' => $this->database->bucket_id]);
        $this->updateSetting([
            'target_frame_ids' => $this->database_frame->id . ',' . $other_frame->id,
            'condition' => json_encode(['name' => '名称', 'where' => 'PART', 'request_default' => '行']),
        ]);

        DB::enableQueryLog();
        $this->assertCount(6, $this->listedFrameAndIds());

        $list_queries = collect(DB::getQueryLog())->pluck('query')->filter(function ($sql) {
            return strpos($sql, '`databases_inputs`.`id` in (') !== false;
        });
        // 件数の取得と、表示する行の取得
        $this->assertCount(2, $list_queries);
        foreach ($list_queries as $sql) {
            preg_match('/`databases_inputs`\.`id` in \(([^)]*)\)/', $sql, $matches);
            $this->assertEqualsCanonicalizing(array_map('strval', $ids), explode(', ', $matches[1]));
        }
    }

    /**
     * 異なるデータベースの行も、対象のフレームに含まれていれば、まとめて並び替えて表示する。
     *
     * @dataProvider targetFrameProvider
     */
    public function testRecordsOfTargetDatabasesAreListedTogether(
        int $frame_select,
        array $target_databases,
        ?array $condition,
        array $expected_names
    ): void {
        $frame_ids = ['A' => $this->database_frame->id];
        $listed = ['A1' => $this->createRecord(['名称' => 'A1', '地域' => '東'])];

        // 同じ項目名を持つ、別のデータベースに切り替えて行を作成する。
        $first_database = $this->database;
        $first_columns = $this->columns;
        $other_frame = $this->createDatabase('別のデータベース');
        $frame_ids['B'] = $other_frame->id;
        $listed['B1'] = $this->createRecord(['名称' => 'B1', '地域' => '東']);
        $listed['B2'] = $this->createRecord(['名称' => 'B2', '地域' => '西']);

        $this->database = $first_database;
        $this->columns = $first_columns;
        $listed['A2'] = $this->createRecord(['名称' => 'A2', '地域' => '西']);

        $this->updateSetting([
            'frame_select' => $frame_select,
            'target_frame_ids' => implode(',', array_map(function ($name) use ($frame_ids) {
                return $frame_ids[$name];
            }, $target_databases)),
            'condition' => is_null($condition) ? null : json_encode($condition),
        ]);

        $expected = array_map(function ($name) use ($listed, $frame_ids) {
            return $frame_ids[$name[0]] . ':' . $listed[$name]->id;
        }, $expected_names);
        $this->assertSame($expected, $this->listedFrameAndIds());
    }

    /**
     * フレームの選択方法、選択したデータベース、検索条件、表示される行
     */
    public function targetFrameProvider(): array
    {
        $east = ['name' => '地域', 'where' => 'ALL', 'request_default' => '東'];

        return [
            '全フレーム対象' => [0, [], null, ['A1', 'B1', 'B2', 'A2']],
            '全フレーム対象・検索条件あり' => [0, [], $east, ['A1', 'B1']],
            '全フレーム対象なら、選択したフレームは使わない' => [0, ['A'], null, ['A1', 'B1', 'B2', 'A2']],
            '複数のデータベースを選択' => [1, ['A', 'B'], null, ['A1', 'B1', 'B2', 'A2']],
            '複数のデータベースを選択・検索条件あり' => [1, ['A', 'B'], $east, ['A1', 'B1']],
            '片方のデータベースだけを選択' => [1, ['B'], null, ['B1', 'B2']],
            '片方のデータベースだけを選択・検索条件あり' => [1, ['B'], $east, ['B1']],
        ];
    }

    /**
     * 権限によって非表示の項目は、一覧に値を表示しない。
     */
    public function testColumnsHiddenByRoleAreNotDisplayed(): void
    {
        $this->createRecord(['名称' => '見える値', '地域' => '見えない値']);
        $this->columns['地域']->role_display_control_flag = 1;
        $this->columns['地域']->save();

        $this->get($this->page->permanent_link)
            ->assertOk()
            ->assertSee('見える値')
            ->assertDontSee('見えない値');
    }

    /**
     * キーワード未入力の部分一致等は、対象の項目に値がある行だけを表示する。
     *
     * @dataProvider blankKeywordProvider
     */
    public function testBlankKeywordListsRecordsHavingValue(array $condition, array $expected_names): void
    {
        $ids = [
            '両方あり' => $this->createRecord(['名称' => '両方あり', '地域' => '東'])->id,
            '地域が空文字' => $this->createRecord(['名称' => '地域が空文字', '地域' => ''])->id,
            '地域がNULL' => $this->createRecord(['名称' => '地域がNULL', '地域' => null])->id,
            '地域なし' => $this->createRecord(['名称' => '地域なし'])->id,
            '全てNULL' => $this->createRecord(['名称' => null, '地域' => null])->id,
        ];
        $this->updateSetting(['condition' => json_encode($condition)]);

        $expected = array_map(function ($name) use ($ids) {
            return $ids[$name];
        }, $expected_names);
        $this->assertSame($expected, $this->listedIds());
    }

    /**
     * キーワード未入力になる条件と、表示される行
     */
    public function blankKeywordProvider(): array
    {
        $area_only = ['name' => '地域'];
        $blank_all = ['name' => 'ALL', 'where' => 'PART', 'request' => 'kw'];
        $blank_area = ['name' => '地域', 'where' => 'PART', 'request' => 'area'];

        return [
            '全項目の部分一致' => [$blank_all, ['両方あり', '地域が空文字', '地域がNULL', '地域なし']],
            '項目指定の部分一致' => [$blank_area, ['両方あり', '地域が空文字']],
            '項目指定の前方一致' => [array_merge($blank_area, ['where' => 'FRONT']), ['両方あり', '地域が空文字']],
            '項目指定の後方一致' => [array_merge($blank_area, ['where' => 'REAR']), ['両方あり', '地域が空文字']],
            '項目指定の完全一致は空文字の行だけ' => [array_merge($blank_area, ['where' => 'ALL']), ['地域が空文字']],
            '項目名だけの条件はNULLも含む' => [$area_only, ['両方あり', '地域が空文字', '地域がNULL', '全てNULL']],
            '複数条件' => [[$blank_all, $area_only], ['両方あり', '地域が空文字', '地域がNULL']],
            '入力済みの条件との組み合わせ' => [
                [$blank_area, ['name' => '名称', 'where' => 'PART', 'request_default' => '両方']],
                ['両方あり'],
            ],
        ];
    }

    /**
     * 値で絞り込まなければ、表示しない行のID や項目データを取得しない。
     *
     * @dataProvider unfilteredConditionProvider
     */
    public function testUnfilteredListDoesNotFetchEveryRecordId(?array $condition): void
    {
        $ids = $this->createRecords(3);
        $this->updateSetting(['view_count' => 1, 'condition' => is_null($condition) ? null : json_encode($condition)]);

        DB::enableQueryLog();
        $this->assertSame([$ids[0]], $this->listedIds());

        // SQLの書き方に依存しないよう、実行されたSQLが返す行ID で確認する。
        $fetched_ids = $this->inputColsQueries()->flatMap(function ($query) {
            return collect(DB::select($query['query'], $query['bindings']))->pluck('databases_inputs_id');
        })->filter()->unique()->values()->all();
        $this->assertSame([$ids[0]], $fetched_ids);
    }

    /**
     * 値で絞り込まない条件
     */
    public function unfilteredConditionProvider(): array
    {
        return [
            '条件なし' => [null],
            '空の配列' => [[]],
            '項目名だけの条件' => [['name' => '名称']],
            'キーワード未入力（全項目）' => [['name' => 'ALL', 'where' => 'PART', 'request' => 'kw']],
            'キーワード未入力（項目指定）' => [['name' => '名称', 'where' => 'PART', 'request' => 'kw']],
        ];
    }

    /**
     * バケツ未設定のフレームは、データベースを検索せずに表示する。
     */
    public function testFrameWithoutBucketDoesNotSearchDatabases(): void
    {
        $this->createRecord(['名称' => '表示しない行']);
        $this->frame->update(['bucket_id' => null]);

        DB::enableQueryLog();
        $this->get($this->page->permanent_link)->assertOk()->assertDontSee('表示しない行');

        $this->assertCount(0, $this->inputColsQueries());
    }

    /**
     * データベースと項目を作成して以降の行の登録先にし、配置したフレームを返す。
     */
    private function createDatabase(string $databases_name): Frame
    {
        [, $frame] = $this->createPluginFrame('databases');
        $bucket = Buckets::factory()->create(['plugin_name' => 'databases']);
        $frame->update(['bucket_id' => $bucket->id]);

        $this->database = new Databases();
        $this->database->bucket_id = $bucket->id;
        $this->database->databases_name = $databases_name;
        $this->database->save();

        foreach (['名称', '地域', '番号'] as $index => $column_name) {
            $column = new DatabasesColumns();
            $column->databases_id = $this->database->id;
            $column->column_type = DatabaseColumnType::text;
            $column->column_name = $column_name;
            $column->required = 0;
            $column->search_flag = 1;
            $column->display_sequence = $index + 1;
            $column->save();
            $this->columns[$column_name] = $column;
        }

        return $frame;
    }

    /**
     * 項目の値を指定して、公開中の行を作成する。
     */
    private function createRecord(array $values, array $attributes = []): DatabasesInputs
    {
        $record = DatabasesInputs::create([
            'databases_id' => $this->database->id,
            'status' => StatusType::active,
            'posted_at' => now()->subDay(),
            'display_sequence' => 1,
            'views' => 0,
        ]);
        // 表示順を指定しない場合も結果が定まるよう、作成順にする。
        DatabasesInputs::whereKey($record->id)->update(['display_sequence' => $record->id]);

        foreach ($values as $column_name => $value) {
            DatabasesInputCols::create([
                'databases_inputs_id' => $record->id,
                'databases_columns_id' => $this->columns[$column_name]->id,
                'value' => $value,
            ]);
        }

        // 項目の登録で行の日時が更新されるため、最後に上書きする。
        if ($attributes) {
            DB::table('databases_inputs')->where('id', $record->id)->update($attributes);
        }
        return $record;
    }

    /**
     * 公開中の行を指定数作成し、行IDを返す。
     */
    private function createRecords(int $count): array
    {
        $ids = [];
        for ($i = 1; $i <= $count; $i++) {
            $ids[] = $this->createRecord(['名称' => "行{$i}"])->id;
        }
        return $ids;
    }

    /**
     * データベースのフレームに表示設定を作成する。
     */
    private function createDatabasesFrame(Frame $frame, array $attributes): DatabasesFrames
    {
        return DatabasesFrames::create(array_merge([
            'databases_id' => $this->database->id,
            'frames_id' => $frame->id,
            'view_count' => 10,
            'default_hide' => 0,
            'use_filter_flag' => 0,
        ], $attributes));
    }

    /**
     * データベース検索の設定を変更する。
     */
    private function updateSetting(array $attributes): void
    {
        Databasesearches::where('bucket_id', $this->frame->bucket_id)->first()->update($attributes);
    }

    /**
     * 画面に表示された行IDを、表示順に返す。
     */
    private function listedIds(int $page_no = 1, array $params = []): array
    {
        return array_map(function ($frame_and_id) {
            return (int) explode(':', $frame_and_id)[1];
        }, $this->listedFrameAndIds($page_no, $params));
    }

    /**
     * 画面に表示された詳細リンクから「フレームID:行ID」を、表示順に返す。
     */
    private function listedFrameAndIds(int $page_no = 1, array $params = []): array
    {
        $params["frame_{$this->frame->id}_page"] = $page_no;
        $response = $this->get($this->page->permanent_link . '?' . http_build_query($params))->assertOk();

        preg_match_all('#/plugin/databases/detail/\d+/(\d+)/(\d+)\#frame-#', $response->getContent(), $matches, PREG_SET_ORDER);
        return array_map(function ($match) {
            return "{$match[1]}:{$match[2]}";
        }, $matches);
    }

    /**
     * 実行されたSQLのうち、縦持ちの項目データを参照するものを返す。
     */
    private function inputColsQueries(): Collection
    {
        return collect(DB::getQueryLog())->filter(function ($query) {
            return strpos($query['query'], '`databases_input_cols`') !== false;
        })->values();
    }
}
