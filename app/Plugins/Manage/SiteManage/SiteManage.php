<?php

namespace App\Plugins\Manage\SiteManage;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

use App\Models\Core\ApiSecret;
use App\Models\Core\Configs;
use App\Utilities\Request\BotDetector;
use App\Models\Core\ConfigsLoginPermits;
use App\Models\Core\Plugins;
use App\Models\Core\SiteTemplateApplication;
use App\Models\Core\UsersColumnsSet;
use App\Models\User\Counters\Counter;
use App\Models\Common\Categories;
use App\Models\Common\Group;
use App\Models\Common\Holiday;
use App\Models\Common\Page;
use App\Models\Common\PageRole;
use App\Rules\CustomValiUniqueClassname;
use App\Plugins\Manage\ManagePluginBase;
use App\Plugins\Manage\SiteManage\CCPDF;
use App\Enums\BaseLoginRedirectPage;
use App\Enums\StatusType;
use App\Enums\SmartphoneMenuTemplateType;
use App\Utilities\File\FileUtils;
use App\Services\Counters\CounterAccessStatistics;
use App\Services\SiteTemplates\SiteTemplateService;
use App\Services\SiteTemplates\SiteTemplatePreflight;
use InvalidArgumentException;
use Throwable;

/* 移行データ用 */
use App\Models\User\Contents\Contents;
use App\Models\User\Blogs\Blogs;
use App\Models\User\Databases\Databases;
use App\User;
use App\Models\Core\UsersRoles;

use App\Models\Migration\MigrationMapping;
use App\Models\Migration\Nc2\Nc2AbbreviateUrl;
use App\Models\Migration\Nc2\Nc2Announcement;
use App\Models\Migration\Nc2\Nc2Assignment;
use App\Models\Migration\Nc2\Nc2Bbs;
use App\Models\Migration\Nc2\Nc2BbsBlock;
use App\Models\Migration\Nc2\Nc2BbsPost;
use App\Models\Migration\Nc2\Nc2BbsPostBody;
use App\Models\Migration\Nc2\Nc2Block;
use App\Models\Migration\Nc2\Nc2CabinetBlock;
use App\Models\Migration\Nc2\Nc2CabinetFile;
use App\Models\Migration\Nc2\Nc2CabinetManage;
use App\Models\Migration\Nc2\Nc2CalendarBlock;
use App\Models\Migration\Nc2\Nc2CalendarManage;
use App\Models\Migration\Nc2\Nc2CalendarPlan;
use App\Models\Migration\Nc2\Nc2CalendarPlanDetails;
use App\Models\Migration\Nc2\Nc2CalendarSelectRoom;
use App\Models\Migration\Nc2\Nc2Circular;
use App\Models\Migration\Nc2\Nc2Config;
use App\Models\Migration\Nc2\Nc2Counter;
use App\Models\Migration\Nc2\Nc2Faq;
use App\Models\Migration\Nc2\Nc2FaqBlock;
use App\Models\Migration\Nc2\Nc2FaqCategory;
use App\Models\Migration\Nc2\Nc2FaqQuestion;
use App\Models\Migration\Nc2\Nc2Item;
use App\Models\Migration\Nc2\Nc2Journal;
use App\Models\Migration\Nc2\Nc2JournalBlock;
use App\Models\Migration\Nc2\Nc2JournalCategory;
use App\Models\Migration\Nc2\Nc2JournalPost;
use App\Models\Migration\Nc2\Nc2Linklist;
use App\Models\Migration\Nc2\Nc2LinklistBlock;
use App\Models\Migration\Nc2\Nc2LinklistLink;
use App\Models\Migration\Nc2\Nc2LinklistCategory;
use App\Models\Migration\Nc2\Nc2MenuDetail;
use App\Models\Migration\Nc2\Nc2Modules;
use App\Models\Migration\Nc2\Nc2Multidatabase;
use App\Models\Migration\Nc2\Nc2MultidatabaseBlock;
use App\Models\Migration\Nc2\Nc2MultidatabaseContent;
use App\Models\Migration\Nc2\Nc2MultidatabaseMetadata;
use App\Models\Migration\Nc2\Nc2MultidatabaseMetadataContent;
use App\Models\Migration\Nc2\Nc2Page;
use App\Models\Migration\Nc2\Nc2PageUserLink;
use App\Models\Migration\Nc2\Nc2Photoalbum;
use App\Models\Migration\Nc2\Nc2PhotoalbumAlbum;
use App\Models\Migration\Nc2\Nc2PhotoalbumBlock;
use App\Models\Migration\Nc2\Nc2PhotoalbumPhoto;
use App\Models\Migration\Nc2\Nc2Questionnaire;
use App\Models\Migration\Nc2\Nc2Quiz;
use App\Models\Migration\Nc2\Nc2Registration;
use App\Models\Migration\Nc2\Nc2RegistrationBlock;
use App\Models\Migration\Nc2\Nc2RegistrationData;
use App\Models\Migration\Nc2\Nc2RegistrationItem;
use App\Models\Migration\Nc2\Nc2RegistrationItemData;
use App\Models\Migration\Nc2\Nc2ReservationBlock;
use App\Models\Migration\Nc2\Nc2ReservationCategory;
use App\Models\Migration\Nc2\Nc2ReservationLocation;
use App\Models\Migration\Nc2\Nc2ReservationLocationDetail;
use App\Models\Migration\Nc2\Nc2ReservationLocationRoom;
use App\Models\Migration\Nc2\Nc2ReservationReserve;
use App\Models\Migration\Nc2\Nc2ReservationReserveDetail;
use App\Models\Migration\Nc2\Nc2ReservationTimeframe;
use App\Models\Migration\Nc2\Nc2Todo;
use App\Models\Migration\Nc2\Nc2Upload;
use App\Models\Migration\Nc2\Nc2User;
use App\Models\Migration\Nc2\Nc2WhatsnewBlock;
use App\Models\Migration\Nc2\Nc2Slides;
use App\Models\Migration\Nc2\Nc2SlidesUrl;
use App\Models\Migration\Nc2\Nc2Simplemovie;

use App\Models\Migration\Nc3\Nc3VideoFrameSetting;
use App\Models\Migration\Nc3\Nc3AccessCounter;
use App\Models\Migration\Nc3\Nc3AccessCounterFrameSetting;
use App\Models\Migration\Nc3\Nc3Announcement;
use App\Models\Migration\Nc3\Nc3AuthorizationKey;
use App\Models\Migration\Nc3\Nc3Bbs;
use App\Models\Migration\Nc3\Nc3BbsArticle;
use App\Models\Migration\Nc3\Nc3BbsFrameSetting;
use App\Models\Migration\Nc3\Nc3Block;
use App\Models\Migration\Nc3\Nc3BlockRolePermission;
use App\Models\Migration\Nc3\Nc3BlockSetting;
use App\Models\Migration\Nc3\Nc3Blog;
use App\Models\Migration\Nc3\Nc3BlogEntry;
use App\Models\Migration\Nc3\Nc3BlogFrameSetting;
use App\Models\Migration\Nc3\Nc3Box;
use App\Models\Migration\Nc3\Nc3Cabinet;
use App\Models\Migration\Nc3\Nc3CabinetFile;
use App\Models\Migration\Nc3\Nc3Calendar;
use App\Models\Migration\Nc3\Nc3CalendarEvent;
use App\Models\Migration\Nc3\Nc3CalendarFrameSetting;
use App\Models\Migration\Nc3\Nc3Category;
use App\Models\Migration\Nc3\Nc3Faq;
use App\Models\Migration\Nc3\Nc3FaqQuestion;
use App\Models\Migration\Nc3\Nc3Frame;
use App\Models\Migration\Nc3\Nc3Language;
use App\Models\Migration\Nc3\Nc3Like;
use App\Models\Migration\Nc3\Nc3Link;
use App\Models\Migration\Nc3\Nc3LinkFrameSetting;
use App\Models\Migration\Nc3\Nc3MailSetting;
use App\Models\Migration\Nc3\Nc3MenuFramePage;
use App\Models\Migration\Nc3\Nc3MenuFrameSetting;
use App\Models\Migration\Nc3\Nc3Multidatabase;
use App\Models\Migration\Nc3\Nc3MultidatabaseContent;
use App\Models\Migration\Nc3\Nc3MultidatabaseFrameSetting;
use App\Models\Migration\Nc3\Nc3MultidatabaseMetadata;
use App\Models\Migration\Nc3\Nc3Page;
use App\Models\Migration\Nc3\Nc3PageContainer;
use App\Models\Migration\Nc3\Nc3PhotoAlbum;
use App\Models\Migration\Nc3\Nc3PhotoAlbumDisplayAlbum;
use App\Models\Migration\Nc3\Nc3PhotoAlbumFrameSetting;
use App\Models\Migration\Nc3\Nc3PhotoAlbumPhoto;
use App\Models\Migration\Nc3\Nc3Plugin;
use App\Models\Migration\Nc3\Nc3Registration;
use App\Models\Migration\Nc3\Nc3RegistrationAnswerSummary;
use App\Models\Migration\Nc3\Nc3RegistrationChoice;
use App\Models\Migration\Nc3\Nc3RegistrationPage;
use App\Models\Migration\Nc3\Nc3RegistrationQuestion;
use App\Models\Migration\Nc3\Nc3ReservationEvent;
use App\Models\Migration\Nc3\Nc3ReservationFrameSetting;
use App\Models\Migration\Nc3\Nc3ReservationLocation;
use App\Models\Migration\Nc3\Nc3ReservationLocationsApprovalUser;
use App\Models\Migration\Nc3\Nc3ReservationLocationsReservable;
use App\Models\Migration\Nc3\Nc3RolesRoom;
use App\Models\Migration\Nc3\Nc3Room;
use App\Models\Migration\Nc3\Nc3RoomRolePermission;
use App\Models\Migration\Nc3\Nc3SearchFramePlugin;
use App\Models\Migration\Nc3\Nc3SearchFrameSetting;
use App\Models\Migration\Nc3\Nc3SiteSetting;
use App\Models\Migration\Nc3\Nc3Space;
use App\Models\Migration\Nc3\Nc3Topic;
use App\Models\Migration\Nc3\Nc3TopicFramePlugin;
use App\Models\Migration\Nc3\Nc3TopicFrameSetting;
use App\Models\Migration\Nc3\Nc3UploadFile;
use App\Models\Migration\Nc3\Nc3User;
use App\Models\Migration\Nc3\Nc3UserAttribute;
use App\Models\Migration\Nc3\Nc3UserAttributeChoice;
use App\Models\Migration\Nc3\Nc3UsersLanguage;
use App\Models\Migration\Nc3\Nc3Video;

/**
 * サイト管理クラス
 *
 * @author 永原　篤 <nagahara@opensource-workshop.jp>
 * @author 牟田口 満 <mutaguchi@opensource-workshop.jp>
 * @copyright OpenSource-WorkShop Co.,Ltd. All Rights Reserved
 * @category サイト管理
 * @package Controller
 * @plugin_title サイト管理
 * @plugin_desc サイトの基本設定など、サイト全体に関する機能が集まった管理機能です。
 * @spec サイトの基本的な設定を管理できること。
         サイトに必要な情報等として、サイト名、サイトのCSSデザインテーマ、meta情報、ページレイアウト、エラーページ設定、アクセス解析設定、favicon設定、多言語設定ができること。
 */
class SiteManage extends ManagePluginBase
{
    // リンクチェック処理で使用するホワイトリスト
    private $not_broken_links = array();
    /**
     *  権限定義
     */
    public function declareRole()
    {
        // 権限チェックテーブル
        $role_ckeck_table = array();
        $role_ckeck_table["index"]            = array('admin_site');
        $role_ckeck_table["update"]           = array('admin_site');
        $role_ckeck_table["layout"]           = array('admin_site');
        $role_ckeck_table["saveLayout"]       = array('admin_site');
        $role_ckeck_table["categories"]       = array('admin_site');
        $role_ckeck_table["saveCategories"]   = array('admin_site');
        $role_ckeck_table["deleteCategories"] = array('admin_site');
        $role_ckeck_table["loginPermit"]      = array('admin_site');
        $role_ckeck_table["saveLoginPermit"]  = array('admin_site');
        $role_ckeck_table["languages"]        = array('admin_site');
        $role_ckeck_table["saveLanguages"]    = array('admin_site');
        $role_ckeck_table["deleteLanguages"]  = array('admin_site');
        $role_ckeck_table["meta"]             = array('admin_site');
        $role_ckeck_table["saveMeta"]         = array('admin_site');
        $role_ckeck_table["deleteOgImage"]    = array('admin_site');
        $role_ckeck_table["pageError"]        = array('admin_site');
        $role_ckeck_table["savePageError"]    = array('admin_site');
        $role_ckeck_table["deleteNoImage"]    = array('admin_site');
        $role_ckeck_table["analytics"]        = array('admin_site');
        $role_ckeck_table["saveAnalytics"]    = array('admin_site');
        $role_ckeck_table["favicon"]          = array('admin_site');
        $role_ckeck_table["saveFavicon"]      = array('admin_site');
        $role_ckeck_table["deleteFavicon"]    = array('admin_site');
        $role_ckeck_table["wysiwyg"]          = array('admin_site');
        $role_ckeck_table["saveWysiwyg"]      = array('admin_site');
        $role_ckeck_table["botSettings"]      = array('admin_site');
        $role_ckeck_table["saveBotSettings"]  = array('admin_site');
        $role_ckeck_table["startCounterInvestigation"] = array('admin_site');
        $role_ckeck_table["stopCounterInvestigation"] = array('admin_site');
        $role_ckeck_table["document"]         = array('admin_site');
        $role_ckeck_table["saveDocument"]     = array('admin_site');
        $role_ckeck_table["downloadDocument"] = array('admin_site');
        $role_ckeck_table["total"]            = ['admin_site'];

        foreach (['siteTemplates', 'confirmSiteTemplate', 'applySiteTemplate', 'siteTemplateResult'] as $action) {
            $role_ckeck_table[$action] = ['admin_system'];
        }

        return $role_ckeck_table;
    }

    /**
     * 初期サイト構成の選択と適用済み状態。
     */
    public function siteTemplates($request, $page_id = null)
    {
        $this->checkSiteTemplateRequest($request, 'GET');
        $templates = app(SiteTemplateService::class)->templates();
        $template_states = [];
        foreach ($templates as $template) {
            $template_states[$template['id']] = isset($template['definition_error'])
                ? ['site_reasons' => [], 'template_reasons' => [$template['definition_error']]]
                : app(SiteTemplatePreflight::class)->inspect($template);
        }
        $state = ['site_reasons' => []];
        foreach ($templates as $template) {
            if (!isset($template['definition_error'])) {
                $state = $template_states[$template['id']];
                break;
            }
        }
        $application = Schema::hasTable('site_template_applications')
            ? SiteTemplateApplication::where('application_key', 'initial-site')->whereNotNull('applied_at')->first() : null;
        return view('plugins.manage.site.site_templates', [
            'function' => __FUNCTION__, 'plugin_name' => 'site', 'templates' => $templates,
            'state' => $state, 'template_states' => $template_states, 'application' => $application,
        ]);
    }

    /**
     * DBを変更せず、実行者と状態を結び付けた確認を保存する。
     */
    public function confirmSiteTemplate($request, $page_id = null)
    {
        $this->checkSiteTemplateRequest($request, 'POST');
        try {
            $plan = app(SiteTemplateService::class)->plan($request->user(), $request->only([
                'template_id', 'site_name',
            ]));
        } catch (InvalidArgumentException $exception) {
            return redirect(url('/manage/site/siteTemplates'))->withErrors($exception->getMessage())->withInput();
        }
        $request->session()->flashInput($plan['input']);
        unset($plan['state']);
        $token = bin2hex(random_bytes(32));
        $request->session()->put('site_template_confirmation', ['token' => $token, 'expires_at' => time() + 900, 'plan' => $plan]);
        return view('plugins.manage.site.site_templates_confirm', [
            'function' => __FUNCTION__, 'plugin_name' => 'site', 'plan' => $plan, 'token' => $token,
        ]);
    }

    /**
     * 確認済みのサーバー側入力だけを使って一括適用する。
     */
    public function applySiteTemplate($request, $page_id = null)
    {
        $this->checkSiteTemplateRequest($request, 'POST');
        $confirmation = $request->session()->pull('site_template_confirmation');
        if (!$confirmation || !is_string($request->input('confirmation_token')) ||
            !hash_equals($confirmation['token'], $request->input('confirmation_token')) ||
            $confirmation['expires_at'] < time() ||
            (int) $confirmation['plan']['actor_id'] !== (int) $request->user()->id ||
            !in_array($request->input('confirmed'), ['1', 1], true)) {
            return redirect(url('/manage/site/siteTemplates'))->withErrors('確認が無効または期限切れです。最初から確認してください。');
        }
        foreach (['template_id', 'site_name'] as $key) {
            if ($request->has($key) && $request->input($key) !== $confirmation['plan']['input'][$key]) {
                return redirect(url('/manage/site/siteTemplates'))->withErrors('確認した入力と一致しません。再確認してください。');
            }
        }
        try {
            $application = app(SiteTemplateService::class)->apply($request->user(), $confirmation['plan']);
        } catch (InvalidArgumentException $exception) {
            return redirect(url('/manage/site/siteTemplates'))->withErrors($exception->getMessage());
        } catch (Throwable $exception) {
            Log::error('Site template application failed', [
                'template_id' => $confirmation['plan']['input']['template_id'],
                'actor_id' => $request->user()->id, 'error_type' => get_class($exception),
            ]);
            return redirect(url('/manage/site/siteTemplates'))->withErrors('適用できませんでした。一覧で履歴を確認し、記録がない場合は再確認してください。');
        }
        return redirect(url('/manage/site/siteTemplateResult/' . $application->id));
    }

    /**
     * 生成データを編集するための案内を表示する。
     */
    public function siteTemplateResult($request, $id = null)
    {
        $this->checkSiteTemplateRequest($request, 'GET');
        $application = SiteTemplateApplication::whereNotNull('applied_at')->findOrFail($id);
        $template = collect(app(SiteTemplateService::class)->templates())->firstWhere('id', $application->template_id);
        $template_name = $template['name'] ?? $application->template_id;
        return view('plugins.manage.site.site_templates_result', [
            'function' => __FUNCTION__, 'plugin_name' => 'site', 'application' => $application, 'template_name' => $template_name,
        ]);
    }

    /**
     * 汎用管理ルートにもHTTPメソッドとシステム管理権限を適用する。
     */
    private function checkSiteTemplateRequest($request, string $method): void
    {
        abort_unless($request->isMethod($method), 405);
        abort_unless($request->user(), 403);
        try {
            app(SiteTemplateService::class)->authorize($request->user());
        } catch (InvalidArgumentException $exception) {
            abort(403, $exception->getMessage());
        }
    }

    /**
     *  ページ初期表示
     *
     * @return view
     * @method_title サイト基本設定
     * @method_desc サイト名や基本のテーマなど、サイト全体の設定を行う画面です。
     * @method_detail 各項目の説明は画面の項目ごとのコメントを参照してください。
     * @spec サイト名、CSS等のデザインテーマ、ログインリンクの表示の有無、画像の保存を無効化することができること。
             パスワードがわからなくなった場合のためにユーザ自らパスワードリセットができること。
     */
    public function index($request, $page_id = null)
    {
        // Config データの取得
        $configs = Configs::get();

        // 設定済みの基本テーマ
        $base_theme_obj = $configs->where('name', 'base_theme')->first();
        $current_base_theme = '';
        if (!empty($base_theme_obj)) {
            $current_base_theme = $base_theme_obj->value;
        }

        // 設定済みの追加テーマ
        $current_additional_theme = $configs->where('name', 'additional_theme')->first() ? $configs->where('name', 'additional_theme')->first()->value : '';

        // テーマの取得
        $themes = $this->getThemes();

        // ページデータの取得(laravel-nestedset 使用)
        $return_obj = 'flat';
        $pages_select = Page::defaultOrderWithDepth($return_obj);

        // 管理画面プラグインの戻り値の返し方
        // view 関数の第一引数に画面ファイルのパス、第二引数に画面に渡したいデータを名前付き配列で渡し、その結果のHTML。
        return view('plugins.manage.site.site', [
            "function"           => __FUNCTION__,
            "plugin_name"        => "site",
            "configs"            => $configs,
            "current_base_theme" => $current_base_theme,
            "current_additional_theme" => $current_additional_theme,
            "themes"             => $themes,
            "pages_select" => $pages_select,
        ]);
    }

    /**
     * 更新
     */
    public function update($request, $page_id = null)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        $validator_values = [];
        $validator_attributes['base_login_redirect_select_page'] = 'ログイン後に移動する指定ページ';

        $messages = [
            'base_login_redirect_select_page.required' => 'ログイン後に移動するページを指定したページにする場合、:attribute を選択してください。',
        ];

        // 項目のエラーチェック
        $validator = Validator::make($request->all(), $validator_values, $messages);
        $validator->setAttributeNames($validator_attributes);

        $validator->sometimes("base_login_redirect_select_page", 'required', function ($input) {
            // ログイン後に移動するページ が「指定したページ」なら、上記の ログイン後に移動する指定ページ 必須
            return $input->base_login_redirect_previous_page == BaseLoginRedirectPage::specified_page;
        });

        if ($validator->fails()) {
            // エラーと共に編集画面を呼び出す
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // サイト名
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_site_name'],
            ['category' => 'general',
             'value'    => $request->base_site_name]
        );

        // 基本テーマ
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_theme'],
            ['category' => 'general',
             'value'    => $request->base_theme]
        );

        // 基本レイアウト
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_layout'],
            ['category' => 'general',
             'value'    => $request->base_layout]
        );

        // 追加テーマ
        $configs = Configs::updateOrCreate(
            ['name'     => 'additional_theme'],
            ['category' => 'general',
             'value'    => $request->additional_theme]
        );

        // 新規バケツ作成時のモデレータ投稿権限
        $configs = Configs::updateOrCreate(
            ['name'     => 'new_bucket_role_article_post_flag'],
            ['category' => 'general',
             'value'    => (isset($request->new_bucket_role_article_post_flag) ? $request->new_bucket_role_article_post_flag : 0)]
        );

        // 新規バケツ作成時の編集者投稿権限
        $configs = Configs::updateOrCreate(
            ['name'     => 'new_bucket_role_reporter_post_flag'],
            ['category' => 'general',
             'value'    => (isset($request->new_bucket_role_reporter_post_flag) ? $request->new_bucket_role_reporter_post_flag : 0)]
        );

        // 画面の基本の背景色
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_background_color'],
            ['category' => 'general',
             'value'    => $request->base_background_color]
        );

        // 画面の基本のヘッダー背景色
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_color'],
            ['category' => 'general',
             'value'    => $request->base_header_color]
        );

        // 画面の基本のヘッダー文字色
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_font_color_class'],
            [
                'category' => 'general',
                'value'    => $request->base_header_font_color_class
            ]
        );

        // ヘッダーバー任意クラス
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_optional_class'],
            [
                'category' => 'general',
                'value'    => $request->base_header_optional_class
            ]
        );

        // bodyタグのclass属性
        $configs = Configs::updateOrCreate(
            ['name'     => 'body_optional_class'],
            ['category' => 'general',
             'value'    => $request->body_optional_class]
        );

        // センターエリア要素のclass属性
        $configs = Configs::updateOrCreate(
            ['name'     => 'center_area_optional_class'],
            ['category' => 'general',
             'value'    => $request->center_area_optional_class]
        );

        // フッターエリア要素のclass属性
        $configs = Configs::updateOrCreate(
            ['name'     => 'footer_area_optional_class'],
            ['category' => 'general',
             'value'    => $request->footer_area_optional_class]
        );

        // 基本のヘッダー固定設定
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_fix'],
            ['category' => 'general',
             'value'    => (isset($request->base_header_fix) ? $request->base_header_fix : 0)]
        );

        // ヘッダーの表示
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_hidden'],
            ['category' => 'general',
             'value'    => $request->base_header_hidden]
        );

        // ログインリンクの表示
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_header_login_link'],
            ['category' => 'general',
             'value'    => $request->base_header_login_link]
        );

        // パスワードリセットの使用
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_login_password_reset'],
            ['category' => 'general',
             'value'    => $request->base_login_password_reset]
        );

        // ログイン後に移動するページ 設定
        $configs = Configs::updateOrCreate(
            ['name' => 'base_login_redirect_previous_page'],
            [
                'category' => 'general',
                'value'    => $request->base_login_redirect_previous_page
            ]
        );

        // ログイン後に移動する指定ページ 設定
        $configs = Configs::updateOrCreate(
            ['name' => 'base_login_redirect_select_page'],
            [
                'category' => 'general',
                'value'    => $request->base_login_redirect_select_page
            ]
        );

        // マイページの使用
        $configs = Configs::updateOrCreate(
            ['name'     => 'use_mypage'],
            ['category' => 'general',
             'value'    => $request->use_mypage]
        );

        // マイページ上部お知らせ
        $configs = Configs::updateOrCreate(
            ['name'     => 'mypage_top_notice'],
            ['category' => 'mypage',
             'value'    => $request->mypage_top_notice]
        );

        // マイページ下部お知らせ
        $configs = Configs::updateOrCreate(
            ['name'     => 'mypage_bottom_notice'],
            ['category' => 'mypage',
             'value'    => $request->mypage_bottom_notice]
        );

        // 画像の保存機能の無効化
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_mousedown_off'],
            ['category' => 'general',
             'value'    => (isset($request->base_mousedown_off) ? $request->base_mousedown_off : 0)]
        );
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_contextmenu_off'],
            ['category' => 'general',
             'value'    => (isset($request->base_contextmenu_off) ? $request->base_contextmenu_off : 0)]
        );
        $configs = Configs::updateOrCreate(
            ['name'     => 'base_touch_callout'],
            ['category' => 'general',
             'value'    => (isset($request->base_touch_callout) ? $request->base_touch_callout : 0)]
        );

        // スマホメニューの表示形式
        $configs = Configs::updateOrCreate(
            ['name'     => 'smartphone_menu_template'],
            ['category' => 'general',
             'value'    => (isset($request->smartphone_menu_template) ? $request->smartphone_menu_template : SmartphoneMenuTemplateType::none)]
        );

        // ページ管理画面に戻る
        return redirect("/manage/site");
    }

    /**
     *  カテゴリ表示画面
     *
     * @method_title カテゴリ設定
     * @method_desc サイトのカテゴリを設定できます。
     * @method_detail サイト全体カテゴリとして登録して、各プラグインで使用することで、統一感のあるカテゴリ設計ができるようになります。
     */
    public function categories($request, $id)
    {
        // セッション初期化などのLaravel 処理。
        // $request->flash();

        // カテゴリデータの取得
        $categories = Categories::orderBy('target', 'asc')
                ->orderBy('plugin_id', 'asc')
                ->orderBy('display_sequence', 'asc')
                ->get();

        return view('plugins.manage.site.categories', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "id"          => $id,
            "categories"  => $categories,
        ]);
    }

    /**
     *  カテゴリ保存処理
     */
    public function saveCategories($request, $id)
    {
        /* エラーチェック
        ------------------------------------ */
        // サイト管理用カテゴリバリデーションを使用
        $validator = Categories::validateSiteCategories($request);

        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // 追加項目アリ
        if (!empty($request->add_display_sequence)) {
            Categories::create([
                'display_sequence' => intval($request->add_display_sequence),
                'classname'        => $request->add_classname,
                'category'         => $request->add_category,
                'color'            => $request->add_color,
                'background_color' => $request->add_background_color
            ]);
        }

        // 既存項目アリ
        if (!empty($request->categories_id)) {
            foreach ($request->categories_id as $category_id) {
                // モデルオブジェクト取得
                $categories = Categories::where('id', $category_id)->first();

                // データのセット
                $categories->classname        = $request->classname[$category_id];
                $categories->color            = $request->color[$category_id];
                $categories->background_color = $request->background_color[$category_id];
                $categories->category         = $request->category[$category_id];
                $categories->display_sequence = $request->display_sequence[$category_id];

                // 保存
                $categories->save();
            }
        }

        return redirect()->back()->with('flash_message', '変更しました。');
    }

    /**
     *  カテゴリ削除処理
     */
    public function deleteCategories($request, $id)
    {
        // 削除メッセージ用にカテゴリ名を事前取得（対象が存在しない場合は削除せず通知）
        $category = Categories::find($id);
        if (!$category) {
            return redirect()->back()->with('flash_message', 'カテゴリが見つかりませんでした。');
        }
        $category_name = $category->category;

        // deleted_id, deleted_nameを自動セットするため、複数件削除する時はdestroy()を利用する。
        //
        // カテゴリ削除
        // Categories::where('id', $id)->delete();
        Categories::destroy($id);

        return redirect()->back()->with('flash_message', '【 '. e($category_name) .' 】を削除しました。');
    }

    /**
     *  多言語設定　表示画面
     *
     * @method_title 多言語設定
     * @method_desc 多言語対応サイトを作成するときに使用します。
     * @method_detail 他言語設定することで、メニューが各言語ごとに表示されるようになり、他言語対応サイトとなります。
     * @spec 複数の言語対応サイトの作成を可能にするため、使用する言語を複数、設定できること。
             言語間で同じ意味のページを行き来できるようになっていること。
             複数の言語ページを作成した際、メニューには閲覧中の言語のページが表示されていること。
     */
    public function languages($request, $id, $errors = null)
    {
        // セッション初期化などのLaravel 処理。
        $request->flash();

        // 多言語の使用有無取得
        $language_multi_on_record = Configs::where('name', 'language_multi_on')->first();
        $language_multi_on = ($language_multi_on_record) ? $language_multi_on_record->value : null;

        // 設定されている多言語のリスト取得
        $languages = Configs::where('category', 'language')->orderBy('additional1')->get();

        return view('plugins.manage.site.languages', [
            "function"          => __FUNCTION__,
            "plugin_name"       => "site",
            "id"                => $id,
            "language_multi_on" => $language_multi_on,
            "languages"         => $languages,
            "create_flag"       => true,
            "errors"            => $errors,
        ]);
    }

    /**
     *  言語設定の保存処理
     */
    public function saveLanguages($request, $id)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // サイト名
        $configs = Configs::updateOrCreate(
            ['name' => 'language_multi_on'],
            [
                'category' => 'general',
                'value' => $request->language_multi_on
            ]
        );

        // 追加項目のどれかに値が入っていたら、行の他の項目も必須
        if (!empty($request->add_language) || !empty($request->add_url)) {
            // 項目のエラーチェック
            $validator = Validator::make($request->all(), [
                'add_language' => ['required'],
                'add_url'      => ['required'],
            ]);
            $validator->setAttributeNames([
                'add_language' => '言語',
                'add_url'      => 'URL',
            ]);

            if ($validator->fails()) {
                return $this->languages($request, $id, $validator->errors());
            }
        }

        // 既存項目のidに値が入っていたら、行の他の項目も必須
        if (!empty($request->languages_id)) {
            foreach ($request->languages_id as $language_id) {
                // 項目のエラーチェック
                $validator = Validator::make($request->all(), [
                    'language.'.$language_id => ['required'],
                    'url.'.$language_id      => ['required'],
                ]);
                $validator->setAttributeNames([
                    'language.'.$language_id => '言語',
                    'url.'.$language_id      => 'URL',
                ]);

                if ($validator->fails()) {
                    return $this->languages($request, $id, $validator->errors());
                }
            }
        }

        // 追加項目アリ
        if (!empty($request->add_language)) {
            $new_configs = Configs::create([
                'name'        => 'language',
                'category'    => 'language',
                'value'       => $request->add_language,
                'additional1' => $request->add_url,
            ]);

            // name をユニークにするために更新(languageのname は特に使用していない)
            $new_configs->name = $new_configs->name . '_' . $new_configs->id;
            $new_configs->save();
        }

        // 既存項目アリ
        if (!empty($request->languages_id)) {
            foreach ($request->languages_id as $language_id) {
                // モデルオブジェクト取得
                $configs = Configs::where('id', $language_id)->first();

                // データのセット
                $configs->value        = $request->language[$language_id];
                $configs->additional1  = $request->url[$language_id];

                // 保存
                $configs->save();
            }
        }

        return $this->languages($request, $id, null);
    }


    /**
     *  言語設定の削除処理
     */
    public function deleteLanguages($request, $id)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // 指定された言語設定を削除する。
        Configs::where('name', 'language_' . $id)->delete();
        return $this->languages($request, $id, null);
    }

    /**
     *  レイアウト設定　表示画面
     *
     * @method_title レイアウト設定
     * @method_desc 画面幅をブラウザいっぱいまで広げたい場合などに使用します。
     * @method_detail タブレットを意識した授業用サイトでは、全てのエリアを100％、トップページのヘッダー部分を幅100％でデザインしたい場合は、ヘッダーエリアのみ100％などと設定します。
     */
    public function layout($request, $id, $errors = null)
    {
        // セッション初期化などのLaravel 処理。
        $request->flash();

        // 設定されている多言語のリスト取得
        $browser_widths = $this->getConfigs(null, 'browser_width');

        return view('plugins.manage.site.browserwidths', [
            "function"       => __FUNCTION__,
            "plugin_name"    => "site",
            "id"             => $id,
            "browser_widths" => $browser_widths,
        ]);
    }

    /**
     *  レイアウト設定　更新
     */
    public function saveLayout($request, $page_id = null, $errors = array())
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // ブラウザ幅(ヘッダーエリア)
        $configs = Configs::updateOrCreate(
            ['name'     => 'browser_width_header'],
            ['category' => 'browser_width',
             'value'    => $request->browser_width_header]
        );

        // ブラウザ幅(センターエリア)
        $configs = Configs::updateOrCreate(
            ['name'     => 'browser_width_center'],
            ['category' => 'browser_width',
             'value'    => $request->browser_width_center]
        );

        // ブラウザ幅(フッターエリア)
        $configs = Configs::updateOrCreate(
            ['name'     => 'browser_width_footer'],
            ['category' => 'browser_width',
             'value'    => $request->browser_width_footer]
        );

        // ページ管理画面に戻る
        return redirect("/manage/site/layout");
    }

    /**
     * meta設定　表示画面
     *
     * @method_title meta情報
     * @method_desc 画面出力時のMETAタグの設定を行う画面です。
     * @method_detail 出力されるHTMLのHEAD部分の内容になります。
     * @spec HTMLのmeta情報を設定できること。
     */
    public function meta($request, $id, $errors = null)
    {
        // セッション初期化などのLaravel 処理。
        $request->flash();

        // 設定されているmeta情報のリスト取得
        $configs = Configs::where('category', 'meta')->get();

        return view('plugins.manage.site.meta', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "id"          => $id,
            "configs"     => $configs,
        ]);
    }

    /**
     *  meta設定　更新
     */
    public function saveMeta($request, $page_id = null, $errors = array())
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // description
        Configs::updateOrCreate(
            ['name'     => 'description'],
            ['category' => 'meta',
             'value'    => $request->description]
        );

        // OG画像ファイルのアップロード処理
        if ($request->hasFile('og_image_file')) {
            try {
                $upload_result = $this->handleFileUpload($request, [
                    'field_name' => 'og_image_file',
                    'allowed_extensions' => ['jpg', 'jpeg', 'png'],
                    'upload_dir' => 'uploads/ogp',
                    'filename_pattern' => 'og_image_{timestamp}',
                    'config_name' => 'og_image',
                    'config_category' => 'meta',
                    'delete_existing' => true,
                    'success_message' => 'OG画像をアップロードしました。'
                ]);

                if (!$upload_result['success']) {
                    if (isset($upload_result['validator'])) {
                        return redirect()->back()->withErrors($upload_result['validator'])->withInput();
                    }
                    return redirect()->back()->with('error', $upload_result['message']);
                }
            } catch (\Exception $e) {
                return redirect()->back()->with('error', 'OG画像のアップロードに失敗しました。');
            }
        }

        // その他のOGP設定の保存
        $ogp_fields = [
            'og_site_name',
            'og_title',
            'og_description',
            'og_type'
        ];

        foreach ($ogp_fields as $field) {
            Configs::updateOrCreate(
                ['name'     => $field],
                ['category' => 'meta',
                 'value'    => $request->$field ?? '']
            );
        }

        // 機能拡張用meta設定の保存
        Configs::updateOrCreate(
            ['name'     => 'expose_login_userid_meta'],
            ['category' => 'meta',
             'value'    => $request->expose_login_userid_meta ?? '0']
        );

        // メタ情報の更新完了メッセージ
        session()->flash('flash_message', 'メタ情報を更新しました。');

        // ページ管理画面に戻る
        return redirect("/manage/site/meta");
    }

    /**
     * ファイルアップロード共通処理
     *
     * @param Request $request リクエスト
     * @param array $config アップロード設定
     * @return array 結果情報
     * @throws \Exception アップロードエラー
     */
    private function handleFileUpload($request, array $config): array
    {
        // デフォルト設定
        $config = array_merge([
            'field_name' => 'file',
            'allowed_extensions' => [],
            'upload_dir' => 'uploads/common',
            'filename_pattern' => 'file_{timestamp}',
            'config_name' => '',
            'config_category' => '',
            'delete_existing' => false,
            'error_message' => 'アップロード可能なファイル形式ではありません。',
            'success_message' => 'ファイルをアップロードしました。'
        ], $config);

        if (!$request->hasFile($config['field_name'])) {
            return ['success' => false, 'message' => 'ファイルが選択されていません。'];
        }

        $file = $request->file($config['field_name']);
        $extension = $file->getClientOriginalExtension();

        // 拡張子チェック
        if (!empty($config['allowed_extensions']) && !in_array(mb_strtolower($extension), $config['allowed_extensions'])) {
            $validator = Validator::make($request->all(), []);
            $allowed_str = implode(', ', $config['allowed_extensions']);
            $validator->errors()->add($config['field_name'], "画像ファイル（{$allowed_str}）以外はアップロードできません。");
            return ['success' => false, 'validator' => $validator];
        }

        // 既存ファイル削除（必要な場合）
        if ($config['delete_existing'] && !empty($config['config_name']) && !empty($config['config_category'])) {
            $existing_config = Configs::where('name', $config['config_name'])
                                     ->where('category', $config['config_category'])
                                     ->first();
            if (!empty($existing_config) && !empty($existing_config->value)) {
                $existing_file = public_path() . '/' . $config['upload_dir'] . '/' . $existing_config->value;
                File::delete($existing_file);
            }
        }

        // ファイル名生成
        if ($config['filename_pattern'] === 'fixed' && isset($config['fixed_filename'])) {
            $filename = $config['fixed_filename'];
        } else {
            $filename = str_replace('{timestamp}', time(), $config['filename_pattern']) . '.' . $extension;
        }

        // ファイル保存
        $file->storeAs('tmp', $filename);

        // ファイルパス
        $src_file = storage_path() . '/app/tmp/' . $filename;
        $dst_dir = public_path() . '/' . $config['upload_dir'];
        $dst_file = $dst_dir . '/' . $filename;

        // ディレクトリ作成
        if (!File::isDirectory($dst_dir)) {
            if (!File::makeDirectory($dst_dir, 0755, true)) {
                throw new \RuntimeException('アップロード用ディレクトリの作成に失敗しました。');
            }
        }

        // ファイル移動
        if (!rename($src_file, $dst_file)) {
            throw new \RuntimeException('ファイルの移動に失敗しました。');
        }

        // データベース保存（必要な場合）
        if (!empty($config['config_name']) && !empty($config['config_category'])) {
            Configs::updateOrCreate(
                ['name' => $config['config_name']],
                ['category' => $config['config_category'], 'value' => $filename]
            );
        }

        return [
            'success' => true,
            'filename' => $filename,
            'message' => $config['success_message']
        ];
    }

    /**
     * OG画像 削除
     *
     * @method_title OG画像削除
     * @method_desc OG画像を削除します。
     */
    public function deleteOgImage($request)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // OG画像設定を取得
        $og_image = Configs::where('name', 'og_image')->where('category', 'meta')->first();
        if (empty($og_image) || empty($og_image->value)) {
            // メタ情報管理画面に戻る
            return redirect("/manage/site/meta");
        }

        // ファイル削除
        $dst_file = public_path() . '/uploads/ogp/' . $og_image->value;
        File::delete($dst_file);

        // データベース削除
        $og_image->delete();

        session()->flash('flash_message', 'OG画像を削除しました。');

        // メタ情報管理画面に戻る
        return redirect("/manage/site/meta");
    }

    /**
     *  ページエラー設定　表示画面
     *
     * @method_title エラーページ設定
     * @method_desc 404（該当ページなし）や403（該当ページに権限なし）の際に表示するエラーページを指定できます。また、No Image画像を差し替えられます。
     * @method_detail 指定したエラーページは、通常のページと同じように作成します。また、メニュー表示はOFFにしておきます。
     */
    public function pageError($request, $id)
    {
        // ページエラー設定, no-image設定
        $configs = Configs::where('category', 'page_error')->orWhere('category', 'image_error')->get();

        return view('plugins.manage.site.page_error', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "id"          => $id,
            "configs"     => $configs,
        ]);
    }

    /**
     *  ページエラー設定　更新
     */
    public function savePageError($request, $id = null)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // 項目のエラーチェック
        $validator = Validator::make($request->all(), [
            'no_image' => ['nullable', 'image'],
        ]);
        $validator->setAttributeNames([
            'no_image' => 'No Image画像',
        ]);

        // エラーがあった場合は入力画面に戻る。
        if ($validator->fails()) {
            return redirect()->back()->withErrors($validator)->withInput();
        }

        // 403
        $configs = Configs::updateOrCreate(
            ['name'     => 'page_permanent_link_403'],
            ['category' => 'page_error',
             'value'    => $request->page_permanent_link_403]
        );

        // 404
        $configs = Configs::updateOrCreate(
            ['name'     => 'page_permanent_link_404'],
            ['category' => 'page_error',
             'value'    => $request->page_permanent_link_404]
        );

        // ファイルがアップロードされた
        if ($request->hasFile('no_image')) {
            // ファイル名
            $filename = $request->file('no_image')->getClientOriginalName();

            // ファイルの保存
            $request->file('no_image')->storeAs('tmp', $filename);

            // ファイルパス
            $src_file = storage_path() . '/app/tmp/' . $filename;
            $dst_dir  = public_path() . '/uploads/no_image';
            $dst_file = $dst_dir . '/' . $filename;

            // ディレクトリの存在チェック
            if (!File::isDirectory($dst_dir)) {
                $result = File::makeDirectory($dst_dir);
            }

            // ディレクトリへファイルの移動
            if (!rename($src_file, $dst_file)) {
                die("Couldn't rename file");
            }

            // no_image
            $configs = Configs::updateOrCreate(
                ['name'     => 'no_image'],
                ['category' => 'image_error',
                 'value'    => $filename]
            );
        }

        return redirect("/manage/site/pageError")->with('flash_message', '更新しました。');
    }

    /**
     * No Image 設定 削除
     */
    public function deleteNoImage($request)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        $config = Configs::where('name', 'no_image')->first();
        if (empty($config)) {
            abort(404);
        }

        // ファイル削除
        $dst_file  = public_path() . '/uploads/no_image/' . $config->value;
        File::delete($dst_file);

        $config->delete();

        return redirect("/manage/site/pageError")->with('flash_message', 'No Image画像を削除しました。');
    }

    /**
     *  Analytics 設定　表示画面
     *
     * @method_title アクセス解析設定
     * @method_desc GoogleAnalytics のトラッキングコードを埋め込むための画面です。
     * @method_detail ここで設定したトラッキングコードは、各画面で自動的に使用されます。
     * @spec アクセス解析用にGoogle Analyticsタグの埋め込みができること。
     */
    public function analytics($request, $id, $errors = null)
    {
        // セッション初期化などのLaravel 処理。
        $request->flash();

        // 設定されているページエラー設定のリスト取得
        $configs = Configs::where('name', 'tracking_code')->get();

        return view('plugins.manage.site.analytics', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "id"          => $id,
            "configs"     => $configs,
        ]);
    }

    /**
     *  Analytics 設定　更新
     */
    public function saveAnalytics($request, $page_id = null, $errors = array())
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // トラッキングコード
        $configs = Configs::updateOrCreate(
            ['name'     => 'tracking_code'],
            ['category' => 'analytics',
             'value'    => $request->tracking_code]
        );

        // ページ管理画面に戻る
        return redirect("/manage/site/analytics");
    }

    /**
     * Favicon 設定　表示画面
     *
     * @method_title Favicon 設定
     * @method_desc Favicon を設定できます。
     * @method_detail サイトで使用するFavicon 画像をアップロードします。
     * @spec Favicon用画像のアップデートができること。
     */
    public function favicon($request)
    {
        // ファビコン設定を取得
        $favicon = $this->getConfigs('favicon');

        return view('plugins.manage.site.favicon', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "favicon"     => $favicon,
        ]);
    }

    /**
     * Favicon 設定 更新
     */
    public function saveFavicon($request)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // ファイルがアップロードされた。
        if ($request->hasFile('favicon')) {
            try {
                $upload_result = $this->handleFileUpload($request, [
                    'field_name' => 'favicon',
                    'allowed_extensions' => ['ico'],
                    'upload_dir' => 'uploads/favicon',
                    'filename_pattern' => 'fixed',
                    'fixed_filename' => 'favicon.ico',
                    'config_name' => 'favicon',
                    'config_category' => 'favicon',
                    'delete_existing' => false,
                    'success_message' => 'Favicon を設定しました。'
                ]);

                if (!$upload_result['success']) {
                    if (isset($upload_result['validator'])) {
                        return redirect()->back()->withErrors($upload_result['validator'])->withInput();
                    }
                    return redirect()->back()->with('error', $upload_result['message']);
                }

                session()->flash('flash_message', $upload_result['message']);
            } catch (\Exception $e) {
                return redirect()->back()->with('error', 'ファビコンのアップロードに失敗しました。');
            }
        }

        // ファビコン管理画面に戻る
        return redirect("/manage/site/favicon");
    }

    /**
     * Favicon 設定 削除
     */
    public function deleteFavicon($request)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // ファビコン設定を取得
        $favicon = Configs::where('name', 'favicon')->first();
        if (empty($favicon)) {
            // ファビコン管理画面に戻る
            return redirect("/manage/site/favicon");
        }

        // ファイル削除
        $dst_file  = public_path() . '/uploads/favicon/favicon.ico';
        File::delete($dst_file);

        // データベース削除
        $favicon->delete();

        session()->flash('save_favicon', 'Favicon を削除しました。');

        // ファビコン管理画面に戻る
        return redirect("/manage/site/favicon");
    }

    /**
     * WYSIWYG設定画面
     *
     * @method_title WYSIWYG 設定
     * @method_desc WYSIWYG の設定を変更できます。
     * @method_detail 文字サイズの変更をWYSIWYG で使用するかどうかを設定できます。自由度は増しますが、サイトの統一感を保持しにくい場合もあります。<br />画像アップロード時に初期に選択させる画像サイズもここで設定できます。
     */
    public function wysiwyg($request, $id = null)
    {
        // Config データの取得
        $configs = Configs::get();

        // 管理画面プラグインの戻り値の返し方
        return view('plugins.manage.site.wysiwyg', [
            "function" => __FUNCTION__,
            "plugin_name" => "site",
            "configs" => $configs,
            "gd_disabled_label" => !function_exists('gd_info') ? 'disabled' : '',
        ]);
    }

    /**
     * WYSIWYG設定 更新
     */
    public function saveWysiwyg($request, $id = null)
    {
        abort_unless($request->isMethod('POST'), 405);

        $sandbox_exclusions = [];
        $validated = $request->validate([
            'wysiwyg_iframe_sandbox_exclusions' => [
                'bail',
                'nullable',
                'string',
                'max:4096',
                function ($attribute, $value, $fail) use (&$sandbox_exclusions) {
                    $domains = array_filter(array_map('trim', preg_split('/\R/', $value)), 'strlen');
                    foreach ($domains as $domain) {
                        if (strpos($domain, '.') === false || substr($domain, -1) === '.'
                            || filter_var($domain, FILTER_VALIDATE_IP)
                            || !filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                            $fail('埋め込み先のドメインを1行に1件入力してください。例えば「https://example.com/embed」の場合は「example.com」と入力します。');
                            return;
                        }
                        // TinyMCEは比較前に埋め込み先のホストから www. を取り除く。
                        $sandbox_exclusions[] = preg_replace('/^www\./i', '', strtolower($domain));
                    }
                },
            ],
        ], [], ['wysiwyg_iframe_sandbox_exclusions' => 'iframeの制限を解除するドメイン']);

        // wysiwygで文字サイズの使用
        $configs = Configs::updateOrCreate(
            ['name' => 'fontsizeselect'],
            ['category' => 'wysiwyg', 'value' => $request->fontsizeselect]
        );

        // 初期に選択させる画像サイズ
        $configs = Configs::updateOrCreate(
            ['name' => 'resized_image_size_initial'],
            ['category' => 'wysiwyg', 'value' => $request->resized_image_size_initial]
        );

        if (array_key_exists('wysiwyg_iframe_sandbox_exclusions', $validated)) {
            Configs::updateOrCreate(
                ['name' => 'wysiwyg_iframe_sandbox_exclusions'],
                ['category' => 'wysiwyg', 'value' => implode("\n", array_unique($sandbox_exclusions))]
            );
        }

        // WYSIWYG設定画面に戻る
        return redirect("/manage/site/wysiwyg")->with('flash_message', '更新しました。');
    }

    /**
     * bot 設定画面
     */
    public function botSettings($request)
    {
        $standard_bot_keywords = BotDetector::STANDARD_KEYWORDS;
        natcasesort($standard_bot_keywords);
        $configs = Configs::get();
        $saved = [
            'keywords' => BotDetector::normalizeKeywords((string)Configs::getConfigsValue($configs, 'bot_user_agent_keywords', '')),
            'empty_as_bot' => (string)Configs::getConfigsValue($configs, 'bot_treat_empty_user_agent_as_bot', '1') === '1',
        ];
        $investigation_counters = Counter::withCounterBucket()
            ->leftJoin('counter_investigations', 'counter_investigations.counter_id', '=', 'counters.id')
            ->orderBy('counters.name')->orderBy('counters.id')
            ->get(['counters.id', 'counters.name', 'counter_investigations.ends_at']);
        $switch_counter = $request->isMethod('POST') && $request->has('switch_counter');
        $requested_id = $switch_counter ? $request->input('selected_investigation_counter_id') : $request->query('investigation_counter_id');
        $has_requested_id = $switch_counter || $request->query->has('investigation_counter_id');
        $selected_counter = $has_requested_id
            ? $investigation_counters->first(function ($counter) use ($requested_id) {
                return (is_string($requested_id) || is_int($requested_id)) && (string)$counter->id === (string)$requested_id;
            })
            : ($investigation_counters->firstWhere('ends_at', '!=', null) ?? $investigation_counters->first());
        $selected_counter_id = $selected_counter->id ?? null;
        $counter_unavailable = $has_requested_id && $selected_counter_id === null;
        $keep_draft = $request->isMethod('POST') && ($switch_counter || $counter_unavailable);
        $draft_keywords = $keep_draft ? $request->input('bot_user_agent_keywords') : null;
        $proposed = $request->isMethod('POST') && !$keep_draft ? $this->validateBotSettings($request) : null;
        $append_candidate = $proposed !== null && $request->has('candidate_keyword');
        $show_preview = $proposed !== null && !$append_candidate;
        $investigation = $selected_counter_id === null ? null
            : app(CounterAccessStatistics::class)->investigation($selected_counter_id, $saved, $show_preview ? $proposed : null);

        if ($append_candidate) {
            $candidate = $request->input('candidate_keyword');
            $keywords = array_column($investigation['keyword_candidates'] ?? [], 'keyword');
            if (!in_array($candidate, $keywords, true)) {
                throw ValidationException::withMessages(['bot_user_agent_keywords' => '候補が更新されました。計測結果から選び直してください。']);
            }

            try {
                $proposed['keywords'] = BotDetector::normalizeKeywords(implode("\n", array_merge($proposed['keywords'], [$candidate])), true);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['bot_user_agent_keywords' => $e->getMessage()]);
            }
        }

        return response()->view('plugins.manage.site.bot_settings', [
            'function' => __FUNCTION__,
            'plugin_name' => 'site',
            'configs' => $configs,
            'standard_bot_keywords' => $standard_bot_keywords,
            'proposed' => $proposed,
            'draft_keywords' => $keep_draft ? (is_string($draft_keywords) ? $draft_keywords : '') : null,
            'draft_empty_as_bot' => $keep_draft ? $request->boolean('bot_treat_empty_user_agent_as_bot') : null,
            'counter_unavailable' => $counter_unavailable,
            'show_preview' => $show_preview,
            'investigation' => $investigation,
            'investigation_counters' => $investigation_counters,
            'investigation_now' => now()->toDateTimeString(),
            'investigation_hours' => CounterAccessStatistics::INVESTIGATION_HOURS,
            'investigation_user_agent_limit' => CounterAccessStatistics::USER_AGENT_LIMIT,
            'selected_counter_id' => $selected_counter_id,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function startCounterInvestigation($request)
    {
        abort_unless($request->isMethod('POST'), 405);
        $validated = $request->validate(['investigation_counter_id' => ['required', 'integer', 'min:1']]);
        app(CounterAccessStatistics::class)->start((int)$validated['investigation_counter_id']);

        return redirect('/manage/site/botSettings?investigation_counter_id=' . $validated['investigation_counter_id'] . '#counter-investigation')->with('flash_message', 'ブラウザ情報の計測を開始しました。')
            ->withInput($request->only('bot_user_agent_keywords', 'bot_treat_empty_user_agent_as_bot'));
    }

    public function stopCounterInvestigation($request)
    {
        abort_unless($request->isMethod('POST'), 405);
        $validated = $request->validate([
            'investigation_counter_id' => ['required', 'integer', 'min:1'],
            'investigation_run_id' => ['required', 'uuid'],
        ]);
        $stopped = app(CounterAccessStatistics::class)->stop((int)$validated['investigation_counter_id'], $validated['investigation_run_id']);

        return redirect('/manage/site/botSettings?investigation_counter_id=' . $validated['investigation_counter_id'] . '#counter-investigation')->with(
            'flash_message',
            $stopped ? 'ブラウザ情報の計測を停止しました。' : '対象の計測は終了しています。'
        )->withInput($request->only('bot_user_agent_keywords', 'bot_treat_empty_user_agent_as_bot'));
    }

    /**
     * bot 設定の保存
     */
    public function saveBotSettings($request)
    {
        abort_unless($request->isMethod('POST'), 405);
        $settings = $this->validateBotSettings($request);

        foreach ([
            'bot_user_agent_keywords' => implode("\n", $settings['keywords']),
            'bot_treat_empty_user_agent_as_bot' => $settings['empty_as_bot'] ? '1' : '0',
        ] as $name => $value) {
            Configs::updateOrCreate(['name' => $name], ['category' => 'general', 'value' => $value]);
        }

        return redirect('/manage/site/botSettings')->with('flash_message', '更新しました。');
    }

    private function validateBotSettings($request): array
    {
        $bot_keywords = [];
        $validator_values = [
            'bot_user_agent_keywords' => [
                'bail', 'nullable', 'string',
                function ($attribute, $value, $fail) use (&$bot_keywords) {
                    try {
                        $bot_keywords = BotDetector::normalizeKeywords($value, true);
                    } catch (\InvalidArgumentException $e) {
                        $fail($e->getMessage());
                    }
                },
            ],
            'bot_treat_empty_user_agent_as_bot' => ['nullable', 'in:0,1'],
        ];
        $validator_attributes['bot_user_agent_keywords'] = '追加 bot キーワード';
        $validator_attributes['bot_treat_empty_user_agent_as_bot'] = 'ブラウザ情報がないアクセスを bot として扱う';

        $request->validate($validator_values, [], $validator_attributes);

        return ['keywords' => $bot_keywords, 'empty_as_bot' => $request->boolean('bot_treat_empty_user_agent_as_bot')];
    }

    /**
     * サイト設計書出力指示画面
     *
     * @method_title サイト設計書
     * @method_desc サイト設計書の出力ができます。
     * @method_detail ページやフレームの設定をPDFの設計書で出力できます。
     */
    public function document($request, $id = null)
    {
        // Config データの取得
        $configs = Configs::get();

        // 管理画面プラグインの戻り値の返し方
        return view('plugins.manage.site.document', [
            "function" => __FUNCTION__,
            "plugin_name" => "site",
            "configs" => $configs,
        ]);
    }

    /**
     * Configs 更新
     */
    private function updateConfigs($request, $config_values)
    {
        foreach ($config_values as $category => $configs) {
            foreach ($configs as $config) {
                $configs = Configs::updateOrCreate(
                    ['name'     => $config],
                    ['category' => $category,
                     'value'    => $request->input($config)]
                );
            }
        }
    }

    /**
     * サイト設計書設定保存
     */
    public function saveDocument($request)
    {
        // httpメソッド確認
        if (!$request->isMethod('post')) {
            abort(403, '権限がありません。');
        }

        // Configs 保存内容
        $config_values = [
            'document' => [
                 'document_secret_name',
                 'document_auth_netcomons2_admin_password',
                 'document_link_check',
                 'document_support_org_title',
                 'document_support_org_txt',
                 'document_support_contact_title',
                 'document_support_contact_txt',
                 'document_support_other_title',
                 'document_support_other_txt',
            ],
        ];
        $this->updateConfigs($request, $config_values);

        // ページ管理画面に戻る
        return redirect("/manage/site/document");
    }

    /**
     * セクション出力
     */
    private function outputSection(&$pdf, &$sections)
    {
        foreach ($sections as $section) {
            $pdf->writeHTML(view('plugins.manage.site.pdf.' . $section[0], $section[1])->render(), false);
            $pdf->Bookmark($section[2], 1, 0, '', '', array(0, 0, 0));
        }
    }

    /**
     * サイト設計書ダウンロード
     */
    public function downloadDocument($request)
    {
        // 必要なデータの取得
        $configs = Configs::get(); // Config
        $categories = Categories::whereNull('target')->get(); // 共通カテゴリ

        // 出力内容の編集とため込み
        $output = collect();

        // サイト名
        $output->put('base_site_name', Configs::getConfigsValue($configs, 'base_site_name', null));

        // 出力するPDF の準備
        $pdf = new CCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

        // PDF プロパティ設定
        $pdf->SetTitle($output->get('base_site_name') . ' サイト設計書');
        //$pdf->SetAuthor('');
        //$pdf->SetSubject('');
        //$pdf->SetKeywords('');
        //$pdf->SetCreator('');

        // 余白
        $pdf->SetMargins(15, 20, 15);

        // フォントを登録
        // 追加フォントをtcpdf用フォントファイルに変換してvendor\tecnickcom\tcpdf\fontsに登録
        $font = new \TCPDF_FONTS();

        // ttfフォントファイルからtcpdf用フォントファイルを生成（tcpdf用フォントファイルがある場合は再生成しない）
        $fontX = $font->addTTFfont(resource_path('fonts/ipaexg.ttf'));

        // ヘッダーのフォントの設定（フォント情報を配列で渡す必要があるので、要注意）
        $pdf->setHeaderMargin(5);
        $pdf->setHeaderFont(array('ipaexg', '', 10));
        $pdf->setHeaderData('', 0, Configs::getConfigsValue($configs, 'base_site_name', null) . " - " . url('/'), '');

        // フッター
        $pdf->setPrintFooter(true);

        // フォント設定
        $pdf->setFont('ipaexg', '', 12);

        // --- 表紙

        // 初期ページを追加
        $pdf->addPage();

        // サイト設計書表紙
        $pdf->writeHTML(view('plugins.manage.site.pdf.cover', compact('configs'))->render(), false);

        // --- サイト管理

        // ページを追加
        $pdf->addPage();
        $pdf->Bookmark('サイト基本設定', 0, 0, '', '', array(0, 0, 0));

        // サイト管理
        $sections = [
            ['base_main',      compact('configs'),    'サイト基本設定'],
            ['base_meta',      compact('configs'),    'メタ情報'],
            ['base_layout',    compact('configs'),    'レイアウト設定'],
            ['base_category',  compact('categories'), '共通カテゴリ設定'],
            ['base_language',  compact('configs'),    '他言語設定'],
            ['base_error',     compact('configs'),    'エラー設定'],
            ['base_analytics', compact('configs'),    'アクセス解析'],
            ['base_favicon',   compact('configs'),    'ファビコン'],
            ['base_wysiwyg',   compact('configs'),    'WYSIWYG設定'],
        ];
        $this->outputSection($pdf, $sections);

        // --- ページ管理

        // ページデータの取得(laravel-nestedset 使用)
        $return_obj = 'flat';
        $pages = Page::defaultOrderWithDepth($return_obj);

        // ページ権限を取得してGroup オブジェクトに保持する。
        $page_roles = PageRole::join('groups', 'groups.id', '=', 'page_roles.group_id')
                ->whereNull('groups.deleted_at')
                ->where('page_roles.role_value', 1)
                ->get();

        foreach ($pages as &$page) {
            $page->page_roles = $page_roles->where('page_id', $page->id);
        }

        // ページを追加
        $pdf->addPage();
        $pdf->Bookmark('ページ設定', 0, 0, '', '', array(0, 0, 0));

        // ページ設定
        $sections = [
            ['page',        compact('pages'), 'ページ設定'],
            ['page_limit',  compact('pages'), '制限関連'],
            ['page_design', compact('pages'), 'デザイン関連'],
            ['page_action', compact('pages'), '動作関連'],
        ];
        $this->outputSection($pdf, $sections);

        // --- フレーム管理

        // ページ深さは pages.depth を使うため、Page をメインにして Frame をJOIN しています。
        $frames = Page::select('pages.page_name', 'pages.depth', 'buckets.bucket_name', 'frames.*')
                       ->join('frames', 'pages.id', '=', 'frames.page_id')
                       ->leftJoin('buckets', 'frames.bucket_id', '=', 'buckets.id')
                       ->orderBy('pages._lft')
                       ->orderByRaw('FIELD(frames.area_id, 0, 1, 3, 4, 2)')
                       ->orderBy('frames.display_sequence')
                       ->get();

        // フレーム設定
        $pdf->addPage();
        $pdf->Bookmark('フレーム設定', 0, 0, '', '', array(0, 0, 0));

        // フレーム設定
        $sections = [
            ['frame',        compact('frames'), 'フレーム基本情報'],
            ['frame_data',   compact('frames'), 'フレームデータ情報'],
            ['frame_design', compact('frames'), 'フレームデザイン情報'],
            ['frame_limit',  compact('frames'), 'フレーム制限情報'],
        ];
        $this->outputSection($pdf, $sections);

        // --- ユーザ管理

        // ユーザ設定
        $pdf->addPage();
        $pdf->Bookmark('ユーザ設定', 0, 0, '', '', array(0, 0, 0));

        $columns_sets = UsersColumnsSet::get();

        // フレーム設定
        $sections = [
            ['user_regist', compact('configs', 'columns_sets'), '自動ユーザ登録設定'],
        ];
        $this->outputSection($pdf, $sections);

        // --- グループ管理

        $groups = Group::select('groups.id', 'groups.name', DB::raw("count(group_users.id) as group_users_count"))
                       ->join('group_users', 'group_users.group_id', '=', 'groups.id')
                       ->groupBy('groups.id', 'groups.name')
                       ->get();

        // グループ設定
        $pdf->addPage();
        $pdf->Bookmark('グループ設定', 0, 0, '', '', array(0, 0, 0));

        // グループ設定
        $sections = [
            ['group_list', compact('groups'), 'グループ一覧'],
        ];
        $this->outputSection($pdf, $sections);

        // --- セキュリティ管理

        $login_permits = ConfigsLoginPermits::orderBy('apply_sequence')->get();

        // HTML記述制限
        $purifiers = config('cc_role.CC_HTMLPurifier_ROLE_LIST');

        // Config テーブルからHTML記述制限の取得
        // Config テーブルにデータがあれば、配列を上書きする。
        // 初期状態ではConfig テーブルはなく、cc_role.CC_HTMLPurifier_ROLE_LIST を初期値とするため。
        $config_purifiers = Configs::where('category', 'html_purifier')->get();
        foreach ($config_purifiers as $config_purifier) {
            if (array_key_exists($config_purifier->name, $purifiers)) {
                $purifiers[$config_purifier->name] = $config_purifier->value;
            }
        }

        // セキュリティ管理
        $pdf->addPage();
        $pdf->Bookmark('セキュリティ管理', 0, 0, '', '', array(0, 0, 0));

        // ログイン制限
        $sections = [
            ['security_login',    compact('login_permits'), 'ログイン制限'],
            ['security_purifier', compact('purifiers'),     'HTML記述制限'],
        ];
        $this->outputSection($pdf, $sections);

        // --- プラグイン管理

        $plugins = Plugins::orderBy('display_sequence')->get();

        // プラグイン管理
        $pdf->addPage();
        $pdf->Bookmark('プラグイン管理', 0, 0, '', '', array(0, 0, 0));

        // ログイン制限
        $sections = [
            ['plugin_list', compact('plugins'), 'プラグイン一覧'],
        ];
        $this->outputSection($pdf, $sections);

        // --- システム管理

        // システム管理
        $pdf->addPage();
        $pdf->Bookmark('システム管理', 0, 0, '', '', array(0, 0, 0));

        // ログイン制限
        $sections = [
            ['system_server', compact('configs'), 'サーバ設定'],
            ['system_log',    compact('configs'), 'エラーログ設定'],
        ];
        $this->outputSection($pdf, $sections);

        // --- API管理

        $api_secrets = ApiSecret::orderBy('id')->get();
        $document_secret_name = $request->document_secret_name;

        // API管理
        $pdf->addPage();
        $pdf->Bookmark('API管理', 0, 0, '', '', array(0, 0, 0));

        // API管理
        $sections = [
            ['api_list', compact('api_secrets', 'document_secret_name'), 'Secret Code 一覧'],
        ];
        $this->outputSection($pdf, $sections);

        // --- メッセージ管理

        // メッセージ管理
        $pdf->addPage();
        $pdf->Bookmark('メッセージ管理', 0, 0, '', '', array(0, 0, 0));

        // メッセージ管理
        $sections = [
            ['massage_first', compact('configs'), '初回確認メッセージ'],
        ];
        $this->outputSection($pdf, $sections);

        // --- 外部認証
        $document_auth_netcomons2_admin_password = $request->document_auth_netcomons2_admin_password;

        // 外部認証
        $pdf->addPage();
        $pdf->Bookmark('外部認証', 0, 0, '', '', array(0, 0, 0));

        // 外部認証
        $sections = [
            ['auth_base',        compact('configs'), '認証設定'],
            ['auth_ldap',        compact('configs'), 'LDAP認証'],
            ['auth_shibboleth',  compact('configs'), 'Shibboleth認証'],
            ['auth_netcommons2', compact('configs', 'document_auth_netcomons2_admin_password'), 'NetCommons2認証'],
        ];
        $this->outputSection($pdf, $sections);

        // --- 外部サービス設定

        // 外部サービス設定
        $pdf->addPage();
        $pdf->Bookmark('外部サービス設定', 0, 0, '', '', array(0, 0, 0));

        // 外部サービス設定
        $sections = [
            ['service_base',  compact('configs'), 'WYSIWYG設定'],
            ['service_pdf',   compact('configs'), 'PDFアップロード'],
            ['service_face',  compact('configs'), 'AI顔認識'],
        ];
        $this->outputSection($pdf, $sections);

        // --- アップロードファイル

        // アップロードファイル
        $pdf->addPage();
        $pdf->Bookmark('アップロードファイル', 0, 0, '', '', array(0, 0, 0));

        // アップロードファイル
        $sections = [
            ['upload_userfile', compact('configs'), 'ユーザディレクトリ一覧'],
        ];
        $this->outputSection($pdf, $sections);

        // --- テーマ管理

        // Users テーマディレクトリの取得
        $tmp_dirs = File::directories(public_path() . '/themes/Users/');
        $dirs = array();
        foreach ($tmp_dirs as $tmp_dir) {
            // テーマ設定ファイル取得
            $theme_inis = FileUtils::parseIniFile(public_path() . '/themes/Users/' . basename($tmp_dir) . '/themes.ini');
            $theme_name = '';
            if (!empty($theme_inis) && array_key_exists('theme_name', $theme_inis)) {
                $theme_name = $theme_inis['theme_name'];
            }

            $dirs[basename($tmp_dir)] = array('dir' => basename($tmp_dir), 'theme_name' => $theme_name);
        }
        asort($dirs);  // ディレクトリが名前に対して逆順になることがあるのでソートしておく。

        // テーマ管理
        $pdf->addPage();
        $pdf->Bookmark('テーマ管理', 0, 0, '', '', array(0, 0, 0));

        // テーマ管理
        $sections = [
            ['theme_user', compact('dirs'), 'ユーザ・テーマ'],
        ];
        $this->outputSection($pdf, $sections);

        // --- ログ管理

        // ログ管理
        $pdf->addPage();
        $pdf->Bookmark('ログ管理', 0, 0, '', '', array(0, 0, 0));

        // ログ管理
        $sections = [
            ['log_main', compact('configs'), 'ログ設定'],
        ];
        $this->outputSection($pdf, $sections);

        // --- 祝日管理

        $holidays = Holiday::orderBy('holiday_date', 'asc')->get();

        // 祝日管理
        $pdf->addPage();
        $pdf->Bookmark('祝日管理管理', 0, 0, '', '', array(0, 0, 0));

        // 祝日管理
        $sections = [
            ['holiday_main', compact('holidays'), '変更内容一覧'],
        ];
        $this->outputSection($pdf, $sections);



        // --- 移行データチェック出力
        $MigrationMapping = MigrationMapping::count();
        $Migrationoutput_flag = false;
        if ($MigrationMapping && $this->canDbConnectNc2()) {
            $Migrationoutput_flag = true;
            // NC2 のページデータ
            $nc2_pages_query = Nc2Page::where('private_flag', 0)        // 0:プライベートルーム以外
                                      ->where('root_id', '<>', 0)
                                      ->where('display_sequence', '<>', 0);
            $nc2_pages = $nc2_pages_query->orderBy('space_type')
                                         ->orderBy('thread_num')
                                         ->orderBy('display_sequence')
                                         ->get();
            $nc2_sort_pages = array();
            foreach ($nc2_pages as $nc2_page) {
                $nc2_page->route_path = $this->getRouteStr($nc2_page, $nc2_sort_pages);
                $nc2_sort_pages[$this->getRouteStr($nc2_page, $nc2_sort_pages, true)] = $nc2_page;
            }
            // 経路探索の文字列（キー）でソート
            ksort($nc2_sort_pages);
            // ページ
            $mg_sort_pages = $nc2_sort_pages;

            // NC2 の日誌データ
            $nc2_journals = Nc2Journal::select('journal.*', 'page_rooms.space_type')
                ->join('pages as page_rooms', function ($join) {
                    $join->on('page_rooms.page_id', '=', 'journal.room_id')
                        ->whereColumn('page_rooms.page_id', 'page_rooms.room_id')
                        ->whereIn('page_rooms.space_type', [Nc2Page::space_type_public, Nc2Page::space_type_group])
                        ->where('page_rooms.room_id', '!=', 2);        // 2:グループスペースを除外（枠だけでグループルームじゃないので除外）
                })
                ->orderBy('journal.journal_id')
                ->get();
            foreach ($nc2_journals as &$nc2_journal) {
                $nc2_journal_posts = Nc2JournalPost::where('journal_id', $nc2_journal->journal_id)->orderBy('post_id')->get();
                $nc2_journal->count = $nc2_journal_posts->count();
                $nc2_journal->blog_name = $nc2_journal->journal_name;
            }
            // ブログ
            $mg_blogs = $nc2_journals;

            // NC2 汎用DBデータ
            $nc2_multidatabases = Nc2Multidatabase::select('multidatabase.multidatabase_id', 'multidatabase.multidatabase_name', 'multidatabase_content.content_id')
                ->leftJoin('multidatabase_content', 'multidatabase_content.multidatabase_id', '=', 'multidatabase.multidatabase_id')
                ->orderBy('multidatabase.multidatabase_id')
                ->get();
            $tmp_multidatabase = [];
            foreach ($nc2_multidatabases as $nc2_multidatabase) {
                $tmp_multidatabase[$nc2_multidatabase->multidatabase_id]['multidatabase_name'] = $nc2_multidatabase->multidatabase_name;
                $tmp_multidatabase[$nc2_multidatabase->multidatabase_id]['content'][] = $nc2_multidatabase->content_id;
            }
            $ret_multidatabase = [];
            foreach ($tmp_multidatabase as $multidatabase_id => $nc2_multidatabase) {
                $tmp_obj = collect();
                $tmp_obj->multidatabase_id = $multidatabase_id;
                $tmp_obj->multidatabase_name = $nc2_multidatabase['multidatabase_name'];
                $tmp_obj->multidatabase_content_count = count($nc2_multidatabase['content']);
                $ret_multidatabase[] = $tmp_obj;
            }
            $nc2_multidatabases = collect($ret_multidatabase);
            // データベース
            $mg_multidatabases = $nc2_multidatabases;

            // NC2 の会員データ
            $nc2_users = Nc2User::select('users.login_id', 'users.handle', 'authorities.role_authority_name')
            ->Join('authorities', 'authorities.role_authority_id', '=', 'users.role_authority_id')
            ->orderBy('users.insert_time')
            ->get();
            foreach ($nc2_users as &$nc2_user) {
                switch ($nc2_user->role_authority_name) {
                    case '_AUTH_SYSADMIN_NAME':
                        $nc2_user->role_authority_name = 'システム管理者';
                        break;
                    case '_AUTH_CHIEF_NAME':
                        $nc2_user->role_authority_name = '主担';
                        break;
                    case '_AUTH_MODERATE_NAME':
                        $nc2_user->role_authority_name = 'モデレータ';
                        break;
                    case '_AUTH_GENERAL_NAME':
                        $nc2_user->role_authority_name = '一般';
                        break;
                    case '_AUTH_GUEST_NAME':
                        $nc2_user->role_authority_name = 'ゲスト';
                        break;
                }
            }
            //会員
            $mg_users = $nc2_users;
        }


        if ($MigrationMapping && $this->canDbConnectNc3()) {
            $Migrationoutput_flag = true;
            // NC3 のページデータ

            $nc3_pages_query = Nc3Page::
                select('pages.*', 'rooms.space_id', 'rooms.page_id_top', 'pages_languages.name as page_name', 'pages_languages.language_id')
                ->join('rooms', function ($join) {
                    $join->on('rooms.id', '=', 'pages.room_id')
                        ->where('rooms.space_id', '!=', Nc3Space::PRIVATE_SPACE_ID); // プライベートルーム以外
                })
                ->join('pages_languages', function ($join) {
                    $join->on('pages_languages.page_id', '=', 'pages.id');
                })
                ->join('languages', function ($join) {
                    $join->on('languages.id', '=', 'pages_languages.language_id')
                        ->where('languages.is_active', 1);  // 使用言語（日本語・英語）で有効な言語を取得
                })
                ->whereNotNull('pages.root_id');
            $nc3_pages_query->orderBy('pages_languages.language_id');
            $older_than_nc3_2_0 = true;
            if ($older_than_nc3_2_0) {
                // nc3.2.0より古い場合は、sort_key が無いため parent_id, lft でソートすると、ページの並び順を再現できた。
                $nc3_pages_query->orderBy('pages.lft');
            } else {
                // 通常
                $nc3_pages_query->orderBy('pages.sort_key')
                                ->orderBy('rooms.sort_key');
            }
            $nc3_pages = $nc3_pages_query->get();
            // ページ
            $mg_sort_pages = $nc3_pages;

            // NC3ブログ
            $nc3_blogs = Nc3Blog::select('blogs.*', 'blogs.name AS blog_name', 'blocks.key as block_key', 'blocks.room_id', 'rooms.space_id')
                ->join('blocks', function ($join) {
                    $join->on('blocks.id', '=', 'blogs.block_id')
                        ->where('blocks.plugin_key', 'blogs');
                })
                ->join('rooms', function ($join) {
                    $join->on('rooms.id', '=', 'blocks.room_id')
                        ->whereIn('rooms.space_id', [Nc3Space::PUBLIC_SPACE_ID, Nc3Space::COMMUNITY_SPACE_ID]);
                })
                ->orderBy('blogs.id')
                ->get();
            // 使用言語（日本語・英語）で有効な言語を取得
            $language_ids = Nc3Language::where('is_active', 1)->pluck('id');
            // NC3ブログのループ
            foreach ($nc3_blogs as $nc3_blog) {
                // NC3日誌の記事
                $nc3_blog_posts = Nc3BlogEntry::where('block_id', $nc3_blog->block_id)
                    ->where('is_latest', 1)
                    ->whereIn('language_id', $language_ids)
                    ->orderBy('id')
                    ->get();
                $nc3_blog->count = count($nc3_blog_posts);
            }
            // ブログ
            $mg_blogs = $nc3_blogs;

            // NC3汎用データベース（multidatabases）
            $nc3_multidatabases_query = Nc3Multidatabase::select('multidatabases.*', 'blocks.key as block_key', 'blocks.room_id', 'rooms.space_id')
                ->join('blocks', function ($join) {
                    $join->on('blocks.id', '=', 'multidatabases.block_id')
                        ->where('blocks.plugin_key', 'multidatabases');
                })
                ->join('rooms', function ($join) {
                    $join->on('rooms.id', '=', 'blocks.room_id')
                        ->whereIn('rooms.space_id', [Nc3Space::PUBLIC_SPACE_ID, Nc3Space::COMMUNITY_SPACE_ID]);
                })
                ->orderBy('multidatabases.id');
            $nc3_multidatabases = $nc3_multidatabases_query->get();
            // NC3汎用データベース（Multidatabase）のループ
            foreach ($nc3_multidatabases as $nc3_multidatabase) {
                // NC3汎用データベースのデータ
                $nc3_multidatabase_contents = Nc3MultidatabaseContent::where('multidatabase_key', $nc3_multidatabase->key)
                    ->where('is_latest', 1)
                    ->orderBy('id')
                    ->get();
                $nc3_multidatabase->multidatabase_id = $nc3_multidatabase->block_key;
                $nc3_multidatabase->multidatabase_name = $nc3_multidatabase->name;
                $nc3_multidatabase->multidatabase_content_count = count($nc3_multidatabase_contents);
            }
            // データベース
            $mg_multidatabases = $nc3_multidatabases;

            // NC3 の会員データ
            $nc3_users_query = Nc3User::select('users.username AS login_id', 'users.handlename AS handle', 'users.role_key')->where('username', '<>', '');
            $nc3_users = $nc3_users_query->orderBy('users.created')->get();
            foreach ($nc3_users as &$nc3_user) {
                switch ($nc3_user->role_key) {
                    case 'system_administrator':
                        $nc3_user->role_authority_name = 'システム管理者';
                        break;
                    case 'administrator':
                        $nc3_user->role_authority_name = '主担';
                        break;
                    case 'common_user':
                        $nc3_user->role_authority_name = '一般';
                        break;
                    case 'guest_user':
                        $nc3_user->role_authority_name = 'ゲスト';
                        break;
                }
            }

            //会員
            $mg_users = $nc3_users;
        }

        // Connect移行後のデータ
        if ($Migrationoutput_flag) {
            // Connect-CMSの会員データ
            $users = User::select('users.id', 'users.userid', 'users.name')
                ->orderBy('users.id')
                ->get();
            $users_roles = [];
            foreach ($users as &$user) {
                $users_roles = UsersRoles::select('users_roles.role_name')
                    ->where('users_roles.users_id', '=', $user->id)
                    ->where('users_roles.target', '=', 'base')
                    ->orderBy('users_roles.id')
                    ->get();
                $tmp_user_role = [];
                foreach ($users_roles as $users_role) {
                    $tmp_user_role[] = $users_role->role_name;
                }
                $role_data = config('cc_role.CC_ROLE_LIST');
                $str_role_names = implode('<br/>', $tmp_user_role);
                if ($str_role_names != '') {
                    $user->str_role_name = str_replace(array_keys($role_data), array_values($role_data), $str_role_names);
                } else {
                    $user->str_role_name = 'ゲスト';
                }
            }
            // Connect-CMSのデータベースデータ
            $databases = Databases::select('databases.databases_name', DB::raw("count(databases_inputs.id) as databases_inputs_count"))
                ->leftJoin('databases_inputs', 'databases_inputs.databases_id', '=', 'databases.id')
                ->groupBy('databases.id', 'databases.databases_name')
                ->orderBy('databases.id')
                ->get();
            // Connect-CMSのブログデータ
            $blogs = Blogs::select('blogs.blog_name', DB::raw("count(blogs_posts.id) as blogs_posts_count"))
                ->leftJoin('blogs_posts', 'blogs_posts.blogs_id', '=', 'blogs.id')
                ->groupBy('blogs.id', 'blogs.blog_name')
                ->orderBy('blogs.id')
                ->get();
            // Connect-CMSのページデータ
            // ページデータの取得(laravel-nestedset 使用)
            $return_obj = 'flat';
            $pages = Page::defaultOrderWithDepth($return_obj);

            // 移行データ
            $pdf->addPage();
            $pdf->Bookmark('移行データ', 0, 0, '', '', array(0, 0, 0));
            $sections = [
                ['migrate_main', compact(
                    'mg_sort_pages', 'pages',
                    'mg_blogs', 'blogs',
                    'mg_multidatabases', 'databases',
                    'mg_users', 'users',
                ), '移行データ一覧'],
            ];
            $this->outputSection($pdf, $sections);
        }

        if ($request->document_link_check == 1) {
            /* リンク切れチェック */
            /* 固定記事の表示設定されているリンクのみをチェックする */
            $contents = Contents::select('contents.content_text', 'contents.content2_text', 'pages.page_name', 'frames.frame_title')
                ->join('frames', 'contents.bucket_id', '=', 'frames.bucket_id')
                ->join('pages', 'pages.id', '=', 'frames.page_id')
                ->where('status', StatusType::active)
                ->orderBy('pages._lft')
                ->get();
            $link_error_list_href = [];
            $link_error_list_src = [];
            foreach ($contents as $content) {
                $checked_list = $this->checkLink($content->content_text, $content->page_name, $content->frame_title);
                if ($checked_list) {
                    $link_error_list_href = array_merge($link_error_list_href, $checked_list);
                }
                $checked_list = $this->checkLink($content->content_text, $content->page_name, $content->frame_title, 'src');
                if ($checked_list) {
                    $link_error_list_src = array_merge($link_error_list_src, $checked_list);
                }
                $checked_list = $this->checkLink($content->content2_text, $content->page_name, $content->frame_title);
                if ($checked_list) {
                    $link_error_list_href = array_merge($link_error_list_href, $checked_list);
                }
                $checked_list = $this->checkLink($content->content2_text, $content->page_name, $content->frame_title, 'src');
                if ($checked_list) {
                    $link_error_list_src = array_merge($link_error_list_src, $checked_list);
                }
            }

            // リンク切れチェック
            $pdf->addPage();
            $pdf->Bookmark(Lang::get('messages.content_url_broken_link_check'), 0, 0, '', '', array(0, 0, 0));
            // リンク切れチェック
            $sections = [
                ['check_link', compact(
                    'link_error_list_src',
                    'link_error_list_href',
                ), Lang::get('messages.content_url_broken_link_check') . '一覧'],
            ];
            $this->outputSection($pdf, $sections);
        }

        // --- 問い合わせ先

        // 問い合わせ先ページを追加
        $pdf->addPage();

        // 問い合わせ先
        $pdf->writeHTML(view('plugins.manage.site.pdf.contact', compact('configs'))->render(), false);
        $pdf->Bookmark('お問い合わせ先', 0, 0, '', '', array(0, 0, 0));

        // 目次ページの追加
        $pdf->addTOCPage();

        // write the TOC title
        $pdf->SetFont('ipaexg', 'B', 28);
        $pdf->MultiCell(0, 0, 'Webサイト設計書　目次', 0, 'C', 0, 1, '', 30, true, 0);
        $pdf->Ln();

        $pdf->SetFont('ipaexg', '', 12);

        // add a simple Table Of Content at first page
        // (check the example n. 59 for the HTML version)
        $pdf->addTOC(2, 'ipaexg', '.', 'INDEX', 'B', array(0, 0, 0));

        // end of TOC page
        $pdf->endTOCPage();

        // 目次 --------------------/

        $disposition = ($request->filled('disposition') && $request->disposition == 'inline') ? 'I' : 'D';

        // 出力 ( D：Download, I：Inline )
        $pdf->output('SiteDocument-' . $output->get('base_site_name') . '.pdf', $disposition);
        return redirect()->back();
    }

    /**
     * NC2のDBに接続できるか
     */
    private function canDbConnectNc2() : bool
    {
        try {
            DB::connection('nc2')->getPdo();
            // 接続成功
            return true;
        } catch (\PDOException $e) {
            // 接続失敗
            return false;
        }
    }

    /**
     * NC3のDBに接続できるか
     */
    private function canDbConnectNc3() : bool
    {
        try {
            DB::connection('nc3')->getPdo();
            // 接続成功
            return true;
        } catch (\PDOException $e) {
            // 接続失敗
            return false;
        }
    }

    /**
     * 引数の$htmlからURLを抽出、HTTPレスポンスチェックを行い、レスポンスに問題のあるURLを配列にして返す
     *
     * @param string|null $html
     * @param string $page_name
     * @param string|null $frame_title
     * @param string|null $attr
     * @return array
     */
    private function checkLink(?string $html, string $page_name, ?string $frame_title, ?string $attr = 'href') : array
    {
        $ret = [];

        // チェック対象が空ならチェックしない
        // preg_match_all()の第2引数がnullだとこける（PHP8.1～
        if (empty($html)) {
            return $ret;
        }

        if (preg_match_all('/'. $attr.'="(.*?)"/', $html, $m)) {
            foreach ($m[1] as $url) {
                $url_display_pdf = $url;
                if (preg_match('#^\##', $url)) {
                    // #始まり（ページ内ジャンプやJSトリガー等）はスキップする
                    continue;
                }
                if (preg_match('#^/#', $url)) {
                    // 内部リンクの場合はベースURLを補完
                    $url = url('/') . $url;
                }
                if (!in_array($url, $this->not_broken_links)) {
                    // URLホワイトリストに存在しないURLはレスポンスチェック
                    $ch = curl_init($url);
                    curl_setopt_array($ch, array(
                        CURLOPT_HEADER => true,
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT => 10,
                        CURLOPT_USERAGENT => $_SERVER['HTTP_USER_AGENT'],
                        CURLOPT_NOBODY => true,
                    ));
                    $data = curl_exec($ch);
                    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);
                    if ('20' == substr($status, 0, 2) || '30' == substr($status, 0, 2)) {
                        // 問題なし（20X or 30X）と判定したURLはホワイトリストへ格納
                        $this->not_broken_links[] = $url;
                    } else {
                        // 問題ありなら返却配列へ格納
                        $ret[] = [
                            'page_name' => $page_name,
                            'frame_title' => $frame_title,
                            'url' => $url_display_pdf,
                            'http_status' => $status,
                        ];
                    }
                }
            }
        }
        return $ret;
    }

    /**
     * 経路探索キーの取得（作成）
     */
    private function getRouteStr($nc2_page, $nc2_sort_pages, $get_display_sequence = false)
    {
        foreach ($nc2_sort_pages as $nc2_sort_page_key => $nc2_sort_page) {
            if ($nc2_sort_page->page_id == $nc2_page->parent_id) {
                if ($get_display_sequence) {
                    return $nc2_sort_page_key . '_' . $this->zeroSuppress($nc2_page->display_sequence);
                } else {
                    return $nc2_sort_page->route_path . '_' . $this->zeroSuppress($nc2_page->page_id);
                }
            }
        }
        if ($get_display_sequence) {
            return $this->getRouteBlockLangStr($nc2_page->lang_dirname) . $this->zeroSuppress($nc2_page->root_id) . '_' . $this->zeroSuppress($nc2_page->display_sequence);
        } else {
            return $this->getRouteBlockLangStr($nc2_page->lang_dirname) . $this->zeroSuppress($nc2_page->root_id) . '_' . $this->zeroSuppress($nc2_page->page_id);
        }
    }

    /**
     * 多言語化判定（日本語）
     */
    private function checkLangDirnameJpn($lang_dirname)
    {
        /* 日本語（とgroupルーム等は空）の場合はtrue */
        if ($lang_dirname == "japanese" || $lang_dirname == "") {
            return true;
        }
        return false;
    }

    /**
     * 多言語化対応文字列返却
     */
    private function getRouteBlockLangStr($lang_dirname)
    {
        if ($this->checkLangDirnameJpn($lang_dirname)) {
            return 'r';
        }
        return $lang_dirname;
    }

    /**
     * ID のゼロ埋め
     */
    private function zeroSuppress($id, $size = 4)
    {
        // ページID がとりあえず、1万ページ未満で想定。
        // ここの桁数を上げれば、さらに大きなページ数でも処理可能
        $size_str = sprintf("%'.02d", $size);

        return sprintf("%'." . $size_str . "d", $id);
    }

    /**
     * 使用容量
     *
     * @return view
     * @method_title 使用容量
     * @method_desc ファイルの使用量を確認できます。
     * @method_detail Connect-CMSで使用しているファイル容量を確認できます。
     */
    public function total($request, $id = null)
    {
        // 総使用量を取得
        $total = FileUtils::getTotalUsageFormatted(base_path());

        return view('plugins.manage.site.total', [
            "function"    => __FUNCTION__,
            "plugin_name" => "site",
            "total"       => $total,
        ]);
    }
}
