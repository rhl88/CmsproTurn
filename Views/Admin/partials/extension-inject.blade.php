<script data-cmspro-turn-inject>
(function () {
    'use strict';
    if (window.__cmsproTurnInjected) return;
    window.__cmsproTurnInjected = true;

    var EXT_NAME = @json(config('apps.cmspro.turn.extension_name', 'turnserver'));
    var PANEL_URL = {!! json_encode(url('/admin/cmspro/turn/panel'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!} + '?embed=1';
    var layerIndex = null;

    function withLayer(cb) {
        if (!window.layui) return false;
        if (typeof window.layui.use !== 'function') return false;
        window.layui.use('layer', function () {
            try { cb(window.layui.layer); } catch (e) {}
        });
        return true;
    }

    function openPanel() {
        var ok = withLayer(function (layer) {
            layerIndex = layer.open({
                type: 2,
                title: 'TURN 服务管理',
                area: ['920px', '84%'],
                maxmin: true,
                shade: [0.5, '#000'],
                shadeClose: 0,
                closeBtn: 1,
                content: PANEL_URL
            });
        });
        if (!ok) {
            window.open(PANEL_URL.replace('?embed=1', ''), '_blank');
        }
    }

    function makeBtn(cls, text) {
        var a = document.createElement('a');
        a.href = 'javascript:;';
        a.className = cls;
        a.textContent = text;
        a.setAttribute('data-cmspro-turn-btn', '1');
        a.addEventListener('click', function (e) {
            e.preventDefault();
            openPanel();
        });
        return a;
    }

    function injectHeaderButton() {
        if (document.querySelector('[data-cmspro-turn-header]')) return;
        var header = document.querySelector('.pear-container .layui-card-header') || document.querySelector('.layui-card-header');
        if (!header) return;
        var wrap = document.createElement('span');
        wrap.setAttribute('data-cmspro-turn-header', '1');
        wrap.style.cssText = 'float:right;margin-right:12px;';
        var btn = makeBtn('layui-btn layui-btn-xs layui-btn-normal', 'TURN 服务管理');
        btn.style.marginTop = '10px';
        wrap.appendChild(btn);
        header.appendChild(wrap);
    }

    function injectRowButtons() {
        var cells = document.querySelectorAll('.layui-table-body td[data-field="name"]');
        for (var i = 0; i < cells.length; i++) {
            var text = (cells[i].textContent || '').trim();
            if (text !== EXT_NAME) continue;
            var row = cells[i].closest('tr');
            if (!row || row.querySelector('[data-cmspro-turn-btn]')) continue;
            var tds = row.querySelectorAll('td');
            if (!tds.length) continue;
            var opCell = tds[tds.length - 1].querySelector('.layui-table-cell');
            if (!opCell) continue;
            var btn = makeBtn('layui-btn layui-btn-xs layui-btn-normal', 'TURN 管理');
            btn.style.marginLeft = '4px';
            opCell.appendChild(btn);
        }
    }

    var scheduled = false;
    function schedule() {
        if (scheduled) return;
        scheduled = true;
        setTimeout(function () {
            scheduled = false;
            try {
                injectHeaderButton();
                injectRowButtons();
            } catch (e) {}
        }, 200);
    }

    function start() {
        try {
            injectHeaderButton();
            injectRowButtons();
        } catch (e) {}
        try {
            var observer = new MutationObserver(schedule);
            observer.observe(document.body, { childList: true, subtree: true });
        } catch (e) {}
    }

    window.addEventListener('message', function (ev) {
        if (!ev.data || ev.data.type !== 'cmspro-turn-close') return;
        if (layerIndex === null) return;
        var idx = layerIndex;
        layerIndex = null;
        withLayer(function (layer) {
            try { layer.close(idx); } catch (e) {}
        });
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
</script>