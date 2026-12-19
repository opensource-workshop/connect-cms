<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/
/*
    [URL ルール]
    コアURL          /core/{action_type(frame等)}/{action}/{page_id?}/{frame_id?}
    管理画面URL      /manage/{plugin_name}/{action?}/{id?}
    一般画面URL      /plugin/{plugin_name}/{action}/{page_id?}/{id?}

    [action_type | plugin_name] クラス名。インスタンスの生成で使用する。
    [action] メソッド名。そのメソッドを呼び出す。
*/

// 認証系アクション
// Auth::routes();
Route::get(config('connect.LOGIN_PATH'), 'Auth\LoginController@showLoginForm')->name('show_login_form');
Route::post(config('connect.LOGIN_PATH'), 'Auth\LoginController@login')->name('login');
Route::post('logout', 'Auth\LoginController@logout')->name('logout');
// shibbolth認証
Route::get(config('cc_shibboleth_config.login_path', 'secure'), 'Auth\LoginController@shibboleth')->name('shibboleth.login');

Route::get('/password/reset', 'Auth\ForgotPasswordController@showLinkRequestForm')->name('password.request');
Route::post('/password/email', 'Auth\ForgotPasswordController@sendResetLinkEmail')->name('password.email');
Route::get('/password/reset/{token}', 'Auth\ResetPasswordController@showResetForm')->name('password.reset');
Route::post('/password/reset', 'Auth\ResetPasswordController@reset')->name('password.resetpost');

//ユーザー登録
Route::get('register', 'Auth\RegisterController@showRegistrationForm')->name('show_register_form');
Route::post('register_re_display', 'Auth\RegisterController@reShowRegistrationForm')->name('show_register_form.re_show');

// システム管理者 or ユーザ管理者の場合、OK
//Route::group(['middleware' => ['auth', 'can:system_user-admin']], function () {
    //Route::post('register', 'Auth\RegisterController@register');
    Route::post('register', 'Auth\RegisterController@register')->name('register');
//});

// ユーザ仮登録ONのトークンを使った本登録の確定画面
Route::get('register/confirmToken/{id}/{token}', 'Auth\RegisterController@confirmToken')->name('register.confirmToken');
Route::post('register/storeToken/{id}/{token}', 'Auth\RegisterController@storeToken')->name('register.storeToken');

// テスト用アクション
//Route::get('/test/{language}/{any}', 'Core\TestController@invokeGet')->where('any', '.*');
//Route::post('/test/{id?}', 'Core\TestController@invokePost');

// 画面サイズを選択できるプレビューモード
Route::get('/core/preview/{page_id}', 'Core\PreviewController@show')
    ->where('page_id', '[1-9][0-9]*')
    ->name('preview.device');

// 不正なプレビューURLを汎用コアルートへ流さず404にする
Route::get('/core/preview/{invalid_path?}', 'Core\PreviewController@notFound')
    ->where('invalid_path', '.*');

// コアのget処理(Frame関係)
Route::get('/core/{action_type}/{action}/{page_id?}/{frame_id?}', 'Core\ClassController@invokeGetCore')->name('get_core');

// コアのpost処理(Frame関係)
Route::post('/core/{action_type}/{action}/{page_id?}/{frame_id?}/{arg?}', 'Core\ClassController@invokePostCore')->name('post_core');

// 再生回数のカウント
Route::post('/api/uploads/play/{id}', 'Core\UploadController@playCount')->name('post_api_uploads_play');

// コアのAPI処理
Route::get('/api/{plugin_name}/{action}/{arg1?}/{arg2?}/{arg3?}/{arg4?}/{arg5?}', 'Core\ApiController@invokeApi')->name('get_api');
Route::post('/api/{plugin_name}/{action}/{arg1?}/{arg2?}/{arg3?}/{arg4?}/{arg5?}', 'Core\ApiController@invokeApi')->name('post_api');

// 管理画面getアクション：管理画面用のクラスをURL をもとに、ClassController で呼び出す。
Route::get('/manage/{plugin_name}/{action?}/{id?}/{sub_id?}', 'Core\ClassController@invokeGetManage')->name('get_manage');

// 管理画面postアクション
Route::post('/manage/{plugin_name}/{action?}/{id?}', 'Core\ClassController@invokePostManage')->name('post_manage');

// マイページ画面getアクション：マイページ画面用のクラスをURL をもとに、MypageController で呼び出す。
Route::get('/mypage/{plugin_name?}/{action?}/{id?}/{sub_id?}', 'Core\MypageController@invokeGetMypage')->name('get_mypage');

// マイページ画面postアクション
Route::post('/mypage/{plugin_name?}/{action?}/{id?}', 'Core\MypageController@invokePostMypage')->name('post_mypage');

// 一般プラグインの表示系アクション
Route::get('/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePost')->name('get_plugin');

// 一般プラグインの更新系アクション（画面がある場合）
Route::post('/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePost')->name('post_plugin');

// 一般プラグインのJSONレスポンスアクション
Route::get('/json/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokeGetJson')->name('get_json');
Route::post('/json/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokeGetJson')->name('post_json');

// 一般プラグインの更新系アクション（リダイレクトする場合）
Route::post('/redirect/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePostRedirect')->name('post_redirect');
Route::get('/redirect/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePostRedirect')->name('get_redirect');

// 一般プラグインのダウンロード系アクション
Route::post('/download/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePostDownload')->name('post_download');
Route::get('/download/plugin/{plugin_name}/{action}/{page_id?}/{frame_id?}/{id?}', 'Core\DefaultController@invokePostDownload')->name('get_download');

// CSS の取得アクション
Route::get('/file/css/site.css', 'Core\UploadController@getSiteCss')->name('get_site_css');
Route::get('/file/css/page/{page_id?}.css', 'Core\UploadController@getPageCss')->name('get_page_css');

// アップロードファイルの保存アクション
Route::post('/upload/{method?}', 'Core\UploadController@postInvoke')->name('post_upload');

// アップロードファイルの取得アクション
Route::get('/file/user/{dir}/{filename}', 'Core\UploadController@getUserFile')->where('filename', '.*')->name('get_userfile');

// アップロードファイルの取得アクション
Route::get('/file/{id?}', 'Core\UploadController@getFile')->name('get_file');

// 言語切り替えアクション
Route::get('/language/{language_or_1stdir?}/{link_or_after2nd?}', 'Core\DefaultController@changeLanguage')->where('link_or_after2nd', '.*')->name('get_language');

// パスワード付きページのアクション
Route::match(['get', 'post'], '/password/{action}/{page_id}', 'Core\PasswordController@invoke')->name('password_input');

// 基本のアクション
// コアの画面処理や各プラグインの処理はここから呼び出す。
Route::get( '{all}', 'Core\DefaultController')->where('all', '.*')->name('get_all');
Route::post('{all}', 'Core\DefaultController')->where('all', '.*')->name('post_all');

// ログの書式
//\Log::debug($request->action);
