<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TURN 服务面板</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <style>
        html, body { margin: 0; padding: 0; background: #f5f7fa; color: #303133; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Microsoft YaHei", sans-serif; }
        .panel-wrap { padding: 16px 18px; }
        .panel-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
        .panel-head h2 { margin: 0; font-size: 16px; font-weight: 600; }
        .panel-head .sub { font-size: 12px; color: #909399; margin-top: 4px; }
        .panel-card { background: #fff; border-radius: 8px; border: 1px solid #ebeef5; padding: 14px 16px; margin-bottom: 14px; }
        .stat-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px 16px; }
        .stat-item { background: #f8f9fb; border: 1px solid #ebeef5; border-radius: 6px; padding: 10px 12px; }
        .stat-label { font-size: 12px; color: #909399; margin-bottom: 4px; }
        .stat-value { font-size: 13px; font-weight: 600; word-break: break-all; }
        .stat-value.ok { color: #16a34a; }
        .stat-value.bad { color: #dc2626; }
        .stat-value.warn { color: #d97706; }
        .btn-row { display: flex; flex-wrap: wrap; gap: 8px; }
        .btn { display: inline-block; padding: 6px 12px; font-size: 12px; border-radius: 4px; border: 1px solid #d9d9d9; background: #fff; color: #303133; cursor: pointer; text-decoration: none; }
        .btn:hover { border-color: #1e9fff; color: #1e9fff; }
        .btn.primary { background: #1e9fff; border-color: #1e9fff; color: #fff; }
        .btn.primary:hover { background: #0d8ce6; }
        .btn.danger { background: #ff5722; border-color: #ff5722; color: #fff; }
        .btn.danger:hover { background: #e64a19; }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .panel-tip { font-size: 12px; color: #909399; line-height: 1.8; }
        .node-box { font-size: 12px; line-height: 1.9; white-space: pre-wrap; word-break: break-all; font-family: Consolas, Monaco, monospace; }
        .close-bar { text-align: right; }
    </style>
</head>
<body>
<div class="panel-wrap">
    <div class="panel-head">
        <div>
            <h2>TURN 服务</h2>
            <div class="sub">标准 WebRTC 中继服务 · 本地服务拓展运行</div>
        </div>
        <button type="button" class="btn" id="btnClose">关闭</button>
    </div>

    <div class="panel-card">
        <div class="stat-grid">
            <div class="stat-item">
                <div class="stat-label">拓展状态</div>
                <div class="stat-value" id="statExtension">-</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">服务进程</div>
                <div class="stat-value" id="statRunning">-</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">状态探测</div>
                <div class="stat-value" id="statProbe">-</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">监听地址</div>
                <div class="stat-value" id="statListen">-</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">公网地址</div>
                <div class="stat-value" id="statPublic">-</div>
            </div>
            <div class="stat-item">
                <div class="stat-label">认证统计</div>
                <div class="stat-value" id="statAuth">-</div>
            </div>
        </div>
    </div>

    <div class="panel-card">
        <div class="btn-row">
            @if($canManage)
                <button type="button" class="btn primary" data-action="install">安装/更新拓展</button>
                <button type="button" class="btn" data-action="start">启动</button>
                <button type="button" class="btn danger" data-action="stop">停止</button>
                <button type="button" class="btn" data-action="restart">重启</button>
            @endif
            <button type="button" class="btn" id="btnRefresh">刷新</button>
            <button type="button" class="btn" id="btnOpenConfig">打开服务配置</button>
            <button type="button" class="btn" id="btnOpenRemote">打开远程对接</button>
        </div>
    </div>

    <div class="panel-card">
        <div class="node-box" id="nodeBox">加载中...</div>
    </div>

    <div class="panel-tip" id="tipLine"></div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script>
(function () {
    var API = @json(url('/api/admin/cmspro/turn'));
    var CSRF = @json(csrf_token());
    var overview = @json($overview);

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function setStat(id, text, cls) {
        var el = document.getElementById(id);
        if (!el) return;
        el.textContent = text;
        el.className = 'stat-value' + (cls ? ' ' + cls : '');
    }
    function request(method, path) {
        return fetch(API + path, {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json().catch(function () { return { code: -1, message: 'HTTP ' + r.status }; }); });
    }

    function render(data) {
        var ext = data.extension || {};
        var probe = data.probe || {};
        var setting = data.setting || {};

        if (!ext.available) {
            setStat('statExtension', ext.message || '本地服务不可用', 'bad');
            setStat('statRunning', '-', 'bad');
        } else if (!ext.installed) {
            setStat('statExtension', '未安装', 'warn');
            setStat('statRunning', '未运行', 'bad');
        } else {
            setStat('statExtension', '已安装 ' + (ext.installed_version || ext.version || ''), 'ok');
            setStat('statRunning', ext.running ? '运行中' : '未运行', ext.running ? 'ok' : 'bad');
        }
        if (probe.ok) {
            setStat('statProbe', '正常', 'ok');
            setStat('statAuth', '成功 ' + (probe.auth_success_total || 0) + ' / 失败 ' + (probe.auth_failed_total || 0));
        } else {
            setStat('statProbe', probe.message || '不可达', 'bad');
            setStat('statAuth', '-');
        }
        setStat('statListen', (setting.listen_host || '-') + ':' + (setting.listen_port || '-'));
        setStat('statPublic', setting.public_ip || '未填写');
        document.getElementById('nodeBox').textContent =
            'TURN 地址：' + (setting.public_ip ? ('turn:' + setting.public_ip + ':' + setting.listen_port + '?transport=udp') : '未填写公网地址') + '\n' +
            '认证域：' + (setting.realm || '-') + '\n' +
            '中继端口：' + (setting.relay_min_port || '-') + ' - ' + (setting.relay_max_port || '-') + '\n' +
            'TCP 中继：' + (setting.allow_tcp ? '允许' : '禁止');
        var tips = [];
        if (ext.available && ext.installed && ext.update_available) tips.push('检测到拓展有新版本。');
        if (!setting.public_ip) tips.push('未填写公网地址，同步远程桌面或生成节点地址前请先配置。');
        document.getElementById('tipLine').textContent = tips.join(' ');
    }

    function reload() {
        request('GET', '/overview').then(function (res) {
            if (res && res.code === 0) render(res.data || {});
        });
    }

    document.querySelectorAll('[data-action]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var action = btn.getAttribute('data-action');
            if (action === 'stop' && !window.confirm('停止后正在使用 TURN 中转的连接会断开，确认停止？')) return;
            if (action === 'install' && !window.confirm('将从版本服务器在线安装/更新 turnserver 拓展，确认继续？')) return;
            btn.disabled = true;
            request('POST', '/extension/' + action).then(function (res) {
                alert((res && res.message) || '操作完成');
            }).catch(function () {
                alert('操作失败');
            }).finally(function () {
                btn.disabled = false;
                reload();
            });
        });
    });

    document.getElementById('btnRefresh').addEventListener('click', reload);
    document.getElementById('btnOpenConfig').addEventListener('click', function () {
        window.open(@json(url('/admin/cmspro/turn/config')), '_blank');
    });
    document.getElementById('btnOpenRemote').addEventListener('click', function () {
        window.open(@json(url('/admin/cmspro/turn/remotedesktop')), '_blank');
    });
    document.getElementById('btnClose').addEventListener('click', function () {
        if (window.parent && window.parent !== window) {
            window.parent.postMessage({ type: 'cmspro-turn-close' }, '*');
        } else {
            window.close();
        }
    });

    render(overview || {});
})();
</script>
</body>
</html>