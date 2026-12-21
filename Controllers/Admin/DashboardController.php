<?php

namespace App\Apps\CmsproTurn\Controllers\Admin;

use App\Apps\CmsproTurn\Controllers\Admin\Concerns\ChecksTurnPermission;
use App\Apps\CmsproTurn\Services\TurnRuntimeService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 后台 TURN 服务概览与运行控制。
 */
class DashboardController extends Controller
{
    use ChecksTurnPermission;

    public function __construct(
        protected TurnRuntimeService $runtime
    ) {
    }

    public function index(Request $request): View
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            $this->deny($request);
        }

        return view('cmspro.turn::Admin.dashboard.index', [
            'canManage' => $this->can($request, self::PERMISSION_MANAGE),
        ]);
    }

    /**
     * 概览数据：GET /api/admin/cmspro/turn/overview
     */
    public function apiOverview(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            return $this->deny($request);
        }

        return response()->json(ApiResponse::success($this->runtime->overview(), '概览已加载'));
    }

    /**
     * 在线安装/更新 turnserver 拓展：POST /api/admin/cmspro/turn/extension/install
     */
    public function apiInstall(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        return response()->json($this->runtime->installExtension());
    }

    /**
     * 启动 TURN 服务：POST /api/admin/cmspro/turn/extension/start
     */
    public function apiStart(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        return response()->json($this->runtime->startExtension());
    }

    /**
     * 停止 TURN 服务：POST /api/admin/cmspro/turn/extension/stop
     */
    public function apiStop(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        return response()->json($this->runtime->stopExtension());
    }

    /**
     * 重启 TURN 服务：POST /api/admin/cmspro/turn/extension/restart
     */
    public function apiRestart(Request $request): JsonResponse
    {
        if (! $this->can($request, self::PERMISSION_MANAGE)) {
            return $this->deny($request);
        }

        return response()->json($this->runtime->restartExtension());
    }
}