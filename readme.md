# ruoyi-sqlite-j6f-plus

面向微信小程序的轻量化内容管理与接口服务平台，
基于若依（RuoYi）后台风格，采用 **PHP + SQLite**（可选 Python 本地预览）架构。

无需 Composer、
无需安装第三方依赖，
上传服务器即可自动建库运行；
提供微信绿（`#07C160`）门户首页、后台管理界面、文字接口配置、静态 JSON 生成、图片素材管理以及小程序备案教程等功能。

- Gitee 仓库：<https://gitee.com/autumn-23/ruoyi-sqlite-j6f-plus>
- 更详细的后台说明见：[admin/README.md](admin/README.md)

## 核心特性

- **零依赖部署**：支持 PHP 5.6 ~ 8.x，需开启 `sqlite3` 或 `pdo_sqlite` 扩展。
- **自适应目录结构**：支持站点根目录部署或放在 `admin/` 子目录下运行。
- **文字接口配置**：支持新建、编辑、搜索、分页管理文字数据接口，兼容 `.xlsx`、`.csv`、`.tsv`、`.json` 文件上传及 Excel 直接粘贴批量导入，支持导出 CSV。
- **接口清单与代码生成**：一键生成接口列表 JSON、批量生成接口链接、复制 `wx.request` 调用代码，支持在线测试与调用日志。
- **静态 JSON 下载**：可批量生成 `admin/data/{code}.json`、`api_list.json` 和 `api_manifest.json`，供小程序直接请求静态文件。
- **图片素材管理**：支持拖拽上传 jpg/png/gif/webp（单文件不超过 10MB），自动按月份归档至 `uploads/YYYYMM/`，提供分组、预览与直链复制。
- **小程序备案教程**：内置 6 篇备案教程，后台可编辑，前台门户与小程序公开接口同步展示。
- **权限与安全保障**：基于角色的菜单与按钮权限控制，密码采用 salt + SHA-256 加密；公开接口仅暴露白名单只读数据；附带 `.htaccess` 保护数据库与上传目录。

## 预览效果
![alt text](image.png)

## 服务器选择
最低配置参考
1 核 1G / 1 核 2G 即可起步；若同时运行较多站点或管理后台任务，建议 2 核 2G。
阿里云优惠通道：<https://www.aliyun.com/minisite/goods?userCode=0p6z7z3l>
腾讯云优惠通道：<https://cloud.tencent.com/act/cps/redirect?redirect=1040&cps_key=1f7d1c9b7d6b0b8e5f6b1e9d9f8d1c9b&from=console>
## 目录结构

```text
ruoyi-sqlite-j6f-plus/
├── index.html                 # 站点根目录门户首页（微信绿）
├── readm.md                   # 项目根目录说明文档
├── linkmeng/                  # 服务器选购与部署参考文档
└── admin/                     # 后台核心目录
    ├── index.php              # 后台登录入口
    ├── index.html             # 自适应门户页（与根目录 index.html 一致）
    ├── api.php                # PHP 5.6+ 后端接口（含自动建表与升级）
    ├── mp_defaults.json       # 默认菜单、备案教程与示例数据
    ├── seed.json              # 原始后台种子数据
    ├── data/                  # SQLite 数据库与生成的静态 JSON
    ├── uploads/               # 图片上传目录
    ├── static/                # 后台前端静态资源（JS/CSS）
    ├── mp_api.py              # Python 版小程序接口实现
    ├── db.py                  # Python 数据库模块
    ├── server.py              # Python 本地预览服务
    ├── start.bat              # Windows 本地预览启动脚本
    └── README.md              # 后台详细使用与接口文档
```

> 运行时数据库文件（`*.db`）与日志默认已被 `.gitignore` 忽略，不会提交到仓库。

## 快速部署（PHP 环境）

1. 在宝塔面板或虚拟主机中创建站点，PHP 版本选择 **5.6 ~ 8.x**，确认开启 `sqlite3` 或 `pdo_sqlite`。
2. 上传文件：
   - 将项目根目录的 `index.html` 上传到站点根目录，作为门户首页。
   - 将整个 `admin/` 目录上传到站点的 `admin/` 目录下。
3. 设置目录权限：确保 `admin/data/` 和 `admin/uploads/` 对 PHP 进程可写（建议权限 `755`）。
4. 访问入口：
   - 前台门户：`http://你的域名/`
   - 后台管理：`http://你的域名/admin/index.php`
5. 首次访问会自动初始化数据库并导入默认菜单、示例文字接口和备案教程。

### 默认账号

| 账号 | 初始密码 | 说明 |
| --- | --- | --- |
 
| `ceshi` | `123456` | 演示账号 |

演示地址：
https://j6f.cn/github/

登录需输入 4 位 SVG 验证码。**上线后请立即修改默认密码。**

### Nginx 安全配置参考

若使用 Nginx（非宝塔 Apache 环境），建议在站点配置中加入以下规则：

```nginx
location ~ ^/data/.*\.db { deny all; }
location ~ ^/data/.*\.(py|bak|sql)$ { deny all; }
location ~ ^/uploads/.*\.(php|phtml)$ { deny all; }
```

> Apache 环境已自动附带 `admin/data/.htaccess` 和 `admin/uploads/.htaccess` 进行保护。

### 覆盖升级

已有线上站点升级时，替换 `admin/api.php`、`admin/static/`、`admin/mp_defaults.json` 及门户 `index.html` 即可。系统会自动增量建表和补充菜单，**不会清空已有的 `data/ruoyi.db` 数据**。升级前建议先备份数据库。

## 本地 Python 预览（可选）

在没有 PHP 环境的本地电脑上，可以使用 Python 预览服务调试全部功能（仅使用 Python 标准库）：

- Windows：双击 `admin/start.bat`，或在项目目录执行：

  ```bash
  cd admin
  python server.py 8891
  ```

- 启动后访问：`http://127.0.0.1:8891`

生产环境推荐直接使用 PHP 版本。

## 小程序接口调用

### 统一响应格式

```json
{
  "code": 0,
  "msg": "ok",
  "data": {},
  "meta": {
    "time": "2026-12-26 12:00:00",
    "timestamp": 1790000000,
    "api": "mp/get"
  }
}
```

### 常用公开只读接口

请求前缀：`https://你的域名/admin/api.php?r=`

| 方法 | 路由 | 说明 |
| --- | --- | --- |
| GET | `mp/list` | 获取接口列表 JSON（含调用链接） |
| GET | `mp/manifest` | 获取完整清单（接口 + 图片 + 教程） |
| GET | `mp/get&code=xxx&page=1&limit=20` | 读取文字接口数据，支持 `keyword`、`where[字段]`、`like[字段]`、`sort`、`order` 参数 |
| GET | `mp/info&code=xxx` | 获取接口元信息（字段、行数等） |
| GET | `mp/images&group=default&page=1&limit=20` | 获取图片素材列表与直链 |
| GET | `mp/guide` 或 `mp/guide&id=1` | 获取备案教程列表 / 详情 |
| GET | `mp/file&name=xxx.json` | 直接读取 `data/` 下生成的静态 JSON 文件 |

### `wx.request` 示例

```js
// 动态接口读取
wx.request({
  url: 'https://你的域名/admin/api.php?r=mp/get',
  data: { code: 'demo_text', page: 1, limit: 20 },
  success(res) {
    if (res.data.code === 0) {
      console.log(res.data.data.rows);
    }
  }
});

// 静态 JSON 读取（适合纯静态数据展示）
wx.request({
  url: 'https://你的域名/admin/data/demo_text.json',
  success(res) {
    console.log(res.data.data.rows);
  }
});
```

### 微信小程序后台配置

1. 将已备案并配置 SSL 证书的域名加入 **开发管理 → 开发设置 → 服务器域名 → `request` 合法域名**。
2. 如果小程序内需要下载或预览后台图片直链，需同时将该域名加入 **`downloadFile` 合法域名**。
