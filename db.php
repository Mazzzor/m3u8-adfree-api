<?php
/**
 * 数据库层（可选持久化）：PDO 抽象，支持 sqlite / mysql。
 *
 * 设计红线：数据库是「增强」，不是「依赖」。
 *   - API 主链路（解析/去广告/返回播放地址）完全不碰本文件，DB 挂了也照常播放。
 *   - 后台账号、访问日志优先读 DB，读不到自动回退原文件（secrets.php / access-*.log）。
 *   - 所有 DB 操作 try/catch 静默失败，绝不把异常抛给请求。
 *
 * 配置文件 m3u8api-data/.cache/db.config.php（受 M3U8_API 常量保护 + nginx 404，直连返回 404）。
 * sqlite 库文件默认落在 data_dir()/.cache/ 内，该目录已被 nginx 拒绝访问。
 */
if (!defined('M3U8_API')) {
    http_response_code(404);
    exit;
}

if (!function_exists('db_config_path')) {
    function db_config_path()
    {
        // 配置文件含数据库密码，放数据目录 .cache/（nginx 已挡 404，且 PHP 可写）。
        // 不能放 admin/：线上 admin 属主 root、PHP 以 www 运行不可写，装向导写不进去。
        return data_dir() . '/.cache/db.config.php';
    }
}

if (!function_exists('db_config')) {
    function db_config()
    {
        $f = db_config_path();
        if (!is_file($f)) return [];
        $c = @include $f;
        return is_array($c) ? $c : [];
    }
}

if (!function_exists('db_installed')) {
    function db_installed()
    {
        $c = db_config();
        return !empty($c['driver']) && in_array($c['driver'], ['sqlite', 'mysql'], true);
    }
}

if (!function_exists('db_sqlite_path')) {
    function db_sqlite_path()
    {
        $c = db_config();
        $p = (string)($c['sqlite_path'] ?? '');
        if ($p === '') {
            $p = data_dir() . '/.cache/m3u8.db';
        }
        return $p;
    }
}

if (!function_exists('db_conn')) {
    function db_conn()
    {
        static $pdo = null;
        if ($pdo instanceof PDO) return $pdo;
        if (!db_installed()) return null;
        $c = db_config();
        try {
            if ($c['driver'] === 'sqlite') {
                $p = db_sqlite_path();
                $dir = dirname($p);
                if (!is_dir($dir)) @mkdir($dir, 0755, true);
                $pdo = new PDO('sqlite:' . $p, null, null, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
            } else {
                $host = (string)($c['host'] ?? '127.0.0.1');
                $port = (int)($c['port'] ?? 3306);
                $name = (string)($c['name'] ?? '');
                $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
                $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 5,
                ]);
            }
            return $pdo;
        } catch (Throwable $e) {
            $pdo = null;
            return null;
        }
    }
}

if (!function_exists('db_ok')) {
    function db_ok()
    {
        return db_conn() !== null;
    }
}

if (!function_exists('db_last_error')) {
    function db_last_error()
    {
        $pdo = db_conn();
        if (!$pdo) return '无法连接数据库';
        $e = $pdo->errorInfo();
        return is_array($e) ? (string)($e[2] ?? '') : '';
    }
}

if (!function_exists('db_all')) {
    function db_all($sql, array $params = [])
    {
        $pdo = db_conn();
        if (!$pdo) return [];
        try {
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return $st->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('db_one')) {
    function db_one($sql, array $params = [])
    {
        $r = db_all($sql, $params);
        return $r ? $r[0] : null;
    }
}

if (!function_exists('db_exec')) {
    function db_exec($sql, array $params = [])
    {
        $pdo = db_conn();
        if (!$pdo) return false;
        try {
            $st = $pdo->prepare($sql);
            return $st->execute($params);
        } catch (Throwable $e) {
            return false;
        }
    }
}

/**
 * 建表。sqlite 与 mysql 各一套语法（自增主键写法不同）。
 * 索引创建失败（如已存在）忽略，不影响安装。
 */
if (!function_exists('db_schema')) {
    function db_schema()
    {
        $pdo = db_conn();
        if (!$pdo) return [false, '无法连接数据库'];
        $driver = (string)(db_config()['driver'] ?? '');
        $pk = $driver === 'mysql'
            ? 'id INT AUTO_INCREMENT PRIMARY KEY'
            : 'id INTEGER PRIMARY KEY AUTOINCREMENT';
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS admins (
                {$pk},
                username VARCHAR(64) NOT NULL UNIQUE,
                pass_hash VARCHAR(255) NOT NULL,
                created_at INTEGER NOT NULL
            )");
            $pdo->exec("CREATE TABLE IF NOT EXISTS access_log (
                {$pk},
                t INTEGER NOT NULL,
                day CHAR(10) NOT NULL,
                hit INTEGER NOT NULL DEFAULT 0,
                code INTEGER NOT NULL DEFAULT 0,
                source VARCHAR(64) NOT NULL DEFAULT '',
                ip VARCHAR(64) NOT NULL DEFAULT '',
                ms INTEGER NOT NULL DEFAULT 0
            )");
            try { $pdo->exec("CREATE INDEX idx_access_day ON access_log(day)"); } catch (Throwable $e) {}
            return [true, ''];
        } catch (Throwable $e) {
            return [false, $e->getMessage()];
        }
    }
}

/**
 * 写 db.config.php。密码只落这个文件（受常量保护 + 不进部署白名单）。
 */
if (!function_exists('db_config_write')) {
    function db_config_write(array $c)
    {
        $code  = "<?php\n// 数据库连接配置，由安装向导生成。禁止直接访问。\n";
        $code .= "if (!defined('M3U8_API')) { http_response_code(404); exit; }\n";
        $code .= "return " . var_export($c, true) . ";\n";
        $f = db_config_path();
        $dir = dirname($f);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $tmp = $f . '.tmp' . getmypid();
        if (@file_put_contents($tmp, $code) === false) return false;
        if (!@rename($tmp, $f)) { @unlink($tmp); return false; }
        @chmod($f, 0640);
        return true;
    }
}

/**
 * 测试连接（不写配置文件）。返回 [ok(bool), msg(string)]。
 */
if (!function_exists('db_test')) {
    function db_test(array $c)
    {
        $driver = (string)($c['driver'] ?? '');
        if (!in_array($driver, ['sqlite', 'mysql'], true)) return [false, '未知驱动'];
        if (!extension_loaded('pdo')) return [false, 'PHP 未启用 PDO 扩展'];
        try {
            if ($driver === 'sqlite') {
                if (!extension_loaded('pdo_sqlite')) return [false, 'PHP 未启用 pdo_sqlite 扩展'];
                $p = (string)($c['sqlite_path'] ?? '');
                if ($p === '') $p = data_dir() . '/.cache/m3u8.db';
                $dir = dirname($p);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [false, '无法创建数据库目录：' . $dir];
                if (!is_writable($dir)) return [false, '数据库目录不可写：' . $dir];
                $pdo = new PDO('sqlite:' . $p, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            } else {
                if (!extension_loaded('pdo_mysql')) return [false, 'PHP 未启用 pdo_mysql 扩展'];
                $host = (string)($c['host'] ?? '127.0.0.1');
                $port = (int)($c['port'] ?? 3306);
                $name = (string)($c['name'] ?? '');
                if ($name === '') return [false, '请填写数据库名'];
                $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
                $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['pass'] ?? ''), [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5,
                ]);
            }
            $pdo->query('SELECT 1');
            return [true, '连接成功'];
        } catch (Throwable $e) {
            return [false, $e->getMessage()];
        }
    }
}
