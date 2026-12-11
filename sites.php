<?php
/**
 * 影视资源站清单（数据来源：www.ldddh.com「影视资源站」分类 + 公开采集接口整理）
 *
 * 说明：这里是「资源站官网名」，而 m3u8 播放走的是各自的 CDN 域名且频繁更换，
 * 因此识别靠结构嗅探（sniff_source），不靠这里的域名做硬匹配。
 *
 * status 取值：
 *   ok      —— 2026-11-16 实测拿到真实 m3u8 并通过嗅探 + 去广告校验
 *   timing  —— 采集接口可用，但返回的 m3u8 链接有时效，本轮样本恰好过期
 *   pending —— 本轮取不到可用样本（采集接口空 / 链接失效 / 接口格式特殊），
 *              不代表引擎不支持，拿到真实播放地址后靠嗅探自动识别
 */
if (!defined('M3U8_API')) { http_response_code(404); exit; }

return [
    // ===== 实测通过 =====
    ['name' => '量子资源',   'site' => 'lzizy.net',        'api' => 'cj.lziapi.com/.../lzm3u8',              'engine' => 'LZ / Bf', 'status' => 'ok', 'ext' => 'ts',    'note' => '多线路，LZ/Bf 均能正确处理'],
    ['name' => '暴风资源',   'site' => 'bfzy.tv',          'api' => 'bfzyapi.com/api.php/provide/vod',      'engine' => 'Bf',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '索尼资源',   'site' => 'suonizy.net',      'api' => 'suoniapi.com/.../snm3u8',              'engine' => 'Bf',      'status' => 'ok', 'ext' => 'jpeg',  'note' => '分片为 .jpeg 伪装后缀，已加入白名单'],
    ['name' => '光速资源',   'site' => 'guangsuzy.com',    'api' => 'api.guangsuapi.com/.../gsm3u8',        'engine' => 'Bf',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '金鹰资源',   'site' => 'jinyingzy.com',    'api' => 'jyzyapi.com/.../jinyingm3u8',          'engine' => 'Bf',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '天涯资源',   'site' => 'tyyszy.com',       'api' => 'tyyszyapi.com/.../tym3u8',             'engine' => 'Bf',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '猫眼资源',   'site' => 'maoyanzy.com',     'api' => 'api.maoyanapi.top/api.php/provide/vod', 'engine' => 'Bf',     'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '樱花资源',   'site' => 'm3u8.apiyhzy.com', 'api' => 'apiyhzy.com/api.php/provide/vod',      'engine' => 'Bf',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '魔都资源',   'site' => 'moduzy.vip',       'api' => 'www.mdzyapi.com/api.php/provide/vod',  'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '西瓜资源',   'site' => 'xgplay13.com',     'api' => '—',                                    'engine' => 'Xg',      'status' => 'ok', 'ext' => 'ts',    'note' => '正片为大量 5 片/20 秒小段，专用 Xg 规则精准删连续短段广告'],
    ['name' => '奶香资源',   'site' => 'aim3u8.vip',       'api' => '—',                                    'engine' => '统一',    'status' => 'ok', 'ext' => 'ts',    'note' => '正片 AES-128 加密、广告段明文异目录短段，加密分界判据精准删除'],
    ['name' => '360 资源',   'site' => '360zy.vip',        'api' => '360zyzz.com/api.php/provide/vod',      'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => 'OK 资源',    'site' => 'okzyw.cc',         'api' => 'api.okzyw.net/.../okm3u8',             'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '闪电资源',   'site' => 'shandianzy.com',   'api' => 'sdzyapi.com/.../sdm3u8',              'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => ''],
    ['name' => '牛牛资源',   'site' => 'niuniuzy.cc',      'api' => 'api.niuniuzy.me/.../nnm3u8',          'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => '异目录广告段已删净'],
    ['name' => '百度云资源', 'site' => 'bdzy.tv',          'api' => 'api.apibdzy.com/api.php/provide/vod',  'engine' => 'Bf',      'status' => 'ok', 'ext' => 'jpeg',  'note' => '无广告整齐流，零删除'],
    ['name' => '鸭鸭资源',   'site' => 'yayazy.com',       'api' => 'cj.yayazy.net/.../yym3u8',             'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => '异目录广告段已删净'],
    ['name' => '最大资源',   'site' => 'zuidazy.co',       'api' => 'api.zuidapi.com/.../zuidam3u8',       'engine' => 'Ff',      'status' => 'ok', 'ext' => 'ts',    'note' => '异目录广告段已删净'],

    // ===== 链接时效（接口可用，样本过期） =====
    ['name' => 'U酷资源',    'site' => 'ukuzy.com',        'api' => 'api.ukuapi88.com/api.php/provide/vod', 'engine' => 'Bf（推定）', 'status' => 'timing', 'ext' => 'ts', 'note' => '历史上实测成功'],
    ['name' => '无尽资源',   'site' => 'wujinzy.com',      'api' => 'api.wujinapi.me/.../wjm3u8',           'engine' => 'Bf（推定）', 'status' => 'timing', 'ext' => 'ts', 'note' => '历史上实测成功'],

    // ===== 待复核（本轮未取到可用样本） =====
    ['name' => '非凡资源',   'site' => 'ffzy5.tv',         'api' => 'cj.ffzyapi.com/api.php/provide/vod',   'engine' => 'Ff',      'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效，Ff 引擎已充分验证'],
    ['name' => '新浪资源',   'site' => 'xinlangzy.com',    'api' => 'api.xinlangapi.com/...',               'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '极速资源',   'site' => 'jisuzy.com',       'api' => 'jszyapi.com/api.php/provide/vod',      'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '茅台资源',   'site' => 'mtzy.tv',          'api' => 'caiji.maotaizy.cc/.../mtm3u8',        'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '豪华资源',   'site' => 'haohuazy.com',     'api' => 'hhzyapi.com/api.php/provide/vod',      'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '电影天堂',   'site' => 'dyttzy.tv',        'api' => 'caiji.dyttzyapi.com/api.php/provide/vod', 'engine' => '',     'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '淘片资源',   'site' => 'taopianzy.com',    'api' => 'taopianapi.com/cjapi/mc10/vod/json.html', 'engine' => '',    'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口格式特殊'],
    ['name' => '速播资源',   'site' => 'suboziyuan.net',   'api' => 'subocj.com/api.php/provide/vod',       'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '样本失效'],
    ['name' => '红牛资源',   'site' => 'hongniuzy.net',    'api' => 'hongniuzy2.com/.../hnm3u8',           'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '爱坤 iKun',  'site' => 'ikunzy.com',       'api' => 'ikunzyapi.com/api.php/provide/vod',    'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '如意资源',   'site' => 'ryzy.tv',          'api' => 'cj.rycjapi.com/api.php/provide/vod',   'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '魔爪资源',   'site' => 'mzzy.me',          'api' => 'mozhuazy.com/api.php/provide/vod',    'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '豆瓣资源',   'site' => 'dbzy.tv',          'api' => 'caiji.dbzy5.com/.../dbm3u8',          'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '卧龙资源',   'site' => 'wolongzyw.com',    'api' => 'collect.wolongzyw.com/api.php/provide/vod', 'engine' => '',   'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '旺旺短剧',   'site' => 'wwzy.tv',          'api' => 'wwzy.tv/api.php/provide/vod',          'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
    ['name' => '优质资源',   'site' => 'yzzy.tv',          'api' => 'api.yzzy-api.com/inc/apijson.php',    'engine' => '',        'status' => 'pending', 'ext' => 'ts', 'note' => '采集接口返回空'],
];
