<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\BillingEvent;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The one notice every billing and subscription event is delivered as.
 *
 * It goes out by email and into the learner's in-app inbox from a single content
 * builder, so the two channels cannot drift apart. The event decides the title,
 * the severity the UI styles by, and whether the notice also pins an alert; the
 * constructor carries only the values that change per delivery.
 *
 * Delivery is queued after the write that produced the event commits, so a
 * rolled-back change never notifies. Two paths send immediately instead, because
 * their whole point is that they cannot wait for a worker: the trial-ending
 * sweep, which stamps the account only once the notice really went, and the
 * admin price-sync failure alert, which fires when the queue is the suspect.
 */
final class BillingNotice extends Notification implements ShouldQueueAfterCommit
{
    /**
     * @param  list<string>  $changeLines  the plan edits a subscriber is being told about
     */
    public function __construct(
        public readonly BillingEvent $event,
        public readonly ?CarbonInterface $endsAt = null,
        public readonly ?CarbonInterface $renewsAt = null,
        public readonly ?string $planName = null,
        public readonly ?string $previousPlanName = null,
        public readonly ?int $amountCents = null,
        public readonly ?int $credits = null,
        public readonly ?string $invoiceId = null,
        public readonly ?int $planId = null,
        public readonly ?int $remainingSubscribers = null,
        public readonly ?string $failure = null,
        public readonly array $changeLines = [],
        public readonly ?string $recipientName = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $content = $this->content();
        $message = (new MailMessage)
            ->subject($content['title'])
            ->greeting('Hello, '.$this->greetingName($notifiable).'.');

        foreach ($content['lines'] as $line) {
            $message->line($line);
        }

        return $message->action($content['action']['label'], $content['action']['url']);
    }

    /**
     * @return array{
     *     type: string,
     *     title: string,
     *     lines: list<string>,
     *     action: array{label: string, url: string},
     *     variant: string,
     *     alert: bool,
     *     alert_key: string|null
     * }
     */
    public function toArray(object $notifiable): array
    {
        $content = $this->content();

        return [
            'type' => $this->event->value,
            'title' => $content['title'],
            'lines' => $content['lines'],
            'action' => $content['action'],
            'variant' => $this->event->variant()->value,
            'alert' => $this->event->isAlert(),
            'alert_key' => $this->alertKey(),
        ];
    }

    /**
     * The whole notice in the words both channels use.
     *
     * @return array{title: string, lines: list<string>, action: array{label: string, url: string}}
     */
    private function content(): array
    {
        return [
            'title' => $this->event->title(),
            'lines' => $this->lines(),
            'action' => $this->action(),
        ];
    }

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        return match ($this->event) {
            BillingEvent::TrialStarted => $this->present([
                $this->endsAt instanceof CarbonInterface
                    ? 'Your free Premium trial is active until '.$this->day($this->endsAt).'.'
                    : 'Your free Premium trial is active.',
                $this->credits === null ? null : $this->credits.' credits are available to spend now.',
                'Nothing is charged while the trial runs.',
            ]),

            BillingEvent::TrialEndingSoon => [
                'Your free trial ends on '.$this->day($this->endsAt).'.',
                'After that, Review and Progress lock until you subscribe. Your sessions, notebooks, Collections and export stay available.',
            ],

            BillingEvent::SubscriptionStarted => [
                $this->planName === null
                    ? 'Your Premium subscription is active.'
                    : 'Your '.$this->planName.' plan is active at '.$this->price().' per month.',
                'Premium stays open while the payment renews each month.',
            ],

            BillingEvent::PaymentReceived => $this->present([
                'We received '.$this->price().' for '.($this->planName ?? 'your subscription').'.',
                $this->renewsAt instanceof CarbonInterface ? 'Your next renewal is on '.$this->day($this->renewsAt).'.' : null,
            ]),

            BillingEvent::RenewalUpcoming => [
                'Your '.($this->planName === null ? 'plan' : $this->planName.' plan')
                    .' renews on '.$this->day($this->renewsAt).' for '.$this->price().'.',
                'Nothing to do: the payment takes itself. Change or cancel before then from Plans.',
            ],

            BillingEvent::PaymentFailed => [
                'Stripe could not take the latest payment for your Premium subscription.',
                'Premium stays open while Stripe retries the payment. Update your card to keep it from ending.',
                'If the payment keeps failing, the subscription will end and Premium features will lock. Your sessions and notebooks are never removed.',
            ],

            BillingEvent::TopupPurchased => [
                'We received '.$this->price().' for '.($this->credits ?? 0).' extra credits.',
                'They expire at the end of your current billing period.',
            ],

            BillingEvent::PlanUpgraded => [
                'Your plan moved from '.($this->previousPlanName ?? 'your previous plan').' to '.($this->planName ?? 'a new plan').'.',
                'The new credits and limits apply from now.',
            ],

            BillingEvent::PlanDowngradeScheduled => [
                'Your plan changes from '.($this->previousPlanName ?? 'your current plan').' to '.($this->planName ?? 'a new plan')
                    .($this->renewsAt instanceof CarbonInterface ? ' on '.$this->day($this->renewsAt) : ' at your next renewal').'.',
                'You keep what you paid for until then, and the change is not prorated.',
            ],

            BillingEvent::SubscriptionCancelled => [
                'Your subscription is cancelled'.($this->endsAt instanceof CarbonInterface ? ' and Premium stays open until '.$this->day($this->endsAt).'.' : '.'),
                'You can come back to a plan at any time before it ends.',
            ],

            BillingEvent::SubscriptionResumed => [
                'Your '.($this->planName ?? 'Premium').' subscription is active again and renews as before.',
                'Your cancellation is withdrawn, so nothing changes at the next renewal.',
            ],

            BillingEvent::SubscriptionEnded => [
                'Your Premium subscription has ended.',
                'Review and Progress lock until you subscribe again. Your sessions, notebooks, Collections and exports stay available.',
            ],

            BillingEvent::PlanDetailsChanged => array_merge(
                ['The '.($this->planName ?? 'plan').' plan you subscribe to is changing:'],
                $this->changeLines,
                [
                    'These terms apply from your next renewal — the period you have paid for is unchanged.',
                    'You can change or cancel your plan from Plans before then.',
                ],
            ),

            BillingEvent::PlanPriceSyncFailed => $this->present([
                $this->planName.' could not move every subscriber to its new price.',
                $this->remainingSubscribers === null
                    ? null
                    : 'Still on an old price: '.$this->remainingSubscribers.' subscriber'.($this->remainingSubscribers === 1 ? '' : 's').'.',
                'Automatic retries have stopped. They keep renewing at the old price until the move succeeds.',
                $this->failure === null ? null : 'Last error: '.$this->failure,
            ]),
        };
    }

    /**
     * The lines a notice has values for, in the order they read.
     *
     * @param  array<int, string|null>  $lines
     * @return list<string>
     */
    private function present(array $lines): array
    {
        return array_values(array_filter($lines, static fn (?string $line): bool => $line !== null));
    }

    /**
     * @return array{label: string, url: string}
     */
    private function action(): array
    {
        if ($this->event === BillingEvent::PlanPriceSyncFailed) {
            return ['label' => 'Open plans', 'url' => route('admin.plans.index')];
        }

        return match ($this->event) {
            BillingEvent::SubscriptionStarted,
            BillingEvent::PaymentReceived,
            BillingEvent::TopupPurchased => ['label' => 'View billing history', 'url' => route('settings.billing')],

            default => ['label' => 'Manage your plan', 'url' => route('plans.index')],
        };
    }

    /**
     * Repeated notices of the same open condition pin one banner. Distinct
     * events keep their own: every plan edit is its own disclosure.
     */
    private function alertKey(): ?string
    {
        return match ($this->event) {
            BillingEvent::PaymentFailed => 'payment_failed:'.($this->invoiceId ?? 'latest'),
            BillingEvent::PlanPriceSyncFailed => 'plan_sync_failed:'.($this->planId ?? $this->planName),
            default => null,
        };
    }

    private function price(): string
    {
        return Money::price($this->amountCents ?? 0);
    }

    private function day(?CarbonInterface $moment): string
    {
        return $moment?->format('j M Y') ?? 'the planned date';
    }

    private function greetingName(object $notifiable): string
    {
        if ($notifiable instanceof User) {
            return $notifiable->name;
        }

        return $this->recipientName ?? 'there';
    }
}
