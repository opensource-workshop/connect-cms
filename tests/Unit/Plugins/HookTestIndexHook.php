<?php

namespace App\PluginsOption\Hook\User\HookTest;

class HookTestIndexHook
{
    public function hook($request, $page_id, $frame_id, $id)
    {
        return [$request, $page_id, $frame_id, $id];
    }
}
