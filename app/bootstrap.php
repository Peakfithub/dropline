<?php
/* Dropline website builder: shared setup (config, database, sessions, security helpers).
   This folder is not meant to be opened in a browser; app/.htaccess blocks it. */
if (!defined('DROPLINE')) define('DROPLINE', 1);

if (!extension_loaded('pdo_sqlite')) {
    http_response_code(500);
    exit('Dropline website builder needs the PHP "pdo_sqlite" extension. Turn it on in cPanel > Select PHP Version > Extensions.');
}

/* ---------- Settings ---------- */
const SITE_NAME     = 'Dropline';
const MAX_SITES     = 1;          // free websites per member
const SHOW_BADGE    = true;       // "Made with Dropline" badge on free sites
const MAX_UPLOAD_MB = 3;
const SITE_URL      = 'https://dropline.us';      // used in emailed links (never taken from the request)
const MAIL_FROM     = 'no-reply@dropline.us';     // create this mailbox in cPanel > Email Accounts
const MAIL_NAME     = 'Dropline';
const RESET_MINUTES = 60;                         // password reset links expire after this

/* Data folder: kept OUTSIDE the public web folder when possible (e.g. /home/user/dropline-data). */
function data_dir() {
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('DROPLINE_DATA');
    $candidates = array_filter([$env, dirname(__DIR__, 2) . '/dropline-data', __DIR__ . '/data']);
    foreach ($candidates as $c) {
        if (is_dir($c) || @mkdir($c, 0700, true)) {
            if (is_writable($c)) { $dir = $c; return $dir; }
        }
    }
    http_response_code(500);
    exit('Dropline: no writable data folder. Create a folder named dropline-data next to your website folder.');
}
function web_root() { return dirname(__DIR__); }
function uploads_dir() {
    $d = web_root() . '/uploads';
    if (!is_dir($d)) @mkdir($d, 0755, true);
    $ht = $d . '/.htaccess';
    if (!file_exists($ht)) {
        @file_put_contents($ht, "Options -Indexes -ExecCGI\nRemoveHandler .php .phtml .php3 .php4 .php5 .php7 .php8 .phar .pl .py .cgi .sh\nRemoveType .php .phtml .phar\n<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh|html?|svg|js)$\">\n  Require all denied\n</FilesMatch>\n");
    }
    return $d;
}

/* ---------- Database ---------- */
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO('sqlite:' . data_dir() . '/dropline.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL UNIQUE COLLATE NOCASE,
        name TEXT NOT NULL DEFAULT '',
        pass TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT 'member',
        status TEXT NOT NULL DEFAULT 'active',
        created_at INTEGER NOT NULL,
        last_login INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sites (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        slug TEXT NOT NULL UNIQUE COLLATE NOCASE,
        title TEXT NOT NULL,
        draft TEXT NOT NULL,
        published TEXT,
        status TEXT NOT NULL DEFAULT 'draft',
        created_at INTEGER NOT NULL,
        updated_at INTEGER NOT NULL,
        published_at INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS resets (
        token_hash TEXT PRIMARY KEY,
        user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        created_at INTEGER NOT NULL,
        expires_at INTEGER NOT NULL,
        used_at INTEGER
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attempts (ip TEXT NOT NULL, kind TEXT NOT NULL, ts INTEGER NOT NULL)");
    $pdo->exec("CREATE INDEX IF NOT EXISTS attempts_ip ON attempts(ip, kind, ts)");
    return $pdo;
}
function q($sql, $params = []) { $st = db()->prepare($sql); $st->execute($params); return $st; }

/* ---------- Sessions ---------- */
function start_session() {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('dropline_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
start_session();
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ---------- Helpers ---------- */
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect($to) { header('Location: ' . $to); exit; }
function now() { return time(); }
function client_ip() { return substr($_SERVER['REMOTE_ADDR'] ?? '0', 0, 64); }
function flash($msg = null, $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'] = [$msg, $type]; return null; }
    $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

/* CSRF protection for every form and API call */
function csrf_token() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">'; }
function csrf_ok() {
    $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

/* Throttle repeated failures (login, signup) per IP */
function too_many($kind, $limit = 10, $window = 900) {
    q('DELETE FROM attempts WHERE ts < ?', [now() - 86400]);
    $n = (int)q('SELECT COUNT(*) FROM attempts WHERE ip = ? AND kind = ? AND ts > ?', [client_ip(), $kind, now() - $window])->fetchColumn();
    return $n >= $limit;
}
function note_attempt($kind) { q('INSERT INTO attempts (ip, kind, ts) VALUES (?, ?, ?)', [client_ip(), $kind, now()]); }

/* ---------- Users ---------- */
function current_user() {
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (!empty($_SESSION['uid'])) {
        $row = q('SELECT * FROM users WHERE id = ?', [$_SESSION['uid']])->fetch();
        if ($row && $row['status'] === 'active' && hash_equals($_SESSION['pv'] ?? '', pass_ver($row['pass']))) $u = $row;
        else unset($_SESSION['uid'], $_SESSION['pv']);
    }
    return $u;
}
function login_user($user) {
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['pv'] = pass_ver($user['pass']);
    q('UPDATE users SET last_login = ? WHERE id = ?', [now(), $user['id']]);
}
/* Changing a password signs out every other session for that person. */
function pass_ver($hash) { return substr(hash('sha256', 'pv|' . $hash), 0, 20); }
function set_password($uid, $plain, $keep_this_session = false) {
    $hash = password_hash($plain, PASSWORD_DEFAULT);
    q('UPDATE users SET pass = ? WHERE id = ?', [$hash, $uid]);
    q('UPDATE resets SET used_at = ? WHERE user_id = ? AND used_at IS NULL', [now(), $uid]);
    if ($keep_this_session) { session_regenerate_id(true); $_SESSION['pv'] = pass_ver($hash); }
}
function logout_user() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
function require_member() {
    $u = current_user();
    if (!$u || $u['role'] !== 'member') redirect('/account/?a=login');
    return $u;
}
function require_admin() {
    $u = current_user();
    if (!$u || $u['role'] !== 'admin') redirect('/admin/?a=login');
    return $u;
}
function valid_email($e) { return (bool)filter_var($e, FILTER_VALIDATE_EMAIL) && strlen($e) <= 190; }
function random_password($len = 12) {
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) $out .= $chars[random_int(0, strlen($chars) - 1)];
    return $out;
}

/* ---------- Email ---------- */
/* Sends a plain-text email from MAIL_FROM using the hosting server's mail system.
   For local testing, set DROPLINE_MAIL_FILE to write messages to a file instead. */
function send_mail($to, $subject, $body) {
    $to = trim((string)$to);
    if (!valid_email($to) || preg_match('/[\r\n]/', $to . $subject)) return false;
    $headers = [
        'From: ' . MAIL_NAME . ' <' . MAIL_FROM . '>',
        'Reply-To: ' . MAIL_FROM,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: Dropline',
    ];
    $subj = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $file = getenv('DROPLINE_MAIL_FILE');
    if ($file) return (bool)@file_put_contents($file, "To: $to\nSubject: $subject\n\n$body\n----\n", FILE_APPEND);
    $ok = function_exists('mail') && @mail($to, $subj, $body, implode("\r\n", $headers), '-f' . MAIL_FROM);
    if (!$ok) @file_put_contents(data_dir() . '/mail-errors.log', date('c') . " could not send \"$subject\" to $to\n", FILE_APPEND);
    return $ok;
}

/* ---------- Password reset links ---------- */
function create_reset($user) {
    $token = bin2hex(random_bytes(32));
    q('DELETE FROM resets WHERE expires_at < ?', [now() - 86400]);
    q('INSERT INTO resets (token_hash, user_id, created_at, expires_at) VALUES (?, ?, ?, ?)',
      [hash('sha256', $token), $user['id'], now(), now() + RESET_MINUTES * 60]);
    return $token;
}
function find_reset($token) {
    if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $row = q("SELECT r.token_hash, r.user_id, u.email, u.name FROM resets r JOIN users u ON u.id = r.user_id
              WHERE r.token_hash = ? AND r.used_at IS NULL AND r.expires_at > ? AND u.status = 'active' AND u.role = 'member'",
             [hash('sha256', $token), now()])->fetch();
    return $row ?: null;
}

/* ---------- Owner setup code (proves you control the hosting account) ---------- */
function admin_exists() { return (int)q("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() > 0; }
function setup_code() {
    $f = data_dir() . '/SETUP-CODE.txt';
    if (!file_exists($f)) {
        @file_put_contents($f, "Dropline owner setup code (enter it at /admin/ to create your owner login):\n" . strtoupper(bin2hex(random_bytes(5))) . "\n");
        @chmod($f, 0600);
    }
    $lines = @file($f, FILE_IGNORE_NEW_LINES) ?: [];
    return trim($lines[1] ?? '');
}

require_once __DIR__ . '/sites.php';
require_once __DIR__ . '/ads.php';
require_once __DIR__ . '/render.php';
require_once __DIR__ . '/layout.php';
