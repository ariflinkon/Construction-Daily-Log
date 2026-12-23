<?php

namespace App\Support;

use Illuminate\Contracts\Debug\ShouldntReport;
use RuntimeException;

/**
 * A refusal with a code that never changes and a message in both languages (lang/{bn,en}/errors.php).
 * The web pages and the API show the same one.
 */
final class ApiException extends RuntimeException implements ShouldntReport
{
    /** Code => HTTP status. docs/openapi.yaml lists the same codes, and a test compares the two. */
    public const CODES = [
        'UNAUTHENTICATED' => 401, 'SESSION_ENDED' => 401, 'TOKEN_REUSED' => 401, 'BAD_SIGNATURE' => 401,
        'INVALID_GRANT' => 400, 'IDEMPOTENCY_KEY_REQUIRED' => 400, 'BAD_CURSOR' => 400,
        'FORBIDDEN' => 403, 'READ_ONLY' => 403, 'SUSPENDED' => 403, 'PLATFORM_NOT_ALLOWED' => 403, 'FEATURE_NOT_IN_PLAN' => 403, 'CSRF' => 403,
        'NO_COMPANY' => 403, 'CONSENT_REQUIRED' => 403,
        'NOT_FOUND' => 404, 'METHOD_NOT_ALLOWED' => 405,
        'CONFLICT' => 409, 'LOG_EXISTS' => 409, 'LOG_LOCKED' => 409, 'RECORD_LOCKED' => 409, 'IN_USE' => 409, 'WRONG_STATE' => 409, 'REQUEST_IN_PROGRESS' => 409, 'UPLOAD_INCOMPLETE' => 409, 'NOT_READY' => 409,
        'GONE' => 410, 'PAYLOAD_TOO_LARGE' => 413,
        'VALIDATION_FAILED' => 422, 'IDEMPOTENCY_MISMATCH' => 422, 'NOTHING_TO_PROCESS' => 422, 'WRONG_CHECKSUM' => 422, 'WRONG_FILE_TYPE' => 422,
        'FILE_TOO_LARGE' => 422, 'VOICE_TOO_LONG' => 422, 'NO_APPROVED_LOGS' => 422, 'EMPTY_LOG' => 422,
        'USER_LIMIT_REACHED' => 422, 'PROJECT_LIMIT_REACHED' => 422, 'PHOTO_LIMIT_REACHED' => 422, 'VOICE_NOTE_LIMIT_REACHED' => 422, 'STORAGE_FULL' => 422,
        'AI_QUOTA_REACHED' => 422, 'VOICE_QUOTA_REACHED' => 422, 'REPROCESS_LIMIT_REACHED' => 422, 'DEVICE_LIMIT_REACHED' => 422, 'DEVICE_IN_USE' => 409, 'DEVICE_RELEASE_LIMIT' => 429,
        'RATE_LIMITED' => 429, 'SERVER_ERROR' => 500, 'AI_OFF' => 503, 'MAIN_SITE_SILENT' => 503, 'MAINTENANCE' => 503,
    ];

    /** @param array<string, mixed> $details */
    public function __construct(public readonly string $errorCode, public readonly array $details = [])
    {
        parent::__construct($errorCode);
    }

    public function status(): int
    {
        return self::CODES[$this->errorCode];
    }

    public function text(?string $locale = null): string
    {
        $values = array_filter($this->details, 'is_scalar');

        return (string) __("errors.{$this->errorCode}", $values, $locale);
    }

    /** @return array{code: string, message: string, message_bn: string, details: object} */
    public function body(): array
    {
        return ['code' => $this->errorCode, 'message' => $this->text('en'), 'message_bn' => $this->text('bn'), 'details' => (object) $this->details];
    }
}
