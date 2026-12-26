/**
 * api.js · 小程序统一接口接入包（固定根域名版本）
 * BASE_URL 只需填写 http://127.0.0.1，禁止拼接项目子路径。
 *
 * 数据与资源根路径：
 *   表格静态 JSON：http://127.0.0.1/data/{表名}.json（原样返回 JSON 内容，使用 api.getJson）
 *   图片：http://127.0.0.1/uploads/xxx.jpg
 *   系统公开接口：http://127.0.0.1/api/images、/api/feedback、/api/guide
 * 预留视频接口：
 *   http://127.0.0.1/api/video 与 http://127.0.0.1/api/video/{接口编码}
 * 意见反馈 / 留言板（自定义名称）：
 *   提交：POST http://127.0.0.1/api/feedback（JSON: content/nickname/contact/category/images）
 *   查询：GET  http://127.0.0.1/api/feedback（公开列表已脱敏，可用 api.getFeedback / api.submitFeedback）
 *
 * 使用方式：
 *   原生小程序：const api = require('./api.js'); api.getJson('notice').then(json => console.log(json));
 */
var BASE_URL = 'http://127.0.0.1';

function buildQuery(params) {
    if (!params) return '';
    var pairs = [];
    for (var k in params) {
        if (!Object.prototype.hasOwnProperty.call(params, k)) continue;
        var v = params[k];
        if (v === undefined || v === null || v === '') continue;
        pairs.push(encodeURIComponent(k) + '=' + encodeURIComponent(String(v)));
    }
    return pairs.length ? '?' + pairs.join('&') : '';
}

function unwrap(body) {
    if (body && Number(body.code) === 0) return body.data;
    var err = new Error((body && body.msg) ? body.msg : '接口请求失败');
    err.response = body;
    throw err;
}

function request(path, params, method, body) {
    method = (method || 'GET').toUpperCase();
    var fullUrl = BASE_URL + path + buildQuery(params);
    if (typeof wx !== 'undefined' && typeof wx.request === 'function') {
        return new Promise(function (resolve, reject) {
            wx.request({
                url: fullUrl,
                method: method,
                timeout: 15000,
                data: method === 'GET' ? (params || {}) : (body || params || {}),
                header: { 'content-type': 'application/json' },
                success: function (res) {
                    if (res.statusCode >= 200 && res.statusCode < 300) {
                        try { resolve(unwrap(res.data)); } catch (e) { reject(e); }
                    } else {
                        reject(new Error('HTTP ' + res.statusCode + '：' + fullUrl));
                    }
                },
                fail: function (err) {
                    reject(new Error('网络请求失败（请确认已在小程序后台配置 request 合法域名 ' + BASE_URL + '）：' + (err && err.errMsg ? err.errMsg : err)));
                }
            });
        });
    }
    if (typeof fetch === 'function') {
        var opt = { method: method, headers: { 'content-type': 'application/json' } };
        if (method !== 'GET') opt.body = JSON.stringify(body || params || {});
        return fetch(fullUrl, opt).then(function (r) { return r.json(); }).then(unwrap);
    }
    return Promise.reject(new Error('当前环境不支持 wx.request 或 fetch'));
}

function cleanResourcePath(path, defaultFolder) {
    var p = String(path || '').trim().replace(/^https?:\/\/[^\/]+\//i, '');
    p = p.replace(/^\/+/, '').replace(/^admin\//, '');
    if (p.indexOf(defaultFolder + '/') !== 0) p = defaultFolder + '/' + p;
    return p;
}


function requestRaw(path, params) {
    var fullUrl = BASE_URL + path + buildQuery(params);
    if (typeof wx !== 'undefined' && typeof wx.request === 'function') {
        return new Promise(function (resolve, reject) {
            wx.request({
                url: fullUrl,
                method: 'GET',
                timeout: 15000,
                success: function (res) {
                    if (res.statusCode >= 200 && res.statusCode < 300) resolve(res.data);
                    else reject(new Error('HTTP ' + res.statusCode + '：' + fullUrl));
                },
                fail: function (err) {
                    reject(new Error('网络请求失败（请确认已配置 request 合法域名 ' + BASE_URL + '）：' + (err && err.errMsg ? err.errMsg : err)));
                }
            });
        });
    }
    if (typeof fetch === 'function') {
        return fetch(fullUrl, { method: 'GET' }).then(function (r) {
            if (r.status < 200 || r.status >= 300) throw new Error('HTTP ' + r.status + '：' + fullUrl);
            return r.json();
        });
    }
    return Promise.reject(new Error('当前环境不支持 wx.request 或 fetch'));
}

var api = {
    BASE_URL: BASE_URL,

    /** 拼接接口地址：http://127.0.0.1/api/{接口编码} */
    apiUrl: function (code) {
        return BASE_URL + '/api/' + encodeURIComponent(code);
    },

    /** 拼接表格 JSON 地址：http://127.0.0.1/data/{表名}.json */
    jsonUrl: function (tableName) {
        return BASE_URL + '/data/' + encodeURIComponent(tableName) + '.json';
    },

    /** 拼接图片地址：http://127.0.0.1/uploads/xxx.jpg */
    imageUrl: function (pathOrUrl) {
        var s = String(pathOrUrl || '');
        if (/^https?:\/\//i.test(s)) {
            // 旧数据若带 /admin/uploads/，统一归一到根域名 /uploads/
            return s.replace(/^https?:\/\/[^\/]+\/admin\/uploads\//i, BASE_URL + '/uploads/')
                    .replace(/^https?:\/\/[^\/]+(\/uploads\/)/i, BASE_URL + '$1');
        }
        return BASE_URL + '/' + cleanResourcePath(s, 'uploads');
    },

    /** 动态接口读取：GET /api/{接口编码}（自定义表格接口与系统接口），支持 page/limit/category/item/keyword，返回解包后的 data（列表在 data.rows） */
    getApi: function (code, params) {
        return request('/api/' + encodeURIComponent(code), params);
    },

    /** 表格静态 JSON 读取：GET /data/{表名}.json，直接返回原始 JSON（数组或对象），不做 code 包装解包 */
    getJson: function (tableName, params) {
        return requestRaw('/data/' + encodeURIComponent(tableName) + '.json', params);
    },

    /** 图片素材列表：GET /api/images（也可直接通过 imageUrl(path) 取图片直链） */
    getImages: function (params) {
        return request('/api/images', params || {});
    },

    /** 预留视频接口：getVideo() 获取视频接口目录；getVideo('编码') 获取指定视频数据 */
    getVideo: function (code, params) {
        return code
            ? request('/api/video/' + encodeURIComponent(code), params)
            : request('/api/video', params || {});
    },

    /** 完整资源清单：GET /api/manifest */
    getManifest: function () {
        return request('/api/manifest');
    },

    /** 备案教程：GET /api/guide */
    getGuide: function (params) {
        return request('/api/guide', params || {});
    },

    /** 意见反馈 / 留言板地址：http://127.0.0.1/api/feedback */
    feedbackUrl: function () {
        return BASE_URL + '/api/feedback';
    },

    /** 提交意见反馈/留言：POST /api/feedback，data={content,nickname,contact,category,images} */
    submitFeedback: function (data) {
        return request('/api/feedback', {}, 'POST', data || {});
    },

    /** 查询栏目配置与已审核公开留言列表：GET /api/feedback（联系方式等敏感字段已由服务端脱敏） */
    getFeedback: function (params) {
        return request('/api/feedback', params || {});
    }
};

if (typeof module !== 'undefined' && module.exports) {
    module.exports = api;
}
if (typeof window !== 'undefined') {
    window.J6fApi = api;
}
