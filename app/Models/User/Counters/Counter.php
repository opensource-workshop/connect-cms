<?php

namespace App\Models\User\Counters;

use App\Models\Common\Buckets;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

use App\UserableNohistory;

class Counter extends Model
{
    // 論理削除
    use SoftDeletes;

    // 保存時のユーザー関連データの保持（履歴なしUserable）
    use UserableNohistory;

    // 更新する項目の定義
    protected $fillable = [
        'bucket_id',
        'name',
    ];

    public function scopeWithCounterBucket($query)
    {
        return $query->whereIn('counters.bucket_id', Buckets::select('id')->where('plugin_name', 'counters'));
    }
}
