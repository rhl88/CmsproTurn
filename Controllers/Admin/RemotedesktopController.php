<?php

namespace App\Apps\CmsproTurn\Controllers\Admin;

use App\Apps\CmsproTurn\Controllers\Admin\Concerns\ChecksTurnPermission;
use App\Apps\CmsproTurn\Services\RemotedesktopSyncService;
use App\Apps\CmsproTurn\Services\TurnConfigService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 后台 TURN 服务与远程桌面应用的对接。
 */
class RemotedesktopController extends Controller
{
    use ChecksTurnPermission;

    public function __construct(
        protected TurnConfigService $config,
        protected RemotedesktopSyncService $remote
    ) {
    }

    public function index(Request $request): View
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            $this->deny($request);
        }

        return view('cmspro.turn::Admin.remotedesktop.index', [
            'canManage' => $this->can($request, self::PERMISSION_MANAGE),
        ]);
    }

    /**
     * 同步状态：GET /api/admin/cmspro/turn/remotedesktop/status
     */
    public function apiStatus(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            return $this->deny($request);
        }

        $setting = $this->config->current();

        // status 接口可能被查看权限调用，节点信息不返回密钥明文（仅返回掩码）
        return response()->json(ApiResponse::success(array_merge(
            $this->remote->status($setting),
            ['node' => $this->remote->nodeInfo($setting, $this->config, false)]
        ), '状态已加载'));
    }

    /**
     * 节点信息（含密钥明文，仅管理权限，供独立部署手动填写）：GET /api/admin/cmspro/turn/remotedesktop/node-info
     */
    public function apiNodeInfo(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        $setting = $this->config->current();

        return response()->json(ApiResponse::success(
            $this->remote->nodeInfo($setting, $this->config, true),
            '节点信息已生成'
        ));
    }

    /**
     * 同步本机节点到远程桌面：POST /api/admin/cmspro/turn/remotedesktop/sync
     */
    public function apiSync(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        $setting = $this->config->current();

        return response()->json($this->remote->sync($setting, $this->config));
    }
}