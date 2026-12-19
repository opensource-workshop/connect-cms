<?php

namespace App\Enums;

/**
 * サイト内検索のフレーム設定項目
 */
final class SearchsFrameConfig extends EnumsBase
{
    const searchs_destination_frame = 'searchs_destination_frame';

    const enum = [
        self::searchs_destination_frame => '検索後の遷移先',
    ];
}
