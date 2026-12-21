<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>服务概览 - TURN 服务</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        body { background: whitesmoke; color: #5f5f5f; }
        .pear-container { padding: 15px; }
        .layui-card { border-radius: var(--global-border-radius); margin-bottom: 15px; }
        .stat-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px 18px; }
        @media (max-width: 1100px) { .stat-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .stat-item { background: #f8f9fb; border: 1px solid #ebeef5; border-radius: 6px; padding: 12px 14px; }
        .stat-label { font-size: 12px; color: #909399; margin-bottom: 6px; }
        .stat-value { font-size: 14px; color: #303133; font-weight: 600; word-break: break-all; }
        .stat-value.ok { color: #16a34a; }
        .stat-value.bad { color: #dc2626; }
        .stat-value.warn { color: #d97706; }
        .btn-bar { margin-top: 16px; }
        .quick-link { display: inline-block; margin-right: 12px; margin-bottom: 8px; }
        .tip-line { margin-top: 12px; font-size: 12px; color: #909399; line-height: 1.7; }
    </style>
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">服务状态</div>
        <div class="layui-card-body">
            <div class="stat-grid">
                <div class="stat-item">
                    <div class="stat-label">拓展状态</div>
                    <div class="stat-value" id="statExtension">加载中...</div>
                </div>
                <div class="stat-item">
                    <div class="stat-label">拓展版本</div>
                    <div class="stat-value" id="statVersion">-</div>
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
                <div class="stat-item">
                    <div class="stat-label">运行时长</div>
                    <div class="stat-value" id="statUptime">-</div>
                </div>
            </div>
            <div class="btn-bar">
                @if($canManage)
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnInstall"><i class="fa fa-download"></i> 安装/更新拓展</button>
                    <button type="button" class="layui-btn layui-btn-sm" id="btnStart">启动</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-warm" id="btnStop">停止</button>
                    <button type="button" class="layui-btn layui-btn-sm" id="btnRestart">重启</button>
                @endif
                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnRefresh">刷新</button>
            </div>
            <div class="tip-line" id="tipLine"></div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header">快捷入口</div>
        <div class="layui-card-body">
            <a class="layui-btn layui-btn-sm quick-link" href="{{ url('/admin/cmspro/turn/config') }}" data-title="服务配置">服务配置</a>
            <a class="layui-btn layui-btn-sm quick-link" href="{{ url('/admin/cmspro/turn/remotedesktop') }}" data-title="远程对接">远程对接</a>
            <a class="layui-btn layui-btn-sm layui-btn-primary quick-link" href="{{ url('/admin/cmspro/turn/panel') }}" data-title="TURN 服务面板">精简面板</a>
        </div>
    </div>
</div>

@include('admin.partials.permission-script')
<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer;
    var $ = layui.jquery;
    var API = @json(url('/api/admin/cmspro/turn'));
    var CSRF = @json(csrf_token());

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function formatUptime(sec) {
        sec = parseInt(sec, 10) || 0;
        if (sec <= 0) return '-';
        var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
        return (h > 0 ? h + ' 时 ' : '') + m + ' 分 ' + s + ' 秒';
    }

    function setStat(id, text, cls) {
        var el = $('#' + id);
        el.text(text);
        el.removeClass('ok bad warn');
        if (cls) el.addClass(cls);
    }

    function render(data) {
        var ext = data.extension || {};
        var probe = data.probe || {};
        var setting = data.setting || {};

        if (!ext.available) {
            setStat('statExtension', ext.message || '本地服务不可用', 'bad');
            setStat('statVersion', '-');
            setStat('statRunning', '-', 'bad');
        } else if (!ext.installed) {
            setStat('statExtension', '未安装（请点击「安装/更新拓展」）', 'warn');
            setStat('statVersion', '-');
            setStat('statRunning', '未运行', 'bad');
        } else {
            setStat('statExtension', '已安装', 'ok');
            setStat('statVersion', ext.installed_version || ext.version || '-');
            if (ext.running) {
                setStat('statRunning', '运行中' + (ext.pids && ext.pids.length ? '（PID ' + ext.pids.join(',') + '）' : ''), 'ok');
            } else {
                setStat('statRunning', '未运行', 'bad');
            }
        }

        if (probe.ok) {
            setStat('statProbe', '正常', 'ok');
        } else {
            setStat('statProbe', probe.message || '不可达', 'bad');
        }

        setStat('statListen', (setting.listen_host || '-') + ':' + (setting.listen_port || '-'));
        setStat('statPublic', setting.public_ip || '未填写公网地址');
        if (probe.ok) {
            setStat('statAuth', '成功 ' + (probe.auth_success_total || 0) + ' / 失败 ' + (probe.auth_failed_total || 0));
            setStat('statUptime', formatUptime(probe.uptime_seconds));
        } else {
            setStat('statAuth', '-');
            setStat('statUptime', '-');
        }

        var tips = [];
        if (ext.available && ext.installed && ext.update_available) tips.push('检测到拓展有新版本，可点击「安装/更新拓展」升级。');
        if (!setting.enabled) tips.push('当前服务配置为停用状态，保存配置时将停止 TURN 进程。');
        if (!setting.public_ip) tips.push('未填写公网地址，独立部署对接远程桌面时无法生成节点地址。');
        $('#tipLine').text(tips.join(' '));
    }

    function loadOverview() {
        $('#statExtension').text('加载中...');
        $.ajax({ url: API + '/overview', type: 'GET', dataType: 'json' })
            .done(function (res) {
                if (res && res.code === 0) { render(res.data || {}); }
                else { layer.msg((res && res.message) || '加载失败', { icon: 2 }); }
            })
            .fail(function (xhr) {
                layer.msg('加载失败（HTTP ' + xhr.status + '）', { icon: 2 });
            });
    }

    function action(path, okText) {
        var loadIdx = layer.load(2);
        $.ajax({ url: API + path, type: 'POST', headers: { 'X-CSRF-TOKEN': CSRF }, dataType: 'json' })
            .done(function (res) {
                if (res && res.code === 0) {
                    layer.msg(res.message || okText, { icon: 1 });
                } else {
                    layer.msg((res && res.message) || '操作失败', { icon: 2 });
                }
            })
            .fail(function (xhr) {
                layer.msg('操作失败（HTTP ' + xhr.status + '）', { icon: 2 });
            })
            .always(function () {
                layer.close(loadIdx);
                loadOverview();
            });
    }

    $('#btnRefresh').on('click', loadOverview);
    $('#btnInstall').on('click', function () {
        layer.confirm('将从版本服务器「服务拓展」在线安装/更新 turnserver 拓展，确认继续？', { icon: 3, title: '安装/更新拓展' }, function (idx) {
            layer.close(idx);
            action('/extension/install', '安装完成');
        });
    });
    $('#btnStart').on('click', function () { action('/extension/start', '已启动'); });
    $('#btnStop').on('click', function () {
        layer.confirm('停止后正在使用 TURN 中转的连接会断开，确认停止？', { icon: 3, title: '停止服务' }, function (idx) {
            layer.close(idx);
            action('/extension/stop', '已停止');
        });
    });
    $('#btnRestart').on('click', function () { action('/extension/restart', '已重启'); });

    // 快捷入口：layer iframe 弹层打开（宽高 98%）
    var quickLayerIdx = null;
    $('.quick-link').on('click', function (e) {
        e.preventDefault();
        var $a = $(this);
        quickLayerIdx = layer.open({
            type: 2,
            title: $a.data('title') || $a.text(),
            area: ['98%', '98%'],
            maxmin: true,
            shade: [0.5, '#000'],
            shadeClose: 0,
            closeBtn: 1,
            content: $a.attr('href')
        });
    });

    // 精简面板内「关闭」按钮通过 postMessage 请求关闭弹层
    window.addEventListener('message', function (ev) {
        if (!ev.data || ev.data.type !== 'cmspro-turn-close') return;
        if (quickLayerIdx === null) return;
        var idx = quickLayerIdx;
        quickLayerIdx = null;
        try { layer.close(idx); } catch (e) {}
    });

    loadOverview();
});
</script>
</body>
</html>