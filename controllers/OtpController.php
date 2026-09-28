<?php

require_once __DIR__ . '/../services/MailService.php';

class OtpController
{
    private const OTP_LIFETIME = 60;
    private const MAX_ATTEMPTS = 5;
    private const RESEND_COOLDOWN = 60;

    private MailService $mailService;

    public function __construct()
    {
        $this->mailService = new MailService();
    }

    public function sendLoginOtp(
        int $userId,
        string $email,
        string $name,
        bool $isResend = false
    ): array {
        if ($isResend) {
            $remaining = $this->getCooldownRemaining('login_otp_last_sent');

            if ($remaining > 0) {
                return [
                    'success' => false,
                    'message' => 'Please wait ' . $remaining . ' seconds before requesting another code.'
                ];
            }
        }

        $otpCode = $this->generateOtp();

        $this->clearLoginOtpSession();
        $_SESSION['login_otp_hash'] = password_hash($otpCode, PASSWORD_DEFAULT);
        $_SESSION['login_otp_user_id'] = $userId;
        $_SESSION['login_otp_expires'] = time() + self::OTP_LIFETIME;
        $_SESSION['login_otp_attempts'] = 0;

        $sent = $this->sendEmail(
            $email,
            $name,
            'Your LuxeStay Login Verification Code',
            'LuxeStay Login Verification',
            'To complete your login, please use the following verification code:',
            $otpCode
        );

        if (!$sent) {
            $this->clearLoginOtpSession();
            return [
                'success' => false,
                'message' => 'Unable to send OTP email.'
            ];
        }

        $_SESSION['login_otp_last_sent'] = time();

        return [
            'success' => true,
            'message' => 'Verification code sent successfully.'
        ];
    }

    public function sendRegistrationOtp(
        array $registration,
        bool $isResend = false
    ): array {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if ($isResend) {
            $remaining = $this->getCooldownRemaining('registration_otp_last_sent');

            if ($remaining > 0) {
                return [
                    'success' => false,
                    'message' => 'Please wait ' . $remaining . ' seconds before requesting another code.'
                ];
            }
        }

        if (
            empty($registration['email'])
            || empty($registration['name'])
            || empty($registration['password_hash'])
        ) {
            return [
                'success' => false,
                'message' => 'Registration information is incomplete.'
            ];
        }

        $otpCode = $this->generateOtp();

        $this->clearRegistrationOtpSession();

        $_SESSION['pending_registration'] = $registration;
        $_SESSION['registration_otp_hash'] = password_hash(
            $otpCode,
            PASSWORD_DEFAULT
        );
        $_SESSION['registration_otp_expires'] = time() + self::OTP_LIFETIME;
        $_SESSION['registration_otp_attempts'] = 0;

        $sent = $this->sendEmail(
            $registration['email'],
            $registration['name'],
            'Your LuxeStay Registration Verification Code',
            'LuxeStay Registration Verification',
            'To complete your LuxeStay account registration, please use the following verification code:',
            $otpCode
        );

        if (!$sent) {
            $this->clearRegistrationOtpSession();
            return [
                'success' => false,
                'message' => 'Unable to send OTP email.'
            ];
        }

        $_SESSION['registration_otp_last_sent'] = time();

        return [
            'success' => true,
            'message' => 'Verification code sent successfully.'
        ];
    }

    public function sendPasswordResetOtp(
        int $userId,
        string $email,
        string $name,
        bool $isResend = false
    ): array {
        if ($isResend) {
            $remaining = $this->getCooldownRemaining('password_reset_otp_last_sent');

            if ($remaining > 0) {
                return [
                    'success' => false,
                    'message' => 'Please wait ' . $remaining . ' seconds before requesting another code.'
                ];
            }
        }

        $otpCode = $this->generateOtp();

        $this->clearPasswordResetSession();
        unset($_SESSION['password_reset_authorized']);

        $_SESSION['password_reset_otp_hash'] = password_hash(
            $otpCode,
            PASSWORD_DEFAULT
        );
        $_SESSION['password_reset_user_id'] = $userId;
        $_SESSION['password_reset_expires'] = time() + self::OTP_LIFETIME;
        $_SESSION['password_reset_attempts'] = 0;

        $sent = $this->sendEmail(
            $email,
            $name,
            'Your LuxeStay Password Reset Code',
            'LuxeStay Password Reset',
            'To reset your LuxeStay password, please use the following verification code:',
            $otpCode
        );

        if (!$sent) {
            $this->clearPasswordResetSession();
            return [
                'success' => false,
                'message' => 'Unable to send OTP email.'
            ];
        }

        $_SESSION['password_reset_otp_last_sent'] = time();

        return [
            'success' => true,
            'message' => 'Verification code sent successfully.'
        ];
    }

    public function verifyLoginOtp(int $userId, string $otpCode): bool
    {
        return $this->verifySessionOtp(
            'login_otp',
            $userId,
            $otpCode,
            true
        );
    }

    public function verifyRegistrationOtp(string $email, string $otpCode): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (
            empty($_SESSION['pending_registration'])
            || strcasecmp(
                (string) ($_SESSION['pending_registration']['email'] ?? ''),
                trim($email)
            ) !== 0
        ) {
            return false;
        }

        return $this->verifySessionOtp(
            'registration_otp',
            null,
            $otpCode,
            false
        );
    }

    public function verifyPasswordResetOtp(int $userId, string $otpCode): bool
    {
        return $this->verifySessionOtp(
            'password_reset_otp',
            $userId,
            $otpCode,
            true
        );
    }

    public function getPendingRegistration(): ?array
    {
        $registration = $_SESSION['pending_registration'] ?? null;

        return is_array($registration) ? $registration : null;
    }

    public function clearRegistrationSession(): void
    {
        $this->clearRegistrationOtpSession();
        unset($_SESSION['registration_otp_last_sent']);
    }

    private function verifySessionOtp(
        string $prefix,
        ?int $userId,
        string $otpCode,
        bool $checkUserId
    ): bool {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $hashKey = $prefix . '_hash';
        $expiresKey = $prefix . '_expires';
        $attemptsKey = $prefix . '_attempts';
        $userKey = $prefix . '_user_id';

        if (
            empty($_SESSION[$hashKey])
            || empty($_SESSION[$expiresKey])
            || !isset($_SESSION[$attemptsKey])
        ) {
            return false;
        }

        if (
            $checkUserId
            && (
                !isset($_SESSION[$userKey])
                || (int) $_SESSION[$userKey] !== $userId
            )
        ) {
            return false;
        }

        if ((int) $_SESSION[$expiresKey] < time()) {
            $this->clearOtpSessionByPrefix($prefix);
            return false;
        }

        if ((int) $_SESSION[$attemptsKey] >= self::MAX_ATTEMPTS) {
            $this->clearOtpSessionByPrefix($prefix);
            return false;
        }

        if (password_verify(trim($otpCode), (string) $_SESSION[$hashKey])) {
            $this->clearOtpSessionByPrefix($prefix);
            return true;
        }

        $_SESSION[$attemptsKey]++;

        if ((int) $_SESSION[$attemptsKey] >= self::MAX_ATTEMPTS) {
            $this->clearOtpSessionByPrefix($prefix);
        }

        return false;
    }

    private function clearOtpSessionByPrefix(string $prefix): void
    {
        unset(
            $_SESSION[$prefix . '_hash'],
            $_SESSION[$prefix . '_user_id'],
            $_SESSION[$prefix . '_expires'],
            $_SESSION[$prefix . '_attempts']
        );
    }

    private function clearLoginOtpSession(): void
    {
        $this->clearOtpSessionByPrefix('login_otp');
    }

    private function clearRegistrationOtpSession(): void
    {
        $this->clearOtpSessionByPrefix('registration_otp');
        unset($_SESSION['pending_registration']);
    }

    private function clearPasswordResetSession(): void
    {
        unset(
            $_SESSION['password_reset_otp_hash'],
            $_SESSION['password_reset_user_id'],
            $_SESSION['password_reset_expires'],
            $_SESSION['password_reset_attempts']
        );
    }

    private function getCooldownRemaining(string $sessionKey): int
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $lastSent = (int) ($_SESSION[$sessionKey] ?? 0);

        return max(0, self::RESEND_COOLDOWN - (time() - $lastSent));
    }

    private function generateOtp(): string
    {
        return (string) random_int(100000, 999999);
    }

    private function sendEmail(
        string $email,
        string $name,
        string $subject,
        string $heading,
        string $instruction,
        string $otpCode
    ): bool {
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');

        $body = "
            <div style='font-family: Arial, sans-serif; line-height: 1.6;'>
                <h2>{$heading}</h2>
                <p>Hello {$safeName},</p>
                <p>{$instruction}</p>
                <div style='
                    font-size: 32px;
                    font-weight: bold;
                    letter-spacing: 8px;
                    padding: 15px;
                    background: #f3f4f6;
                    display: inline-block;
                    border-radius: 8px;
                    color: #14213d;
                '>{$otpCode}</div>
                <p>This OTP expires in <strong>60 seconds</strong>.</p>
                <p>You have a maximum of <strong>5 verification attempts</strong>.</p>
                <p>Do not share this code with anyone.</p>
                <br>
                <p><strong>LuxeStay Hotel</strong></p>
            </div>
        ";

        return $this->mailService->send(
            $email,
            $name,
            $subject,
            $body
        );
    }
}
