<?php

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/OtpController.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrfToken();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $countryCode = trim($_POST['country_code'] ?? '');
    $phoneNumber = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    /*
     * NAME VALIDATION
     * Allows letters, spaces, hyphens and apostrophes.
     */
    if (!preg_match("/^[\p{L}][\p{L}\s'-]*$/u", $name)) {

        $error = 'Name can contain letters, spaces, hyphens and apostrophes only.';

    /*
     * EMAIL
     */
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = 'Please enter a valid email address.';

    /*
     * COUNTRY CODE
     */
    } elseif ($countryCode === '') {

        $error = 'Please select your country code.';

    /*
     * PHONE
     */
    } elseif (
        $countryCode === '+977'
        && !preg_match('/^9[78][0-9]{8}$/', $phoneNumber)
    ) {

        $error = 'Nepal phone numbers must contain 10 digits and begin with 97 or 98.';

    } elseif (!preg_match('/^[0-9]{7,15}$/', $phoneNumber)) {

        $error = 'Phone number must contain 7 to 15 digits.';

    /*
     * PASSWORD LENGTH
     */
    } elseif (strlen($password) < 8) {

        $error = 'Password must contain at least 8 characters.';

    /*
     * UPPERCASE
     */
    } elseif (!preg_match('/[A-Z]/', $password)) {

        $error = 'Password must contain at least one uppercase letter.';

    /*
     * LOWERCASE
     */
    } elseif (!preg_match('/[a-z]/', $password)) {

        $error = 'Password must contain at least one lowercase letter.';

    /*
     * NUMBER
     */
    } elseif (!preg_match('/[0-9]/', $password)) {

        $error = 'Password must contain at least one number.';

    /*
     * SPECIAL CHARACTER
     */
    } elseif (!preg_match('/[^A-Za-z0-9]/', $password)) {

        $error = 'Password must contain at least one special character.';

    /*
     * CONFIRM PASSWORD
     */
    } elseif ($password !== $confirmPassword) {

        $error = 'Passwords do not match.';

    } elseif (
        $gender !== ''
        && !in_array(
            $gender,
            ['Male', 'Female', 'Other', 'Prefer not to say'],
            true
        )
    ) {

        $error = 'Please select a valid gender option.';

    } else {

        $phone = $countryCode . ' ' . $phoneNumber;

        $controller = new AuthController();

        if ($controller->emailExists($email)) {
            $error = 'An account with this email already exists.';
        } else {
            $registration = [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'address' => $address,
                'gender' => $gender !== '' ? $gender : null,
                // Store only the password hash in the session, never the plaintext password.
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            ];

            $otpResult = (new OtpController())->sendRegistrationOtp($registration);

            if ($otpResult['success']) {
                header('Location: /views/auth/verify-registration-otp.php');
                exit;
            }

            $error = $otpResult['message'];
        }
    }
}

require __DIR__ . '/views/auth/register.php';