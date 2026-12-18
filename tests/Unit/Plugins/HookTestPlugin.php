<?php

namespace App\PluginsOption\User\HookTest;

use App\PluginsOption\User\UserPluginOptionBase;

class HookTestPlugin extends UserPluginOptionBase
{
    public function __construct()
    {
        $this->page = (object) ['id' => 10, 'theme' => 'Default'];
        $this->frame = (object) ['id' => 20];
    }

    protected function getViewPath($blade_name)
    {
        return 'errors.403_inframe';
    }
}
