<?php

namespace App\Support\Health;

/**
 * One readiness check. The detail is short and plain and never holds a secret: keys and passwords are
 * reported as "set" / "missing" only.
 */
final class CheckResult
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const INFO = 'info';

    /** @param 'ok'|'warn'|'fail'|'info' $status */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $status,
        public readonly string $detail,
        public readonly ?string $fix = null,
    ) {}

    /** @return array{key: string, label: string, status: string, detail: string, fix: string|null} */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'status' => $this->status,
            'detail' => $this->detail,
            'fix' => $this->fix,
        ];
    }
}
