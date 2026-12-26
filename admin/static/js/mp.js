/* 小程序轻量化后台：文字接口 / 表格导入 / 接口清单 / 静态 JSON / 图片素材 / 备案教程 */
(function () {
    function $(s, r) { return (r || document).querySelector(s); }
    function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
    function esc(s) {
        return String(s === null || s === undefined ? "" : s)
            .replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    }
    function toast(msg, type) {
        var root = (window.parent && window.parent.document.getElementById("toastRoot"))
            || document.getElementById("toastRoot");
        if (!root) return;
        var el = document.createElement("div");
        el.className = "toast " + (type || "success");
        el.textContent = msg;
        root.appendChild(el);
        setTimeout(function () { el.remove(); }, 2600);
    }
    function api(url, method, data) {
        if (url.indexOf("/api/") === 0) {
            var rest = url.slice(5), qi = rest.indexOf("?");
            url = window.RY_API(qi < 0 ? rest : rest.slice(0, qi), qi < 0 ? "" : rest.slice(qi + 1));
        }
        var opt = { method: method || "GET", credentials: "same-origin", headers: { "Content-Type": "application/json" } };
        if (data !== undefined) opt.body = JSON.stringify(data);
        return fetch(url, opt).then(function (r) { return r.json(); }).then(function (res) {
            if (res && res.code === 101 && window.top !== window.self) {
                window.top.location.href = window.RY_BASE + "/";
                throw new Error("请先登录");
            }
            return res;
        });
    }
    function upload(url, form) {
        return fetch(window.RY_API(url), { method: "POST", credentials: "same-origin", body: form })
            .then(function (r) { return r.json(); });
    }
    function copy(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () { toast("已复制到剪贴板"); }, function () { fallbackCopy(text); });
        } else fallbackCopy(text);
    }
    function fallbackCopy(text) {
        var ta = document.createElement("textarea");
        ta.value = text;
        ta.style.position = "fixed"; ta.style.left = "-9999px";
        document.body.appendChild(ta); ta.select();
        try { document.execCommand("copy"); toast("已复制到剪贴板"); } catch (e) { toast("复制失败，请手动选择", "error"); }
        ta.remove();
    }
    function closeModal() {
        var root = $("#modalRoot");
        if (root) root.innerHTML = "";
    }
    function showModal(title, body, foot, size) {
        var root = $("#modalRoot");
        root.innerHTML = '<div class="modal-mask"><div class="modal-box ' + (size || "") + '">' +
            '<div class="modal-head"><span>' + esc(title) + '</span><span class="close" data-close="1">&times;</span></div>' +
            '<div class="modal-body">' + body + '</div>' +
            '<div class="modal-foot">' + (foot || '<button class="btn btn-default" data-close="1">关闭</button>') + '</div></div></div>';
        $$("[data-close]", root).forEach(function (el) { el.onclick = closeModal; });
        $(".modal-mask", root).onclick = function (e) { if (e.target === this) closeModal(); };
        return root;
    }
    function nowStr() {
        var d = new Date(), p = function (n) { return n < 10 ? "0" + n : "" + n; };
        return d.getFullYear() + "-" + p(d.getMonth() + 1) + "-" + p(d.getDate()) + " " +
            p(d.getHours()) + ":" + p(d.getMinutes()) + ":" + p(d.getSeconds());
    }
    function pretty(obj) {
        try { return JSON.stringify(obj, null, 2); } catch (e) { return String(obj); }
    }
    function wxSnippet(url, code) {
        return "wx.request({\n" +
            "  url: '" + url + "',\n" +
            "  data: { " + (code ? "code: '" + code + "', " : "") + "page: 1, limit: 20 },\n" +
            "  success(res) {\n" +
            "    if (res.data.code === 0) {\n" +
            "      console.log('" + (code || "data") + "', res.data.data.rows);\n" +
            "    } else {\n" +
            "      console.error(res.data.msg);\n" +
            "    }\n" +
            "  }\n" +
            "});";
    }

    /* ==================== 1. 文字接口配置 ==================== */
    var dsState = { datasets: [], cur: "", rows: [], fields: [], total: 0, page: 1, limit: 10, keyword: "", base: "" };

    function renderDatasetPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-file-text-o"></i> 文字接口配置</h2>' +
            '<p>配置简洁文字数据接口，支持 Excel / CSV / 粘贴表格批量导入，自动生成统一 JSON 格式。</p></div>' +
            '<div class="mp-actions">' +
            '<a class="btn btn-sm" id="btnNewDs"><i class="fa fa-plus"></i> 新建文字接口</a>' +
            '<a class="btn btn-sm" id="btnImport"><i class="fa fa-upload"></i> 批量导入表格</a>' +
            '<a class="btn btn-sm" id="btnTpl"><i class="fa fa-download"></i> 下载模板</a></div></div>' +
            '<div class="mp-grid">' +
            '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-list"></i>接口列表</span><span class="muted" id="dsCount">0 个</span></div>' +
            '<ul class="mp-list" id="dsList"><li class="muted">加载中…</li></ul></div>' +
            '<div class="mp-panel"><div class="mp-panel-head"><span id="dsTitle"><i class="fa fa-database"></i>请选择左侧接口</span>' +
            '<span class="mp-actions" id="dsTools"></span></div>' +
            '<div class="mp-panel-body" id="dsBody"><div class="empty-row">请新建或选择一个文字接口，也可以直接批量导入表格。</div></div></div>' +
            '</div></div>';
        $("#btnNewDs").onclick = function () { openDsForm(null); };
        $("#btnImport").onclick = function () { openImportModal(); };
        $("#btnTpl").onclick = function () { window.location.href = window.RY_API("mp/template/csv"); };
        loadDatasets();
    }

    function loadDatasets(keepCode) {
        return api("/api/mp/admin/datasets").then(function (res) {
            dsState.datasets = res.rows || [];
            dsState.base = res.base_url || "";
            $("#dsCount").textContent = dsState.datasets.length + " 个";
            if (!dsState.datasets.length) {
                $("#dsList").innerHTML = '<li class="muted" style="padding:20px;text-align:center">暂无接口，点击上方「新建文字接口」或「批量导入表格」</li>';
                $("#dsTitle").innerHTML = '<i class="fa fa-database"></i>未选择接口';
                $("#dsTools").innerHTML = "";
                $("#dsBody").innerHTML = '<div class="empty-row">暂无文字接口</div>';
                return;
            }
            var want = keepCode || dsState.cur;
            if (!dsState.datasets.some(function (d) { return d.code === want; })) want = dsState.datasets[0].code;
            dsState.cur = want;
            $("#dsList").innerHTML = dsState.datasets.map(function (d) {
                return '<li data-code="' + esc(d.code) + '" class="' + (d.code === want ? "active" : "") + '">' +
                    '<div class="t"><span>' + esc(d.name) + '</span>' +
                    (String(d.status) === "1" ? '<span class="badge badge-success">启用</span>' : '<span class="badge badge-default">停用</span>') + '</div>' +
                    '<div class="c">mp/get&code=' + esc(d.code) + '</div>' +
                    '<div class="m">' + (d.real_count || 0) + ' 行 · ' + (d.fields || []).length + ' 字段 · ' +
                    (d.static_exists === "1" ? '<span style="color:#07c160">已生成静态JSON</span>' : '未生成静态JSON') + '</div></li>';
            }).join("");
            $$("#dsList li[data-code]").forEach(function (li) {
                li.onclick = function () {
                    dsState.cur = li.getAttribute("data-code");
                    dsState.page = 1; dsState.keyword = "";
                    loadDatasets(dsState.cur);
                    loadRows();
                };
            });
            renderDsHeader();
            loadRows();
        });
    }

    function curDs() {
        return dsState.datasets.find(function (d) { return d.code === dsState.cur; }) || null;
    }

    function renderDsHeader() {
        var d = curDs();
        if (!d) return;
        $("#dsTitle").innerHTML = '<i class="fa fa-database"></i>' + esc(d.name) + ' <span class="mp-code">' + esc(d.code) + '</span>';
        $("#dsTools").innerHTML =
            '<a class="btn btn-default btn-xs" id="btnDsEdit"><i class="fa fa-edit"></i>设置</a>' +
            '<a class="btn btn-primary btn-xs" id="btnDsCopy"><i class="fa fa-link"></i>复制接口</a>' +
            '<a class="btn btn-success btn-xs" id="btnDsStatic"><i class="fa fa-cloud-download"></i>生成静态</a>' +
            '<a class="btn btn-default btn-xs" id="btnDsCsv"><i class="fa fa-download"></i>导出CSV</a>' +
            '<a class="btn btn-danger btn-xs" id="btnDsDel"><i class="fa fa-trash"></i>删除</a>';
        $("#btnDsEdit").onclick = function () { openDsForm(d); };
        $("#btnDsCopy").onclick = function () { copy(d.api_url); };
        $("#btnDsCsv").onclick = function () { window.location.href = window.RY_API("mp/export/csv", "code=" + encodeURIComponent(d.code)); };
        $("#btnDsStatic").onclick = function () {
            api("/api/mp/static/build", "POST", { codes: [d.code] }).then(function (res) {
                toast(res.msg, res.success ? "success" : "error");
                loadDatasets(d.code);
            });
        };
        $("#btnDsDel").onclick = function () {
            if (!confirm("确认删除接口「" + d.name + "」及其全部数据行和静态 JSON 吗？")) return;
            api("/api/mp/dataset/delete", "POST", { ids: [d.id] }).then(function (res) {
                toast(res.msg, res.success ? "success" : "error");
                dsState.cur = "";
                loadDatasets();
            });
        };
    }

    function loadRows() {
        var d = curDs();
        if (!d) return;
        var q = "code=" + encodeURIComponent(d.code) + "&page=" + dsState.page + "&limit=" + dsState.limit;
        if (dsState.keyword) q += "&keyword=" + encodeURIComponent(dsState.keyword);
        api("/api/mp/admin/rows?" + q).then(function (res) {
            dsState.rows = res.rows || [];
            dsState.fields = res.fields || d.fields || [];
            dsState.total = res.total || 0;
            var f = dsState.fields;
            var html = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">' +
                '<div style="display:flex;gap:6px;align-items:center">' +
                '<input type="text" id="dsKeyword" placeholder="搜索任意字段…" value="' + esc(dsState.keyword) + '" style="height:30px;border:1px solid #d8e4dc;border-radius:4px;padding:4px 8px;width:180px">' +
                '<a class="btn btn-primary btn-sm" id="btnDsSearch"><i class="fa fa-search"></i>搜索</a>' +
                '<a class="btn btn-default btn-sm" id="btnDsReset"><i class="fa fa-refresh"></i>重置</a></div>' +
                '<div class="mp-actions"><a class="btn btn-success btn-sm" id="btnAddRow"><i class="fa fa-plus"></i>新增一行</a>' +
                '<a class="btn btn-default btn-sm" id="btnDsApiTest"><i class="fa fa-bolt"></i>在线测试</a></div></div>';
            html += '<div class="table-card"><div class="table-wrap"><table class="data-table"><thead><tr>' +
                '<th class="center" style="width:42px">#</th>' +
                f.map(function (x) { return '<th>' + esc(x) + '</th>'; }).join("") +
                '<th class="center" style="width:120px">操作</th></tr></thead><tbody>';
            if (!dsState.rows.length) {
                html += '<tr><td colspan="' + (f.length + 2) + '" class="empty-row">暂无数据行，点击「新增一行」或「批量导入表格」</td></tr>';
            } else {
                dsState.rows.forEach(function (r, i) {
                    html += '<tr data-id="' + esc(r._id) + '"><td class="center">' + ((dsState.page - 1) * dsState.limit + i + 1) + '</td>' +
                        f.map(function (field) {
                            var v = r[field] === undefined ? "" : String(r[field]);
                            if (v.length > 80) v = v.slice(0, 80) + "…";
                            return '<td>' + esc(v) + '</td>';
                        }).join("") +
                        '<td class="center"><a class="btn btn-success btn-xs" data-row-edit="' + esc(r._id) + '">编辑</a> ' +
                        '<a class="btn btn-danger btn-xs" data-row-del="' + esc(r._id) + '">删除</a></td></tr>';
                });
            }
            html += '</tbody></table></div></div>';
            var pages = Math.max(1, Math.ceil(dsState.total / dsState.limit));
            html += '<div class="pagination-bar"><div>共 <b>' + dsState.total + '</b> 行 · 统一接口：<span class="mp-code">mp/get&code=' + esc(d.code) + '</span></div>' +
                '<div class="pages">' +
                '<button class="page-btn" data-p="' + (dsState.page - 1) + '"' + (dsState.page <= 1 ? " disabled" : "") + '>上一页</button>' +
                '<span style="padding:0 6px">' + dsState.page + ' / ' + pages + '</span>' +
                '<button class="page-btn" data-p="' + (dsState.page + 1) + '"' + (dsState.page >= pages ? " disabled" : "") + '>下一页</button></div></div>';
            $("#dsBody").innerHTML = html;
            $("#btnDsSearch").onclick = function () { dsState.keyword = $("#dsKeyword").value.trim(); dsState.page = 1; loadRows(); };
            $("#dsKeyword").onkeydown = function (e) { if (e.key === "Enter") $("#btnDsSearch").click(); };
            $("#btnDsReset").onclick = function () { dsState.keyword = ""; dsState.page = 1; loadRows(); };
            $("#btnAddRow").onclick = function () { openRowForm(null); };
            $("#btnDsApiTest").onclick = function () { testApi(d.api_url, "limit=3"); };
            $$("[data-p]", $("#dsBody")).forEach(function (b) {
                b.onclick = function () { dsState.page = parseInt(b.getAttribute("data-p"), 10); loadRows(); };
            });
            $$("[data-row-edit]", $("#dsBody")).forEach(function (a) {
                a.onclick = function () {
                    var id = a.getAttribute("data-row-edit");
                    openRowForm(dsState.rows.find(function (x) { return String(x._id) === String(id); }));
                };
            });
            $$("[data-row-del]", $("#dsBody")).forEach(function (a) {
                a.onclick = function () {
                    if (!confirm("确认删除该行数据？")) return;
                    api("/api/mp/row/delete", "POST", { code: dsState.cur, ids: [a.getAttribute("data-row-del")] }).then(function (r) {
                        toast(r.msg, r.success ? "success" : "error");
                        loadRows(); loadDatasets(dsState.cur);
                    });
                };
            });
        });
    }

    function openDsForm(d) {
        var isEdit = !!d;
        var body = '<div class="form-grid">' +
            '<div class="form-field"><label>接口标识（英文/数字/下划线）<span class="req">*</span></label>' +
            '<input name="code" value="' + esc(isEdit ? d.code : "") + '" placeholder="如 news / notices / goods"><div class="mp-field-tip">生成链接：api.php?r=mp/get&code=标识，静态文件：/data/标识.json</div></div>' +
            '<div class="form-field"><label>接口名称<span class="req">*</span></label><input name="name" value="' + esc(isEdit ? d.name : "") + '" placeholder="如 首页公告"></div>' +
            '<div class="form-field full"><label>接口说明</label><input name="description" value="' + esc(isEdit ? d.description : "") + '" placeholder="给小程序开发者的说明"></div>' +
            '<div class="form-field"><label>字段列表（逗号分隔，可选）</label><input name="fields" value="' + esc(isEdit ? (d.fields || []).join(", ") : "") + '" placeholder="title, content, sort"></div>' +
            '<div class="form-field"><label>状态</label><div class="radio-group">' +
            '<label><input type="radio" name="status" value="1"' + (!isEdit || String(d.status) === "1" ? " checked" : "") + '> 启用</label>' +
            '<label><input type="radio" name="status" value="0"' + (isEdit && String(d.status) === "0" ? " checked" : "") + '> 停用</label></div></div></div>' +
            '<div class="form-error" id="dsFormErr"></div>';
        var root = showModal(isEdit ? "编辑文字接口" : "新建文字接口", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnDsSubmit">保存</button>');
        $("#btnDsSubmit", root).onclick = function () {
            var data = { id: isEdit ? d.id : "", code: $("input[name=code]", root).value.trim(),
                name: $("input[name=name]", root).value.trim(), description: $("input[name=description]", root).value.trim(),
                fields: $("input[name=fields]", root).value.split(/[,，\s]+/).filter(Boolean),
                status: $("input[name=status]:checked", root).value };
            if (!data.code || !data.name) { $("#dsFormErr", root).textContent = "请填写接口标识和名称"; return; }
            api("/api/mp/dataset/save", "POST", data).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); dsState.cur = res.code; loadDatasets(res.code); }
                else $("#dsFormErr", root).textContent = res.msg;
            });
        };
    }

    function openRowForm(row) {
        var d = curDs();
        if (!d) return;
        var fields = dsState.fields.length ? dsState.fields : (d.fields || []);
        if (!fields.length) fields = ["title", "content"];
        var body = '<div class="mp-tip">正在编辑接口 <span class="mp-code">' + esc(d.code) + '</span> 的数据行，字段名与导入表格表头一致。</div>' +
            '<div class="form-grid">' + fields.map(function (f) {
                var v = row && row[f] !== undefined ? String(row[f]) : "";
                return '<div class="form-field' + (f === "content" || v.length > 40 ? " full" : "") + '"><label>' + esc(f) + '</label>' +
                    '<input name="f_' + esc(f) + '" value="' + esc(v) + '"></div>';
            }).join("") + '</div><div class="form-error" id="rowFormErr"></div>';
        var root = showModal(row ? "编辑数据行" : "新增数据行", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnRowSubmit">保存</button>');
        $("#btnRowSubmit", root).onclick = function () {
            var data = {};
            $$("[name^=f_]", $(".modal-body", root)).forEach(function (inp) {
                data[inp.name.slice(2)] = inp.value;
            });
            api("/api/mp/row/save", "POST", { code: d.code, id: row ? row._id : "", row: data }).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); loadRows(); loadDatasets(d.code); }
                else $("#rowFormErr", root).textContent = res.msg;
            });
        };
    }

    function openImportModal() {
        var body = '<div class="mp-tip">支持 <b>.xlsx / .csv / .tsv / .json</b> 文件，也可直接从 Excel 复制单元格粘贴到下方文本框。第一行为表头，每列自动成为接口字段。</div>' +
            '<div class="form-grid">' +
            '<div class="form-field"><label>接口标识 code<span class="req">*</span></label><input id="impCode" placeholder="如 articles（留空自动生成）"></div>' +
            '<div class="form-field"><label>接口名称</label><input id="impName" placeholder="如 文章列表"></div>' +
            '<div class="form-field full"><label>接口说明</label><input id="impDesc" placeholder="可选"></div>' +
            '<div class="form-field full"><label>导入方式</label><div class="radio-group">' +
            '<label><input type="radio" name="impMode" value="replace" checked> 覆盖该接口已有数据</label>' +
            '<label><input type="radio" name="impMode" value="append"> 追加到已有数据</label>' +
            '<label><input type="checkbox" id="impHeader" checked> 首行为表头</label></div></div>' +
            '<div class="form-field full"><label>方式一：选择表格文件</label>' +
            '<div class="mp-drop" id="impDrop"><i class="fa fa-file-excel-o"></i>' +
            '<div>点击选择或拖拽 .xlsx / .csv / .tsv / .json 文件到此处</div>' +
            '<input type="file" id="impFile" accept=".xlsx,.csv,.tsv,.txt,.json" style="display:none"></div>' +
            '<div class="mp-field-tip" id="impFileTip">尚未选择文件</div></div>' +
            '<div class="form-field full"><label>方式二：直接粘贴 Excel 表格内容（制表符分隔）</label>' +
            '<textarea id="impPaste" style="min-height:120px" placeholder="标题\t内容\t排序&#10;第一条\t正文内容\t1&#10;第二条\t正文内容\t2"></textarea></div>' +
            '</div><div class="form-error" id="impErr"></div>';
        var root = showModal("批量导入表格 → 文字接口", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnImpSubmit"><i class="fa fa-upload"></i> 开始导入</button>', "modal-lg");
        var file = null;
        var drop = $("#impDrop", root), input = $("#impFile", root);
        drop.onclick = function () { input.click(); };
        input.onchange = function () {
            file = input.files[0] || null;
            $("#impFileTip", root).textContent = file ? ("已选择：" + file.name + "（" + (file.size / 1024).toFixed(1) + " KB）") : "尚未选择文件";
        };
        drop.ondragover = function (e) { e.preventDefault(); drop.classList.add("over"); };
        drop.ondragleave = function () { drop.classList.remove("over"); };
        drop.ondrop = function (e) {
            e.preventDefault(); drop.classList.remove("over");
            if (e.dataTransfer.files && e.dataTransfer.files[0]) {
                file = e.dataTransfer.files[0];
                $("#impFileTip", root).textContent = "已选择：" + file.name;
            }
        };
        $("#btnImpSubmit", root).onclick = function () {
            var form = new FormData();
            form.append("code", $("#impCode", root).value.trim());
            form.append("name", $("#impName", root).value.trim());
            form.append("description", $("#impDesc", root).value.trim());
            form.append("mode", $("input[name=impMode]:checked", root).value);
            form.append("has_header", $("#impHeader", root).checked ? "1" : "0");
            if (file) {
                form.append("file", file);
            } else {
                var paste = $("#impPaste", root).value;
                if (!paste.trim()) { $("#impErr", root).textContent = "请选择文件或粘贴表格内容"; return; }
                form.append("content", paste);
                form.append("filename", "paste.tsv");
            }
            var btn = $("#btnImpSubmit", root);
            btn.disabled = true; btn.textContent = "导入中…";
            upload("mp/import", form).then(function (res) {
                btn.disabled = false; btn.innerHTML = '<i class="fa fa-upload"></i> 开始导入';
                if (res.success) {
                    closeModal(); toast(res.msg);
                    dsState.cur = res.code; dsState.page = 1; dsState.keyword = "";
                    loadDatasets(res.code);
                } else $("#impErr", root).textContent = res.msg;
            }).catch(function (e) {
                btn.disabled = false; btn.innerHTML = '<i class="fa fa-upload"></i> 开始导入';
                $("#impErr", root).textContent = "导入失败：" + e;
            });
        };
    }

    /* ==================== 2. 接口清单生成 ==================== */
    var apiListState = { tab: "list", logs: [] };

    function renderApiListPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-cubes"></i> 接口清单生成</h2>' +
            '<p>一键生成接口列表 JSON，批量生成接口链接与小程序调用代码，统一 <code>{code,msg,data,meta}</code> 格式。</p></div>' +
            '<div class="mp-actions">' +
            '<a class="btn btn-sm" id="btnGenList"><i class="fa fa-file-code-o"></i> 一键生成接口列表 JSON</a>' +
            '<a class="btn btn-sm" id="btnGenLinks"><i class="fa fa-link"></i> 批量生成接口链接</a>' +
            '<a class="btn btn-sm" id="btnGenCode"><i class="fa fa-clipboard"></i> 复制 wx.request 示例</a></div></div>' +
            '<div class="mp-tabs">' +
            '<div class="mp-tab active" data-tab="list">接口列表</div>' +
            '<div class="mp-tab" data-tab="format">统一 JSON 格式</div>' +
            '<div class="mp-tab" data-tab="log">调用日志</div></div>' +
            '<div id="apiTabBody"></div>' +
            '<div class="table-card" style="margin-top:12px"><div class="table-toolbar"><b>响应 / 生成结果预览</b>' +
            '<span class="mp-actions"><a class="btn btn-default btn-xs" id="btnCopyPreview"><i class="fa fa-copy"></i>复制结果</a>' +
            '<a class="btn btn-default btn-xs" id="btnClearPreview">清空</a></span></div>' +
            '<pre class="mp-pre" id="apiPreview" style="border-radius:0">点击「一键生成接口列表 JSON」或「在线测试」查看结果</pre></div></div>';
        $$(".mp-tab").forEach(function (t) {
            t.onclick = function () {
                apiListState.tab = t.getAttribute("data-tab");
                $$(".mp-tab").forEach(function (x) { x.classList.toggle("active", x === t); });
                renderApiTab();
            };
        });
        $("#btnGenList").onclick = function () {
            api("/api/mp/list").then(function (res) {
                $("#apiPreview").textContent = pretty(res);
                toast("已生成接口列表 JSON（共 " + (res.data ? res.data.length : 0) + " 个接口）");
            });
        };
        $("#btnGenLinks").onclick = function () {
            api("/api/mp/list").then(function (res) {
                var lines = (res.data || []).map(function (a) { return a.code + " => " + a.url + (a.params ? "  [" + a.params + "]" : ""); });
                $("#apiPreview").textContent = lines.join("\n");
                toast("已批量生成 " + lines.length + " 条接口链接");
            });
        };
        $("#btnGenCode").onclick = function () {
            api("/api/mp/list").then(function (res) {
                var first = (res.data || []).find(function (a) { return a.type === "dataset"; }) || (res.data || [])[0];
                if (!first) return toast("暂无可用接口", "warning");
                var code = wxSnippet(first.url, first.type === "dataset" ? first.code : "");
                copy(code);
                $("#apiPreview").textContent = code;
            });
        };
        $("#btnCopyPreview").onclick = function () { copy($("#apiPreview").textContent); };
        $("#btnClearPreview").onclick = function () { $("#apiPreview").textContent = "预览已清空"; };
        renderApiTab();
    }

    function renderApiTab() {
        var box = $("#apiTabBody");
        if (apiListState.tab === "format") {
            box.innerHTML = '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-code"></i>小程序统一响应格式</span></div>' +
                '<div class="mp-panel-body"><div class="mp-tip">所有 <code>mp/*</code> 接口与 <code>/data/*.json</code> 静态文件均使用同一格式，小程序只需判断 <code>code === 0</code>。</div>' +
                '<pre class="mp-pre">' + esc(pretty({
                    code: 0, msg: "ok",
                    data: { code: "demo_text", name: "示例文字接口", fields: ["title", "content"], total: 2, page: 1, limit: 20,
                            rows: [{ title: "欢迎使用小程序轻量化后台", content: "上传 PHP 服务器即可自动运行", _id: "1" }] },
                    meta: { time: "2026-12-25 20:00:00", timestamp: 1766664000, api: "mp/get", code: "demo_text" }
                })) + '</pre><h4 style="margin:16px 0 8px;color:#07c160">查询参数</h4>' +
                '<table class="data-table"><thead><tr><th>参数</th><th>说明</th><th>示例</th></tr></thead><tbody>' +
                [['page / limit', '分页，limit 最大 500', 'page=1&limit=20'],
                 ['keyword', '全字段模糊搜索', 'keyword=公告'],
                 ['where[字段]', '字段精确匹配', 'where[status]=1'],
                 ['like[字段]', '字段模糊匹配', 'like[title]=通知'],
                 ['sort / order', '按字段排序 asc / desc', 'sort=sort&order=desc'],
                 ['group（图片）', '图片分组筛选', 'group=default'],
                 ['id / category（教程）', '教程详情 / 分类', 'id=1']].map(function (r) {
                    return '<tr><td><code>' + esc(r[0]) + '</code></td><td>' + esc(r[1]) + '</td><td><code>' + esc(r[2]) + '</code></td></tr>';
                 }).join("") + '</tbody></table></div></div>';
            return;
        }
        if (apiListState.tab === "log") {
            api("/api/mp/admin/apilog").then(function (res) {
                var rows = res.rows || [];
                box.innerHTML = '<div class="table-card"><div class="table-toolbar"><b>最近接口调用日志</b>' +
                    '<a class="btn btn-default btn-xs" id="btnClearLog"><i class="fa fa-trash"></i>清空日志</a></div>' +
                    '<div class="table-wrap"><table class="data-table"><thead><tr><th>接口标识</th><th>请求参数</th><th>IP</th><th>状态</th><th>时间</th></tr></thead><tbody>' +
                    (rows.length ? rows.map(function (r) {
                        return '<tr><td><span class="mp-code">' + esc(r.code) + '</span></td><td>' + esc(r.query) + '</td><td>' + esc(r.ip) + '</td>' +
                            '<td>' + (String(r.status) === "0" ? '<span class="badge badge-success">成功</span>' : '<span class="badge badge-danger">' + esc(r.status) + '</span>') + '</td>' +
                            '<td>' + esc(r.create_time) + '</td></tr>';
                    }).join("") : '<tr><td colspan="5" class="empty-row">暂无调用日志</td></tr>') + '</tbody></table></div></div>';
                $("#btnClearLog").onclick = function () {
                    api("/api/mp/apilog/clear", "POST", {}).then(function (r) { toast(r.msg); renderApiTab(); });
                };
            });
            return;
        }
        api("/api/mp/list").then(function (res) {
            var rows = res.data || [];
            box.innerHTML = '<div class="table-card"><div class="table-toolbar"><div class="table-toolbar-left">' +
                '<b>已生成接口</b><span class="muted">共 ' + rows.length + ' 个 · 全部可直接供小程序调用</span></div>' +
                '<div class="table-toolbar-right"><a class="btn btn-default btn-sm" id="btnRefreshApi"><i class="fa fa-refresh"></i>刷新</a></div></div>' +
                '<div class="table-wrap"><table class="data-table"><thead><tr>' +
                '<th>接口名称</th><th>标识</th><th class="center">方式</th><th style="min-width:240px">完整接口链接</th><th>参数</th><th>说明</th><th class="center" style="width:190px">操作</th>' +
                '</tr></thead><tbody>' + rows.map(function (a, i) {
                    return '<tr><td><b>' + esc(a.name) + '</b></td><td><span class="mp-code">' + esc(a.code) + '</span></td>' +
                        '<td class="center">' + esc(a.method) + '</td>' +
                        '<td><span class="mp-url" title="' + esc(a.url) + '">' + esc(a.url) + '</span></td>' +
                        '<td class="muted">' + esc(a.params || "—") + '</td><td>' + esc(a.desc || "—") + '</td>' +
                        '<td class="center"><a class="btn btn-primary btn-xs" data-test="' + i + '">测试</a> ' +
                        '<a class="btn btn-default btn-xs" data-copy-url="' + i + '">复制</a> ' +
                        '<a class="btn btn-success btn-xs" data-copy-code="' + i + '">代码</a></td></tr>';
                }).join("") + '</tbody></table></div></div>';
            $("#btnRefreshApi").onclick = renderApiTab;
            $$("[data-test]", box).forEach(function (b) {
                b.onclick = function () { testApi(rows[parseInt(b.getAttribute("data-test"), 10)].url, ""); };
            });
            $$("[data-copy-url]", box).forEach(function (b) {
                b.onclick = function () { copy(rows[parseInt(b.getAttribute("data-copy-url"), 10)].url); };
            });
            $$("[data-copy-code]", box).forEach(function (b) {
                b.onclick = function () {
                    var a = rows[parseInt(b.getAttribute("data-copy-code"), 10)];
                    var code = wxSnippet(a.url, a.type === "dataset" ? a.code : "");
                    copy(code); $("#apiPreview").textContent = code;
                };
            });
        });
    }

    function testApi(url, query) {
        var full = url + (query ? (url.indexOf("?") >= 0 ? "&" : "?") + query : "");
        $("#apiPreview").textContent = "请求中：" + full;
        fetch(full, { credentials: "same-origin" }).then(function (r) { return r.text(); }).then(function (text) {
            try { text = pretty(JSON.parse(text)); } catch (e) {}
            $("#apiPreview").textContent = "GET " + full + "\n\n" + text;
        }).catch(function (e) { $("#apiPreview").textContent = "请求失败：" + e; });
    }

    /* ==================== 3. 静态 JSON 下载 ==================== */
    function renderStaticPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-cloud-download"></i> 静态 JSON 下载</h2>' +
            '<p>批量生成 <code>/data/XXX.json</code>，供<b>非接口小程序</b>直接 wx.request 读取，无需经过动态接口。</p></div>' +
            '<div class="mp-actions">' +
            '<a class="btn btn-sm" id="btnBuildAll"><i class="fa fa-magic"></i> 一键生成全部到 /data/</a>' +
            '<a class="btn btn-sm" id="btnBuildSel"><i class="fa fa-check-square-o"></i> 生成选中接口</a></div></div>' +
            '<div class="mp-tip">小程序调用示例：<code>wx.request({ url: "https://你的域名/data/notice.json", success: r =&gt; console.log(r.data.data.rows) })</code>' +
            '<br>注意：SSH/Nginx 站点需放行 <code>/data/*.json</code>，同时继续禁止访问 <code>/data/ruoyi.db</code>（已随包配置 .htaccess）。</div>' +
            '<div class="table-card"><div class="table-toolbar"><b>可生成的静态接口文件</b>' +
            '<span class="muted">统一格式 {code,msg,data,meta} · 最多导出每个接口前 500 行</span></div>' +
            '<div class="table-wrap"><table class="data-table"><thead><tr><th style="width:36px"><input type="checkbox" id="chkAllStatic"></th>' +
            '<th>接口名称</th><th>标识</th><th>行数</th><th>静态文件路径</th><th>状态</th><th class="center" style="width:240px">操作</th></tr></thead><tbody id="staticBody"></tbody></table></div></div>' +
            '<div class="table-card" style="margin-top:12px"><div class="table-toolbar"><b>附带清单文件</b></div>' +
            '<div class="mp-panel-body" id="staticExtra"></div></div>' +
            '<div class="table-card" style="margin-top:12px"><div class="table-toolbar"><b>生成结果</b></div>' +
            '<pre class="mp-pre" id="staticResult" style="border-radius:0">点击上方按钮一键生成静态 JSON 文件</pre></div></div>';
        $("#btnBuildAll").onclick = function () { buildStatic(null); };
        $("#btnBuildSel").onclick = function () {
            var codes = $$("#staticBody input[type=checkbox]:checked").map(function (c) { return c.value; });
            if (!codes.length) return toast("请先勾选接口", "warning");
            buildStatic(codes);
        };
        $("#chkAllStatic").onchange = function () {
            var ck = this.checked;
            $$("#staticBody input[type=checkbox]").forEach(function (c) { c.checked = ck; });
        };
        loadStaticList();
    }

    function loadStaticList() {
        api("/api/mp/admin/datasets").then(function (res) {
            var rows = res.rows || [], base = res.base_url || "";
            $("#staticBody").innerHTML = rows.map(function (d) {
                return '<tr><td><input type="checkbox" class="static-chk" value="' + esc(d.code) + '" checked></td>' +
                    '<td><b>' + esc(d.name) + '</b></td><td><span class="mp-code">' + esc(d.code) + '</span></td>' +
                    '<td>' + (d.real_count || 0) + '</td><td><code>data/' + esc(d.code) + '.json</code></td>' +
                    '<td>' + (d.static_exists === "1" ? '<span class="badge badge-success">已生成</span>' : '<span class="badge badge-default">未生成</span>') + '</td>' +
                    '<td class="center"><a class="btn btn-success btn-xs" data-build="' + esc(d.code) + '">生成</a> ' +
                    '<a class="btn btn-default btn-xs" data-dl="' + esc(d.code) + '.json">下载</a> ' +
                    '<a class="btn btn-primary btn-xs" data-copy-static="' + esc(d.code) + '">复制链接</a></td></tr>';
            }).join("") || '<tr><td colspan="7" class="empty-row">暂无文字接口</td></tr>';
            $("#staticExtra").innerHTML = '<div class="mp-field-tip" style="line-height:2">' +
                '<div>接口列表清单：<code>data/api_list.json</code> · <a href="' + esc(base) + '/data/api_list.json" target="_blank">打开</a> · <a href="' + esc(window.RY_API("mp/static/download", "name=api_list.json")) + '">下载</a></div>' +
                '<div>完整资源清单：<code>data/api_manifest.json</code> · <a href="' + esc(base) + '/data/api_manifest.json" target="_blank">打开</a> · <a href="' + esc(window.RY_API("mp/static/download", "name=api_manifest.json")) + '">下载</a></div></div>';
            $$("[data-build]").forEach(function (b) {
                b.onclick = function () { buildStatic([b.getAttribute("data-build")]); };
            });
            $$("[data-dl]").forEach(function (b) {
                b.onclick = function () { window.location.href = window.RY_API("mp/static/download", "name=" + encodeURIComponent(b.getAttribute("data-dl"))); };
            });
            $$("[data-copy-static]").forEach(function (b) {
                b.onclick = function () { copy(base + "/data/" + b.getAttribute("data-copy-static") + ".json"); };
            });
        });
    }

    function buildStatic(codes) {
        $("#staticResult").textContent = "正在生成…";
        api("/api/mp/static/build", "POST", codes ? { codes: codes } : {}).then(function (res) {
            $("#staticResult").textContent = pretty(res);
            toast(res.msg, res.success ? "success" : "error");
            loadStaticList();
        });
    }

    /* ==================== 4. 图片素材 ==================== */
    var imgState = { group: "all" };
    function renderImagesPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-picture-o"></i> 图片素材</h2>' +
            '<p>上传图片后生成 HTTPS/HTTP 直链，小程序 <code>&lt;image src="..."&gt;</code> 或 <code>mp/images</code> 接口直接调用。</p></div>' +
            '<div class="mp-actions"><a class="btn btn-sm" id="btnPickImg"><i class="fa fa-upload"></i> 选择图片上传</a></div></div>' +
            '<div class="mp-tip">上传目录：<code>uploads/YYYYMM/</code>，单张不超过 10MB，支持 jpg / png / gif / webp。小程序使用图片前请把域名加入 <b>downloadFile 合法域名</b>。</div>' +
            '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-cloud-upload"></i>上传图片</span>' +
            '<span style="display:flex;gap:8px;align-items:center"><span class="muted">分组</span>' +
            '<input id="imgGroup" value="default" style="height:28px;border:1px solid #d8e4dc;border-radius:4px;padding:2px 8px;width:120px"></span></div>' +
            '<div class="mp-panel-body"><div class="mp-drop" id="imgDrop"><i class="fa fa-cloud-upload"></i>' +
            '<div>点击选择或拖拽多张图片到此处上传</div><input type="file" id="imgFile" accept="image/*" multiple style="display:none"></div>' +
            '<div id="imgUploadMsg" class="mp-field-tip"></div></div></div>' +
            '<div class="mp-panel" style="margin-top:12px"><div class="mp-panel-head"><span><i class="fa fa-th"></i>图片库</span>' +
            '<span class="muted" id="imgCount">0 张</span></div>' +
            '<div class="mp-panel-body"><div class="mp-tabs" id="imgGroups"></div><div class="mp-img-grid" id="imgGrid"></div></div></div></div>';
        var input = $("#imgFile"), drop = $("#imgDrop");
        $("#btnPickImg").onclick = function () { input.click(); };
        drop.onclick = function () { input.click(); };
        drop.ondragover = function (e) { e.preventDefault(); drop.classList.add("over"); };
        drop.ondragleave = function () { drop.classList.remove("over"); };
        drop.ondrop = function (e) { e.preventDefault(); drop.classList.remove("over"); if (e.dataTransfer.files) doUpload(e.dataTransfer.files); };
        input.onchange = function () { if (input.files) doUpload(input.files); input.value = ""; };
        loadImages();
    }

    function doUpload(files) {
        var group = ($("#imgGroup").value || "default").trim();
        var msg = $("#imgUploadMsg");
        var tasks = Array.prototype.slice.call(files).map(function (f) {
            var form = new FormData();
            form.append("file", f); form.append("group", group);
            return upload("mp/upload", form);
        });
        msg.textContent = "正在上传 " + tasks.length + " 张图片…";
        Promise.all(tasks).then(function (results) {
            var ok = results.filter(function (r) { return r.success; }).length;
            var errs = results.filter(function (r) { return !r.success; }).map(function (r) { return r.msg; });
            msg.textContent = "成功 " + ok + " 张" + (errs.length ? "；失败：" + errs.join("；") : "");
            toast("上传完成：" + ok + " 张", ok ? "success" : "error");
            loadImages();
        });
    }

    function loadImages() {
        api("/api/mp/admin/images").then(function (res) {
            var rows = res.rows || [];
            $("#imgCount").textContent = rows.length + " 张";
            var groups = [];
            rows.forEach(function (r) { if (groups.indexOf(r.group_name) < 0) groups.push(r.group_name); });
            if (imgState.group !== "all" && groups.indexOf(imgState.group) < 0) imgState.group = "all";
            $("#imgGroups").innerHTML = ['<div class="mp-tab ' + (imgState.group === "all" ? "active" : "") + '" data-g="all">全部 ' + rows.length + '</div>']
                .concat(groups.map(function (g) {
                    return '<div class="mp-tab ' + (imgState.group === g ? "active" : "") + '" data-g="' + esc(g) + '">' + esc(g) + ' ' +
                        rows.filter(function (r) { return r.group_name === g; }).length + '</div>';
                })).join("");
            $$("#imgGroups .mp-tab").forEach(function (t) {
                t.onclick = function () { imgState.group = t.getAttribute("data-g"); loadImages(); };
            });
            var view = imgState.group === "all" ? rows : rows.filter(function (r) { return r.group_name === imgState.group; });
            $("#imgGrid").innerHTML = view.map(function (r) {
                return '<div class="mp-img-card"><div class="thumb"><img src="' + esc(r.url) + '" alt="' + esc(r.name) + '" loading="lazy"></div>' +
                    '<div class="info"><div class="n" title="' + esc(r.name) + '">' + esc(r.name) + '</div>' +
                    '<div class="u" title="' + esc(r.url) + '">' + esc(r.url) + '</div>' +
                    '<div style="display:flex;gap:5px"><a class="btn btn-primary btn-xs" data-img-copy="' + esc(r.id) + '">复制直链</a>' +
                    '<a class="btn btn-default btn-xs" href="' + esc(r.url) + '" target="_blank">打开</a>' +
                    '<a class="btn btn-danger btn-xs" data-img-del="' + esc(r.id) + '">删除</a></div></div></div>';
            }).join("") || '<div class="empty-row" style="grid-column:1/-1">暂无图片，上传后即可在小程序中调用</div>';
            $$("[data-img-copy]").forEach(function (b) {
                b.onclick = function () {
                    var r = rows.find(function (x) { return String(x.id) === b.getAttribute("data-img-copy"); });
                    if (r) copy(r.url);
                };
            });
            $$("[data-img-del]").forEach(function (b) {
                b.onclick = function () {
                    if (!confirm("确认删除该图片？")) return;
                    api("/api/mp/image/delete", "POST", { ids: [b.getAttribute("data-img-del")] }).then(function (r) {
                        toast(r.msg, r.success ? "success" : "error"); loadImages();
                    });
                };
            });
        });
    }

    /* ==================== 5. 小程序备案教程 ==================== */
    var guideState = { cat: "all", rows: [] };
    function renderGuidePage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-book"></i> 小程序备案教程</h2>' +
            '<p>完整覆盖备案流程、材料清单、类目选择、审核核验与常见问题，支持后台编辑并开放给小程序调用。</p></div>' +
            '<div class="mp-actions"><a class="btn btn-sm" id="btnNewGuide"><i class="fa fa-plus"></i> 新增教程</a>' +
            '<a class="btn btn-sm" id="btnGuideApi"><i class="fa fa-link"></i> 复制小程序接口</a></div></div>' +
            '<div class="mp-tip"><b>备案五步：</b>主体认证 → 填报备案信息 → 平台初审 → 管局短信核验 → 小程序展示备案号' +
            '　｜　<b>公开接口：</b><code>api.php?r=mp/guide</code>（无需登录，统一 JSON）</div>' +
            '<div class="mp-guide-wrap">' +
            '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-folder-o"></i>教程分类</span></div>' +
            '<div class="mp-panel-body" id="guideCats"></div></div>' +
            '<div id="guideList"></div></div></div>';
        $("#btnNewGuide").onclick = function () { openGuideForm(null); };
        $("#btnGuideApi").onclick = function () { copy(window.RY_API("mp/guide")); };
        loadGuides();
    }

    function loadGuides() {
        api("/api/mp/admin/guides").then(function (res) {
            guideState.rows = res.rows || [];
            var cats = [];
            guideState.rows.forEach(function (r) { if (cats.indexOf(r.category) < 0) cats.push(r.category); });
            if (guideState.cat !== "all" && cats.indexOf(guideState.cat) < 0) guideState.cat = "all";
            $("#guideCats").innerHTML = '<div class="mp-guide-cat ' + (guideState.cat === "all" ? "active" : "") + '" data-c="all">' +
                '<span>全部教程</span><span>' + guideState.rows.length + '</span></div>' +
                cats.map(function (c) {
                    return '<div class="mp-guide-cat ' + (guideState.cat === c ? "active" : "") + '" data-c="' + esc(c) + '">' +
                        '<span>' + esc(c) + '</span><span>' + guideState.rows.filter(function (r) { return r.category === c; }).length + '</span></div>';
                }).join("");
            $$("#guideCats .mp-guide-cat").forEach(function (el) {
                el.onclick = function () { guideState.cat = el.getAttribute("data-c"); loadGuides(); };
            });
            var list = guideState.cat === "all" ? guideState.rows : guideState.rows.filter(function (r) { return r.category === guideState.cat; });
            $("#guideList").innerHTML = list.map(function (r) {
                return '<div class="mp-guide-item"><h3><i class="fa fa-file-text" style="color:#07c160;margin-right:6px"></i>' + esc(r.title) + '</h3>' +
                    '<div class="sum">' + esc(r.summary) + '</div>' +
                    '<div class="content">' + esc(r.content) + '</div>' +
                    '<div class="mp-guide-meta"><span class="mp-code">' + esc(r.category) + '</span>' +
                    '<span>更新：' + esc(r.update_time || r.create_time) + '</span>' +
                    (String(r.status) === "0" ? '<span class="badge badge-default">已隐藏</span>' : '<span class="badge badge-success">公开</span>') +
                    '<span style="margin-left:auto"><a class="btn btn-success btn-xs" data-guide-edit="' + esc(r.id) + '">编辑</a> ' +
                    '<a class="btn btn-default btn-xs" data-guide-url="' + esc(r.id) + '">复制详情链接</a> ' +
                    '<a class="btn btn-danger btn-xs" data-guide-del="' + esc(r.id) + '">删除</a></span></div></div>';
            }).join("") || '<div class="mp-panel"><div class="empty-row">该分类暂无教程</div></div>';
            $$("[data-guide-edit]").forEach(function (b) {
                b.onclick = function () {
                    var r = guideState.rows.find(function (x) { return String(x.id) === b.getAttribute("data-guide-edit"); });
                    openGuideForm(r);
                };
            });
            $$("[data-guide-url]").forEach(function (b) {
                b.onclick = function () { copy(window.RY_API("mp/guide", "id=" + b.getAttribute("data-guide-url"))); };
            });
            $$("[data-guide-del]").forEach(function (b) {
                b.onclick = function () {
                    if (!confirm("确认删除该教程？")) return;
                    api("/api/mp/guide/delete", "POST", { ids: [b.getAttribute("data-guide-del")] }).then(function (r) {
                        toast(r.msg, r.success ? "success" : "error"); loadGuides();
                    });
                };
            });
        });
    }

    function openGuideForm(r) {
        var isEdit = !!r;
        var body = '<div class="form-grid">' +
            '<div class="form-field"><label>分类</label><input name="category" value="' + esc(isEdit ? r.category : "备案流程") + '" placeholder="备案流程 / 备案材料 / 常见问题"></div>' +
            '<div class="form-field"><label>排序</label><input name="sort" value="' + esc(isEdit ? r.sort : "0") + '"></div>' +
            '<div class="form-field full"><label>教程标题<span class="req">*</span></label><input name="title" value="' + esc(isEdit ? r.title : "") + '"></div>' +
            '<div class="form-field full"><label>摘要</label><input name="summary" value="' + esc(isEdit ? r.summary : "") + '"></div>' +
            '<div class="form-field full"><label>正文内容（支持换行分段）</label><textarea name="content" style="min-height:220px">' + esc(isEdit ? r.content : "") + '</textarea></div>' +
            '<div class="form-field"><label>状态</label><div class="radio-group">' +
            '<label><input type="radio" name="status" value="1"' + (!isEdit || String(r.status) === "1" ? " checked" : "") + '> 公开</label>' +
            '<label><input type="radio" name="status" value="0"' + (isEdit && String(r.status) === "0" ? " checked" : "") + '> 隐藏</label></div></div></div>' +
            '<div class="form-error" id="guideErr"></div>';
        var root = showModal(isEdit ? "编辑备案教程" : "新增备案教程", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnGuideSubmit">保存</button>', "modal-lg");
        $("#btnGuideSubmit", root).onclick = function () {
            var data = { id: isEdit ? r.id : "", category: $("input[name=category]", root).value.trim() || "备案流程",
                sort: $("input[name=sort]", root).value.trim(), title: $("input[name=title]", root).value.trim(),
                summary: $("input[name=summary]", root).value.trim(), content: $("textarea[name=content]", root).value,
                status: $("input[name=status]:checked", root).value };
            if (!data.title) { $("#guideErr", root).textContent = "请填写教程标题"; return; }
            api("/api/mp/guide/save", "POST", data).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); loadGuides(); }
                else $("#guideErr", root).textContent = res.msg;
            });
        };
    }

    window.MP = {
        render: function (p) {
            if (p === "/admin/mp_dataset/index") return renderDatasetPage();
            if (p === "/admin/mp_apilist/index") return renderApiListPage();
            if (p === "/admin/mp_static/index") return renderStaticPage();
            if (p === "/admin/mp_images/index") return renderImagesPage();
            if (p === "/admin/mp_guide/index") return renderGuidePage();
            $("#contentRoot").innerHTML = '<div class="container-div"><div class="empty-row">页面不存在：' + esc(p) + '</div></div>';
        },
        toast: toast,
        api: api
    };

    if (window.top !== window.self) {
        var path = (location.hash.replace(/^#/, "") || location.pathname).replace(/\/+$/, "");
        if (path.indexOf("/admin/mp_") === 0) window.MP.render(path);
    }
})();
