<?php

namespace App\Utilities\Request;

use App\Models\Core\Configs;

/**
 * リクエスト関連
 *
 * @author 牟田口 満 <mutaguchi@opensource-workshop.jp>
 * @copyright OpenSource-WorkShop Co.,Ltd. All Rights Reserved
 * @package Utilities
 */
class RequestUtils
{
    /**
     * botチェック
     */
    public static function isBot($request): bool
    {
        $configs = $request->attributes->get('configs', collect());
        $keywords = Configs::getConfigsValue($configs, 'bot_user_agent_keywords', '');

        $user_agent = (string)$request->header('User-Agent');
        $treat_empty_as_bot = (string)Configs::getConfigsValue($configs, 'bot_treat_empty_user_agent_as_bot', '1') === '1';

        return BotDetector::isBot($user_agent, BotDetector::normalizeKeywords((string)$keywords), $treat_empty_as_bot);
    }
}
