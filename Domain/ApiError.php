<?php

namespace KimaiPlugin\DrehzettelBundle\Domain;

/**
 * An API failure a client can tell apart by its code, not by parsing text:
 *
 *   400 {"error": "Missing query parameter project.", "code": "missing_project"}
 *   404 {"error": "No active engagement ...", "code": "no_engagement"}
 */
final class ApiError extends \RuntimeException
{
    public const HTTP_BAD_REQUEST = 400;
    public const HTTP_FORBIDDEN = 403;
    public const HTTP_NOT_FOUND = 404;
    public const HTTP_CONFLICT = 409;
    public const HTTP_SERVICE_UNAVAILABLE = 503;

    public const MISSING_PROJECT = 'missing_project';
    public const INVALID_PROJECT = 'invalid_project';
    public const UNKNOWN_PROJECT = 'unknown_project';
    public const INVALID_USER = 'invalid_user';
    public const UNKNOWN_USER = 'unknown_user';
    public const UNKNOWN_ACTIVITY = 'unknown_activity';
    public const INVALID_ACTIVITY = 'invalid_activity';
    public const INVALID_DATE = 'invalid_date';
    public const NO_ENGAGEMENT = 'no_engagement';
    public const UNKNOWN_ENGAGEMENT = 'unknown_engagement';
    public const INVALID_JSON = 'invalid_json';
    public const INVALID_VALUE = 'invalid_value';
    public const FORBIDDEN = 'forbidden';
    public const NOTE_LOCKED = 'note_locked';
    public const INVALID_RULES = 'invalid_rules';
    public const UPDATE_PENDING = 'update_pending';

    private function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function badRequest(string $errorCode, string $message): self
    {
        return new self(self::HTTP_BAD_REQUEST, $errorCode, $message);
    }

    public static function notFound(string $errorCode, string $message): self
    {
        return new self(self::HTTP_NOT_FOUND, $errorCode, $message);
    }

    public static function forbidden(string $message): self
    {
        return new self(self::HTTP_FORBIDDEN, self::FORBIDDEN, $message);
    }

    public static function noteLocked(string $message): self
    {
        return new self(self::HTTP_FORBIDDEN, self::NOTE_LOCKED, $message);
    }

    public static function invalidRules(string $message): self
    {
        return new self(self::HTTP_CONFLICT, self::INVALID_RULES, $message);
    }

    public static function updatePending(string $message): self
    {
        return new self(self::HTTP_SERVICE_UNAVAILABLE, self::UPDATE_PENDING, $message);
    }

    /**
     * @return array{error: string, code: string}
     */
    public function body(): array
    {
        return ['error' => $this->getMessage(), 'code' => $this->errorCode];
    }
}
