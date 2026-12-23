<?php

namespace Tests\Unit\Plugins;

use App\PluginsOption\Hook\User\HookTest\HookTestIndexHook;
use App\PluginsOption\User\HookTest\HookTestPlugin;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * オプションプラグインの表示における Hook の呼び出しと戻り値の受け渡しを検証する。
 */
class UserPluginBaseHookTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once __DIR__ . '/HookTestPlugin.php';
        require_once __DIR__ . '/HookTestIndexHook.php';
    }

    /**
     * アクションに対応する Hook がリクエストと各 ID を受け取り、その結果がビューに渡る。
     */
    public function testOptionPluginPassesHookResultToView()
    {
        $plugin = new HookTestPlugin();
        $plugin->action = 'index';
        $plugin->request = Request::create('/');
        $plugin->id = 30;

        $view = $plugin->view('ignored');

        $this->assertSame([$plugin->request, 10, 20, 30], $view->getData()['hook']);
    }

    /**
     * 標準側にだけ対応する Hook があっても、オプションプラグインのビューには渡さない。
     */
    public function testOptionPluginCanCreateViewWithoutHook()
    {
        class_alias(HookTestIndexHook::class, 'App\Plugins\Hook\User\HookTest\HookTestShowHook');

        $plugin = new HookTestPlugin();
        $plugin->action = 'show';

        $this->assertArrayNotHasKey('hook', $plugin->view('ignored')->getData());
    }
}
