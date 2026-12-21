<?php

namespace App\Apps\CmsproTurn\Services;

use Illuminate\Support\Facades\Http;

/**
 * 读取 Go TURN 拓展的本机状态接口（127.0.0.1:19478/status）。
 */
class TurnProbeService
{
    public function status(): array
    {
        $url = (string) config('apps.cmspro.turn.status_url', 'http://127.0.0.1:19478/status');

        try {
            $res = Http::timeout(2)->acceptJson()->get($url);
            if (! $res->successful()) {
                return ['ok' => false, 'message' => '状态接口返回 HTTP ' . $res->status()];
            }
            $json = $res->json();
            if (! is_array($json)) {
                return ['ok' => false, 'message' => '状态接口返回格式异常'];
            }
            $json['ok'] = (bool) ($json['ok'] ?? true);

            return $json;
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => '状态接口不可达：' . $e->getMessage()];
        }
    }
}