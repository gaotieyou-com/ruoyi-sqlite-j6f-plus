/* 模块元数据：列定义、搜索条件、表单字段（对照 ruoyi-sqlite 原系统） */
window.OPT = (function () {
    var cache = {};
    function get(key) {
        if (cache[key]) return Promise.resolve(cache[key]);
        var source = key.indexOf("dict:") === 0 ? "dict" : key;
        var extra = key.indexOf("dict:") === 0 ? key.slice(5) : "";
        return fetch(window.RY_API("options", "source=" + encodeURIComponent(source) + "&extra=" + encodeURIComponent(extra)))
            .then(function (r) { return r.json(); })
            .then(function (res) {
                cache[key] = (res && res.options) || [];
                return cache[key];
            });
    }
    function label(key, value) {
        if (value === "" || value === null || value === undefined) return "";
        var list = cache[key] || [];
        for (var i = 0; i < list.length; i++) {
            if (String(list[i].value) === String(value)) return list[i].label;
        }
        return String(value);
    }
    function cls(key, value) {
        var list = cache[key] || [];
        for (var i = 0; i < list.length; i++) {
            if (String(list[i].value) === String(value)) return list[i].cls || "default";
        }
        return "default";
    }
    function clear() { cache = {}; }
    return { get: get, label: label, cls: cls, clear: clear };
})();

function statusFmt(v) {
    return '<span class="badge badge-' + (String(v) === "1" ? "success" : "danger") + '">' +
        (String(v) === "1" ? "正常" : "停用") + '</span>';
}
function openFmt(v) {
    return '<span class="badge badge-' + (String(v) === "1" ? "primary" : "default") + '">' +
        (String(v) === "1" ? "开启" : "关闭") + '</span>';
}
function optFmt(key) {
    var fn = function (v) { return window.OPT.label(key, v) || v; };
    fn._optKey = key;
    return fn;
}

window.MODULES = {
    config: {
        title: "参数配置", modalName: "配置", table: "config", cacheBtn: true,
        search: [
            { label: "配置名称", name: "like[title]", type: "text" },
            { label: "配置标识", name: "where[type]", type: "text" },
            { label: "配置分组", name: "where[groups]", type: "select", options: "config_groups" }
        ],
        columns: [
            { field: "id", title: "配置ID", align: "center", width: 70 },
            { field: "title", title: "配置标题" },
            { field: "type", title: "配置标识" },
            { field: "value", title: "配置值", ellipsis: true },
            { field: "style", title: "类型", align: "center", width: 80 },
            { field: "groups", title: "分组", align: "center", width: 90, formatter: optFmt("config_groups") },
            { field: "listsort", title: "显示顺序", align: "center", width: 80 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "note", title: "备注" }
        ],
        form: [
            { name: "title", label: "配置标题", required: true },
            { name: "type", label: "配置标识", required: true },
            { name: "style", label: "配置类型", type: "select", options: "static:input,array,textarea,select,radio" },
            { name: "groups", label: "配置分组", type: "select", options: "config_groups" },
            { name: "value", label: "配置值", type: "textarea", full: true },
            { name: "extra", label: "配置项" },
            { name: "listsort", label: "显示顺序" },
            { name: "note", label: "备注", full: true }
        ]
    },
    dict: {
        title: "字典管理", modalName: "字典", table: "dict", cacheBtn: true,
        search: [
            { label: "字典名称", name: "like[name]", type: "text" },
            { label: "字典标识", name: "where[type]", type: "text" },
            { label: "字典状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "id", title: "字典ID", align: "center", width: 70 },
            { field: "name", title: "字典名称" },
            { field: "type", title: "字典标识" },
            { field: "listsort", title: "显示顺序", align: "center", width: 80 },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "note", title: "备注" }
        ],
        rowBtns: [{ label: "字典数据", icon: "fa fa-list", action: "dictData" }],
        form: [
            { name: "name", label: "字典名称", required: true },
            { name: "type", label: "字典标识", required: true },
            { name: "listsort", label: "显示顺序" },
            { name: "status", label: "字典状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    redtype: {
        title: "跳转模块", modalName: "跳转", table: "redtype", cacheBtn: true,
        search: [
            { label: "跳转名称", name: "like[title]", type: "text" },
            { label: "跳转标识", name: "like[type]", type: "text" }
        ],
        columns: [
            { field: "id", title: "跳转ID", align: "center", width: 70 },
            { field: "title", title: "跳转名称" },
            { field: "type", title: "跳转标识" },
            { field: "list_url", title: "模块连接" },
            { field: "info_url", title: "信息链接" },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 },
            { field: "note", title: "备注" },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        form: [
            { name: "title", label: "跳转名称", required: true },
            { name: "type", label: "跳转标识", required: true },
            { name: "list_url", label: "功能链接" },
            { name: "info_url", label: "信息链接" },
            { name: "status", label: "跳转状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    adposition: {
        title: "推荐位置", modalName: "位置", table: "adposition", cacheBtn: true,
        search: [
            { label: "位置名称", name: "like[title]", type: "text" },
            { label: "位置标识", name: "like[type]", type: "text" }
        ],
        columns: [
            { field: "id", title: "位置ID", align: "center", width: 70 },
            { field: "title", title: "位置名称" },
            { field: "type", title: "位置标识" },
            { field: "width", title: "宽度", align: "center", width: 80 },
            { field: "height", title: "高度", align: "center", width: 80 },
            { field: "note", title: "备注" },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        form: [
            { name: "title", label: "位置名称", required: true },
            { name: "type", label: "位置标识", required: true },
            { name: "width", label: "宽度" },
            { name: "height", label: "高度" },
            { name: "note", label: "备注", full: true }
        ]
    },
    notice: {
        title: "通知公告", modalName: "通知公告", table: "notice",
        search: [
            { label: "公告标题", name: "like[title]", type: "text" },
            { label: "公告类型", name: "where[type]", type: "select", options: "dict:sys_notice_type" },
            { label: "创建时间", name: "between[create_time]", type: "daterange" }
        ],
        columns: [
            { field: "id", title: "公告ID", align: "center", width: 70 },
            { field: "title", title: "公告标题" },
            { field: "type", title: "公告类型", align: "center", width: 90, formatter: optFmt("dict:sys_notice_type") },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "note", title: "备注" },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 }
        ],
        form: [
            { name: "title", label: "公告标题", required: true, full: true },
            { name: "type", label: "公告类型", type: "radio", options: "dict:sys_notice_type", value: "1" },
            { name: "status", label: "公告状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "content", label: "公告内容", type: "textarea", full: true }
        ]
    },
    adlist: {
        title: "推荐信息", modalName: "推荐信息", table: "adlist", cacheBtn: true,
        search: [
            { label: "信息标题", name: "like[title]", type: "text" },
            { label: "推荐位置", name: "where[adtype]", type: "select", options: "adposition" },
            { label: "跳转类型", name: "where[redtype]", type: "select", options: "static:url=URL链接,func=功能模块,info=信息内容" },
            { label: "跳转模块", name: "where[redfunc]", type: "select", options: "redtype" }
        ],
        columns: [
            { field: "id", title: "信息ID", align: "center", width: 70 },
            { field: "title", title: "信息标题" },
            { field: "adtype", title: "推荐位置", formatter: optFmt("adposition") },
            { field: "redtype", title: "跳转类型", align: "center", formatter: optFmt("static:url=URL链接,func=功能模块,info=信息内容") },
            { field: "redfunc", title: "跳转模块", formatter: optFmt("redtype") },
            { field: "redinfo", title: "跳转信息" },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 }
        ],
        form: [
            { name: "adtype", label: "推荐位置", type: "select", options: "adposition", required: true },
            { name: "title", label: "信息标题", required: true },
            { name: "redtype", label: "跳转类型", type: "select", options: "static:url=URL链接,func=功能模块,info=信息内容" },
            { name: "redfunc", label: "跳转模块", type: "select", options: "redtype" },
            { name: "redinfo", label: "跳转值" },
            { name: "listsort", label: "显示顺序" },
            { name: "status", label: "状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "text_text", label: "文本内容", type: "textarea", full: true },
            { name: "text_rich", label: "图文内容", type: "textarea", full: true }
        ]
    },
    admin: {
        title: "人员管理", modalName: "人员", table: "admin",
        west: { type: "struct", title: "组织机构" },
        search: [
            { label: "人员名称", name: "like[realname]", type: "text" },
            { label: "登录名", name: "where[username]", type: "text" },
            { label: "人员状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "id", title: "用户ID", align: "center", width: 70 },
            { field: "username", title: "登录名称" },
            { field: "realname", title: "用户名称" },
            { field: "structname", title: "组织架构" },
            { field: "rolename", title: "角色分组", visible: false },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 },
            { field: "last_time", title: "登陆时间", align: "center", visible: false, width: 145 },
            { field: "last_ip", title: "登陆ip", align: "center", visible: false, width: 120 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", visible: false, width: 145 },
            { field: "note", title: "备注", visible: false }
        ],
        form: [
            { name: "username", label: "登录名称", required: true },
            { name: "password", label: "登录密码", type: "password" },
            { name: "realname", label: "人员名称", required: true },
            { name: "struct", label: "组织架构", type: "select", options: "struct" },
            { name: "role", label: "角色分组", type: "select", options: "role" },
            { name: "status", label: "人员状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    role: {
        title: "角色管理", modalName: "角色", table: "role",
        search: [
            { label: "角色名称", name: "like[name]", type: "text" },
            { label: "权限字符", name: "where[rolekey]", type: "text" },
            { label: "角色状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "id", title: "角色ID", align: "center", width: 70 },
            { field: "name", title: "角色名称" },
            { field: "rolekey", title: "权限字符" },
            { field: "listsort", title: "显示顺序", align: "center", width: 80 },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "note", title: "备注" }
        ],
        rowBtns: [{ label: "菜单权限", icon: "fa fa-check-square-o", action: "roleMenu" }],
        form: [
            { name: "name", label: "角色名称", required: true },
            { name: "rolekey", label: "权限字符", required: true },
            { name: "listsort", label: "显示顺序" },
            { name: "status", label: "角色状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    struct: {
        title: "组织架构", modalName: "组织", table: "struct", tree: true,
        search: [
            { label: "组织名称", name: "like[name]", type: "text" },
            { label: "组织状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "name", title: "组织名称", tree: true },
            { field: "listsort", title: "排序", align: "center", width: 70 },
            { field: "leader", title: "负责人", align: "center" },
            { field: "phone", title: "联系电话", align: "center" },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 },
            { field: "note", title: "备注" },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        form: [
            { name: "parent_id", label: "上级组织", type: "select", options: "struct", emptyText: "顶层" },
            { name: "name", label: "组织名称", required: true },
            { name: "listsort", label: "显示顺序" },
            { name: "leader", label: "负责人" },
            { name: "phone", label: "联系电话" },
            { name: "status", label: "组织状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    menu: {
        title: "菜单管理", modalName: "菜单", table: "menu", tree: true,
        search: [
            { label: "菜单名称", name: "like[name]", type: "text" },
            { label: "菜单状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "name", title: "菜单名称", tree: true },
            { field: "type", title: "类型", align: "center", width: 70, formatter: optFmt("static:M=目录,C=菜单,F=按钮") },
            { field: "url", title: "请求地址" },
            { field: "perms", title: "权限标识" },
            { field: "status", title: "可见", align: "center", formatter: statusFmt, width: 75 },
            { field: "listsort", title: "排序", align: "center", width: 65 },
            { field: "note", title: "备注" }
        ],
        form: [
            { name: "parent_id", label: "上级菜单", type: "select", options: "menuTree", emptyText: "顶层" },
            { name: "name", label: "菜单名称", required: true },
            { name: "type", label: "菜单类型", type: "radio", options: "static:M=目录,C=菜单,F=按钮", value: "C" },
            { name: "url", label: "请求地址" },
            { name: "perms", label: "权限标识" },
            { name: "icon", label: "图标" },
            { name: "listsort", label: "显示顺序" },
            { name: "status", label: "菜单状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "note", label: "备注", full: true }
        ]
    },
    loginlog: {
        title: "登录日志", modalName: "登录日志", table: "loginlog", noAdd: true, noEdit: true, clearBtn: true,
        search: [
            { label: "登录名称", name: "where[login_name]", type: "text" },
            { label: "登录地址", name: "like[ipaddr]", type: "text" },
            { label: "登陆状态", name: "where[status]", type: "select", options: "static:1=成功,0=失败" }
        ],
        columns: [
            { field: "id", title: "日志ID", align: "center", width: 80 },
            { field: "login_name", title: "登录名称", align: "center" },
            { field: "ipaddr", title: "登录地址", align: "center" },
            { field: "login_location", title: "登录地点", align: "center" },
            { field: "browser", title: "浏览器", align: "center" },
            { field: "os", title: "操作系统", align: "center" },
            { field: "msg", title: "操作信息", align: "center" },
            { field: "login_time", title: "登陆时间", align: "center", width: 150 },
            { field: "status", title: "登录状态", align: "center", formatter: function (v) {
                return '<span class="badge badge-' + (String(v) === "1" ? "success" : "danger") + '">' +
                    (String(v) === "1" ? "成功" : "失败") + '</span>';
            }, width: 90 }
        ],
        form: []
    },
    weblist: {
        title: "内容信息", modalName: "内容列表", table: "weblist",
        west: { type: "webcat", title: "栏目菜单" },
        search: [
            { label: "当前站点", name: "where[website]", type: "select", options: "website" },
            { label: "内容标题", name: "like[title]", type: "text" },
            { label: "发布状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "id", title: "内容ID", align: "center", width: 70 },
            { field: "title", title: "标题" },
            { field: "catid", title: "菜单", formatter: optFmt("webcat") },
            { field: "website", title: "站点", formatter: optFmt("website") },
            { field: "subtime", title: "发布时间", align: "center", width: 145 },
            { field: "create_time", title: "创建时间", align: "center", width: 145, visible: false },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 }
        ],
        form: [
            { name: "title", label: "内容标题", required: true, full: true },
            { name: "website", label: "所属站点", type: "select", options: "website" },
            { name: "catid", label: "所属栏目", type: "select", options: "webcat" },
            { name: "author", label: "作者" },
            { name: "froms", label: "来源" },
            { name: "linkurl", label: "外链地址" },
            { name: "status", label: "发布状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "remark", label: "备注", type: "textarea", full: true }
        ]
    },
    webad: {
        title: "广告信息", modalName: "推荐信息", table: "webad", cacheBtn: true,
        search: [
            { label: "所属站点", name: "where[website]", type: "select", options: "website" },
            { label: "广告位置", name: "where[pos_id]", type: "select", options: "webpos" },
            { label: "信息标题", name: "like[title]", type: "text" }
        ],
        columns: [
            { field: "id", title: "信息ID", align: "center", width: 70 },
            { field: "title", title: "信息标题" },
            { field: "pos_id", title: "广告位置", formatter: optFmt("webpos") },
            { field: "website", title: "所属站点", formatter: optFmt("website") },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 },
            { field: "status", title: "状态", align: "center", formatter: statusFmt, width: 80 }
        ],
        form: [
            { name: "title", label: "信息标题", required: true },
            { name: "website", label: "所属站点", type: "select", options: "website" },
            { name: "pos_id", label: "广告位置", type: "select", options: "webpos" },
            { name: "linkurl", label: "外链地址" },
            { name: "listsort", label: "显示顺序" },
            { name: "status", label: "状态", type: "radio", options: "static:1=正常,0=停用", value: "1" },
            { name: "text_text", label: "文本内容", type: "textarea", full: true },
            { name: "text_rich", label: "图文内容", type: "textarea", full: true }
        ]
    },
    website: {
        title: "站点管理", modalName: "站点管理", table: "website", cacheBtn: true,
        search: [
            { label: "站点标题", name: "like[title]", type: "text" },
            { label: "站点状态", name: "where[status]", type: "select", options: "static:1=开启,0=关闭" }
        ],
        columns: [
            { field: "id", title: "ID", align: "center", width: 70 },
            { field: "title", title: "站点标题" },
            { field: "name", title: "名称（前端）" },
            { field: "code", title: "标识" },
            { field: "status", title: "状态", align: "center", formatter: openFmt, width: 80 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        form: [
            { name: "title", label: "站点标题", required: true },
            { name: "name", label: "站点名称", required: true },
            { name: "code", label: "站点标识", required: true },
            { name: "status", label: "站点状态", type: "radio", options: "static:1=开启,0=关闭", value: "1" },
            { name: "template", label: "站点模板" }
        ]
    },
    webcat: {
        title: "栏目菜单", modalName: "网站菜单", table: "webcat", tree: true, cacheBtn: true,
        search: [
            { label: "站点平台", name: "where[website]", type: "select", options: "website" },
            { label: "菜单名称", name: "like[name]", type: "text" },
            { label: "菜单状态", name: "where[status]", type: "select", options: "static:1=正常,0=停用" }
        ],
        columns: [
            { field: "name", title: "菜单名称(前端)", tree: true },
            { field: "title", title: "菜单标题" },
            { field: "type", title: "类型", align: "center", formatter: optFmt("static:page=单页介绍,list=列表栏目,link=外链") },
            { field: "website", title: "所属站点", formatter: optFmt("website") },
            { field: "listsort", title: "排序", align: "center", width: 65 },
            { field: "status", title: "可见", align: "center", formatter: statusFmt, width: 75 },
            { field: "checkcode", title: "标识", align: "center" }
        ],
        form: [
            { name: "parent_id", label: "上级菜单", type: "select", options: "webcatTree", emptyText: "顶层" },
            { name: "website", label: "所属站点", type: "select", options: "website" },
            { name: "title", label: "菜单标题", required: true },
            { name: "name", label: "菜单名称", required: true },
            { name: "type", label: "菜单类型", type: "select", options: "static:page=单页介绍,list=列表栏目,link=外链" },
            { name: "url", label: "请求地址" },
            { name: "listsort", label: "显示顺序" },
            { name: "checkcode", label: "标识" },
            { name: "status", label: "菜单状态", type: "radio", options: "static:1=正常,0=停用", value: "1" }
        ]
    },
    webpos: {
        title: "广告位置", modalName: "位置", table: "webpos", cacheBtn: true,
        search: [
            { label: "站点平台", name: "where[website]", type: "select", options: "website" },
            { label: "位置名称", name: "like[title]", type: "text" }
        ],
        columns: [
            { field: "id", title: "位置ID", align: "center", width: 70 },
            { field: "title", title: "位置名称" },
            { field: "website", title: "所属站点", formatter: optFmt("website") },
            { field: "width", title: "宽度", align: "center", width: 80 },
            { field: "height", title: "高度", align: "center", width: 80 },
            { field: "note", title: "备注" },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        form: [
            { name: "website", label: "所属站点", type: "select", options: "website" },
            { name: "title", label: "位置名称", required: true },
            { name: "width", label: "宽度" },
            { name: "height", label: "高度" },
            { name: "note", label: "备注", full: true }
        ]
    },
    wall: {
        title: "现场抽奖", modalName: "现场抽奖", table: "wall",
        search: [
            { label: "活动名称", name: "like[title]", type: "text" },
            { label: "站点状态", name: "where[status]", type: "select", options: "static:1=开启,0=关闭" }
        ],
        columns: [
            { field: "id", title: "ID", align: "center", width: 70 },
            { field: "title", title: "站点标题" },
            { field: "status", title: "活动状态", align: "center", formatter: openFmt, width: 90 },
            { field: "isopen", title: "报名状态", align: "center", formatter: openFmt, width: 90 },
            { field: "create_time", title: "创建时间", align: "center", width: 145 },
            { field: "update_time", title: "更新时间", align: "center", width: 145 }
        ],
        rowBtns: [{ label: "奖项设置", icon: "fa fa-trophy", action: "wallPrize" }],
        form: [
            { name: "title", label: "活动标题", required: true, full: true },
            { name: "password", label: "大屏密码" },
            { name: "status", label: "活动状态", type: "radio", options: "static:1=开启,0=关闭", value: "1" },
            { name: "isopen", label: "报名状态", type: "radio", options: "static:1=开启,0=关闭", value: "1" },
            { name: "contents", label: "活动介绍", type: "textarea", full: true }
        ]
    }
};
