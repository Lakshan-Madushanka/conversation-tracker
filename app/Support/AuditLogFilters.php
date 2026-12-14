<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The filters chosen on the audit viewer, normalised once so the query, the
 * page props and the address agree about what was understood.
 *
 * An unknown actor, action or subject is ignored rather than rejected, so a
 * stale bookmark still opens the viewer instead of failing.
 */
final readonly class AuditLogFilters
{
    private function __construct(
        private string $search,
        private ?AuditActorType $actor,
        private ?AuditAction $action,
        private ?string $subject,
        private ?CarbonImmutable $from,
        private ?CarbonImmutable $to,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public static function fromArray(array $input): self
    {
        return new self(
            self::readSearch($input['q'] ?? null),
            self::readActor($input['actor'] ?? null),
            self::readAction($input['action'] ?? null),
            self::readSubject($input['subject'] ?? null),
            self::readDate($input['from'] ?? null),
            self::readDate($input['to'] ?? null),
        );
    }

    public function search(): string
    {
        return $this->search;
    }

    public function actor(): ?AuditActorType
    {
        return $this->actor;
    }

    public function action(): ?AuditAction
    {
        return $this->action;
    }

    public function subject(): ?string
    {
        return $this->subject;
    }

    public function from(): ?CarbonImmutable
    {
        return $this->from;
    }

    public function to(): ?CarbonImmutable
    {
        return $this->to;
    }

    public function hasSearch(): bool
    {
        return $this->search !== '';
    }

    /**
     * The state the browser works with, so a filter the server ignored is not
     * shown as though it had been applied.
     *
     * @return array{q: string, actor: string|null, action: string|null, subject: string|null, from: string|null, to: string|null}
     */
    public function toArray(): array
    {
        return [
            'q' => $this->search,
            'actor' => $this->actor?->value,
            'action' => $this->action?->value,
            'subject' => $this->subject,
            'from' => $this->from?->toDateString(),
            'to' => $this->to?->toDateString(),
        ];
    }

    private static function readSearch(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $search = trim((string) preg_replace('/\s+/u', ' ', $value));

        return mb_substr($search, 0, SearchText::MAX_LENGTH);
    }

    private static function readActor(mixed $value): ?AuditActorType
    {
        return is_string($value) ? AuditActorType::tryFrom($value) : null;
    }

    private static function readAction(mixed $value): ?AuditAction
    {
        return is_string($value) ? AuditAction::tryFrom($value) : null;
    }

    private static function readSubject(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return mb_substr($value, 0, 191);
    }

    private static function readDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');
        } catch (Throwable) {
            return null;
        }

        return $date->format('Y-m-d') === $value ? $date->startOfDay() : null;
    }
}
