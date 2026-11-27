<?php
// Shared helpers: session, login guard, CSRF protection, escaping, flash messages.

require_once __DIR__ . "/db.php";

/**
 * Sessions are stored in MongoDB (collection "sessions"), not in files.
 * Needed on Vercel/serverless: every request can hit a different container,
 * so file sessions would randomly log users out. Expired rows are removed by
 * the TTL index created in database/setup.php.
 */
class MongoSessionHandler implements SessionHandlerInterface, SessionIdInterface, SessionUpdateTimestampHandlerInterface {
    private $lifetime;
    public function __construct($lifetime) { $this->lifetime = $lifetime; }
    public function open($path, $name): bool { return true; }
    public function close(): bool { return true; }
    public function read($id): string|false {
        $row = col('sessions')->findOne(['_id' => (string)$id, 'expires_at' => ['$gt' => now()]]);
        return $row ? (string)$row['data'] : '';
    }
    public function write($id, $data): bool {
        $expires = new MongoDB\BSON\UTCDateTime((time() + $this->lifetime) * 1000);
        col('sessions')->updateOne(['_id' => (string)$id],
            ['$set' => ['data' => $data, 'expires_at' => $expires]], ['upsert' => true]);
        return true;
    }
    public function destroy($id): bool {
        col('sessions')->deleteOne(['_id' => (string)$id]);
        return true;
    }
    public function gc($max_lifetime): int|false { return 0; }   // TTL index cleans up
    public function create_sid(): string { return bin2hex(random_bytes(32)); }
    /** Strict mode: only accept ids that exist and are not expired. */
    public function validateId($id): bool {
        return col('sessions')->countDocuments(['_id' => (string)$id, 'expires_at' => ['$gt' => now()]], ['limit' => 1]) > 0;
    }
    public function updateTimestamp($id, $data): bool { return $this->write($id, $data); }
}

if (session_status() === PHP_SESSION_NONE) {
    $lifetime = 60 * 60 * 24;   // 24 hours
    // Behind Vercel's proxy the original scheme is in X-Forwarded-Proto.
    $https = (($_SERVER['HTTPS'] ?? '') === 'on') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    session_set_save_handler(new MongoSessionHandler($lifetime), true);
    session_start();
}

/** HTML-escape a value for output. */
function e($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

/** A POSTed value as a trimmed string ("" if missing or not a string, e.g. an injected array). */
function post_str($key, $trim = true) {
    $v = $_POST[$key] ?? "";
    if (!is_string($v)) return "";
    return $trim ? trim($v) : $v;
}

/** Redirect and stop. */
function redirect($url) {
    header("Location: " . $url);
    exit;
}

/**
 * Make sure a user is logged in (optionally with a given role).
 * Re-reads the user from the DB on every request so deactivated,
 * deleted or role-changed accounts are logged out immediately.
 * Returns the user row.
 */
function require_login($role = null) {
    if (empty($_SESSION['uid'])) {
        redirect("login.php");
    }

    $user = find_one('users', ['_id' => (int)$_SESSION['uid']],
                     ['projection' => ['role' => 1, 'first_name' => 1, 'last_name' => 1, 'email' => 1, 'is_active' => 1]]);

    if (!$user || (int)$user['is_active'] !== 1) {
        logout_user();
        redirect("login.php");
    }

    $_SESSION['role'] = $user['role'];

    if ($role !== null && $user['role'] !== $role) {
        redirect(dashboard_for($user['role']));
    }
    return $user;
}

/** Dashboard page for a role. */
function dashboard_for($role) {
    if ($role === 'admin')  return "admin.php";
    if ($role === 'mentor') return "mentor.php";
    return "learner.php";
}

/** Log the user in (new session id prevents session fixation). */
function login_user($id, $role) {
    session_regenerate_id(true);
    $_SESSION['uid']  = (int)$id;
    $_SESSION['role'] = $role;
}

/** Fully destroy the session and its cookie. */
function logout_user() {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $p = session_get_cookie_params();
        setcookie(session_name(), "", time() - 42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
    }
    session_destroy();
}

/* ---------- CSRF ---------- */

function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Hidden input to put inside every POST form. */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Stop the request if the POST does not carry a valid CSRF token. */
function verify_csrf() {
    $sent = $_POST['csrf_token'] ?? "";
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        die("Invalid or expired form. Please go back, refresh the page and try again.");
    }
}

/* ---------- Flash messages (survive one redirect) ---------- */

function flash($type, $text) {
    $_SESSION['flash'][$type] = $text;
}

function take_flash($type) {
    $text = $_SESSION['flash'][$type] ?? "";
    unset($_SESSION['flash'][$type]);
    return $text;
}

/** Global announcement posted by the admin (empty string if none). */
function global_notice() {
    $row = col('settings')->findOne(['_id' => 'global_notice']);
    return $row ? trim((string)$row['value']) : "";
}
