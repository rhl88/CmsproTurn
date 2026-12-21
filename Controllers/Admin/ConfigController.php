<?php

namespace App\Apps\CmsproTurn\Controllers\Admin;

use App\Apps\CmsproTurn\Controllers\Admin\Concerns\ChecksTurnPermission;
use App\Apps\CmsproTurn\Services\TurnConfigService;
use App\Apps\CmsproTurn\Services\TurnRuntimeService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 后台 TURN 服务配置。
 */
class ConfigController extends Controller
{
    use ChecksTurnPermission;

    public function __construct(
        protected TurnConfigService $config,
        protected TurnRuntimeService $runtime
    ) {
    }

    public function index(Request $request): View
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            $this->deny($request);
        }

        return view('cmspro.turn::Admin.settings.index', [
            'canManage' => $this->can($request, self::PERMISSION_MANAGE),
        ]);
    }

    /**
     * 读取配置（认证密钥仅管理权限明文回显，配置页使用；查看权限不返回密钥）：GET /api/admin/cmspro/turn/config
     */
    public function apiShow(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            return $this->deny($request);
        }

        $setting = $this->config->current();
        $withSecret = $this->can($request, self::PERMISSION_MANAGE);

        return response()->json(ApiResponse::success([
            'setting' => $this->config->formData($setting, $withSecret),
            'runtime_file' => $this->config->configPath(),
        ], '配置已加载'));
    }

    /**
     * 保存配置并下发：PUT /api/admin/cmspro/turn/config
     */
    public function apiSave(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        $data = $request->only([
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
        ]);

        return response()->json($this->runtime->saveConfig($data));
    }
}