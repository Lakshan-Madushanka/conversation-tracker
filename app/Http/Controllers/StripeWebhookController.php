<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Audit\RecordAudit;
use App\Actions\Billing\ApplyPendingPlan;
use App\Actions\Billing\GrantInvoiceCredits;
use App\Actions\Billing\GrantTopupCredits;
use App\Actions\Billing\NotifyInvoicePaid;
use App\Actions\Billing\NotifyRenewalUpcoming;
use App\Actions\Finance\RecordDispute;
use App\Actions\Finance\RecordInvoicePayment;
use App\Actions\Finance\RecordRefund;
use App\Actions\Finance\RecordTopupPayment;
use App\Enums\AuditAction;
use App\Enums\AuditActorType;
use App\Enums\BillingEvent;
use App\Models\FinancialTransaction;
use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use App\Notifications\BillingNotice;
use Illuminate\Http\Request;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Http\Controllers\WebhookController as CashierWebhookController;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The single Stripe webhook endpoint.
 *
 * Cashier verifies Stripe's signature through its own middleware. This
 * controller adds the part the app owns: the event id is claimed before the
 * handler runs, so a replayed delivery finds the row and changes nothing. A
 * handler that throws releases the claim so Stripe's retry can try again.
 */
final class StripeWebhookController extends CashierWebhookController
{
    public function handleWebhook(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);
        $eventId = is_array($payload) ? ($payload['id'] ?? null) : null;
        $type = is_array($payload) ? ($payload['type'] ?? null) : null;

        if (! is_string($eventId) || $eventId === '') {
            return new Response('Missing event id', 400);
        }

        $claimed = ProcessedWebhookEvent::query()->insertOrIgnore([
            'stripe_event_id' => $eventId,
            'type' => is_string($type) ? $type : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]) > 0;

        if (! $claimed) {
            return new Response('Webhook already handled', 200);
        }

        try {
            $response = parent::handleWebhook($request);
        } catch (Throwable $exception) {
            ProcessedWebhookEvent::query()
                ->where('stripe_event_id', $eventId)
                ->delete();

            throw $exception;
        }

        ProcessedWebhookEvent::query()
            ->where('stripe_event_id', $eventId)
            ->update([
                'processed_at' => now(),
                'updated_at' => now(),
            ]);

        app(RecordAudit::class)->handle(
            actorType: AuditActorType::Stripe,
            action: AuditAction::WebhookProcessed,
            newValues: [
                'event_id' => $eventId,
                'type' => is_string($type) ? $type : null,
            ],
        );

        return $response;
    }

    /**
     * A paid top-up Checkout session is the only moment those credits are
     * real. Sessions that are not marked as top-ups belong to subscriptions,
     * which are funded through their own invoice.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCheckoutSessionCompleted(array $payload): Response
    {
        $session = is_array($payload['data']['object'] ?? null)
            ? $payload['data']['object']
            : [];

        if (($session['metadata']['purpose'] ?? null) !== 'topup') {
            return $this->successMethod();
        }

        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            app(RecordTopupPayment::class)->handle($user, $session);
            app(GrantTopupCredits::class)->handle($user, $session);

            $user->notify(new BillingNotice(
                event: BillingEvent::TopupPurchased,
                amountCents: (int) config('billing.topup.price_cents'),
                credits: (int) config('billing.topup.credits'),
            ));
        }

        return $this->successMethod();
    }

    /**
     * A paid invoice is the moment a period's credits belong to the learner.
     * The invoice's own lines name the plan and the period, so the grant (and
     * the expiry of the period it replaces) never depends on local timers. The
     * learner is told from the same row the finance ledger gained.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaid(array $payload): Response
    {
        $this->recordPaidInvoice($payload);

        return $this->successMethod();
    }

    /**
     * Cashier's configured invoice.payment_succeeded event has its own handler.
     * Keep its on-session checkout behavior, then record the app's billing effects.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentSucceeded(array $payload): Response
    {
        $response = parent::handleInvoicePaymentSucceeded($payload);

        $this->recordPaidInvoice($payload);

        return $response;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordPaidInvoice(array $payload): void
    {
        $user = $this->billableFor($payload);

        if (! $user instanceof User) {
            return;
        }

        $invoice = is_array($payload['data']['object'] ?? null)
            ? $payload['data']['object']
            : [];

        $payment = app(RecordInvoicePayment::class)->handle($user, $invoice);
        app(GrantInvoiceCredits::class)->handle($user, $invoice);
        app(NotifyInvoicePaid::class)->handle($user, $payment);

        if ($payment instanceof FinancialTransaction
            && ($invoice['billing_reason'] ?? null) === 'subscription_create') {
            app(RecordAudit::class)->handle(
                actorType: AuditActorType::Stripe,
                action: AuditAction::BillingSubscribed,
                subject: $user,
                newValues: [
                    'plan' => $payment->plan,
                    'amount_cents' => $payment->amount_cents,
                    'invoice_id' => $payment->stripe_ref,
                ],
            );
        }
    }

    /**
     * A refund is outcome money the moment Stripe reports it succeeded. The
     * original payment is found through its intent or charge, so the row keeps
     * its learner and plan without trusting the refund payload alone.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleRefundCreated(array $payload): Response
    {
        $refund = is_array($payload['data']['object'] ?? null)
            ? $payload['data']['object']
            : [];

        app(RecordRefund::class)->handle($refund);

        return $this->successMethod();
    }

    /**
     * A dispute withdraws money while Stripe reviews the case, so it is
     * recorded as outcome when it opens.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleChargeDisputeCreated(array $payload): Response
    {
        $dispute = is_array($payload['data']['object'] ?? null)
            ? $payload['data']['object']
            : [];

        app(RecordDispute::class)->handle($dispute);

        return $this->successMethod();
    }

    /**
     * Before the renewal invoice is finalised, a scheduled downgrade is
     * applied. The swap is not prorated: the learner already paid for the
     * higher plan until the period ends. The renewal is announced once per
     * period so the charge is never the learner's first news of it.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoiceUpcoming(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            app(ApplyPendingPlan::class)->handle($user);

            $invoice = is_array($payload['data']['object'] ?? null)
                ? $payload['data']['object']
                : [];

            app(NotifyRenewalUpcoming::class)->handle($user, $invoice);
        }

        return $this->successMethod();
    }

    /**
     * Stripe ended the subscription, so Premium closes with it. The parent runs
     * first: the notice describes the reconciled local state rather than the
     * moment before it.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleCustomerSubscriptionDeleted(array $payload): Response
    {
        $response = parent::handleCustomerSubscriptionDeleted($payload);
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            $user->notify(new BillingNotice(event: BillingEvent::SubscriptionEnded));
        }

        return $response;
    }

    /**
     * A failed charge is followed by Stripe's own retries. The learner is told
     * plainly; access is not guessed locally.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaymentFailed(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            $user->notify(new BillingNotice(
                event: BillingEvent::PaymentFailed,
                invoiceId: $payload['data']['object']['id'] ?? null,
            ));
        }

        return $this->successMethod();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function billableFor(array $payload): ?User
    {
        $customer = $payload['data']['object']['customer'] ?? null;

        if (! is_string($customer) || $customer === '') {
            return null;
        }

        $billable = Cashier::findBillable($customer);

        return $billable instanceof User ? $billable : null;
    }
}
