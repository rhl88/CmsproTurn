<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>服务配置 - TURN 服务</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        html, body { height: 100%; margin: 0; overflow: hidden; background: whitesmoke; color: #5f5f5f; }
        *, *::before, *::after { box-sizing: border-box; }
        .pear-container { height: 100%; padding: 0; }
        .layui-form { height: 100%; }
        .layui-form > .layui-row { height: calc(100vh - 52px); overflow-y: auto; padding: 15px; margin: 0; }
        .layui-card { border-radius: var(--global-border-radius); background: #fff; }
        .layui-card-body { padding: 10px 20px 20px; }
        .bottom { height: 52px; background: #fff; border-top: 1px solid #e6e6e6; }
        .bottom .button-container { height: 52px; line-height: 52px; text-align: right; padding-right: 20px; }
        .layui-form-label { white-space: nowrap; }
        .field-tips { font-size: 14px; color: #5f5f5f; cursor: help; margin-left: 5px; vertical-align: middle; }
        .field-tips:hover { color: #1e9fff; }
        .layui-tab { margin: 0; }
        .layui-tab-title li { font-weight: 500; }
        .runtime-path { font-size: 12px; color: #5f5f5f; padding: 5px 0 0 110px; word-break: break-all; }
    </style>
    @include('admin.partials.permission-script')
</head>
<body>
<div class="pear-container">
    <form class="layui-form" lay-filter="configForm">
        <div class="layui-row">
            <div class="layui-col-md12">
                <div class="layui-card">
                    <div class="layui-card-body">
                        <div class="layui-tab layui-tab-brief" lay-filter="configTab">
                            <ul class="layui-tab-title">
                                <li class="layui-this">基本配置</li>
                                <li>中继配置</li>
                            </ul>
                            <div class="layui-tab-content" style="padding-top: 15px;">
                                <div class="layui-tab-item layui-show">
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="enabled">启用服务<i class="layui-icon layui-icon-tips field-tips" data-tips="是否启用本机 TURN 服务；启用后保存配置将自动启动并守护 TURN 进程，关闭则停止进程" aria-label="启用服务字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="checkbox" name="enabled" id="enabled" lay-skin="switch" lay-text="启用|停用">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="listen_host">监听地址<i class="layui-icon layui-icon-tips field-tips" data-tips="TURN 服务监听的网卡地址，0.0.0.0 表示监听所有网卡，默认 0.0.0.0" aria-label="监听地址字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="text" name="listen_host" id="listen_host" class="layui-input" lay-verify="required" lay-reqtext="请填写监听地址" placeholder="请输入监听地址" autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="listen_port">监听端口<i class="layui-icon layui-icon-tips field-tips" data-tips="TURN 服务 UDP/TCP 监听端口，标准端口为 3478，取值范围 1-65535" aria-label="监听端口字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="number" name="listen_port" id="listen_port" class="layui-input" lay-verify="required" lay-reqtext="请填写监听端口" placeholder="请输入监听端口" min="1" max="65535">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="public_ip">公网地址<i class="layui-icon layui-icon-tips field-tips" data-tips="服务对外公布的公网 IP 或域名（external-ip），用于生成节点地址与中继宣告地址；内网调试可留空" aria-label="公网地址字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="text" name="public_ip" id="public_ip" class="layui-input" placeholder="请输入公网 IP 或域名（可留空）" autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="realm">认证域<i class="layui-icon layui-icon-tips field-tips" data-tips="TURN 长期凭证的 realm，需与客户端配置一致，默认 cmspro.turn" aria-label="认证域字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="text" name="realm" id="realm" class="layui-input" lay-verify="required" lay-reqtext="请填写认证域" placeholder="请输入认证域" autocomplete="off">
                                        </div>
                                    </div>
                                </div>

                                <div class="layui-tab-item">
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="auth_secret">认证密钥<i class="layui-icon layui-icon-tips field-tips" data-tips="TURN REST 临时凭证的共享密钥（static-auth-secret），须与远程桌面 TURN 节点的 secret 一致；留空表示不修改" aria-label="认证密钥字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="text" name="auth_secret" id="auth_secret" class="layui-input" placeholder="请输入认证密钥" autocomplete="off">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="relay_min_port">起始端口<i class="layui-icon layui-icon-tips field-tips" data-tips="UDP 中继端口区间起始端口，需在防火墙放行，默认 49160" aria-label="起始端口字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="number" name="relay_min_port" id="relay_min_port" class="layui-input" lay-verify="required" lay-reqtext="请填写中继起始端口" placeholder="请输入起始端口" min="1024" max="65535">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="relay_max_port">结束端口<i class="layui-icon layui-icon-tips field-tips" data-tips="UDP 中继端口区间结束端口，区间不能超过 1000 个端口，默认 49200" aria-label="结束端口字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="number" name="relay_max_port" id="relay_max_port" class="layui-input" lay-verify="required" lay-reqtext="请填写中继结束端口" placeholder="请输入结束端口" min="1024" max="65535">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="allow_tcp">允许 TCP<i class="layui-icon layui-icon-tips field-tips" data-tips="是否同时监听 TCP 传输；UDP 443/3478 被封禁的网络环境可开启 TCP 中继" aria-label="允许 TCP 字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <input type="checkbox" name="allow_tcp" id="allow_tcp" lay-skin="switch" lay-text="允许|禁止">
                                        </div>
                                    </div>
                                    <div class="layui-form-item">
                                        <label class="layui-form-label" for="log_level">日志级别<i class="layui-icon layui-icon-tips field-tips" data-tips="TURN 服务日志详细程度，生产环境建议 info，排查问题可临时设为 debug" aria-label="日志级别字段说明"></i></label>
                                        <div class="layui-input-block">
                                            <select name="log_level" id="log_level" lay-filter="log_level">
                                                <option value="debug">DEBUG（调试）</option>
                                                <option value="info">INFO（信息）</option>
                                                <option value="warn">WARN（警告）</option>
                                                <option value="error">ERROR（错误）</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="runtime-path" id="runtimePath"></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="bottom">
            <div class="button-container">
                <button type="button" class="layui-btn layui-btn-primary layui-btn-sm" id="btnReload">重新加载</button>
                @if($canManage)
                    <button type="submit" class="layui-btn layui-btn-sm" lay-submit lay-filter="save" id="btnSave">保存并下发</button>
                @endif
            </div>
        </div>
    </form>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery'], function () {
    var form = layui.form;
    var layer = layui.layer;
    var $ = layui.jquery;
    var API = @json(url('/api/admin/cmspro/turn'));
    var LOGIN_URL = @json(url('/admin/login'));
    var CSRF = @json(csrf_token());
    var canManage = @json((bool) $canManage);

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

    // 字段说明悬停 tips（U60/U62）
    $(document).on('mouseenter', '.field-tips', function () {
        var $icon = $(this);
        var text = $icon.attr('data-tips') || '';
        if (!text) return;
        layer.tips(text, $icon, { tips: [1, '#5f5f5f'], time: 8000, maxWidth: 320 });
    }).on('mouseleave', '.field-tips', function () {
        layer.closeAll('tips');
    });

    function fill(data) {
        $('#enabled').prop('checked', !!data.enabled);
        $('#listen_host').val(data.listen_host || '');
        $('#listen_port').val(data.listen_port || 3478);
        $('#public_ip').val(data.public_ip || '');
        $('#realm').val(data.realm || '');
        $('#relay_min_port').val(data.relay_min_port || 49160);
        $('#relay_max_port').val(data.relay_max_port || 49200);
        $('#allow_tcp').prop('checked', !!data.allow_tcp);
        $('#log_level').val(data.log_level || 'info');
        $('#auth_secret').val(data.auth_secret || '');
        form.render();
    }

    function loadConfig() {
        $.ajax({ url: API + '/config', type: 'GET', dataType: 'json' })
            .done(function (res) {
                if (res && res.code === 0) {
                    fill(res.data.setting || {});
                    $('#runtimePath').text('运行配置文件：' + (res.data.runtime_file || ''));
                } else {
                    layer.msg((res && res.message) || '加载配置失败', { icon: 2 });
                }
            })
            .fail(function (xhr) {
                if (xhr.status === 401) return;
                layer.msg(failMsg(xhr, '加载配置失败'), { icon: 2 });
            });
    }

    // Tab 切换后重渲染 select，修正隐藏 Tab 中下拉宽度被算成 0 的问题
    layui.element.on('tab(configTab)', function () {
        form.render('select');
    });

    $('#btnReload').on('click', loadConfig);

    // lay-submit 提交：由 Layui 先执行必填校验，校验通过后走 AJAX 保存
    form.on('submit(save)', function (data) {
        if (!canManage) return false;
        var field = data.field || {};
        var payload = {
            enabled: field.enabled ? 1 : 0,
            listen_host: $.trim(field.listen_host || ''),
            listen_port: parseInt(field.listen_port, 10),
            public_ip: $.trim(field.public_ip || ''),
            realm: $.trim(field.realm || ''),
            auth_secret: field.auth_secret || '',
            relay_min_port: parseInt(field.relay_min_port, 10),
            relay_max_port: parseInt(field.relay_max_port, 10),
            allow_tcp: field.allow_tcp ? 1 : 0,
            log_level: field.log_level || 'info'
        };
        var $btn = $('#btnSave');
        if ($btn.prop('disabled')) return false;
        $btn.addClass('layui-btn-disabled').prop('disabled', true);
        var loadIdx = layer.load(2);
        $.ajax({
            url: API + '/config',
            type: 'PUT',
            data: payload,
            dataType: 'json'
        }).done(function (res) {
            if (res && res.code === 0) {
                fill((res.data && res.data.setting) || payload);
                layer.msg(res.message || '配置已保存', { icon: 1 });
            } else {
                layer.msg((res && res.message) || '保存失败', { icon: 2 });
            }
        }).fail(function (xhr) {
            if (xhr.status === 401) return;
            layer.msg(failMsg(xhr, '保存失败'), { icon: 2 });
        }).always(function () {
            layer.close(loadIdx);
            $btn.removeClass('layui-btn-disabled').prop('disabled', false);
        });
        return false;
    });

    loadConfig();
});
</script>
</body>
</html>