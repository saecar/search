<?php

namespace App\Services;

use App\Models\GoogleToken;
use App\Support\LogMasker;
use Google\Client as GoogleClient;
use Google\Service\Gmail as GoogleGmail;
use Google\Service\Gmail\Message as GmailMessage;
use Google\Service\Oauth2;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class GmailService
{
    /**
     * Optional fake sender callback for testing.
     *
     * @var (callable(GoogleToken, string, string, string, ?string): array{message_id: string, thread_id: string})|null
     */
    protected static $fakeSender = null;

    public function __construct(
        protected ?string $clientId = null,
        protected ?string $clientSecret = null,
        protected ?string $redirectUri = null
    ) {
        $this->clientId = $clientId ?: (string) config('services.google.client_id', '');
        $this->clientSecret = $clientSecret ?: (string) config('services.google.client_secret', '');
        $this->redirectUri = $redirectUri ?: (string) config('services.google.redirect_uri', '');
    }

    /**
     * Set a fake sender closure for testing.
     *
     * @param  (callable(GoogleToken, string, string, string, ?string): array{message_id: string, thread_id: string})|null  $callback
     */
    public static function fake(?callable $callback = null): void
    {
        self::$fakeSender = $callback ?: function (GoogleToken $token, string $to, string $sub, string $body, ?string $cv) {
            return [
                'message_id' => 'fake-msg-'.bin2hex(random_bytes(8)),
                'thread_id' => 'fake-thread-'.bin2hex(random_bytes(8)),
            ];
        };
    }

    /**
     * Clear the fake sender.
     */
    public static function stopFaking(): void
    {
        self::$fakeSender = null;
    }

    /**
     * Resolve configured vs effective outreach mode and emit a warning when they differ.
     *
     * @return array{configured_mode: string, effective_mode: string, warning: string|null}
     */
    public function resolveOutreachMode(): array
    {
        $configuredMode = strtolower(trim((string) config('automation.mode', 'dry_run')));
        $validModes = ['dry_run', 'allowlist', 'live'];

        if (! in_array($configuredMode, $validModes, true)) {
            return [
                'configured_mode' => $configuredMode,
                'effective_mode' => 'dry_run',
                'warning' => "OUTREACH_MODE '{$configuredMode}' tidak dikenali. Sistem berjalan dalam mode 'dry_run' (simulasi aman).",
            ];
        }

        if ($configuredMode === 'live' && ! app()->isProduction()) {
            $env = (string) app()->environment();

            return [
                'configured_mode' => 'live',
                'effective_mode' => 'dry_run',
                'warning' => "OUTREACH_MODE disetel ke 'live', tetapi environment saat ini adalah '{$env}' (bukan 'production'). Mode efektif diturunkan ke 'dry_run'.",
            ];
        }

        return [
            'configured_mode' => $configuredMode,
            'effective_mode' => $configuredMode,
            'warning' => null,
        ];
    }

    /**
     * Generate OAuth URL for Google consent screen.
     */
    public function getAuthUrl(string $state = ''): string
    {
        $client = $this->createGoogleClient();
        $client->setScopes([
            GoogleGmail::GMAIL_SEND,
            'https://www.googleapis.com/auth/userinfo.email',
        ]);
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        if (! empty($state)) {
            $client->setState($state);
        }

        return $client->createAuthUrl();
    }

    /**
     * Exchange authorization code for token payload.
     *
     * @return array{access_token: string, refresh_token: ?string, expires_at: ?Carbon, email: ?string}
     */
    public function handleCallback(string $code): array
    {
        $client = $this->createGoogleClient();
        $token = $client->fetchAccessTokenWithAuthCode($code);

        if (isset($token['error'])) {
            throw new RuntimeException("Gagal menukar kode Google OAuth: {$token['error_description']}");
        }

        $accessToken = $token['access_token'] ?? '';
        $refreshToken = $token['refresh_token'] ?? null;
        $expiresIn = (int) ($token['expires_in'] ?? 3600);
        $expiresAt = Carbon::now()->addSeconds($expiresIn);

        // Fetch user email using oauth2 service
        $oauth2 = new Oauth2($client);
        $userInfo = $oauth2->userinfo->get();
        $email = $userInfo->getEmail();

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_at' => $expiresAt,
            'email' => $email,
        ];
    }

    /**
     * Revoke OAuth token via Google API.
     */
    public function revokeToken(GoogleToken $token): bool
    {
        if (self::$fakeSender !== null || app()->environment('testing', 'local')) {
            Log::info("Mock revoking Google token for user: {$token->user_id}");

            return true;
        }

        try {
            $client = $this->createGoogleClient();
            $tokenToRevoke = $token->refresh_token ?: $token->access_token;
            if ($tokenToRevoke) {
                return (bool) $client->revokeToken($tokenToRevoke);
            }
        } catch (\Throwable $e) {
            Log::warning("Gagal me-revoke Google token di Google API: {$e->getMessage()}");
        }

        return false;
    }

    /**
     * Send email via Gmail API with optional CV PDF attachment.
     *
     * @return array{message_id: string, thread_id: string}
     */
    public function sendOutreach(
        GoogleToken $token,
        string $toEmail,
        string $subject,
        string $body,
        ?string $cvAttachmentPath = null
    ): array {
        // If fake sender is registered (testing / dev without real credentials)
        if (self::$fakeSender !== null) {
            return (self::$fakeSender)($token, $toEmail, $subject, $body, $cvAttachmentPath);
        }

        // Strict safety check: prevent real sending in testing environment or with mock credentials
        $isMockToken = empty($token->access_token)
            || str_starts_with($token->access_token, 'fake-')
            || $token->access_token === 'mock-token';

        $isMockClient = empty($this->clientId)
            || $this->clientId === 'fake-client-id'
            || str_starts_with($this->clientId, 'fake-');

        if (app()->environment('testing') || $isMockToken || $isMockClient) {
            Log::info('SAFETY GUARD: Real email sending blocked (testing environment or mock credentials). Mock outreach simulated.', [
                'recipient' => LogMasker::maskEmail($toEmail),
            ]);

            return [
                'message_id' => 'mock-outreach-msg-'.bin2hex(random_bytes(8)),
                'thread_id' => 'mock-outreach-thread-'.bin2hex(random_bytes(8)),
            ];
        }

        $client = $this->createGoogleClient();
        $client->setAccessToken([
            'access_token' => $token->access_token,
            'refresh_token' => $token->refresh_token,
            'expires_in' => $token->expires_at ? max(0, Carbon::now()->diffInSeconds($token->expires_at, false)) : 0,
        ]);

        // Refresh token if expired
        if ($client->isAccessTokenExpired() && $token->refresh_token) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($token->refresh_token);
            if (! isset($newToken['error'])) {
                $token->update([
                    'access_token' => $newToken['access_token'],
                    'expires_at' => Carbon::now()->addSeconds((int) ($newToken['expires_in'] ?? 3600)),
                ]);
            } else {
                throw new RuntimeException("Gagal me-refresh Google OAuth token: {$newToken['error']}");
            }
        }

        $gmail = new GoogleGmail($client);

        $fromEmail = $token->google_email ?: $token->email;
        $rawMessage = $this->buildMimeMessage($toEmail, $subject, $body, $cvAttachmentPath, $fromEmail);

        // RFC 2822 message base64url encoded
        $encodedMessage = strtr(base64_encode($rawMessage), ['+' => '-', '/' => '_']);

        $message = new GmailMessage;
        $message->setRaw($encodedMessage);

        $sentMessage = $gmail->users_messages->send('me', $message);

        return [
            'message_id' => (string) $sentMessage->getId(),
            'thread_id' => (string) $sentMessage->getThreadId(),
        ];
    }

    protected function createGoogleClient(): GoogleClient
    {
        $client = new GoogleClient;
        $client->setClientId($this->clientId);
        $client->setClientSecret($this->clientSecret);
        $client->setRedirectUri($this->redirectUri);

        return $client;
    }

    /**
     * Build standard MIME multipart message with optional PDF attachment.
     */
    protected function buildMimeMessage(
        string $toEmail,
        string $subject,
        string $body,
        ?string $cvAttachmentPath = null,
        ?string $fromEmail = null
    ): string {
        $boundary = 'boundary_'.md5(uniqid((string) time(), true));

        $headers = [];
        if (! empty($fromEmail)) {
            $headers[] = "From: {$fromEmail}";
        }
        $headers[] = "To: {$toEmail}";
        $headers[] = 'Subject: =?UTF-8?B?'.base64_encode($subject).'?=';
        $headers[] = 'MIME-Version: 1.0';
        $headers[] = "Content-Type: multipart/mixed; boundary=\"{$boundary}\"";
        $headers[] = '';

        $message = implode("\r\n", $headers);

        // Body part
        $message .= "--{$boundary}\r\n";
        $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
        $message .= chunk_split(base64_encode($body))."\r\n";

        // CV Attachment part
        if ($cvAttachmentPath && file_exists($cvAttachmentPath)) {
            $fileName = basename($cvAttachmentPath);
            $fileData = file_get_contents($cvAttachmentPath);

            $message .= "--{$boundary}\r\n";
            $message .= "Content-Type: application/pdf; name=\"{$fileName}\"\r\n";
            $message .= "Content-Description: {$fileName}\r\n";
            $message .= "Content-Disposition: attachment; filename=\"{$fileName}\"\r\n";
            $message .= "Content-Transfer-Encoding: base64\r\n\r\n";
            $message .= chunk_split(base64_encode((string) $fileData))."\r\n";
        }

        $message .= "--{$boundary}--\r\n";

        return $message;
    }
}
