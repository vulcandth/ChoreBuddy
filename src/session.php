<?php

declare(strict_types=1);

/**
 * Determines whether the current request is already using HTTPS.
 */
function requestIsSecure(): bool
{
    $https = $_SERVER['HTTPS'] ?? null;
    if (!empty($https) && strtolower((string) $https) !== 'off') {
        return true;
    }

    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }

    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? null;
    if ($forwardedProto !== null && strtolower((string) $forwardedProto) === 'https') {
        return true;
    }

    if (isset($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') {
        return true;
    }

    return false;
}

/**
 * Returns true when HTTPS should be enforced for the current request context.
 */
function shouldForceHttps(): bool
{
    if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server' || PHP_SAPI === 'phpdbg') {
        return false;
    }

    if (getenv('CHOREBUDDY_ALLOW_HTTP') === '1') {
        return false;
    }

    $host = $_SERVER['HTTP_HOST'] ?? '';

    if ($host === '' || preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/i', $host) === 1) {
        return false;
    }

    return true;
}

/**
 * Forces HTTPS usage when required and adds HSTS headers on secure requests.
 */
function enforceHttps(): void
{
    static $enforced = false;

    if ($enforced || !shouldForceHttps()) {
        return;
    }

    $enforced = true;

    if (!requestIsSecure()) {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        if ($host === '') {
            return;
        }

        header('Location: https://' . $host . $uri, true, 301);
        exit;
    }

    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

enforceHttps();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/helpers.php';

const SESSION_TIMEOUT_SECONDS = 1800;

/**
 * Derives the base URL pointing to the /public folder for consistent links.
 */
function appBaseUrl(): string
{
    static $baseUrl = null;

    if ($baseUrl !== null) {
        return $baseUrl;
    }

    $scriptName = $_SERVER['SCRIPT_NAME'] ?? ''; // if not set, assume root
    $publicPos = strpos($scriptName, '/public/');

    if ($publicPos !== false) { // found /public/ in the path
        $baseUrl = substr($scriptName, 0, $publicPos + strlen('/public')); // take everything up to and including /public but not the trailing /
    } else {
        $baseUrl = '';
    }

    // Remove trailing slash
    return rtrim($baseUrl, '/');
}

/**
 * Builds an absolute path (relative to document root) for internal navigation.
 */
function appUrl(string $path = ''): string
{
    $base = appBaseUrl();

    if ($path === '') { // if no path, return base URL
        return $base !== '' ? $base : '/';
    }

    $normalized = '/' . ltrim($path, '/'); // ensure path starts with a single slash

    if ($base === '') { // if base is root, return normalized path
        return $normalized;
    }

    return rtrim($base, '/') . $normalized; // concatenate base and path
}

function clearSessionData(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) { // clear session cookie
        $params = session_get_cookie_params();
        setcookie( // clear cookie
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy(); // destroy session data
}

/**
 * Logs out the user by clearing session data and redirects to login.php.
 */
function logoutAndRedirect(string $status = ''): void
{
    clearSessionData();

    $target = 'login.php';
    if ($status !== '') {
        $target .= (strpos($target, '?') === false ? '?' : '&') . 'status=' . urlencode($status);
    }

    header('Location: ' . appUrl($target));
    exit;
}

/**
 * Returns true if a user_id is stored in the session.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']) && is_numeric($_SESSION['user_id']);
}

/**
 * Returns current user details from the session, or null if not logged in.
 */
function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'user_id' => (int) ($_SESSION['user_id'] ?? 0),
        'username' => $_SESSION['username'] ?? null,
        'role' => $_SESSION['role'] ?? null,
        'family_id' => $_SESSION['family_id'] ?? null,
    ];
}

/**
 * Enforces session validity, including timeout and account active status.
 * Logs out and redirects if session is invalid.
 */
function enforceSessionState(): void
{
    // Prevent multiple checks in the same request to avoid redundant DB queries
    static $checked = false;

    if ($checked || !isLoggedIn()) { // skip if already checked or not logged in
        return;
    }

    $checked = true; // mark as checked for this request
    $now = time();
    $lastActivity = (int) ($_SESSION['last_activity'] ?? $now); // default to now if not set

    if (($now - $lastActivity) > SESSION_TIMEOUT_SECONDS) { // check for timeout
        logoutAndRedirect('timeout');
    }

    $_SESSION['last_activity'] = $now; // update last activity timestamp

    $user = null;

    try { // fetch latest user data from DB
        $pdo = chorebuddyDb();
        $stmt = $pdo->prepare('SELECT user_id, username, role, family_id, is_active FROM users WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => (int) $_SESSION['user_id']]);
        $user = $stmt->fetch();
    } catch (\Throwable $e) {
        error_log('Session refresh failed: ' . $e->getMessage());
        logoutAndRedirect('session');
    }

    if (!$user || !(int) ($user['is_active'] ?? 0)) { // user missing or deactivated
        logoutAndRedirect('account');
    }

    $_SESSION['username'] = $user['username']; // update session username
    $_SESSION['role'] = $user['role']; // update session role
    $_SESSION['family_id'] = $user['family_id'] !== null ? (int) $user['family_id'] : null; // update family ID
}

/**
 * Redirects to login.php when the user is not authenticated.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) { // if not logged in
        header('Location: ' . appUrl('login.php'));
        exit;
    }
}

function isAdmin(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? null) === 'admin';
}

function isFamilyOwner(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? null) === 'family_owner';
}

/**
 * Returns true if the current user is a family manager or owner.
 */
function isFamilyManager(): bool
{
    if (!isLoggedIn()) {
        return false;
    }

    $role = $_SESSION['role'] ?? null;

    return $role === 'family_manager' || $role === 'family_owner';
}

/**
 * Returns true if the current user is a member.
 */
function isMember(): bool
{
    return isLoggedIn() && ($_SESSION['role'] ?? null) === 'member';
}

/**
 * Returns true if the current user is a family role (member/manager/owner).
 */
function isFamilyRole(): bool
{
    if (!isLoggedIn()) {
        return false;
    }

    return in_array($_SESSION['role'] ?? null, ['member', 'family_manager', 'family_owner'], true);
}

/**
 * Returns the default redirect path after a successful login/registration.
 */
function defaultPostAuthPath(array $user): string
{
    $role = $user['role'] ?? null;
    $familyId = $user['family_id'] ?? null;

    if ($familyId === null && in_array($role, ['member', 'family_manager', 'family_owner'], true)) {
        return appUrl('family_create.php');
    }

    return appUrl('family_dashboard.php');
}

/**
 * Populates the session with the provided user record.
 */
function establishUserSession(array $user): void
{
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int) ($user['user_id'] ?? 0);
    $_SESSION['username'] = $user['username'] ?? null;
    $_SESSION['role'] = $user['role'] ?? null;
    $_SESSION['family_id'] = isset($user['family_id']) && $user['family_id'] !== null ? (int) $user['family_id'] : null;
    $_SESSION['last_activity'] = time();
}

/**
 * Helper that both establishes the session and yields the redirect target.
 */
function loginUser(array $user): string
{
    establishUserSession($user);

    return defaultPostAuthPath($user);
}

/**
 * Returns a human-readable label for a given role.
 */
function roleLabel(?string $role): string
{
    return match ($role) {
        'family_owner' => 'Family Owner',
        'family_manager' => 'Family Manager',
        'member' => 'Member',
        'admin' => 'Admin',
        default => ucfirst($role ?? 'member'),
    };
}

/**
 * Guard for admin-only routes.
 */
function requireAdmin(): void
{
    if (!isLoggedIn()) {
        header('Location: ' . appUrl('login.php'));
        exit;
    }

    if (!isAdmin()) {
        header('Location: ' . appUrl('not_authorized.php'));
        exit;
    }
}

/**
 * Guard for family roles (member/manager/owner) that require an attached family.
 */
function requireFamilyMember(): void
{
    requireLogin();

    if (!isFamilyRole()) {
        header('Location: ' . appUrl('not_authorized.php'));
        exit;
    }

    if (!array_key_exists('family_id', $_SESSION) || $_SESSION['family_id'] === null) {
        $target = isFamilyManager() ? 'family_create.php' : 'family_join.php';
        header('Location: ' . appUrl($target));
        exit;
    }
}

/**
* Guard for family managers.
*/
function requireFamilyManager(): void
{
    requireFamilyMember();

    if (!isFamilyManager()) {
        header('Location: ' . appUrl('not_authorized.php'));
        exit;
    }
}

/**
 * Guard for family owners.
 */
function requireFamilyOwner(): void
{
    requireFamilyMember();

    if (!isFamilyOwner()) {
        header('Location: ' . appUrl('not_authorized.php'));
        exit;
    }
}

/**
 * Guard for member-only routes.
 */
function requireMemberOnly(): void
{
    requireLogin();

    if (!isMember()) {
        header('Location: ' . appUrl('not_authorized.php'));
        exit;
    }
}

// call to enforce session state
enforceSessionState();

require_once __DIR__ . '/error_handler.php';
