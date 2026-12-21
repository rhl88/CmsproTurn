<?php

namespace App\Apps\CmsproTurn\Models;

use App\Models\BaseModel;

/**
 * TURN 服务配置模型（表 app_cmspro_turn_settings，单行配置）。
 */
class TurnSetting extends BaseModel
{
    protected $table = 'app_cmspro_turn_settings';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'status',
        'enabled',
        'listen_host',
        'listen_port',
        'public_ip',
        'realm',
        'auth_secret',
        'relay_min_port',
        'relay_max_port',
        'allow_tcp',
        'log_level',
        'remote_server_id',
        'remote_synced_at',
        'remote_sync_message',
    ];

    protected $hidden = ['auth_secret'];

    protected $casts = [
        'status' => 'integer',
        'enabled' => 'boolean',
        'listen_port' => 'integer',
        'relay_min_port' => 'integer',
        'relay_max_port' => 'integer',
        'allow_tcp' => 'boolean',
        'auth_secret' => 'encrypted',
        'remote_server_id' => 'integer',
        'remote_synced_at' => 'datetime:Y-m-d H:i:s',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}