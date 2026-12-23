<?php

namespace App\Traits;

use App\Enums\StatusType;
use App\Models\Common\Frame;
use App\Models\Common\Uploads;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * 投稿本文から参照されているファイルのダウンロード可否を、投稿の公開状態で判定する
 */
trait CanDownloadByPostReference
{
    /**
     * @param Uploads $upload
     * @param array $def posts_table, bucket_table, bucket_fk, body_columns, has_posted_at
     * @return array [bool, string]
     * @see \App\Plugins\User\Forms\FormsPlugin::canDownload()
     * @see \App\Plugins\User\UserPluginBase::appendAuthWhereBase()
     */
    protected static function canDownloadByPostReference(Uploads $upload, array $def): array
    {
        // モデレータは一時保存・承認待ちの投稿のファイルも見られる（FormsPlugin::canDownload と同じ基準）
        if (Auth::check() && Auth::user()->can('role_article')) {
            return [true, 'OK'];
        }

        // ファイルのページに配置されている自プラグインのバケツに限定する
        $bucket_ids = Frame::where('page_id', $upload->page_id)
            ->where('plugin_name', $upload->plugin_name)
            ->pluck('bucket_id');

        // 「/file/12」が「/file/123」に一致しないよう、閉じる「"」まで含める
        $needle = '%/file/' . (int) $upload->id . '"%';

        $posts = $def['posts_table'];
        $buckets = $def['bucket_table'];

        $query = DB::table($posts)
            ->join($buckets, "{$buckets}.id", '=', "{$posts}.{$def['bucket_fk']}")
            ->whereIn("{$buckets}.bucket_id", $bucket_ids)
            ->whereNull("{$posts}.deleted_at")
            ->where(function ($q) use ($posts, $def, $needle) {
                foreach ($def['body_columns'] as $column) {
                    $q->orWhere("{$posts}.{$column}", 'like', $needle);
                }
            });

        if (Auth::check() && Auth::user()->can('role_approval')) {
            // 承認者
            //
            // 承認待ち記事のファイルも見れて、未来を含む公開記事のファイルも見れる（UserPluginBase::appendAuthWhereBase と同じ基準）
            $query->WhereIn("{$posts}.status", [StatusType::active, StatusType::approval_pending]);
        } elseif (Auth::check() && Auth::user()->can('role_reporter')) {
            // 編集者
            //
            $query->where(function ($query) use ($posts, $def) {
                $query->where("{$posts}.status", StatusType::active);

                if ($def['has_posted_at']) {
                    $query->where("{$posts}.posted_at", '<=', Carbon::now());
                }

                // 自分の全ステータス記事の取得（UserPluginBase::appendAuthWhereBase と同じ基準）
                $query->orWhere($posts . '.created_id', Auth::user()->id);
            });
        } else {
            // 未ログイン、ゲスト
            //
            $query->where("{$posts}.status", StatusType::active);

            if ($def['has_posted_at']) {
                $query->where("{$posts}.posted_at", '<=', Carbon::now());
            }
        }

        return $query->exists()
            ? [true, 'OK']
            : [false, '対象ファイルに対する権限なし'];
    }
}
