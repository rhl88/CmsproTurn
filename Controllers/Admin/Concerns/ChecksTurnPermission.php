<?php

namespace App\Apps\CmsproTurn\Controllers\Admin\Concerns;

use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

trait ChecksTurnPermission
{
    public const PERMISSION_VIEW = 'cmspro.turn.view';

    public const PERMISSION_MANAGE = 'cmspro.turn.manage';

    protected function can(Request $request, string $permission): bool
    {
        $user = $request->user('admin') ?? auth('admin')->user();
        if (! $user) {
            return false;
        }

        return method_exists($user, 'hasPermission') ? $user->hasPermission($permission) : (bool) $user->can($permission);
    }

    /**
     * 无权限响应：接口返回 403 JSON，页面返回 403 错误页。
     */
    protected function deny(Request $request)
    {
        if ($request->expectsJson() || str_starts_with($request->path(), 'api/')) {
            return response()->json(ApiResponse::error(40101, '无访问权限'), 403);
        }

        abort(403, '无访问权限');
    }
}