# 小程序轻量化后台 · 微信绿（PHP + SQLite，上传即用）

基于 `ruoyi-sqlite-j6f-plus` 改造，面向微信小程序的轻量化后台：**无需 Python、无需 Composer、无需安装依赖**，把整个 `admin/` 上传到支持 PHP 5.6+ 的服务器（开启 `sqlite3` / `pdo_sqlite`）即可自动建库运行，首次访问自动导入默认菜单、示例文字接口与 6 篇小程序备案教程。

> 全部界面已统一为**微信绿 `#07C160`**；后台与前台门户均已改版。

## 一、部署（宝塔 / 任意 PHP 空间）

1. 宝塔面板 → 网站 → 添加站点，PHP 版本选 **5.6 ~ 8.x**（默认已开 SQLite 扩展）。
2. 把站点根目录的 `index.html` 作为门户首页，把本 `admin/` 目录全部文件上传到站点 `admin/` 下。
   - 访问 `http://你的域名/` → 微信绿门户首页（含「小程序备案教程」栏目）
   - 访问 `http://你的域名/admin/` → 小程序轻量化后台（后台登录固定入口为 `admin/index.php`）
   - `admin/index.html` 与根目录 `index.html` 是同一份**自适应微信绿门户**：放在站点根目录或 `admin/` 目录内都能自动找到 `api.php`；如果线上 `/admin/` 仍显示旧的蓝紫色「内容门户」，直接用本包 `admin/index.html` 覆盖即可。
3. 确保 `admin/data/` 与 `admin/uploads/` 对 PHP 进程**可写**（权限 `755`）。
4. 默认账号：`ceshi` / `123456`（超管 `admin` / `admin123`），登录需 4 位 SVG 验证码。
5. **Nginx 站点**加入（放行静态 JSON 与图片，禁止数据库下载）：

```nginx
location ~ ^/data/.*\.db { deny all; }
location ~ ^/data/.*\.(py|bak|sql)$ { deny all; }
location ~ ^/uploads/.*\.(php|phtml)$ { deny all; }
```

Apache 已随包附带 `data/.htaccess`（仅放行 `.json`）、`uploads/.htaccess`（禁止脚本执行）。

> 覆盖升级：只需替换 `admin/api.php`、`admin/static/`、`admin/mp_defaults.json`、`admin/mp_api.py`、`admin/db.py`、`admin/server.py`，以及门户 `index.html`（根目录或 `admin/` 目录里旧的那份蓝紫门户）。**已有 `data/ruoyi.db` 会自动增量建表与补菜单，不会清空数据**。

## 二、五大功能

| 栏目 | 能力 |
| --- | --- |
| **文字接口配置** | 新建/编辑简洁文字接口（code/名称/说明/字段）；支持 **.xlsx / .csv / .tsv / .json 文件上传** 与 **Excel 直接粘贴**批量导入；行内增删改查、搜索分页、导出 CSV |
| **接口清单生成** | 「一键生成接口列表 JSON」「批量生成接口链接」「复制 wx.request 代码」；在线测试与调用日志；统一响应格式 `{code,msg,data,meta}` |
| **静态 JSON 下载** | 一键批量生成 `admin/data/{code}.json`（以及 `api_list.json`、`api_manifest.json`），供**非接口小程序**直接 `wx.request` 读取静态文件 |
| **图片素材** | 拖拽上传 jpg/png/gif/webp（≤10MB），自动存 `uploads/YYYYMM/`，生成可复制的图片直链，支持分组、预览与删除 |
| **小程序备案教程** | 内置 6 篇完整备案教程（流程时间线、材料清单、类目填报、审核核验、高频驳回、小程序对接），后台可编辑，前台门户与小程序公开接口同步展示 |

### 权限管理（真实生效）

- 角色管理 →「菜单权限」按 `sys_menu` 树勾选，保存至 `sys_role_menu`；左侧菜单按角色权限动态过滤。
- 新增菜单权限标识：`mp:dataset:index`、`mp:apilist:index`、`mp:static:index`、`mp:images:index`、`mp:guide:index` 及对应编辑按钮权限。
- 人员管理保存时自动 **salt + SHA-256 加密密码** 并同步角色/组织关联；超管 `admin` 专属删除人员权限。
- 公开小程序接口仅暴露白名单只读数据，不返回账号密码与后台权限信息。

## 三、小程序调用速查

**统一返回格式**（动态接口与静态 JSON 一致）：
```json
{
  "code": 0,
  "msg": "ok",
  "data": { "code": "demo_text", "name": "示例文字接口", "fields": [], "total": 2, "page": 1, "limit": 20, "rows": [] },
  "meta": { "time": "2026-12-25 20:00:00", "timestamp": 1766664000, "api": "mp/get" }
}
```

| 方法 | 路由（`api.php?r=`） | 说明 |
| --- | --- | --- |
| GET | `mp/list` | 一键生成接口列表 JSON（含全部链接） |
| GET | `mp/manifest` | 完整清单：接口 + 图片 + 备案教程 |
| GET | `mp/get&code=xxx&page=1&limit=20` | 读取文字接口数据；支持 `keyword`、`where[字段]`、`like[字段]`、`sort`、`order` |
| GET | `mp/info&code=xxx` | 接口元信息（字段、行数） |
| GET | `mp/images&group=default&page=1&limit=20` | 图片素材列表与直链 |
| GET | `mp/guide` / `mp/guide&id=1` | 备案教程列表 / 详情 |
| GET | `mp/file&name=xxx.json` | 直接读取 `/data/xxx.json` |

```js
wx.request({
  url: 'https://你的域名/admin/api.php?r=mp/get',
  data: { code: 'demo_text', page: 1, limit: 20 },
  success(res) {
    if (res.data.code === 0) console.log(res.data.data.rows);
  }
});
// 非接口小程序读取静态文件：
wx.request({ url: 'https://你的域名/admin/data/demo_text.json', success: r => console.log(r.data.data.rows) });
```

小程序后台需配置：`request 合法域名` = 你的 HTTPS 域名；使用图片直链需配置 `downloadFile 合法域名`。

## 四、目录结构

```
站点根目录/
├── index.html                 # 微信绿门户首页（含备案教程栏目）
└── admin/                     # 整目录上传到 admin/
    ├── index.php              # 后台入口
    ├── api.php                # PHP 5.6+ 单文件后端（含小程序接口与自动升级）
    ├── mp_defaults.json       # 默认菜单、备案教程与示例数据
    ├── seed.json              # 原始后台种子数据
    ├── data/                  # SQLite 数据库 + 生成的 XXX.json（.htaccess 保护数据库）
    ├── uploads/               # 图片上传目录（.htaccess 禁止脚本执行）
    ├── static/                # 后台前端（微信绿 + mp.js 五个新页面）
    ├── mp_api.py / db.py / server.py  # Python 本地预览（可选，仅用于无 PHP 环境）
    └── start.bat              # 本地预览一键启动
```

## 五、本地 Python 预览（可选）

双击 `start.bat` 或执行 `python server.py 8891`，访问 <http://127.0.0.1:8891>。Python 预览版已同步实现全部新接口（含 Excel/CSV 解析、图片上传、静态 JSON 生成与权限过滤），便于本地调试；生产部署直接使用 PHP 版即可。
