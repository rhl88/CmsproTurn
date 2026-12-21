<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TURN 服务配置表（单行配置，id 固定为 1）。
 */
return new class extends Migration
{
    private const TABLE = 'app_cmspro_turn_settings';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedTinyInteger('enabled')->default(0)->comment('是否启用本机 TURN 服务：0-禁用 1-启用');
            $table->string('listen_host', 64)->default('0.0.0.0')->comment('监听地址，0.0.0.0 表示所有网卡');
            $table->unsignedInteger('listen_port')->default(3478)->comment('UDP/TCP 监听端口');
            $table->string('public_ip', 128)->default('')->comment('对外公布 IP 或域名（external-ip），留空由服务端使用本机地址');
            $table->string('realm', 128)->default('cmspro.turn')->comment('TURN 认证域（realm）');
            $table->text('auth_secret')->nullable()->comment('TURN REST 认证共享密钥（加密存储，与远程桌面节点 secret 一致）');
            $table->unsignedInteger('relay_min_port')->default(49160)->comment('中继端口区间起始端口');
            $table->unsignedInteger('relay_max_port')->default(49200)->comment('中继端口区间结束端口');
            $table->unsignedTinyInteger('allow_tcp')->default(1)->comment('是否同时监听 TCP：0-否 1-是');
            $table->string('log_level', 16)->default('info')->comment('日志级别：debug/info/warn/error');
            $table->unsignedBigInteger('remote_server_id')->default(0)->comment('同站同步的远程桌面 TURN 节点ID，0 表示未同步');
            $table->dateTime('remote_synced_at')->nullable()->comment('最近同步到远程桌面的时间');
            $table->string('remote_sync_message', 255)->default('')->comment('最近一次同步结果说明');
            $table->dateTime('create_time')->nullable()->comment('创建时间');
            $table->dateTime('update_time')->nullable()->comment('更新时间');

            $table->comment('TURN 服务配置表（单行配置）');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};