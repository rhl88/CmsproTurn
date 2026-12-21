<?php

namespace App\Apps\CmsproTurn\Controllers\Admin;

use App\Apps\CmsproTurn\Controllers\Admin\Concerns\ChecksTurnPermission;
use App\Apps\CmsproTurn\Services\TurnRuntimeService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * iframe 嵌入面板（本地服务拓展管理页与独立菜单共用的一套精简面板）。
 */
class PanelController extends Controller
{
    use ChecksTurnPermission;

    public function __construct(
        protected TurnRuntimeService $runtime
    ) {
    }

    public function panel(Request $request): View
    {
        if (! $this->can($request, self::PERMISSION_VIEW)) {
            $this->deny($request);
        }

        return view('cmspro.turn::Admin.panel.index', [
            'canManage' => $this->can($request, self::PERMISSION_MANAGE),
            'embed' => $request->boolean('embed'),
            'overview' => $this->runtime->overview(),
        ]);
    }
}