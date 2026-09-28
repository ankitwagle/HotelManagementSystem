<?php

require_once __DIR__ . '/../models/User.php';

class AuthController
{
    private User $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    public function login(
        string $email,
        string $password
    ): array {

        $result = $this->authenticateCredentials(
            $email,
            $password
        );

        if (!$result['success']) {
            return $result;
        }

        $this->completeLogin($result['user']);

        return [
            'success' => true
        ];
    }

    public function authenticateCredentials(
        string $email,
        string $password
    ): array {

        $user = $this->userModel->findByEmail($email);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'Invalid email or password.'
            ];
        }

        if (!password_verify($password, $user['password'])) {
            return [
                'success' => false,
                'message' => 'Invalid email or password.'
            ];
        }

        return [
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'name' => $user['name'],
                'email' => $user['email'],
                'role' => $user['role']
            ]
        ];
    }

    public function completeLogin(array $user): void
    {
        session_regenerate_id(true);

        $_SESSION['user'] = [
            'id' => $user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role']
        ];
    }

    public function getUserModelForRegistrationCheck(string $email): ?array
    {
        return $this->userModel->findByEmail($email);
    }

    public function emailExists(string $email): bool
    {
        return $this->userModel->findByEmail($email) !== null;
    }

    /**
     * Create a guest account after email registration OTP verification.
     * The password is already hashed before it is stored in the session.
     */
    public function registerVerified(
        string $name,
        string $email,
        string $phone,
        string $address,
        string $passwordHash,
        ?string $gender = null
    ): array {
        if ($this->userModel->findByEmail($email)) {
            return [
                'success' => false,
                'message' => 'An account with this email already exists.'
            ];
        }

        $id = $this->userModel->createWithPasswordHash(
            $name,
            $email,
            $phone,
            $address,
            $passwordHash,
            $gender
        );

        $user = $this->userModel->findById($id);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'Unable to create the account.'
            ];
        }

        $this->completeLogin($user);

        return [
            'success' => true
        ];
    }

    public function logout(): void
    {
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {

            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params["path"],
                $params["domain"],
                $params["secure"],
                $params["httponly"]
            );
        }

        session_destroy();
    }
}