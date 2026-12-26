# 小程序轻量化后台 · 固定根域名版（PHP + SQLite，上传即用）

基于 `ruoyi-sqlite-j6f-plus` 改造，面向微信小程序的轻量化后台：**无需 Python、无需 Composer、无需安装依赖**，上传到支持 PHP 5.6+ 的服务器（开启 `sqlite3` / `pdo_sqlite`）即可自动建库运行。

> 全部界面统一为**微信绿 `#07C160`**。小程序对外固定基础地址为 **`http://127.0.0.1`**，所有项目共用同一套后端和同一个 `admin/data/ruoyi.db`。

## 一、固定根域名模型与防冲突

| 资源 | 对外固定地址 | 说明 |
| --- | --- | --- |
| 数据接口 | `http://127.0.0.1/api/{接口编码}` | 支持 `page`、`limit`、`keyword`、`where[字段]`、`like[字段]`、`sort`、`order` |
| 图片素材 | `http://127.0.0.1/uploads/xxx.jpg` | 扁平存放于 `uploads/` 下，文件名为 128 位随机哈希（32 位十六进制） |
| 表格 JSON | `http://127.0.0.1/data/{表名}.json` | 文件名即接口编码；有静态文件优先返回静态文件，无静态文件自动动态回源 |
| 图片列表 | `http://127.0.0.1/api/images` | 参数：`group`、`page`、`limit` |
| 资源总清单 | `http://127.0.0.1/api/manifest` | 接口 + 图片 + 视频 + 教程汇总 |
| 备案教程 | `http://127.0.0.1/api/guide`（详情 `?id=1`） | 公开只读 |
| 视频接口（预留） | `http://127.0.0.1/api/video`、`http://127.0.0.1/api/video/{code}` | 在接口编辑/导入中设「资源类型 = 视频接口」后输出 |

- **防冲突**：靠接口编码全局唯一（唯一索引）、图片 128 位随机哈希文件名、表名等于接口编码来区分，不依赖项目子路径。`video`、`images`、`manifest`、`guide` 为系统保留编码，不可创建同名普通接口。
- **兼容旧链接**：原有 `api.php?r=mp/get&code=xxx`、`mp/list` 等旧路由继续兼容可用，但接口文档、`api.js` 与对外示例均使用固定根域名地址。
- **不做的事**：不引入“一项目一 SQLite 库”，不做按子路径分发不同数据库的动态多库组件。

## 二、部署与升级清单

> **重要防覆盖警示**：在已有线上数据的站点覆盖升级时，**严禁把本地 `admin/data/`（尤其 `ruoyi.db` 和 `*.bak`）上传覆盖到服务器**，也不要覆盖服务器 `admin/uploads/`。上传覆盖数据库会把线上 `mp_image` 图片记录、意见反馈、套餐等全部替换成本地内容。代码更新只传代码目录与脚本文件；本系统「图片素材」列表页打开时会自动扫描 `admin/uploads` 目录，把磁盘上尚未入库的图片自动补录回 `mp_image` 表（幂等、按 `path` 去重），用于找回被误覆盖库后残留的磁盘图片。

### 首次部署
1. 站点绑定域名 `127.0.0.1` 并配置 HTTPS 证书，PHP 版本 **5.6 ~ 8.x**，开启 `sqlite3` / `pdo_sqlite`。
2. 上传根目录 `index.html`、`.htaccess`、`api.js` 以及整个 `admin/` 目录到站点 `admin/`。
3. 确保 `admin/data/`、`admin/uploads/` 对 PHP 可写（权限 `755`）。
4. 后台入口 `http://127.0.0.1/admin/index.php`。默认演示账号 `ceshi` / `123456`（超管初始种子 `admin` / `admin123`，上线后立即修改）。

### 覆盖升级（务必按清单上传，勿漏新文件）
- 根目录：`index.html`、`.htaccess`（Apache）、`api.js`
- `admin/` 目录：
  - `api.php`
  - **`mp_extra.php`（新增，必须与 `api.php` 同目录，缺它 `api.php` 会 require 失败）**
  - **`mp_doc_templates.json`（新增，提示词模板与原型说明）**
  - **`static/api.js`（新增，后端生成下载文件与 ZIP 时读取）**
  - `mp_defaults.json`、`static/` 全部前端文件（`mp.js`、`app.js` 等）
- 若使用 Python 本地预览，还需同步 `mp_extra.py`（新增）、`mp_api.py`、`db.py`、`server.py`。
- 数据库升级：首次访问自动无损建 `mp_account_plan`、`mp_feedback_config`、`mp_feedback` 表、补充 `mp_dataset.resource_type` 和 `mp_dataset.owner`、`mp_image.owner` 字段，并注册菜单 `205`/`206` 及权限（意见反馈栏目默认授权角色 `1`/`2`）。**不会清空 `ruoyi.db` 既有数据**。无需新增 Nginx 正则，`/api/feedback` 已由现有 `/api/{code}` 根路径转发覆盖（POST 方法自动保留）。

## 三、Web 服务器根路径转发配置

### Nginx
直接使用仓库内 `deploy/nginx-j6f-root.conf`（三段 `location`），核心映射如下：

```nginx
# /data/{表名}.json -> PHP open/json（绕开 /admin/data/ deny，同时能动态回源）
location ^~ /data/ {
    rewrite ^/data/([a-zA-Z0-9][a-zA-Z0-9_-]*)\.json$ /admin/api.php?r=open/json&name=$1 last;
    return 404;
}
# /uploads/xxx.jpg -> admin/uploads/ 扁平目录，禁脚本执行
location ^~ /uploads/ {
    alias /www/wwwroot/127.0.0.1/admin/uploads/;
    location ~* \.(php|phtml|php[0-9]*|py|pl|sh|cgi)$ { return 404; }
    expires 30d;
}
# /api/{code}、/api/video...、/api/images|manifest|guide -> admin/api.php?r=open/...
```

完整正则见 `deploy/nginx-j6f-root.conf`（已采用防旧站冲突的单层/扁平精确匹配写法，含 `{` 的正则均已加双引号）。**宝塔部署时必须改服务器 vhost 配置文件 `/www/server/panel/vhost/nginx/<域名>.conf`（或宝塔面板「网站设置 → 配置文件」），并把这段放在静态 `location ~* \.(...|json)$` 之前，仅上传 `deploy/` 文件不会生效。**注意确认与站点旧站规则（例如 `/index.php/api/...`）不冲突；修改后执行 `nginx -t && nginx -s reload`。服务器生效配置请写入上述 vhost 文件后重载 Nginx。

### Apache
- 根目录 `.htaccess` 已写好 `/api/...`、`/data/...`、`/uploads/...` 的等价 rewrite，且拦截 `.db`、`.py`、`admin/data/` 直链访问。
- `admin/.htaccess` 已配置 `^api/(.+)$ -> api.php?r=api/$1` 并交给 `j6f_normalize_route` 归一解析。

## 四、后台功能一览

| 栏目 | 能力 |
| --- | --- |
> 已下线「文字接口配置」栏目及其全部管理功能（菜单 `201`/权限 `20101`、数据集 CRUD、行增删改、Excel 导入为文字接口、CSV 导出/模板、由接口构建静态 JSON 等接口与页面均已移除）。数据库既有 `mp_dataset` 历史数据保留不删除，已生成的公开只读链接仍兼容读取；新数据请统一通过「静态 JSON」维护。

| **接口清单生成** | 一键下载完整接入包 ZIP、接口文档(.md)、`api.js`；「AI 接入提示词（一键复制）」页签可切换 WorkBuddy / 豆包工作 / 千问办公 / 通用四套提示词，编辑后复制或下载；保留接口列表 JSON、在线测试与调用日志 |
| **静态 JSON** | ① 支持**拖拽/批量上传 `.json` 文件**、**手动粘贴 JSON 在线保存/格式化**以及**「上传 Excel 转 JSON」**（一键把 `.xlsx / .csv / .tsv` 转为对象数组、键值字典或带包装对象，支持预览/微调后保存上线或下载到本地），也可在线预览、编辑、下载、复制链接、删除；② 页面只保留当前 `/data/` 目录下真实静态文件的统一管理列表（已移除原「由接口生成的静态文件」面板及按钮）；③ 所有文件统一通过根路径 `http://127.0.0.1/data/{名称}.json` 访问；④ 页内提供「一键下载接口包 ZIP」「接口文档」「AI 接入提示词」（WorkBuddy/豆包工作/千问办公/通用，自动包含刚上传的 JSON 地址） |
| **图片素材** | 拖拽上传 jpg/png/gif/webp（≤10MB），扁平哈希文件名存 `uploads/`，URL 固定为 `http://127.0.0.1/uploads/xxx.jpg`，后台缩略图使用本地路径预览；支持分组、删除与套餐额度横幅 |
| **意见反馈 / 留言板**（图片素材下方） | 栏目名称自定义（预设「意见反馈 feedback」/「留言板 board」或任意名称），保存后左侧菜单文字与页签实时同步；后台支持回复（自动公开回复内容）、审核通过、隐藏、删除、筛选搜索与批量操作；公开入口固定 `http://127.0.0.1/api/feedback`（POST 提交 / GET 查询），自定义 slug 亦可作 `/api/{slug}` 别名 |
| **小程序备案教程** | 内置 6 篇完整备案教程（第 6 篇对接文案已同步为根域名与 AI 接入说明），后台可编辑，公开接口为 `http://127.0.0.1/api/guide` |
| **账号套餐与到期**（仅超管可见） | 管理 `mp_account_plan`：新增/编辑套餐、快捷续期（7 天/30 天/1 年或自定义天数）、删除；实时显示每个账号已用量与剩余天数 |

## 五、账号套餐与到期控制细则

- **表结构**：`mp_account_plan(id, username, plan_name, max_datasets, max_rows, max_images, expire_time, status, remark, create_time, update_time)`。
- **`username` 规则**：填具体登录账号（如 `ceshi`）则对该账号生效；填 `*` 表示默认套餐，供未单独配置套餐的普通账号自动套用。同一 username 唯一。超级管理员（`admin` 或角色 `administrator`/`admin`）始终不受限制。
- **额度口径**：`max_images`（名下图片数上限，按 `mp_image.owner` 统计，填 `0` 代表不限）与 `expire_time` 有效期。原 `max_datasets` / `max_rows` 随文字接口配置下线不再在套餐界面展示（数据库字段保留兼容）。
- **到期/停用效果**：
  - 仍可正常登录后台、浏览列表、复制链接、测试只读接口、查看提示词、下载接口文档与 ZIP 接入包；
  - 禁止一切后台写入：图片上传/删除、备案教程增删改/删除、静态 JSON 上传/编辑/删除、意见反馈配置/回复/审核/删除（浏览列表、复制链接、预览内容仍开放）；
  - **不影响已上线小程序的公开只读接口**（`/api/{code}`、`/api/images`、`/api/guide`、`/data/*.json` 继续正常返回 `code:0`）。
- **续期**：超管点击「续期」后，新到期时间 = `max(当前时间, 原到期时间) + 续期天数`，并自动置 `status='1'`（启用），立即恢复写入权限，原有额度上限继续有效。
- **权限隔离**：菜单 `205`（`mp:plan:index`）与按钮 `20501`（`mp:plan:edit`）只授权给角色 `'1'`（超管角色）；普通账号调用 `mp/admin/plans`、`mp/plan/save|delete|renew` 均返回无权限。接口文档预览与下载接口对所有已登录账号开放，且不受套餐到期限制。

## 六、接口文档下载与提示词接口（后台管理路由，需登录 Cookie）

后台自身路由在 PHP 下为 `api.php?r=<route>`，Python 预览下为 `/api/<route>`：

| 路由 | 方法 | 说明 |
| --- | --- | --- |
| `mp/admin/apidoc` | GET | 返回 `base_url`、`markdown`（接口文档全文）、`prompts`（`common`/`workbuddy`/`doubao`/`qwen` 四套完整提示词，末尾已拼好 `api.js` 源码）、`tool_names`、`scope`（原型范围说明） |
| `mp/doc/download&type=zip` | GET | 下载 `j6f-api-kit.zip`（内含 `api.js`、`接口文档.md`、`AI接入提示词.md`、`原型范围说明.md`） |
| `mp/doc/download&type=md` | GET | 下载 `j6f-api-docs.md` 接口文档 |
| `mp/doc/download&type=js` | GET | 下载 `api.js` |
| `mp/doc/download&type=prompt&tool=workbuddy` | GET | 下载指定工具提示词（`tool` 支持 `common`/`workbuddy`/`doubao`/`qwen`） |
| `mp/admin/myplan` | GET | 返回当前登录账号的套餐状态 `my_plan` |
| `mp/admin/plans` | GET | 超管：返回套餐列表（含用量、剩余天数）、账号列表、当前账号套餐状态 |
| `mp/plan/save` | POST | 超管：新增或编辑套餐（传 `id` 则更新；`username` 支持 `*`） |
| `mp/plan/delete` | POST | 超管：按 `ids` 数组删除套餐 |
| `mp/plan/renew` | POST | 超管：按 `id`、`days` 续期并启用 |
| `mp/admin/feedback` | GET | 意见反馈/留言列表（参数 `status`=`0/1/2`、空为全部，`keyword`、`page`、`limit`；返回 `rows`、`total`、`stats`、`cfg`、`public_url`、`my_plan`） |
| `mp/admin/feedback/config` | GET | 仅获取栏目配置 `cfg` |
| `mp/feedback/config` | POST | 保存栏目设置（`title`、`slug`、`preset`、`notice`、`need_audit`、`show_public`、`allow_guest`、`allow_image`、`status`），同步更新 `sys_menu` id `206` 名称 |
| `mp/feedback/reply` | POST | 回复并设置状态（`id`、`reply`、`status`），自动记录 `reply_by` / `reply_time` |
| `mp/feedback/status` | POST | 修改状态（`ids` 数组、`status`=`0/1/2`） |
| `mp/feedback/delete` | POST | 删除记录（`ids` 数组） |
| `mp/admin/static/files` | GET | 静态 JSON：列出 `/data/` 下已生成的 JSON 文件（返回 `name/key/size/size_text/update_time/url/kind(dataset或upload)/dataset_name`），含套餐状态 `my_plan` |
| `mp/admin/static/content` | GET | 静态 JSON：读取指定文件内容（参数 `name`，用于后台在线预览/编辑弹窗，≤2MB） |
| `mp/static/excel_parse` | POST | Excel 在线转 JSON 第一步解析：传 `filename` + `file_base64`（支持 `.xlsx / .csv / .tsv` ≤5MB），返回二维数组 `matrix` 供前端实时转换预览；**只读解析不写库**，不受套餐到期写限制 |
| `mp/static/upload` | POST | 静态 JSON：上传或在线保存 JSON（`name` 支持带或不带 `.json` 自动转小写，`content` 为 JSON 字符串或对象/数组，`overwrite` 是否覆盖同名文件） |
| `mp/static/delete_file` | POST | 静态 JSON：删除已上传的静态 JSON 文件（传 `name` 单个或 `names` 数组；系统清单 `api_list`/`api_manifest` 受保护不可删） |

### 静态 JSON 上传与访问说明

- 侧边栏原「静态 JSON 下载」已更名为 **「静态 JSON」**（菜单 id `203` 在 `sys_menu`、`mp_defaults.json` 与前端导航中自动同步改名）。
- 上传文件名规则：以字母或数字开头，仅允许字母、数字、`_`、`-`（自动转小写并补 `.json` 后缀，最长 64 位名称）；单文件不超过 **5MB**；JSON 根节点必须为**对象 `{}` 或数组 `[]`**（纯数字/字符串/null 会被拒绝并给出明确报错）。
- **Excel 在线转 JSON**：点击页面顶部或上传面板内的「上传 Excel 转 JSON」按钮，拖拽/选择 Excel（或 CSV）文件即可在线解析预览；支持「对象数组 `[{字段:值,...}]`」与「键值字典 `{键:值,...}`」两种结构，可选首行表头、数字转数值（自动保护前导零编号与长号码）、外层包装键名（如 `list` 自动带 `total`）；生成的 JSON 可直接微调，再选择「保存为线上静态 JSON」（走上方相同的命名/大小/套餐规则）或「下载 JSON 到本地」（不受套餐到期影响）。旧版 `.xls` 需先另存为 `.xlsx`。
- 文件存储在服务器 `admin/data/` 目录下，公网通过固定根路径 `http://127.0.0.1/data/{名称}.json` 直接读取，**不经过接口编码分发，天然不撞名**。
- **返回格式**：静态 JSON 文件一律**原样返回文件内容**（返回对象就是对象，返回数组就是数组），外层不包 `code` 字段。`api.js` 的 `api.getJson(name)` 已改为直接返回原始 JSON（不做 `code` 解包），也可直接用 `wx.request` 取 `res.data`。
- 未传 `overwrite` 且同名文件已存在时会返回「已存在，是否覆盖」提示，前端弹确认后再覆盖，防止误改线上数据；`api_list.json` 和 `api_manifest.json` 属于系统清单文件，禁止上传覆盖或删除。
- 已上传的 JSON 文件会自动出现在「接口文档」和 **WorkBuddy / 豆包工作 / 千问办公 / 通用** 四套 AI 提示词末尾的清单里（附带完整 URL 和「原样返回」说明），因此点击页面顶部「一键下载接口包 ZIP」或复制提示词即可直接交给 AI 融入小程序。

### 公开反馈接口字段与数据表说明

- `GET http://127.0.0.1/api/feedback`：返回 `data={ title, slug, preset, notice, show_public, allow_image, allow_guest, total, page, limit, rows }`；`?type=config` 只取配置不取列表。`rows` 只含 `status='1'` 记录，字段固定为 `id, nickname, category, content, images, reply, reply_time, create_time`，**不含 `contact` / `openid` / `ip`**。
- `POST http://127.0.0.1/api/feedback`（免登录，JSON）：必填 `content`（2~1000 字），可选 `nickname`、`contact`、`category`、`images`（数组或逗号分隔，最多 6 张）。返回 `{ code: 0, msg: "...", data: { id, status, audit } }`；需审核时 `status` 为 `"0"`。同 IP 60 秒内相同 `content` 返回 `429`。
- `mp_feedback_config`：`id, slug, title, preset, notice, allow_guest, need_audit, show_public, allow_image, status, create_time, update_time`（单行 `id=1`）。
- `mp_feedback`：`id, slug, category, nickname, contact, openid, content, images, reply, reply_by, reply_time, status, ip, owner, create_time, update_time`。
- `api.js` 同步新增 `submitFeedback(data)`（POST 提交）、`getFeedback(params)`（GET 查询）、`feedbackUrl()`；接口文档与四套 AI 提示词已自动附带本接口说明，下载的 ZIP 接入包可直接交给 WorkBuddy / 豆包工作 / 千问办公 融入小程序。

提示词与文档模板文件为 `admin/mp_doc_templates.json`，PHP（`mp_extra.php`）与 Python（`mp_extra.py`）共用该 JSON，保证两端输出一致。修改其中的 `scope_markdown` 后，后端下载接口文档与接入包时会自动读取最新内容。

## 七、目录结构

```text
站点根目录/
├── index.html                 # 微信绿门户首页（含备案教程栏目）
├── api.js                     # 小程序接入包副本（BASE_URL=http://127.0.0.1）
├── .htaccess                  # 根路径转发（Apache）
├── deploy/nginx-j6f-root.conf # Nginx 根路径片段
└── admin/                     # 整目录上传到 admin/
    ├── index.php              # 后台入口（/admin/ 直接访问此文件，目录内不要再放重复的 index.html）
    ├── api.php                # PHP 5.6+ 主后端（含自动升级与根路径公开分发）
    ├── mp_extra.php           # PHP 扩展：根路径、套餐、文档/ZIP 下载（必传）
    ├── mp_doc_templates.json  # 文档与四种 AI 提示词模板（必传）
    ├── mp_defaults.json       # 默认菜单、教程与示例数据
    ├── data/                  # SQLite 数据库 + 静态 JSON（.htaccess / Nginx 禁止直链）
    ├── uploads/               # 图片目录（扁平哈希文件 + 旧目录兼容）
    ├── static/api.js          # 接入包正本（供后端打包/下载）
    ├── static/js/             # mp.js / app.js / crud.js 等前端脚本
    ├── mp_extra.py            # Python 扩展（本地预览用）
    ├── mp_api.py / db.py / server.py  # Python 本地预览（可选）
    └── start.bat              # 本地预览一键启动
```

## 八、本地 Python 预览（可选）

双击 `start.bat` 或执行 `python server.py 8891`，访问 <http://127.0.0.1:8891>。Python 预览已同步实现固定根路径（本地 `http://127.0.0.1:8891/api/...`）、套餐额度与到期控制、文档/ZIP 下载与 AI 提示词，并通过了基于临时数据库副本的完整 HTTP 端到端测试。

> 说明：本仓库生产后端为 PHP（兼容 PHP 5.6+），本地开发机若未安装 PHP 二进制，上线前请在服务器上执行一次 `php -l admin/api.php` 与 `php -l admin/mp_extra.php` 确认运行环境无误。
