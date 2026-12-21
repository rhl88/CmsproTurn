<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 为 TURN 服务配置表补充基础字段 status（与 enabled 同步：0-停用 1-启用）。
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_turn_settings';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE) || Schema::hasColumn(self::TABLE, 'status')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->unsignedTinyInteger('status')
                ->default(1)
                ->after('id')
                ->comment('记录状态：0-停用 1-启用（与 enabled 同步）');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'status')) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) {
            $table->dropColumn('status');
        });
    }
};