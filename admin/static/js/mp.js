/* 小程序轻量化后台：接口清单 / 静态 JSON / 图片素材 / 意见反馈 / 账号套餐 / 备案教程 */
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
            .then(function (r) {
                return r.text().then(function (t) {
                    var j;
                    try { j = JSON.parse(t); } catch (e) { throw new Error("服务器返回非 JSON（HTTP " + r.status + "）"); }
                    if (!r.ok && j.success === undefined) throw new Error(j.msg || ("HTTP " + r.status));
                    return j;
                });
            });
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
    function fmtLim(v) { return Number(v) > 0 ? String(v) : "不限"; }
    function planBannerHtml(st) {
        if (!st || st.is_super || !st.has_plan) return "";
        var ok = !!st.active;
        var bg = ok ? "#f0f9f4" : "#fff1f0", bd = ok ? "#95d6ae" : "#ff7875", fg = ok ? "#16794c" : "#cf1322";
        var tag = ok ? "正常服务中" : (st.expired ? "已到期" : "已停用");
        var expTxt = st.expire_time ? (esc(st.expire_time) + (st.days_left !== null && st.days_left !== undefined ? "（剩余约 " + st.days_left + " 天）" : "")) : "长期有效";
        return '<div style="margin:10px 0;padding:11px 14px;border:1px solid ' + bd + ';background:' + bg + ';border-radius:6px;font-size:13px;line-height:1.8">' +
            '<div><b style="color:' + fg + '">当前账号套餐：' + esc(st.plan_name) + '</b> <span class="badge ' + (ok ? 'badge-success' : 'badge-danger') + '">' + tag + '</span>' +
            '<span style="margin-left:10px;color:#555">到期时间：' + expTxt + '</span></div>' +
            '<div style="color:#444">图片数：' + st.used.images + ' / ' + fmtLim(st.limits.images) + '</div>' +
            (!ok ? '<div style="color:#cf1322"><i class="fa fa-exclamation-circle"></i> ' + esc(st.reason || "套餐已不可用") +
                '。仍可正常查看、复制并下载接口文档与 api.js 接入包；已上线小程序的公开读取接口不受影响。' : '') +
            '</div>';
    }
    function localImgSrc(r) {
        var rel = String(r.path || r.url || "").replace(/^https?:\/\/[^/]+\//i, "").replace(/^admin\//, "");
        if (rel.indexOf("uploads/") !== 0 && r.preview_url) return r.preview_url;
        return (window.RY_BASE || "") + "/" + rel;
    }
    function localPublicUrl(url, query) {
        var local = url;
        var rest = String(url).replace(/^https?:\/\/[^\/]+/i, "").split("?")[0];
        if (rest.indexOf("/api/") === 0 || rest.indexOf("/data/") === 0) {
            if (rest === "/api/video" || rest.indexOf("/api/video/") === 0) {
                var vc = rest.slice(10).replace(/^\//, "");
                local = window.RY_API("open/video", vc ? "code=" + encodeURIComponent(vc) : "");
            } else if (rest === "/api/images" || rest === "/api/manifest" || rest === "/api/guide") {
                local = window.RY_API("open/" + rest.slice(5));
            } else if (rest.indexOf("/api/") === 0) {
                local = window.RY_API("open/api", "code=" + encodeURIComponent(rest.slice(5)));
            } else if (rest.indexOf("/data/") === 0) {
                var fn = rest.slice(6);
                local = window.RY_BACKEND === "python" ? (window.RY_BASE + "/data/" + fn) : window.RY_API("open/json", "name=" + encodeURIComponent(fn));
            }
        }
        return local + (query ? (local.indexOf("?") >= 0 ? "&" : "?") + query : "");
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

    /* ==================== 1. 接口清单生成 ==================== */
    /* ==================== 2. 接口清单生成（上传 Excel 自动生成自定义数据表与接口） ==================== */
    var ctKeys = ["item", "category", "content", "remark1", "remark2", "remark3", "image", "time"];
    var ctLabels = { item: "项目", category: "分类", content: "内容", remark1: "备注1", remark2: "备注2", remark3: "备注3", image: "图片", time: "时间" };
    var ctState = { tables: [], activeId: 0, page: 1, limit: 10, total: 0, rows: [], keyword: "", category: "", item: "", selected: {} };

    function ctOk(r) {
        if (!r || r.success === false || (r.code !== undefined && Number(r.code) !== 0 && !r.table)) {
            toast((r && r.msg) ? r.msg : "操作失败，请检查权限或网络", "error");
            return false;
        }
        return true;
    }
    function ctRv(row, k) {
        if (!row) return "";
        var v = row[k] !== undefined && row[k] !== "" ? row[k] : row[ctLabels[k]];
        return v === undefined || v === null ? "" : String(v);
    }
    function cutTxt(s, n) {
        s = String(s || "");
        return s.length > n ? s.substring(0, n) + "…" : s;
    }
    function fileToB64(file) {
        return new Promise(function (resolve, reject) {
            var fr = new FileReader();
            fr.onload = function () {
                var s = String(fr.result || "");
                var i = s.indexOf(",");
                resolve(i >= 0 ? s.substring(i + 1) : s);
            };
            fr.onerror = function () { reject(new Error("读取文件失败：" + file.name)); };
            fr.readAsDataURL(file);
        });
    }
    function ctPost(route, data) {
        return api("/api/" + route.replace(/^\/?api\//, ""), "POST", data || {});
    }

    function renderApiListPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-cubes"></i> 接口清单生成（自定义数据表）</h2>' +
            '<p>上传 Excel 按表格名自动生成数据表与接口，公开地址：<code>http://127.0.0.1/api/{接口编码}</code></p></div>' +
            '<div class="mp-actions" style="flex-wrap:wrap;gap:8px">' +
            '<a class="btn btn-sm btn-primary" href="' + esc(window.RY_API("mp/ct/template", "")) + '"><i class="fa fa-file-excel-o"></i> 下载 Excel 模板</a>' +
            '<a class="btn btn-sm btn-default" href="' + esc(window.RY_API("mp/doc/download", "type=zip")) + '"><i class="fa fa-archive"></i> 下载接口接入包</a>' +
            '<button class="btn btn-sm btn-default" id="ctBtnGoDownload"><i class="fa fa-download"></i> 一键下载</button>' +
            '</div></div>' +
            '<div id="ctPlanBanner"></div>' +
            '<div class="mp-tip" style="margin-top:10px">' +
            '<b>固定模板列：</b>项目、分类、内容、备注1、备注2、备注3、图片、时间（时间留空自动填当前时间）。<br>' +
            '<b>批量导入图片：</b>① 把 Excel 和图片文件一起拖进来；② 图片列填写图片文件名并上传图片压缩包(.zip)；③ Excel 单元格内直接插入的图片也会自动提取落库，全部按哈希文件名存入图片素材库。</div>' +
            '<div class="mp-drop" id="ctDrop">' +
            '<i class="fa fa-cloud-upload"></i>' +
            '<div style="font-size:14px;font-weight:700;color:#222">点击选择 或 把 Excel 文件拖拽到此处上传</div>' +
            '<div class="muted" style="font-size:12px;margin-top:6px">支持 .xlsx / .csv（不超过 5MB）；可连同配套图片、图片 ZIP 包一起拖入自动按文件名匹配</div>' +
            '<input type="file" id="ctDropInput" multiple style="display:none" accept=".xlsx,.csv,.tsv,image/*,.zip">' +
            '</div>' +
            '<div style="display:flex;gap:14px;margin-top:14px;align-items:flex-start;flex-wrap:wrap">' +
            '<div style="width:310px;flex-shrink:0;background:#fff;border:1px solid #e6efea;border-radius:6px;overflow:hidden">' +
            '<div style="padding:10px 12px;border-bottom:1px solid #eef3ef;display:flex;justify-content:space-between;align-items:center">' +
            '<b>数据表（接口清单）</b><button class="btn btn-primary btn-xs" id="ctBtnNewTable"><i class="fa fa-plus"></i> 新建空白表</button>' +
            '</div><div id="ctTableList" style="max-height:640px;overflow:auto;padding:8px"><div class="muted" style="padding:10px">加载中…</div></div></div>' +
            '<div id="ctRightBox" style="flex:1;min-width:560px;background:#fff;border:1px solid #e6efea;border-radius:6px;padding:12px"><div class="muted">请选择左侧数据表或上传 Excel 新建</div></div>' +
            '</div></div>';

        api("/api/mp/admin/myplan").then(function (r) { if (r && r.my_plan) $("#ctPlanBanner").innerHTML = planBannerHtml(r.my_plan); }).catch(function () {});
        $("#ctBtnNewTable").onclick = function () { ctOpenTableModal(null); };
        $("#ctBtnGoDownload").onclick = function () {
            location.hash = "/admin/mp_download/index";
            renderDownloadPage();
        };
        var drop = $("#ctDrop"), fi = $("#ctDropInput");
        drop.onclick = function () { fi.click(); };
        fi.onchange = function () {
            if (fi.files && fi.files.length) ctHandleFiles(Array.prototype.slice.call(fi.files), 0, "create");
            fi.value = "";
        };
        drop.ondragover = function (e) { e.preventDefault(); e.stopPropagation(); this.className = "mp-drop over"; };
        drop.ondragleave = function (e) { e.preventDefault(); e.stopPropagation(); this.className = "mp-drop"; };
        drop.ondrop = function (e) {
            e.preventDefault(); e.stopPropagation();
            this.className = "mp-drop";
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                ctHandleFiles(Array.prototype.slice.call(e.dataTransfer.files), 0, "create");
            }
        };
        ctLoadTables();
    }

    function ctPickFromFiles(files) {
        var bundle = { excel: null, images: [], zip: null, otherExcels: [] };
        files.forEach(function (f) {
            var ext = (f.name.split(".").pop() || "").toLowerCase();
            if (["xlsx", "csv", "tsv"].indexOf(ext) >= 0) {
                if (!bundle.excel) bundle.excel = f; else bundle.otherExcels.push(f);
            } else if (ext === "zip" || f.type === "application/zip") {
                if (!bundle.zip) bundle.zip = f;
            } else if (f.type.indexOf("image/") === 0 || ["jpg", "jpeg", "png", "gif", "webp", "bmp"].indexOf(ext) >= 0) {
                bundle.images.push(f);
            }
        });
        return bundle;
    }

    function ctHandleFiles(files, presetTid, defaultMode) {
        var b = ctPickFromFiles(files);
        if (!b.excel) {
            toast("请拖入或选择 Excel 文件（.xlsx / .csv）", "error");
            return;
        }
        ctOpenImportModal(b, presetTid, defaultMode);
    }

    function ctLoadTables() {
        return api("/api/mp/admin/ct/tables").then(function (r) {
            if (!ctOk(r)) return;
            ctState.tables = r.rows || [];
            var found = ctState.tables.some(function (t) { return Number(t.id) === Number(ctState.activeId); });
            if (!found) ctState.activeId = ctState.tables.length ? Number(ctState.tables[0].id) : 0;
            ctRenderTableList();
            ctRenderRight();
        }).catch(function (e) { toast("加载数据表失败：" + e.message, "error"); });
    }

    function ctRenderTableList() {
        var box = $("#ctTableList");
        if (!box) return;
        if (!ctState.tables.length) {
            box.innerHTML = '<div class="muted" style="padding:14px;text-align:center;line-height:1.8">暂无数据表<br>上传 Excel 或点「新建空白表」即可生成接口</div>';
            return;
        }
        box.innerHTML = ctState.tables.map(function (t) {
            var active = Number(t.id) === Number(ctState.activeId);
            var bg = active ? "#eaf9f1" : "#fff", bd = active ? "#07c160" : "#eef2ef";
            var st = t.status === "1" ? '<span class="badge badge-success" style="font-size:10px;padding:1px 5px">启用</span>' : '<span class="badge badge-default" style="font-size:10px;padding:1px 5px">停用</span>';
            return '<div data-cttid="' + t.id + '" style="padding:10px 12px;margin-bottom:6px;border:1px solid ' + bd + ';background:' + bg + ';border-radius:6px;cursor:pointer">' +
                '<div style="display:flex;justify-content:space-between;align-items:center"><b style="font-size:13px">' + esc(t.name) + '</b>' + st + '</div>' +
                '<div style="margin-top:5px;font-size:11px;color:#666">编码：<code>' + esc(t.code) + '</code> · 共 ' + (t.row_count || 0) + ' 条</div>' +
                '</div>';
        }).join("");
        $$("[data-cttid]", box).forEach(function (el) {
            el.onclick = function () {
                ctState.activeId = Number(el.getAttribute("data-cttid"));
                ctState.page = 1; ctState.selected = {};
                ctRenderTableList();
                ctRenderRight();
            };
        });
    }

    function ctCurrentTable() {
        for (var i = 0; i < ctState.tables.length; i++) {
            if (Number(ctState.tables[i].id) === Number(ctState.activeId)) return ctState.tables[i];
        }
        return null;
    }

    function ctRenderRight() {
        var box = $("#ctRightBox");
        if (!box) return;
        var t = ctCurrentTable();
        if (!t) {
            box.innerHTML = '<div class="empty-row" style="padding:50px 20px;text-align:center;color:#888;line-height:2">还没有选中数据表<br>拖拽 Excel 到上方区域即可按表格名自动生成数据表和接口</div>';
            return;
        }
        var stBadge = t.status === "1" ? '<span class="badge badge-success">启用中</span>' : '<span class="badge badge-danger">已停用</span>';
        box.innerHTML =
            '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px">' +
            '<div style="font-size:15px;font-weight:700">' + esc(t.name) + ' ' + stBadge + '</div>' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap">' +
            '<button class="btn btn-primary btn-xs" id="ctBtnAddRow"><i class="fa fa-plus"></i> 新增一行</button>' +
            '<button class="btn btn-success btn-xs" id="ctBtnBatchAdd"><i class="fa fa-list-ol"></i> 批量添加</button>' +
            '<button class="btn btn-danger btn-xs" id="ctBtnBatchDel"><i class="fa fa-trash-o"></i> 批量删除</button>' +
            '<button class="btn btn-default btn-xs" id="ctBtnTableImp"><i class="fa fa-file-excel-o"></i> 导入 Excel</button>' +
            '<a class="btn btn-default btn-xs" href="' + esc(window.RY_API("mp/ct/export", "table_id=" + t.id)) + '"><i class="fa fa-download"></i> 导出 CSV</a>' +
            '<button class="btn btn-default btn-xs" id="ctBtnTableEdit"><i class="fa fa-cog"></i> 表设置</button>' +
            '</div></div>' +
            '<div style="margin:10px 0;padding:9px 12px;background:#f4fbf7;border-radius:5px;border:1px solid #d8f2e3;font-size:12px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">' +
            '<span>公开接口：</span><code style="font-weight:700;color:#06ad56">GET ' + esc(t.url) + '</code>' +
            '<button class="btn btn-default btn-xs" id="ctBtnCopyUrl">复制地址</button>' +
            '<a class="btn btn-default btn-xs" href="' + esc(t.url) + '" target="_blank">在线预览</a>' +
            '<span class="muted">api.js：<code>api.getApi("' + esc(t.code) + '", { page: 1, limit: 20 })</code></span></div>' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap;margin:10px 0;align-items:center">' +
            '<input type="text" id="ctFltItem" class="form-control" style="width:130px" placeholder="项目筛选" value="' + esc(ctState.item) + '">' +
            '<input type="text" id="ctFltCat" class="form-control" style="width:130px" placeholder="分类筛选" value="' + esc(ctState.category) + '">' +
            '<input type="text" id="ctFltKw" class="form-control" style="width:180px" placeholder="关键词（项目/分类/内容/备注）" value="' + esc(ctState.keyword) + '">' +
            '<button class="btn btn-primary btn-xs" id="ctBtnSearch">查询</button>' +
            '<button class="btn btn-default btn-xs" id="ctBtnReset">重置</button>' +
            '<span class="muted" style="margin-left:auto;font-size:12px">共 <b id="ctTotalTxt">0</b> 条 · 选中 <b id="ctSelCount">0</b> 条</span>' +
            '</div>' +
            '<div style="overflow-x:auto"><table class="table table-bordered table-hover" style="margin-bottom:8px;font-size:12px;table-layout:auto">' +
            '<thead><tr style="background:#f6faf7">' +
            '<th style="width:32px;text-align:center"><input type="checkbox" id="ctSelAll"></th>' +
            '<th style="width:46px">ID</th><th>项目</th><th>分类</th><th>内容</th><th>备注1</th><th>备注2</th><th>备注3</th><th style="min-width:135px">图片</th><th style="min-width:130px">时间</th><th style="width:105px">操作</th>' +
            '</tr></thead><tbody id="ctTbody"><tr><td colspan="11" class="center muted">加载中…</td></tr></tbody></table></div>' +
            '<div style="display:flex;justify-content:flex-end;align-items:center;gap:8px;font-size:12px">' +
            '<button class="btn btn-default btn-xs" id="ctPagePrev">上一页</button>' +
            '<span id="ctPageInfo">第 1 页</span>' +
            '<button class="btn btn-default btn-xs" id="ctPageNext">下一页</button>' +
            '</div>';

        $("#ctBtnAddRow").onclick = function () { ctOpenRowModal(t, null); };
        $("#ctBtnBatchAdd").onclick = function () { ctOpenBatchModal(t); };
        $("#ctBtnBatchDel").onclick = ctBatchDeleteRows;
        $("#ctBtnTableImp").onclick = function () {
            var inp = document.createElement("input");
            inp.type = "file"; inp.multiple = true;
            inp.accept = ".xlsx,.csv,.tsv,image/*,.zip";
            inp.onchange = function () {
                if (inp.files && inp.files.length) ctHandleFiles(Array.prototype.slice.call(inp.files), t.id, "append");
            };
            inp.click();
        };
        $("#ctBtnTableEdit").onclick = function () { ctOpenTableModal(t); };
        $("#ctBtnCopyUrl").onclick = function () { copy(t.url); };
        $("#ctBtnSearch").onclick = function () {
            ctState.item = $("#ctFltItem").value.trim();
            ctState.category = $("#ctFltCat").value.trim();
            ctState.keyword = $("#ctFltKw").value.trim();
            ctState.page = 1; ctState.selected = {};
            ctLoadRows();
        };
        $("#ctFltKw").onkeydown = function (e) { if (e.keyCode === 13) $("#ctBtnSearch").click(); };
        $("#ctBtnReset").onclick = function () {
            ctState.item = ctState.category = ctState.keyword = "";
            ctState.page = 1; ctState.selected = {};
            ctRenderRight();
        };
        $("#ctPagePrev").onclick = function () { if (ctState.page > 1) { ctState.page--; ctLoadRows(); } };
        $("#ctPageNext").onclick = function () {
            var maxP = Math.max(1, Math.ceil(ctState.total / ctState.limit));
            if (ctState.page < maxP) { ctState.page++; ctLoadRows(); }
        };
        ctLoadRows();
    }

    function ctLoadRows() {
        var tid = ctState.activeId;
        if (!tid) return;
        var q = "table_id=" + tid + "&page=" + ctState.page + "&limit=" + ctState.limit +
            "&item=" + encodeURIComponent(ctState.item) + "&category=" + encodeURIComponent(ctState.category) +
            "&keyword=" + encodeURIComponent(ctState.keyword);
        api("/api/mp/admin/ct/rows?" + q).then(function (r) {
            if (!ctOk(r)) return;
            if (Number(ctState.activeId) !== Number(tid)) return;
            ctState.rows = r.rows || [];
            ctState.total = Number(r.total || 0);
            var totEl = $("#ctTotalTxt"); if (totEl) totEl.textContent = ctState.total;
            var maxP = Math.max(1, Math.ceil(ctState.total / ctState.limit));
            if (ctState.page > maxP) { ctState.page = maxP; ctLoadRows(); return; }
            var pi = $("#ctPageInfo"); if (pi) pi.textContent = "第 " + ctState.page + " / " + maxP + " 页";
            var tb = $("#ctTbody");
            if (!tb) return;
            if (!ctState.rows.length) {
                tb.innerHTML = '<tr><td colspan="11" class="center muted" style="padding:26px">暂无数据，可点击「新增一行」「批量添加」或「导入 Excel」</td></tr>';
                return;
            }
            tb.innerHTML = ctState.rows.map(function (row) {
                var img = ctRv(row, "image");
                var thumb = img ? '<img src="' + esc(img) + '" style="width:38px;height:38px;object-fit:cover;border-radius:4px;border:1px solid #e5e5e5;vertical-align:middle" onerror="this.style.display=\'none\'">' : '<span class="muted">无图</span>';
                var id = Number(row.id);
                return '<tr>' +
                    '<td class="center"><input type="checkbox" class="ct-ck" value="' + id + '" ' + (ctState.selected[id] ? "checked" : "") + '></td>' +
                    '<td>' + id + '</td>' +
                    '<td title="' + esc(ctRv(row, "item")) + '">' + esc(cutTxt(ctRv(row, "item"), 18)) + '</td>' +
                    '<td>' + esc(cutTxt(ctRv(row, "category"), 12)) + '</td>' +
                    '<td title="' + esc(ctRv(row, "content")) + '">' + esc(cutTxt(ctRv(row, "content"), 28)) + '</td>' +
                    '<td>' + esc(cutTxt(ctRv(row, "remark1"), 12)) + '</td>' +
                    '<td>' + esc(cutTxt(ctRv(row, "remark2"), 12)) + '</td>' +
                    '<td>' + esc(cutTxt(ctRv(row, "remark3"), 12)) + '</td>' +
                    '<td>' + thumb + ' <button class="btn btn-default btn-xs ct-upbtn" data-rid="' + id + '" style="padding:1px 5px;font-size:11px">上传/换图</button></td>' +
                    '<td style="font-size:11px">' + esc(ctRv(row, "time")) + '</td>' +
                    '<td style="white-space:nowrap"><button class="btn btn-primary btn-xs ct-editbtn" data-rid="' + id + '">修改</button> <button class="btn btn-danger btn-xs ct-delbtn" data-rid="' + id + '">删除</button></td>' +
                    '</tr>';
            }).join("");
            var sa = $("#ctSelAll");
            if (sa) {
                var allCk = ctState.rows.length > 0 && ctState.rows.every(function (x) { return ctState.selected[Number(x.id)]; });
                sa.checked = allCk;
                sa.onchange = function () {
                    ctState.rows.forEach(function (x) { ctState.selected[Number(x.id)] = sa.checked; });
                    ctRefreshSelUI();
                };
            }
            $$(".ct-ck", tb).forEach(function (ck) {
                ck.onchange = function () {
                    ctState.selected[Number(ck.value)] = ck.checked;
                    ctRefreshSelUI();
                };
            });
            $$(".ct-editbtn", tb).forEach(function (b) {
                b.onclick = function () {
                    var id = Number(b.getAttribute("data-rid"));
                    var row = ctState.rows.find(function (x) { return Number(x.id) === id; });
                    ctOpenRowModal(ctCurrentTable(), row);
                };
            });
            $$(".ct-delbtn", tb).forEach(function (b) {
                b.onclick = function () {
                    var id = Number(b.getAttribute("data-rid"));
                    if (!confirm("确定删除这条数据（ID=" + id + "）吗？")) return;
                    ctPost("mp/ct/row/delete", { table_id: ctState.activeId, ids: [id] }).then(function (r) {
                        if (!ctOk(r)) return;
                        toast(r.msg || "已删除"); delete ctState.selected[id]; ctLoadTables();
                    }).catch(function (e) { toast(e.message, "error"); });
                };
            });
            $$(".ct-upbtn", tb).forEach(function (b) {
                b.onclick = function () {
                    var id = Number(b.getAttribute("data-rid"));
                    var row = ctState.rows.find(function (x) { return Number(x.id) === id; });
                    if (!row) return;
                    ctUploadImageForRow(row, function (url) {
                        ctPost("mp/ct/row/save", {
                            id: id, table_id: ctState.activeId,
                            item: ctRv(row, "item"), category: ctRv(row, "category"), content: ctRv(row, "content"),
                            remark1: ctRv(row, "remark1"), remark2: ctRv(row, "remark2"), remark3: ctRv(row, "remark3"),
                            image: url, time: ctRv(row, "time")
                        }).then(function (r2) {
                            if (!ctOk(r2)) return;
                            toast("图片已上传并更新到该行"); ctLoadRows();
                        });
                    });
                };
            });
        }).catch(function (e) { toast("加载行数据失败：" + e.message, "error"); });
    }

    function ctRefreshSelUI() {
        var n = Object.keys(ctState.selected).filter(function (k) { return ctState.selected[k]; }).length;
        var el = $("#ctSelCount"); if (el) el.textContent = n;
        $$(".ct-ck").forEach(function (ck) { ck.checked = !!ctState.selected[Number(ck.value)]; });
    }

    function ctBatchDeleteRows() {
        var ids = Object.keys(ctState.selected).filter(function (k) { return ctState.selected[k]; }).map(Number);
        if (!ids.length) { toast("请先勾选要删除的数据行", "error"); return; }
        if (!confirm("确定批量删除选中的 " + ids.length + " 条数据吗？")) return;
        ctPost("mp/ct/row/delete", { table_id: ctState.activeId, ids: ids }).then(function (r) {
            if (!ctOk(r)) return;
            toast("已批量删除 " + ids.length + " 条数据");
            ctState.selected = {};
            ctLoadTables();
        }).catch(function (e) { toast(e.message, "error"); });
    }

    function ctUploadImageForRow(rowObj, cb) {
        var inp = document.createElement("input");
        inp.type = "file"; inp.accept = "image/*";
        inp.onchange = function () {
            if (!inp.files || !inp.files[0]) return;
            toast("正在上传图片…");
            var fd = new FormData();
            fd.append("file", inp.files[0]);
            fd.append("group", "custom_table");
            fd.append("name", inp.files[0].name);
            upload("mp/upload", fd).then(function (r) {
                if (!r || r.success === false || !r.row || !r.row.url) {
                    toast((r && r.msg) ? r.msg : "图片上传失败", "error");
                    return;
                }
                cb(r.row.url);
            }).catch(function (e) { toast("图片上传失败：" + e.message, "error"); });
        };
        inp.click();
    }

    function ctOpenTableModal(t) {
        var isEdit = !!t;
        var body = '<div style="display:grid;grid-template-columns:90px 1fr;gap:10px 10px;align-items:center;font-size:13px">' +
            '<label>数据表名称</label><input id="ctTName" class="form-control" value="' + esc(t ? t.name : "") + '" placeholder="例如：产品中心、活动列表">' +
            '<label>接口编码</label><div><input id="ctTCode" class="form-control" value="' + esc(t ? t.code : "") + '" placeholder="留空自动生成；仅字母数字下划线短横线">' +
            '<div class="muted" style="font-size:11px;margin-top:4px">公开访问地址：http://127.0.0.1/api/{接口编码}，全局唯一防冲突</div></div>' +
            '<label>公开状态</label><select id="ctTStatus" class="form-control"><option value="1" ' + (!t || t.status === "1" ? "selected" : "") + '>启用（小程序可访问）</option><option value="0" ' + (t && t.status === "0" ? "selected" : "") + '>停用</option></select>' +
            '<label>备注</label><textarea id="ctTRemark" class="form-control" rows="2" placeholder="选填说明">' + esc(t ? (t.remark || "") : "") + '</textarea>' +
            '</div>';
        var root = showModal(isEdit ? "表设置" : "新建空白数据表", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="ctTSaveBtn">保存</button>');
        $("#ctTSaveBtn", root).onclick = function () {
            var payload = {
                id: isEdit ? t.id : 0,
                name: $("#ctTName", root).value.trim(),
                code: $("#ctTCode", root).value.trim(),
                status: $("#ctTStatus", root).value,
                remark: $("#ctTRemark", root).value.trim()
            };
            if (!payload.name) { toast("请填写数据表名称", "error"); return; }
            ctPost("mp/ct/table/save", payload).then(function (r) {
                if (!ctOk(r)) return;
                if (r.table) ctState.activeId = Number(r.table.id);
                closeModal();
                toast(r.msg || "保存成功");
                ctLoadTables();
            }).catch(function (e) { toast(e.message, "error"); });
        };
    }

    function ctOpenImportModal(bundle, presetTid, defaultMode) {
        if (bundle.excel && bundle.excel.size > 5 * 1024 * 1024) { toast("Excel 最大支持 5MB，请拆分后导入", "error"); return; }
        var defName = bundle.excel.name.replace(/\.[^.]+$/, "");
        var mode = defaultMode || (presetTid ? "append" : "create");
        var extraImgs = bundle.images ? bundle.images.slice() : [];
        var zipFile = bundle.zip || null;

        var targetOpts = ctState.tables.map(function (t) {
            var sel = Number(t.id) === Number(presetTid || ctState.activeId) ? "selected" : "";
            return '<option value="' + t.id + '" ' + sel + '>' + esc(t.name) + '（' + esc(t.code) + '）</option>';
        }).join("");

        var body = '<div style="font-size:13px;line-height:1.7">' +
            '<div class="mp-tip" style="margin-bottom:10px">Excel 文件：<b>' + esc(bundle.excel.name) + '</b>' +
            (bundle.otherExcels && bundle.otherExcels.length ? '<br><span style="color:#d48806">注意：检测到还拖入了 ' + bundle.otherExcels.length + ' 个其他 Excel，本次先处理第一个；其余可稍后单独拖入。</span>' : '') +
            '</div>' +
            '<div style="display:grid;grid-template-columns:95px 1fr;gap:10px;align-items:center">' +
            '<label>数据表名称</label><input id="ctImpName" class="form-control" value="' + esc(defName) + '">' +
            '<label>接口编码</label><input id="ctImpCode" class="form-control" placeholder="留空根据表名自动生成，仅字母/数字/下划线">' +
            '<label>导入方式</label><select id="ctImpMode" class="form-control">' +
            '<option value="create">新建数据表（自动按表名生成接口）</option>' +
            '<option value="append">追加到已有数据表</option>' +
            '<option value="overwrite">覆盖已有数据表（先清空原数据再导入）</option>' +
            '</select>' +
            '<label id="ctImpTargetLbl">目标数据表</label><select id="ctImpTarget" class="form-control">' + (targetOpts || '<option value="">暂无已有数据表</option>') + '</select>' +
            '<label>配套图片</label><div><input type="file" id="ctImpImgInp" multiple accept="image/*"> <span id="ctImpImgCnt" class="muted">已选 ' + extraImgs.length + ' 张</span>' +
            '<div class="muted" style="font-size:11px">Excel「图片」列填文件名（如 a.jpg）时，会自动在这里匹配并上传落库</div></div>' +
            '<label>图片 ZIP 包</label><div><input type="file" id="ctImpZipInp" accept=".zip"> <span id="ctImpZipTxt" class="muted">' + (zipFile ? "已选：" + esc(zipFile.name) : "可选（多张图片打包上传）") + '</span></div>' +
            '</div></div>';

        var root = showModal("Excel 导入生成数据接口", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="ctImpGo">开始导入</button>', "modal-lg");
        var modeSel = $("#ctImpMode", root), tgtSel = $("#ctImpTarget", root), tgtLbl = $("#ctImpTargetLbl", root);
        modeSel.value = presetTid && defaultMode === "append" ? "append" : mode;
        if (modeSel.value === "append" && !targetOpts) modeSel.value = "create";
        function syncTarget() {
            var show = modeSel.value !== "create";
            tgtSel.style.display = show ? "" : "none";
            tgtLbl.style.display = show ? "" : "none";
            if (modeSel.value === "append" || modeSel.value === "overwrite") {
                $("#ctImpName", root).disabled = false;
            }
        }
        modeSel.onchange = syncTarget; syncTarget();
        $("#ctImpImgInp", root).onchange = function (e) {
            var fl = Array.prototype.slice.call(e.target.files || []);
            extraImgs = extraImgs.concat(fl);
            $("#ctImpImgCnt", root).textContent = "已选 " + extraImgs.length + " 张";
            e.target.value = "";
        };
        $("#ctImpZipInp", root).onchange = function (e) {
            zipFile = (e.target.files && e.target.files[0]) ? e.target.files[0] : null;
            $("#ctImpZipTxt", root).textContent = zipFile ? "已选：" + zipFile.name : "可选（多张图片打包上传）";
        };

        $("#ctImpGo", root).onclick = function () {
            var m = modeSel.value;
            var tid = Number(tgtSel.value || presetTid || 0);
            if (m !== "create" && !tid) { toast("请选择目标数据表，或改用「新建数据表」", "error"); return; }
            var btn = $("#ctImpGo", root);
            btn.disabled = true; btn.textContent = "正在导入并处理图片…";
            var imgsTotalSize = extraImgs.reduce(function (s, f) { return s + f.size; }, 0);
            if (imgsTotalSize > 40 * 1024 * 1024 || (zipFile && zipFile.size > 60 * 1024 * 1024)) {
                btn.disabled = false; btn.textContent = "开始导入";
                toast("附带图片或 ZIP 包过大，请分批导入", "error"); return;
            }
            var imgTasks = extraImgs.map(function (f) { return fileToB64(f).then(function (b) { return { name: f.name, b64: b }; }); });
            var zipP = zipFile ? fileToB64(zipFile) : Promise.resolve("");
            Promise.all([fileToB64(bundle.excel), Promise.all(imgTasks), zipP]).then(function (res) {
                var imgMap = {};
                res[1].forEach(function (x) { imgMap[x.name] = x.b64; });
                var payload = {
                    file_base64: res[0], filename: bundle.excel.name,
                    name: $("#ctImpName", root).value.trim(), code: $("#ctImpCode", root).value.trim(),
                    mode: m, table_id: tid, images_base64: imgMap, images_zip_base64: res[2] || ""
                };
                return ctPost("mp/ct/import", payload);
            }).then(function (r) {
                if (!ctOk(r)) { btn.disabled = false; btn.textContent = "开始导入"; return; }
                closeModal();
                toast(r.msg || "导入成功");
                if (r.table) ctState.activeId = Number(r.table.id);
                ctState.page = 1; ctState.selected = {};
                ctLoadTables();
            }).catch(function (e) {
                btn.disabled = false; btn.textContent = "开始导入";
                toast("导入异常：" + e.message, "error");
            });
        };
    }

    function ctOpenRowModal(t, row) {
        if (!t) return;
        var fieldsHtml = "";
        ctKeys.forEach(function (k) {
            var val = row ? ctRv(row, k) : (k === "time" ? nowStr() : "");
            if (k === "content") {
                fieldsHtml += '<div style="margin-bottom:10px"><label style="font-weight:700;font-size:12px;display:block;margin-bottom:4px">内容</label><textarea id="ctRf_' + k + '" class="form-control" rows="3">' + esc(val) + '</textarea></div>';
            } else if (k === "image") {
                fieldsHtml += '<div style="margin-bottom:10px"><label style="font-weight:700;font-size:12px;display:block;margin-bottom:4px">图片（可粘贴 URL，也可直接上传替换）</label>' +
                    '<div style="display:flex;gap:6px;align-items:center"><input id="ctRf_image" class="form-control" value="' + esc(val) + '" placeholder="http://127.0.0.1/uploads/...">' +
                    '<button class="btn btn-default btn-sm" id="ctRfUpBtn" style="white-space:nowrap">上传/更换</button></div>' +
                    '<div id="ctRfImgPrevBox" style="margin-top:6px">' + (val ? '<img src="' + esc(val) + '" style="max-height:110px;max-width:100%;border-radius:4px;border:1px solid #eee">' : '') + '</div></div>';
            } else if (k === "time") {
                fieldsHtml += '<div style="margin-bottom:10px"><label style="font-weight:700;font-size:12px;display:block;margin-bottom:4px">时间（留空自动填当前）</label>' +
                    '<div style="display:flex;gap:6px"><input id="ctRf_time" class="form-control" value="' + esc(val) + '"><button class="btn btn-default btn-sm" id="ctRfNowBtn" style="white-space:nowrap">当前时间</button></div></div>';
            } else {
                fieldsHtml += '<div style="margin-bottom:10px"><label style="font-weight:700;font-size:12px;display:block;margin-bottom:4px">' + ctLabels[k] + '</label><input id="ctRf_' + k + '" class="form-control" value="' + esc(val) + '"></div>';
            }
        });
        var root = showModal((row ? "修改数据 #" + row.id : "新增一行数据") + " · " + t.name, '<div style="font-size:13px">' + fieldsHtml + '</div>',
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="ctRfSaveBtn">保存</button>', "modal-lg");
        $("#ctRfNowBtn", root).onclick = function () { $("#ctRf_time", root).value = nowStr(); };
        $("#ctRfUpBtn", root).onclick = function () {
            ctUploadImageForRow({}, function (url) {
                $("#ctRf_image", root).value = url;
                $("#ctRfImgPrevBox", root).innerHTML = '<img src="' + esc(url) + '" style="max-height:110px;max-width:100%;border-radius:4px;border:1px solid #eee">';
                toast("图片已上传落库，点保存写入该行");
            });
        };
        $("#ctRfSaveBtn", root).onclick = function () {
            var payload = { id: row ? Number(row.id) : 0, table_id: t.id };
            ctKeys.forEach(function (k) { payload[k] = $("#ctRf_" + k, root).value; });
            ctPost("mp/ct/row/save", payload).then(function (r) {
                if (!ctOk(r)) return;
                closeModal(); toast("保存成功"); ctLoadTables();
            }).catch(function (e) { toast(e.message, "error"); });
        };
    }

    function ctParseBatchText(txt) {
        var lines = txt.split(/\r?\n/).filter(function (l) { return l.trim() !== ""; });
        var rows = [];
        var labelsArr = ["项目", "分类", "内容", "备注1", "备注2", "备注3", "图片", "时间"];
        lines.forEach(function (line, idx) {
            var sep = line.indexOf("\t") >= 0 ? "\t" : (line.indexOf("|") >= 0 ? "|" : ",");
            var parts = line.split(sep).map(function (s) { return s.trim(); });
            if (idx === 0 && parts.slice(0, 3).join(",") === labelsArr.slice(0, 3).join(",")) return;
            var obj = {};
            ctKeys.forEach(function (k, ki) { obj[k] = parts[ki] !== undefined ? parts[ki] : ""; });
            rows.push(obj);
        });
        return rows;
    }

    function ctOpenBatchModal(t) {
        var body = '<div class="mp-tip" style="margin-bottom:8px">直接从 Excel 复制多行粘贴到下方（列之间用 Tab 分隔，也支持 <code>|</code> 或逗号分隔）。<br>列顺序：<b>项目 → 分类 → 内容 → 备注1 → 备注2 → 备注3 → 图片 → 时间</b>（图片也可填图片文件名，或先粘贴 http 链接；时间留空自动填当前时间）</div>' +
            '<textarea id="ctBatchTxt" class="form-control" rows="8" placeholder="示例项目1\t默认分类\t内容描述\t备注1\t备注2\t备注3\thttp://127.0.0.1/uploads/xxx.jpg\t\n示例项目2\t活动\t第二条内容\t\t\t\t\t"></textarea>' +
            '<div style="margin:8px 0"><button class="btn btn-default btn-xs" id="ctBatchPrevBtn">解析预览</button> <span id="ctBatchCount" class="muted">共解析 0 行</span></div>' +
            '<div id="ctBatchPrev" style="max-height:200px;overflow:auto"></div>';
        var root = showModal("批量添加数据 · " + t.name, body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="ctBatchGo">确认批量添加</button>', "modal-lg");
        function refreshPrev() {
            var rows = ctParseBatchText($("#ctBatchTxt", root).value);
            $("#ctBatchCount", root).textContent = "共解析 " + rows.length + " 行";
            var html = '<table class="table table-bordered" style="font-size:11px"><thead><tr><th>项目</th><th>分类</th><th>内容</th><th>图片</th><th>时间</th></tr></thead><tbody>';
            rows.slice(0, 5).forEach(function (r) {
                html += '<tr><td>' + esc(cutTxt(r.item, 15)) + '</td><td>' + esc(r.category) + '</td><td>' + esc(cutTxt(r.content, 20)) + '</td><td>' + esc(cutTxt(r.image, 15)) + '</td><td>' + esc(r.time) + '</td></tr>';
            });
            html += '</tbody></table>';
            $("#ctBatchPrev", root).innerHTML = html;
            return rows;
        }
        $("#ctBatchPrevBtn", root).onclick = refreshPrev;
        $("#ctBatchTxt", root).oninput = refreshPrev;
        $("#ctBatchGo", root).onclick = function () {
            var rows = refreshPrev();
            if (!rows.length) { toast("请先粘贴要批量添加的数据", "error"); return; }
            var btn = $("#ctBatchGo", root); btn.disabled = true; btn.textContent = "添加中…";
            ctPost("mp/ct/row/batch_add", { table_id: t.id, rows: rows }).then(function (r) {
                if (!ctOk(r)) { btn.disabled = false; btn.textContent = "确认批量添加"; return; }
                closeModal(); toast(r.msg || "批量添加完成"); ctLoadTables();
            }).catch(function (e) { btn.disabled = false; btn.textContent = "确认批量添加"; toast(e.message, "error"); });
        };
    }

    /* ==================== 2B. 一键下载（按分类分别下载 / 全部合并打包） ==================== */
    var dlState = { doc: null, tool: "workbuddy" };

    function renderDownloadPage() {
        var bAll = window.RY_API("mp/download/bundle", "cat=all");
        var bTables = window.RY_API("mp/download/bundle", "cat=tables");
        var bStatic = window.RY_API("mp/download/bundle", "cat=static");
        var bImages = window.RY_API("mp/download/bundle", "cat=images");
        var bFeedback = window.RY_API("mp/download/bundle", "cat=feedback");
        var dMd = window.RY_API("mp/doc/download", "type=md");
        var dJs = window.RY_API("mp/doc/download", "type=js");
        var dZip = window.RY_API("mp/doc/download", "type=zip");

        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-download"></i> 一键下载 · 接口数据统一打包</h2>' +
            '<p>把「接口清单生成（自定义表格接口）」「静态 JSON」「图片素材」「意见反馈」统一打包，支持按分类分别下载或一键全部下载</p></div>' +
            '<div class="mp-actions"><a class="btn btn-sm btn-primary" style="background:#fff;color:#06ad56;font-weight:700;padding:8px 16px" href="' + esc(bAll) + '"><i class="fa fa-archive"></i> 一键全部打包下载（ZIP）</a></div></div>' +
            '<div class="mp-tip"><b>一键全部下载内容说明：</b>压缩包内自动分为 4 个分类子目录（<code>01_接口清单生成/</code>、<code>02_静态JSON/</code>、<code>03_图片素材/</code>、<code>04_意见反馈/</code>），并附根目录 <code>README.md</code>、接口文档和 <code>api.js</code>（BASE_URL 固定为 <code>http://127.0.0.1</code>）。也可以点击下方各分类卡片单独下载对应分类。</div>' +
            '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:14px;margin-top:12px">' +

            '<div style="background:#fff;border:1px solid #d8efe2;border-radius:8px;padding:16px">' +
            '<h4 style="margin:0 0 8px;color:#06ad56"><i class="fa fa-cubes"></i> 1. 接口清单生成（自定义数据表接口）</h4>' +
            '<p class="muted" style="font-size:12px;line-height:1.8;min-height:42px">包含全部自定义数据表的接口地址清单（<code>/api/{接口编码}</code>）、每张表的 JSON 数据与 Excel 可直接打开的 CSV、接口文档和 api.js 接入包。</p>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">' +
            '<a class="btn btn-primary btn-sm" href="' + esc(bTables) + '"><i class="fa fa-download"></i> 下载此分类 ZIP</a>' +
            '<a class="btn btn-default btn-sm" href="' + esc(dMd) + '">接口文档 (.md)</a>' +
            '<a class="btn btn-default btn-sm" href="' + esc(dJs) + '">api.js</a></div></div>' +

            '<div style="background:#fff;border:1px solid #e5eee8;border-radius:8px;padding:16px">' +
            '<h4 style="margin:0 0 8px"><i class="fa fa-file-text-o"></i> 2. 静态 JSON</h4>' +
            '<p class="muted" style="font-size:12px;line-height:1.8;min-height:42px">打包后台「静态 JSON」栏目已上传和 Excel 转 JSON 生成的所有 <code>.json</code> 原文件（对应直链 <code>/data/{名称}.json</code>），并附《静态JSON地址清单.md》。</p>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">' +
            '<a class="btn btn-success btn-sm" href="' + esc(bStatic) + '"><i class="fa fa-download"></i> 下载此分类 ZIP</a></div></div>' +

            '<div style="background:#fff;border:1px solid #e5eee8;border-radius:8px;padding:16px">' +
            '<h4 style="margin:0 0 8px"><i class="fa fa-picture-o"></i> 3. 图片素材</h4>' +
            '<p class="muted" style="font-size:12px;line-height:1.8;min-height:42px">打包已落库的全部图片原文件（<code>uploads/</code> 目录原样保留），同时附带《图片清单.json / .csv》（含每张图的 <code>http://127.0.0.1/uploads/...</code> 直链）和调用说明。</p>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">' +
            '<a class="btn btn-success btn-sm" href="' + esc(bImages) + '"><i class="fa fa-download"></i> 下载此分类 ZIP</a></div></div>' +

            '<div style="background:#fff;border:1px solid #e5eee8;border-radius:8px;padding:16px">' +
            '<h4 style="margin:0 0 8px"><i class="fa fa-commenting-o"></i> 4. 意见反馈 / 留言板</h4>' +
            '<p class="muted" style="font-size:12px;line-height:1.8;min-height:42px">打包意见反馈栏目配置、后台反馈记录备份（JSON / Excel 可打开的 CSV）以及公开提交（POST）与查询（GET）接口说明文档。<br><span style="color:#d48806">提示：导出的反馈记录含联系方式，请妥善保管勿直接放到公网目录。</span></p>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:12px">' +
            '<a class="btn btn-success btn-sm" href="' + esc(bFeedback) + '"><i class="fa fa-download"></i> 下载此分类 ZIP</a></div></div>' +
            '</div>' +

            '<div style="background:#fff;border:1px solid #e5eee8;border-radius:8px;padding:16px;margin-top:16px">' +
            '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px">' +
            '<h4 style="margin:0"><i class="fa fa-robot"></i> AI 融入小程序提示词与接入包</h4>' +
            '<a class="btn btn-primary btn-sm" href="' + esc(dZip) + '"><i class="fa fa-archive"></i> 下载完整接口接入包（含提示词）</a>' +
            '</div>' +
            '<div class="mp-tip" style="margin-bottom:8px">下载接入包或复制下方专用提示词，交给 <b>WorkBuddy、豆包工作、千问办公</b> 等 AI 工具，即可自动把上面的接口融入你的小程序项目。</div>' +
            '<div id="dlAiTabs" class="mp-actions" style="margin-bottom:8px;gap:6px"></div>' +
            '<textarea id="dlAiText" class="form-control" rows="8" style="width:100%;box-sizing:border-box;min-height:180px;font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.6;padding:10px 12px" readonly>加载提示词中…</textarea>' +
            '<div style="margin-top:8px;display:flex;gap:8px">' +
            '<button class="btn btn-primary btn-sm" id="dlAiCopy"><i class="fa fa-copy"></i> 复制当前提示词</button>' +
            '<a class="btn btn-default btn-sm" id="dlAiDl" href="' + esc(window.RY_API("mp/doc/download", "type=prompt&tool=workbuddy")) + '">下载当前提示词 (.md)</a>' +
            '</div></div></div>';

        api("/api/mp/admin/apidoc").then(function (r) {
            if (!r || !r.prompts) return;
            dlState.doc = r;
            var names = r.tool_names || { common: "通用提示词", workbuddy: "WorkBuddy", doubao: "豆包工作", qwen: "千问办公" };
            function drawTabs() {
                var order = ["workbuddy", "doubao", "qwen", "common"];
                $("#dlAiTabs").innerHTML = order.map(function (k) {
                    return '<button class="btn btn-sm ' + (dlState.tool === k ? "btn-primary" : "btn-default") + '" data-dltool="' + k + '">' + esc(names[k] || k) + '</button>';
                }).join("");
                $("#dlAiText").value = r.prompts[dlState.tool] || "";
                $("#dlAiDl").href = window.RY_API("mp/doc/download", "type=prompt&tool=" + encodeURIComponent(dlState.tool));
                $$("[data-dltool]").forEach(function (b) {
                    b.onclick = function () { dlState.tool = b.getAttribute("data-dltool"); drawTabs(); };
                });
            }
            drawTabs();
        }).catch(function () { $("#dlAiText").value = "提示词加载失败，可点击右上角下载完整接口接入包获取。"; });
        $("#dlAiCopy").onclick = function () { copy($("#dlAiText").value); };
    }

    /* ==================== 3. 静态 JSON（生成 + 上传 + 接口包/提示词） ==================== */
    var staticFilesCache = [];
    var staticToolState = { tool: "workbuddy", doc: null };

    function renderStaticPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-file-text-o"></i> 静态 JSON</h2>' +
            '<p>支持<b>上传 JSON 文件</b>、<b>粘贴 JSON</b> 与 <b>Excel 在线转 JSON</b>，统一通过根路径 <code>http://127.0.0.1/data/{名称}.json</code> 提供给小程序读取。</p></div>' +
            '<div class="mp-actions" style="flex-wrap:wrap;gap:8px">' +
            '<button class="btn btn-sm btn-primary" id="btnStaticOpenUpload"><i class="fa fa-upload"></i> 上传 JSON</button>' +
            '<button class="btn btn-sm btn-success" id="btnExcelToJson"><i class="fa fa-file-excel-o"></i> 上传 Excel 转 JSON</button>' +
            '<a class="btn btn-sm btn-success" id="btnStaticZip" href="' + esc(window.RY_API("mp/doc/download", "type=zip")) + '"><i class="fa fa-download"></i> 一键下载接口包</a>' +
            '<a class="btn btn-sm btn-default" id="btnStaticDoc" href="' + esc(window.RY_API("mp/doc/download", "type=md")) + '"><i class="fa fa-file-text-o"></i> 接口文档</a>' +
            '<button class="btn btn-sm btn-default" id="btnStaticPrompt"><i class="fa fa-magic"></i> AI 接入提示词</button>' +
            '</div></div>' +
            '<div id="staticPlanBanner"></div>' +
            '<div class="mp-tip">固定根路径：<code>http://127.0.0.1/data/{名称}.json</code>（无需项目子目录）。所有静态 JSON 文件均<b>原样返回文件内容</b>（数组或自定义对象，不再统一包装 <code>code</code> 字段）。已上传的 JSON 会自动进入接口文档与 AI 提示词，点击「一键下载接口包」或复制提示词即可交给 AI 接入小程序。</div>' +

            '<div class="mp-panel" id="staticUploadPanel" style="margin-top:12px;border-color:#95d6ae">' +
            '<div class="mp-panel-head"><span><i class="fa fa-cloud-upload"></i> 上传 / 粘贴 JSON 文件</span>' +
            '<label style="font-weight:normal;font-size:13px;display:flex;align-items:center;gap:6px"><input type="checkbox" id="staticOverwrite" checked> 同名文件自动覆盖更新</label></div>' +
            '<div class="mp-panel-body">' +
            '<div class="mp-drop" id="staticDrop"><i class="fa fa-file-code-o"></i>' +
            '<div style="margin-top:4px;font-size:14px;color:#2f5d46"><b>点击选择或拖拽一个 / 多个 .json 文件到此处上传</b></div>' +
            '<div class="muted" style="margin-top:4px;font-size:12px">文件名将自动转为小写字母/数字/下划线/短横线（以字母或数字开头），单个不超过 5MB；访问地址自动为 <code>http://127.0.0.1/data/{文件名}.json</code></div>' +
            '<input type="file" id="staticFileInput" accept=".json,application/json" multiple style="display:none"></div>' +
            '<div style="margin-top:8px;font-size:12px;color:#556"><i class="fa fa-lightbulb-o" style="color:#f0ad4e"></i> 手头是 Excel 表格？直接转成 JSON：<button type="button" class="btn btn-xs btn-success" id="btnExcelToJsonInline"><i class="fa fa-file-excel-o"></i> Excel 在线转 JSON</button></div>' +
            '<div id="staticUploadMsg" class="mp-field-tip" style="margin-top:6px"></div>' +
            '<div style="margin-top:12px;padding-top:12px;border-top:1px dashed #e2e8f0">' +
            '<div style="font-size:13px;font-weight:600;color:#334155;margin-bottom:8px"><i class="fa fa-keyboard-o"></i> 或直接粘贴 JSON 内容在线保存：</div>' +
            '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px">' +
            '<span style="font-size:13px;color:#555">文件名：</span><input id="staticManualName" placeholder="例如 banner_data 或 notice.json" style="height:32px;border:1px solid #d8e4dc;border-radius:4px;padding:2px 10px;width:280px">' +
            '<span style="color:#999;font-size:12px">.json</span>' +
            '<span style="flex:1"></span>' +
            '<button class="btn btn-xs btn-default" id="btnStaticFmtManual">格式化 JSON</button> ' +
            '<button class="btn btn-sm btn-primary" id="btnStaticSaveManual"><i class="fa fa-save"></i> 保存为静态 JSON</button>' +
            '</div>' +
            '<textarea id="staticManualContent" rows="6" placeholder=\'{"list":[{"id":1,"title":"示例标题","value":"内容"}]}\' style="width:100%;box-sizing:border-box;border:1px solid #d8e4dc;border-radius:4px;padding:8px 10px;font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.6"></textarea>' +
            '<div id="staticManualMsg" class="mp-field-tip"></div>' +
            '</div></div></div>' +

            '<div class="table-card" style="margin-top:12px"><div class="table-toolbar">' +
            '<b><i class="fa fa-folder-open-o"></i> 当前 /data/ 目录下的静态 JSON 文件</b>' +
            '<span class="mp-actions"><button class="btn btn-xs btn-default" id="btnRefreshStaticFiles"><i class="fa fa-refresh"></i> 刷新列表</button></span></div>' +
            '<div class="table-wrap"><table class="data-table"><thead><tr><th style="width:180px">文件名</th><th style="width:170px">来源</th>' +
            '<th style="width:85px">大小</th><th style="width:155px">更新时间</th><th>公网访问地址（http://127.0.0.1/data/...）</th>' +
            '<th class="center" style="width:270px">操作</th></tr></thead><tbody id="staticFilesBody"></tbody></table></div></div>' +

            '</div>';

        $("#btnStaticOpenUpload").onclick = function () {
            var p = $("#staticUploadPanel");
            p.scrollIntoView({ behavior: "smooth", block: "start" });
            $("#staticManualName").focus();
        };
        $("#btnStaticPrompt").onclick = openStaticPromptModal;
        $("#btnExcelToJson").onclick = openExcelToJsonModal;
        $("#btnExcelToJsonInline").onclick = openExcelToJsonModal;
        $("#btnRefreshStaticFiles").onclick = function () { loadStaticFiles(); };
        $("#btnStaticSaveManual").onclick = function () {
            var name = $("#staticManualName").value.trim();
            var content = $("#staticManualContent").value;
            saveManualJson(name, content, $("#staticOverwrite").checked, false);
        };
        $("#btnStaticFmtManual").onclick = function () {
            var raw = $("#staticManualContent").value;
            try {
                var prettyText = JSON.stringify(JSON.parse(raw), null, 2);
                $("#staticManualContent").value = prettyText;
                $("#staticManualMsg").textContent = "JSON 格式校验通过，已格式化。";
            } catch (e) {
                $("#staticManualMsg").innerHTML = '<span style="color:#dc2626">JSON 格式错误：' + esc(e.message) + '</span>';
            }
        };
        var fileInput = $("#staticFileInput"), drop = $("#staticDrop");
        drop.onclick = function () { fileInput.click(); };
        drop.ondragover = function (e) { e.preventDefault(); drop.classList.add("over"); };
        drop.ondragleave = function () { drop.classList.remove("over"); };
        drop.ondrop = function (e) {
            e.preventDefault(); drop.classList.remove("over");
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) uploadStaticFiles(e.dataTransfer.files);
        };
        fileInput.onchange = function () {
            if (fileInput.files && fileInput.files.length) uploadStaticFiles(fileInput.files);
            fileInput.value = "";
        };
        loadStaticFiles();
    }

    function saveStaticJsonReq(name, content, overwrite) {
        return api("/api/mp/static/upload", "POST", { name: name, content: content, overwrite: !!overwrite }).then(function (res) {
            return res;
        });
    }

    function saveManualJson(name, content, overwrite, isRetry) {
        var msgEl = $("#staticManualMsg");
        if (!name) { msgEl.innerHTML = '<span style="color:#dc2626">请先填写文件名（如 banner_data）</span>'; return; }
        if (!content || !content.trim()) { msgEl.innerHTML = '<span style="color:#dc2626">JSON 内容不能为空</span>'; return; }
        try {
            var parsed = JSON.parse(content);
            if (!parsed || (typeof parsed !== "object" && !Array.isArray(parsed))) throw new Error("根节点需为对象 {} 或数组 []");
        } catch (e) {
            msgEl.innerHTML = '<span style="color:#dc2626">JSON 格式不合法：' + esc(e.message) + '</span>';
            return;
        }
        msgEl.textContent = "正在保存…";
        saveStaticJsonReq(name, content, overwrite).then(function (res) {
            if (res.success) {
                msgEl.innerHTML = '<span style="color:#16a34a">✔ ' + esc(res.msg) + '</span> <a href="' + esc(res.url) + '" target="_blank">打开链接</a>';
                toast("静态 JSON 已保存");
                loadStaticFiles();
            } else if (!isRetry && /已存在/.test(res.msg || "")) {
                if (confirm((res.msg || "同名文件已存在") + "\n\n点击「确定」覆盖原文件，点击「取消」放弃本次保存。")) {
                    saveManualJson(name, content, true, true);
                } else {
                    msgEl.textContent = "已取消覆盖保存。";
                }
            } else {
                msgEl.innerHTML = '<span style="color:#dc2626">' + esc(res.msg || "保存失败") + '</span>';
            }
        });
    }

    function uploadStaticFiles(fileList) {
        var files = Array.prototype.slice.call(fileList);
        var overwrite = $("#staticOverwrite").checked;
        var msgEl = $("#staticUploadMsg");
        var logs = [], done = 0, okCount = 0;
        msgEl.textContent = "正在读取并上传 " + files.length + " 个文件…";

        function uploadOne(f, allowRetry) {
            return new Promise(function (resolve) {
                if (f.size > 5 * 1024 * 1024) {
                    logs.push('<div style="color:#dc2626">✘ ' + esc(f.name) + '：文件超过 5MB，已跳过</div>');
                    return resolve();
                }
                var reader = new FileReader();
                reader.onerror = function () { logs.push('<div style="color:#dc2626">✘ ' + esc(f.name) + '：读取文件失败</div>'); resolve(); };
                reader.onload = function () {
                    var text = String(reader.result || "");
                    // 去掉 UTF-8 BOM
                    if (text.charCodeAt(0) === 0xFEFF) text = text.slice(1);
                    try { JSON.parse(text); } catch (e) {
                        logs.push('<div style="color:#dc2626">✘ ' + esc(f.name) + '：不是合法 JSON（' + esc(e.message) + '）</div>');
                        return resolve();
                    }
                    saveStaticJsonReq(f.name, text, overwrite).then(function (res) {
                        if (res.success) {
                            okCount++;
                            logs.push('<div style="color:#16a34a">✔ ' + esc(f.name) + ' → <a href="' + esc(res.url) + '" target="_blank">' + esc(res.url) + '</a></div>');
                            resolve();
                        } else if (!allowRetry && /已存在/.test(res.msg || "")) {
                            // 未勾选自动覆盖时逐个询问
                            if (confirm(res.msg + "\n\n确定覆盖已有文件 " + f.name + " 吗？")) {
                                uploadOne(f, true).then(resolve);
                            } else {
                                logs.push('<div class="muted">– 已跳过覆盖 ' + esc(f.name) + '</div>');
                                resolve();
                            }
                        } else {
                            logs.push('<div style="color:#dc2626">✘ ' + esc(f.name) + '：' + esc(res.msg || "上传失败") + '</div>');
                            resolve();
                        }
                    });
                };
                reader.readAsText(f, "utf-8");
            });
        }

        var chain = Promise.resolve();
        files.forEach(function (f) {
            chain = chain.then(function () { return uploadOne(f, false); }).then(function () {
                done++;
                msgEl.innerHTML = '上传进度 ' + done + '/' + files.length + '（成功 ' + okCount + '）<div style="margin-top:6px;line-height:1.7">' + logs.join("") + '</div>';
            });
        });
        chain.then(function () {
            toast("JSON 上传完成：成功 " + okCount + " / 共 " + files.length + " 个", okCount ? "success" : "warning");
            loadStaticFiles();
        });
    }

    function loadStaticFiles() {
        api("/api/mp/admin/static/files", "GET").then(function (res) {
            if (!res.success) return;
            staticFilesCache = res.rows || [];
            $("#staticPlanBanner").innerHTML = planBannerHtml(res.my_plan);
            var html = staticFilesCache.map(function (f) {
                var src = '<span class="badge badge-success">静态 JSON</span>';
                return '<tr><td><code><b>' + esc(f.name) + '</b></code></td>' +
                    '<td>' + src + '</td><td>' + esc(f.size_text) + '</td><td class="muted" style="font-size:12px">' + esc(f.update_time) + '</td>' +
                    '<td><a href="' + esc(f.url) + '" target="_blank" style="word-break:break-all">' + esc(f.url) + '</a></td>' +
                    '<td class="center" style="white-space:nowrap">' +
                    '<button class="btn btn-primary btn-xs" data-sj-edit="' + esc(f.name) + '">预览/编辑</button> ' +
                    '<a class="btn btn-default btn-xs" href="' + esc(window.RY_API("mp/static/download", "name=" + encodeURIComponent(f.name))) + '">下载</a> ' +
                    '<button class="btn btn-success btn-xs" data-sj-copy="' + esc(f.url) + '">复制链接</button> ' +
                    (f.kind === "upload" ? '<button class="btn btn-danger btn-xs" data-sj-del="' + esc(f.name) + '">删除</button>' : '') +
                    '</td></tr>';
            }).join("");
            $("#staticFilesBody").innerHTML = html || '<tr><td colspan="6" class="empty-row">暂无静态 JSON 文件，可从上方上传或点击下方接口生成</td></tr>';
            $$("[data-sj-copy]").forEach(function (b) { b.onclick = function () { copy(b.getAttribute("data-sj-copy")); }; });
            $$("[data-sj-edit]").forEach(function (b) {
                b.onclick = function () {
                    var name = b.getAttribute("data-sj-edit");
                    var item = staticFilesCache.filter(function (x) { return x.name === name; })[0];
                    openStaticJsonEditor(name, item ? item.kind === "upload" : false);
                };
            });
            $$("[data-sj-del]").forEach(function (b) {
                b.onclick = function () {
                    var name = b.getAttribute("data-sj-del");
                    if (!confirm("确定删除静态文件 " + name + " 吗？删除后公网该 JSON 地址将无法访问（同名接口可重新生成）。")) return;
                    api("/api/mp/static/delete_file", "POST", { name: name }).then(function (res) {
                        if (res.success) { toast(res.msg); loadStaticFiles(); }
                        else toast(res.msg || "删除失败", "error");
                    });
                };
            });
        });
    }

    function openStaticJsonEditor(name, canEdit) {
        api("/api/mp/admin/static/content?name=" + encodeURIComponent(name), "GET").then(function (res) {
            if (!res.success) return toast(res.msg || "读取失败", "error");
            var content = res.content || "";
            try { content = JSON.stringify(JSON.parse(content), null, 2); } catch (e) {}
            var body = '<div class="mp-tip">文件名：<code>' + esc(res.name || name) + '</code>' +
                (canEdit ? ' · 可直接修改下方 JSON 内容后点击「保存修改」，公网链接立即更新。' : ' · 该文件由接口构建生成，如需修改内容请编辑接口数据后重新生成。') + '</div>' +
                '<textarea id="sjEditArea" rows="16" style="width:100%;box-sizing:border-box;font-family:Consolas,Menlo,monospace;font-size:12px;padding:10px;border:1px solid #d8e4dc;border-radius:4px;' +
                (canEdit ? '' : 'background:#f8fafc;') + '" ' + (canEdit ? '' : 'readonly') + '>' + esc(content) + '</textarea>' +
                '<div id="sjEditErr" style="color:#dc2626;font-size:12px;margin-top:6px"></div>';
            var foot = '<button class="btn btn-default" data-close="1">关闭</button>' +
                '<button class="btn btn-default" id="btnSjCopyFull">复制全部内容</button>' +
                (canEdit ? '<button class="btn btn-primary" id="btnSjSaveEdit">保存修改</button>' : '');
            var root = showModal("查看静态 JSON · " + name, body, foot, "modal-lg");
            $("#btnSjCopyFull", root).onclick = function () { copy($("#sjEditArea", root).value); };
            if (canEdit) {
                $("#btnSjSaveEdit", root).onclick = function () {
                    var val = $("#sjEditArea", root).value;
                    try { JSON.parse(val); } catch (e) { $("#sjEditErr", root).textContent = "JSON 格式错误：" + e.message; return; }
                    saveStaticJsonReq(name, val, true).then(function (r2) {
                        if (r2.success) { closeModal(); toast(r2.msg); loadStaticFiles(); }
                        else $("#sjEditErr", root).textContent = r2.msg || "保存失败";
                    });
                };
            }
        });
    }

    /* ---------- Excel 在线转 JSON ---------- */
    var ejState = { matrix: null, fileName: "", busy: false };

    function suggestJsonKey(fileName) {
        var base = String(fileName || "").replace(/\.[^.]+$/, "").toLowerCase();
        var key = base.replace(/[^a-z0-9_-]+/g, "_").replace(/^[_-]+/, "").slice(0, 60);
        if (!key || !/^[a-z0-9]/.test(key)) {
            var d = new Date();
            function p2(n) { return (n < 10 ? "0" : "") + n; }
            key = "excel_" + p2(d.getMonth() + 1) + p2(d.getDate()) + "_" + p2(d.getHours()) + p2(d.getMinutes());
        }
        return key;
    }

    function ejColHeaders(m, hasHeader) {
        var n = m && m.length ? m[0].length : 0;
        var raw = (hasHeader && m[0]) ? m[0] : [];
        var heads = [], used = {};
        for (var i = 0; i < n; i++) {
            var h = String(raw[i] || "").replace(/^\s+|\s+$/g, "") || ("col_" + (i + 1));
            var orig = h, k = 2;
            while (used[h]) { h = orig + "_" + k; k++; }
            used[h] = true;
            heads.push(h);
        }
        return heads;
    }

    function ejConvertValue(v, toNum) {
        if (!toNum) return v;
        var t = String(v == null ? "" : v).trim();
        if (t === "") return v;
        // 排除前导零编号（如 0123、007）和长号码（手机号/身份证）避免误转
        if (!/^-?(0|[1-9]\d*)(\.\d+)?$/.test(t)) return v;
        var num = Number(t);
        return isFinite(num) ? num : v;
    }

    function openExcelToJsonModal() {
        var body =
            '<div class="mp-tip" style="margin-bottom:10px">把 Excel 表格（首行一般为字段名）一键转换为标准 JSON。支持 <b>.xlsx / .csv / .tsv</b>，文件在服务器内存中解析预览，<b>只在内存中解析预览、不写入数据库</b>。转换后既可<b>保存为线上静态 JSON</b>（生成 <code>http://127.0.0.1/data/...</code> 链接），也可<b>下载 JSON 到本地</b>。</div>' +
            '<div class="mp-drop" id="ejDrop" style="padding:18px 10px"><i class="fa fa-file-excel-o" style="font-size:28px;color:#16a34a"></i>' +
            '<div style="margin-top:6px;font-size:14px;color:#2f5d46"><b>点击选择或拖拽 Excel 文件到此处</b>（支持 .xlsx / .csv / .tsv，≤5MB）</div>' +
            '<div class="muted" style="margin-top:4px;font-size:12px">旧版 .xls 文件请先在 Excel / WPS 中「另存为 .xlsx」后上传</div>' +
            '<input type="file" id="ejFileInput" accept=".xlsx,.csv,.tsv" style="display:none"></div>' +
            '<div id="ejFileInfo" class="mp-field-tip" style="margin:6px 0">尚未选择文件</div>' +
            '<div id="ejConfigWrap" style="display:none;margin-top:8px">' +
            '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px 14px;padding:12px;background:#f8fbf9;border:1px solid #dcebe2;border-radius:6px">' +
            '<div><label style="display:block;font-size:12px;color:#444;margin-bottom:4px">保存文件名（仅限小写字母/数字/_/-）</label>' +
            '<div style="display:flex;align-items:center;gap:4px"><input id="ejName" style="flex:1;height:30px;border:1px solid #cfdcd4;border-radius:4px;padding:2px 8px"><span class="muted">.json</span></div></div>' +
            '<div><label style="display:block;font-size:12px;color:#444;margin-bottom:4px">JSON 结构格式</label>' +
            '<select id="ejMode" style="width:100%;height:32px;border:1px solid #cfdcd4;border-radius:4px">' +
            '<option value="rows">对象数组 [{字段:值,...}]（每行一条数据）</option>' +
            '<option value="kv">键值字典 {键:值,...}（适合做参数配置）</option>' +
            '</select></div>' +
            '<div style="grid-column:1 / -1;display:flex;gap:18px;align-items:center;flex-wrap:wrap;font-size:12px;color:#333">' +
            '<label><input type="checkbox" id="ejHeader" checked> 首行为表头字段名</label>' +
            '<label title="开启后纯数字单元格会转为 JSON 数值类型"><input type="checkbox" id="ejNum"> 数字字符串转数值类型</label>' +
            '<label style="color:#666">同名文件已存在时直接覆盖 <input type="checkbox" id="ejOverwrite" checked></label>' +
            '</div>' +
            '<div id="ejWrapRow" style="grid-column:1 / -1;display:flex;align-items:center;gap:8px;font-size:12px">' +
            '<span style="color:#444">外层包装键名（选填）：</span><input id="ejWrapKey" placeholder="留空则输出纯数组 [...]；填 list 则输出 {list:[...], total:N}" style="flex:1;height:30px;border:1px solid #cfdcd4;border-radius:4px;padding:2px 8px">' +
            '</div>' +
            '<div id="ejKvRow" style="grid-column:1 / -1;display:none;align-items:center;gap:14px;font-size:12px;flex-wrap:wrap">' +
            '<span>键名（Key）取列：<select id="ejKeyCol" style="height:28px"></select></span>' +
            '<span>值（Value）取列：<select id="ejValCol" style="height:28px"></select></span>' +
            '<span class="muted">（同名键后面的值会覆盖前面的值）</span>' +
            '</div>' +
            '</div>' +
            '<div style="margin-top:10px;font-size:12px;font-weight:600;color:#334155">原表数据预览（最多显示前 6 行、前 12 列）</div>' +
            '<div id="ejTablePreview" style="margin-top:4px;overflow:auto;max-height:210px;border:1px solid #e2e8f0;border-radius:4px"></div>' +
            '<div style="margin-top:10px;display:flex;align-items:center;justify-content:space-between;font-size:12px">' +
            '<b style="color:#334155">生成后的 JSON（可直接微调编辑）</b><span id="ejStatText" class="muted"></span></div>' +
            '<textarea id="ejJsonOut" rows="10" style="margin-top:4px;width:100%;box-sizing:border-box;font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.55;padding:8px;border:1px solid #cfdcd4;border-radius:4px"></textarea>' +
            '</div>' +
            '<div id="ejSavedBanner" style="margin-top:10px"></div>' +
            '<div id="ejErr" style="color:#dc2626;font-size:12px;margin-top:6px"></div>';

        var foot = '<button class="btn btn-default" data-close="1">关闭</button>' +
            '<button class="btn btn-primary" id="btnEjDownloadLocal" disabled><i class="fa fa-download"></i> 下载 JSON 到本地</button> ' +
            '<button class="btn btn-success" id="btnEjSaveOnline" disabled><i class="fa fa-cloud-upload"></i> 保存为线上静态 JSON</button>';
        var root = showModal("上传 Excel 在线转 JSON", body, foot, "modal-lg");
        $("#ejDrop", root).onclick = function () { $("#ejFileInput", root).click(); };
        $("#ejFileInput", root).onchange = function () {
            if (this.files && this.files[0]) handleExcelFile(this.files[0], root);
            this.value = "";
        };
        var drop = $("#ejDrop", root);
        drop.ondragover = function (e) { e.preventDefault(); drop.classList.add("over"); };
        drop.ondragleave = function () { drop.classList.remove("over"); };
        drop.ondrop = function (e) {
            e.preventDefault(); drop.classList.remove("over");
            if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0]) handleExcelFile(e.dataTransfer.files[0], root);
        };
        ["ejMode", "ejHeader", "ejNum", "ejKeyCol", "ejValCol"].forEach(function (id) {
            $("#" + id, root).onchange = function () { refreshEjOutput(root); };
        });
        ["ejWrapKey"].forEach(function (id) { $("#" + id, root).oninput = function () { refreshEjOutput(root); }; });
        $("#btnEjDownloadLocal", root).onclick = function () { downloadEjLocal(root); };
        $("#btnEjSaveOnline", root).onclick = function () { saveEjOnline(root, false); };
    }

    function handleExcelFile(file, root) {
        var errEl = $("#ejErr", root);
        errEl.textContent = "";
        $("#ejSavedBanner", root).innerHTML = "";
        var ext = (file.name.split(".").pop() || "").toLowerCase();
        if (["xlsx", "csv", "tsv"].indexOf(ext) < 0) {
            errEl.textContent = ext === "xls" ? "旧版 .xls 请先另存为 .xlsx 再上传" : "仅支持 .xlsx、.csv、.tsv 文件";
            return;
        }
        if (file.size > 5 * 1024 * 1024) { errEl.textContent = "文件超过 5MB，请精简数据后重试"; return; }
        $("#ejFileInfo", root).textContent = "正在解析文件：" + file.name + "（" + (file.size / 1024).toFixed(1) + " KB）…";
        var reader = new FileReader();
        reader.onerror = function () { errEl.textContent = "读取本地文件失败"; };
        reader.onload = function () {
            var dataUrl = String(reader.result || "");
            var b64 = dataUrl.indexOf(",") >= 0 ? dataUrl.slice(dataUrl.indexOf(",") + 1) : dataUrl;
            api("/api/mp/static/excel_parse", "POST", { filename: file.name, file_base64: b64 }).then(function (res) {
                if (!res.success || !res.matrix || !res.matrix.length) {
                    $("#ejFileInfo", root).textContent = "解析失败";
                    errEl.textContent = res.msg || "文件解析失败，请检查表格内容";
                    return;
                }
                ejState.matrix = res.matrix;
                ejState.fileName = file.name;
                $("#ejName", root).value = suggestJsonKey(file.name);
                $("#ejFileInfo", root).innerHTML = '<span style="color:#16a34a">✔ 解析成功：</span><b>' + esc(file.name) +
                    '</b> · 共 ' + res.rows_count + ' 行 × ' + res.cols_count + ' 列' +
                    (res.truncated ? ' <span style="color:#d97706">（行数过多已截取前 20000 行）</span>' : '');
                // 生成键/值列下拉选项
                var optHtml = "";
                for (var i = 0; i < res.cols_count; i++) {
                    var label = "第" + (i + 1) + "列" + (res.matrix[0][i] ? "（" + res.matrix[0][i] + "）" : "");
                    optHtml += '<option value="' + i + '">' + esc(label) + '</option>';
                }
                $("#ejKeyCol", root).innerHTML = optHtml;
                $("#ejValCol", root).innerHTML = optHtml;
                $("#ejValCol", root).value = String(res.cols_count > 1 ? 1 : 0);
                $("#ejConfigWrap", root).style.display = "block";
                $("#btnEjDownloadLocal", root).disabled = false;
                $("#btnEjSaveOnline", root).disabled = false;
                refreshEjOutput(root);
            });
        };
        reader.readAsDataURL(file);
    }

    function refreshEjOutput(root) {
        var m = ejState.matrix;
        if (!m || !m.length) return;
        var hasHeader = $("#ejHeader", root).checked;
        var toNum = $("#ejNum", root).checked;
        var mode = $("#ejMode", root).value;
        var heads = ejColHeaders(m, hasHeader);
        var startRow = hasHeader ? 1 : 0;
        var ncols = m[0].length;
        var out;
        if (mode === "kv") {
            var ki = parseInt($("#ejKeyCol", root).value, 10) || 0;
            var vi = parseInt($("#ejValCol", root).value, 10) || 0;
            out = {};
            for (var r = startRow; r < m.length; r++) {
                var k = String(m[r][ki] == null ? "" : m[r][ki]).trim();
                if (!k) continue;
                out[k] = ejConvertValue(m[r][vi], toNum);
            }
        } else {
            var arr = [];
            for (var r2 = startRow; r2 < m.length; r2++) {
                var obj = {};
                var hasVal = false;
                for (var c = 0; c < ncols; c++) {
                    var cellVal = ejConvertValue(m[r2][c], toNum);
                    obj[heads[c]] = cellVal;
                    if (String(m[r2][c] == null ? "" : m[r2][c]).trim() !== "") hasVal = true;
                }
                if (hasVal) arr.push(obj);
            }
            var wrapKey = ($("#ejWrapKey", root).value || "").trim();
            if (wrapKey) {
                var wrapped = {};
                wrapped[wrapKey] = arr;
                wrapped.total = arr.length;
                out = wrapped;
            } else {
                out = arr;
            }
        }
        $("#ejWrapRow", root).style.display = mode === "rows" ? "flex" : "none";
        $("#ejKvRow", root).style.display = mode === "kv" ? "flex" : "none";

        // 原表预览
        var maxCols = Math.min(12, ncols);
        var tHtml = '<table class="data-table" style="font-size:12px;margin:0"><thead><tr>' +
            (hasHeader ? m[0] : heads).slice(0, maxCols).map(function (h) { return '<th style="white-space:nowrap">' + esc(h) + '</th>'; }).join("") + '</tr></thead><tbody>';
        var bodyRows = m.slice(hasHeader ? 1 : 0, (hasHeader ? 1 : 0) + 6);
        tHtml += bodyRows.map(function (row) {
            var cells = [];
            for (var c2 = 0; c2 < maxCols; c2++) cells.push('<td style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' + esc(row[c2] || "") + '">' + esc(row[c2] || "") + '</td>');
            return '<tr>' + cells.join("") + '</tr>';
        }).join("");
        tHtml += '</tbody></table>';
        $("#ejTablePreview", root).innerHTML = tHtml;

        var text = JSON.stringify(out, null, 2);
        $("#ejJsonOut", root).value = text;
        var sizeKb = (new Blob([text]).size / 1024).toFixed(1);
        $("#ejStatText", root).textContent = "生成条目：" + (Array.isArray(out) ? out.length : Object.keys(out).length) + " · 大小约 " + sizeKb + " KB（超过 5MB 无法上传保存）";
    }

    function downloadEjLocal(root) {
        var text = $("#ejJsonOut", root).value;
        try { JSON.parse(text); } catch (e) { $("#ejErr", root).textContent = "JSON 格式有误：" + e.message; return; }
        var key = suggestJsonKey(($("#ejName", root).value || "data").replace(/\.json$/i, ""));
        var blob = new Blob([text], { type: "application/json;charset=utf-8" });
        var url = URL.createObjectURL(blob);
        var a = document.createElement("a");
        a.href = url; a.download = key + ".json";
        document.body.appendChild(a); a.click(); document.body.removeChild(a);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1500);
        toast("已下载 " + key + ".json 到本地");
    }

    function saveEjOnline(root, isRetry) {
        var errEl = $("#ejErr", root);
        errEl.textContent = "";
        var name = ($("#ejName", root).value || "").trim().toLowerCase();
        var content = $("#ejJsonOut", root).value;
        if (!/^[a-z0-9][a-z0-9_-]{0,63}$/.test(name.replace(/\.json$/i, ""))) {
            errEl.textContent = "文件名只能由字母或数字开头，包含字母、数字、_、-（最长 64 位），例如 banner_list";
            return;
        }
        try {
            var parsed = JSON.parse(content);
            if (!parsed || (typeof parsed !== "object" && !Array.isArray(parsed))) throw new Error("根节点须为对象 {} 或数组 []");
        } catch (e) {
            errEl.textContent = "JSON 格式不合法：" + e.message;
            return;
        }
        var overwrite = $("#ejOverwrite", root).checked || isRetry;
        var btn = $("#btnEjSaveOnline", root);
        btn.disabled = true;
        saveStaticJsonReq(name, content, overwrite).then(function (res) {
            btn.disabled = false;
            if (res.success) {
                toast("Excel 已转换并保存为静态 JSON");
                $("#ejSavedBanner", root).innerHTML = '<div class="mp-tip" style="background:#f0fdf4;border-color:#86efac;color:#166534;margin:0">' +
                    '<i class="fa fa-check-circle"></i> 已上线，可直接访问：<a href="' + esc(res.url) + '" target="_blank"><b>' + esc(res.url) + '</b></a> ' +
                    '<button type="button" class="btn btn-xs btn-success" id="btnEjCopySaved">复制链接</button>' +
                    ' <button type="button" class="btn btn-xs btn-default" id="btnEjOpenSaved">新窗口打开</button></div>';
                $("#btnEjCopySaved", root).onclick = function () { copy(res.url); };
                $("#btnEjOpenSaved", root).onclick = function () { window.open(res.url, "_blank"); };
                loadStaticFiles();
            } else if (!isRetry && /已存在/.test(res.msg || "")) {
                if (confirm(res.msg + "\n\n点击「确定」覆盖更新线上文件。")) {
                    saveEjOnline(root, true);
                }
            } else {
                errEl.textContent = res.msg || "保存失败";
            }
        });
    }

    function openStaticPromptModal() {
        var loadP = api("/api/mp/admin/apidoc");
        loadP.then(function (res) {
            var d = (res && res.prompts) ? res : ((res && res.data && res.data.prompts) ? res.data : null);
            if (!d || !d.prompts) return toast("提示词加载失败，请稍后重试", "error");
            staticToolState.doc = d;
            var names = d.tool_names || { common: "通用提示词", workbuddy: "WorkBuddy 专用", doubao: "豆包工作 专用", qwen: "千问办公 专用" };
            var order = ["workbuddy", "doubao", "qwen", "common"];
            function renderInner() {
                var tool = staticToolState.tool;
                var body = '<div class="mp-tip">提示词已自动包含当前全部接口、<b>刚上传的静态 JSON 文件地址</b>以及完整 <code>api.js</code> 源码。选择工具后直接一键复制给 AI，或连同「一键下载接口包」的 ZIP 一起交给 AI。</div>' +
                    '<div class="mp-tabs" style="margin-bottom:10px">' + order.map(function (k) {
                        return '<div class="mp-tab ' + (tool === k ? "active" : "") + '" data-sjtool="' + k + '">' + esc(names[k] || k) + '</div>';
                    }).join("") + '</div>' +
                    '<textarea id="sjPromptText" style="width:100%;height:380px;box-sizing:border-box;font-family:Consolas,Menlo,monospace;font-size:12px;line-height:1.6;padding:10px;border:1px solid #d8e4dc;border-radius:4px"></textarea>';
                var foot = '<button class="btn btn-default" data-close="1">关闭</button>' +
                    '<a class="btn btn-success" href="' + esc(window.RY_API("mp/doc/download", "type=zip")) + '">下载接口包 ZIP</a>' +
                    '<button class="btn btn-default" id="btnSjDlPrompt">下载提示词 (.md)</button>' +
                    '<button class="btn btn-primary" id="btnSjCopyPrompt">一键复制提示词</button>';
                var root = showModal("AI 接入提示词（含静态 JSON 与接口说明）", body, foot, "modal-lg");
                $("#sjPromptText", root).value = d.prompts[tool] || "";
                $$("[data-sjtool]", root).forEach(function (t) {
                    t.onclick = function () {
                        d.prompts[staticToolState.tool] = $("#sjPromptText", root).value;
                        staticToolState.tool = t.getAttribute("data-sjtool");
                        renderInner();
                    };
                });
                $("#btnSjCopyPrompt", root).onclick = function () { copy($("#sjPromptText", root).value); };
                $("#btnSjDlPrompt", root).onclick = function () {
                    window.RY_SG_GUARD_CHECK(window.RY_API("mp/doc/download", "type=prompt&tool=" + encodeURIComponent(staticToolState.tool)));
                };
            }
            renderInner();
        });
    }

    /* ==================== 4. 图片素材 ==================== */
    var imgState = { group: "all" };
    function renderImagesPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-picture-o"></i> 图片素材</h2>' +
            '<p>扁平哈希文件名防冲突，直接通过 <code>http://127.0.0.1/uploads/xxx.jpg</code> 访问，无需项目子路径。</p></div>' +
            '<div class="mp-actions"><a class="btn btn-sm" id="btnPickImg"><i class="fa fa-upload"></i> 选择图片上传</a></div></div>' +
            '<div id="mpImgPlanBanner"></div><div class="mp-tip">存储目录：<code>uploads/</code>（128 位随机哈希文件名），单张不超过 10MB，支持 jpg / png / gif / webp。小程序使用前请把 <b>http://127.0.0.1</b> 加入 <b>downloadFile 合法域名</b>。</div>' +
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
        var list = Array.prototype.slice.call(files), i = 0, okCount = 0, errs = [];
        function next() {
            if (i >= list.length) {
                msg.textContent = "成功落库 " + okCount + " 张" + (errs.length ? "；失败：" + errs.join("；") : "");
                toast("上传完成：" + okCount + " 张已写入数据库" + (errs.length ? "，失败 " + errs.length + " 张" : ""), okCount ? "success" : "error");
                loadImages();
                return;
            }
            var f = list[i];
            msg.textContent = "正在上传并落库 " + (i + 1) + "/" + list.length + "：" + f.name;
            var form = new FormData();
            form.append("file", f); form.append("group", group);
            upload("mp/upload", form).then(function (r) {
                if (r && r.success && r.row && r.row.id) okCount++;
                else errs.push(f.name + "(" + ((r && r.msg) || "未返回入库记录") + ")");
            }).catch(function (e) {
                errs.push(f.name + "(" + (e && e.message ? e.message : "网络错误") + ")");
            }).then(function () { i++; next(); });
        }
        next();
    }

    function loadImages() {
        api("/api/mp/admin/images").then(function (res) {
            var rows = res.rows || [];
            if ($("#mpImgPlanBanner")) $("#mpImgPlanBanner").innerHTML = planBannerHtml(res.my_plan);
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
                return '<div class="mp-img-card"><div class="thumb"><img src="' + esc(r.preview_url || localImgSrc(r)) + '" alt="' + esc(r.name) + '" loading="lazy"></div>' +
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
            '　｜　<b>公开接口：</b><code>http://127.0.0.1/api/guide</code>（无需登录，统一 JSON）</div>' +
            '<div class="mp-guide-wrap">' +
            '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-folder-o"></i>教程分类</span></div>' +
            '<div class="mp-panel-body" id="guideCats"></div></div>' +
            '<div id="guideList"></div></div></div>';
        $("#btnNewGuide").onclick = function () { openGuideForm(null); };
        $("#btnGuideApi").onclick = function () { copy("http://127.0.0.1/api/guide"); };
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
                b.onclick = function () { copy("http://127.0.0.1/api/guide?id=" + b.getAttribute("data-guide-url")); };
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


    /* ==================== 6. 账号套餐与到期管理（超管专属） ==================== */
    function renderPlanPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-calendar-check-o"></i> 账号套餐与到期</h2>' +
            '<p>共用同一个后端和 SQLite 数据库，不拆库、不做子路径多库分发；通过一张 <code>mp_account_plan</code> 表控制后台账号额度与有效期。</p></div>' +
            '<div class="mp-actions"><a class="btn btn-sm" id="btnNewPlan"><i class="fa fa-plus"></i> 新增账号套餐</a>' +
            '<a class="btn btn-sm" id="btnRefreshPlan"><i class="fa fa-refresh"></i> 刷新</a></div></div>' +
            '<div class="mp-tip">规则说明：<b>额度填 0 表示不限</b>；到期时间留空表示长期有效；填 <code>*</code> 作为未单独配置账号的默认套餐；超级管理员（admin）不受限制。' +
            '<br><b>到期/停用后的效果：</b>禁止该账号在后台上传图片、编辑静态 JSON、回复反馈、编辑教程等写入操作，但仍可登录查看和下载接口文档与接入包，且<b>已上线小程序的公开读取接口不受影响</b>。立即续期可自动恢复启用。</div>' +
            '<div class="mp-panel"><div class="mp-panel-head"><span><i class="fa fa-table"></i>套餐列表</span><span class="muted" id="planCount">0 条</span></div>' +
            '<div class="table-wrap"><table class="data-table"><thead><tr>' +
            '<th>登录账号</th><th>套餐名称</th><th>额度（图片）</th><th>当前用量（图片）</th><th>到期时间</th><th>状态</th><th class="center" style="width:220px">操作</th>' +
            '</tr></thead><tbody id="planBody"><tr><td colspan="7" class="empty-row">加载中…</td></tr></tbody></table></div></div></div>';
        $("#btnNewPlan").onclick = function () { openPlanForm(null); };
        $("#btnRefreshPlan").onclick = loadPlans;
        loadPlans();
    }
    var planCache = { rows: [], accounts: [] };
    function loadPlans() {
        return api("/api/mp/admin/plans").then(function (res) {
            if (!res.success && !res.rows) {
                $("#planBody").innerHTML = '<tr><td colspan="7" class="empty-row">' + esc(res.msg || "仅超级管理员可管理账号套餐") + '</td></tr>';
                return;
            }
            planCache = res;
            var rows = res.rows || [];
            $("#planCount").textContent = rows.length + " 条";
            $("#planBody").innerHTML = rows.map(function (p) {
                var stBadge = String(p.status) !== "1" ? '<span class="badge badge-default">已停用</span>' :
                    (p.expired ? '<span class="badge badge-danger">已到期</span>' : '<span class="badge badge-success">正常</span>');
                var exp = p.expire_time ? esc(p.expire_time) + (p.days_left !== null && p.days_left !== undefined ? '<br><small class="muted">剩余 ' + p.days_left + ' 天</small>' : "") : '<span class="muted">长期有效</span>';
                var nameCell = '<b>' + esc(p.username) + '</b>' + (p.username === "*" ? ' <span class="badge badge-primary">默认套餐</span>' : '');
                return '<tr><td>' + nameCell + '</td><td>' + esc(p.plan_name) + '</td>' +
                    '<td>' + esc(p.max_images) + ' 张 <small class="muted">（0 不限）</small></td>' +
                    '<td>' + (p.used_images || 0) + ' 张</td><td>' + exp + '</td><td>' + stBadge + '</td>' +
                    '<td class="center"><a class="btn btn-primary btn-xs" data-pl-edit="' + p.id + '">编辑</a> ' +
                    '<a class="btn btn-success btn-xs" data-pl-renew="' + p.id + '">续期</a> ' +
                    '<a class="btn btn-danger btn-xs" data-pl-del="' + p.id + '">删除</a></td></tr>';
            }).join("") || '<tr><td colspan="7" class="empty-row">尚未配置任何套餐；普通账号默认不限额（也可新建 * 默认套餐统一约束）</td></tr>';
            $$("[data-pl-edit]").forEach(function (b) {
                b.onclick = function () {
                    var r = (planCache.rows || []).find(function (x) { return String(x.id) === b.getAttribute("data-pl-edit"); });
                    openPlanForm(r);
                };
            });
            $$("[data-pl-renew]").forEach(function (b) {
                b.onclick = function () {
                    var r = (planCache.rows || []).find(function (x) { return String(x.id) === b.getAttribute("data-pl-renew"); });
                    if (r) openRenewForm(r);
                };
            });
            $$("[data-pl-del]").forEach(function (b) {
                b.onclick = function () {
                    if (!confirm("确认删除该套餐配置？删除后该账号将回退到 * 默认套餐或不限额。")) return;
                    api("/api/mp/plan/delete", "POST", { ids: [b.getAttribute("data-pl-del")] }).then(function (r) {
                        toast(r.msg, r.success ? "success" : "error"); loadPlans();
                    });
                };
            });
        });
    }
    function openPlanForm(r) {
        var isEdit = !!r;
        var accs = planCache.accounts || [];
        var curUser = isEdit ? r.username : "";
        var optsHtml = "";
        accs.forEach(function (a) {
            optsHtml += '<option value="' + esc(a.username) + '"' + (curUser === a.username ? " selected" : "") + '>' + esc(a.username) + (a.realname ? '（' + esc(a.realname) + '）' : '') + '</option>';
        });
        var expVal = isEdit && r.expire_time ? r.expire_time.replace(" ", "T").slice(0, 16) : "";
        var body = '<div class="mp-tip">账号可输入已有登录账号（下方提供候选），或输入 <b>*</b> 作为默认套餐（未单独配置套餐的普通账号自动套用 *）。</div>' +
            '<div class="form-grid">' +
            '<div class="form-field"><label>登录账号（或 *）<span class="req">*</span></label><input name="username" list="planAccList" value="' + esc(curUser) + '" placeholder="如 ceshi，或 * 表示默认套餐"><datalist id="planAccList">' + optsHtml + '</datalist></div>' +
            '<div class="form-field"><label>套餐名称<span class="req">*</span></label><input name="plan_name" value="' + esc(isEdit ? r.plan_name : "基础套餐") + '"></div>' +
            '<div class="form-field"><label>图片总数上限（0 不限）</label><input type="number" min="0" name="max_images" value="' + esc(isEdit ? r.max_images : "100") + '"></div>' +
            '<div class="form-field"><label>到期时间（留空长期有效）</label><input type="datetime-local" name="expire_time" value="' + esc(expVal) + '"></div>' +
            '<div class="form-field"><label>套餐状态</label><div class="radio-group">' +
            '<label><input type="radio" name="status" value="1"' + (!isEdit || String(r.status) === "1" ? " checked" : "") + '> 启用</label>' +
            '<label><input type="radio" name="status" value="0"' + (isEdit && String(r.status) === "0" ? " checked" : "") + '> 停用</label></div></div>' +
            '<div class="form-field full"><label>备注</label><input name="remark" value="' + esc(isEdit ? r.remark : "") + '" placeholder="如 客户张三的小程序项目套餐"></div>' +
            '</div><div class="form-error" id="planFormErr"></div>';
        var root = showModal(isEdit ? "编辑账号套餐" : "新增账号套餐", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnPlanSave">保存</button>');
        $("#btnPlanSave", root).onclick = function () {
            var data = { id: isEdit ? r.id : "", username: $("input[name=username]", root).value.trim(),
                plan_name: $("input[name=plan_name]", root).value.trim(),
                max_datasets: "0",
                max_rows: "0",
                max_images: $("input[name=max_images]", root).value,
                expire_time: $("input[name=expire_time]", root).value.replace("T", " "),
                status: $("input[name=status]:checked", root).value,
                remark: $("input[name=remark]", root).value.trim() };
            if (!data.username || !data.plan_name) { $("#planFormErr", root).textContent = "请填写登录账号与套餐名称"; return; }
            api("/api/mp/plan/save", "POST", data).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); loadPlans(); }
                else $("#planFormErr", root).textContent = res.msg;
            });
        };
    }
    function openRenewForm(r) {
        var body = '<div class="mp-tip">正在为账号 <b>' + esc(r.username) + '</b>（' + esc(r.plan_name) + '）续期。当前到期时间：' + esc(r.expire_time || "长期有效") + '<br>若已过期，将从当前时间往后顺延；若尚未到期，则在原到期时间基础上累加，并自动恢复为「启用」状态。</div>' +
            '<div class="form-field"><label>续期天数</label><input type="number" min="1" max="3650" id="renewDays" value="30" style="width:160px"> ' +
            '<button class="btn btn-default btn-xs" data-days="7">7天</button> <button class="btn btn-default btn-xs" data-days="30">30天</button> <button class="btn btn-default btn-xs" data-days="365">1年</button></div>' +
            '<div class="form-error" id="renewErr"></div>';
        var root = showModal("套餐续期", body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnRenewGo">确认续期</button>');
        $$("[data-days]", root).forEach(function (b) { b.onclick = function () { $("#renewDays", root).value = b.getAttribute("data-days"); }; });
        $("#btnRenewGo", root).onclick = function () {
            api("/api/mp/plan/renew", "POST", { id: r.id, days: parseInt($("#renewDays", root).value, 10) || 30 }).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); loadPlans(); }
                else $("#renewErr", root).textContent = res.msg;
            });
        };
    }


    /* ---------------- 意见反馈 / 留言板（自定义栏目名称） ---------------- */
    var fbState = { page: 1, limit: 10, status: "", keyword: "", cfg: null };

    function fbImgUrl(u) {
        var s = String(u || "");
        if (/^https?:\/\//i.test(s)) return s;
        if (s.indexOf("/") === 0) return location.origin + s;
        return "http://127.0.0.1/" + s.replace(/^\/+/, "");
    }

    function syncFeedbackSidebarName(title) {
        try {
            var pd = (window.parent && window.parent.document) ? window.parent.document : document;
            var a = pd.querySelector('#sideMenu a[data-id="mp_feedback"]');
            if (a) { a.textContent = title; a.setAttribute("data-title", title); }
            var tab = pd.querySelector('.menuTab[data-id="mp_feedback"] span');
            if (tab) tab.textContent = title;
        } catch (e) {}
    }

    function renderFeedbackPage() {
        $("#contentRoot").innerHTML = '<div class="container-div">' +
            '<div class="mp-hero"><div><h2><i class="fa fa-commenting-o"></i> <span id="fbHeroTitle">意见反馈</span></h2>' +
            '<p>栏目位置：图片素材下方 · 名称支持自定义（如「意见反馈 feedback」或「留言板」），保存后左侧菜单名自动同步。小程序提交与查询均走固定根路径 <code>http://127.0.0.1/api/feedback</code>。</p></div>' +
            '<div class="mp-actions">' +
            '<button class="btn btn-sm" id="btnFbCfgToggle"><i class="fa fa-sliders"></i> 栏目名称与设置</button>' +
            '<button class="btn btn-sm btn-default" id="btnFbCode"><i class="fa fa-code"></i> 小程序调用代码</button>' +
            '<a class="btn btn-sm btn-default" href="' + esc(window.RY_API("mp/doc/download", "type=zip")) + '"><i class="fa fa-download"></i> 下载接入包(含提示词)</a>' +
            '<button class="btn btn-sm btn-default" id="btnFbRefresh"><i class="fa fa-refresh"></i> 刷新</button>' +
            '</div></div>' +
            '<div id="fbPlanBanner"></div>' +
            '<div class="mp-tip">接口防冲突不靠路径：普通接口靠唯一编码、图片靠 128 位哈希文件名、表格 JSON 靠表名；本栏目走专属固定入口 <code>http://127.0.0.1/api/feedback</code>（自定义英文标识也可作别名访问）。<b>手机号/联系方式仅后台可见</b>，公开接口绝不返回。</div>' +

            '<div class="mp-panel" id="fbCfgPanel" style="display:none;margin-top:12px;border-color:#95d6ae">' +
            '<div class="mp-panel-head"><span><i class="fa fa-cog"></i> 栏目名称与显示设置（自定义名称 / 预设切换）</span>' +
            '<span class="muted">数据库表：mp_feedback_config（配置）· mp_feedback（内容）</span></div>' +
            '<div class="mp-panel-body">' +
            '<div style="margin-bottom:10px"><span class="muted" style="margin-right:8px">快捷预设：</span>' +
            '<button class="btn btn-sm btn-primary" id="btnFbPreset1"><i class="fa fa-bullhorn"></i> 预设1：意见反馈（feedback）</button> ' +
            '<button class="btn btn-sm btn-success" id="btnFbPreset2"><i class="fa fa-comments"></i> 预设2：留言板（board）</button> ' +
            '<span class="muted" style="margin-left:6px">点击预设填充下方表单，再点「保存设置」生效；也可直接手动修改名称。</span></div>' +
            '<div class="mp-form-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:12px 18px">' +
            '<div class="form-field"><label>栏目名称（左侧菜单与小程序页面标题同步显示）</label><input id="fbCfgTitle" maxlength="30" placeholder="意见反馈 或 留言板"></div>' +
            '<div class="form-field"><label>英文接口标识 slug（别名路径 /api/{slug}）</label><input id="fbCfgSlug" maxlength="32" placeholder="feedback"></div>' +
            '<div class="form-field" style="grid-column:1 / -1"><label>小程序端提示文案 notice</label><input id="fbCfgNotice" maxlength="200" placeholder="感谢您的宝贵意见，我们会尽快查看并回复！"></div>' +
            '<div class="form-field"><label>新提交是否需要后台审核后才公开</label><select id="fbCfgAudit"><option value="1">需要审核（推荐，防垃圾留言）</option><option value="0">免审核，提交后立即公开</option></select></div>' +
            '<div class="form-field"><label>公开查询接口是否返回留言列表</label><select id="fbCfgShow"><option value="1">开启：公开列表展示已通过记录</option><option value="0">关闭：仅收集（留言板变纯收件箱）</option></select></div>' +
            '<div class="form-field"><label>是否允许不留联系方式提交</label><select id="fbCfgGuest"><option value="1">允许匿名提交</option><option value="0">必须填写联系方式</option></select></div>' +
            '<div class="form-field"><label>是否允许提交图片 URL（最多6张）</label><select id="fbCfgImg"><option value="1">允许图片</option><option value="0">仅文字内容</option></select></div>' +
            '<div class="form-field"><label>栏目总开关（停用后小程序提交返回未开放）</label><select id="fbCfgStatus"><option value="1">启用接收</option><option value="0">暂停接收</option></select></div>' +
            '</div><input type="hidden" id="fbCfgPreset" value="feedback"><div style="margin-top:14px"><button class="btn btn-primary" id="btnFbSaveCfg"><i class="fa fa-save"></i> 保存设置并同步菜单名称</button> <span id="fbCfgMsg" style="margin-left:10px;color:#16a34a"></span></div>' +
            '</div></div>' +

            '<div class="mp-panel" style="margin-top:12px">' +
            '<div class="mp-panel-head"><span><i class="fa fa-list-alt"></i> <span id="fbListTitle">留言内容管理</span></span>' +
            '<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">' +
            '<select id="fbFilterStatus" style="height:30px;border:1px solid #d8e4dc;border-radius:4px;padding:2px 6px">' +
            '<option value="">全部状态</option><option value="0">待审核/待处理</option><option value="1">已通过/已公开</option><option value="2">已隐藏/未通过</option></select>' +
            '<input id="fbFilterKw" placeholder="搜索内容/昵称/联系方式" style="height:30px;border:1px solid #d8e4dc;border-radius:4px;padding:2px 8px;width:200px">' +
            '<button class="btn btn-sm btn-primary" id="btnFbSearch">查询</button>' +
            '</div></div>' +
            '<div style="padding:10px 16px;border-bottom:1px solid #eef2f0;display:flex;gap:18px;flex-wrap:wrap;font-size:13px;align-items:center">' +
            '<span>全部 <b id="fbCntAll">0</b></span><span style="color:#d97706">待处理 <b id="fbCntPending">0</b></span>' +
            '<span style="color:#16a34a">已通过 <b id="fbCntPassed">0</b></span><span class="muted">已隐藏 <b id="fbCntHidden">0</b></span>' +
            '<span style="flex:1"></span>' +
            '<button class="btn btn-xs btn-success" data-fbbatch="1">批量通过公开</button> ' +
            '<button class="btn btn-xs btn-default" data-fbbatch="2">批量隐藏</button> ' +
            '<button class="btn btn-xs btn-danger" data-fbbatch="del">批量删除</button>' +
            '</div>' +
            '<div class="mp-panel-body" style="overflow-x:auto"><table class="table table-striped" style="width:100%"><thead><tr>' +
            '<th style="width:34px"><input type="checkbox" id="fbChkAll"></th><th style="width:56px">ID</th>' +
            '<th style="width:140px">昵称 / 分类</th><th style="width:130px">联系方式(仅后台)</th>' +
            '<th>反馈 / 留言内容</th><th style="width:200px">管理员回复</th>' +
            '<th style="width:95px">状态</th><th style="width:150px">提交时间</th><th style="width:250px">操作</th>' +
            '</tr></thead><tbody id="fbRows"></tbody></table>' +
            '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px">' +
            '<span class="muted" id="fbPageInfo"></span>' +
            '<div><button class="btn btn-xs btn-default" id="fbPrev">上一页</button> <button class="btn btn-xs btn-default" id="fbNext">下一页</button></div>' +
            '</div></div></div></div>';

        $("#btnFbRefresh").onclick = function () { loadFeedback(); };
        $("#btnFbCfgToggle").onclick = function () {
            var p = $("#fbCfgPanel");
            p.style.display = p.style.display === "none" ? "block" : "none";
        };
        $("#btnFbPreset1").onclick = function () { fillFeedbackPreset("意见反馈", "feedback", "feedback"); };
        $("#btnFbPreset2").onclick = function () { fillFeedbackPreset("留言板", "board", "board"); };
        $("#btnFbCode").onclick = openFeedbackCodeModal;
        $("#btnFbSaveCfg").onclick = saveFeedbackCfg;
        $("#btnFbSearch").onclick = function () {
            fbState.page = 1;
            fbState.status = $("#fbFilterStatus").value;
            fbState.keyword = $("#fbFilterKw").value.trim();
            loadFeedback();
        };
        $("#fbFilterStatus").onchange = function () { $("#btnFbSearch").click(); };
        $("#fbPrev").onclick = function () { if (fbState.page > 1) { fbState.page--; loadFeedback(); } };
        $("#fbNext").onclick = function () { if (fbState.page * fbState.limit < (fbState.total || 0)) { fbState.page++; loadFeedback(); } };
        $("#fbChkAll").onclick = function () {
            var ck = this.checked;
            $$(".fb-row-chk").forEach(function (c) { c.checked = ck; });
        };
        $$("[data-fbbatch]").forEach(function (b) {
            b.onclick = function () {
                var mode = b.getAttribute("data-fbbatch");
                var ids = $$(".fb-row-chk:checked").map(function (c) { return parseInt(c.value, 10); });
                if (!ids.length) { toast("请先勾选要操作的记录", "error"); return; }
                if (mode === "del") {
                    if (!confirm("确定删除选中的 " + ids.length + " 条记录吗？删除后不可恢复。")) return;
                    api("/api/mp/feedback/delete", "POST", { ids: ids }).then(function (res) {
                        if (res.success) { toast(res.msg); loadFeedback(); } else toast(res.msg || "删除失败", "error");
                    });
                } else {
                    api("/api/mp/feedback/status", "POST", { ids: ids, status: mode }).then(function (res) {
                        if (res.success) { toast(res.msg); loadFeedback(); } else toast(res.msg || "操作失败", "error");
                    });
                }
            };
        });
        loadFeedback();
    }

    function fillFeedbackPreset(title, slug, preset) {
        $("#fbCfgTitle").value = title;
        $("#fbCfgSlug").value = slug;
        var notice = title === "意见反馈" ? "感谢您的宝贵意见，我们会尽快查看并回复！" : "欢迎在这里留下您的想法与建议，感谢您的参与！";
        $("#fbCfgNotice").value = notice;
        $("#fbCfgPreset").value = preset;
        $("#fbCfgMsg").textContent = "已填充「" + title + "」预设，点击「保存设置」即可应用到左侧菜单和小程序接口。";
    }

    function fillFeedbackForm(cfg) {
        fbState.cfg = cfg;
        $("#fbHeroTitle").textContent = cfg.title || "意见反馈";
        $("#fbListTitle").textContent = (cfg.title || "意见反馈") + " · 内容管理";
        document.title = cfg.title || document.title;
        $("#fbCfgTitle").value = cfg.title || "";
        $("#fbCfgSlug").value = cfg.slug || "feedback";
        $("#fbCfgNotice").value = cfg.notice || "";
        $("#fbCfgAudit").value = String(cfg.need_audit || "1");
        $("#fbCfgShow").value = String(cfg.show_public || "1");
        $("#fbCfgGuest").value = String(cfg.allow_guest || "1");
        $("#fbCfgImg").value = String(cfg.allow_image || "1");
        $("#fbCfgStatus").value = String(cfg.status || "1");
        $("#fbCfgPreset").value = cfg.preset || "feedback";
        syncFeedbackSidebarName(cfg.title || "意见反馈");
    }

    function saveFeedbackCfg() {
        var data = {
            title: $("#fbCfgTitle").value.trim(), slug: $("#fbCfgSlug").value.trim(),
            preset: $("#fbCfgPreset").value || "custom", notice: $("#fbCfgNotice").value.trim(),
            need_audit: $("#fbCfgAudit").value, show_public: $("#fbCfgShow").value,
            allow_guest: $("#fbCfgGuest").value, allow_image: $("#fbCfgImg").value, status: $("#fbCfgStatus").value
        };
        if (!data.title || !data.slug) { $("#fbCfgMsg").textContent = "请填写栏目名称与英文标识"; return; }
        api("/api/mp/feedback/config", "POST", data).then(function (res) {
            if (res.success) {
                toast(res.msg || "设置已保存");
                $("#fbCfgMsg").textContent = "已保存：左侧菜单名称已同步为「" + data.title + "」";
                fillFeedbackForm(res.cfg);
                loadFeedback();
            } else $("#fbCfgMsg").textContent = res.msg || "保存失败";
        });
    }

    function loadFeedback() {
        var qs = "page=" + fbState.page + "&limit=" + fbState.limit;
        if (fbState.status !== "") qs += "&status=" + encodeURIComponent(fbState.status);
        if (fbState.keyword) qs += "&keyword=" + encodeURIComponent(fbState.keyword);
        api("/api/mp/admin/feedback?" + qs, "GET").then(function (res) {
            if (!res.success) { toast(res.msg || "加载失败", "error"); return; }
            fbState.total = res.total || 0;
            fillFeedbackForm(res.cfg || fbState.cfg || {});
            if (res.is_super === false) {
                ["btnFbPreset1", "btnFbPreset2", "btnFbSaveCfg"].forEach(function (id) {
                    var b = $("#" + id);
                    if (b) { b.style.display = "none"; }
                });
                ["fbCfgTitle", "fbCfgSlug", "fbCfgNotice", "fbCfgAudit", "fbCfgShow", "fbCfgGuest", "fbCfgImg", "fbCfgStatus"].forEach(function (id) {
                    var el = $("#" + id);
                    if (el) el.disabled = true;
                });
                var tip = $("#fbCfgMsg");
                if (tip) { tip.style.color = "#888"; tip.textContent = "栏目名称与全局设置为全站配置，仅超级管理员可修改；您仅可管理自己名下的反馈内容。"; }
            }
            $("#fbPlanBanner").innerHTML = planBannerHtml(res.my_plan);
            var st = res.stats || {};
            $("#fbCntAll").textContent = st.all || 0;
            $("#fbCntPending").textContent = st.pending || 0;
            $("#fbCntPassed").textContent = st.passed || 0;
            $("#fbCntHidden").textContent = st.hidden || 0;
            var rows = res.rows || [];
            var html = "";
            var stMap = { "0": ['<span class="badge badge-warning" style="background:#fef3c7;color:#b45309;padding:2px 8px;border-radius:4px">待处理</span>'],
                          "1": ['<span class="badge badge-success">已通过</span>'],
                          "2": ['<span class="badge badge-default" style="background:#e5e7eb;color:#555;padding:2px 8px;border-radius:4px">已隐藏</span>'] };
            rows.forEach(function (r) {
                var imgs = (r.images_list || []).map(function (u) {
                    return '<a href="' + esc(fbImgUrl(u)) + '" target="_blank"><img src="' + esc(fbImgUrl(u)) + '" style="width:34px;height:34px;object-fit:cover;border-radius:4px;margin-right:4px;vertical-align:middle" onerror="this.style.display=\'none\'"></a>';
                }).join("");
                var stHtml = (stMap[String(r.status)] || stMap["0"])[0];
                html += '<tr><td class="center"><input type="checkbox" class="fb-row-chk" value="' + esc(r.id) + '"></td>' +
                    '<td>' + esc(r.id) + '</td>' +
                    '<td><div><b>' + esc(r.nickname || "热心网友") + '</b></div>' + (r.category ? '<div class="muted" style="font-size:12px">分类：' + esc(r.category) + '</div>' : '') + '</td>' +
                    '<td>' + (r.contact ? '<code style="font-size:12px">' + esc(r.contact) + '</code>' : '<span class="muted">未留</span>') + '</td>' +
                    '<td><div style="white-space:pre-wrap;word-break:break-word;max-width:380px;line-height:1.55">' + esc(r.content) + '</div>' + (imgs ? '<div style="margin-top:4px">' + imgs + '</div>' : '') + '</td>' +
                    '<td style="color:#16a34a;white-space:pre-wrap;word-break:break-word;max-width:200px">' + (r.reply ? esc(r.reply) + '<div class="muted" style="font-size:11px;color:#999">' + esc(r.reply_time || "") + '</div>' : '<span class="muted">—</span>') + '</td>' +
                    '<td>' + stHtml + '</td><td class="muted" style="font-size:12px">' + esc(r.create_time || "") + '</td>' +
                    '<td style="white-space:nowrap">' +
                    '<button class="btn btn-xs btn-primary" data-fb-reply="' + esc(r.id) + '">回复/详情</button> ' +
                    (String(r.status) !== "1" ? '<button class="btn btn-xs btn-success" data-fb-pass="' + esc(r.id) + '">通过公开</button> ' : '') +
                    (String(r.status) !== "2" ? '<button class="btn btn-xs btn-default" data-fb-hide="' + esc(r.id) + '">隐藏</button> ' : '') +
                    '<button class="btn btn-xs btn-danger" data-fb-del="' + esc(r.id) + '">删除</button></td></tr>';
            });
            $("#fbRows").innerHTML = html || '<tr><td colspan="9" class="center muted" style="padding:28px">暂无符合条件的留言记录（小程序提交后实时出现在这里）</td></tr>';
            $("#fbPageInfo").textContent = "共 " + fbState.total + " 条记录，当前第 " + fbState.page + " / " + Math.max(1, Math.ceil(fbState.total / fbState.limit)) + " 页";
            $("#fbChkAll").checked = false;
            $$("[data-fb-reply]").forEach(function (b) {
                b.onclick = function () {
                    var id = parseInt(b.getAttribute("data-fb-reply"), 10);
                    var row = rows.filter(function (x) { return parseInt(x.id, 10) === id; })[0];
                    if (row) openFeedbackReplyModal(row);
                };
            });
            $$("[data-fb-pass]").forEach(function (b) {
                b.onclick = function () { fbQuickStatus([parseInt(b.getAttribute("data-fb-pass"), 10)], "1"); };
            });
            $$("[data-fb-hide]").forEach(function (b) {
                b.onclick = function () { fbQuickStatus([parseInt(b.getAttribute("data-fb-hide"), 10)], "2"); };
            });
            $$("[data-fb-del]").forEach(function (b) {
                b.onclick = function () {
                    var id = parseInt(b.getAttribute("data-fb-del"), 10);
                    if (!confirm("确定删除这条记录吗？")) return;
                    api("/api/mp/feedback/delete", "POST", { ids: [id] }).then(function (res) {
                        if (res.success) { toast(res.msg); loadFeedback(); } else toast(res.msg || "删除失败", "error");
                    });
                };
            });
        });
    }

    function fbQuickStatus(ids, st) {
        api("/api/mp/feedback/status", "POST", { ids: ids, status: st }).then(function (res) {
            if (res.success) { toast(res.msg); loadFeedback(); } else toast(res.msg || "操作失败", "error");
        });
    }

    function openFeedbackReplyModal(r) {
        var imgs = (r.images_list || []).map(function (u) {
            return '<a href="' + esc(fbImgUrl(u)) + '" target="_blank"><img src="' + esc(fbImgUrl(u)) + '" style="max-width:110px;max-height:110px;margin:4px;border-radius:4px"></a>';
        }).join("");
        var body = '<div class="mp-tip">提交时间：' + esc(r.create_time || "") + '　·　昵称：' + esc(r.nickname || "热心网友") + (r.category ? '　·　分类：' + esc(r.category) : '') +
            '<br>联系方式（仅后台可见）：<b>' + esc(r.contact || "未填写") + '</b>' +
            (r.openid ? '<br>OpenID：' + esc(r.openid) : '') + '</div>' +
            '<div style="padding:10px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;white-space:pre-wrap;line-height:1.7;margin-bottom:8px">' + esc(r.content) + '</div>' +
            (imgs ? '<div style="margin-bottom:8px">' + imgs + '</div>' : '') +
            '<div class="form-field"><label>管理员回复内容（填写回复后将同步展示给小程序用户）</label><textarea id="fbReplyText" rows="4" style="width:100%;border:1px solid #d8e4dc;border-radius:4px;padding:8px">' + esc(r.reply || "") + '</textarea></div>' +
            '<div class="form-field" style="margin-top:8px"><label>保存后的记录状态</label><select id="fbReplyStatus" style="height:32px;border:1px solid #d8e4dc;border-radius:4px;padding:2px 8px">' +
            '<option value="1"' + (String(r.status) === "1" || String(r.status) === "0" ? " selected" : "") + '>通过并公开展示</option>' +
            '<option value="0"' + (String(r.status) === "0" && !r.reply ? "" : "") + '>暂不公开（保留待处理）</option>' +
            '<option value="2"' + (String(r.status) === "2" ? " selected" : "") + '>隐藏/驳回</option></select></div>';
        var root = showModal("回复与审核 · #" + r.id, body,
            '<button class="btn btn-default" data-close="1">取消</button><button class="btn btn-primary" id="btnFbReplySave">保存回复</button>');
        // 默认状态：若已隐藏则保持隐藏，否则回复默认通过公开
        $("#fbReplyStatus", root).value = String(r.status) === "2" ? "2" : "1";
        $("#btnFbReplySave", root).onclick = function () {
            api("/api/mp/feedback/reply", "POST", { id: r.id, reply: $("#fbReplyText", root).value, status: $("#fbReplyStatus", root).value }).then(function (res) {
                if (res.success) { closeModal(); toast(res.msg); loadFeedback(); } else toast(res.msg || "保存失败", "error");
            });
        };
    }

    function openFeedbackCodeModal() {
        var cfg = fbState.cfg || { title: "意见反馈", slug: "feedback" };
        var code = "// 1. 页面引入 api.js（在后台「接口清单生成」一键下载，BASE_URL 固定为 http://127.0.0.1）\n" +
            "const j6f = require('../../api.js'); // 按 api.js 实际存放路径调整\n\n" +
            "// 2. 提交「" + cfg.title + "」：POST http://127.0.0.1/api/feedback\n" +
            "j6f.submitFeedback({\n" +
            "  content: this.data.content,     // 必填，2~1000字\n" +
            "  nickname: this.data.nickname,   // 昵称（可选）\n" +
            "  contact: this.data.phone,       // 联系方式（可选，仅后台可见，不对外展示）\n" +
            "  category: '功能建议',           // 分类标签（可选）\n" +
            "  images: this.data.imgUrls       // 图片URL数组（可选，最多6张，可先用 wx.uploadFile 上传）\n" +
            "}).then(res => {\n" +
            "  wx.showToast({ title: '提交成功', icon: 'success' });\n" +
            "  console.log('新记录ID:', res.id, '是否需要审核:', res.audit);\n" +
            "}).catch(err => wx.showToast({ title: err.message || '提交失败', icon: 'none' }));\n\n" +
            "// 3. 读取栏目配置与已公开的留言列表：GET http://127.0.0.1/api/feedback\n" +
            "j6f.getFeedback({ page: 1, limit: 20 }).then(data => {\n" +
            "  // data.title: 自定义栏目名（如「" + cfg.title + "」），data.notice: 提示文案\n" +
            "  // data.rows: 已审核公开记录 [{id, nickname, category, content, images, reply, reply_time, create_time}]\n" +
            "  this.setData({ fbTitle: data.title, fbNotice: data.notice, fbList: data.rows });\n" +
            "});\n\n" +
            "// 也可以在小程序 request 域名白名单配置 http://127.0.0.1 后直接调用：\n" +
            "// wx.request({ url: 'http://127.0.0.1/api/feedback', method: 'POST', data: { content: '很好用！', contact: '13800000000' } })";
        var body = '<div class="mp-tip">公开入口固定为 <code>http://127.0.0.1/api/feedback</code>，不受自定义名称改动影响；若当前配置了英文标识 <code>' + esc(cfg.slug) + '</code>，也可使用 <code>http://127.0.0.1/api/' + esc(cfg.slug) + '</code> 访问。</div>' +
            '<pre style="background:#0f172a;color:#e2e8f0;padding:14px;border-radius:6px;overflow:auto;font-size:12px;line-height:1.65">' + esc(code) + '</pre>';
        var root = showModal("小程序接入「" + (cfg.title || "意见反馈") + "」调用代码", body,
            '<button class="btn btn-default" data-close="1">关闭</button><button class="btn btn-primary" id="btnFbCopyCode">一键复制代码</button>', "modal-lg");
        $("#btnFbCopyCode", root).onclick = function () { copy(code); };
    }

    window.MP = {
        render: function (p) {
            if (p === "/admin/mp_apilist/index") return renderApiListPage();
            if (p === "/admin/mp_static/index") return renderStaticPage();
            if (p === "/admin/mp_images/index") return renderImagesPage();
            if (p === "/admin/mp_guide/index") return renderGuidePage();
            if (p === "/admin/mp_plan/index") return renderPlanPage();
            if (p === "/admin/mp_feedback/index") return renderFeedbackPage();
            if (p === "/admin/mp_download/index") return renderDownloadPage();
            $("#contentRoot").innerHTML = '<div class="container-div"><div class="empty-row">页面不存在：' + esc(p) + '</div></div>';
        },
        toast: toast,
        api: api
    };

    if (window.top !== window.self) {
        var path = (location.hash.replace(/^#/, "") || location.pathname).replace(/\/+$/, "");
        if (path.indexOf("/admin/mp_") === 0) window.MP.render(path);
    }
    /* 开源页脚品牌链接下载软校验：点击「一键打包 / 接口包下载」前先查询后端保护状态，异常时给出明确提示而不下载 */
    (function () {
        function isDlUrl(h) {
            return typeof h === "string" && (h.indexOf("r=mp/download/bundle") >= 0 || h.indexOf("r=mp/doc/download") >= 0);
        }
        function guardGo(url) {
            fetch(window.RY_API("mp/download/guard/status"), { credentials: "same-origin" })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (res && res.ok === true) { window.location.href = url; }
                    else { window.alert((res && res.msg) || "请保留页脚「技术支持」链接后使用下载功能"); }
                })
                .catch(function () { window.location.href = url; });
        }
        window.RY_SG_GUARD_CHECK = guardGo;
        document.addEventListener("click", function (e) {
            var n = e.target;
            var a = n && n.closest ? n.closest("a[href]") : null;
            if (!a || !isDlUrl(a.getAttribute("href"))) return;
            e.preventDefault();
            e.stopPropagation();
            guardGo(a.getAttribute("href"));
        }, true);
    })();

})();
