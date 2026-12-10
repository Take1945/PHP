<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

set_exception_handler(function (Throwable $e): void {
    if (!$e instanceof ApiException) {
        error_log('[KemoGuard] ' . $e);
    }
    $status = $e instanceof ApiException ? $e->status : 500;
    $message = $e instanceof ApiException ? $e->getMessage() : 'サーバーエラーが発生しました。';
    if ($e instanceof PDOException) {
        $message = 'データベースに接続できません。config/database.php と MySQL の起動状態を確認してください。';
    }
    json_response(['ok' => false, 'error' => $message, 'errors' => $e instanceof ApiException ? $e->errors : []], $status);
});

final class ApiException extends RuntimeException
{
    public function __construct(string $message, public int $status = 400, public array $errors = [])
    {
        parent::__construct($message);
    }
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function request_method(): string
{
    return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
}

function allow_methods(string ...$methods): void
{
    if (!in_array(request_method(), $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        throw new ApiException('許可されていないメソッドです。', 405);
    }
}

/**
 * JSON ボディを読み込む。CSRF 対策として JSON 以外の更新リクエストは拒否する。
 */
function json_body(): array
{
    $mediaType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($mediaType !== 'application/json') {
        throw new ApiException('Content-Type は application/json を指定してください。', 415);
    }
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($data)) {
        throw new ApiException('リクエストの JSON が不正です。');
    }
    return $data;
}

function require_admin(): array
{
    $user = current_user();
    if (!$user || $user['role'] !== 'ADMIN') {
        throw new ApiException('この操作は自治体・鳥獣対策担当（管理者）のみ実行できます。画面右上の利用者切替で管理者を選択してください。', 403);
    }
    return $user;
}
