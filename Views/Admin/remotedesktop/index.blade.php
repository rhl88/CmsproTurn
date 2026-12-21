<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>远程对接 - TURN 服务</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        body { background: whitesmoke; color: #5f5f5f; }
        .pear-container { padding: 15px; }
        .layui-card { border-radius: var(--global-border-radius); margin-bottom: 15px; }
        .stat-item { background: whitesmoke; border: 1px solid #e6e6e6; border-radius: var(--global-border-radius); padding: 10px 15px; height: 100%; }
        .stat-label { font-size: 12px; color: #5f5f5f; margin-bottom: 5px; }
        .stat-value { font-size: 14px; color: #5f5f5f; font-weight: 600; word-break: break-all; }
        .stat-value.ok { color: #16b777; }
        .stat-value.bad { color: #ff5722; }
        .stat-value.warn { color: #ffb800; }
        .btn-bar { margin-top: 15px; }
        .tip-line { margin-top: 10px; font-size: 12px; color: #5f5f5f; line-height: 1.8; }
        .kv-box { background: whitesmoke; border: 1px solid #e6e6e6; border-radius: var(--global-border-radius); padding: 15px; }
        .kv-row { display: flex; margin-bottom: 10px; font-size: 13px; }
        .kv-row:last-child { margin-bottom: 0; }
        .kv-label { flex: 0 0 110px; color: #5f5f5f; }
        .kv-value { flex: 1; color: #5f5f5f; word-break: break-all; white-space: pre-wrap; font-family: Consolas, Monaco, monospace; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">同站对接状态</div>
        <div class="layui-card-body">
            <div class="layui-row layui-col-space10">
                <div class="layui-col-md4 layui-col-sm6">
                    <div class="stat-item">
                        <div class="stat-label">远程桌面应用</div>
                        <div class="stat-value" id="statAvailable">加载中...</div>
                    </div>
                </div>
                <div class="layui-col-md4 layui-col-sm6">
                    <div class="stat-item">
                        <div class="stat-label">已同步节点</div>
                        <div class="stat-value" id="statNode">-</div>
                    </div>
                </div>
                <div class="layui-col-md4 layui-col-sm6">
                    <div class="stat-item">
                        <div class="stat-label">最近同步时间</div>
                        <div class="stat-value" id="statSyncedAt">-</div>
                    </div>
                </div>
                <div class="layui-col-md4 layui-col-sm6">
                    <div class="stat-item">
                        <div class="stat-label">节点地址状态</div>
                        <div class="stat-value" id="statReady">-</div>
                    </div>
                </div>
                <div class="layui-col-md8 layui-col-sm12">
                    <div class="stat-item">
                        <div class="stat-label">最近同步结果</div>
                        <div class="stat-value" id="statMessage">-</div>
                    </div>
                </div>
            </div>
            <div class="btn-bar">
                @if($canManage)
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-normal" id="btnSync">同步到远程桌面</button>
                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnNodeInfo">查看节点信息</button>
                @endif
                <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnRefresh">刷新</button>
            </div>
            <div class="tip-line">
                同站部署：直接将本机 TURN 节点写入远程桌面应用的 TURN 节点表（密钥保持一致）。<br>
                独立部署：未安装远程桌面应用时，点击「查看节点信息」复制地址与密钥，在远程桌面主站「中转服务 → 添加节点」中手动填写。
            </div>
        </div>
    </div>

    <div class="layui-card">
        <div class="layui-card-header">本机节点信息</div>
        <div class="layui-card-body">
            <div class="kv-box" id="nodeBox">加载中...</div>
        </div>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['layer', 'jquery'], function () {
    var layer = layui.layer;
    var $ = layui.jquery;
    var API = @json(url('/api/admin/cmspro/turn'));
    var LOGIN_URL = @json(url('/admin/login'));
    var CSRF = @json(csrf_token());
    var nodeBusy = false;

    // 统一请求配置：自动携带 CSRF；登录过期（401）提示并跳转登录页
    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': CSRF },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2 }, function () {
                    location.href = LOGIN_URL + '?redirect=' + encodeURIComponent(location.pathname + location.search);
                });
            }
        }
    });

    function esc(v) {
        return String(v === null || v === undefined ? '' : v)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // 从响应中解析错误提示（优先 responseJSON.message / responseText.message）
    function failMsg(xhr, fallback) {
        var xhrObj = xhr || {};
        var msg = '';
        if (xhrObj.responseJSON && xhrObj.responseJSON.message) {
            msg = xhrObj.responseJSON.message;
        } else if (xhrObj.responseText) {
            try {
                var parsed = JSON.parse(xhrObj.responseText);
                if (parsed && parsed.message) msg = parsed.message;
            } catch (e) {}
        }
        return msg || (fallback + '（HTTP ' + (xhrObj.status || 0) + '）');
    }

    function setStat(id, text, cls) {
        var el = $('#' + id);
        el.text(text);
        el.removeClass('ok bad warn');
        if (cls) el.addClass(cls);
    }

    function renderNodeBox(node) {
        node = node || {};
        var urlText = node.urls_text || '';
        // 查看权限下服务端不返回密钥明文，仅返回掩码
        var secret = node.secret || node.secret_masked || '';
        var html = ''
            + '<div class="kv-row"><div class="kv-label">节点名称</div><div class="kv-value">' + esc(node.name || '-') + '</div></div>'
            + '<div class="kv-row"><div class="kv-label">TURN 地址</div><div class="kv-value">' + esc(urlText || '未生成（请先填写公网地址）') + '</div></div>'
            + '<div class="kv-row"><div class="kv-label">认证密钥</div><div class="kv-value">' + esc(secret || '未设置') + '</div></div>'
            + '<div class="kv-row"><div class="kv-label">凭证有效期</div><div class="kv-value">' + esc((node.ttl_seconds || 300) + ' 秒') + '</div></div>'
            + '<div class="kv-row"><div class="kv-label">权重 / 会话</div><div class="kv-value">' + esc((node.weight || 100) + ' / ' + (node.max_sessions || 0) + '（0 表示不限）') + '</div></div>';
        $('#nodeBox').html(html);
    }

    function loadStatus() {
        $('#statAvailable').text('加载中...');
        $.ajax({ url: API + '/remotedesktop/status', type: 'GET', dataType: 'json' })
            .done(function (res) {
                if (!res || res.code !== 0) {
                    layer.msg((res && res.message) || '加载失败', { icon: 2 });
                    return;
                }
                var data = res.data || {};
                if (data.available) {
                    setStat('statAvailable', '已安装', 'ok');
                } else {
                    setStat('statAvailable', '未检测到（独立部署模式）', 'warn');
                }
                if (data.remote_server_id > 0) {
                    setStat('statNode', '#' + data.remote_server_id + (data.node_exists ? '' : '（已不存在）'), data.node_exists ? 'ok' : 'warn');
                } else {
                    setStat('statNode', '未同步', '');
                }
                setStat('statSyncedAt', data.remote_synced_at || '-');
                var node = data.node || {};
                if (node.ready) {
                    setStat('statReady', '已就绪', 'ok');
                } else {
                    setStat('statReady', node.message || '未填写公网地址', 'warn');
                }
                setStat('statMessage', data.remote_sync_message || '-');
                renderNodeBox(node);
            })
            .fail(function (xhr) {
                if (xhr.status === 401) return;
                layer.msg(failMsg(xhr, '加载失败'), { icon: 2 });
            });
    }

    function setButtonBusy($btn, busy) {
        $btn.toggleClass('layui-btn-disabled', busy).prop('disabled', busy);
    }

    $('#btnRefresh').on('click', loadStatus);
    $('#btnSync').on('click', function () {
        if (nodeBusy) return;
        var $btn = $('#btnSync');
        if ($btn.prop('disabled')) return;
        layer.confirm('将把本机 TURN 地址与密钥写入远程桌面应用的 TURN 节点表，确认同步？', { icon: 3, title: '同步到远程桌面' }, function (idx) {
            layer.close(idx);
            if (nodeBusy) return;
            nodeBusy = true;
            setButtonBusy($btn, true);
            var loadIdx = layer.load(2);
            $.ajax({ url: API + '/remotedesktop/sync', type: 'POST', dataType: 'json' })
                .done(function (res) {
                    if (res && res.code === 0) {
                        layer.msg(res.message || '同步成功', { icon: 1 });
                    } else {
                        layer.msg((res && res.message) || '同步失败', { icon: 2 });
                    }
                })
                .fail(function (xhr) {
                    if (xhr.status === 401) return;
                    layer.msg(failMsg(xhr, '同步失败'), { icon: 2 });
                })
                .always(function () {
                    nodeBusy = false;
                    layer.close(loadIdx);
                    setButtonBusy($btn, false);
                    loadStatus();
                });
        });
    });
    $('#btnNodeInfo').on('click', function () {
        var $btn = $('#btnNodeInfo');
        if (nodeBusy) return;
        if ($btn.prop('disabled')) return;
        nodeBusy = true;
        setButtonBusy($btn, true);
        var loadIdx = layer.load(2);
        $.ajax({ url: API + '/remotedesktop/node-info', type: 'GET', dataType: 'json' })
            .done(function (res) {
                if (res && res.code === 0) {
                    renderNodeBox(res.data || {});
                    layer.msg('节点信息已刷新', { icon: 1 });
                } else {
                    layer.msg((res && res.message) || '加载节点信息失败', { icon: 2 });
                }
            })
            .fail(function (xhr) {
                if (xhr.status === 401) return;
                layer.msg(failMsg(xhr, '加载节点信息失败'), { icon: 2 });
            })
            .always(function () {
                nodeBusy = false;
                layer.close(loadIdx);
                setButtonBusy($btn, false);
            });
    });

    loadStatus();
});
</script>
</body>
</html>