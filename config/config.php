<?php
date_default_timezone_set('Asia/Kathmandu');
require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();
/*
|--------------------------------------------------------------------------
| Session
|--------------------------------------------------------------------------
| Start the session only if one is not already active.
| This prevents "session already active" warnings.
*/

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}


/**
 * Return the current session CSRF token, creating it when needed.
 */
function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Verify a CSRF token on every state-changing POST request.
 */
function verifyCsrfToken(): void
{
    $token = (string) ($_POST['csrf_token'] ?? '');
    $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');

    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        exit('Invalid or expired security token. Please refresh the page and try again.');
    }
}


/*
|--------------------------------------------------------------------------
| Application Settings
|--------------------------------------------------------------------------
*/

define(
    'APP_NAME',
    'LuxeStay Hotel'
);

define(
    'BASE_URL',
    'http://localhost:8000'
);

define('HOTEL_NAME', 'LuxeStay Hotel');
define('HOTEL_CITY', 'Budhanilkantha, Kathmandu, Nepal');
define('HOTEL_ADDRESS', 'Budhanilkantha, Kathmandu, Nepal');
define('HOTEL_LATITUDE', '27.7766');
define('HOTEL_LONGITUDE', '85.3637');
define('HOTEL_MAP_URL', 'https://www.google.com/maps/search/?api=1&query=Budhanilkantha%2C+Kathmandu%2C+Nepal');
define('HOTEL_PHONE', '+977-9898989898');
define('HOTEL_EMAIL', 'contact@luxestay.com');


/*
|--------------------------------------------------------------------------
| Authentication Helpers
|--------------------------------------------------------------------------
*/

/**
 * Check whether a user is currently logged in.
 */
function isLoggedIn(): bool
{
    return isset($_SESSION['user'])
        && is_array($_SESSION['user'])
        && isset($_SESSION['user']['id']);
}


/**
 * Check whether the logged-in user is an administrator.
 */
function isAdmin(): bool
{
    return isLoggedIn()
        && isset($_SESSION['user']['role'])
        && in_array(
            $_SESSION['user']['role'],
            ['admin', 'ceo'],
            true
        );
}

function isCEO(): bool
{
    return isLoggedIn()
        && ($_SESSION['user']['role'] ?? '') === 'ceo';
}


/**
 * Require the user to be logged in.
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: /login.php');
        exit;
    }
}


/**
 * Require the user to be an administrator.
 */
function requireAdmin(): void
{
    if (!isAdmin()) {
        header('Location: /login.php');
        exit;
    }
}

function isOperationalAdmin(): bool
{
    return isLoggedIn()
        && ($_SESSION['user']['role'] ?? '') === 'admin';
}

function requireOperationalAdmin(): void
{
    if (!isOperationalAdmin()) {
        http_response_code(403);
        exit('Operational administrator access required.');
    }
}

function requireCEO(): void
{
    if (!isCEO()) {
        header('Location: /login.php');
        exit;
    }
}