<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\ApplyPendingPlan;
use App\Actions\Billing\GrantInvoiceCredits;
use App\Actions\Billing\GrantTopupCredits;
use App\Models\ProcessedWebhookEvent;
use App\Models\User;
use App\Notifications\PaymentFailed;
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
            app(GrantTopupCredits::class)->handle($user, $session);
        }

        return $this->successMethod();
    }

    /**
     * A paid invoice is the moment a period's credits belong to the learner.
     * The invoice's own lines name the plan and the period, so the grant (and
     * the expiry of the period it replaces) never depends on local timers.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoicePaid(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            $invoice = is_array($payload['data']['object'] ?? null)
                ? $payload['data']['object']
                : [];

            app(GrantInvoiceCredits::class)->handle($user, $invoice);
        }

        return $this->successMethod();
    }

    /**
     * Before the renewal invoice is finalised, a scheduled downgrade is
     * applied. The swap is not prorated: the learner already paid for the
     * higher plan until the period ends.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function handleInvoiceUpcoming(array $payload): Response
    {
        $user = $this->billableFor($payload);

        if ($user instanceof User) {
            app(ApplyPendingPlan::class)->handle($user);
        }

        return $this->successMethod();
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
            $user->notify(new PaymentFailed(
                $payload['data']['object']['id'] ?? null,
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
