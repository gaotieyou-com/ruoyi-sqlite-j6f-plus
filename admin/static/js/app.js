/* 主框架：验证码登录 / 侧边菜单 / 页签 / 工具栏 */
(function () {
    if (window.top !== window.self) {
        // iframe 内容页：移除主框架 DOM，由 crud.js 负责渲染
        ["loginPage", "mainPage", "lockLayer"].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.remove();
        });
        return;
    }

    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var tabs = [];
    var activeTab = null;
    var menus = [];
    var user = null;

    function esc(s) {
        return String(s === null || s === undefined ? "" : s)
            .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }
    function toast(msg, type) {
        var root = $("#toastRoot");
        var el = document.createElement("div");
        el.className = "toast " + (type || "success");
        el.textContent = msg;
        root.appendChild(el);
        setTimeout(function () { el.remove(); }, 2400);
    }
    function api(url, method, data) {
        if (url.indexOf("/api/") === 0) {
            var rest = url.slice(5), qi = rest.indexOf("?");
            url = window.RY_API(qi < 0 ? rest : rest.slice(0, qi), qi < 0 ? "" : rest.slice(qi + 1));
        }
        var opt = { method: method || "GET", headers: { "Content-Type": "application/json" } };
        if (data !== undefined) opt.body = JSON.stringify(data);
        return fetch(url, opt).then(function (r) { return r.json(); });
    }
    function refreshCaptcha() {
        var img = $("#captchaImg"), tip = $("#captchaTip");
        img.onerror = function () {
            img.style.display = "none";
            if (tip) { tip.style.display = "block"; tip.onclick = refreshCaptcha; }
        };
        img.onload = function () {
            img.style.display = "block";
            if (tip) tip.style.display = "none";
        };
        img.src = window.RY_API("captcha", "t=" + Date.now());
        $("#captcha").value = "";
    }
    function showLogin() {
        $("#loginPage").classList.remove("hidden");
        $("#mainPage").classList.add("hidden");
        refreshCaptcha();
        $("#captcha").focus();
    }
    function showMain() {
        $("#loginPage").classList.add("hidden");
        $("#mainPage").classList.remove("hidden");
        $("#topUserName").textContent = user.realname || user.username;
        $("#lockName").textContent = user.realname || user.username;
        $("#sideDept").textContent = "小程序管理";
        renderMenu();
        openTab("首页", "/admin/home", "home");
        var p = location.hash.replace(/^#/, "") || location.pathname;
        if (p && p !== "/" && p !== "/admin/login" && p !== "/admin/home") {
            var found = findMenuByUrl(p);
            if (found) openTab(found.name, found.url, found.id);
        }
    }
    function findMenuByUrl(url) {
        for (var i = 0; i < menus.length; i++) {
            if (menus[i].url === url) return menus[i];
            var kids = menus[i].children || [];
            for (var j = 0; j < kids.length; j++) {
                if (kids[j].url === url) return kids[j];
            }
        }
        return null;
    }
    function moduleToUrl(mod) {
        var map = {
            config: "/admin/config/index", dict: "/admin/dict/index",
            redtype: "/admin/redtype/index", adposition: "/admin/adposition/index",
            notice: "/admin/notice/index", adlist: "/admin/adlist/index",
            admin: "/admin/admin/index", role: "/admin/role/index",
            struct: "/admin/struct/index", menu: "/admin/menu/index",
            loginlog: "/admin/loginlog/index", weblist: "/admin/weblist/index",
            webad: "/admin/webad/index", staticapi: "/admin/staticapi/index",
            website: "/admin/website/index",
            webcat: "/admin/webcat/index", webpos: "/admin/webpos/index",
            wall: "/admin/wall/index",
            mp_apilist: "/admin/mp_apilist/index",
            mp_static: "/admin/mp_static/index", mp_images: "/admin/mp_images/index",
            mp_guide: "/admin/mp_guide/index", mp_plan: "/admin/mp_plan/index",
            mp_feedback: "/admin/mp_feedback/index",
            mp_download: "/admin/mp_download/index"
        };
        return map[mod] || "";
    }

    function renderMenu() {
        var html = "";
        menus.forEach(function (m) {
            if (m.children) {
                var openCls = (m.id === "mpdata" || String(m.id) === "200" || m.name === "小程序数据") ? ' class="open"' : "";
                html += '<li data-group="' + esc(m.id) + '"' + openCls + '><a><i class="fa ' + esc(m.icon || "fa-folder") + '"></i>' +
                    '<span class="nav-label">' + esc(m.name) + '</span><span class="fa arrow"></span></a>' +
                    '<ul class="nav nav-second-level">' + m.children.map(function (c) {
                        return '<li><a data-url="' + esc(c.url) + '" data-title="' + esc(c.name) + '" data-id="' + esc(c.id) + '">' + esc(c.name) + '</a></li>';
                    }).join("") + '</ul></li>';
            } else {
                var ext = m.blank ? ' target="_blank"' : "";
                html += '<li><a class="menu-item" data-url="' + esc(m.url) + '" data-title="' + esc(m.name) + '" data-id="' + esc(m.id) + '"' + ext + '>' +
                    '<i class="fa ' + esc(m.icon || "fa-link") + '"></i><span class="nav-label">' + esc(m.name) + '</span></a></li>';
            }
        });
        $("#sideMenu").innerHTML = html;
        $$("#sideMenu > li > a").forEach(function (a) {
            a.onclick = function () {
                var li = a.closest("li");
                if (li.querySelector(".nav-second-level")) {
                    li.classList.toggle("open");
                }
            };
        });
        $$("#sideMenu [data-url]").forEach(function (a) {
            a.onclick = function (e) {
                e.stopPropagation();
                if (a.getAttribute("target") === "_blank") { window.open(a.getAttribute("data-url"), "_blank"); return; }
                openTab(a.getAttribute("data-title"), a.getAttribute("data-url"), a.getAttribute("data-id"));
            };
        });
    }

    function syncMenuActive(id) {
        $$("#sideMenu .nav-second-level a, #sideMenu a.menu-item").forEach(function (a) {
            a.classList.toggle("active", a.getAttribute("data-id") === id);
        });
    }

    function openTab(title, url, id) {
        id = id || url;
        var existing = tabs.find(function (t) { return t.id === id; });
        if (existing) { activateTab(existing); return; }
        var tab = { id: id, title: title, url: url, el: null, iframe: null };
        var div = document.createElement("div");
        div.className = "menuTab";
        div.setAttribute("data-id", id);
        div.innerHTML = '<span>' + esc(title) + '</span><i class="fa fa-times tab-close" title="关闭"></i>';
        div.onclick = function (e) {
            if (e.target.classList.contains("tab-close")) { e.stopPropagation(); closeTab(id); }
            else activateTab(tab);
        };
        div.oncontextmenu = function (e) { showTabMenu(e, tab); };
        $("#tabsContent").appendChild(div);
        tab.el = div;

        var iframe = document.createElement("iframe");
        iframe.src = window.RY_HOME + "#" + url;
        iframe.setAttribute("data-id", id);
        iframe.style.display = "none";
        $("#mainContent").appendChild(iframe);
        tab.iframe = iframe;
        tabs.push(tab);
        activateTab(tab);
    }
    function activateTab(tab) {
        tabs.forEach(function (t) {
            var on = t.id === tab.id;
            t.el.classList.toggle("active", on);
            t.iframe.style.display = on ? "block" : "none";
        });
        activeTab = tab;
        syncMenuActive(tab.id);
        try { history.replaceState(null, "", "#" + tab.url); } catch (e) {}
    }
    function closeTab(id) {
        var idx = tabs.findIndex(function (t) { return t.id === id; });
        if (idx < 0) return;
        var tab = tabs[idx];
        tab.el.remove();
        tab.iframe.remove();
        tabs.splice(idx, 1);
        if (activeTab && activeTab.id === id) {
            var next = tabs[Math.min(idx, tabs.length - 1)];
            if (next) activateTab(next);
            else activeTab = null;
        }
    }
    function showTabMenu(e, tab) {
        e.preventDefault();
        var cm = $("#contextMenu");
        cm.innerHTML = '<a data-act="refresh">刷新此页</a><a data-act="close">关闭此页</a>' +
            '<a data-act="others">关闭其他</a><a data-act="all">关闭全部</a>';
        cm.style.left = Math.min(e.clientX, window.innerWidth - 150) + "px";
        cm.style.top = Math.min(e.clientY, window.innerHeight - 130) + "px";
        cm.classList.remove("hidden");
        $$("a", cm).forEach(function (a) {
            a.onclick = function () {
                var act = a.getAttribute("data-act");
                cm.classList.add("hidden");
                if (act === "refresh") tab.iframe.src = tab.url + (tab.url.indexOf("?") >= 0 ? "&" : "?") + "t=" + Date.now();
                else if (act === "close") closeTab(tab.id);
                else if (act === "others") tabs.slice().forEach(function (t) { if (t.id !== tab.id) closeTab(t.id); });
                else if (act === "all") { tabs.slice().forEach(function (t) { closeTab(t.id); }); openTab("首页", "/admin/home", "home"); }
            };
        });
    }
    window.openTabByModule = function (mod) {
        var url = moduleToUrl(mod);
        var found = findMenuByUrl(url);
        if (found) openTab(found.name, found.url, found.id);
    };

    function modal(title, body, foot, size) {
        var root = $("#modalRoot");
        root.innerHTML = '<div class="modal-mask"><div class="modal-box ' + (size || "modal-sm") + '">' +
            '<div class="modal-head"><span>' + esc(title) + '</span><span class="close" data-close="1">&times;</span></div>' +
            '<div class="modal-body">' + body + '</div>' +
            '<div class="modal-foot">' + (foot || '<button class="btn btn-default" data-close="1">关闭</button>') + '</div></div></div>';
        $$("[data-close]", root).forEach(function (el) { el.onclick = function () { root.innerHTML = ""; }; });
        $(".modal-mask", root).onclick = function (e) { if (e.target === this) root.innerHTML = ""; };
        return root;
    }

    function bindToolbar() {
        $("#btnMinimalize").onclick = function () { $("#mainPage").classList.toggle("minimalize"); };
        $("#btnClearCache").onclick = function () {
            api("/api/cache/clear", "POST", {}).then(function (r) {
                if (window.OPT) window.OPT.clear();
                toast(r.msg);
            });
        };
        $("#btnDoc").onclick = function () {
            modal("使用说明（固定根域名版）", '<p style="line-height:1.9;margin:0">本系统为<b>小程序轻量化后台</b>，固定公开基础地址 <code>http://127.0.0.1</code>（BASE_URL 只需填根域名），所有项目共用后端与同一个 SQLite 数据库：<br>' +
                '· <b>三类根路径</b>：接口 <code>/api/{接口编码}</code>、图片 <code>/uploads/xxx.jpg</code>、表格 JSON <code>/data/{表名}.json</code><br>' +
                '· <b>防冲突机制</b>：接口编码全局唯一、图片 128 位随机哈希文件名、表名等于接口编码，不依赖子路径或分库<br>' +
                '· <b>预留视频接口</b>：接口编辑中选择「视频接口」后，通过 <code>/api/video</code> 和 <code>/api/video/{编码}</code> 访问<br>' +
                '· <b>接口清单生成</b>：一键下载接口文档(.md)、<code>api.js</code>、完整 ZIP 接入包，并可一键复制 <b>WorkBuddy / 豆包工作 / 千问办公</b> 专用提示词融入小程序项目<br>' +
                '· <b>账号套餐与到期</b>（超级管理员）：在「小程序数据 → 账号套餐与到期」中设置接口数、单接口行数、图片数上限及到期时间；到期或停用仅限制后台写入，不影响公开读取<br>' +
                '· <b>图片素材 / 静态 JSON</b>：上传图片返回根域名直链；静态 JSON 支持一键生成到 <code>/data/</code><br>' +
                '· 所有数据实时写入 <code>data/ruoyi.db</code>，无需 Python 与第三方依赖（PHP 5.6+ 兼容）</p>',
                '<button class="btn btn-primary" data-close="1">知道了</button>', 'modal-sm');
        };
        $("#btnLock").onclick = function () {
            $("#lockPassword").value = "";
            $("#lockError").textContent = "";
            $("#lockLayer").classList.remove("hidden");
            $("#lockPassword").focus();
        };
        $("#btnUnlock").onclick = function () {
            api("/api/unlock", "POST", { password: $("#lockPassword").value }).then(function (res) {
                if (res.success) $("#lockLayer").classList.add("hidden");
                else $("#lockError").textContent = res.msg;
            });
        };
        $("#lockPassword").onkeydown = function (e) { if (e.key === "Enter") $("#btnUnlock").click(); };
        $("#btnFullscreen").onclick = function () {
            if (!document.fullscreenElement) document.documentElement.requestFullscreen && document.documentElement.requestFullscreen();
            else document.exitFullscreen && document.exitFullscreen();
        };
        $("#userToggle").onclick = function (e) {
            e.stopPropagation();
            $(".user-menu").classList.toggle("open");
        };
        document.addEventListener("click", function () { $(".user-menu").classList.remove("open"); $("#contextMenu").classList.add("hidden"); });
        $("#btnProfile").onclick = function () {
            openTab("个人中心", "/admin/admin/index", "admin");
        };
        $("#btnRepass").onclick = function () {
            var root = modal("修改密码",
                '<div class="form-field" style="margin-bottom:12px"><label>原密码</label><input type="password" id="oldPwd"></div>' +
                '<div class="form-field" style="margin-bottom:12px"><label>新密码</label><input type="password" id="newPwd"></div>' +
                '<div class="form-error" id="pwdErr"></div>',
                '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnSavePwd">确定</button>');
            $("#btnSavePwd", root).onclick = function () {
                api("/api/password", "POST", { old: $("#oldPwd").value, new: $("#newPwd").value }).then(function (res) {
                    if (res.success) { root.innerHTML = ""; toast(res.msg); }
                    else $("#pwdErr", root).textContent = res.msg;
                });
            };
        };
        function logout() {
            api("/api/logout").then(function () { location.href = window.RY_BASE + "/"; });
        }
        $("#btnLogout").onclick = logout;
        $("#sideLogout").onclick = logout;
        $("#tabLeft").onclick = function () { $("#pageTabs").scrollLeft -= 160; };
        $("#tabRight").onclick = function () { $("#pageTabs").scrollLeft += 160; };
        $("#tabReload").onclick = function () {
            if (activeTab) activeTab.iframe.src = activeTab.url + (activeTab.url.indexOf("?") >= 0 ? "&" : "?") + "t=" + Date.now();
        };
    }

    function bindLogin() {
        $("#captchaImg").onclick = refreshCaptcha;
        $("#loginForm").onsubmit = function (e) {
            e.preventDefault();
            var btn = $("#loginBtn");
            btn.disabled = true; btn.textContent = "登录中...";
            $("#loginError").textContent = "";
            api("/api/login", "POST", {
                username: $("#username").value.trim(),
                password: $("#password").value,
                captcha: $("#captcha").value.trim()
            }).then(function (res) {
                btn.disabled = false; btn.textContent = "登录";
                if (res.success) {
                    if ($("#remember").checked) localStorage.setItem("ry_account", JSON.stringify({u: $("#username").value.trim(), p: $("#password").value}));
                    else localStorage.removeItem("ry_account");
                    user = res.user;
                    api("/api/menu").then(function (m) {
                        menus = m.menus || [];
                        showMain();
                    });
                } else {
                    $("#loginError").textContent = res.msg || "登录失败";
                    refreshCaptcha();
                }
            }).catch(function () {
                btn.disabled = false; btn.textContent = "登录";
                $("#loginError").textContent = "网络请求失败";
                refreshCaptcha();
            });
        };
    }

    api("/api/session").then(function (res) {
        if (res.logged) {
            user = res.user;
            return api("/api/menu").then(function (m) {
                menus = m.menus || [];
                showMain();
            });
        }
        showLogin();
    });
    bindLogin();
    bindToolbar();
})();
