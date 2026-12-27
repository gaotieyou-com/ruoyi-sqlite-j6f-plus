/* 内容页通用渲染器：搜索 / 分页 / 增删改 / 树表 / 仪表盘 / 网站设置 */
(function () {
    var state = {};
    var expanded = {};
    var treeAllOpen = false;

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function esc(s) {
        return String(s === null || s === undefined ? "" : s)
            .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    }
    function toast(msg, type) {
        var root = window.parent && window.parent.document.getElementById("toastRoot")
            ? window.parent.document.getElementById("toastRoot") : document.getElementById("toastRoot");
        if (!root) root = document.getElementById("toastRoot");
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
        return fetch(url, opt).then(function (r) { return r.json(); }).then(function (res) {
            if (res.code === 101 && window.top !== window.self) {
                window.top.location.href = window.RY_BASE + "/";
                throw new Error("请先登录");
            }
            return res;
        });
    }
    function nowStr() {
        var d = new Date(), p = function (n) { return n < 10 ? "0" + n : "" + n; };
        return d.getFullYear() + "-" + p(d.getMonth() + 1) + "-" + p(d.getDate()) + " " +
            p(d.getHours()) + ":" + p(d.getMinutes()) + ":" + p(d.getSeconds());
    }
    function parseOptions(spec) {
        if (!spec) return Promise.resolve([]);
        if (spec.indexOf("static:") === 0) {
            return Promise.resolve(spec.slice(7).split(",").map(function (kv) {
                var p = kv.split("=");
                return { value: p[0], label: p.length > 1 ? p[1] : p[0] };
            }));
        }
        if (spec.indexOf("Tree") === spec.length - 4) {
            return api("/api/tree?module=" + encodeURIComponent(spec.slice(0, -4).toLowerCase())).then(function (res) {
                return (res.nodes || []).map(function (n) {
                    return { value: n.id, label: (n.name || n.title) + " (#" + n.id + ")" };
                });
            });
        }
        return OPT.get(spec);
    }
    function ensureOptions(cfg) {
        var specs = {};
        function add(s) { if (s && s.indexOf("static:") !== 0) specs[s] = true; }
        (cfg.search || []).forEach(function (s) { add(s.options); });
        (cfg.columns || []).forEach(function (c) {
            if (c.formatter && c.formatter._optKey) add(c.formatter._optKey);
        });
        (cfg.form || []).forEach(function (f) { add(f.options); });
        return Promise.all(Object.keys(specs).map(function (k) { return parseOptions(k); }));
    }

    function renderCell(col, row) {
        var v = row[col.field];
        if (col.formatter) return col.formatter(v, row);
        var txt = v === null || v === undefined ? "" : String(v);
        if (col.ellipsis && txt.length > 46) txt = txt.slice(0, 46) + "…";
        return esc(txt);
    }

    function closeModal() {
        var root = $("#modalRoot");
        if (root) root.innerHTML = "";
    }
    function showModal(title, bodyHtml, footHtml, size) {
        var root = $("#modalRoot");
        root.innerHTML = '<div class="modal-mask"><div class="modal-box ' + (size || "") + '">' +
            '<div class="modal-head"><span>' + esc(title) + '</span><span class="close" data-close="1">&times;</span></div>' +
            '<div class="modal-body">' + bodyHtml + '</div>' +
            '<div class="modal-foot">' + (footHtml || '<button class="btn btn-default" data-close="1">关闭</button>') + '</div>' +
            '</div></div>';
        $$("[data-close]", root).forEach(function (el) {
            el.onclick = function () { closeModal(); };
        });
        $(".modal-mask", root).onclick = function (e) { if (e.target === this) closeModal(); };
        return root;
    }

    /* ========== 列表页 ========== */
    function renderModule(mod) {
        var cfg = MODULES[mod];
        if (!cfg) {
            $(".container-div").innerHTML = '<div class="empty-row">未找到模块：' + esc(mod) + '</div>';
            return;
        }
        state = { mod: mod, cfg: cfg, page: 1, limit: 10, total: 0, rows: [], selected: {}, westId: "", sort: "id", order: "asc" };
        expanded = {};
        treeAllOpen = false;

        ensureOptions(cfg).then(function () {
            var html = '<div class="container-div">';
            if (cfg.west) {
                html += '<div class="split-layout"><div class="west-panel">' +
                    '<div class="west-header"><span><i class="fa fa-sitemap"></i> ' + esc(cfg.west.title) + '</span>' +
                    '<span class="tools"><a data-west-refresh title="刷新"><i class="fa fa-refresh"></i></a>' +
                    '<a data-west-expand title="展开"><i class="fa fa-chevron-down"></i></a>' +
                    '<a data-west-collapse title="折叠"><i class="fa fa-chevron-up"></i></a></span></div>' +
                    '<div class="west-body" id="westTree"></div></div><div class="center-panel">';
            }
            // 搜索区
            html += '<div class="search-collapse"><form id="searchForm" onsubmit="return false;"><div class="select-list"><ul>';
            (cfg.search || []).forEach(function (s) {
                html += '<li>' + esc(s.label) + '：';
                if (s.type === "select") {
                    html += '<select data-search="' + esc(s.name) + '" data-options="' + esc(s.options || "") + '"><option value="">所有</option></select>';
                } else if (s.type === "daterange") {
                    html += '<input type="date" data-search="' + esc(s.name) + '[start]"><span class="date-sep">-</span>' +
                        '<input type="date" data-search="' + esc(s.name) + '[end]">';
                } else {
                    html += '<input type="text" data-search="' + esc(s.name) + '" autocomplete="off">';
                }
                html += '</li>';
            });
            html += '<li><a class="btn btn-primary btn-rounded btn-sm" id="btnSearch"><i class="fa fa-search"></i> 搜索</a>' +
                '<a class="btn btn-warning btn-rounded btn-sm" id="btnReset" style="margin-left:6px"><i class="fa fa-refresh"></i> 重置</a></li>';
            html += '</ul></div></form></div>';

            // 工具栏
            html += '<div class="table-card"><div class="table-toolbar"><div class="table-toolbar-left">';
            if (!cfg.noAdd) html += '<a class="btn btn-success btn-sm" id="btnAdd"><i class="fa fa-plus"></i> 新增</a>';
            if (!cfg.noEdit) html += '<a class="btn btn-primary btn-sm" id="btnEdit" disabled><i class="fa fa-edit"></i> 修改</a>';
            html += '<a class="btn btn-danger btn-sm" id="btnDelete" disabled><i class="fa fa-remove"></i> 删除</a>';
            if (cfg.clearBtn) html += '<a class="btn btn-danger btn-sm" id="btnClearLog"><i class="fa fa-trash"></i> 清空</a>';
            if (cfg.cacheBtn) html += '<a class="btn btn-default btn-sm" id="btnCleanCache"><i class="fa fa-eraser"></i> 清理缓存</a>';
            if (cfg.tree) html += '<a class="btn btn-default btn-sm" id="btnTreeToggle"><i class="fa fa-plus-square-o"></i> 展开/折叠</a>';
            html += '</div><div class="table-toolbar-right">' +
                '<a class="btn btn-default btn-sm" id="btnExport"><i class="fa fa-download"></i> 导出</a>' +
                '<a class="btn btn-default btn-sm" id="btnRefresh"><i class="fa fa-refresh"></i> 刷新</a>' +
                '</div></div>';

            // 表格
            html += '<div class="table-wrap"><table class="data-table ' + (cfg.tree ? "tree-table" : "") + '" id="dataTable"><thead><tr>';
            html += '<th style="width:36px"><input type="checkbox" id="checkAll"></th>';
            (cfg.columns || []).forEach(function (c) {
                if (c.visible === false) return;
                html += '<th' + (c.align === "center" ? ' class="center"' : "") + (c.width ? ' style="width:' + c.width + 'px"' : "") + '>' + esc(c.title) + '</th>';
            });
            html += '<th class="center" style="width:175px">操作</th></tr></thead><tbody id="tbody"></tbody></table></div>';
            html += '<div class="pagination-bar"><div id="pageInfo"></div><div class="pages" id="pageBtns"></div></div></div>';
            if (cfg.west) html += '</div></div>';
            html += '</div>';

            $("#contentRoot").innerHTML = html;

            // 填充搜索下拉
            $$("[data-options]").forEach(function (sel) {
                var spec = sel.getAttribute("data-options");
                parseOptions(spec).then(function (list) {
                    var cur = sel.value;
                    sel.innerHTML = '<option value="">所有</option>' + list.map(function (o) {
                        return '<option value="' + esc(o.value) + '">' + esc(o.label) + '</option>';
                    }).join("");
                    sel.value = cur;
                });
            });

            bindModuleEvents();
            if (cfg.west) loadWestTree();
            loadData();
        });
    }

    function loadWestTree() {
        var cfg = state.cfg;
        var type = cfg.west.type;
        api("/api/tree?module=" + type).then(function (res) {
            var nodes = res.nodes || [];
            var openAll = true;
            function draw() {
                var box = $("#westTree");
                if (!box) return;
                box.innerHTML = '<div class="tree-node ' + (!state.westId ? "active" : "") + '" data-id=""><i class="fa fa-home"></i> 全部</div>' +
                    renderTreeNodes(nodes, "0", 0, openAll, state.westId, type);
                $$(".tree-node", box).forEach(function (el) {
                    el.onclick = function (e) {
                        if (e.target.closest(".tree-toggle")) return;
                        state.westId = el.getAttribute("data-id") || "";
                        state.page = 1;
                        draw();
                        loadData();
                    };
                });
                $$(".tree-toggle", box).forEach(function (el) {
                    el.onclick = function () {
                        var pid = el.getAttribute("data-pid");
                        expanded["west_" + pid] = !expanded["west_" + pid];
                        draw();
                    };
                });
            }
            draw();
            $$("[data-west-expand]").forEach(function (el) { el.onclick = function () { openAll = true; expanded = {}; draw(); }; });
            $$("[data-west-collapse]").forEach(function (el) { el.onclick = function () { openAll = false; expanded = {}; draw(); }; });
            $("[data-west-refresh]").onclick = function () { loadWestTree(); loadData(); };
        });
    }

    function renderTreeNodes(nodes, pid, depth, openAll, activeId, prefix) {
        var children = nodes.filter(function (n) { return String(n.pId) === String(pid); });
        if (!children.length) return "";
        var html = "";
        children.forEach(function (n) {
            var hasChild = nodes.some(function (x) { return String(x.pId) === String(n.id); });
            var isOpen = openAll ? true : !!expanded[prefix + "_" + n.id];
            html += '<div class="tree-node ' + (String(activeId) === String(n.id) ? "active" : "") + '" data-id="' + esc(n.id) + '" style="padding-left:' + (6 + depth * 14) + 'px">' +
                '<span class="tree-toggle" data-pid="' + esc(n.id) + '">' + (hasChild ? '<i class="fa ' + (isOpen ? "fa-chevron-down" : "fa-chevron-right") + '"></i>' : "") + '</span>' +
                '<i class="fa ' + (hasChild ? "fa-folder-o" : "fa-file-o") + '"></i> ' + esc(n.name || n.title || n.id) + '</div>';
            if (hasChild && isOpen) html += renderTreeNodes(nodes, n.id, depth + 1, openAll, activeId, prefix);
        });
        return html;
    }

    function getFilters() {
        var f = {};
        $$("[data-search]").forEach(function (el) {
            var v = el.value.trim();
            if (v) f[el.getAttribute("data-search")] = v;
        });
        if (state.cfg.west) {
            if (state.cfg.west.type === "struct") f.structId = state.westId;
            else if (state.cfg.west.type === "webcat") f.catid = state.westId;
        }
        return f;
    }

    function loadData() {
        if (state.cfg.tree) {
            return api("/api/tree?module=" + state.mod).then(function (res) {
                var nodes = res.nodes || [];
                var filters = getFilters();
                var matched = nodes.filter(function (n) { return nodeMatches(n, filters); });
                var keep = {};
                matched.forEach(function (n) {
                    var cur = n;
                    var guard = 0;
                    while (cur && guard++ < 30) {
                        keep[String(cur.id)] = true;
                        cur = nodes.find(function (x) { return String(x.id) === String(cur.pId); });
                    }
                });
                var visible = nodes.filter(function (n) { return keep[String(n.id)]; });
                state.rows = visible;
                state.total = matched.length;
                renderTreeTable(visible, nodes);
                renderPager();
            });
        }
        return api("/api/list", "POST", {
            module: state.mod, page: state.page, limit: state.limit,
            sort: state.sort, order: state.order, filters: getFilters()
        }).then(function (res) {
            state.rows = res.rows || [];
            state.total = res.total || 0;
            renderRows(state.rows);
            renderPager();
        });
    }

    function nodeMatches(n, f) {
        for (var k in f) {
            if (!f[k]) continue;
            var v = String(n[k] === undefined || n[k] === null ? "" : n[k]);
            if (k.indexOf("like[") === 0) {
                var field = k.slice(5, -1);
                if (String(n[field] || "").toLowerCase().indexOf(String(f[k]).toLowerCase()) < 0) return false;
            } else if (k.indexOf("where[") === 0) {
                var f2 = k.slice(6, -1);
                if (String(n[f2] || "") !== String(f[k])) return false;
            } else if (String(n[k] || "") !== String(f[k])) return false;
        }
        return true;
    }

    function renderTreeTable(rows, allNodes) {
        var childrenMap = {};
        rows.forEach(function (r) {
            var p = String(r.pId);
            (childrenMap[p] = childrenMap[p] || []).push(r);
        });
        var seq = {};
        function walk(pid, depth) {
            var list = childrenMap[pid] || [];
            list.forEach(function (r) {
                seq[String(r.id)] = { row: r, depth: depth };
                walk(String(r.id), depth + 1);
            });
        }
        walk("0", 0);
        // 补挂父节点不在结果中的孤立节点
        rows.forEach(function (r) {
            if (!seq[String(r.id)]) seq[String(r.id)] = { row: r, depth: 0 };
        });
        var ordered = [];
        rows.forEach(function (r) { if (seq[String(r.id)]) ordered.push(seq[String(r.id)]); });
        var tbody = $("#tbody");
        tbody.innerHTML = ordered.map(function (item) {
            var r = item.row, depth = item.depth;
            var hasChild = (childrenMap[String(r.id)] || []).length > 0;
            var isOpen = treeAllOpen ? true : expanded[String(r.id)] !== false;
            var cells = (state.cfg.columns || []).map(function (c, i) {
                if (c.visible === false) return "";
                if (i === 0 && c.tree) {
                    return '<td><span class="tree-indent" style="width:' + (depth * 18) + 'px"></span>' +
                        (hasChild ? '<span class="tree-toggle" data-toggle-id="' + esc(r.id) + '"><i class="fa ' +
                            (isOpen ? "fa-chevron-down" : "fa-chevron-right") + '"></i></span> ' : "") +
                        '<span class="tree-title" data-edit-id="' + esc(r.id) + '">' + esc(r[c.field] || "") + '</span></td>';
                }
                return '<td' + (c.align === "center" ? ' class="center"' : "") + '>' + renderCell(c, r) + '</td>';
            }).join("");
            return '<tr data-id="' + esc(r.id) + '"' + (state.selected[r.id] ? ' class="selected-row"' : "") + '>' +
                '<td><input type="checkbox" class="row-check" value="' + esc(r.id) + '"' + (state.selected[r.id] ? " checked" : "") + '></td>' +
                cells + '<td class="center">' + rowActions(r) + '</td></tr>';
        }).join("") || '<tr><td colspan="20" class="empty-row">暂无数据</td></tr>';
        bindRowEvents(tbody);
        $$("[data-toggle-id]", tbody).forEach(function (el) {
            el.onclick = function () {
                var id = el.getAttribute("data-toggle-id");
                if (treeAllOpen) {
                    treeAllOpen = false;
                    rows.forEach(function (r) { expanded[String(r.id)] = true; });
                }
                expanded[id] = (expanded[id] !== false) ? false : true;
                renderTreeTable(rows, allNodes);
            };
        });
    }

    function renderRows(rows) {
        var tbody = $("#tbody");
        tbody.innerHTML = rows.map(function (r) {
            var cells = (state.cfg.columns || []).map(function (c) {
                if (c.visible === false) return "";
                return '<td' + (c.align === "center" ? ' class="center"' : "") + '>' + renderCell(c, r) + '</td>';
            }).join("");
            return '<tr data-id="' + esc(r.id) + '"' + (state.selected[r.id] ? ' class="selected-row"' : "") + '>' +
                '<td><input type="checkbox" class="row-check" value="' + esc(r.id) + '"' + (state.selected[r.id] ? " checked" : "") + '></td>' +
                cells + '<td class="center">' + rowActions(r) + '</td></tr>';
        }).join("") || '<tr><td colspan="20" class="empty-row">暂无数据</td></tr>';
        bindRowEvents(tbody);
    }

    function rowActions(r) {
        var html = "";
        if (!state.cfg.noEdit) html += '<a class="btn btn-success btn-xs" data-edit-id="' + esc(r.id) + '"><i class="fa fa-edit"></i>编辑</a> ';
        html += '<a class="btn btn-danger btn-xs" data-del-id="' + esc(r.id) + '"><i class="fa fa-remove"></i>删除</a>';
        (state.cfg.rowBtns || []).forEach(function (b) {
            html += ' <a class="btn btn-info btn-xs" data-row-action="' + b.action + '" data-id="' + esc(r.id) + '"><i class="fa ' + b.icon + '"></i>' + b.label + '</a>';
        });
        return html;
    }

    function bindRowEvents(root) {
        $$("[data-edit-id]", root).forEach(function (el) {
            el.onclick = function () { editRow(el.getAttribute("data-edit-id")); };
        });
        $$("[data-del-id]", root).forEach(function (el) {
            el.onclick = function () { deleteRows([el.getAttribute("data-del-id")]); };
        });
        $$("[data-row-action]", root).forEach(function (el) {
            el.onclick = function () {
                var act = el.getAttribute("data-row-action"), id = el.getAttribute("data-id");
                var row = state.rows.find(function (x) { return String(x.id) === String(id); }) || {};
                if (act === "dictData") openDictData(row);
                else if (act === "roleMenu") openRoleMenu(row);
                else if (act === "wallPrize") openWallPrize(row);
            };
        });
        $$(".row-check", root).forEach(function (el) {
            el.onchange = function () {
                var id = el.value;
                if (el.checked) state.selected[id] = el.closest("tr");
                else delete state.selected[id];
                el.closest("tr").classList.toggle("selected-row", el.checked);
                syncToolbar();
            };
        });
    }

    function selectedIds() { return Object.keys(state.selected); }
    function syncToolbar() {
        var n = selectedIds().length;
        var bEdit = $("#btnEdit"), bDel = $("#btnDelete");
        if (bEdit) bEdit.disabled = n !== 1;
        if (bDel) bDel.disabled = n === 0;
    }

    function renderPager() {
        var pages = Math.max(1, Math.ceil(state.total / state.limit));
        if (state.page > pages) state.page = pages;
        $("#pageInfo").innerHTML = '共 <b>' + state.total + '</b> 条记录，第 ' + state.page + ' / ' + pages + ' 页 &nbsp; 每页 ' +
            '<select id="pageSizeSel">' + [10, 25, 50].map(function (n) {
                return '<option value="' + n + '"' + (state.limit === n ? " selected" : "") + '>' + n + ' 条</option>';
            }).join("") + '</select>';
        $("#pageSizeSel").onchange = function () { state.limit = parseInt(this.value); state.page = 1; loadData(); };
        var html = '<button class="page-btn" data-p="1"' + (state.page === 1 ? " disabled" : "") + '>首页</button>' +
            '<button class="page-btn" data-p="' + (state.page - 1) + '"' + (state.page === 1 ? " disabled" : "") + '>上一页</button>';
        var start = Math.max(1, state.page - 2), end = Math.min(pages, start + 4);
        start = Math.max(1, end - 4);
        for (var i = start; i <= end; i++) {
            html += '<button class="page-btn ' + (i === state.page ? "active" : "") + '" data-p="' + i + '">' + i + '</button>';
        }
        html += '<button class="page-btn" data-p="' + (state.page + 1) + '"' + (state.page === pages ? " disabled" : "") + '>下一页</button>' +
            '<button class="page-btn" data-p="' + pages + '"' + (state.page === pages ? " disabled" : "") + '>末页</button>';
        $("#pageBtns").innerHTML = html;
        $$("#pageBtns .page-btn").forEach(function (b) {
            b.onclick = function () { state.page = parseInt(b.getAttribute("data-p")); loadData(); };
        });
    }

    function bindModuleEvents() {
        $("#btnSearch").onclick = function () { state.page = 1; state.selected = {}; loadData(); syncToolbar(); };
        $("#btnReset").onclick = function () {
            $$("[data-search]").forEach(function (el) { el.value = ""; });
            state.westId = ""; state.page = 1; state.selected = {};
            if (state.cfg.west) loadWestTree();
            loadData(); syncToolbar();
        };
        $("#checkAll").onchange = function () {
            var ck = this.checked;
            $$(".row-check").forEach(function (el) {
                el.checked = ck;
                if (ck) state.selected[el.value] = true; else delete state.selected[el.value];
                el.closest("tr").classList.toggle("selected-row", ck);
            });
            syncToolbar();
        };
        if ($("#btnAdd")) $("#btnAdd").onclick = function () { openForm(null); };
        if ($("#btnEdit")) $("#btnEdit").onclick = function () {
            var ids = selectedIds();
            if (ids.length === 1) editRow(ids[0]);
        };
        if ($("#btnDelete")) $("#btnDelete").onclick = function () { deleteRows(selectedIds()); };
        if ($("#btnRefresh")) $("#btnRefresh").onclick = loadData;
        if ($("#btnCleanCache")) $("#btnCleanCache").onclick = function () {
            api("/api/cache/clear", "POST", {}).then(function (res) {
                if (window.OPT) window.OPT.clear();
                toast(res.msg);
            });
        };
        if ($("#btnExport")) $("#btnExport").onclick = function () {
            window.location.href = window.RY_API("export", "module=" + encodeURIComponent(state.mod));
            toast("正在导出 CSV");
        };
        if ($("#btnClearLog")) $("#btnClearLog").onclick = function () {
            if (!confirm("确定要清空所有登录日志吗？")) return;
            api("/api/loginlog/clear", "POST", {}).then(function (res) { toast(res.msg); loadData(); });
        };
        if ($("#btnTreeToggle")) $("#btnTreeToggle").onclick = function () {
            treeAllOpen = !treeAllOpen;
            expanded = {};
            loadData();
        };
    }

    function editRow(id) {
        var row = state.rows.find(function (x) { return String(x.id) === String(id); });
        if (row) openForm(row);
    }

    function deleteRows(ids) {
        if (!ids.length) return;
        if (!confirm("确认删除选中的 " + ids.length + " 条记录吗？")) return;
        api("/api/delete", "POST", { module: state.mod, ids: ids }).then(function (res) {
            toast(res.msg, res.success ? "success" : "error");
            state.selected = {};
            syncToolbar();
            loadData();
        });
    }

    function buildFormFields(cfg, row) {
        var specs = cfg.form || [];
        var html = '<div class="form-grid">';
        var promiseList = specs.map(function (f) {
            return parseOptions(f.options).then(function (list) {
                var val = row && row[f.name] !== undefined && row[f.name] !== null ? String(row[f.name]) : (f.value || "");
                if (f.name === "password" && row && row.id) val = "";
                var full = f.full ? " full" : "";
                var req = f.required ? '<span class="req">*</span>' : "";
                var field = '<div class="form-field' + full + '"><label>' + esc(f.label) + req + '</label>';
                if (f.type === "textarea") {
                    field += '<textarea name="' + esc(f.name) + '" placeholder="' + esc(f.placeholder || "") + '">' + esc(val) + '</textarea>';
                } else if (f.type === "select") {
                    field += '<select name="' + esc(f.name) + '">' +
                        '<option value="">' + esc(f.emptyText || "请选择") + '</option>' +
                        list.map(function (o) {
                            return '<option value="' + esc(o.value) + '"' + (String(o.value) === val ? " selected" : "") + '>' + esc(o.label) + '</option>';
                        }).join("") + '</select>';
                } else if (f.type === "radio") {
                    field += '<div class="radio-group">' + list.map(function (o) {
                        return '<label><input type="radio" name="' + esc(f.name) + '" value="' + esc(o.value) + '"' +
                            (String(o.value) === val ? " checked" : "") + '> ' + esc(o.label) + '</label>';
                    }).join("") + '</div>';
                } else {
                    field += '<input type="' + (f.type || "text") + '" name="' + esc(f.name) + '" value="' + esc(val) + '" placeholder="' + esc(f.placeholder || "") + '">';
                }
                field += '</div>';
                return field;
            });
        });
        return Promise.all(promiseList).then(function (parts) { return html + parts.join("") + '</div>'; });
    }

    function openForm(row) {
        var cfg = state.cfg;
        var isEdit = !!(row && row.id);
        buildFormFields(cfg, row).then(function (fieldsHtml) {
            var body = fieldsHtml + '<div class="form-error" id="formError"></div>';
            var foot = '<button class="btn btn-default" data-close="1">取消</button>' +
                '<button class="btn btn-primary" id="btnSubmitForm"><i class="fa fa-check"></i> 保存</button>';
            var root = showModal((isEdit ? "修改" : "添加") + cfg.modalName, body, foot);
            $("#btnSubmitForm", root).onclick = function () {
                var data = isEdit ? { id: row.id } : {};
                $$("[name]", $(".modal-body", root)).forEach(function (el) {
                    if (el.type === "radio") { if (el.checked) data[el.name] = el.value; }
                    else data[el.name] = el.value;
                });
                var miss = (cfg.form || []).find(function (f) { return f.required && !String(data[f.name] || "").trim(); });
                if (miss) { $("#formError", root).textContent = "请填写：" + miss.label; return; }
                if (isEdit && cfg.table === "admin" && !data.password) delete data.password;
                if (!isEdit) {
                    data.create_time = nowStr();
                    data.update_time = nowStr();
                } else {
                    data.update_time = nowStr();
                }
                api("/api/save", "POST", { module: cfg.table, row: data }).then(function (res) {
                    if (res.success) {
                        closeModal();
                        toast(res.msg);
                        loadData();
                    } else {
                        $("#formError", root).textContent = res.msg;
                    }
                });
            };
        });
    }

    /* ========== 子模块弹窗 ========== */
    function openDictData(row) {
        var type = row.type;
        api("/api/list", "POST", { module: "dict_data", limit: 100, page: 1,
            filters: { "where[dict_type]": type } }).then(function (res) {
            var rows = res.rows || [];
            var body = '<div class="table-card"><table class="data-table"><thead><tr>' +
                '<th>字典标签</th><th>字典键值</th><th>样式</th><th>排序</th><th>状态</th><th>操作</th></tr></thead><tbody id="ddBody">' +
                rows.map(function (r) {
                    return '<tr data-id="' + esc(r.id) + '">' +
                        '<td><input class="dd-edit" data-k="dict_label" value="' + esc(r.dict_label) + '"></td>' +
                        '<td><input class="dd-edit" data-k="dict_value" value="' + esc(r.dict_value) + '"></td>' +
                        '<td><input class="dd-edit" data-k="list_class" value="' + esc(r.list_class) + '"></td>' +
                        '<td><input class="dd-edit" data-k="listsort" value="' + esc(r.listsort) + '" style="width:60px"></td>' +
                        '<td>' + statusFmt(r.status) + '</td>' +
                        '<td><a class="btn btn-danger btn-xs dd-del" data-id="' + esc(r.id) + '">删除</a></td></tr>';
                }).join("") + '</tbody></table></div>' +
                '<div style="margin-top:10px"><b>新增字典项</b><div class="form-grid" style="margin-top:8px">' +
                '<div class="form-field"><label>字典标签</label><input id="ddNewLabel"></div>' +
                '<div class="form-field"><label>字典键值</label><input id="ddNewValue"></div>' +
                '<div class="form-field"><label>样式</label><input id="ddNewClass" value="primary"></div>' +
                '<div class="form-field"><label>排序</label><input id="ddNewSort" value="0"></div></div></div>';
            var foot = '<button class="btn btn-default" data-close="1">关闭</button><button class="btn btn-primary" id="ddSave">保存全部</button>';
            var root = showModal("字典数据 - " + (row.name || row.type), body, foot, "modal-lg");
            $$(".dd-del", root).forEach(function (a) {
                a.onclick = function () {
                    if (!confirm("确认删除该字典项？")) return;
                    api("/api/delete", "POST", { module: "dict_data", ids: [a.getAttribute("data-id")] }).then(function () {
                        openDictData(row);
                    });
                };
            });
            $("#ddSave", root).onclick = function () {
                var tasks = $$("#ddBody tr", root).map(function (tr) {
                    var d = { id: tr.getAttribute("data-id"), dict_type: type, status: "1" };
                    $$(".dd-edit", tr).forEach(function (inp) { d[inp.getAttribute("data-k")] = inp.value; });
                    return api("/api/save", "POST", { module: "dict_data", row: d });
                });
                var lbl = $("#ddNewLabel", root).value.trim(), val = $("#ddNewValue", root).value.trim();
                if (lbl && val) {
                    tasks.push(api("/api/save", "POST", { module: "dict_data", row: {
                        dict_type: type, dict_label: lbl, dict_value: val,
                        list_class: $("#ddNewClass", root).value.trim() || "default",
                        listsort: $("#ddNewSort", root).value.trim() || "0", status: "1"
                    }}));
                }
                Promise.all(tasks).then(function () {
                    OPT.clear(); closeModal(); toast("字典数据已保存"); loadData();
                });
            };
        });
    }

    function openRoleMenu(row) {
        Promise.all([api("/api/tree?module=menu"), api("/api/role/menu?role_id=" + encodeURIComponent(row.id))])
            .then(function (arr) {
                var nodes = arr[0].nodes || [], checked = arr[1].checked || [];
                var body = '<div id="rmTree" style="max-height:440px;overflow:auto;border:1px solid #e7eaec;padding:10px">' +
                    renderCheckTree(nodes, "0", 0, checked) + '</div>';
                var foot = '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="rmSave">保存权限</button>';
                var root = showModal("菜单权限 - " + (row.name || ""), body, foot);
                $("#rmSave", root).onclick = function () {
                    var ids = $$('#rmTree input[type=checkbox]:checked', root).map(function (c) { return c.value; });
                    api("/api/role/menu", "POST", { role_id: row.id, menu_ids: ids }).then(function (res) {
                        toast(res.msg); closeModal();
                    });
                };
            });
    }
    function renderCheckTree(nodes, pid, depth, checked) {
        return nodes.filter(function (n) { return String(n.pId) === String(pid); }).map(function (n) {
            return '<div style="padding:4px 0 4px ' + (depth * 20) + 'px">' +
                '<label><input type="checkbox" value="' + esc(n.id) + '"' + (checked.indexOf(String(n.id)) >= 0 ? " checked" : "") + '> ' +
                esc(n.name) + ' <span style="color:#999">(' + esc(n.type || "") + ')</span></label></div>' +
                renderCheckTree(nodes, n.id, depth + 1, checked);
        }).join("");
    }

    function openWallPrize(row) {
        api("/api/list", "POST", { module: "wallprize", limit: 50, page: 1,
            filters: { "where[wall_id]": row.id } }).then(function (res) {
            var rows = res.rows || [];
            var body = '<div class="table-card"><table class="data-table"><thead><tr><th>奖项名称</th><th>名额</th><th>排序</th><th>操作</th></tr></thead><tbody id="wpBody">' +
                rows.map(function (r) {
                    return '<tr data-id="' + esc(r.id) + '"><td><input class="wp-edit" data-k="title" value="' + esc(r.title) + '"></td>' +
                        '<td><input class="wp-edit" data-k="num" value="' + esc(r.num) + '" style="width:70px"></td>' +
                        '<td><input class="wp-edit" data-k="listsort" value="' + esc(r.listsort) + '" style="width:70px"></td>' +
                        '<td><a class="btn btn-danger btn-xs wp-del" data-id="' + esc(r.id) + '">删除</a></td></tr>';
                }).join("") + '</tbody></table></div>' +
                '<div style="margin-top:10px"><b>新增奖项</b> <input id="wpNewTitle" placeholder="奖项名称" style="width:140px"> ' +
                '<input id="wpNewNum" placeholder="名额" style="width:70px"></div>';
            var root = showModal("奖项设置 - " + (row.title || ""), body,
                '<button class="btn btn-default" data-close="1">关闭</button><button class="btn btn-primary" id="wpSave">保存</button>');
            $$(".wp-del", root).forEach(function (a) {
                a.onclick = function () {
                    api("/api/delete", "POST", { module: "wallprize", ids: [a.getAttribute("data-id")] }).then(function () { openWallPrize(row); });
                };
            });
            $("#wpSave", root).onclick = function () {
                var tasks = $$("#wpBody tr", root).map(function (tr) {
                    var d = { id: tr.getAttribute("data-id"), wall_id: row.id };
                    $$(".wp-edit", tr).forEach(function (i) { d[i.getAttribute("data-k")] = i.value; });
                    return api("/api/save", "POST", { module: "wallprize", row: d });
                });
                var t = $("#wpNewTitle", root).value.trim();
                if (t) tasks.push(api("/api/save", "POST", { module: "wallprize", row: {
                    wall_id: row.id, title: t, num: $("#wpNewNum", root).value.trim() || "1",
                    listsort: "9", status: "1", create_time: nowStr()
                }}));
                Promise.all(tasks).then(function () { closeModal(); toast("奖项已保存"); });
            };
        });
    }

    /* ========== 首页仪表盘 ========== */
    function lmInline(s) {
        var links = [];
        var t = String(s || "").replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g, function (_, label, url) {
            links.push('<a class="lm-a" href="' + esc(url) + '" target="_blank" rel="noopener noreferrer">' + esc(label) + '</a>');
            return "\u0001" + (links.length - 1) + "\u0001";
        });
        t = esc(t);
        t = t.replace(/(https?:\/\/[^\s<"'\u0001，。；、）)]+)/g, function (m) {
            var clean = m.replace(/[，。；、]+$/, "");
            return '<a class="lm-a" href="' + clean.replace(/&amp;/g, "&") + '" target="_blank" rel="noopener noreferrer">' + clean + '</a>' + m.slice(clean.length);
        });
        t = t.replace(/\u0001(\d+)\u0001/g, function (_, i) { return links[Number(i)]; });
        t = t.replace(/\*\*([^*]+)\*\*/g, "<strong>$1</strong>")
             .replace(/`([^`]+)`/g, "<code>$1</code>");
        return t;
    }

    function renderLinkmengPanel(md) {
        var lines = String(md || "").replace(/\r/g, "").split("\n");
        var title = "LinkMeng · 上云优惠与服务器推荐";
        var sections = [], cur = null;
        lines.forEach(function (line) {
            var h1 = line.match(/^#\s+(.+)/);
            var h2 = line.match(/^##\s+(.+)/);
            if (h1) { title = h1[1]; return; }
            if (h2) { cur = { title: h2[1], lines: [] }; sections.push(cur); return; }
            if (cur) cur.lines.push(line);
        });

        var offerSec = sections.filter(function (s) { return s.title.indexOf("优惠入口") >= 0; })[0] || sections[0];
        var offers = [];
        if (offerSec) {
            offerSec.lines.forEach(function (raw) {
                var line = raw.replace(/^\s+|\s+$/g, "");
                if (line.charAt(0) !== "|") return;
                var endBar = line.lastIndexOf("|");
                if (endBar <= 0) return;
                var cells = line.slice(1, endBar).split("|").map(function (c) { return c.replace(/^\s+|\s+$/g, ""); });
                if (cells.length < 4) return;
                if (cells[0].indexOf("云厂商") >= 0 || cells[0].replace(/[\s:]/g, "").replace(/-/g, "") === "") return;
                var m = cells[2].match(/\[([^\]]+)\]\(([^)]+)\)/);
                var label = m ? m[1] : cells[2];
                var url = m ? m[2] : cells[2];
                if (!/^https?:\/\//i.test(url)) return;
                offers.push({
                    vendor: cells[0].replace(/\*/g, ""),
                    name: cells[1].replace(/\*\*/g, ""),
                    label: label,
                    url: url,
                    note: cells[3].replace(/\*\*/g, "")
                });
            });
        }

        var tipsSec = sections.filter(function (s) { return s.title.indexOf("建议") >= 0; })[0] || sections[1];
        var tipsIntro = "", tips = [];
        if (tipsSec) {
            tipsSec.lines.forEach(function (raw) {
                var line = raw.replace(/^\s+|\s+$/g, "");
                if (!line) return;
                var m = line.match(/^(\d+)\.\s*\*\*([^*]+)\*\*[:：]?\s*(.*)$/);
                if (m) {
                    tips.push({ no: m[1], title: m[2], body: m[3], subs: [] });
                } else if (tips.length) {
                    tips[tips.length - 1].subs.push(line.replace(/^[-*]\s+/, ""));
                } else {
                    tipsIntro = line;
                }
            });
        }

        var disSec = sections.filter(function (s) { return s.title.indexOf("免责") >= 0; })[0];
        var dis = [];
        if (disSec) {
            disSec.lines.forEach(function (raw) {
                var line = raw.replace(/^\s*[-*]\s*/, "").replace(/^\s+|\s+$/g, "");
                if (line) dis.push(line);
            });
        }

        var offerTitle = offerSec ? offerSec.title.replace(/^[一二三四五六七八九十]+、\s*/, "") : "官方优惠入口";
        var tipsTitle = tipsSec ? tipsSec.title.replace(/^[一二三四五六七八九十]+、\s*/, "") : "本项目选购与部署建议";

        var html = '<div class="dash-panel lm-panel">' +
            '<div class="dash-panel-head lm-head"><span><i class="fa fa-cloud"></i>' + esc(title) + '</span>' +
            '<span class="lm-src">linkmeng/README.md</span></div>' +
            '<div class="dash-panel-body lm-body">';
        if (offers.length) {
            html += '<div class="lm-sub-title"><i class="fa fa-link"></i>' + esc(offerTitle) + '</div><div class="lm-offers">' +
                offers.map(function (o) {
                    var vc = o.vendor.indexOf("腾讯") >= 0 ? "lm-vendor lm-vendor-tx" : "lm-vendor";
                    return '<div class="lm-offer">' +
                        '<div class="lm-offer-main"><div class="lm-offer-top"><span class="' + vc + '">' + esc(o.vendor) + '</span><strong>' + esc(o.name) + '</strong></div>' +
                        '<div class="lm-offer-note">' + esc(o.note) + '</div></div>' +
                        '<div class="lm-offer-side">' +
                        '<a class="lm-offer-link" href="' + esc(o.url) + '" target="_blank" rel="noopener noreferrer">' + esc(o.label) + ' <i class="fa fa-external-link-square-o"></i></a>' +
                        '<a class="lm-offer-url" href="' + esc(o.url) + '" target="_blank" rel="noopener noreferrer" title="' + esc(o.url) + '">' + esc(o.url) + '</a>' +
                        '</div></div>';
                }).join("") + '</div>';
        }
        if (tips.length || tipsIntro) {
            html += '<div class="lm-sub-title lm-sub-title-2"><i class="fa fa-rocket"></i>' + esc(tipsTitle) + '</div>';
            if (tipsIntro) html += '<div class="lm-tips-intro">' + lmInline(tipsIntro) + '</div>';
            html += '<div class="lm-tips">' + tips.map(function (t) {
                var b = (t.body ? '<div class="lm-tip-p">' + lmInline(t.body) + '</div>' : '') +
                    t.subs.map(function (s) { return '<div class="lm-tip-p lm-tip-sub">' + lmInline(s) + '</div>'; }).join("");
                return '<div class="lm-tip"><div class="lm-tip-head"><span class="lm-num">' + esc(t.no) + '</span>' + esc(t.title) + '</div><div class="lm-tip-body">' + b + '</div></div>';
            }).join("") + '</div>';
        }
        if (dis.length) {
            html += '<div class="lm-disclaimer"><i class="fa fa-info-circle"></i>' + dis.map(function (d) { return lmInline(d.replace(/[。；]+$/, "")); }).join("；") + '。</div>';
        }
        html += '</div></div>';
        return html;
    }

    function renderHome() {
        api("/api/dashboard").then(function (res) {
            var st = res.stats || {};
            var cards = [
                { k: "mp_image", name: "图片素材", icon: "fa-picture-o", color: "#06ad56", go: "mp_images" },
                { k: "mp_guide", name: "备案教程", icon: "fa-book", color: "#10aeff", go: "mp_guide" },
                { k: "admin", name: "后台人员", icon: "fa-users", color: "#1aad19", go: "admin" },
                { k: "role", name: "角色权限", icon: "fa-user-secret", color: "#059a4c", go: "role" },
                { k: "menu", name: "菜单节点", icon: "fa-bars", color: "#f5a623", go: "menu" },
                { k: "weblist", name: "内容信息", icon: "fa-globe", color: "#8e44ad", go: "weblist" },
                { k: "loginlog", name: "登录日志", icon: "fa-history", color: "#546e60", go: "loginlog" }
            ];
            var html = '<div class="container-div">' +
                '<div class="welcome-banner"><div><h2>欢迎使用小程序轻量化后台</h2>' +
                '<p>静态 JSON · Excel 转 JSON · 图片直链 · 意见反馈/留言板 · 备案教程 · 角色权限管理，上传 PHP 服务器即自动运行。</p></div>' +
                '<div class="qr"><img src="static/images/qrcode.png" alt=""><div class="hf-boxes">' +
                '<div class="hf-box">自由配置接口、图片，<br>或JSON</div>' +
                '<div class="hf-box">一键打包下载</div>' +
                '<div class="hf-box">全部丢给AI，<br>轻松搞定！</div>' +
                '</div></div></div>' +
                '<div class="dash-stats">' + cards.map(function (c) {
                    return '<div class="stat-card" data-go="' + c.go + '">' +
                        '<div class="stat-icon" style="background:' + c.color + '"><i class="fa ' + c.icon + '"></i></div>' +
                        '<div class="stat-info"><div class="num">' + (st[c.k] || 0) + '</div><div class="label">' + c.name + '</div></div></div>';
                }).join("") + '</div>' +
                renderLinkmengPanel(res.linkmeng) +
                '<div class="dash-row"><div class="dash-panel"><div class="dash-panel-head"><i class="fa fa-bolt"></i>快速开始</div>' +
                '<div class="dash-panel-body"><ul class="simple-list">' +
                '<li><span>1. 进入「静态 JSON」上传 JSON 文件，或用<b>Excel 在线转 JSON</b></span><span class="muted">STEP 1</span></li>' +
                '<li><span>2. 进入「接口清单生成」一键下载接口包 ZIP 与 AI 接入提示词</span><span class="muted">STEP 2</span></li>' +
                '<li><span>3. 进入「图片素材」上传图片，复制 <code>/uploads/...</code> 直链给小程序</span><span class="muted">STEP 3</span></li>' +
                '<li><span>4. 进入「意见反馈 / 留言板」自定义名称并查看回复用户留言</span><span class="muted">STEP 4</span></li>' +
                '<li><span>5. 进入「小程序备案教程」，查看并维护备案流程与材料清单</span><span class="muted">STEP 5</span></li>' +
                '</ul></div></div><div class="dash-panel"><div class="dash-panel-head"><i class="fa fa-history"></i>最近登录</div>' +
                '<div class="dash-panel-body"><ul class="simple-list">' +
                (res.logs || []).slice(0, 6).map(function (l) {
                    return '<li><span>' + esc(l.login_name) + ' · ' + esc(l.msg) + '</span><span class="muted">' + esc(l.login_time) + '</span></li>';
                }).join("") + '</ul></div></div></div></div>';
            $("#contentRoot").innerHTML = html;
            $$("[data-go]", document.body).forEach(function (el) {
                el.onclick = function () { window.parent.openTabByModule(el.getAttribute("data-go")); };
            });
        });
    }

    /* ========== 静态接口管理 ========== */
    function renderStaticApi() {
        var rows = [
            { name: "门户首页概览", route: "portal", method: "GET", desc: "站点信息、栏目树、通知公告与统计数据", query: "" },
            { name: "门户内容列表", route: "portal/list", method: "GET", desc: "公开内容分页列表，支持栏目与关键词筛选", query: "page=1&limit=10" },
            { name: "门户文章详情", route: "portal/article", method: "GET", desc: "按 kind（content/notice）和 id 获取详情", query: "kind=notice&id=1" }
        ];
        var html = '<div class="container-div"><div class="table-card">' +
            '<div class="table-toolbar"><div class="table-toolbar-left"><b>静态接口管理</b><span class="muted" style="margin-left:8px">内置公开只读接口，可直接在线测试</span></div>' +
            '<div class="table-toolbar-right"><a class="btn btn-default btn-sm" id="btnReloadStaticApi"><i class="fa fa-refresh"></i> 刷新</a></div></div>' +
            '<div class="table-wrap"><table class="data-table"><thead><tr><th>接口名称</th><th>接口标识</th><th class="center">请求方式</th><th>说明</th><th>请求参数</th><th class="center">操作</th></tr></thead><tbody>' +
            rows.map(function (r, i) {
                return '<tr><td class="no-db-text">' + esc(r.name) + '</td><td class="no-db-text">' + esc(r.route) + '</td><td class="no-db-text center">' + esc(r.method) + '</td><td class="no-db-text">' + esc(r.desc) + '</td>' +
                    '<td><input type="text" data-api-query="' + i + '" value="' + esc(r.query) + '" placeholder="参数如 page=1&limit=10" style="width:210px"></td>' +
                    '<td class="center"><a class="btn btn-primary btn-sm" data-api-test="' + i + '">在线测试</a></td></tr>';
            }).join("") + '</tbody></table></div></div>' +
            '<div class="table-card" style="margin-top:12px"><div class="table-toolbar"><b>响应预览</b></div>' +
            '<pre id="staticApiOutput" style="margin:0;padding:14px;min-height:100px;white-space:pre-wrap;word-break:break-all">点击“在线测试”查看接口返回结果</pre></div></div>';
        $("#contentRoot").innerHTML = html;
        $("#btnReloadStaticApi").onclick = renderStaticApi;
        $$("[data-api-test]").forEach(function (btn) {
            btn.onclick = function () {
                var i = parseInt(btn.getAttribute("data-api-test"), 10);
                var item = rows[i];
                var query = ($('[data-api-query="' + i + '"]') || {}).value || "";
                var url = window.RY_API(item.route, query.replace(/^[?&]+/, ""));
                $("#staticApiOutput").textContent = "请求中：" + url;
                fetch(url, { method: item.method }).then(function (res) { return res.text(); }).then(function (text) {
                    try { text = JSON.stringify(JSON.parse(text), null, 2); } catch (e) {}
                    $("#staticApiOutput").textContent = url + "\n\n" + text;
                }).catch(function (err) {
                    $("#staticApiOutput").textContent = "请求失败：" + err;
                });
            };
        });
    }

    /* ========== 网站设置 ========== */
    function renderSiteConfig() {
        var groups = [
            { key: "site", name: "基本设置" }, { key: "wx", name: "微信设置" },
            { key: "sms", name: "短信配置" }, { key: "email", name: "邮箱配置" }, { key: "map", name: "地图相关" }
        ];
        api("/api/list", "POST", { module: "config", limit: 200, page: 1, filters: {} }).then(function (res) {
            var rows = res.rows || [];
            var cur = "site";
            function draw() {
                var list = rows.filter(function (r) { return r.groups === cur; });
                var html = '<div class="container-div"><div class="table-card"><div class="site-tabs">' +
                    groups.map(function (g) { return '<div class="site-tab ' + (g.key === cur ? "active" : "") + '" data-g="' + g.key + '">' + g.name + '</div>'; }).join("") +
                    '</div><div class="site-form" style="padding:6px 20px 22px">' +
                    (list.length ? list.map(function (r) {
                        return '<div class="form-field" style="margin-bottom:14px"><label>' + esc(r.title) +
                            ' <span style="color:#999;font-weight:normal">(' + esc(r.type) + ')</span></label>' +
                            '<input type="text" data-cfg-id="' + esc(r.id) + '" value="' + esc(r.value) + '">' +
                            (r.note ? '<span style="color:#999;font-size:11px">' + esc(r.note) + '</span>' : "") + '</div>';
                    }).join("") : '<div class="empty-row">该分组暂无配置项</div>') +
                    '<button class="btn btn-primary" id="btnSaveSite"><i class="fa fa-save"></i> 保存</button>' +
                    '</div></div></div>';
                $("#contentRoot").innerHTML = html;
                $$(".site-tab").forEach(function (t) {
                    t.onclick = function () { cur = t.getAttribute("data-g"); draw(); };
                });
                $("#btnSaveSite").onclick = function () {
                    var tasks = $$("[data-cfg-id]").map(function (inp) {
                        return api("/api/save", "POST", { module: "config", row: {
                            id: inp.getAttribute("data-cfg-id"), value: inp.value, update_time: nowStr()
                        }});
                    });
                    Promise.all(tasks).then(function () { toast("网站设置已保存"); });
                };
            }
            draw();
        });
    }

    window.CRUD = {
        init: function () {
            var p = (location.hash.replace(/^#/, "") || location.pathname).replace(/\/+$/, "");
            if (p === "/admin/home" || p === "/" || p === "") return renderHome();
            if (p === "/admin/config/site") return renderSiteConfig();
            if (p === "/admin/staticapi/index") return renderStaticApi();
            if (window.MP && p.indexOf("/admin/mp_") === 0) return window.MP.render(p);
            var m = p.match(/^\/admin\/([a-z_]+)\/index$/);
            if (m && MODULES[m[1]]) return renderModule(m[1]);
            $("#contentRoot").innerHTML = '<div class="container-div"><div class="empty-row">页面不存在：' + esc(p) + '</div></div>';
        },
        toast: toast,
        api: api,
        esc: esc
    };

    if (window.top !== window.self) {
        CRUD.init();
    }
})();
