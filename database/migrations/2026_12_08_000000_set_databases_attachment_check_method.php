<?php

use App\Enums\DatabaseColumnType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class SetDatabasesAttachmentCheckMethod extends Migration
{
    public function up()
    {
        // 同じプラグイン名で保存されるWYSIWYGのファイルと区別する。
        $attachment_ids = DB::table('databases_input_cols')
            ->join('databases_columns', 'databases_columns.id', '=', 'databases_input_cols.databases_columns_id')
            ->whereIn('databases_columns.column_type', [DatabaseColumnType::file, DatabaseColumnType::image, DatabaseColumnType::video])
            ->select('databases_input_cols.value');

        DB::table('uploads')
            ->where('plugin_name', 'databases')
            ->whereNull('check_method')
            ->whereIn(DB::raw('CAST(uploads.id AS CHAR)'), $attachment_ids)
            ->update(['check_method' => 'canDownloadAttachment']);
    }

    public function down()
    {
        DB::table('uploads')
            ->where('plugin_name', 'databases')
            ->where('check_method', 'canDownloadAttachment')
            ->update(['check_method' => null]);
    }
}
