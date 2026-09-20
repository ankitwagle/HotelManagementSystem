<?php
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
    session_start();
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
define('HOTEL_ADDRESS', '');
define('HOTEL_LATITUDE', '');
define('HOTEL_LONGITUDE', '');
define('HOTEL_MAP_URL', '');
define('HOTEL_PHONE', '');
define('HOTEL_EMAIL', '');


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