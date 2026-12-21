<?php

return [
    // 本地服务拓展标识（与版本服务器「服务拓展」发布的标识一致）
    'extension_name' => 'turnserver',

    // 本地服务应用 ID（调用其公开 Service 时用于审计与校验）
    'localservice_app_id' => 'cmspro.localservice',

    // 运行配置与日志在 storage 下的相对目录
    'runtime_dir' => 'app_cmspro_turn',
    'config_dir' => 'app_cmspro_turn/config',
    'log_dir' => 'app_cmspro_turn/logs',
    'config_file' => 'turn.json',
    'log_file' => 'turn.log',

    // Go 拓展状态接口（仅监听本机回环）
    'status_listen' => '127.0.0.1:19478',
    'status_url' => 'http://127.0.0.1:19478/status',

    // 配置默认值
    'defaults' => [
        'enabled' => 0,
        'listen_host' => '0.0.0.0',
        'listen_port' => 3478,
        'public_ip' => '',
        'realm' => 'cmspro.turn',
        'auth_secret' => '',
        'relay_min_port' => 49160,
        'relay_max_port' => 49200,
        'allow_tcp' => 1,
        'log_level' => 'info',
    ],

    // 日志级别可选值
    'log_levels' => ['debug', 'info', 'warn', 'error'],

    // 远程桌面同步节点默认参数
    'remotedesktop' => [
        'ttl_seconds' => 300,
        'weight' => 100,
        'max_sessions' => 0,
    ],
];