<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>TURN 服务面板</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { margin: 0; padding: 0; background: whitesmoke; color: #5f5f5f; }
        .panel-wrap { padding: 15px; }
        .panel-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px; }
        .panel-head h2 { margin: 0; font-size: 16px; font-weight: 600; }
        .panel-head .sub { font-size: 12px; color: #5f5f5f; margin-top: 5px; }
        .panel-card { background: #fff; border-radius: var(--global-border-radius); border: 1px solid #e6e6e6; padding: 15px; margin-bottom: 15px; }
        .stat-item { background: whitesmoke; border: 1px solid #e6e6e6; border-radius: var(--global-border-radius); padding: 10px; height: 100%; }
        .stat-label { font-size: 12px; color: #5f5f5f; margin-bottom: 5px; }
        .stat-value { font-size: 13px; font-weight: 600; word-break: break-all; }
        .stat-value.ok { color: #16b777; }
        .stat-value.bad { color: #ff5722; }
        .stat-value.warn { color: #ffb800; }
        .btn-row { display: flex; flex-wrap: wrap; gap: 10px; }
        .btn { display: inline-block; padding: 5px 10px; font-size: 12px; border-radius: var(--global-border-radius); border: 1px solid #e6e6e6; background: #fff; color: #5f5f5f; cursor: pointer; text-decoration: none; }
        .btn:hover { border-color: #1e9fff; color: #1e9fff; }
        .btn.primary { background: #1e9fff; border-color: #1e9fff; color: #fff; }
        .btn.primary:hover { opacity: .85; }
        .btn.danger { background: #ff5722; border-color: #ff5722; color: #fff; }
        .btn.danger:hover { opacity: .85; }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .panel-tip { font-size: 12px; color: #5f5f5f; line-height: 1.8; }
        .node-box { font-size: 12px; line-height: 1.9; white-space: pre-wrap; word-break: break-all; font-family: Consolas, Monaco, monospace; }
        .close-bar { text-align: right; }
    </style>
    @include('admin.partials.permission-script')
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
        <div class="layui-row layui-col-space10">
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">拓展状态</div>
                    <div class="stat-value" id="statExtension">-</div>
                </div>
            </div>
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">服务进程</div>
                    <div class="stat-value" id="statRunning">-</div>
                </div>
            </div>
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">状态探测</div>
                    <div class="stat-value" id="statProbe">-</div>
                </div>
            </div>
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">监听地址</div>
                    <div class="stat-value" id="statListen">-</div>
                </div>
            </div>
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">公网地址</div>
                    <div class="stat-value" id="statPublic">-</div>
                </div>
            </div>
            <div class="layui-col-md4 layui-col-sm6">
                <div class="stat-item">
                    <div class="stat-label">认证统计</div>
                    <div class="stat-value" id="statAuth">-</div>
                </div>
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
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer;
    var API = @json(url('/api/admin/cmspro/turn'));
    var LOGIN_URL = @json(url('/admin/login'));
    var CSRF = @json(csrf_token());
    var overview = @json($overview);
    var actionBusy = false;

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
    function gotoLogin() {
        layer.msg('登录已过期，请重新登录', { icon: 2 }, function () {
            location.href = LOGIN_URL + '?redirect=' + encodeURIComponent(location.pathname + location.search);
        });
    }
    // 统一请求：解析 401 与后端返回的 message
    function request(method, path) {
        return fetch(API + path, {
            method: method,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            if (r.status === 401) {
                gotoLogin();
                return { code: 401, message: '登录已过期，请重新登录' };
            }
            return r.json().catch(function () {
                return { code: -1, message: '请求失败（HTTP ' + r.status + '）' };
            });
        });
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
            if (res && res.code === 0) {
                render(res.data || {});
            } else if (res && res.code !== 401) {
                layer.msg(res.message || '加载失败', { icon: 2 });
            }
        }).catch(function (err) {
            layer.msg((err && err.message) || '加载失败，请稍后重试', { icon: 2 });
        });
    }

    function doAction(btn, action) {
        if (actionBusy) return;
        actionBusy = true;
        btn.disabled = true;
        var loadIdx = layer.load(2);
        request('POST', '/extension/' + action).then(function (res) {
            if (res && res.code === 0) {
                layer.msg(res.message || '操作完成', { icon: 1 });
            } else if (res && res.code !== 401) {
                layer.msg(res.message || '操作失败', { icon: 2 });
            }
        }).catch(function (err) {
            layer.msg((err && err.message) || '操作失败，请稍后重试', { icon: 2 });
        }).finally(function () {
            actionBusy = false;
            btn.disabled = false;
            layer.close(loadIdx);
            reload();
        });
    }

    document.querySelectorAll('[data-action]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (actionBusy) return;
            var action = btn.getAttribute('data-action');
            if (action === 'stop') {
                layer.confirm('停止后正在使用 TURN 中转的连接会断开，确认停止？', { icon: 3, title: '停止服务' }, function (idx) {
                    layer.close(idx);
                    doAction(btn, action);
                });
                return;
            }
            if (action === 'install') {
                layer.confirm('将从版本服务器在线安装/更新 turnserver 拓展，确认继续？', { icon: 3, title: '安装/更新拓展' }, function (idx) {
                    layer.close(idx);
                    doAction(btn, action);
                });
                return;
            }
            doAction(btn, action);
        });
    });

    document.getElementById('btnRefresh').addEventListener('click', reload);
    document.getElementById('btnOpenConfig').addEventListener('click', function () {
        window.open(@json(url('/admin/cmspro/turn/settings')), '_blank');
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
});
</script>
</body>
</html>