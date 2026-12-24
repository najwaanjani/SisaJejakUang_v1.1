<?php
declare(strict_types=1);

/**
 * Helper perlindungan CSRF berbasis sesi untuk seluruh endpoint API mutasi.
 */
final class CsrfGuard
{
    /**
     * Memastikan token CSRF sesi tersedia dan mengembalikannya.
     */
    public static function token(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Memeriksa apakah token CSRF pada request mutasi valid.
     *
     * @param array<string, mixed>|null $input Payload JSON/POST opsional
     */
    public static function isValid(?array $input = null): bool
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        $headerToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $bodyToken = '';
        if (is_array($input) && isset($input['_token']) && is_string($input['_token'])) {
            $bodyToken = $input['_token'];
        } elseif (isset($_POST['_token']) && is_string($_POST['_token'])) {
            $bodyToken = $_POST['_token'];
        }

        $provided = $headerToken !== '' ? $headerToken : $bodyToken;
        $sessionToken = isset($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])
            ? $_SESSION['csrf_token']
            : '';

        return $sessionToken !== '' && $provided !== '' && hash_equals($sessionToken, $provided);
    }

    /**
     * Memvalidasi token CSRF pada request mutasi (POST, PUT, PATCH, DELETE).
     *
     * @param array<string, mixed>|null $input Payload JSON/POST opsional
     */
    public static function requireValid(?array $input = null): void
    {
        if (!self::isValid($input)) {
            http_response_code(419);
            echo json_encode([
                'status' => 'error',
                'message' => 'Token keamanan (CSRF) tidak valid atau sesi kedaluwarsa. Muat ulang halaman dan coba lagi.',
            ]);
            exit;
        }
    }
}
