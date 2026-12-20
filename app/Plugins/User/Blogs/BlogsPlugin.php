<?php

namespace App\Plugins\User\Blogs;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

use App\Models\Core\Configs;
use App\Models\Core\FrameConfig;
use App\Models\Common\Buckets;
use App\Models\Common\BucketsMail;
use App\Models\Common\BucketsRoles;
use App\Models\Common\Categories;
use App\Models\Common\Frame;
use App\Models\Common\Like;
use App\Models\User\Blogs\Blogs;
use App\Models\User\Blogs\BlogsFrames;
use App\Models\User\Blogs\BlogsPosts;
use App\Models\User\Blogs\BlogsPostsTags;
use App\User;

use App\Plugins\User\UserPluginBase;

use App\Enums\BlogFrameConfig;
use App\Enums\BlogFrameScope;
use App\Enums\BlogNarrowingDownTypeForCreatedId;
use App\Enums\BlogNarrowingDownTypeForPostedMonth;
use App\Enums\BlogPostedAtFormat;
use App\Enums\BlogNoticeEmbeddedTag;
use App\Enums\NoticeEmbeddedTag;
use App\Enums\ShowType;
use App\Enums\StatusType;
use App\Models\Common\Uploads;
use App\Rules\CustomValiWysiwygMax;
use App\Traits\CanDownloadByPostReference;
use App\Utilities\String\StringUtils;

/**
 * ブログプラグイン
 *
 * @author 永原　篤 <nagahara@opensource-workshop.jp>
 * @author 牟田口 満 <mutaguchi@opensource-workshop.jp>
 * @copyright OpenSource-WorkShop Co.,Ltd. All Rights Reserved
 * @category ブログプラグイン
 * @package Controller
 * @plugin_title ブログ
 * @plugin_desc ブログを作成できるプラグインです。サイトからのニュース配信などにも使用します。
 * @spec ブログを作成できること。
         ブログは用途ごとに作成でき、記事はWYSIWYG形式で記載できること。
         権限により投稿、承認が設定できること。
         投稿、承認、承認済みの各タイミングでメールによる通知の設定ができること。
 */
class BlogsPlugin extends UserPluginBase
{
    use CanDownloadByPostReference;

    /* オブジェクト変数 */

    /**
     * 変更時のPOSTデータ
     */
    public $post = null;

    /**
     * 新着機能を使うか
     */
    public $use_whatsnew = true;

    /* コアから呼び出す関数 */

    /**
     *  関数定義（コアから呼び出す）
     */
    public function getPublicFunctions()
    {
        // 標準関数以外で画面などから呼ばれる関数の定義
        $functions = array();
        $functions['get']  = ['settingBlogFrame', 'saveLikeJson', 'copy', 'indexCount', 'search'];
        $functions['post'] = ['saveBlogFrame'];
        return $functions;
    }

    /**
     * メール送信で使用するメソッド
     */
    public function useBucketMailMethods()
    {
        return ['notice', 'approval', 'approved'];
    }

    /**
     * 追加の権限定義（コアから呼び出す）
     */
    public function declareRole()
    {
        // 標準権限以外で設定画面などから呼ばれる権限の定義
        // 標準権限は右記で定義 config/cc_role.php
        //
        // 権限チェックテーブル
        $role_check_table = [];
        $role_check_table["settingBlogFrame"]        = ['frames.edit'];
        $role_check_table["saveBlogFrame"]           = ['frames.edit'];
        $role_check_table["copy"]                    = ['posts.create', 'posts.update'];

        return $role_check_table;
    }

    /**
     *  POST取得関数（コアから呼び出す）
     *  コアがPOSTチェックの際に呼び出す関数
     */
    public function getPost($id, $action = null)
    {
        if (is_null($action)) {
            // プラグイン内からの呼び出しを想定。処理を通す。
        } elseif (in_array($action, ['edit', 'save', 'temporarysave', 'delete', 'copy'])) {
            // コアから呼び出し。posts.update|posts.deleteの権限チェックを指定したアクションは、処理を通す。
        } else {
            // それ以外のアクションは null で返す。
            return null;
        }

        // 一度読んでいれば、そのPOSTを再利用する。
        if (!empty($this->post)) {
            return $this->post;
        }

        // データのグループ（contents_id）が欲しいため、指定されたID のPOST を読む
        $arg_post = BlogsPosts::where('id', $id)->first();

        // 指定されたPOST がない場合は、不正な処理として空オブジェクトを保持して同じSQLの再実行を防ぐ
        if (empty($arg_post)) {
            // return null;
            $this->post = new BlogsPosts();
            return $this->post;
        }

        // 指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。
        // $this->post = BlogsPosts::
        $blogs_query = BlogsPosts::
            select(
                'blogs_posts.*',
                'categories.color as category_color',
                'categories.background_color as category_background_color',
                'categories.category as category',
                'categories.classname as category_classname',
                'plugin_categories.view_flag as category_view_flag',
                'likes.id as like_id',
                'likes.count as like_count',
                'like_users.id as like_users_id'    // idあればいいね済み
            )
            // ->leftJoin('categories', function ($join) {
            //     $join->on('categories.id', '=', 'blogs_posts.categories_id')
            //         ->whereNull('categories.deleted_at');
            // })
            // ->leftJoin('plugin_categories', function ($join) use ($plugin_name) {
            //     $join->on('plugin_categories.categories_id', '=', 'categories.id')
            //         ->where('plugin_categories.target', $plugin_name)
            //         ->whereColumn('plugin_categories.target_id', 'blogs_posts.blogs_id')
            //         ->where('plugin_categories.view_flag', 1)   // 表示するカテゴリのみ
            //         ->whereNull('plugin_categories.deleted_at');
            // })
            ->where('contents_id', $arg_post->contents_id)
            ->where(function ($query) {
                $query = $this->appendAuthWhere($query);
            });
            // ->orderBy('id', 'desc')
            // ->first();

        // 他バケツの参照禁止
        $blogs_query = $blogs_query->join('blogs', function ($join) {
            $join->on('blogs.id', '=', 'blogs_posts.blogs_id')
                ->where('blogs.bucket_id', '=', $this->frame->bucket_id);
        });

        // カテゴリのleftJoin
        $blogs_query =  Categories::appendCategoriesLeftJoin($blogs_query, $this->frame->plugin_name, 'blogs_posts.categories_id', 'blogs_posts.blogs_id');

        // いいねのleftJoin
        $blogs_query = Like::appendLikeLeftJoin($blogs_query, $this->frame->plugin_name, 'blogs_posts.contents_id', 'blogs_posts.blogs_id');

        $this->post = $blogs_query->orderBy('id', 'desc')->first();     // 履歴最新を取得するために、idをdesc指定

        // firstOrNewの代わり
        $this->post = $this->post ?? new BlogsPosts();

        // 続きを読むボタン名・続きを閉じるボタン名が空なら、初期値セットする
        if (empty($this->post->read_more_button)) {
            $this->post->read_more_button = BlogsPosts::read_more_button_default;
        }
        if (empty($this->post->close_more_button)) {
            $this->post->close_more_button = BlogsPosts::close_more_button_default;
        }

        return $this->post;
    }

    /* private関数 */

    /**
     *  紐づくブログID とフレームデータの取得
     */
    private function getBlogFrame($frame_id)
    {
        return Blogs::getBlogFrame($frame_id);
    }

    /**
     *  ブログ記事チェック設定
     */
    private function makeValidator($request)
    {
        // 項目のエラーチェック
        $validator = Validator::make($request->all(), [
            'post_title' => ['required', 'max:255'],
            'posted_at'  => ['required', 'date_format:Y-m-d H:i'],
            'post_text'  => ['required', new CustomValiWysiwygMax()],
            'post_text2'  => ['nullable', new CustomValiWysiwygMax()],
            'read_more_button' => ['nullable', 'max:255'],
            'close_more_button' => ['nullable', 'max:255'],
            'tags' => ['nullable', 'max:255'],
        ]);
        $validator->setAttributeNames([
            'post_title' => 'タイトル',
            'posted_at'  => '投稿日時',
            'post_text'  => '本文',
            'post_text2'  => '続き本文',
            'read_more_button'  => '続きを読むボタン名',
            'close_more_button'  => '続きを閉じるボタン名',
            'tags'  => 'タグ',
        ]);
        return $validator;
    }

    /**
     *  記事の取得権限に対する条件追加
     */
    private function appendAuthWhere($query)
    {
        return $this->appendAuthWhereBase($query, 'blogs_posts');
    }

    /**
     *  表示条件に対する条件追加
     */
    private function appendSettingWhere($query, $blog_frame)
    {
        return BlogsPosts::appendSettingWhere($query, $blog_frame);
    }

    /**
     * 一覧画面上部の絞り込み機能が有効かを判定 ※いずれかの機能が有効な場合にtrueを返す
     *
     * @param $blog_frame
     * @return boolean
     */
    private function hasNarrowingDownFeatures($blog_frame) : bool
    {
        // 表示件数リストが有効
        if ($blog_frame->use_view_count_spectator == 1) {
            return true;
        }

        // カテゴリ絞り込みが有効
        if (!empty($blog_frame->narrowing_down_type)) {
            return true;
        }

        // 投稿者絞り込みが有効
        if ($blog_frame->narrowing_down_type_for_created_id === BlogNarrowingDownTypeForCreatedId::dropdown) {
            return true;
        }

        // 年月絞り込みが有効
        if ($blog_frame->narrowing_down_type_for_posted_month === BlogNarrowingDownTypeForPostedMonth::dropdown) {
            return true;
        }

        return false;
    }

    /**
     *  投稿年月の一覧取得
     *  投稿日時から年月（YYYY-MM）形式のリストを取得する。年月絞り込み用のドロップダウンリストで使用する
     *
     * @param $blog_frame
     * @return Collection
     */
    private function getPostedMonths($blog_frame)
    {
        // 権限とフレーム設定を考慮した投稿記事から年月を抽出
        return BlogsPosts::
            select(
                // 投稿日時から年月（YYYY-MM）形式を生成（絞り込み用）
                DB::raw('DATE_FORMAT(posted_at, "%Y-%m") as posted_month'),
                // 投稿日時から年月（YYYY年MM月）形式を生成（表示用）
                DB::raw('DATE_FORMAT(posted_at, "%Y年%m月") as posted_month_label'),
                // 同じ年月の投稿数をカウント
                DB::raw('COUNT(*) as post_count')
            )
            // 権限に応じた記事のみを対象（履歴含む最新レコードのみ）
            ->whereIn('id', function ($query) use ($blog_frame) {
                $query->select(DB::raw('MAX(id) As id'))
                    ->from('blogs_posts')
                    ->where('blogs_id', $blog_frame->blogs_id)
                    ->where('deleted_at', null)
                    // 権限チェック（閲覧可能な記事のみ）
                    ->where(function ($query_auth) {
                        $query_auth = $this->appendAuthWhere($query_auth);
                    })
                    // contents_id でグループ化して最新履歴のみ取得
                    ->groupBy('contents_id');
            })
            // フレーム設定による表示条件を適用
            ->where(function ($query_setting) use ($blog_frame) {
                $query_setting = $this->appendSettingWhere($query_setting, $blog_frame);
            })
            // 年月でグループ化（同じ年月の記事をまとめる）
            ->groupBy(DB::raw('DATE_FORMAT(posted_at, "%Y-%m")'), DB::raw('DATE_FORMAT(posted_at, "%Y年%m月")'))
            // 新しい年月を上位に表示
            ->orderBy('posted_month', 'desc')
            ->get();
    }

    /**
     *  ブログ記事一覧取得
     */
    private function getPosts($blog_frame, $option_count = null, ?int $categories_id = null, ?int $created_id = null, ?string $posted_month = null, ?bool $is_paginate = true)
    {
        $count = $option_count;
        if ($count < 0) {
            $count = 0;
        }

        $plugin_name = $this->frame->plugin_name;

        // 削除されていないデータでグルーピングして、最新のIDで全件
        $blogs_query = BlogsPosts::
            select(
                'blogs_posts.*',
                'categories.color as category_color',
                'categories.background_color as category_background_color',
                'categories.category as category',
                'categories.classname as category_classname',
                'plugin_categories.view_flag as category_view_flag',
                'likes.id as like_id',
                'likes.count as like_count',
                'like_users.id as like_users_id'    // idあればいいね済み
            )
            ->whereIn('blogs_posts.id', function ($query) use ($blog_frame) {
                $query->select(DB::raw('MAX(id) As id'))
                    ->from('blogs_posts')
                    ->where('blogs_id', $blog_frame->blogs_id)

                    ->where('deleted_at', null)
                    // 権限を見てWhere を付与する。
                    ->where(function ($query_auth) {
                        $query_auth = $this->appendAuthWhere($query_auth);
                    })
                    ->groupBy('contents_id');
            })
            // 設定を見てWhere を付与する。
            ->where(function ($query_setting) use ($blog_frame) {
                $query_setting = $this->appendSettingWhere($query_setting, $blog_frame);
            });

        // カテゴリのleftJoin
        $blogs_query = Categories::appendCategoriesLeftJoin($blogs_query, $plugin_name, 'blogs_posts.categories_id', 'blogs_posts.blogs_id');

        // カテゴリ検索
        if ($categories_id) {
            $blogs_query->where('blogs_posts.categories_id', $categories_id);
        }

        // 投稿者検索
        if ($created_id) {
            $blogs_query->where('blogs_posts.created_id', $created_id);
        }

        // 年月絞り込み
        if ($posted_month) {
            $blogs_query->where(DB::raw('DATE_FORMAT(blogs_posts.posted_at, "%Y-%m")'), $posted_month);
        }

        // いいねのleftJoin
        $blogs_query = Like::appendLikeLeftJoin($blogs_query, $plugin_name, 'blogs_posts.contents_id', 'blogs_posts.blogs_id');

        // フレームの重要記事の条件参照
        if ($blog_frame->important_view == 'important_only') {
            $blogs_query->where('blogs_posts.important', 1);
        } elseif ($blog_frame->important_view == 'not_important') {
            $blogs_query->whereNull('blogs_posts.important');
        }

        // フレームの重要記事のソート条件参照
        if ($blog_frame->important_view == 'top') {
            $blogs_query->orderBy('important', 'desc');
        }

        // 続き
        $blogs_query->orderBy('posted_at', 'desc')
            ->orderBy('contents_id', 'desc');

        // データ取得
        if ($is_paginate) {
            // ページャーで取得
            $blogs_posts = $blogs_query->paginate($count, ["*"], "frame_{$blog_frame->id}_page");
        } else {
            // getで取得
            $blogs_posts = $blogs_query->get();
        }

        foreach ($blogs_posts as &$blogs_post) {
            // 続きを読むボタン名・続きを閉じるボタン名が空なら、初期値セットする
            if (empty($blogs_post->read_more_button)) {
                $blogs_post->read_more_button = BlogsPosts::read_more_button_default;
            }
            if (empty($blogs_post->close_more_button)) {
                $blogs_post->close_more_button = BlogsPosts::close_more_button_default;
            }
        }

        return $blogs_posts;
    }

    /**
     *  タグの保存
     */
    private function saveTag($request, $blogs_post)
    {
        // タグの保存
        if ($request->tags) {
            $tags = explode(',', $request->tags);
            foreach ($tags as $tag) {
                // 新規オブジェクト生成
                $blogs_posts_tags = new BlogsPostsTags();

                // タグ登録
                $blogs_posts_tags->created_id     = $blogs_post->created_id;
                $blogs_posts_tags->blogs_posts_id = $blogs_post->id;
                $blogs_posts_tags->tags           = $tag;
                $blogs_posts_tags->save();
            }
        }
        return;
    }

    /**
     *  タグのコピー
     */
    private function copyTag($from_post, $to_post)
    {
        // タグの保存
        $blogs_posts_tags = BlogsPostsTags::where('blogs_posts_id', $from_post->id)->orderBy('id', 'asc')->get();
        foreach ($blogs_posts_tags as $blogs_posts_tag) {
            $new_tag = $blogs_posts_tag->replicate();
            $new_tag->blogs_posts_id = $to_post->id;
            $new_tag->save();
        }

        return;
    }

    /* スタティック関数 */

    /**
     *  新着情報用メソッド
     */
    public static function getWhatsnewArgs()
    {
        // 戻り値('sql_method'、'link_pattern'、'link_base')

        $return[] = DB::table('blogs_posts')
                      ->select(
                          'frames.page_id              as page_id',
                          'frames.id                   as frame_id',
                          'blogs_posts.id              as post_id',
                          'blogs_posts.post_title      as post_title',
                          'blogs_posts.post_text       as post_detail',
                          'blogs_posts.important       as important',
                          'blogs_posts.posted_at       as posted_at',
                          'blogs_posts.created_name    as posted_name',
                          'categories.classname        as classname',
                          'categories.category         as category',
                          DB::raw('"blogs" as plugin_name')
                      )
                      ->join('blogs', 'blogs.id', '=', 'blogs_posts.blogs_id')
                      ->join('frames', 'frames.bucket_id', '=', 'blogs.bucket_id')

                      ->leftJoin('blogs_frames', function ($join) {
                          $join->on('blogs_frames.blogs_id', '=', 'blogs.id')
                          // frames.id がDB::Raw しなければ、バインドの値としてSQL が生成されて、"frames.id" というframes.id は存在せず、left join がレコードが取れなかった。
                          ->where('blogs_frames.frames_id', '=', DB::Raw("frames.id"));
                      })
                      ->leftJoin('categories', 'categories.id', '=', 'blogs_posts.categories_id')
                      ->where('status', 0)
                      ->where('posted_at', '<=', Carbon::now())
                      ->where('disable_whatsnews', 0)

/* if で書いたもの。CASE を疑っていた際のテスト用
                      ->whereRaw('(
                                  (blogs_frames.scope IS NULL) OR
                                  (blogs_frames.scope = "year" AND blogs_frames.scope_value IS NOT NULL AND
                                      posted_at >= CONCAT(blogs_frames.scope_value, "-01-01") AND posted_at <= CONCAT(blogs_frames.scope_value, "-12-31 23:59:59")) OR
                                  (blogs_frames.scope = "fiscal" AND blogs_frames.scope_value IS NOT NULL AND
                                      posted_at >= CONCAT(blogs_frames.scope_value, "-04-01") AND posted_at <= CONCAT((blogs_frames.scope_value + 1), "-03-31 23:59:59"))
                                  )')
*/

                      ->whereRaw('CASE
                                  WHEN blogs_frames.scope IS NULL
                                      THEN blogs_frames.scope IS NULL
                                  WHEN blogs_frames.scope = "year" AND blogs_frames.scope_value IS NOT NULL
                                      THEN posted_at >= CONCAT(blogs_frames.scope_value, "-01-01") AND posted_at <= CONCAT(blogs_frames.scope_value, "-12-31 23:59:59")
                                  WHEN blogs_frames.scope = "fiscal" AND blogs_frames.scope_value IS NOT NULL
                                      THEN posted_at >= CONCAT(blogs_frames.scope_value, "-04-01") AND posted_at <= CONCAT((blogs_frames.scope_value + 1), "-03-31 23:59:59")
                                  END')

                      // blogs_frames テーブルがない(null)場合は全て or blogs_frames で重要
                      ->where(function ($important_query) {
                          $important_query->whereNull('blogs_frames.important_view')
                                          ->orWhere('blogs_frames.important_view', '')
                                          ->orWhere('blogs_frames.important_view', 'top')
                                          ->orWhere(function ($important_query2) {
                                               $important_query2->where('blogs_frames.important_view', 'not_important')
                                                                ->whereNull('blogs_posts.important');
                                          })
                                          ->orWhere(function ($important_query3) {
                                               $important_query3->where('blogs_frames.important_view', 'important_only')
                                                                ->where('blogs_posts.important', 1);
                                          });
                      })

                      ->whereNull('blogs_posts.deleted_at');
/*
SELECT blogs_frames.scope, blogs_frames.scope_value, blogs_posts.*
FROM blogs_posts
    INNER JOIN blogs ON blogs.id = blogs_posts.blogs_id
    INNER JOIN frames ON frames.bucket_id = blogs.bucket_id
    LEFT JOIN blogs_frames ON blogs_frames.frames_id AND blogs_frames.blogs_id = blogs.id
WHERE status = 0
    AND disable_whatsnews = 0
    AND
        CASE
        WHEN blogs_frames.scope IS NULL
            THEN blogs_frames.scope IS NULL
        WHEN blogs_frames.scope = 'year' AND blogs_frames.scope_value IS NOT NULL
            THEN posted_at >= CONCAT(blogs_frames.scope_value, '-01-01') AND posted_at <= CONCAT(blogs_frames.scope_value, '-12-31 23:59:59')
        WHEN blogs_frames.scope = 'fiscal' AND blogs_frames.scope_value IS NOT NULL
            THEN posted_at >= CONCAT(blogs_frames.scope_value, '-04-01') AND posted_at <= CONCAT((blogs_frames.scope_value + 1), '-03-31 23:59:59')
        END
*/
        $return[] = 'show_page_frame_post';
        $return[] = '/plugin/blogs/show';

        $return[] = true; // 新着情報の共通カテゴリ絞り込みに対応

        return $return;
    }

    /**
     *  検索用メソッド
     */
    public static function getSearchArgs($search_keyword, $page_ids = null)
    {
        $return[] = DB::table('blogs_posts')
                      ->select(
                          'blogs_posts.id              as post_id',
                          'frames.id                   as frame_id',
                          'frames.page_id              as page_id',
                          'pages.permanent_link        as permanent_link',
                          'blogs_posts.post_title      as post_title',
                          'blogs_posts.important       as important',
                          'blogs_posts.posted_at       as posted_at',
                          'blogs_posts.created_name    as posted_name',
                          'categories.classname        as classname',
                          'blogs_posts.categories_id   as categories_id',
                          'categories.category         as category',
                          DB::raw('"blogs" as plugin_name'),
                          DB::raw('CONCAT(IFNULL(blogs_posts.post_text, ""), IFNULL(blogs_posts.post_text2, "")) as body'),
                      )
                      ->join('blogs', 'blogs.id', '=', 'blogs_posts.blogs_id')
                      ->join('frames', 'frames.bucket_id', '=', 'blogs.bucket_id')
                      ->leftJoin('blogs_frames', function ($join) {
                          $join->on('blogs_frames.blogs_id', '=', 'blogs.id')
                          // frames.id がDB::Raw しなければ、バインドの値としてSQL が生成されて、"frames.id" というframes.id は存在せず、left join がレコードが取れなかった。
                          ->where('blogs_frames.frames_id', '=', DB::Raw("frames.id"));
                      })
                      ->leftJoin('categories', 'categories.id', '=', 'blogs_posts.categories_id')
                      ->join('pages', 'pages.id', '=', 'frames.page_id')
                      ->whereIn('pages.id', $page_ids)
                      ->where('status', StatusType::active)
                      ->where('posted_at', '<=', Carbon::now())
                      ->where(function ($plugin_query) use ($search_keyword) {
                          $plugin_query->where('blogs_posts.post_title', 'like', '%'.$search_keyword.'%')
                                       ->orWhere('blogs_posts.post_text', 'like', '%'.$search_keyword.'%')
                                       ->orWhere('blogs_posts.post_text2', 'like', '%'.$search_keyword.'%')
                                       ->orWhere('categories.category', 'like', '%'.$search_keyword.'%')
                                       ->orWhereRaw("EXISTS (SELECT * FROM blogs_posts_tags WHERE blogs_posts_id = blogs_posts.id AND blogs_posts_tags.tags LIKE ?)", '%'.$search_keyword.'%');
                      })
                      ->whereRaw('CASE
                                  WHEN blogs_frames.scope IS NULL
                                      THEN blogs_frames.scope IS NULL
                                  WHEN blogs_frames.scope = "year" AND blogs_frames.scope_value IS NOT NULL
                                      THEN posted_at >= CONCAT(blogs_frames.scope_value, "-01-01") AND posted_at <= CONCAT(blogs_frames.scope_value, "-12-31 23:59:59")
                                  WHEN blogs_frames.scope = "fiscal" AND blogs_frames.scope_value IS NOT NULL
                                      THEN posted_at >= CONCAT(blogs_frames.scope_value, "-04-01") AND posted_at <= CONCAT((blogs_frames.scope_value + 1), "-03-31 23:59:59")
                                  END')

                      // blogs_frames テーブルがない(null)場合は全て or blogs_frames で重要
                      ->where(function ($important_query) {
                          $important_query->whereNull('blogs_frames.important_view')
                                          ->orWhere('blogs_frames.important_view', '')
                                          ->orWhere('blogs_frames.important_view', 'top')
                                          ->orWhere(function ($important_query2) {
                                               $important_query2->where('blogs_frames.important_view', 'not_important')
                                                                ->whereNull('blogs_posts.important');
                                          })
                                          ->orWhere(function ($important_query3) {
                                               $important_query3->where('blogs_frames.important_view', 'important_only')
                                                                ->where('blogs_posts.important', 1);
                                          });
                      })

                      ->whereNull('blogs_posts.deleted_at');

        $return[] = 'show_page_frame_post';
        $return[] = '/plugin/blogs/show';

        return $return;
    }

    /* 画面アクション関数 */

    /**
     * データ初期表示関数
     * コアがページ表示の際に呼び出す関数
     *
     * @method_title 記事一覧
     * @method_desc ブログを表示します。
     * @method_detail 日付が新しいものから、表示されます。
     * @spec ブログを作成できること。
             ブログは用途ごとに作成でき、記事はWYSIWYG形式で記載できること。
             権限により投稿、承認が設定できること。
             投稿、承認、承認済みの各タイミングでメールによる通知の設定ができること。
     */
    public function index($request, $page_id, $frame_id)
    {
        // ブログ＆フレームデータ
        $blog_frame = $this->getBlogFrame($frame_id);
        if (empty($blog_frame)) {
            return;
        }

        // 件数
        $count = FrameConfig::getConfigValue($this->frame_configs, BlogFrameConfig::blog_view_count, 15);
        if ($count < 0) {
            $count = 0;
        }
        // 件数選ぶONならセッション、OFFなら初期の表示件数
        if ($blog_frame->use_view_count_spectator == 1) {
            $view_count = session("view_count_spectator_{$frame_id}", $count);
        } else {
            $view_count = $count;
        }

        if (empty($blog_frame->narrowing_down_type)) {
            // カテゴリの絞り込み機能を表示しない場合、カテゴリ検索しない(null)
            $categories_id = null;
        } else {
            // カテゴリの絞り込み機能ありなら、カテゴリ検索. sessionなしならカテゴリ検索しない(null)
            $categories_id = session('categories_id_'. $this->frame->id);
        }

        // 投稿者の絞り込み機能を表示しない場合、投稿者検索しない(null)
        $created_id = null;
        $created_users = collect();

        if ($blog_frame->narrowing_down_type_for_created_id == BlogNarrowingDownTypeForCreatedId::dropdown) {
            // 投稿者の絞り込み機能ありなら、投稿者検索. sessionなしなら投稿者検索しない(null)
            $created_id = session('created_id_'. $this->frame->id);

            // 投稿者絞込用リスト
            $tmp_blogs_posts = $this->getPosts($blog_frame, null, null, null, null, false);
            $created_ids = $tmp_blogs_posts->groupBy('created_id')->keys();
            $created_users = User::select('id', 'name')->whereIn('id', $created_ids)->get();
        }

        // 年月絞り込み
        $posted_month = null;
        $posted_months = collect();

        if ($blog_frame->narrowing_down_type_for_posted_month == BlogNarrowingDownTypeForPostedMonth::dropdown) {
            // 年月の絞り込み機能ありなら、年月検索. sessionなしなら年月検索しない(null)
            $posted_month = session('posted_month_'. $this->frame->id);

            // 年月絞込用リスト
            $posted_months = $this->getPostedMonths($blog_frame);
        }

        // ブログデータ一覧の取得
        $blogs_posts = $this->getPosts($blog_frame, $view_count, $categories_id, $created_id, $posted_month);

        // タグ：タグデータをポストデータに紐づけ
        $blogs_posts = BlogsPostsTags::stringTags($blogs_posts);

        // カテゴリ
        $blogs_categories = Categories::getInputCategories($this->frame->plugin_name, $blog_frame->blogs_id);

        // 表示テンプレートを呼び出す。
        return $this->view('blogs', [
            'blogs_posts'        => $blogs_posts,
            'blog_frame'         => $blog_frame,
            'blog_frame_setting' => BlogsFrames::where('frames_id', $frame_id)->firstOrNew([]),
            'blogs_categories'   => $blogs_categories,
            'created_users'      => $created_users,
            'posted_months'      => $posted_months,
            'has_narrowing_down' => $this->hasNarrowingDownFeatures($blog_frame),
            'count'              => $count,
        ]);
    }

    /**
     * 件数指定
     */
    public function indexCount($request, $page_id, $frame_id)
    {
        session(["view_count_spectator_{$frame_id}" => $request->input("view_count_spectator")]);

        // リダイレクト先を指定しないため、画面から渡されたredirect_pathに飛ぶ
    }

    /**
     * カテゴリ絞り込み
     */
    public function search($request, $page_id, $frame_id)
    {
        if ($request->has('categories_id')) {
            $categories_id = (int)$request->categories_id;
            if ($categories_id) {
                // 絞り込み条件あり
                session(['categories_id_'. $frame_id => $categories_id]);
            } else {
                // 絞り込み条件で空を選択
                session()->forget('categories_id_'. $frame_id);
            }
        }

        if ($request->has('created_id')) {
            $created_id = (int)$request->created_id;
            if ($created_id) {
                // 絞り込み条件あり
                session(['created_id_'. $frame_id => $created_id]);
            } else {
                // 絞り込み条件で空を選択
                session()->forget('created_id_'. $frame_id);
            }
        }

        if ($request->has('posted_month')) {
            $posted_month = $request->posted_month;
            if ($posted_month) {
                // 絞り込み条件あり
                session(['posted_month_'. $frame_id => $posted_month]);
            } else {
                // 絞り込み条件で空を選択
                session()->forget('posted_month_'. $frame_id);
            }
        }

        return $this->index($request, $page_id, $frame_id);
    }

    /**
     * 新規記事画面
     *
     * @method_title 記事登録
     * @method_desc 記事を登録できます。
     * @method_detail
     */
    public function create($request, $page_id, $frame_id, $blogs_posts_id = null)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // ブログ＆フレームデータ
        $blog_frame = $this->getBlogFrame($frame_id);

        // 空のデータ(画面で初期値設定で使用するため)
        $blogs_posts = new BlogsPosts();
        $blogs_posts->posted_at = date('Y-m-d H:i:00');

        // カテゴリ
        $blogs_categories = Categories::getInputCategories($this->frame->plugin_name, $blog_frame->blogs_id);

        // タグ
        $blogs_posts_tags = "";

        // 表示テンプレートを呼び出す。(blade でold を使用するため、withInput 使用)
        return $this->view('blogs_input', [
            'blog_frame'       => $blog_frame,
            'blogs_posts'      => $blogs_posts,
            'blogs_categories' => $blogs_categories,
            'blogs_posts_tags' => $blogs_posts_tags,
        ]);
    }

    /**
     *  詳細表示関数
     *
     * @method_title 記事詳細
     * @method_desc ブログの記事を表示します。
     * @method_detail 記事に対する一意なURLが必要な場合は記事詳細画面のURLを使ってください。
     */
    public function show($request, $page_id, $frame_id, $blogs_posts_id = null)
    {
        // Frame データ
        $blog_frame = $this->getBlogFrame($frame_id);

        // 記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
        $blogs_post = $this->getPost($blogs_posts_id);
        if (empty($blogs_post->id)) {
            return $this->viewError("403_inframe", null, 'showのユーザー権限に応じたPOST ID チェック');
        }

        // タグ取得
        // タグ：タグデータ取得
        $blogs_post_tags = new BlogsPostsTags();
        if ($blogs_post) {
            $blogs_post_tags = BlogsPostsTags::where('blogs_posts_id', $blogs_post->id)->get();
        }

        // ひとつ前、ひとつ後の記事
        $before_post = null;
        $after_post = null;
        if ($blogs_post) {
            // 1件前
            $before_post = BlogsPosts::
                whereIn('id', function ($query1) use ($blogs_post) {
                    // 権限の条件で絞って、contents_id でグループ化した最後のid（権限を加味した記事のID 一覧）
                    $query1->select(DB::raw('MAX(id) as id'))
                            ->from('blogs_posts')
                            ->where('blogs_id', $blogs_post->blogs_id)
                            ->where(function ($query2) {
                                $query2 = $this->appendAuthWhere($query2);
                            })
                            ->groupBy('contents_id');
                })
                // 同じ日付の記事があるので、(日付が小さい OR (日付が同じ＆contents_id が小さい)で1件目)
                // 一覧は 日付(desc), contents_id(desc) で表示するため
                ->where(function ($query3) use ($blogs_post) {
                    $query3->where('posted_at', '<', $blogs_post->posted_at)
                        ->orWhere(function ($query4) use ($blogs_post) {
                            $query4->where('posted_at', '=', $blogs_post->posted_at)
                                ->where('contents_id', '<', $blogs_post->contents_id);
                        });
                })
                // 表示設定を見て抽出範囲のwhereを追加する
                ->where(function ($query_setting) use ($blog_frame) {
                    $query_setting = $this->appendSettingWhere($query_setting, $blog_frame);
                })
                ->orderBy('posted_at', 'desc')
                ->orderBy('contents_id', 'desc')
                ->first();

            // 1件後
            $after_post = BlogsPosts::
                whereIn('id', function ($query1) use ($blogs_post) {
                    // 権限の条件で絞って、contents_id でグループ化した最後のid（権限を加味した記事のID 一覧）
                    $query1->select(DB::raw('MAX(id) as id'))
                        ->from('blogs_posts')
                        ->where('blogs_id', $blogs_post->blogs_id)
                        ->where(function ($query2) {
                            $query2 = $this->appendAuthWhere($query2);
                        })
                        ->groupBy('contents_id');
                })
                // 同じ日付の記事があるので、(日付が小さい OR (日付が同じ＆contents_id が大きい)で1件目)
                // 一覧は 日付(desc), contents_id(desc) で表示するため
                ->where(function ($query3) use ($blogs_post) {
                    $query3->where('posted_at', '>', $blogs_post->posted_at)
                        ->orWhere(function ($query4) use ($blogs_post) {
                            $query4->where('posted_at', '=', $blogs_post->posted_at)
                                ->where('contents_id', '>', $blogs_post->contents_id);
                        });
                })
                // 表示設定を見て抽出範囲のwhereを追加する
                ->where(function ($query_setting) use ($blog_frame) {
                    $query_setting = $this->appendSettingWhere($query_setting, $blog_frame);
                })
                ->orderBy('posted_at', 'asc')
                ->orderBy('contents_id', 'asc')
                ->first();
        }

        // 詳細画面を呼び出す。
        return $this->view('blogs_show', [
            'blog_frame'  => $blog_frame,
            'post'        => $blogs_post,
            'post_tags'   => $blogs_post_tags,
            'before_post' => $before_post,
            'after_post'  => $after_post,
        ]);
    }

    /**
     * 記事編集画面
     *
     * @method_title 記事編集
     * @method_desc ブログの記事を編集します。
     * @method_detail 記事の削除もこの画面から行います。
     */
    public function edit($request, $page_id, $frame_id, $blogs_posts_id = null, $is_copy = false)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // Frame データ
        $blog_frame = $this->getBlogFrame($frame_id);

        // 記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
        $blogs_post = $this->getPost($blogs_posts_id);
        if (empty($blogs_post->id)) {
            return $this->viewError("403_inframe", null, 'editのユーザー権限に応じたPOST ID チェック');
        }

        // 記事コピーの場合は、id消して新規登録画面へ & 投稿日時を今に変更
        if ($is_copy) {
            $blogs_post->id = null;
            $blogs_post->posted_at = date('Y-m-d H:i:00');
        }

        // カテゴリ
        $blogs_categories = Categories::getInputCategories($this->frame->plugin_name, $blog_frame->blogs_id);

        // タグ取得
        $blogs_posts_tags_array = BlogsPostsTags::where('blogs_posts_id', $blogs_post->id)->get();
        $blogs_posts_tags = "";
        foreach ($blogs_posts_tags_array as $blogs_posts_tags_item) {
            $blogs_posts_tags .= ',' . $blogs_posts_tags_item->tags;
        }
        $blogs_posts_tags = trim($blogs_posts_tags, ',');

        // 変更画面を呼び出す。(blade でold を使用するため、withInput 使用)
        return $this->view('blogs_input', [
            'blog_frame'       => $blog_frame,
            'blogs_posts'      => $blogs_post,
            'blogs_categories' => $blogs_categories,
            'blogs_posts_tags' => $blogs_posts_tags,
        ]);
    }

    /**
     *  ブログ記事登録処理
     */
    public function save($request, $page_id, $frame_id, $blogs_posts_id = null)
    {
        // 項目のエラーチェック
        $validator = $this->makeValidator($request);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            // return ( $this->create($request, $page_id, $frame_id, $blogs_posts_id, $validator->errors()) );
            return back()->withErrors($validator)->withInput();
        }

        // id があれば旧データを取得＆権限を加味して更新可能データかどうかのチェック
        $old_blogs_post = new BlogsPosts();
        if (!empty($blogs_posts_id)) {
            // 指定されたID のデータ
            $old_blogs_post = BlogsPosts::where('id', $blogs_posts_id)->first();

            // 記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
            $check_blogs_post = $this->getPost($blogs_posts_id);

            // 指定されたID と権限に応じたPOST のID が異なる場合は、キーを捏造したPOST と考えられるため、エラー
            if (empty($check_blogs_post->id) || $check_blogs_post->id != $old_blogs_post->id) {
                // Redirect時のエラー対応. リダイレクトせずエラー画面表示する。
                $request->merge(['return_mode' => 'asis']);
                return $this->viewError("403_inframe", null, 'saveのユーザー権限に応じたPOST ID チェック');
            }
        }

        // 新規オブジェクト生成
        $blogs_post = new BlogsPosts();

        // ブログ記事設定
        $blogs_post->blogs_id      = $request->blogs_id;
        $blogs_post->post_title    = $request->post_title;
        $blogs_post->categories_id = $request->categories_id;
        $blogs_post->important     = $request->important;
        $blogs_post->posted_at     = $request->posted_at . ':00';
        $blogs_post->post_text     = $this->clean($request->post_text);
        $blogs_post->post_text2    = $this->clean($request->post_text2);
        $blogs_post->read_more_flag = $request->read_more_flag ?? 0;
        $blogs_post->read_more_button = $request->read_more_button;
        $blogs_post->close_more_button = $request->close_more_button;

        // 承認の要否確認とステータス処理
        if ($this->isApproval()) {
            $blogs_post->status = StatusType::approval_pending;
        } else {
            $blogs_post->status = StatusType::active;
        }

        // 新規
        if (empty($blogs_posts_id)) {
            // 登録ユーザ
            $blogs_post->created_id  = Auth::user()->id;

            // status = 0(公開) の場合、現在日付を入れる。
            if ($blogs_post->status === StatusType::active) {
                $blogs_post->first_committed_at = date('Y-m-d H:i:s');
            }

            // データ保存
            $blogs_post->save();

            // 新規登録の場合、contents_id を最初のレコードのid と同じにする。
            BlogsPosts::where('id', $blogs_post->id)->update(['contents_id' => $blogs_post->id]);
        } else {
            // 更新
            // 変更処理の場合、contents_id を旧レコードのcontents_id と同じにする。
            $blogs_post->contents_id = $old_blogs_post->contents_id;

            // 登録ユーザ
            $blogs_post->created_id   = $old_blogs_post->created_id;
            $blogs_post->created_name = $old_blogs_post->created_name;
            $blogs_post->created_at   = $old_blogs_post->created_at;

            // 初回確定日時
            $blogs_post->first_committed_at = $old_blogs_post->first_committed_at;
            // status = 0(公開) の場合、現在日付を入れる。
            if (empty($blogs_post->first_committed_at) && $blogs_post->status === StatusType::active) {
                $blogs_post->first_committed_at = date('Y-m-d H:i:s');
            }

            // 旧レコードのstatus 更新(Activeなもの(status:0)は、status:9 に更新。他はそのまま。)ただし、承認待ちレコード作成時は対象外
            if ($blogs_post->status != 2) {
                BlogsPosts::where('contents_id', $old_blogs_post->contents_id)->where('status', 0)->update(['status' => 9]);
            }

            // データ保存
            $blogs_post->save();
        }

        // タグの保存
        $this->saveTag($request, $blogs_post);

        // メール送信
        $this->sendPostNotice($blogs_post, $old_blogs_post, 'show', $this->getOverwriteNoticeEmbeddedTags($blogs_post));

        // 登録後はリダイレクトして表示用の初期処理を呼ぶ。
        // return $this->index($request, $page_id, $frame_id);
        return collect(['redirect_path' => url($this->page->permanent_link)]);
    }

    /**
     * プラグイン独自の埋め込みタグ
     */
    private function getOverwriteNoticeEmbeddedTags(BlogsPosts $blogs_post): array
    {
        $category = Categories::firstOrNew(['id' => $blogs_post->categories_id]);

        // プラグイン独自の埋め込みタグ
        $overwrite_notice_embedded_tags = [
            NoticeEmbeddedTag::title         => $blogs_post->post_title,
            NoticeEmbeddedTag::body          => BucketsMail::stripTagsWysiwyg($blogs_post->post_text),
            BlogNoticeEmbeddedTag::body2     => BucketsMail::stripTagsWysiwyg($blogs_post->post_text2),
            BlogNoticeEmbeddedTag::posted_at => $blogs_post->posted_at,
            BlogNoticeEmbeddedTag::important => $blogs_post->important ? '重要記事' : '',
            BlogNoticeEmbeddedTag::tag       => BlogsPostsTags::where('blogs_posts_id', $blogs_post->id)->pluck('tags')->implode(','),
            BlogNoticeEmbeddedTag::category  => $category->category,
        ];
        return $overwrite_notice_embedded_tags;
    }

    /**
    * データ一時保存関数
    */
    public function temporarysave($request, $page_id = null, $frame_id = null, $id = null)
    {
        // 項目のエラーチェック
        $validator = $this->makeValidator($request);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 新規オブジェクト生成
        if (empty($id)) {
            $blogs_post = new BlogsPosts();

            // 登録ユーザ
            $blogs_post->created_id  = Auth::user()->id;
        } else {
            $blogs_post = BlogsPosts::find($id)->replicate();

            // チェック用に記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
            $check_blogs_post = $this->getPost($id);

            // 指定されたID と権限に応じたPOST のID が異なる場合は、キーを捏造したPOST と考えられるため、エラー
            if (empty($check_blogs_post->id) || $check_blogs_post->id != $id) {
                return $this->viewError("403_inframe", null, 'temporarysaveのユーザー権限に応じたPOST ID チェック');
            }
        }

        // ブログ記事設定
        $blogs_post->status = StatusType::temporary;
        $blogs_post->blogs_id   = $request->blogs_id;
        $blogs_post->post_title = $request->post_title;
        $blogs_post->categories_id = $request->categories_id;
        $blogs_post->important  = $request->important;
        $blogs_post->posted_at  = $request->posted_at . ':00';
        $blogs_post->post_text  = $this->clean($request->post_text);
        $blogs_post->post_text2 = $this->clean($request->post_text2);
        $blogs_post->read_more_flag = $request->read_more_flag ?? 0;
        $blogs_post->read_more_button = $request->read_more_button;
        $blogs_post->close_more_button = $request->close_more_button;

        $blogs_post->save();

        if (empty($id)) {
            // 新規登録の場合、contents_id を最初のレコードのid と同じにする。
            BlogsPosts::where('id', $blogs_post->id)->update(['contents_id' => $blogs_post->id]);
        }

        // タグの保存
        $this->saveTag($request, $blogs_post);

        // 登録後は表示用の初期処理を呼ぶ。
        return collect(['redirect_path' => url($this->page->permanent_link)]);
    }

    /**
     *  削除処理
     */
    public function delete($request, $page_id, $frame_id, $blogs_posts_id)
    {
        // id がある場合、データを削除
        if ($blogs_posts_id) {
            // チェック用に記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
            $check_blogs_post = $this->getPost($blogs_posts_id);
            if (empty($check_blogs_post->id)) {
                return $this->viewError("403_inframe", null, 'deleteのユーザー権限に応じたPOST ID チェック');
            }

            // 同じcontents_id のデータを削除するため、一旦、対象データを取得
            $post = BlogsPosts::where('id', $blogs_posts_id)->first();
            if (empty($post)) {
                return $this->viewError("403_inframe", null, 'BlogsPosts ID でデータなし');
            }

            $delete_comment  = "以下、削除されたデータのタイトルです。\n";
            $delete_comment .= "「" . $post->post_title . "」を削除しました。";

            // 削除ユーザ、削除日を設定する。（複数レコード更新のため、自動的には入らない）
            BlogsPosts::where('contents_id', $post->contents_id)->update(['deleted_id' => Auth::user()->id, 'deleted_name' => Auth::user()->name]);

            // データを削除する。
            BlogsPosts::where('contents_id', $post->contents_id)->delete();

            // メール送信
            $this->sendDeleteNotice($post, 'show', $delete_comment, $this->getOverwriteNoticeEmbeddedTags($post));
        }
        // 削除後は表示用の初期処理を呼ぶ。
        // return $this->index($request, $page_id, $frame_id);
    }

    /**
     * 承認
     */
    public function approval($request, $page_id = null, $frame_id = null, $id = null)
    {
        // 新規オブジェクト生成
        $blogs_post = BlogsPosts::find($id)->replicate();

        // チェック用に記事取得（指定されたPOST ID そのままではなく、権限に応じたPOST を取得する。）
        $check_blogs_post = $this->getPost($id);

        // 承認済みの判定のために、保存する前にpost を退避しておく。
        $before_post = clone $check_blogs_post;

        // 指定されたID と権限に応じたPOST のID が異なる場合は、キーを捏造したPOST と考えられるため、エラー
        if (empty($check_blogs_post->id) || $check_blogs_post->id != $id) {
            return $this->viewError("403_inframe", null, 'approvalのユーザー権限に応じたPOST ID チェック');
        }

        // 旧レコードのstatus 更新(Activeなもの(status:0)は、status:9 に更新。他はそのまま。)
        BlogsPosts::where('contents_id', $blogs_post->contents_id)->where('status', 0)->update(['status' => 9]);

        // ブログ記事設定
        $blogs_post->status = StatusType::active;
        // status = 0 (公開) の場合、現在日付を入れる。
        if (empty($blogs_post->first_committed_at)) {
            $blogs_post->first_committed_at = date('Y-m-d H:i:s');
        }
        $blogs_post->save();

        // タグもコピー
        $this->copyTag($check_blogs_post, $blogs_post);

        // メール送信
        $this->sendPostNotice($blogs_post, $before_post, 'show', $this->getOverwriteNoticeEmbeddedTags($blogs_post));

        // 登録後は表示用の初期処理を呼ぶ。
        // return $this->index($request, $page_id, $frame_id);
    }

    /**
     * コピーして登録画面へ
     */
    public function copy($request, $page_id = null, $frame_id = null, $id = null)
    {
        $is_copy = true;
        return $this->edit($request, $page_id, $frame_id, $id, $is_copy);
    }

    /**
     * データ選択表示関数
     *
     * @method_title 選択
     * @method_desc このフレームに表示するブログを選択します。
     * @method_detail
     */
    public function listBuckets($request, $page_id, $frame_id, $id = null)
    {
        $keyword = trim((string)$request->keyword);

        // Frame データ
        $blog_frame = Frame::select('frames.*', 'blogs.id as blogs_id')
            ->leftJoin('blogs', 'blogs.bucket_id', '=', 'frames.bucket_id')
            ->where('frames.id', $frame_id)->first();

        // データ取得（1ページの表示件数指定）
        $blogs = Blogs::
            select(
                'blogs.id',
                'blogs.bucket_id',
                'blogs.created_at',
                'blogs.blog_name',
                DB::raw('count(blogs_posts.blogs_id) as entry_count')
            )
            ->leftJoin('blogs_posts', function ($leftJoin) {
                // 履歴あり & 論理削除対応
                $leftJoin->on('blogs.id', '=', 'blogs_posts.blogs_id')
                        ->where('blogs_posts.status', StatusType::active)
                        ->whereNull('blogs_posts.deleted_at');
            })
            ->leftJoin('frames', function ($leftJoin) use ($frame_id) {
                $leftJoin->on('blogs.bucket_id', '=', 'frames.bucket_id')
                    ->where('frames.id', $frame_id);
            });

        if ($keyword !== '') {
            $blogs->where('blogs.blog_name', 'like', '%' . $keyword . '%');
        }

        $blogs = $blogs
            ->groupBy(
                'blogs.id',
                'blogs.bucket_id',
                'blogs.created_at',
                'blogs.blog_name',
                'blogs_posts.blogs_id'
            )
            ->orderBy('frames.bucket_id', 'desc')
            ->orderBy('blogs.created_at', 'desc')
            ->paginate(10, ["*"], "frame_{$frame_id}_page");

        // 表示テンプレートを呼び出す。
        return $this->view('blogs_list_buckets', [
            'blog_frame' => $blog_frame,
            'blogs'      => $blogs,
            'keyword'    => $keyword,
        ]);
    }

    /**
     * ブログ新規作成画面
     *
     * @method_title 作成
     * @method_desc ブログを新しく作成します。
     * @method_detail ブログ名などの設定値を入力してブログを作成できます。
     */
    public function createBuckets($request, $page_id, $frame_id, $blogs_id = null, $create_flag = false, $message = null)
    {
        // 新規作成フラグを付けてブログ設定変更画面を呼ぶ
        $create_flag = true;
        return $this->editBuckets($request, $page_id, $frame_id, $blogs_id, $create_flag, $message);
    }

    /**
     * ブログ設定変更画面の表示
     */
    public function editBuckets($request, $page_id, $frame_id, $blogs_id = null, $create_flag = false, $message = null)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // ブログ＆フレームデータ
        $blog_frame = $this->getBlogFrame($frame_id);

        // ブログデータ
        $blog = new Blogs();

        // blogs_id が渡ってくればblogs_id が対象
        if (!empty($blogs_id)) {
            $blog = Blogs::where('id', $blogs_id)->first();
        } elseif (!empty($blog_frame->bucket_id) && $create_flag == false) {
            // Frame のbucket_id があれば、bucket_id からブログデータ取得、なければ、新規作成か選択へ誘導
            $blog = Blogs::where('bucket_id', $blog_frame->bucket_id)->first();
        }

        // 表示テンプレートを呼び出す。
        return $this->view('blogs_edit_blog', [
            'blog_frame'  => $blog_frame,
            'blog'        => $blog,
            'create_flag' => $create_flag,
            'message'     => $message,
        ]);
    }

    /**
     * ブログ登録処理
     */
    public function saveBuckets($request, $page_id, $frame_id, $blogs_id = null)
    {
        // デフォルトでチェック
        $validator_values['blog_name'] = ['required'];
        $validator_values['rss_count'] = ['required', 'numeric'];

        $validator_attributes['blog_name'] = 'ブログ名';
        $validator_attributes['rss_count'] = 'RSS件数';

        // 項目のエラーチェック
        $validator = Validator::make($request->all(), $validator_values);
        $validator->setAttributeNames($validator_attributes);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // 画面から渡ってくるblogs_id が空ならバケツとブログを新規登録
        if (empty($request->blogs_id)) {
            // バケツの登録
            $bucket = Buckets::createWithDefaultPostRoles([
                'bucket_name' => $request->blog_name,
                'plugin_name' => 'blogs'
            ]);

            // ブログデータ新規オブジェクト
            $blogs = new Blogs();
            $blogs->bucket_id = $bucket->id;

            // Frame のBuckets を見て、Buckets が設定されていなければ、作成したものに紐づける。
            // Frame にBuckets が設定されていない ＞ 新規のフレーム＆ブログ作成
            // Frame にBuckets が設定されている ＞ 既存のフレーム＆ブログ更新
            // （表示ブログ選択から遷移してきて、内容だけ更新して、フレームに紐づけないケースもあるため）
            $frame = Frame::where('id', $frame_id)->first();
            if (empty($frame->bucket_id)) {
                // FrameのバケツIDの更新
                $frame = Frame::where('id', $frame_id)->update(['bucket_id' => $bucket->id]);
            }

            $request->flash_message = 'ブログ設定を追加しました。';

        } else {
            // blogs_id があれば、ブログを更新
            // ブログデータ取得
            $blogs = Blogs::where('id', $request->blogs_id)->first();

            $bucket = Buckets::where('id', $blogs->bucket_id)
                ->update(['bucket_name' => $request->blog_name, 'plugin_name' => 'blogs']);

            $request->flash_message = 'ブログ設定を変更しました。';
        }

        // ブログ設定
        $blogs->blog_name     = $request->blog_name;
        $blogs->rss           = $request->rss;
        $blogs->rss_count     = $request->rss_count;
        $blogs->use_like      = $request->use_like;
        $blogs->like_button_name = $request->like_button_name;
        $blogs->use_view_count_spectator = $request->use_view_count_spectator;
        $blogs->narrowing_down_type = $request->narrowing_down_type;
        $blogs->narrowing_down_type_for_created_id = $request->narrowing_down_type_for_created_id;
        $blogs->narrowing_down_type_for_posted_month = $request->narrowing_down_type_for_posted_month;
        //$blogs->approval_flag = $request->approval_flag;

        // データ保存
        $blogs->save();

        return collect(['redirect_path' => url('/') . '/plugin/blogs/editBuckets/' . $page_id . '/' . $frame_id . '/' . $blogs->id . '#frame-' . $frame_id]);
    }

    /**
     *  削除処理
     */
    public function destroyBuckets($request, $page_id, $frame_id, $blogs_id)
    {
        // blogs_id がある場合、データを削除
        if ($blogs_id) {
            // deleted_id, deleted_nameを自動セットするため、複数件削除する時はdestroy()を利用する。
            // see) https://readouble.com/laravel/5.5/ja/collections.html#method-pluck
            //
            // BlogsPosts::where('blogs_id', $blogs_id)->delete();
            $blogs_posts_ids = BlogsPosts::where('blogs_id', $blogs_id)->pluck('id');
            $blogs_posts_tags_ids = BlogsPostsTags::whereIn('blogs_posts_id', $blogs_posts_ids)->pluck('id');

            // タグ削除
            BlogsPostsTags::destroy($blogs_posts_tags_ids);

            // 記事データを削除する。
            BlogsPosts::destroy($blogs_posts_ids);

            // カテゴリ削除
            Categories::destroyBucketsCategories($this->frame->plugin_name, $blogs_id);

// Frame に紐づくBlog を削除した場合のみ、Frame の更新。（Frame に紐づかないBlog の削除もあるので、その場合はFrame は更新しない。）
// 実装は後で。

            // change: backets, buckets_rolesは $frame->bucket_id で消さない。選択したblogのbucket_idで消す
            $blogs = Blogs::find($blogs_id);
            // // バケツIDの取得のためにFrame を取得(Frame を更新する前に取得しておく)
            // $frame = Frame::where('id', $frame_id)->first();

            // FrameのバケツIDの更新. このバケツを表示している全ページのフレームのバケツIDを消す（もし、このフレームでこのバケツを表示していたとしても、$blogs->bucket_idで消えるため問題なし）
            // Frame::where('bucket_id', $frame->bucket_id)->update(['bucket_id' => null]);
            Frame::where('bucket_id', $blogs->bucket_id)->update(['bucket_id' => null]);

            // blogs_frames. バケツ削除時に表示設定は消さない. 今後フレーム削除時にプラグイン側で追加処理ができるようになったら削除する

            // 権限設定消す buckets_roles（消す。バケツに紐づき）
            $buckets_roles_ids = BucketsRoles::where('buckets_id', $blogs->bucket_id)->pluck('id');
            // dd($buckets_roles_ids, $frame->bucket_id);
            BucketsRoles::destroy($buckets_roles_ids);

            // backetsの削除
            // Buckets::where('id', $frame->bucket_id)->delete();
            Buckets::destroy($blogs->bucket_id);

            // ブログ設定を削除する。
            Blogs::destroy($blogs_id);
        }
        // 削除処理はredirect 付のルートで呼ばれて、処理後はページの再表示が行われるため、ここでは何もしない。
    }

    /**
     * データ紐づけ変更関数
     */
    public function changeBuckets($request, $page_id = null, $frame_id = null, $id = null)
    {
        // FrameのバケツIDの更新
        Frame::where('id', $frame_id)
               ->update(['bucket_id' => $request->select_bucket]);

        // 表示ブログ選択画面を呼ぶ. リダイレクトで遷移するため、ここでは何もしない
        // return $this->listBuckets($request, $page_id, $frame_id, $id);
    }

    /**
     * カテゴリ表示関数
     *
     * @method_title カテゴリ
     * @method_desc ブログで使用するカテゴリを設定します。
     * @method_detail 共通カテゴリの選択、もしくはブログ独自のカテゴリを登録します。
     */
    public function listCategories($request, $page_id, $frame_id, $id = null)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // ブログ
        $blog_frame = $this->getBlogFrame($frame_id);

        // 共通カテゴリ
        $general_categories = Categories::getGeneralCategories($this->frame->plugin_name, $blog_frame->blogs_id);

        // 個別カテゴリ（プラグイン）
        $plugin_categories = Categories::getPluginCategories($this->frame->plugin_name, $blog_frame->blogs_id);

        // 表示テンプレートを呼び出す。
        return $this->view('blogs_list_categories', [
            'general_categories' => $general_categories,
            'plugin_categories' => $plugin_categories,
            'blog_frame' => $blog_frame,
        ]);
    }

    /**
     *  カテゴリ登録処理
     */
    public function saveCategories($request, $page_id, $frame_id, $id = null)
    {
        /* エラーチェック
        ------------------------------------ */

        $validator = Categories::validatePluginCategories($request);

        if ($validator->fails()) {
            // return $this->listCategories($request, $page_id, $frame_id, $id, $validator->errors());
            return redirect()->back()->withErrors($validator)->withInput();
        }

        /* カテゴリ追加
        ------------------------------------ */

        // ブログ
        $blog_frame = $this->getBlogFrame($frame_id);

        Categories::savePluginCategories($request, $this->frame->plugin_name, $blog_frame->blogs_id);

        // このメソッドはredirect 付のルートで呼ばれて、処理後はページの再表示が行われるため、ここではフラッシュメッセージのみセットする。
        session()->flash('flash_message_for_frame' . $frame_id, '変更しました。');
    }

    /**
     *  カテゴリ削除処理
     */
    public function deleteCategories($request, $page_id, $frame_id, $id = null)
    {
        $category_name = Categories::deletePluginCategoryWithName($this->frame->plugin_name, $id);

        // このメソッドはredirect 付のルートで呼ばれて、処理後はページの再表示が行われるため、ここではフラッシュメッセージのみセットする。
        if ($category_name === null) {
            session()->flash('flash_message_for_frame' . $frame_id, 'カテゴリが見つかりませんでした。');
            return;
        }
        session()->flash('flash_message_for_frame' . $frame_id, '【 '. e($category_name) .' 】を削除しました。');
    }

    /**
     *  RSS配信
     */
    public function rss($request, $page_id, $frame_id, $id = null)
    {
        // ブログ＆フレームデータ
        $blog_frame = $this->getBlogFrame($frame_id);
        if (empty($blog_frame)) {
            return;
        }

        // サイト名
        $base_site_name = Configs::where('name', 'base_site_name')->first();

        // URL
        $url = url("/redirect/plugin/blogs/rss/" . $page_id . "/" . $frame_id);

        // HTTPヘッダー出力
        header('Content-Type: text/xml; charset=UTF-8');

        echo <<<EOD
<rss xmlns:content="http://purl.org/rss/1.0/modules/content/" version="2.0">
<channel>
<title>[{$base_site_name->value}]{$blog_frame->blog_name}</title>
<description></description>
<link>
{$url}
</link>
EOD;

        $blogs_posts = $this->getPosts($blog_frame, $blog_frame->rss_count);
        foreach ($blogs_posts as $blogs_post) {
            $title = StringUtils::xmlspecialchars($blogs_post->post_title);
            $link = url("/plugin/blogs/show/" . $page_id . "/" . $frame_id . "/" . $blogs_post->id);
            if (mb_strlen(strip_tags($blogs_post->post_text)) > 100) {
                $description = mb_substr(strip_tags($blogs_post->post_text), 0, 100) . "...";
                $replaceTarget = array('<br>', '&nbsp;', '&emsp;', '&ensp;');
                $description = str_replace($replaceTarget, '', $description);
            } else {
                $description = strip_tags($blogs_post->post_text);
                $replaceTarget = array('<br>', '&nbsp;', '&emsp;', '&ensp;');
                $description = str_replace($replaceTarget, '', $description);
            }
            $description = StringUtils::xmlspecialchars(strip_tags(html_entity_decode($description)));
            $pub_date = date(DATE_RSS, strtotime($blogs_post->posted_at));
            $content = StringUtils::xmlspecialchars(strip_tags(html_entity_decode($blogs_post->post_text)));
            echo <<<EOD

<item>
<title>{$title}</title>
<link>{$link}</link>
<description>{$description}</description>
<pubDate>{$pub_date}</pubDate>
<content:encoded>{$content}</content:encoded>
</item>
EOD;
        }

/*
<title>{$title}</title>
<link>{$link}</link>
<description>{$description}</description>
<pubDate>{$pub_date}</pubDate>
<content:encoded>{$content}</content:encoded>
*/
//echo $rss_text;

        echo <<<EOD
</channel>
</rss>
EOD;

        exit;
    }

    /**
     *  Blogフレーム設定表示画面
     *
     * @method_title 表示設定
     * @method_desc フレーム毎の表示方法を設定します。
     * @method_detail
     */
    public function settingBlogFrame($request, $page_id, $frame_id)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // Blog設定取得
        $blog_frame = $this->getBlogFrame($frame_id);
        if (empty($blog_frame)) {
            return;
        }

        // Blogフレーム設定
        $blog_frame_setting = BlogsFrames::where('frames_id', $frame_id)->first();
        if (empty($blog_frame_setting)) {
            $blog_frame_setting = new BlogsFrames();
        }

        // Blogフレーム設定画面を呼び出す。
        return $this->view('blogs_setting_frame', [
            'blog_frame'         => $blog_frame,
            'blog_frame_setting' => $blog_frame_setting,
        ]);
    }

    /**
     *  Blogフレーム設定保存処理
     */
    public function saveBlogFrame($request, $page_id, $frame_id)
    {
        // Blog設定取得
        $blog_frame = $this->getBlogFrame($frame_id);

        // 項目のエラーチェック
        $validator_values['scope_value'] = ['nullable', 'digits:4'];
        $validator_values[BlogFrameConfig::blog_view_count] = ['required', 'numeric', 'min:1', 'max:100'];
        $validator_values[BlogFrameConfig::blog_display_posted_time] = ['required', Rule::in(ShowType::getMemberKeys())];
        $validator_values[BlogFrameConfig::blog_posted_at_format] = ['required', Rule::in(BlogPostedAtFormat::getMemberKeys())];
        if ($request->scope == BlogFrameScope::year || $request->scope == BlogFrameScope::fiscal) {
            $validator_values['scope_value'][] = ['required'];
        }
        $validator_attributes['scope_value'] = '指定年';
        $validator_attributes[BlogFrameConfig::blog_view_count] = BlogFrameConfig::getDescription('blog_view_count');
        $validator_attributes[BlogFrameConfig::blog_display_posted_time] = BlogFrameConfig::getDescription(BlogFrameConfig::blog_display_posted_time);
        $validator_attributes[BlogFrameConfig::blog_posted_at_format] = BlogFrameConfig::getDescription(BlogFrameConfig::blog_posted_at_format);

        $validator = Validator::make($request->all(), $validator_values);
        $validator->setAttributeNames($validator_attributes);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            // Session::flash('flash_errors', $validator->errors());
            // return $this->settingBlogFrame($request, $page_id, $frame_id);
            return back()->withErrors($validator)->withInput();
        }

        // プラグインのフレームやBlogのID が設定されていない場合は空振りさせる。
        if (empty($blog_frame) || empty($blog_frame->blogs_id)) {
            return;
        }

        BlogsFrames::updateOrCreate(
            ['frames_id' => $frame_id],
            ['blogs_id' => $blog_frame->blogs_id, 'frames_id' => $frame_id, 'scope' => $request->scope, 'scope_value' => $request->scope_value, 'important_view' => $request->important_view ]
        );

        // フレーム設定保存
        $this->saveFrameConfigs($request, $frame_id);
        // 更新したので、frame_configsを設定しなおす
        $this->refreshFrameConfigs();

        // redirect_pathで遷移するため、ここでは何もしない
        // return $this->settingBlogFrame($request, $page_id, $frame_id);
    }

    /**
     * フレーム設定を保存する。
     *
     * @param Illuminate\Http\Request $request リクエスト
     * @param int $frame_id フレームID
     */
    private function saveFrameConfigs($request, $frame_id)
    {
        $configs = BlogFrameConfig::getMemberKeys();
        foreach ($configs as $key => $value) {

            if (!$request->$value == '0' && empty($request->$value)) {
                return;
            }

            FrameConfig::updateOrCreate(
                ['frame_id' => $frame_id, 'name' => $value],
                ['value' => $request->$value]
            );
        }
    }

    /**
     * いいねをJSON形式で返す
     */
    public function saveLikeJson($request, $page_id, $frame_id, $id = null)
    {
        $blog_frame = $this->getBlogFrame($frame_id);
        if (empty($blog_frame)) {
            return;
        }

        $count = Like::saveLike($this->frame->plugin_name, $blog_frame->blogs_id, $id);
        return $count;
    }

    /**
     * ダウンロードできるか（ファイルダウンロード処理から呼ばれる）
     *
     * @param \Illuminate\Http\Request $request リクエスト
     * @param Uploads $upload アップロードファイル
     * @return array
     * @see \App\Http\Controllers\Core\UploadController::callCheckMethod()
     */
    public static function canDownload($request, Uploads $upload): array
    {
        return self::canDownloadByPostReference($upload, [
            'posts_table'   => 'blogs_posts',
            'bucket_table'  => 'blogs',
            'bucket_fk'     => 'blogs_id',
            'body_columns'  => ['post_text', 'post_text2'],
            'has_posted_at' => true,
        ]);
    }
}
